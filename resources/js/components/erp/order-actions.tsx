import { ConfirmDialog } from '@/components/erp/form-dialog';
import { ActionButton, useConfirmDelete } from '@/components/erp/record-actions';
import { router } from '@inertiajs/react';
import { Ban, Eye, FileText, Send, Trash2, Truck } from 'lucide-react';
import { useState } from 'react';
import { route } from 'ziggy-js';

export type OrderFlags = {
    id: number;
    document_number: string;
    can_submit: boolean;
    can_deliver: boolean;
    can_invoice: boolean;
    can_cancel: boolean;
    can_delete: boolean;
};

/**
 * The buttons for one sales order. Deliver opens the order page at its delivery form;
 * invoicing bills what has gone out (and services) since the last invoice.
 */
export function OrderActions({
    order,
    canManage,
    showView = false,
    showDeliver = true,
    showLabels = false,
}: {
    order: OrderFlags;
    canManage: boolean;
    showView?: boolean;
    showDeliver?: boolean;
    showLabels?: boolean;
}) {
    const { askDelete, deleteDialog } = useConfirmDelete();
    const [confirmCancel, setConfirmCancel] = useState(false);
    const [busy, setBusy] = useState(false);

    const post = (url: string, after?: () => void) =>
        router.post(url, {}, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => (setBusy(false), after?.()) });

    return (
        <div className="flex flex-wrap items-center justify-end gap-1.5">
            {showView && <ActionButton icon={Eye} label="View" tone="view" href={route('erp.sales.orders.show', order.id)} showLabel={showLabels} />}
            {canManage && order.can_submit && (
                <ActionButton
                    icon={Send}
                    label="Submit for approval"
                    tone="edit"
                    disabled={busy}
                    onClick={() => post(route('erp.sales.orders.submit', order.id))}
                    showLabel={showLabels}
                />
            )}
            {canManage && showDeliver && order.can_deliver && (
                <ActionButton
                    icon={Truck}
                    label="Deliver"
                    tone="edit"
                    href={`${route('erp.sales.orders.show', order.id)}#deliver`}
                    showLabel={showLabels}
                />
            )}
            {canManage && order.can_invoice && (
                <ActionButton
                    icon={FileText}
                    label="Create invoice"
                    disabled={busy}
                    onClick={() => post(route('erp.sales.orders.invoice', order.id))}
                    showLabel={showLabels}
                />
            )}
            {canManage && order.can_cancel && (
                <ActionButton icon={Ban} label="Cancel order" tone="delete" onClick={() => setConfirmCancel(true)} showLabel={showLabels} />
            )}
            {canManage && order.can_delete && (
                <ActionButton
                    icon={Trash2}
                    label="Delete"
                    tone="delete"
                    showLabel={showLabels}
                    onClick={() =>
                        askDelete({
                            url: route('erp.sales.orders.destroy', order.id),
                            title: `Delete ${order.document_number}?`,
                            description: 'The order and its lines are removed. This cannot be undone.',
                        })
                    }
                />
            )}
            {deleteDialog}

            <ConfirmDialog
                open={confirmCancel}
                onClose={() => setConfirmCancel(false)}
                onConfirm={() => post(route('erp.sales.orders.cancel', order.id), () => setConfirmCancel(false))}
                busy={busy}
                icon={Ban}
                title={`Cancel ${order.document_number}?`}
                description="The order is kept for the record but nothing more can be delivered or invoiced from it. An approval that is still waiting is withdrawn."
                confirmLabel={busy ? 'Cancelling…' : 'Cancel order'}
                cancelLabel="Keep it"
            />
        </div>
    );
}
