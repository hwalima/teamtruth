import { DialogContent, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Button } from '@/components/ui/button';
import { useTranslation } from 'react-i18next';
import { Calendar, CheckSquare, Clock, Flag, Layers, FileText, Link, Copy, FolderOpen, TrendingUp, Video, Banknote, Bell, Pencil, Repeat, Trash2, User, ListOrdered } from 'lucide-react';
import { toast } from '@/components/custom-toast';
import { usePage } from '@inertiajs/react';
import IncomePanel from './IncomePanel';

interface CalendarEventViewProps {
    event: any;
    /** Only passed for the viewer's own events (or for a super admin). */
    onEdit?: () => void;
    onDelete?: () => void;
}

const reminderLabel = (minutes: number | null | undefined) => {
    if (minutes === null || minutes === undefined) return null;
    if (minutes === 0) return 'At the start time';
    if (minutes < 60) return `${minutes} minutes before`;
    if (minutes < 1440) return `${minutes / 60} hour${minutes === 60 ? '' : 's'} before`;
    if (minutes === 10080) return '1 week before';
    return `${minutes / 1440} day${minutes === 1440 ? '' : 's'} before`;
};

export default function CalendarEventView({ event, onEdit, onDelete }: CalendarEventViewProps) {
    const { t } = useTranslation();
    const { payPriorities = {} } = usePage().props as any;

    const getTypeConfig = (type: string) => {
        switch (type) {
            case 'task': return { bg: 'bg-amber-500', light: 'bg-amber-50 dark:bg-amber-950/30', text: 'text-amber-700 dark:text-amber-300', label: 'Task', icon: CheckSquare };
            case 'meeting': return { bg: 'bg-blue-500', light: 'bg-blue-50 dark:bg-blue-950/30', text: 'text-blue-700 dark:text-blue-300', label: 'Zoom Meeting', icon: Video };
            case 'google_meeting': return { bg: 'bg-emerald-500', light: 'bg-emerald-50 dark:bg-emerald-950/30', text: 'text-emerald-700 dark:text-emerald-300', label: 'Google Meet', icon: Video };
            case 'calendar_event':
                if (event.kind === 'income') {
                    return { bg: 'bg-emerald-600', light: 'bg-emerald-50 dark:bg-emerald-950/30', text: 'text-emerald-700 dark:text-emerald-300', label: 'Income', icon: TrendingUp };
                }
                return event.kind === 'payment'
                    ? { bg: 'bg-amber-500', light: 'bg-amber-50 dark:bg-amber-950/30', text: 'text-amber-700 dark:text-amber-300', label: 'Payment reminder', icon: Banknote }
                    : { bg: 'bg-violet-500', light: 'bg-violet-50 dark:bg-violet-950/30', text: 'text-violet-700 dark:text-violet-300', label: 'Calendar Event', icon: Calendar };
            default: return { bg: 'bg-gray-500', light: 'bg-gray-50', text: 'text-gray-700', label: 'Event', icon: Calendar };
        }
    };

    const getPriorityConfig = (priority?: string) => {
        switch (priority?.toLowerCase()) {
            case 'high': case 'critical': return { bg: 'bg-red-100 dark:bg-red-950/40', text: 'text-red-700 dark:text-red-300', ring: 'ring-red-200 dark:ring-red-800' };
            case 'medium': return { bg: 'bg-amber-100 dark:bg-amber-950/40', text: 'text-amber-700 dark:text-amber-300', ring: 'ring-amber-200 dark:ring-amber-800' };
            case 'low': return { bg: 'bg-green-100 dark:bg-green-950/40', text: 'text-green-700 dark:text-green-300', ring: 'ring-green-200 dark:ring-green-800' };
            default: return { bg: 'bg-gray-100 dark:bg-gray-800', text: 'text-gray-700 dark:text-gray-300', ring: 'ring-gray-200 dark:ring-gray-700' };
        }
    };

    const getStageConfig = (stage?: string) => {
        const s = stage?.toLowerCase();
        if (s?.includes('done') || s?.includes('complete')) return { bg: 'bg-green-100 dark:bg-green-950/40', text: 'text-green-700 dark:text-green-300' };
        if (s?.includes('progress') || s?.includes('doing')) return { bg: 'bg-blue-100 dark:bg-blue-950/40', text: 'text-blue-700 dark:text-blue-300' };
        if (s?.includes('review')) return { bg: 'bg-purple-100 dark:bg-purple-950/40', text: 'text-purple-700 dark:text-purple-300' };
        if (s?.includes('blocked')) return { bg: 'bg-red-100 dark:bg-red-950/40', text: 'text-red-700 dark:text-red-300' };
        return { bg: 'bg-gray-100 dark:bg-gray-800', text: 'text-gray-700 dark:text-gray-300' };
    };

    const getStatusConfig = (status?: string) => {
        const s = status?.toLowerCase();
        if (s === 'held' || s === 'completed') return { bg: 'bg-green-100 dark:bg-green-950/40', text: 'text-green-700 dark:text-green-300' };
        if (s === 'not_held' || s === 'cancelled') return { bg: 'bg-red-100 dark:bg-red-950/40', text: 'text-red-700 dark:text-red-300' };
        return { bg: 'bg-blue-100 dark:bg-blue-950/40', text: 'text-blue-700 dark:text-blue-300' };
    };

    const typeConfig = getTypeConfig(event.type);
    const TypeIcon = typeConfig.icon;
    const isMeeting = event.type === 'meeting' || event.type === 'google_meeting';
    const isTask = event.type === 'task';
    const isCalendarEvent = event.type === 'calendar_event';

    return (
        <DialogContent className="max-w-lg max-h-[85vh] overflow-y-auto p-0 gap-0 rounded-2xl" onOpenAutoFocus={(e) => e.preventDefault()}>
            {/* Colored Header Bar */}
            <div
                className={`${typeConfig.bg} px-5 py-4 sm:px-6 sm:py-5`}
                style={isCalendarEvent && event.color ? { backgroundColor: event.color } : undefined}
            >
                <DialogHeader className="space-y-2">
                    <div className="flex items-start justify-between gap-3">
                        <div className="flex items-start gap-3 min-w-0">
                            <div className="p-2 bg-white/20 rounded-lg backdrop-blur-sm shrink-0">
                                <TypeIcon className="h-5 w-5 text-white" />
                            </div>
                            <div className="min-w-0">
                                <DialogTitle className="text-base sm:text-lg font-bold text-white leading-tight break-words">
                                    {event.title}
                                </DialogTitle>
                                <p className="text-white/80 text-xs sm:text-sm mt-0.5">{t(typeConfig.label)}</p>
                            </div>
                        </div>
                    </div>
                </DialogHeader>
            </div>

            {/* Body */}
            <div className="px-5 py-4 sm:px-6 sm:py-5 space-y-4">
                {/* Quick Info Pills */}
                <div className="flex flex-wrap gap-2">
                    {event.priority && (
                        <span className={`inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-xs font-medium ring-1 ring-inset ${getPriorityConfig(event.priority).bg} ${getPriorityConfig(event.priority).text} ${getPriorityConfig(event.priority).ring}`}>
                            <Flag className="w-3 h-3" />
                            {event.priority}
                        </span>
                    )}
                    {event.stage && (
                        <span className={`inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-xs font-medium ${getStageConfig(event.stage).bg} ${getStageConfig(event.stage).text}`}>
                            <Layers className="w-3 h-3" />
                            {event.stage}
                        </span>
                    )}
                    {event.status && isMeeting && (
                        <span className={`inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-xs font-medium ${getStatusConfig(event.status).bg} ${getStatusConfig(event.status).text}`}>
                            {event.status}
                        </span>
                    )}
                </div>

                {/* Details Grid */}
                <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    {event.parent_name && (
                        <div className="flex items-center gap-2.5 p-2.5 rounded-lg bg-gray-50 dark:bg-gray-900">
                            <FolderOpen className="w-4 h-4 text-gray-400 shrink-0" />
                            <div className="min-w-0">
                                <p className="text-[10px] text-gray-500 uppercase tracking-wider font-medium">{t('Project')}</p>
                                <p className="text-sm font-medium text-gray-900 dark:text-gray-100 truncate">{event.parent_name}</p>
                            </div>
                        </div>
                    )}

                    {isTask && event.start_date && (
                        <div className="flex items-center gap-2.5 p-2.5 rounded-lg bg-gray-50 dark:bg-gray-900">
                            <Calendar className="w-4 h-4 text-gray-400 shrink-0" />
                            <div>
                                <p className="text-[10px] text-gray-500 uppercase tracking-wider font-medium">{t('Start Date')}</p>
                                <p className="text-sm font-medium text-gray-900 dark:text-gray-100">
                                    {new Date(event.start_date).toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' })}
                                </p>
                            </div>
                        </div>
                    )}

                    {isTask && event.due_date && (
                        <div className="flex items-center gap-2.5 p-2.5 rounded-lg bg-gray-50 dark:bg-gray-900">
                            <Clock className="w-4 h-4 text-gray-400 shrink-0" />
                            <div>
                                <p className="text-[10px] text-gray-500 uppercase tracking-wider font-medium">{t('Due Date')}</p>
                                <p className="text-sm font-medium text-gray-900 dark:text-gray-100">
                                    {new Date(event.due_date).toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' })}
                                </p>
                            </div>
                        </div>
                    )}

                    {isMeeting && event.start_time && (
                        <div className="flex items-center gap-2.5 p-2.5 rounded-lg bg-gray-50 dark:bg-gray-900">
                            <Clock className="w-4 h-4 text-gray-400 shrink-0" />
                            <div>
                                <p className="text-[10px] text-gray-500 uppercase tracking-wider font-medium">{t('Time')}</p>
                                <p className="text-sm font-medium text-gray-900 dark:text-gray-100">
                                    {new Date(event.start_time).toLocaleString('en-US', { month: 'short', day: 'numeric', hour: '2-digit', minute: '2-digit' })}
                                </p>
                            </div>
                        </div>
                    )}

                    {isMeeting && event.duration && (
                        <div className="flex items-center gap-2.5 p-2.5 rounded-lg bg-gray-50 dark:bg-gray-900">
                            <Clock className="w-4 h-4 text-gray-400 shrink-0" />
                            <div>
                                <p className="text-[10px] text-gray-500 uppercase tracking-wider font-medium">{t('Duration')}</p>
                                <p className="text-sm font-medium text-gray-900 dark:text-gray-100">{event.duration} {t('minutes')}</p>
                            </div>
                        </div>
                    )}

                    {isCalendarEvent && event.start && (
                        <div className="flex items-center gap-2.5 p-2.5 rounded-lg bg-gray-50 dark:bg-gray-900">
                            <Clock className="w-4 h-4 text-gray-400 shrink-0" />
                            <div>
                                <p className="text-[10px] text-gray-500 uppercase tracking-wider font-medium">{t(event.kind === 'payment' ? 'Due' : event.kind === 'income' ? 'Expected on' : 'Starts')}</p>
                                <p className="text-sm font-medium text-gray-900 dark:text-gray-100">
                                    {new Date(event.start).toLocaleString('en-US', { month: 'short', day: 'numeric', year: 'numeric', hour: '2-digit', minute: '2-digit' })}
                                </p>
                            </div>
                        </div>
                    )}

                    {isCalendarEvent && event.kind === 'payment' && event.amount !== null && event.amount !== undefined && (
                        <div className="flex items-center gap-2.5 p-2.5 rounded-lg bg-gray-50 dark:bg-gray-900">
                            <Banknote className="w-4 h-4 text-gray-400 shrink-0" />
                            <div>
                                <p className="text-[10px] text-gray-500 uppercase tracking-wider font-medium">{t('Amount')}</p>
                                <p className="text-sm font-semibold tabular-nums text-gray-900 dark:text-gray-100">
                                    {[event.currency, Number(event.amount).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })].filter(Boolean).join(' ')}
                                    <span className={`ml-2 rounded-full px-2 py-0.5 text-[10px] font-medium ${event.is_paid ? 'bg-green-100 text-green-700 dark:bg-green-950/40 dark:text-green-300' : 'bg-amber-100 text-amber-700 dark:bg-amber-950/40 dark:text-amber-300'}`}>
                                        {event.is_paid ? t('Paid') : t('Due')}
                                    </span>
                                </p>
                            </div>
                        </div>
                    )}

                    {isCalendarEvent && event.kind === 'payment' && event.pay_priority && (
                        <div className="flex items-center gap-2.5 p-2.5 rounded-lg bg-gray-50 dark:bg-gray-900">
                            <ListOrdered className="w-4 h-4 text-gray-400 shrink-0" />
                            <div className="min-w-0">
                                <p className="text-[10px] text-gray-500 uppercase tracking-wider font-medium">{t('Priority')}</p>
                                <p className="text-sm font-medium text-gray-900 dark:text-gray-100 truncate">
                                    {event.pay_priority}. {t(payPriorities[event.pay_priority] ?? 'Other')}
                                </p>
                            </div>
                        </div>
                    )}

                    {isCalendarEvent && event.kind === 'income' && event.amount !== null && event.amount !== undefined && (
                        <div className="flex items-center gap-2.5 p-2.5 rounded-lg bg-gray-50 dark:bg-gray-900">
                            <Banknote className="w-4 h-4 text-gray-400 shrink-0" />
                            <div>
                                <p className="text-[10px] text-gray-500 uppercase tracking-wider font-medium">{t('Expected')}</p>
                                <p className="text-sm font-semibold tabular-nums text-gray-900 dark:text-gray-100">
                                    {[event.currency, Number(event.amount).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })].filter(Boolean).join(' ')}
                                </p>
                            </div>
                        </div>
                    )}

                    {isCalendarEvent && event.owner_name && (
                        <div className="flex items-center gap-2.5 p-2.5 rounded-lg bg-gray-50 dark:bg-gray-900">
                            <User className="w-4 h-4 text-gray-400 shrink-0" />
                            <div className="min-w-0">
                                <p className="text-[10px] text-gray-500 uppercase tracking-wider font-medium">{t('Added by')}</p>
                                <p className="text-sm font-medium text-gray-900 dark:text-gray-100 truncate">{event.owner_name}</p>
                            </div>
                        </div>
                    )}

                    {isCalendarEvent && event.repeat_label && (
                        <div className="flex items-center gap-2.5 p-2.5 rounded-lg bg-gray-50 dark:bg-gray-900">
                            <Repeat className="w-4 h-4 text-gray-400 shrink-0" />
                            <div>
                                <p className="text-[10px] text-gray-500 uppercase tracking-wider font-medium">{t('Repeats')}</p>
                                <p className="text-sm font-medium text-gray-900 dark:text-gray-100">{event.repeat_label}</p>
                            </div>
                        </div>
                    )}

                    {isCalendarEvent && reminderLabel(event.remind_minutes) && (
                        <div className="flex items-center gap-2.5 p-2.5 rounded-lg bg-gray-50 dark:bg-gray-900">
                            <Bell className="w-4 h-4 text-gray-400 shrink-0" />
                            <div>
                                <p className="text-[10px] text-gray-500 uppercase tracking-wider font-medium">{t('Email reminder')}</p>
                                <p className="text-sm font-medium text-gray-900 dark:text-gray-100">{t(reminderLabel(event.remind_minutes) as string)}</p>
                            </div>
                        </div>
                    )}

                    {isCalendarEvent && event.end && event.kind !== 'payment' && (
                        <div className="flex items-center gap-2.5 p-2.5 rounded-lg bg-gray-50 dark:bg-gray-900">
                            <Clock className="w-4 h-4 text-gray-400 shrink-0" />
                            <div>
                                <p className="text-[10px] text-gray-500 uppercase tracking-wider font-medium">{t('Ends')}</p>
                                <p className="text-sm font-medium text-gray-900 dark:text-gray-100">
                                    {new Date(event.end).toLocaleString('en-US', { month: 'short', day: 'numeric', year: 'numeric', hour: '2-digit', minute: '2-digit' })}
                                </p>
                            </div>
                        </div>
                    )}
                </div>

                {isCalendarEvent && event.kind === 'income' && event.event_id && event.occurrence_date && (
                    <IncomePanel key={`${event.event_id}-${event.occurrence_date}`} event={event} />
                )}

                {/* Progress Bar */}
                {isTask && event.progress !== undefined && (
                    <div className="p-3 rounded-lg bg-gray-50 dark:bg-gray-900">
                        <div className="flex items-center justify-between mb-1.5">
                            <span className="text-xs font-medium text-gray-600 dark:text-gray-400 flex items-center gap-1.5">
                                <TrendingUp className="w-3.5 h-3.5" />
                                {t('Progress')}
                            </span>
                            <span className="text-xs font-bold text-gray-900 dark:text-gray-100">{event.progress || 0}%</span>
                        </div>
                        <div className="w-full bg-gray-200 dark:bg-gray-700 rounded-full h-2 overflow-hidden">
                            <div
                                className="h-full rounded-full bg-gradient-to-r from-blue-500 to-blue-600 transition-all duration-500"
                                style={{ width: `${event.progress || 0}%` }}
                            />
                        </div>
                    </div>
                )}

                {/* Description */}
                {event.description && (
                    <div className="p-3 rounded-lg bg-gray-50 dark:bg-gray-900">
                        <p className="text-[10px] text-gray-500 uppercase tracking-wider font-medium flex items-center gap-1.5 mb-1.5">
                            <FileText className="w-3.5 h-3.5" />
                            {t('Description')}
                        </p>
                        <p className="text-sm text-gray-700 dark:text-gray-300 whitespace-pre-wrap leading-relaxed">
                            {event.description.replace(/<[^>]*>/g, '')}
                        </p>
                    </div>
                )}

                {/* Meeting URLs */}
                {isMeeting && (event.join_url || event.start_url) && (
                    <div className="space-y-2 pt-2 border-t border-gray-100 dark:border-gray-800">
                        <p className="text-[10px] text-gray-500 uppercase tracking-wider font-medium flex items-center gap-1.5">
                            <Link className="w-3.5 h-3.5" />
                            {t('Meeting Links')}
                        </p>
                        {event.join_url && (
                            <div className="flex items-center gap-2 p-2.5 rounded-lg bg-blue-50 dark:bg-blue-950/30 border border-blue-200 dark:border-blue-800">
                                <div className="flex-1 min-w-0">
                                    <p className="text-[10px] text-blue-600 dark:text-blue-400 font-medium">{t('Join URL')}</p>
                                    <p className="text-xs text-blue-800 dark:text-blue-300 font-mono truncate">{event.join_url}</p>
                                </div>
                                <Button
                                    variant="ghost"
                                    size="sm"
                                    onClick={() => {
                                        navigator.clipboard.writeText(event.join_url);
                                        toast.success(t('Copied to clipboard'));
                                    }}
                                    className="h-7 w-7 p-0 text-blue-600 hover:bg-blue-100 dark:hover:bg-blue-900 shrink-0"
                                >
                                    <Copy className="h-3.5 w-3.5" />
                                </Button>
                            </div>
                        )}
                        {event.start_url && (
                            <div className="flex items-center gap-2 p-2.5 rounded-lg bg-green-50 dark:bg-green-950/30 border border-green-200 dark:border-green-800">
                                <div className="flex-1 min-w-0">
                                    <p className="text-[10px] text-green-600 dark:text-green-400 font-medium">{t('Host URL')}</p>
                                    <p className="text-xs text-green-800 dark:text-green-300 font-mono truncate">{event.start_url}</p>
                                </div>
                                <Button
                                    variant="ghost"
                                    size="sm"
                                    onClick={() => {
                                        navigator.clipboard.writeText(event.start_url);
                                        toast.success(t('Copied to clipboard'));
                                    }}
                                    className="h-7 w-7 p-0 text-green-600 hover:bg-green-100 dark:hover:bg-green-900 shrink-0"
                                >
                                    <Copy className="h-3.5 w-3.5" />
                                </Button>
                            </div>
                        )}
                    </div>
                )}

                {isCalendarEvent && (onEdit || onDelete) && (
                    <div className="flex justify-end gap-2 border-t pt-4">
                        {onDelete && (
                            <Button variant="outline" size="sm" onClick={onDelete} className="gap-1.5 text-destructive hover:text-destructive">
                                <Trash2 className="h-3.5 w-3.5" />
                                {t('Delete')}
                            </Button>
                        )}
                        {onEdit && (
                            <Button size="sm" onClick={onEdit} className="gap-1.5">
                                <Pencil className="h-3.5 w-3.5" />
                                {t('Edit')}
                            </Button>
                        )}
                    </div>
                )}
            </div>
        </DialogContent>
    );
}
