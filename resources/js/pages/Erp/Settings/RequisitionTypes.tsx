import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { router, useForm, usePage } from '@inertiajs/react';
import { ArrowDown, ArrowUp, Plus, Save, Trash2 } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { route } from 'ziggy-js';

type TypeRow = {
    id: number;
    key: string;
    name: string;
    is_active: boolean;
    requisitions: number;
    workflow: string | null;
};

export default function RequisitionTypes({ types }: { types: TypeRow[] }) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const form = useForm({ name: '' });

    const add = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        form.post(route('erp.settings.requisition-types.store'), { preserveScroll: true, onSuccess: () => form.reset() });
    };

    return (
        <main className="mx-auto max-w-4xl space-y-6 p-4 sm:p-6">
            <header>
                <h1 className="text-2xl font-semibold">Requisition types</h1>
                <p className="text-muted-foreground mt-1 max-w-3xl text-sm">
                    The types people choose when they raise a requisition in this company. Rename a type, hide one you don’t use, or add your own.
                    Each type can have its own approval workflow: open{' '}
                    <a href={route('erp.approvals.workflows.index')} className="text-primary underline">
                        Approval workflows
                    </a>{' '}
                    and choose it under “Used for”. Types without their own workflow use the “all types” one.
                </p>
            </header>

            <form onSubmit={add} className="flex flex-wrap items-end gap-2 rounded-lg border p-3">
                <label className="min-w-60 flex-1 space-y-1 text-sm">
                    <span className="text-muted-foreground">New type</span>
                    <Input value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} maxLength={80} placeholder="e.g. Fuel" />
                </label>
                <Button type="submit" disabled={form.processing || !form.data.name.trim()}>
                    <Plus className="mr-1 h-4 w-4" /> Add type
                </Button>
                {form.errors.name && <p className="text-destructive w-full text-sm">{form.errors.name}</p>}
            </form>

            {errors.type && <p className="text-destructive rounded-md border border-red-300 p-2 text-sm">{errors.type}</p>}

            <ul className="divide-y rounded-lg border">
                {types.map((type, index) => (
                    <TypeItem key={type.id} type={type} first={index === 0} last={index === types.length - 1} />
                ))}
            </ul>
        </main>
    );
}

function TypeItem({ type, first, last }: { type: TypeRow; first: boolean; last: boolean }) {
    const [name, setName] = useState(type.name);
    const [busy, setBusy] = useState(false);
    const save = (patch: { is_active?: boolean; move?: 'up' | 'down' } = {}) => {
        setBusy(true);
        router.put(
            route('erp.settings.requisition-types.update', type.id),
            { name, is_active: patch.is_active ?? type.is_active, move: patch.move ?? null },
            { preserveScroll: true, onFinish: () => setBusy(false) },
        );
    };
    const remove = () => {
        if (!window.confirm(`Remove “${type.name}”?`)) return;
        router.delete(route('erp.settings.requisition-types.destroy', type.id), { preserveScroll: true });
    };

    return (
        <li className={`flex flex-wrap items-center gap-2 p-3 ${type.is_active ? '' : 'bg-muted/40'}`}>
            <div className="flex flex-col">
                <button
                    type="button"
                    aria-label="Move up"
                    disabled={first || busy}
                    onClick={() => save({ move: 'up' })}
                    className="disabled:opacity-30"
                >
                    <ArrowUp className="h-4 w-4" />
                </button>
                <button
                    type="button"
                    aria-label="Move down"
                    disabled={last || busy}
                    onClick={() => save({ move: 'down' })}
                    className="disabled:opacity-30"
                >
                    <ArrowDown className="h-4 w-4" />
                </button>
            </div>
            <div className="min-w-48 flex-1 space-y-1">
                <Input value={name} onChange={(e) => setName(e.target.value)} maxLength={80} />
                <p className="text-muted-foreground text-xs">
                    {type.requisitions} requisition{type.requisitions === 1 ? '' : 's'} ·{' '}
                    {type.workflow ? `approved by “${type.workflow}”` : 'uses the all-types workflow'}
                    {type.is_active ? '' : ' · hidden'}
                </p>
            </div>
            <label className="flex items-center gap-1 text-sm">
                <input type="checkbox" checked={type.is_active} disabled={busy} onChange={(e) => save({ is_active: e.target.checked })} />
                Offered
            </label>
            <Button size="sm" variant="outline" disabled={busy || name.trim() === '' || name === type.name} onClick={() => save()}>
                <Save className="mr-1 h-4 w-4" /> Save
            </Button>
            {type.requisitions === 0 && !type.workflow && (
                <Button size="sm" variant="ghost" className="text-destructive" onClick={remove} aria-label={`Remove ${type.name}`}>
                    <Trash2 className="h-4 w-4" />
                </Button>
            )}
        </li>
    );
}
