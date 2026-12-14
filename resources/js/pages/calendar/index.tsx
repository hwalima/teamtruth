import { toast } from '@/components/custom-toast';
import { PageTemplate } from '@/components/page-template';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import GoogleMeetingModal from '@/pages/google-meetings/GoogleMeetingModal';
import { router, useForm, usePage } from '@inertiajs/react';
import jsPDF from 'jspdf';
import {
    Banknote,
    Calendar as CalendarIcon,
    CalendarDays,
    Check,
    ChevronLeft,
    ChevronRight,
    Clock,
    Download,
    Plus,
    Printer,
    Repeat,
    Sparkles,
    TrendingUp,
    Video,
} from 'lucide-react';
import { useCallback, useEffect, useMemo, useRef, useState, type CSSProperties } from 'react';
import { useTranslation } from 'react-i18next';
import { route } from 'ziggy-js';
import CalendarEventView from './CalendarEventView';

interface CalendarEvent {
    id: string;
    title: string;
    start: string;
    end: string;
    type: 'task' | 'meeting' | 'google_meeting' | 'calendar_event';
    backgroundColor: string;
    borderColor: string;
    description?: string;
    stage?: string;
    priority?: string;
    status?: string;
    start_date?: string;
    due_date?: string;
    start_time?: string;
    duration?: number;
    progress?: number;
    parent_name?: string;
    project_name?: string;
    is_googlecalendar_sync?: boolean;
    task_id?: number;
    meeting_id?: number;
    join_url?: string;
    start_url?: string;
    // Shared calendar events and payment reminders
    event_id?: number;
    kind?: EntryKind;
    pay_priority?: number | null;
    received?: number | null;
    repeat_interval?: number;
    color?: string;
    custom_color?: string | null;
    amount?: string | null;
    currency?: string | null;
    is_paid?: boolean;
    remind_minutes?: number | null;
    repeat?: string | null;
    repeat_until?: string | null;
    repeat_label?: string | null;
    occurrence_date?: string;
    series_start?: string;
    series_end?: string;
    owner_name?: string | null;
    can_edit?: boolean;
}

type ViewMode = 'month' | 'week' | 'day' | 'agenda';
type Category = 'task' | 'meeting' | 'event' | 'payment' | 'income';
type EntryKind = 'event' | 'payment' | 'income';

const VIEWS: { key: ViewMode; label: string }[] = [
    { key: 'month', label: 'Month' },
    { key: 'week', label: 'Week' },
    { key: 'day', label: 'Day' },
    { key: 'agenda', label: 'List' },
];

const CATEGORIES: { key: Category; label: string; colour: string }[] = [
    { key: 'task', label: 'Tasks', colour: '#f59e0b' },
    { key: 'meeting', label: 'Meetings', colour: '#3b82f6' },
    { key: 'event', label: 'Events', colour: '#8b5cf6' },
    { key: 'payment', label: 'Payments', colour: '#f97316' },
    { key: 'income', label: 'Income', colour: '#059669' },
];

const REPEAT_UNITS: Record<string, string> = { daily: 'days', weekly: 'weeks', monthly: 'months', yearly: 'years' };

const hasReceived = (event: CalendarEvent) => event.received !== null && event.received !== undefined;

/** What an income entry shows: the amount received, or else the amount expected. */
const incomeAmount = (event: CalendarEvent) => (hasReceived(event) ? event.received : event.amount);

const REMINDER_OPTIONS: { value: string; label: string }[] = [
    { value: 'none', label: 'No reminder' },
    { value: '0', label: 'At the start time' },
    { value: '15', label: '15 minutes before' },
    { value: '60', label: '1 hour before' },
    { value: '1440', label: '1 day before' },
    { value: '2880', label: '2 days before' },
    { value: '10080', label: '1 week before' },
];

const REPEAT_OPTIONS: { value: string; label: string }[] = [
    { value: 'none', label: 'Does not repeat' },
    { value: 'daily', label: 'Every day' },
    { value: 'weekly', label: 'Every week' },
    { value: 'monthly', label: 'Every month' },
    { value: 'yearly', label: 'Every year' },
];

const WEEKDAYS = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
const HOUR_HEIGHT = 56;

const categoryOf = (event: CalendarEvent): Category => {
    if (event.type === 'task') return 'task';
    if (event.type === 'meeting' || event.type === 'google_meeting') return 'meeting';
    return event.kind === 'payment' ? 'payment' : event.kind === 'income' ? 'income' : 'event';
};

/** One colour per entry: the colour chosen for a shared event, otherwise its kind's colour. */
const colourOf = (event: CalendarEvent): string => {
    if (event.type === 'calendar_event' && event.color) return event.color;
    if (event.type === 'google_meeting') return '#10b981';
    return CATEGORIES.find((category) => category.key === categoryOf(event))?.colour ?? '#64748b';
};

const chipStyle = (event: CalendarEvent): CSSProperties => {
    const colour = colourOf(event);
    return { backgroundColor: `${colour}1c`, borderLeftColor: colour, ['--chip' as string]: colour };
};

const formatAmount = (amount?: string | number | null, currency?: string | null) =>
    amount === null || amount === undefined || amount === ''
        ? ''
        : [currency, Number(amount).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })].filter(Boolean).join(' ');

const sameDay = (a: Date, b: Date) => a.getFullYear() === b.getFullYear() && a.getMonth() === b.getMonth() && a.getDate() === b.getDate();
const dayKey = (date: Date) => `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
const timeLabel = (date: Date) => date.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
const hourLabel = (hour: number) => (hour === 0 ? '12 AM' : hour < 12 ? `${hour} AM` : hour === 12 ? '12 PM' : `${hour - 12} PM`);

export default function CalendarIndex() {
    const { t } = useTranslation();
    const {
        events,
        googleCalendarEnabled,
        canManageEvents,
        canCreateGoogleMeet,
        projects = [],
        members = [],
        eventColours = [],
        defaultCurrency = 'USD',
        payPriorities = {},
        incomeBalances = {},
    } = usePage().props as any;

    const [selectedEvent, setSelectedEvent] = useState<CalendarEvent | null>(null);
    const [showModal, setShowModal] = useState(false);
    const [showCreateModal, setShowCreateModal] = useState(false);
    const [showGoogleMeetModal, setShowGoogleMeetModal] = useState(false);
    const [showPrintModal, setShowPrintModal] = useState(false);
    const [printRange, setPrintRange] = useState({ from: '', to: '' });
    const [editingId, setEditingId] = useState<number | null>(null);
    const [calendarView, setCalendarView] = useState('local');
    const [viewMode, setViewMode] = useState<ViewMode>('month');
    const [currentDate, setCurrentDate] = useState(new Date());
    const [selectedDate, setSelectedDate] = useState(new Date());
    const [direction, setDirection] = useState<1 | -1>(1);
    const [hidden, setHidden] = useState<Category[]>([]);
    const timeGridRef = useRef<HTMLDivElement>(null);

    const blankEvent = {
        kind: 'event' as EntryKind,
        pay_priority: '3',
        repeat_interval: '1',
        title: '',
        description: '',
        start_at: '',
        end_at: '',
        amount: '',
        currency: defaultCurrency as string,
        is_paid: false,
        color: '',
        remind_minutes: 'none',
        repeat: 'none',
        repeat_until: '',
        occurrence_date: '',
    };
    const {
        data: eventForm,
        setData: setEventForm,
        post: createEvent,
        put: updateEvent,
        transform: transformEvent,
        processing: savingEvent,
        errors: eventErrors,
        reset: resetEventForm,
        clearErrors: clearEventErrors,
    } = useForm(blankEvent);

    // ─── Events ──────────────────────────────────────────────────────────────
    const allEvents: CalendarEvent[] = useMemo(
        () => (calendarView === 'google' ? events.filter((event: CalendarEvent) => event.is_googlecalendar_sync) : events),
        [events, calendarView],
    );
    const filteredEvents = useMemo(() => allEvents.filter((event) => !hidden.includes(categoryOf(event))), [allEvents, hidden]);

    const eventsOn = useCallback(
        (date: Date) => {
            const dayStart = new Date(date.getFullYear(), date.getMonth(), date.getDate());
            const dayEnd = new Date(date.getFullYear(), date.getMonth(), date.getDate(), 23, 59, 59);
            return filteredEvents
                .filter((event) => {
                    const start = new Date(event.start);
                    const end = event.end ? new Date(event.end) : start;
                    return start <= dayEnd && end >= dayStart;
                })
                .sort((a, b) => new Date(a.start).getTime() - new Date(b.start).getTime());
        },
        [filteredEvents],
    );

    const year = currentDate.getFullYear();
    const month = currentDate.getMonth();
    const inMonth = useCallback(
        (event: CalendarEvent) => {
            const monthStart = new Date(year, month, 1);
            const monthEnd = new Date(year, month + 1, 0, 23, 59, 59);
            return new Date(event.start) <= monthEnd && new Date(event.end || event.start) >= monthStart;
        },
        [year, month],
    );
    const monthEvents = useMemo(() => filteredEvents.filter(inMonth), [filteredEvents, inMonth]);

    const counts = useMemo(() => {
        const result: Record<Category, number> = { task: 0, meeting: 0, event: 0, payment: 0, income: 0 };
        allEvents.filter(inMonth).forEach((event) => result[categoryOf(event)]++);
        return result;
    }, [allEvents, inMonth]);

    // Payments falling due in the month, and what is still due per currency.
    const monthPayments = useMemo(
        () =>
            allEvents
                .filter((event) => categoryOf(event) === 'payment')
                .filter((event) => {
                    const start = new Date(event.start);
                    return start.getFullYear() === year && start.getMonth() === month;
                })
                .sort((a, b) => new Date(a.start).getTime() - new Date(b.start).getTime()),
        [allEvents, year, month],
    );
    const dueTotals = useMemo(() => {
        const totals: Record<string, number> = {};
        monthPayments
            .filter((event) => !event.is_paid)
            .forEach((event) => {
                const currency = event.currency || '';
                totals[currency] = (totals[currency] ?? 0) + Number(event.amount ?? 0);
            });
        return Object.entries(totals);
    }, [monthPayments]);
    const unpaidCount = monthPayments.filter((event) => !event.is_paid).length;

    // Income expected in the month, and what has come in per currency.
    const monthIncome = useMemo(
        () =>
            allEvents
                .filter((event) => categoryOf(event) === 'income')
                .filter((event) => {
                    const start = new Date(event.start);
                    return start.getFullYear() === year && start.getMonth() === month;
                })
                .sort((a, b) => new Date(a.start).getTime() - new Date(b.start).getTime()),
        [allEvents, year, month],
    );
    const receivedTotals = useMemo(() => {
        const totals: Record<string, number> = {};
        monthIncome.filter(hasReceived).forEach((event) => {
            const currency = event.currency || (defaultCurrency as string);
            totals[currency] = (totals[currency] ?? 0) + Number(event.received);
        });
        return Object.entries(totals);
    }, [monthIncome, defaultCurrency]);
    const balances = Object.entries(incomeBalances as Record<string, { received: number; paid: number; on_hand: number }>);

    const upcoming = useMemo(() => {
        const now = new Date();
        const limit = new Date(now.getTime() + 7 * 24 * 3600 * 1000);
        return filteredEvents
            .filter((event) => {
                const start = new Date(event.start);
                return start >= now && start <= limit;
            })
            .sort((a, b) => new Date(a.start).getTime() - new Date(b.start).getTime());
    }, [filteredEvents]);

    // ─── Navigation ──────────────────────────────────────────────────────────
    const navigate = (step: 1 | -1) => {
        const next = new Date(currentDate);
        if (viewMode === 'month' || viewMode === 'agenda') next.setMonth(next.getMonth() + step, 1);
        else if (viewMode === 'week') next.setDate(next.getDate() + step * 7);
        else next.setDate(next.getDate() + step);
        setDirection(step);
        setCurrentDate(next);
        if (viewMode !== 'month' && viewMode !== 'agenda') setSelectedDate(next);
    };
    const goToToday = () => {
        const today = new Date();
        setDirection(today < currentDate ? -1 : 1);
        setCurrentDate(today);
        setSelectedDate(today);
    };
    const pickDay = (date: Date) => {
        setSelectedDate(date);
        if (date.getMonth() !== currentDate.getMonth() || date.getFullYear() !== currentDate.getFullYear()) {
            setDirection(date < currentDate ? -1 : 1);
            setCurrentDate(date);
        }
    };

    const periodLabel = useMemo(() => {
        if (viewMode === 'day') return currentDate.toLocaleDateString('default', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });
        if (viewMode === 'week') {
            const start = new Date(currentDate);
            start.setDate(start.getDate() - start.getDay());
            const end = new Date(start);
            end.setDate(end.getDate() + 6);
            return `${start.toLocaleDateString('default', { day: 'numeric', month: 'short' })} – ${end.toLocaleDateString('default', { day: 'numeric', month: 'short', year: 'numeric' })}`;
        }
        return currentDate.toLocaleString('default', { month: 'long', year: 'numeric' });
    }, [viewMode, currentDate]);
    const monthName = currentDate.toLocaleString('default', { month: 'long', year: 'numeric' });

    // Week and day views open at 7 AM rather than midnight.
    useEffect(() => {
        if ((viewMode === 'week' || viewMode === 'day') && timeGridRef.current) {
            timeGridRef.current.scrollTop = HOUR_HEIGHT * 7;
        }
    }, [viewMode]);

    // ─── Forms ───────────────────────────────────────────────────────────────
    const toDateTimeInputValue = (date: Date) => {
        const localDate = new Date(date.getTime() - date.getTimezoneOffset() * 60_000);
        return localDate.toISOString().slice(0, 16);
    };

    const openCreateModal = (kind: EntryKind = 'event', on?: Date) => {
        const start = new Date(on ?? selectedDate ?? currentDate);
        start.setHours(9, 0, 0, 0);
        const end = new Date(start);
        end.setHours(end.getHours() + 1);
        clearEventErrors();
        setEditingId(null);
        setEventForm({
            ...blankEvent,
            kind,
            start_at: toDateTimeInputValue(start),
            end_at: toDateTimeInputValue(kind === 'event' ? end : start),
            remind_minutes: kind === 'payment' ? '1440' : 'none',
        });
        setShowCreateModal(true);
    };

    const openEditModal = (event: CalendarEvent) => {
        if (!event.event_id) return;
        clearEventErrors();
        setEditingId(event.event_id);
        setEventForm({
            kind: event.kind ?? 'event',
            pay_priority: String(event.pay_priority ?? 3),
            repeat_interval: String(event.repeat_interval ?? 1),
            title: event.title,
            description: event.description ?? '',
            // A repeating event is edited as a whole, from its first repeat.
            start_at: (event.series_start ?? event.start).slice(0, 16),
            end_at: (event.series_end ?? event.end ?? event.start).slice(0, 16),
            amount: event.amount ?? '',
            currency: event.currency ?? (defaultCurrency as string),
            is_paid: Boolean(event.is_paid),
            color: event.custom_color ?? '',
            remind_minutes: event.remind_minutes === null || event.remind_minutes === undefined ? 'none' : String(event.remind_minutes),
            repeat: event.repeat ?? 'none',
            repeat_until: event.repeat_until ?? '',
            occurrence_date: event.occurrence_date ?? '',
        });
        setShowModal(false);
        setShowCreateModal(true);
    };

    const deleteEvent = (event: CalendarEvent) => {
        if (!event.event_id || !window.confirm(t('Delete "{{title}}"? This cannot be undone.', { title: event.title }))) return;
        router.delete(route('task-calendar.events.destroy', event.event_id), {
            preserveScroll: true,
            onSuccess: () => {
                setShowModal(false);
                toast.success(t('Calendar event deleted'));
            },
        });
    };

    const submitEvent = (e: React.FormEvent<HTMLFormElement>) => {
        e.preventDefault();
        const payment = eventForm.kind === 'payment';
        const money = payment || eventForm.kind === 'income';
        transformEvent((data) => ({
            ...data,
            end_at: money ? data.start_at : data.end_at,
            amount: money && data.amount !== '' ? data.amount : null,
            currency: money ? data.currency : null,
            is_paid: payment && data.is_paid ? 1 : 0,
            pay_priority: payment ? Number(data.pay_priority) : null,
            repeat_interval: data.repeat === 'none' ? 1 : Math.max(1, Number(data.repeat_interval) || 1),
            color: data.color || null,
            remind_minutes: data.remind_minutes === 'none' ? null : Number(data.remind_minutes),
            repeat_until: data.repeat === 'none' ? null : data.repeat_until || null,
            occurrence_date: data.occurrence_date || null,
        }));
        const options = {
            preserveScroll: true,
            onSuccess: () => {
                setShowCreateModal(false);
                setEditingId(null);
                resetEventForm();
                toast.success(editingId ? t('Calendar event updated') : t('Calendar event added'));
            },
        };
        if (editingId) {
            updateEvent(route('task-calendar.events.update', editingId), options);
        } else {
            createEvent(route('task-calendar.events.store'), options);
        }
    };

    const openPrintModal = () => {
        const pad = (n: number) => String(n).padStart(2, '0');
        const last = new Date(year, month + 1, 0).getDate();
        setPrintRange({ from: `${year}-${pad(month + 1)}-01`, to: `${year}-${pad(month + 1)}-${pad(last)}` });
        setShowPrintModal(true);
    };

    const openEvent = (event: CalendarEvent) => {
        setSelectedEvent(event);
        setShowModal(true);
    };

    // ─── PDF of the month ────────────────────────────────────────────────────
    const exportPDF = () => {
        const doc = new jsPDF('p', 'mm', 'a4');
        const pageWidth = doc.internal.pageSize.getWidth();
        const margin = 15;
        const contentWidth = pageWidth - margin * 2;
        let y = margin;

        doc.setFont('helvetica', 'bold');
        doc.setFontSize(18);
        doc.setTextColor(0, 26, 77);
        doc.text('Team Truth - Calendar', margin, y);
        y += 8;
        doc.setFont('helvetica', 'normal');
        doc.setFontSize(11);
        doc.setTextColor(100, 100, 100);
        doc.text(monthName, margin, y);
        y += 4;
        doc.setFontSize(9);
        doc.text(`Exported: ${new Date().toLocaleDateString('en-US', { weekday: 'long', year: 'numeric', month: 'long', day: 'numeric' })}`, margin, y);
        y += 10;
        doc.setDrawColor(0, 26, 77);
        doc.setLineWidth(0.5);
        doc.line(margin, y, pageWidth - margin, y);
        y += 8;

        const list = filteredEvents
            .filter((event) => {
                const date = new Date(event.start);
                return date.getMonth() === month && date.getFullYear() === year;
            })
            .sort((a, b) => new Date(a.start).getTime() - new Date(b.start).getTime());

        // Totals per currency for the month: payments (paid / still due) and income (expected / received).
        type MonthTotals = { payments: number; paid: number; due: number; count: number; expected: number; received: number; income: number };
        const totals = new Map<string, MonthTotals>();
        const totalsFor = (currency?: string | null) => {
            const key = currency || '';
            if (!totals.has(key)) totals.set(key, { payments: 0, paid: 0, due: 0, count: 0, expected: 0, received: 0, income: 0 });
            return totals.get(key)!;
        };
        list.forEach((event) => {
            const category = categoryOf(event);
            if (category === 'payment') {
                const row = totalsFor(event.currency);
                const amount = Number(event.amount) || 0;
                row.payments += amount;
                row.count += 1;
                if (event.is_paid) row.paid += amount;
                else row.due += amount;
            } else if (category === 'income') {
                const row = totalsFor(event.currency);
                row.income += 1;
                row.expected += Number(event.amount) || 0;
                row.received += hasReceived(event) ? Number(event.received) : 0;
            }
        });

        if (totals.size > 0) {
            doc.setFont('helvetica', 'bold');
            doc.setFontSize(12);
            doc.setTextColor(0, 26, 77);
            doc.text('Totals', margin, y);
            y += 6;

            const cols = [margin, margin + 52, margin + 85, margin + 118, margin + 151];
            const right = (text: string, col: number) => doc.text(text, cols[col] + 29, y, { align: 'right' });
            doc.setFontSize(8);
            doc.setTextColor(100, 100, 100);
            doc.text('CURRENCY', cols[0], y);
            ['PAID', 'STILL DUE', 'TOTAL PAYMENTS', 'INCOME RECEIVED'].forEach((heading, i) => right(heading, i + 1));
            y += 1.5;
            doc.setDrawColor(200, 200, 200);
            doc.setLineWidth(0.2);
            doc.line(margin, y, pageWidth - margin, y);
            y += 4.5;

            [...totals.entries()]
                .sort(([a], [b]) => a.localeCompare(b))
                .forEach(([currency, row]) => {
                    doc.setFont('helvetica', 'normal');
                    doc.setFontSize(9);
                    doc.setTextColor(30, 30, 30);
                    doc.text(`${currency || 'No currency'}  (${row.count} payment${row.count === 1 ? '' : 's'}, ${row.income} income)`, cols[0], y);
                    right(formatAmount(row.paid, currency), 1);
                    right(formatAmount(row.due, currency), 2);
                    doc.setFont('helvetica', 'bold');
                    right(formatAmount(row.payments, currency), 3);
                    right(formatAmount(row.received, currency), 4);
                    y += 4;
                    if (row.income > 0) {
                        const difference = row.received - row.payments;
                        doc.setFont('helvetica', 'normal');
                        doc.setFontSize(8);
                        doc.setTextColor(100, 100, 100);
                        const expected = row.expected > 0 ? `Income expected ${formatAmount(row.expected, currency)}  |  ` : '';
                        doc.text(
                            `${expected}Received minus payments: ${difference < 0 ? '-' : ''}${formatAmount(Math.abs(difference), currency)}`,
                            cols[0],
                            y,
                        );
                        y += 4;
                    }
                    y += 1;
                });

            y += 1;
            doc.setDrawColor(0, 26, 77);
            doc.setLineWidth(0.3);
            doc.line(margin, y, pageWidth - margin, y);
            y += 7;
        }

        if (list.length === 0) {
            doc.setFontSize(12);
            doc.setTextColor(150, 150, 150);
            doc.text('No events for this month.', margin, y);
        } else {
            let lastDate = '';
            list.forEach((event) => {
                if (y > 270) {
                    doc.addPage();
                    y = margin;
                }
                const date = new Date(event.start).toLocaleDateString('en-US', { weekday: 'short', month: 'short', day: 'numeric' });
                if (date !== lastDate) {
                    lastDate = date;
                    y += 3;
                    doc.setFont('helvetica', 'bold');
                    doc.setFontSize(11);
                    doc.setTextColor(0, 26, 77);
                    doc.text(date, margin, y);
                    y += 1;
                    doc.setDrawColor(200, 200, 200);
                    doc.setLineWidth(0.2);
                    doc.line(margin, y, pageWidth - margin, y);
                    y += 5;
                }
                const category = categoryOf(event);
                const label = { task: 'TASK', meeting: 'MEET', event: 'EVENT', payment: 'PAY', income: 'IN' }[category];
                const hex = colourOf(event).replace('#', '');
                doc.setFillColor(parseInt(hex.slice(0, 2), 16), parseInt(hex.slice(2, 4), 16), parseInt(hex.slice(4, 6), 16));
                doc.roundedRect(margin, y - 3.5, 14, 5, 1, 1, 'F');
                doc.setFont('helvetica', 'bold');
                doc.setFontSize(7);
                doc.setTextColor(255, 255, 255);
                doc.text(label, margin + 1.5, y);
                doc.setFontSize(10);
                doc.setTextColor(30, 30, 30);
                doc.text(event.title, margin + 17, y);
                y += 5;

                const details: string[] = [];
                if (event.parent_name) details.push(`Project: ${event.parent_name}`);
                if (event.priority) details.push(`Priority: ${event.priority}`);
                if (event.stage) details.push(`Stage: ${event.stage}`);
                if (event.status) details.push(`Status: ${event.status}`);
                if (category === 'payment') details.push(`Amount: ${formatAmount(event.amount, event.currency)}${event.is_paid ? ' (paid)' : ''}`);
                if (category === 'income')
                    details.push(
                        hasReceived(event)
                            ? `Received: ${formatAmount(event.received, event.currency)}`
                            : `Expected: ${event.amount ? formatAmount(event.amount, event.currency) : 'amount to be recorded'}`,
                    );
                if (event.repeat_label) details.push(`Repeats: ${event.repeat_label}`);
                if (event.duration) details.push(`Duration: ${event.duration} min`);
                if (details.length > 0) {
                    doc.setFont('helvetica', 'normal');
                    doc.setFontSize(8);
                    doc.setTextColor(100, 100, 100);
                    doc.text(details.join('  |  '), margin + 17, y);
                    y += 4;
                }
                if (event.description) {
                    doc.setFont('helvetica', 'italic');
                    doc.setFontSize(8);
                    doc.setTextColor(80, 80, 80);
                    const lines = doc.splitTextToSize(event.description.replace(/<[^>]*>/g, '').substring(0, 200), contentWidth - 17);
                    lines.slice(0, 3).forEach((line: string) => {
                        if (y > 275) {
                            doc.addPage();
                            y = margin;
                        }
                        doc.text(line, margin + 17, y);
                        y += 3.5;
                    });
                }
                y += 4;
            });
        }

        const totalPages = doc.getNumberOfPages();
        for (let i = 1; i <= totalPages; i++) {
            doc.setPage(i);
            doc.setFont('helvetica', 'normal');
            doc.setFontSize(8);
            doc.setTextColor(150, 150, 150);
            doc.text(`Page ${i} of ${totalPages}`, pageWidth - margin - 20, doc.internal.pageSize.getHeight() - 10);
            doc.text('Team Truth - Project Management', margin, doc.internal.pageSize.getHeight() - 10);
        }
        doc.save(`calendar-${year}-${String(month + 1).padStart(2, '0')}.pdf`);
    };

    // ─── Pieces ──────────────────────────────────────────────────────────────
    const renderChip = (event: CalendarEvent, index = 0, compact = false) => {
        const payment = categoryOf(event) === 'payment';
        const income = categoryOf(event) === 'income';
        const shown = income ? incomeAmount(event) : payment ? event.amount : null;
        return (
            <button
                key={event.id}
                type="button"
                onClick={(e) => {
                    e.stopPropagation();
                    openEvent(event);
                }}
                style={{ ...chipStyle(event), animationDelay: `${Math.min(index, 6) * 35}ms` }}
                className={`cal-chip flex w-full min-w-0 items-center gap-1.5 rounded-md border-l-[3px] text-left transition duration-200 hover:-translate-y-px hover:shadow-md focus-visible:ring-2 focus-visible:ring-[var(--chip)] focus-visible:outline-none ${
                    compact ? 'px-1.5 py-0.5 text-[11px]' : 'px-2.5 py-1.5 text-xs'
                } ${event.is_paid ? 'opacity-60' : ''}`}
                title={shown ? `${event.title} · ${formatAmount(shown, event.currency)}` : event.title}
            >
                {payment && <Banknote className="size-3 shrink-0" style={{ color: colourOf(event) }} />}
                {income && <TrendingUp className="size-3 shrink-0" style={{ color: colourOf(event) }} />}
                <span className={`truncate font-medium text-gray-800 dark:text-gray-100 ${event.is_paid ? 'line-through' : ''}`}>{event.title}</span>
                {!compact && shown && (
                    <span
                        className={`ml-auto shrink-0 font-semibold tabular-nums ${income && !hasReceived(event) ? 'text-gray-400' : 'text-gray-700 dark:text-gray-200'}`}
                    >
                        {formatAmount(shown, event.currency)}
                    </span>
                )}
            </button>
        );
    };

    const renderRow = (event: CalendarEvent, showDate = false) => {
        const start = new Date(event.start);
        const category = categoryOf(event);
        const colour = colourOf(event);
        return (
            <button
                key={event.id}
                type="button"
                onClick={() => openEvent(event)}
                className="flex w-full items-center gap-3 rounded-xl px-2.5 py-2 text-left transition hover:bg-gray-50 dark:hover:bg-white/5"
            >
                {showDate ? (
                    <span
                        className="flex size-11 shrink-0 flex-col items-center justify-center rounded-xl text-white shadow-sm"
                        style={{ background: `linear-gradient(135deg, ${colour}, ${colour}bb)` }}
                    >
                        <span className="text-[9px] leading-none font-semibold uppercase opacity-90">{start.toLocaleString('default', { month: 'short' })}</span>
                        <span className="text-base leading-tight font-bold">{start.getDate()}</span>
                    </span>
                ) : (
                    <span className="h-9 w-1 shrink-0 rounded-full" style={{ backgroundColor: colour }} />
                )}
                <span className="min-w-0 flex-1">
                    <span className={`block truncate text-sm font-medium text-gray-900 dark:text-gray-100 ${event.is_paid ? 'line-through opacity-60' : ''}`}>
                        {event.title}
                    </span>
                    <span className="block truncate text-xs text-gray-500 dark:text-gray-400">
                        {event.repeat_label && <Repeat className="mr-1 inline size-3 align-[-1px]" aria-label={event.repeat_label} />}
                        {[category === 'task' ? t('Task due') : timeLabel(start), event.parent_name, category !== 'task' ? event.owner_name : null]
                            .filter(Boolean)
                            .join(' · ')}
                    </span>
                </span>
                {category === 'payment' && (
                    <span
                        className={`shrink-0 text-sm font-semibold tabular-nums ${event.is_paid ? 'text-emerald-600 dark:text-emerald-400' : 'text-gray-900 dark:text-gray-100'}`}
                    >
                        {event.is_paid && <Check className="mr-0.5 inline size-3.5" />}
                        {formatAmount(event.amount, event.currency)}
                    </span>
                )}
                {category === 'income' && (
                    <span
                        className={`shrink-0 text-sm font-semibold tabular-nums ${hasReceived(event) ? 'text-emerald-600 dark:text-emerald-400' : 'text-gray-400'}`}
                        title={hasReceived(event) ? t('Received') : t('Expected')}
                    >
                        {hasReceived(event) ? (
                            <>
                                <Check className="mr-0.5 inline size-3.5" />
                                {formatAmount(event.received, event.currency)}
                            </>
                        ) : event.amount ? (
                            `~${formatAmount(event.amount, event.currency)}`
                        ) : (
                            t('To record')
                        )}
                    </span>
                )}
                {category === 'meeting' && <Video className="size-4 shrink-0 text-gray-400" />}
            </button>
        );
    };

    // ─── Views ───────────────────────────────────────────────────────────────
    const renderMonthView = () => {
        const first = new Date(year, month, 1);
        const days = Array.from({ length: 42 }, (_, i) => new Date(year, month, 1 - first.getDay() + i));
        const today = new Date();

        return (
            <div>
                <div className="grid grid-cols-7 border-b border-gray-100 dark:border-white/10">
                    {WEEKDAYS.map((day) => (
                        <div key={day} className="py-2.5 text-center text-[10px] font-semibold tracking-widest text-gray-400 uppercase sm:text-[11px]">
                            <span className="hidden sm:inline">{t(day)}</span>
                            <span className="sm:hidden">{t(day).charAt(0)}</span>
                        </div>
                    ))}
                </div>
                <div key={`${year}-${month}`} className={`grid grid-cols-7 ${direction > 0 ? 'cal-slide-left' : 'cal-slide-right'}`}>
                    {days.map((date) => {
                        const dayEvents = eventsOn(date);
                        const thisMonth = date.getMonth() === month;
                        const isToday = sameDay(date, today);
                        const isSelected = sameDay(date, selectedDate);
                        const unpaid = dayEvents.filter((event) => categoryOf(event) === 'payment' && !event.is_paid).length;
                        return (
                            <div
                                key={dayKey(date)}
                                role="button"
                                tabIndex={0}
                                aria-label={date.toDateString()}
                                aria-pressed={isSelected}
                                onClick={() => pickDay(date)}
                                onDoubleClick={() => canManageEvents && openCreateModal('event', date)}
                                onKeyDown={(e) => {
                                    if (e.key === 'Enter' || e.key === ' ') {
                                        e.preventDefault();
                                        pickDay(date);
                                    }
                                }}
                                className={`group/day relative min-h-[60px] cursor-pointer border-r border-b border-gray-100 p-1 transition-colors duration-200 outline-none focus-visible:z-10 focus-visible:ring-2 focus-visible:ring-indigo-400 sm:min-h-[112px] sm:p-1.5 dark:border-white/5 [&:nth-child(7n)]:border-r-0 ${
                                    isSelected
                                        ? 'bg-indigo-50/80 dark:bg-indigo-500/10'
                                        : thisMonth
                                          ? 'bg-white hover:bg-gray-50 dark:bg-transparent dark:hover:bg-white/5'
                                          : 'bg-gray-50/70 hover:bg-gray-100/70 dark:bg-white/[0.02] dark:hover:bg-white/5'
                                }`}
                            >
                                {isSelected && <span className="pointer-events-none absolute inset-0.5 rounded-lg ring-2 ring-indigo-400/70 dark:ring-indigo-400/50" />}
                                <div className="flex items-center justify-between gap-1">
                                    <span
                                        className={`inline-flex size-6 items-center justify-center rounded-full text-[11px] font-semibold transition sm:size-7 sm:text-xs ${
                                            isToday
                                                ? 'cal-today bg-gradient-to-br from-indigo-500 to-violet-600 text-white'
                                                : thisMonth
                                                  ? 'text-gray-700 group-hover/day:bg-gray-100 dark:text-gray-200 dark:group-hover/day:bg-white/10'
                                                  : 'text-gray-300 dark:text-gray-600'
                                        }`}
                                    >
                                        {date.getDate()}
                                    </span>
                                    <span className="flex items-center gap-1">
                                        {unpaid > 0 && (
                                            <span
                                                className="hidden items-center gap-0.5 rounded-full bg-orange-100 px-1.5 py-0.5 text-[10px] font-semibold text-orange-700 sm:inline-flex dark:bg-orange-500/15 dark:text-orange-300"
                                                title={t('Payments due')}
                                            >
                                                <Banknote className="size-3" />
                                                {unpaid}
                                            </span>
                                        )}
                                        {canManageEvents && (
                                            <button
                                                type="button"
                                                onClick={(e) => {
                                                    e.stopPropagation();
                                                    openCreateModal('event', date);
                                                }}
                                                className="hidden size-6 items-center justify-center rounded-full text-gray-400 opacity-0 transition group-hover/day:opacity-100 hover:bg-indigo-100 hover:text-indigo-600 focus-visible:opacity-100 sm:inline-flex dark:hover:bg-indigo-500/20"
                                                aria-label={t('Add an event on this day')}
                                            >
                                                <Plus className="size-3.5" />
                                            </button>
                                        )}
                                    </span>
                                </div>

                                {/* Phones: a dot per entry; the selected day's list shows below the calendar. */}
                                <div className="mt-1 flex flex-wrap justify-center gap-0.5 sm:hidden">
                                    {dayEvents.slice(0, 4).map((event) => (
                                        <span key={event.id} className="size-1.5 rounded-full" style={{ backgroundColor: colourOf(event) }} />
                                    ))}
                                    {dayEvents.length > 4 && <span className="text-[8px] leading-none font-bold text-gray-400">+</span>}
                                </div>

                                <div className="mt-1 hidden space-y-0.5 sm:block">
                                    {dayEvents.slice(0, 3).map((event, index) => renderChip(event, index, true))}
                                    {dayEvents.length > 3 && (
                                        <span className="block px-1.5 text-[11px] font-medium text-indigo-600 dark:text-indigo-400">
                                            +{dayEvents.length - 3} {t('more')}
                                        </span>
                                    )}
                                </div>
                            </div>
                        );
                    })}
                </div>
            </div>
        );
    };

    const renderTimeGrid = (days: Date[]) => {
        const hours = Array.from({ length: 24 }, (_, i) => i);
        const now = new Date();
        const nowOffset = (now.getHours() + now.getMinutes() / 60) * HOUR_HEIGHT;
        const cols = days.length === 1 ? 'grid-cols-[3.5rem_1fr]' : 'grid-cols-[3.5rem_repeat(7,minmax(0,1fr))]';

        return (
            <div className="overflow-x-auto">
                <div className={days.length === 1 ? '' : 'min-w-[760px]'}>
                    <div className={`grid ${cols} border-b border-gray-100 dark:border-white/10`}>
                        <span />
                        {days.map((day) => (
                            <button
                                key={dayKey(day)}
                                type="button"
                                onClick={() => pickDay(day)}
                                className="flex flex-col items-center gap-0.5 py-2.5 transition hover:bg-gray-50 dark:hover:bg-white/5"
                            >
                                <span className="text-[10px] font-semibold tracking-widest text-gray-400 uppercase">{day.toLocaleString('default', { weekday: 'short' })}</span>
                                <span
                                    className={`inline-flex size-8 items-center justify-center rounded-full text-sm font-semibold ${
                                        sameDay(day, now) ? 'cal-today bg-gradient-to-br from-indigo-500 to-violet-600 text-white' : 'text-gray-800 dark:text-gray-100'
                                    }`}
                                >
                                    {day.getDate()}
                                </span>
                            </button>
                        ))}
                    </div>
                    {/* All-day row for tasks (they carry a due date, not a time). */}
                    <div className={`grid ${cols} border-b border-gray-100 dark:border-white/10`}>
                        <span className="py-1.5 pr-2 text-right text-[10px] text-gray-400">{t('All day')}</span>
                        {days.map((day) => (
                            <div key={dayKey(day)} className="space-y-0.5 border-l border-gray-100 p-1 dark:border-white/5">
                                {eventsOn(day)
                                    .filter((event) => categoryOf(event) === 'task')
                                    .map((event, index) => renderChip(event, index, true))}
                            </div>
                        ))}
                    </div>
                    <div ref={timeGridRef} className="relative max-h-[560px] overflow-y-auto sm:max-h-[640px]">
                        <div className={`relative grid ${cols}`}>
                            <div>
                                {hours.map((hour) => (
                                    <div key={hour} className="pr-2 text-right text-[10px] text-gray-400" style={{ height: HOUR_HEIGHT }}>
                                        <span className="relative -top-1.5">{hour > 0 ? hourLabel(hour) : ''}</span>
                                    </div>
                                ))}
                            </div>
                            {days.map((day) => {
                                const timed = eventsOn(day).filter((event) => categoryOf(event) !== 'task');
                                const isToday = sameDay(day, now);
                                return (
                                    <div
                                        key={dayKey(day)}
                                        className={`relative border-l border-gray-100 dark:border-white/5 ${isToday ? 'bg-indigo-50/30 dark:bg-indigo-500/5' : ''}`}
                                        onDoubleClick={() => canManageEvents && openCreateModal('event', day)}
                                    >
                                        {hours.map((hour) => (
                                            <div key={hour} className="border-b border-dashed border-gray-100 dark:border-white/5" style={{ height: HOUR_HEIGHT }} />
                                        ))}
                                        {timed.map((event, index) => {
                                            const start = new Date(event.start);
                                            const end = new Date(event.end || event.start);
                                            const top = sameDay(start, day) ? (start.getHours() + start.getMinutes() / 60) * HOUR_HEIGHT : 0;
                                            const endHours = sameDay(end, day) ? end.getHours() + end.getMinutes() / 60 : 24;
                                            const height = Math.max(endHours * HOUR_HEIGHT - top, 28);
                                            return (
                                                <button
                                                    key={event.id}
                                                    type="button"
                                                    onClick={() => openEvent(event)}
                                                    className="cal-chip absolute right-1 left-1 overflow-hidden rounded-lg border-l-[3px] px-2 py-1 text-left text-[11px] shadow-sm transition hover:z-10 hover:shadow-lg"
                                                    style={{ ...chipStyle(event), top: top + 1, height: height - 2, animationDelay: `${Math.min(index, 6) * 40}ms` }}
                                                >
                                                    <span className="block truncate font-semibold text-gray-800 dark:text-gray-100">{event.title}</span>
                                                    <span className="block truncate text-gray-500 dark:text-gray-400">
                                                        {timeLabel(start)}
                                                        {categoryOf(event) === 'payment' ? ` · ${formatAmount(event.amount, event.currency)}` : ''}
                                                    </span>
                                                </button>
                                            );
                                        })}
                                        {isToday && (
                                            <div className="pointer-events-none absolute right-0 left-0 z-20 flex items-center" style={{ top: nowOffset }}>
                                                <span className="-ml-1 size-2 rounded-full bg-rose-500 shadow-[0_0_0_4px_rgba(244,63,94,0.2)]" />
                                                <span className="h-px flex-1 bg-rose-500" />
                                            </div>
                                        )}
                                    </div>
                                );
                            })}
                        </div>
                    </div>
                </div>
            </div>
        );
    };

    const renderWeekView = () => {
        const start = new Date(currentDate);
        start.setDate(start.getDate() - start.getDay());
        return renderTimeGrid(Array.from({ length: 7 }, (_, i) => new Date(start.getFullYear(), start.getMonth(), start.getDate() + i)));
    };

    const renderAgendaView = () => {
        const grouped: { date: Date; items: CalendarEvent[] }[] = [];
        [...monthEvents]
            .sort((a, b) => new Date(a.start).getTime() - new Date(b.start).getTime())
            .forEach((event) => {
                const date = new Date(event.start);
                const last = grouped[grouped.length - 1];
                if (last && sameDay(last.date, date)) last.items.push(event);
                else grouped.push({ date, items: [event] });
            });

        if (grouped.length === 0) {
            return (
                <div className="flex flex-col items-center justify-center gap-3 py-20 text-center">
                    <span className="flex size-16 items-center justify-center rounded-2xl bg-gradient-to-br from-indigo-100 to-violet-100 dark:from-indigo-500/15 dark:to-violet-500/15">
                        <CalendarDays className="size-8 text-indigo-500" />
                    </span>
                    <p className="text-sm text-gray-500">{t('Nothing on the calendar this month')}</p>
                </div>
            );
        }

        return (
            <div key={`${year}-${month}`} className="cal-fade-up relative max-h-[680px] overflow-y-auto px-3 py-4 sm:px-6">
                <span className="absolute top-6 bottom-6 left-[2.25rem] w-px bg-gradient-to-b from-indigo-200 via-violet-200 to-transparent sm:left-[3.25rem] dark:from-indigo-500/30 dark:via-violet-500/20" />
                {grouped.map(({ date, items }) => {
                    const isToday = sameDay(date, new Date());
                    return (
                        <section key={dayKey(date)} className="relative flex gap-3 pb-5 sm:gap-5">
                            <div
                                className={`relative z-[1] flex size-12 shrink-0 flex-col items-center justify-center rounded-2xl border text-center shadow-sm sm:size-14 ${
                                    isToday
                                        ? 'cal-today border-transparent bg-gradient-to-br from-indigo-500 to-violet-600 text-white'
                                        : 'border-gray-200 bg-white text-gray-800 dark:border-white/10 dark:bg-gray-900 dark:text-gray-100'
                                }`}
                            >
                                <span className="text-[10px] font-semibold uppercase opacity-80">{date.toLocaleString('default', { weekday: 'short' })}</span>
                                <span className="text-lg leading-none font-bold">{date.getDate()}</span>
                            </div>
                            <div className="min-w-0 flex-1 space-y-1.5 pt-1">{items.map((event, index) => renderChip(event, index))}</div>
                        </section>
                    );
                })}
            </div>
        );
    };

    const selectedEvents = eventsOn(selectedDate);
    const viewIndex = VIEWS.findIndex((view) => view.key === viewMode);
    const glassButton =
        'inline-flex items-center gap-1.5 rounded-xl bg-white/15 px-3 py-2 text-sm font-medium ring-1 ring-white/30 backdrop-blur transition hover:-translate-y-0.5 hover:bg-white/25';

    return (
        <PageTemplate
            title={t('Calendar')}
            description={t('One shared calendar for the team: events, meetings, tasks and payments.')}
            breadcrumbs={[{ title: t('Dashboard'), href: route('dashboard') }, { title: t('Calendar') }]}
            actions={[]}
        >
            <style>{`
                @keyframes cal-slide-left { from { opacity: 0; transform: translateX(24px); } to { opacity: 1; transform: none; } }
                @keyframes cal-slide-right { from { opacity: 0; transform: translateX(-24px); } to { opacity: 1; transform: none; } }
                @keyframes cal-fade-up { from { opacity: 0; transform: translateY(10px); } to { opacity: 1; transform: none; } }
                @keyframes cal-chip-in { from { opacity: 0; transform: translateY(4px) scale(.98); } to { opacity: 1; transform: none; } }
                @keyframes cal-float { 0%, 100% { transform: translate(0, 0) scale(1); } 50% { transform: translate(18px, -14px) scale(1.08); } }
                @keyframes cal-glow { 0%, 100% { box-shadow: 0 0 0 0 rgba(99, 102, 241, .45); } 50% { box-shadow: 0 0 0 6px rgba(99, 102, 241, 0); } }
                .cal-slide-left { animation: cal-slide-left .38s cubic-bezier(.22,1,.36,1) both; }
                .cal-slide-right { animation: cal-slide-right .38s cubic-bezier(.22,1,.36,1) both; }
                .cal-fade-up { animation: cal-fade-up .4s cubic-bezier(.22,1,.36,1) both; }
                .cal-chip { animation: cal-chip-in .35s cubic-bezier(.22,1,.36,1) both; }
                .cal-blob { animation: cal-float 12s ease-in-out infinite; }
                .cal-today { animation: cal-glow 2.4s ease-in-out infinite; }
                @media (prefers-reduced-motion: reduce) {
                    .cal-slide-left, .cal-slide-right, .cal-fade-up, .cal-chip, .cal-blob, .cal-today { animation: none !important; }
                }
            `}</style>

            <div className="space-y-4 pb-20 sm:space-y-5 sm:pb-0">
                {/* ─── Hero ─────────────────────────────────────────────── */}
                <section className="relative overflow-hidden rounded-3xl bg-gradient-to-br from-indigo-600 via-violet-600 to-fuchsia-600 p-4 text-white shadow-xl shadow-indigo-500/20 sm:p-6">
                    <span className="cal-blob pointer-events-none absolute -top-16 -right-10 size-56 rounded-full bg-white/15 blur-3xl" />
                    <span
                        className="cal-blob pointer-events-none absolute -bottom-20 left-1/4 size-64 rounded-full bg-fuchsia-300/25 blur-3xl"
                        style={{ animationDelay: '-6s' }}
                    />
                    <div className="relative flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
                        <div className="min-w-0">
                            <p className="flex items-center gap-1.5 text-xs font-medium tracking-wide text-white/75 uppercase">
                                <Sparkles className="size-3.5" />
                                {t('Workspace calendar')}
                            </p>
                            <div className="mt-2 flex items-center gap-2">
                                <div className="flex shrink-0 items-center rounded-xl bg-white/15 p-0.5 backdrop-blur">
                                    <button type="button" onClick={() => navigate(-1)} className="rounded-lg p-1.5 transition hover:bg-white/20" aria-label={t('Previous')}>
                                        <ChevronLeft className="size-5" />
                                    </button>
                                    <button type="button" onClick={() => navigate(1)} className="rounded-lg p-1.5 transition hover:bg-white/20" aria-label={t('Next')}>
                                        <ChevronRight className="size-5" />
                                    </button>
                                </div>
                                <h2 key={periodLabel} className="cal-fade-up truncate text-xl font-bold tracking-tight sm:text-3xl">
                                    {periodLabel}
                                </h2>
                            </div>
                            <button
                                type="button"
                                onClick={goToToday}
                                className="mt-3 rounded-full bg-white/15 px-3 py-1 text-xs font-medium backdrop-blur transition hover:bg-white/25"
                            >
                                {t('Jump to today')}
                            </button>
                        </div>

                        <div className="grid grid-cols-3 gap-2 sm:gap-3 lg:w-[460px]">
                            <div className="rounded-2xl bg-white/10 p-3 ring-1 ring-white/20 backdrop-blur">
                                <p className="text-[10px] font-medium text-white/70 uppercase sm:text-xs">{t('This month')}</p>
                                <p className="mt-1 text-xl font-bold tabular-nums sm:text-2xl">{monthEvents.length}</p>
                                <p className="text-[10px] text-white/70 sm:text-xs">{t('entries')}</p>
                            </div>
                            <div className="rounded-2xl bg-white/10 p-3 ring-1 ring-white/20 backdrop-blur">
                                <p className="text-[10px] font-medium text-white/70 uppercase sm:text-xs">{t('Next 7 days')}</p>
                                <p className="mt-1 text-xl font-bold tabular-nums sm:text-2xl">{upcoming.length}</p>
                                <p className="text-[10px] text-white/70 sm:text-xs">{t('coming up')}</p>
                            </div>
                            <div className="min-w-0 rounded-2xl bg-white/10 p-3 ring-1 ring-white/20 backdrop-blur">
                                <p className="text-[10px] font-medium text-white/70 uppercase sm:text-xs">{t('Due this month')}</p>
                                {dueTotals.length === 0 ? (
                                    <p className="mt-1 text-xl font-bold sm:text-2xl">—</p>
                                ) : (
                                    dueTotals.slice(0, 2).map(([currency, total]) => (
                                        <p key={currency} className="mt-1 truncate text-sm font-bold tabular-nums sm:text-lg">
                                            {formatAmount(total, currency)}
                                        </p>
                                    ))
                                )}
                                <p className="text-[10px] text-white/70 sm:text-xs">
                                    {unpaidCount} {t('unpaid')}
                                </p>
                            </div>
                        </div>
                    </div>

                    <div className="relative mt-4 flex flex-wrap items-center gap-2">
                        {canManageEvents && (
                            <>
                                <button
                                    type="button"
                                    onClick={() => openCreateModal('event')}
                                    className="inline-flex items-center gap-1.5 rounded-xl bg-white px-3.5 py-2 text-sm font-semibold text-indigo-700 shadow-lg shadow-indigo-900/20 transition hover:-translate-y-0.5 hover:shadow-xl"
                                >
                                    <Plus className="size-4" />
                                    {t('Add Event')}
                                </button>
                                <button type="button" onClick={() => openCreateModal('payment')} className={`${glassButton} font-semibold`}>
                                    <Banknote className="size-4" />
                                    {t('Add Payment')}
                                </button>
                                <button type="button" onClick={() => openCreateModal('income')} className={`${glassButton} font-semibold`}>
                                    <TrendingUp className="size-4" />
                                    {t('Add Income')}
                                </button>
                            </>
                        )}
                        {canCreateGoogleMeet && (
                            <button type="button" onClick={() => setShowGoogleMeetModal(true)} className={`${glassButton} font-semibold`}>
                                <Video className="size-4" />
                                {t('Google Meet')}
                            </button>
                        )}
                        <div className="ml-auto flex items-center gap-2">
                            {googleCalendarEnabled && (
                                <Select value={calendarView} onValueChange={setCalendarView}>
                                    <SelectTrigger className="h-9 w-40 border-white/30 bg-white/15 text-white backdrop-blur">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="local">{t('Local Calendar')}</SelectItem>
                                        <SelectItem value="google">{t('Google Calendar')}</SelectItem>
                                    </SelectContent>
                                </Select>
                            )}
                            <button type="button" onClick={openPrintModal} className={glassButton} title={t('Print a period with the amounts due')}>
                                <Printer className="size-4" />
                                <span className="hidden sm:inline">{t('Print period')}</span>
                            </button>
                            <button type="button" onClick={exportPDF} className={glassButton} title={t('Download this month as PDF')}>
                                <Download className="size-4" />
                                <span className="hidden sm:inline">PDF</span>
                            </button>
                        </div>
                    </div>
                </section>

                {/* ─── Toolbar ─────────────────────────────────────────── */}
                <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div className="relative grid w-full grid-cols-4 rounded-2xl border border-gray-200 bg-white/80 p-1 shadow-sm backdrop-blur sm:w-auto dark:border-white/10 dark:bg-gray-900/80">
                        <span
                            className="absolute top-1 bottom-1 left-1 rounded-xl bg-gradient-to-r from-indigo-500 to-violet-600 shadow-md shadow-indigo-500/30 transition-transform duration-300 ease-out"
                            style={{ width: 'calc((100% - 0.5rem) / 4)', transform: `translateX(${viewIndex * 100}%)` }}
                        />
                        {VIEWS.map((view) => (
                            <button
                                key={view.key}
                                type="button"
                                onClick={() => setViewMode(view.key)}
                                aria-pressed={viewMode === view.key}
                                className={`relative z-[1] px-3 py-1.5 text-sm font-medium transition-colors sm:px-5 ${
                                    viewMode === view.key ? 'text-white' : 'text-gray-600 hover:text-gray-900 dark:text-gray-400 dark:hover:text-white'
                                }`}
                            >
                                {t(view.label)}
                            </button>
                        ))}
                    </div>

                    <div className="-mx-1 flex gap-1.5 overflow-x-auto px-1 pb-1 sm:pb-0" role="group" aria-label={t('Show on the calendar')}>
                        {CATEGORIES.map((category) => {
                            const off = hidden.includes(category.key);
                            return (
                                <button
                                    key={category.key}
                                    type="button"
                                    aria-pressed={!off}
                                    onClick={() => setHidden((current) => (off ? current.filter((key) => key !== category.key) : [...current, category.key]))}
                                    className={`inline-flex shrink-0 items-center gap-1.5 rounded-full border px-3 py-1.5 text-xs font-medium transition ${
                                        off
                                            ? 'border-dashed border-gray-300 text-gray-400 dark:border-white/15'
                                            : 'border-gray-200 bg-white text-gray-700 shadow-sm hover:shadow dark:border-white/10 dark:bg-gray-900 dark:text-gray-200'
                                    }`}
                                    title={off ? t('Show') : t('Hide')}
                                >
                                    <span className={`size-2 rounded-full transition ${off ? 'opacity-30' : ''}`} style={{ backgroundColor: category.colour }} />
                                    {t(category.label)}
                                    <span className="text-gray-400 tabular-nums">{counts[category.key]}</span>
                                </button>
                            );
                        })}
                    </div>
                </div>

                {/* ─── Calendar and side panel ─────────────────────────── */}
                <div className="grid gap-4 sm:gap-5 xl:grid-cols-[minmax(0,1fr)_340px]">
                    <div className="min-w-0 overflow-hidden rounded-3xl border border-gray-200/80 bg-white shadow-sm dark:border-white/10 dark:bg-gray-950">
                        {viewMode === 'month' && renderMonthView()}
                        {viewMode === 'week' && (
                            <div key={periodLabel} className={direction > 0 ? 'cal-slide-left' : 'cal-slide-right'}>
                                {renderWeekView()}
                            </div>
                        )}
                        {viewMode === 'day' && (
                            <div key={periodLabel} className={direction > 0 ? 'cal-slide-left' : 'cal-slide-right'}>
                                {renderTimeGrid([currentDate])}
                            </div>
                        )}
                        {viewMode === 'agenda' && renderAgendaView()}
                    </div>

                    <aside className="grid min-w-0 content-start gap-4 sm:grid-cols-2 sm:gap-5 xl:grid-cols-1">
                        <section className="rounded-3xl border border-gray-200/80 bg-white p-4 shadow-sm dark:border-white/10 dark:bg-gray-950">
                            <div className="flex items-start justify-between gap-2">
                                <div>
                                    <p className="text-xs font-medium tracking-wide text-indigo-600 uppercase dark:text-indigo-400">
                                        {sameDay(selectedDate, new Date()) ? t('Today') : selectedDate.toLocaleDateString('default', { weekday: 'long' })}
                                    </p>
                                    <h3 className="text-lg font-bold text-gray-900 dark:text-white">
                                        {selectedDate.toLocaleDateString('default', { day: 'numeric', month: 'long', year: 'numeric' })}
                                    </h3>
                                </div>
                                {canManageEvents && (
                                    <button
                                        type="button"
                                        onClick={() => openCreateModal('event', selectedDate)}
                                        className="inline-flex size-9 items-center justify-center rounded-xl bg-indigo-50 text-indigo-600 transition hover:scale-105 hover:bg-indigo-100 dark:bg-indigo-500/15 dark:text-indigo-300"
                                        aria-label={t('Add an event on this day')}
                                        title={t('Add an event on this day')}
                                    >
                                        <Plus className="size-4" />
                                    </button>
                                )}
                            </div>
                            <div key={dayKey(selectedDate)} className="cal-fade-up mt-3 space-y-0.5">
                                {selectedEvents.length === 0 ? (
                                    <p className="rounded-2xl border border-dashed border-gray-200 px-4 py-6 text-center text-sm text-gray-400 dark:border-white/10">
                                        {t('Nothing planned for this day.')}
                                    </p>
                                ) : (
                                    selectedEvents.map((event) => renderRow(event))
                                )}
                            </div>
                        </section>

                        <section className="rounded-3xl border border-gray-200/80 bg-white p-4 shadow-sm dark:border-white/10 dark:bg-gray-950">
                            <div className="flex items-center justify-between">
                                <h3 className="flex items-center gap-2 text-sm font-bold text-gray-900 dark:text-white">
                                    <span className="flex size-7 items-center justify-center rounded-lg bg-emerald-100 text-emerald-600 dark:bg-emerald-500/15 dark:text-emerald-300">
                                        <TrendingUp className="size-4" />
                                    </span>
                                    {t('Income in {{month}}', { month: currentDate.toLocaleString('default', { month: 'long' }) })}
                                </h3>
                                <span className="text-xs text-gray-400 tabular-nums">{monthIncome.length}</span>
                            </div>
                            <div className="mt-2 max-h-72 space-y-0.5 overflow-y-auto">
                                {monthIncome.length === 0 ? (
                                    <p className="py-4 text-center text-sm text-gray-400">{t('No income expected this month')}</p>
                                ) : (
                                    monthIncome.map((event) => renderRow(event, true))
                                )}
                            </div>
                            {(receivedTotals.length > 0 || balances.length > 0) && (
                                <div className="mt-3 grid grid-cols-2 gap-2">
                                    <div className="rounded-2xl bg-emerald-50 px-3 py-2.5 dark:bg-emerald-500/10">
                                        <p className="text-[11px] font-medium text-emerald-700 uppercase dark:text-emerald-300">{t('Received this month')}</p>
                                        {receivedTotals.length === 0 ? (
                                            <p className="text-base font-bold text-gray-900 dark:text-white">—</p>
                                        ) : (
                                            receivedTotals.map(([currency, total]) => (
                                                <p key={currency} className="truncate text-base font-bold text-gray-900 tabular-nums dark:text-white">
                                                    {formatAmount(total, currency)}
                                                </p>
                                            ))
                                        )}
                                    </div>
                                    <div
                                        className="rounded-2xl bg-gray-50 px-3 py-2.5 dark:bg-white/5"
                                        title={t('Everything received on the income calendar, less every payment marked paid')}
                                    >
                                        <p className="text-[11px] font-medium text-gray-600 uppercase dark:text-gray-300">{t('Money on hand')}</p>
                                        {balances.length === 0 ? (
                                            <p className="text-base font-bold text-gray-900 dark:text-white">—</p>
                                        ) : (
                                            balances.map(([currency, balance]) => (
                                                <p
                                                    key={currency}
                                                    className={`truncate text-base font-bold tabular-nums ${balance.on_hand < 0 ? 'text-red-600 dark:text-red-400' : 'text-gray-900 dark:text-white'}`}
                                                >
                                                    {formatAmount(balance.on_hand, currency)}
                                                </p>
                                            ))
                                        )}
                                    </div>
                                </div>
                            )}
                        </section>

                        <section className="rounded-3xl border border-gray-200/80 bg-white p-4 shadow-sm dark:border-white/10 dark:bg-gray-950">
                            <div className="flex items-center justify-between">
                                <h3 className="flex items-center gap-2 text-sm font-bold text-gray-900 dark:text-white">
                                    <span className="flex size-7 items-center justify-center rounded-lg bg-orange-100 text-orange-600 dark:bg-orange-500/15 dark:text-orange-300">
                                        <Banknote className="size-4" />
                                    </span>
                                    {t('Payments in {{month}}', { month: currentDate.toLocaleString('default', { month: 'long' }) })}
                                </h3>
                                <span className="text-xs text-gray-400 tabular-nums">{monthPayments.length}</span>
                            </div>
                            <div className="mt-2 max-h-72 space-y-0.5 overflow-y-auto">
                                {monthPayments.length === 0 ? (
                                    <p className="py-4 text-center text-sm text-gray-400">{t('No payments this month')}</p>
                                ) : (
                                    monthPayments.map((event) => renderRow(event, true))
                                )}
                            </div>
                            {dueTotals.length > 0 && (
                                <div className="mt-3 rounded-2xl bg-gradient-to-r from-orange-50 to-amber-50 px-3 py-2.5 dark:from-orange-500/10 dark:to-amber-500/10">
                                    <p className="text-[11px] font-medium text-orange-700 uppercase dark:text-orange-300">{t('Still due')}</p>
                                    {dueTotals.map(([currency, total]) => (
                                        <p key={currency} className="text-base font-bold text-gray-900 tabular-nums dark:text-white">
                                            {formatAmount(total, currency)}
                                        </p>
                                    ))}
                                </div>
                            )}
                        </section>

                        <section className="rounded-3xl border border-gray-200/80 bg-white p-4 shadow-sm sm:col-span-2 xl:col-span-1 dark:border-white/10 dark:bg-gray-950">
                            <h3 className="flex items-center gap-2 text-sm font-bold text-gray-900 dark:text-white">
                                <span className="flex size-7 items-center justify-center rounded-lg bg-indigo-100 text-indigo-600 dark:bg-indigo-500/15 dark:text-indigo-300">
                                    <Clock className="size-4" />
                                </span>
                                {t('Coming up this week')}
                            </h3>
                            <div className="mt-2 max-h-80 space-y-0.5 overflow-y-auto">
                                {upcoming.length === 0 ? (
                                    <p className="py-4 text-center text-sm text-gray-400">{t('Nothing in the next 7 days')}</p>
                                ) : (
                                    upcoming.slice(0, 12).map((event) => renderRow(event, true))
                                )}
                            </div>
                        </section>
                    </aside>
                </div>
            </div>

            {/* Phones: a floating add button. */}
            {canManageEvents && (
                <button
                    type="button"
                    onClick={() => openCreateModal('event')}
                    className="fixed right-5 bottom-5 z-40 inline-flex size-14 items-center justify-center rounded-2xl bg-gradient-to-br from-indigo-500 to-violet-600 text-white shadow-xl shadow-indigo-500/40 transition active:scale-95 sm:hidden"
                    aria-label={t('Add Event')}
                >
                    <Plus className="size-6" />
                </button>
            )}

            {/* ─── Event details ─────────────────────────────────────── */}
            <Dialog open={showModal} onOpenChange={setShowModal}>
                {selectedEvent && (
                    <CalendarEventView
                        event={selectedEvent}
                        onEdit={selectedEvent.type === 'calendar_event' && selectedEvent.can_edit ? () => openEditModal(selectedEvent) : undefined}
                        onDelete={selectedEvent.type === 'calendar_event' && selectedEvent.can_edit ? () => deleteEvent(selectedEvent) : undefined}
                    />
                )}
            </Dialog>

            {/* ─── Add / edit ────────────────────────────────────────── */}
            <Dialog open={showCreateModal} onOpenChange={setShowCreateModal}>
                <DialogContent className="max-h-[92vh] overflow-y-auto rounded-3xl sm:max-w-lg">
                    <DialogHeader>
                        <DialogTitle className="text-xl">
                            {editingId
                                ? eventForm.kind === 'payment'
                                    ? t('Edit Payment Reminder')
                                    : eventForm.kind === 'income'
                                      ? t('Edit Income')
                                      : t('Edit Calendar Event')
                                : eventForm.kind === 'payment'
                                  ? t('Add Payment Reminder')
                                  : eventForm.kind === 'income'
                                    ? t('Add Income')
                                    : t('Add Calendar Event')}
                        </DialogTitle>
                    </DialogHeader>
                    <form onSubmit={submitEvent} className="space-y-4">
                        <div className="relative grid grid-cols-3 rounded-2xl bg-gray-100 p-1 dark:bg-white/5" role="radiogroup" aria-label={t('Type')}>
                            <span
                                className="absolute top-1 bottom-1 left-1 rounded-xl bg-white shadow-sm transition-transform duration-300 ease-out dark:bg-gray-800"
                                style={{
                                    width: 'calc((100% - 0.5rem) / 3)',
                                    transform: `translateX(${{ event: 0, payment: 100, income: 200 }[eventForm.kind]}%)`,
                                }}
                            />
                            {(
                                [
                                    { key: 'event', label: t('Event'), icon: CalendarIcon },
                                    { key: 'payment', label: t('Payment'), icon: Banknote },
                                    { key: 'income', label: t('Income'), icon: TrendingUp },
                                ] as const
                            ).map(({ key, label, icon: Icon }) => (
                                <button
                                    key={key}
                                    type="button"
                                    role="radio"
                                    aria-checked={eventForm.kind === key}
                                    onClick={() => setEventForm((data) => ({ ...data, kind: key, end_at: key === 'event' ? data.end_at : data.start_at }))}
                                    className={`relative z-[1] flex items-center justify-center gap-1.5 rounded-xl px-3 py-2 text-sm font-semibold transition-colors ${
                                        eventForm.kind === key ? 'text-gray-900 dark:text-white' : 'text-gray-500'
                                    }`}
                                >
                                    <Icon className="size-4" />
                                    {label}
                                </button>
                            ))}
                        </div>

                        <div className="space-y-2">
                            <Label htmlFor="calendar-event-title">{t('Title')}</Label>
                            <Input
                                id="calendar-event-title"
                                value={eventForm.title}
                                onChange={(e) => setEventForm('title', e.target.value)}
                                maxLength={255}
                                required
                                placeholder={
                                    eventForm.kind === 'payment' ? t('e.g. Office rent') : eventForm.kind === 'income' ? t('e.g. Gold sale') : t('e.g. Team planning')
                                }
                            />
                            {eventErrors.title && <p className="text-destructive text-sm">{eventErrors.title}</p>}
                        </div>

                        {eventForm.kind !== 'event' && (
                            <div className="grid grid-cols-[1fr_6rem] gap-3">
                                <div className="space-y-2">
                                    <Label htmlFor="calendar-event-amount">{eventForm.kind === 'income' ? t('Expected amount (optional)') : t('Amount')}</Label>
                                    <Input
                                        id="calendar-event-amount"
                                        type="number"
                                        min="0"
                                        step="0.01"
                                        inputMode="decimal"
                                        value={eventForm.amount}
                                        onChange={(e) => setEventForm('amount', e.target.value)}
                                        required={eventForm.kind === 'payment'}
                                    />
                                    {eventErrors.amount && <p className="text-destructive text-sm">{eventErrors.amount}</p>}
                                </div>
                                <div className="space-y-2">
                                    <Label htmlFor="calendar-event-currency">{t('Currency')}</Label>
                                    <Input
                                        id="calendar-event-currency"
                                        value={eventForm.currency}
                                        onChange={(e) => setEventForm('currency', e.target.value.toUpperCase().slice(0, 3))}
                                        maxLength={3}
                                        placeholder="USD"
                                    />
                                    {eventErrors.currency && <p className="text-destructive text-sm">{eventErrors.currency}</p>}
                                </div>
                            </div>
                        )}
                        {eventForm.kind === 'income' && (
                            <p className="-mt-2 text-xs text-gray-500">
                                {t('On the day, open the entry and record what actually came in; the calendar then suggests what to pay.')}
                            </p>
                        )}

                        {eventForm.kind === 'payment' && (
                            <div className="space-y-2">
                                <Label htmlFor="calendar-event-priority">{t('Priority when income comes in')}</Label>
                                <Select value={eventForm.pay_priority} onValueChange={(value) => setEventForm('pay_priority', value)}>
                                    <SelectTrigger id="calendar-event-priority">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {Object.entries(payPriorities as Record<string, string>).map(([value, label]) => (
                                            <SelectItem key={value} value={value}>
                                                {value}. {t(label)}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                {eventErrors.pay_priority && <p className="text-destructive text-sm">{eventErrors.pay_priority}</p>}
                            </div>
                        )}

                        <div className={`grid grid-cols-1 gap-3 ${eventForm.kind !== 'event' ? '' : 'sm:grid-cols-2'}`}>
                            <div className="space-y-2">
                                <Label htmlFor="calendar-event-start">
                                    {eventForm.kind === 'payment' ? t('Due on') : eventForm.kind === 'income' ? t('Expected on') : t('Starts')}
                                </Label>
                                <Input
                                    id="calendar-event-start"
                                    type="datetime-local"
                                    value={eventForm.start_at}
                                    onChange={(e) => setEventForm('start_at', e.target.value)}
                                    required
                                />
                                {eventErrors.start_at && <p className="text-destructive text-sm">{eventErrors.start_at}</p>}
                            </div>
                            {eventForm.kind === 'event' && (
                                <div className="space-y-2">
                                    <Label htmlFor="calendar-event-end">{t('Ends')}</Label>
                                    <Input
                                        id="calendar-event-end"
                                        type="datetime-local"
                                        value={eventForm.end_at}
                                        min={eventForm.start_at}
                                        onChange={(e) => setEventForm('end_at', e.target.value)}
                                        required
                                    />
                                    {eventErrors.end_at && <p className="text-destructive text-sm">{eventErrors.end_at}</p>}
                                </div>
                            )}
                        </div>

                        <div className="space-y-2">
                            <Label htmlFor="calendar-event-description">{t('Notes')}</Label>
                            <Textarea
                                id="calendar-event-description"
                                value={eventForm.description}
                                onChange={(e) => setEventForm('description', e.target.value)}
                                maxLength={5000}
                                rows={3}
                            />
                            {eventErrors.description && <p className="text-destructive text-sm">{eventErrors.description}</p>}
                        </div>

                        <div className={`grid grid-cols-1 gap-3 ${eventForm.repeat !== 'none' ? 'sm:grid-cols-2' : ''}`}>
                            <div className="space-y-2">
                                <Label htmlFor="calendar-event-repeat">{t('Repeats')}</Label>
                                <Select value={eventForm.repeat} onValueChange={(value) => setEventForm('repeat', value)}>
                                    <SelectTrigger id="calendar-event-repeat">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {REPEAT_OPTIONS.map((option) => (
                                            <SelectItem key={option.value} value={option.value}>
                                                {t(option.label)}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                {eventErrors.repeat && <p className="text-destructive text-sm">{eventErrors.repeat}</p>}
                                {eventForm.repeat !== 'none' && (
                                    <div className="flex items-center gap-2 text-sm text-gray-600 dark:text-gray-300">
                                        <Label htmlFor="calendar-event-repeat-interval" className="font-normal">
                                            {t('Every')}
                                        </Label>
                                        <Input
                                            id="calendar-event-repeat-interval"
                                            type="number"
                                            min="1"
                                            max="365"
                                            value={eventForm.repeat_interval}
                                            onChange={(e) => setEventForm('repeat_interval', e.target.value)}
                                            className="h-8 w-20"
                                        />
                                        <span>{t(REPEAT_UNITS[eventForm.repeat] ?? 'days')}</span>
                                    </div>
                                )}
                                {eventErrors.repeat_interval && <p className="text-destructive text-sm">{eventErrors.repeat_interval}</p>}
                            </div>
                            {eventForm.repeat !== 'none' && (
                                <div className="space-y-2">
                                    <Label htmlFor="calendar-event-repeat-until">{t('Until (leave empty for no end)')}</Label>
                                    <Input
                                        id="calendar-event-repeat-until"
                                        type="date"
                                        value={eventForm.repeat_until}
                                        min={eventForm.start_at.slice(0, 10)}
                                        onChange={(e) => setEventForm('repeat_until', e.target.value)}
                                    />
                                    {eventErrors.repeat_until && <p className="text-destructive text-sm">{eventErrors.repeat_until}</p>}
                                </div>
                            )}
                        </div>
                        {editingId && eventForm.repeat !== 'none' && (
                            <p className="-mt-2 text-xs text-gray-500">{t('Changes here apply to every repeat. The dates above are the first one.')}</p>
                        )}

                        <div className="space-y-2">
                            <Label htmlFor="calendar-event-reminder">{t('Email me a reminder')}</Label>
                            <Select value={eventForm.remind_minutes} onValueChange={(value) => setEventForm('remind_minutes', value)}>
                                <SelectTrigger id="calendar-event-reminder">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {REMINDER_OPTIONS.map((option) => (
                                        <SelectItem key={option.value} value={option.value}>
                                            {t(option.label)}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            {eventErrors.remind_minutes && <p className="text-destructive text-sm">{eventErrors.remind_minutes}</p>}
                        </div>

                        <div className="space-y-2">
                            <span className="text-sm font-medium">{t('Colour')}</span>
                            <div className="flex flex-wrap items-center gap-2">
                                <button
                                    type="button"
                                    onClick={() => setEventForm('color', '')}
                                    className={`h-8 rounded-full border px-3 text-xs font-medium transition ${eventForm.color === '' ? 'ring-primary ring-2 ring-offset-2' : 'hover:bg-gray-50'}`}
                                >
                                    {t('Default')}
                                </button>
                                {(eventColours as string[]).map((colour) => (
                                    <button
                                        key={colour}
                                        type="button"
                                        onClick={() => setEventForm('color', colour)}
                                        className={`size-8 rounded-full border border-black/10 transition hover:scale-110 ${
                                            eventForm.color === colour ? 'scale-110 ring-2 ring-offset-2' : ''
                                        }`}
                                        style={{ backgroundColor: colour, ['--tw-ring-color' as string]: colour }}
                                        aria-label={colour}
                                        title={colour}
                                    >
                                        {eventForm.color === colour && <Check className="mx-auto size-4 text-white" />}
                                    </button>
                                ))}
                                <label className="text-muted-foreground flex items-center gap-1.5 text-xs" title={t('Any colour')}>
                                    <input
                                        type="color"
                                        value={eventForm.color || '#8b5cf6'}
                                        onChange={(e) => setEventForm('color', e.target.value)}
                                        className="h-8 w-10 cursor-pointer rounded-lg border bg-transparent p-0.5"
                                    />
                                    {t('Other')}
                                </label>
                            </div>
                            {eventErrors.color && <p className="text-destructive text-sm">{eventErrors.color}</p>}
                        </div>

                        {eventForm.kind === 'payment' && editingId && (
                            <label className="flex cursor-pointer items-center gap-2.5 rounded-2xl border border-emerald-200 bg-emerald-50/60 px-3 py-2.5 text-sm dark:border-emerald-500/30 dark:bg-emerald-500/10">
                                <input
                                    type="checkbox"
                                    checked={eventForm.is_paid}
                                    onChange={(e) => setEventForm('is_paid', e.target.checked)}
                                    className="size-4 accent-emerald-600"
                                />
                                {eventForm.repeat !== 'none' && eventForm.occurrence_date
                                    ? t('The {{date}} payment is paid (the other repeats stay due)', {
                                          date: new Date(`${eventForm.occurrence_date}T00:00:00`).toLocaleDateString(undefined, { day: 'numeric', month: 'short', year: 'numeric' }),
                                      })
                                    : t('Paid (no longer counted as due, no reminder sent)')}
                            </label>
                        )}

                        <div className="flex justify-end gap-2 pt-1">
                            <Button type="button" variant="outline" onClick={() => setShowCreateModal(false)}>
                                {t('Cancel')}
                            </Button>
                            <Button type="submit" disabled={savingEvent} className="bg-gradient-to-r from-indigo-500 to-violet-600 text-white hover:opacity-90">
                                {savingEvent
                                    ? t('Saving...')
                                    : editingId
                                      ? t('Save Changes')
                                      : eventForm.kind === 'payment'
                                        ? t('Save Payment')
                                        : eventForm.kind === 'income'
                                          ? t('Save Income')
                                          : t('Save Event')}
                            </Button>
                        </div>
                    </form>
                </DialogContent>
            </Dialog>

            {/* ─── Print a period ────────────────────────────────────── */}
            <Dialog open={showPrintModal} onOpenChange={setShowPrintModal}>
                <DialogContent className="rounded-3xl sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>{t('Print a period')}</DialogTitle>
                    </DialogHeader>
                    <form
                        className="space-y-4"
                        onSubmit={(e) => {
                            e.preventDefault();
                            window.open(route('task-calendar.print', printRange), '_blank', 'noopener');
                            setShowPrintModal(false);
                        }}
                    >
                        <p className="text-muted-foreground text-sm">{t('Lists everything on the calendar in the period, with the payments due and their totals.')}</p>
                        <div className="grid grid-cols-2 gap-3">
                            <div className="space-y-2">
                                <Label htmlFor="calendar-print-from">{t('From')}</Label>
                                <Input
                                    id="calendar-print-from"
                                    type="date"
                                    value={printRange.from}
                                    onChange={(e) => setPrintRange({ ...printRange, from: e.target.value })}
                                    required
                                />
                            </div>
                            <div className="space-y-2">
                                <Label htmlFor="calendar-print-to">{t('To')}</Label>
                                <Input
                                    id="calendar-print-to"
                                    type="date"
                                    min={printRange.from}
                                    value={printRange.to}
                                    onChange={(e) => setPrintRange({ ...printRange, to: e.target.value })}
                                    required
                                />
                            </div>
                        </div>
                        <div className="flex justify-end gap-2">
                            <Button type="button" variant="outline" onClick={() => setShowPrintModal(false)}>
                                {t('Cancel')}
                            </Button>
                            <Button type="submit" className="gap-1.5">
                                <Printer className="size-4" />
                                {t('Open printable view')}
                            </Button>
                        </div>
                    </form>
                </DialogContent>
            </Dialog>

            {canCreateGoogleMeet && (
                <GoogleMeetingModal
                    isOpen={showGoogleMeetModal}
                    onClose={() => setShowGoogleMeetModal(false)}
                    projects={projects}
                    members={members}
                    returnToCalendar
                />
            )}
        </PageTemplate>
    );
}
