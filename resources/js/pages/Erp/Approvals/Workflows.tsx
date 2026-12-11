import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { router, usePage } from '@inertiajs/react';
import {
    addEdge,
    Background,
    type Connection,
    Controls,
    type Edge,
    Handle,
    MarkerType,
    type Node,
    type NodeProps,
    Position,
    ReactFlow,
    ReactFlowProvider,
    useEdgesState,
    useNodesState,
} from '@xyflow/react';
import '@xyflow/react/dist/style.css';
import { ArrowRight, Building2, CheckCircle2, ChevronDown, CornerUpLeft, Flag, History, Link2, Plus, Save, Trash2, UserRound, Users } from 'lucide-react';
import { useCallback, useMemo, useState } from 'react';
import { route } from 'ziggy-js';

type Kind = 'approve' | 'send_back' | 'forward';
type ApproverType = 'user' | 'users' | 'role' | 'department_head';
type Condition = { requisition_type?: string; min_amount?: string; max_amount?: string };

type GraphNode = {
    key: string;
    name: string;
    approver_type: ApproverType;
    approver_ids: number[];
    role: string | null;
    require_all: boolean;
    sla_hours: number | null;
    min_amount: string | null;
    max_amount: string | null;
    condition: Condition;
    x: number | null;
    y: number | null;
};
type GraphLink = { from: string; to: string; kind: Kind; label: string | null; condition: Condition };

type LegacyStep = {
    step_order: number;
    approver_type: 'user' | 'role';
    approver_id: string;
    min_amount: string | null;
    max_amount: string | null;
    require_all: boolean;
    sla_hours: number | null;
    condition_json: Record<string, string> | null;
};
type Workflow = {
    id: number;
    name: string;
    approvable_type: string;
    applies_to: string | null;
    currency_code: string | null;
    is_active: boolean;
    is_map: boolean;
    version: number;
    has_requests: boolean;
    linked_company_ids: number[];
    steps: LegacyStep[];
    graph: { nodes: GraphNode[]; links: GraphLink[] } | null;
};
type Member = { id: number; name: string; email: string; role: string };
type RoleOption = { slug: string; name: string; holders: number };
type Props = {
    workflows: Workflow[];
    members: Member[];
    roles: RoleOption[];
    currencies: { code: string; name: string }[];
    documentTypes: Record<string, string>;
    requisitionTypes: Record<string, string>;
    canManageTypes?: boolean;
    shareTargets: { id: number; name: string }[];
};

/** Which documents a workflow is for: the document kind and, for requisitions, optionally one type. */
const isRequisition = (type: string) => type.endsWith('\\Requisition');
const usedForLabel = (
    w: { approvable_type: string; applies_to: string | null },
    documentTypes: Record<string, string>,
    requisitionTypes: Record<string, string>,
) => {
    const base = documentTypes[w.approvable_type] ?? w.approvable_type.split('\\').pop() ?? '';
    if (!isRequisition(w.approvable_type)) return base;
    return w.applies_to ? `${base} – ${requisitionTypes[w.applies_to] ?? w.applies_to}` : `${base} – all types`;
};

/** What an office box carries on the canvas. */
type OfficeData = GraphNode & { who: string; conditionText: string };
type LineData = { kind: Kind; condition: Condition; label: string | null };

const FIXED = { start: 'start', done: 'done', requester: 'requester' } as const;
const KIND_LABEL: Record<Kind, string> = { approve: 'Approve → next', send_back: 'Send back', forward: 'Forward' };
const KIND_COLOR: Record<Kind, string> = { approve: '#16a34a', send_back: '#d97706', forward: '#2563eb' };

export default function Workflows(props: Props) {
    const [openId, setOpenId] = useState<number | 'new' | null>(() => props.workflows.find((w) => w.is_active && w.is_map)?.id ?? null);
    const open = typeof openId === 'number' ? props.workflows.find((w) => w.id === openId) : undefined;

    return (
        <main className="mx-auto max-w-7xl space-y-6 p-4 sm:p-6">
            <header className="flex flex-wrap items-end justify-between gap-3">
                <div>
                    <h1 className="text-2xl font-semibold">Approval workflows</h1>
                    <p className="text-muted-foreground mt-1 max-w-3xl text-sm">
                        Draw who approves what. Each box is an office (a person, a few people, a role or the requester’s head of department). Drag
                        from the dot on the right of a box to another box to draw a line. Green lines are the normal route when an office approves;
                        amber lines let an office send a document back; blue lines let it forward the document to another office.
                    </p>
                </div>
                <Button onClick={() => setOpenId('new')}>
                    <Plus className="mr-1 h-4 w-4" /> New workflow
                </Button>
            </header>

            <WorkflowList
                workflows={props.workflows}
                documentTypes={props.documentTypes}
                requisitionTypes={props.requisitionTypes}
                openId={openId}
                onOpen={setOpenId}
            />

            {openId !== null && (
                <ReactFlowProvider key={String(openId)}>
                    <Builder {...props} workflow={open} onClose={() => setOpenId(null)} />
                </ReactFlowProvider>
            )}
        </main>
    );
}

function WorkflowList({
    workflows,
    documentTypes,
    requisitionTypes,
    openId,
    onOpen,
}: {
    workflows: Workflow[];
    documentTypes: Record<string, string>;
    requisitionTypes: Record<string, string>;
    openId: number | 'new' | null;
    onOpen: (id: number) => void;
}) {
    const [expanded, setExpanded] = useState<Record<string, boolean>>({});
    // Versions of one map (same name and use) show as one card: the one in use,
    // or the newest, with the older versions folded underneath.
    const families = useMemo(() => {
        const groups = new Map<string, Workflow[]>();
        for (const w of workflows) {
            const key = [w.approvable_type, w.applies_to ?? '', w.name.trim().toLowerCase()].join('|');
            groups.set(key, [...(groups.get(key) ?? []), w]);
        }
        return [...groups.entries()].map(([key, versions]) => {
            const sorted = [...versions].sort((a, b) => b.version - a.version || b.id - a.id);
            const head = sorted.find((w) => w.is_active) ?? sorted[0];
            return { key, head, older: sorted.filter((w) => w.id !== head.id) };
        });
    }, [workflows]);

    if (workflows.length === 0) {
        return <p className="text-muted-foreground rounded-md border p-4 text-sm">No workflows yet. Press “New workflow” to draw the first one.</p>;
    }

    return (
        <ul className="grid items-start gap-3 sm:grid-cols-2 lg:grid-cols-3">
            {families.map(({ key, head: w, older }) => (
                <li key={key}>
                    <button
                        type="button"
                        onClick={() => onOpen(w.id)}
                        className={`w-full rounded-lg border p-3 text-left transition hover:shadow-sm ${openId === w.id ? 'border-primary ring-primary/30 ring-2' : ''}`}
                    >
                        <div className="flex items-start justify-between gap-2">
                            <span className="font-medium">{w.name}</span>
                            <span
                                className={`shrink-0 rounded-full px-2 py-0.5 text-xs ${w.is_active ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-200' : 'bg-muted text-muted-foreground'}`}
                            >
                                {w.is_active ? 'In use' : 'Off'}
                            </span>
                        </div>
                        <p className="text-muted-foreground mt-1 text-xs">
                            {usedForLabel(w, documentTypes, requisitionTypes)} · {w.steps.length} office
                            {w.steps.length === 1 ? '' : 's'}
                            {w.version > 1 || older.length > 0 ? ` · version ${w.version}` : ''}
                            {w.is_map ? '' : ' · simple list'}
                        </p>
                        {w.linked_company_ids.length > 0 && (
                            <p className="mt-1 flex items-center gap-1 text-xs text-blue-700 dark:text-blue-300">
                                <Link2 className="h-3 w-3" /> Group map · also in {w.linked_company_ids.length} other compan
                                {w.linked_company_ids.length === 1 ? 'y' : 'ies'}
                            </p>
                        )}
                    </button>
                    {older.length > 0 && (
                        <div className="mt-1 px-1">
                            <button
                                type="button"
                                onClick={() => setExpanded((e) => ({ ...e, [key]: !e[key] }))}
                                aria-expanded={Boolean(expanded[key])}
                                className="text-muted-foreground hover:text-foreground flex items-center gap-1 text-xs"
                            >
                                <History className="h-3 w-3" />
                                {older.length} older version{older.length === 1 ? '' : 's'}
                                <ChevronDown className={`h-3 w-3 transition ${expanded[key] ? 'rotate-180' : ''}`} />
                            </button>
                            {expanded[key] && (
                                <ul className="mt-1 space-y-1">
                                    {older.map((o) => (
                                        <li key={o.id}>
                                            <button
                                                type="button"
                                                onClick={() => onOpen(o.id)}
                                                className={`hover:bg-muted flex w-full items-center justify-between gap-2 rounded-md border px-2 py-1 text-left text-xs ${openId === o.id ? 'border-primary' : ''}`}
                                            >
                                                <span>Version {o.version}</span>
                                                <span className="text-muted-foreground">
                                                    {o.is_active ? 'In use' : 'Off'}
                                                    {o.has_requests ? ' · holds past approvals' : ''}
                                                </span>
                                            </button>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </div>
                    )}
                </li>
            ))}
        </ul>
    );
}

/** A new workflow starts as Raised → one office → Approved, ready to edit. */
function starterGraph(): { nodes: GraphNode[]; links: GraphLink[] } {
    return {
        nodes: [
            {
                key: 'n1',
                name: 'First office',
                approver_type: 'users',
                approver_ids: [],
                role: null,
                require_all: false,
                sla_hours: null,
                min_amount: null,
                max_amount: null,
                condition: {},
                x: 300,
                y: 110,
            },
        ],
        links: [
            { from: FIXED.start, to: 'n1', kind: 'approve', label: null, condition: {} },
            { from: 'n1', to: FIXED.done, kind: 'approve', label: null, condition: {} },
        ],
    };
}

/** A straight list made before maps existed, drawn as offices in a row. */
function legacyGraph(w: Workflow): { nodes: GraphNode[]; links: GraphLink[] } {
    const steps = [...w.steps].sort((a, b) => a.step_order - b.step_order);
    const nodes = steps.map(
        (s, i): GraphNode => ({
            key: `s${i + 1}`,
            name: `Step ${s.step_order}`,
            approver_type: s.approver_type,
            approver_ids: s.approver_type === 'user' ? [Number(s.approver_id)] : [],
            role: s.approver_type === 'role' ? s.approver_id : null,
            require_all: s.require_all,
            sla_hours: s.sla_hours,
            min_amount: s.min_amount,
            max_amount: s.max_amount,
            condition: (s.condition_json ?? {}) as Condition,
            x: 220 + i * 240,
            y: 120,
        }),
    );
    const keys = [FIXED.start, ...nodes.map((n) => n.key), FIXED.done];
    const links = keys.slice(1).map((to, i): GraphLink => ({ from: keys[i], to, kind: 'approve', label: null, condition: {} }));

    return { nodes, links };
}

function Builder({
    workflow,
    members,
    roles,
    currencies,
    documentTypes,
    requisitionTypes,
    canManageTypes,
    shareTargets,
    onClose,
}: Props & { workflow?: Workflow; onClose: () => void }) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const graph = workflow ? (workflow.graph ?? legacyGraph(workflow)) : starterGraph();
    const [meta, setMeta] = useState({
        name: workflow?.name ?? 'Requisition approvals',
        approvable_type: workflow?.approvable_type ?? Object.keys(documentTypes)[0],
        applies_to: workflow?.applies_to ?? '',
        currency_code: workflow?.currency_code ?? '',
        is_active: workflow?.is_active ?? true,
    });
    const [lineKind, setLineKind] = useState<Kind>('approve');
    const [selected, setSelected] = useState<{ type: 'node' | 'edge'; id: string } | null>(null);
    const [saving, setSaving] = useState(false);

    const describe = useCallback(
        (n: GraphNode): OfficeData => {
            const names = n.approver_ids.map((id) => members.find((m) => m.id === id)?.name ?? `#${id}`);
            const who =
                n.approver_type === 'department_head'
                    ? 'Head of the requester’s department'
                    : n.approver_type === 'role'
                      ? `Anyone with role: ${roles.find((r) => r.slug === n.role)?.name ?? n.role ?? '—'}`
                      : names.length === 0
                        ? 'Nobody chosen yet'
                        : names.length === 1
                          ? names[0]
                          : `${n.require_all ? 'All of' : 'Any of'}: ${names.join(', ')}`;
            const parts: string[] = [];
            if (n.condition.requisition_type) parts.push(`Only ${requisitionTypes[n.condition.requisition_type] ?? n.condition.requisition_type}`);
            if (n.min_amount || n.max_amount) parts.push(`Amount ${n.min_amount || '0'} – ${n.max_amount || 'any'}`);

            return { ...n, who, conditionText: parts.join(' · ') };
        },
        [members, roles, requisitionTypes],
    );

    const initialNodes = useMemo<Node[]>(() => {
        const offices: Node[] = graph.nodes.map((n, i) => ({
            id: n.key,
            type: 'office',
            position: { x: n.x ?? 220 + i * 240, y: n.y ?? 120 },
            data: describe(n),
        }));
        const maxX = Math.max(700, ...offices.map((n) => n.position.x + 260));
        const fixed: Node[] = [
            { id: FIXED.start, type: 'terminal', position: { x: 0, y: 130 }, data: { label: 'Raised', tone: 'start' }, deletable: false },
            { id: FIXED.done, type: 'terminal', position: { x: maxX, y: 130 }, data: { label: 'Approved', tone: 'done' }, deletable: false },
            {
                id: FIXED.requester,
                type: 'terminal',
                position: { x: maxX / 2, y: 340 },
                data: { label: 'Back to requester', tone: 'back' },
                deletable: false,
            },
        ];

        return [...fixed, ...offices];
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);
    const initialEdges = useMemo<Edge[]>(
        () => graph.links.map((l, i) => lineEdge(`e${i}`, l.from, l.to, l.kind, l.label, l.condition, requisitionTypes)),
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [],
    );

    const [nodes, setNodes, onNodesChange] = useNodesState(initialNodes);
    const [edges, setEdges, onEdgesChange] = useEdgesState(initialEdges);
    const nodeTypes = useMemo(() => ({ office: OfficeNode, terminal: TerminalNode }), []);

    const onConnect = useCallback(
        (c: Connection) => {
            if (!c.source || !c.target || c.source === c.target) return;
            const kind: Kind = c.source === FIXED.start ? 'approve' : c.target === FIXED.done ? 'approve' : lineKind;
            setEdges((eds) => addEdge(lineEdge(`e${Date.now()}`, c.source, c.target, kind, null, {}, requisitionTypes), eds));
        },
        [lineKind, setEdges, requisitionTypes],
    );

    const addOffice = () => {
        const key = `n${Date.now()}`;
        const office: GraphNode = {
            key,
            name: 'New office',
            approver_type: 'users',
            approver_ids: [],
            role: null,
            require_all: false,
            sla_hours: null,
            min_amount: null,
            max_amount: null,
            condition: {},
            x: 260 + (nodes.length % 4) * 70,
            y: -40 + (nodes.length % 3) * 70,
        };
        setNodes((ns) => [...ns, { id: key, type: 'office', position: { x: office.x!, y: office.y! }, data: describe(office) }]);
        setSelected({ type: 'node', id: key });
    };

    const updateOffice = (id: string, patch: Partial<GraphNode>) =>
        setNodes((ns) => ns.map((n) => (n.id === id ? { ...n, data: describe({ ...(n.data as OfficeData), ...patch }) } : n)));
    const updateLine = (id: string, patch: { kind?: Kind; label?: string | null; condition?: Condition }) =>
        setEdges((es) =>
            es.map((e) => {
                if (e.id !== id) return e;
                const d = e.data as LineData;
                return lineEdge(
                    e.id,
                    e.source,
                    e.target,
                    patch.kind ?? d.kind,
                    patch.label !== undefined ? patch.label : d.label,
                    patch.condition ?? d.condition,
                    requisitionTypes,
                );
            }),
        );
    const remove = () => {
        if (!selected) return;
        if (selected.type === 'node') {
            setNodes((ns) => ns.filter((n) => n.id !== selected.id));
            setEdges((es) => es.filter((e) => e.source !== selected.id && e.target !== selected.id));
        } else {
            setEdges((es) => es.filter((e) => e.id !== selected.id));
        }
        setSelected(null);
    };

    const save = () => {
        const offices = nodes.filter((n) => n.type === 'office');
        const payload = {
            ...meta,
            applies_to: isRequisition(meta.approvable_type) && meta.applies_to ? meta.applies_to : null,
            currency_code: meta.currency_code || null,
            nodes: offices.map((n) => {
                const d = n.data as OfficeData;
                return {
                    key: n.id,
                    name: d.name,
                    approver_type: d.approver_type,
                    approver_ids: d.approver_ids,
                    role: d.role,
                    require_all: d.require_all,
                    sla_hours: d.sla_hours,
                    min_amount: d.min_amount || null,
                    max_amount: d.max_amount || null,
                    condition: d.condition,
                    x: Math.round(n.position.x),
                    y: Math.round(n.position.y),
                };
            }),
            links: edges.map((e) => ({
                from: e.source,
                to: e.target,
                kind: (e.data as LineData).kind,
                label: (e.data as LineData).label || null,
                condition: (e.data as LineData).condition,
            })),
        };
        setSaving(true);
        const options = { preserveScroll: true, preserveState: true, onFinish: () => setSaving(false) };
        if (workflow) {
            router.put(route('erp.approvals.maps.update', workflow.id), payload, options);
        } else {
            router.post(route('erp.approvals.maps.store'), payload, { ...options, onSuccess: () => onClose() });
        }
    };

    const selectedNode = selected?.type === 'node' ? nodes.find((n) => n.id === selected.id && n.type === 'office') : undefined;
    const selectedEdge = selected?.type === 'edge' ? edges.find((e) => e.id === selected.id) : undefined;
    const errorList = Object.entries(errors ?? {});

    return (
        <section className="space-y-3 rounded-lg border p-3 sm:p-4">
            <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-[2fr_1.5fr_1fr_auto_auto]">
                <label className="space-y-1 text-sm">
                    <span className="text-muted-foreground">Workflow name</span>
                    <Input value={meta.name} onChange={(e) => setMeta({ ...meta, name: e.target.value })} />
                </label>
                <label className="space-y-1 text-sm">
                    <span className="text-muted-foreground flex justify-between gap-2">
                        Used for
                        {canManageTypes && (
                            <a href={route('erp.settings.requisition-types.index')} className="text-primary text-xs underline">
                                Edit requisition types
                            </a>
                        )}
                    </span>
                    <select
                        className="border-input bg-background h-9 w-full rounded-md border px-2 text-sm"
                        value={meta.applies_to ? `${meta.approvable_type}::${meta.applies_to}` : meta.approvable_type}
                        onChange={(e) => {
                            const [type, only = ''] = e.target.value.split('::');
                            setMeta({ ...meta, approvable_type: type, applies_to: only });
                        }}
                    >
                        {Object.entries(documentTypes).map(([value, label]) =>
                            isRequisition(value) ? (
                                <optgroup key={value} label={label}>
                                    <option value={value}>{label} – all types</option>
                                    {Object.entries(requisitionTypes).map(([key, name]) => (
                                        <option key={key} value={`${value}::${key}`}>
                                            {label} – {name}
                                        </option>
                                    ))}
                                </optgroup>
                            ) : (
                                <option key={value} value={value}>
                                    {label}
                                </option>
                            ),
                        )}
                    </select>
                </label>
                <label className="space-y-1 text-sm">
                    <span className="text-muted-foreground">Amounts in</span>
                    <select
                        className="border-input bg-background h-9 w-full rounded-md border px-2 text-sm"
                        value={meta.currency_code}
                        onChange={(e) => setMeta({ ...meta, currency_code: e.target.value })}
                    >
                        <option value="">None</option>
                        {currencies.map((c) => (
                            <option key={c.code} value={c.code}>
                                {c.code}
                            </option>
                        ))}
                    </select>
                </label>
                <label className="flex items-center gap-2 self-end pb-2 text-sm">
                    <input type="checkbox" checked={meta.is_active} onChange={(e) => setMeta({ ...meta, is_active: e.target.checked })} />
                    In use
                </label>
                <div className="flex items-end gap-2">
                    <Button onClick={save} disabled={saving}>
                        <Save className="mr-1 h-4 w-4" /> {saving ? 'Saving…' : 'Save'}
                    </Button>
                    <Button variant="ghost" onClick={onClose}>
                        Close
                    </Button>
                </div>
            </div>

            {workflow?.has_requests && (
                <p className="rounded-md bg-amber-50 p-2 text-xs text-amber-900 dark:bg-amber-950/40 dark:text-amber-200">
                    Documents already use this workflow. Saving keeps it for them and starts a new version for new documents.
                </p>
            )}
            {workflow?.is_map && shareTargets.length > 0 && (
                <ShareMap key={`${workflow.id}:${workflow.linked_company_ids.join(',')}`} workflow={workflow} targets={shareTargets} />
            )}
            {errorList.length > 0 && (
                <ul className="text-destructive rounded-md border border-red-300 p-2 text-sm">
                    {errorList.map(([key, message]) => (
                        <li key={key}>{message}</li>
                    ))}
                </ul>
            )}

            <div className="flex flex-wrap items-center gap-2">
                <Button variant="outline" size="sm" onClick={addOffice}>
                    <Plus className="mr-1 h-4 w-4" /> Add office
                </Button>
                <span className="text-muted-foreground ml-2 text-xs">New lines are:</span>
                {(Object.keys(KIND_LABEL) as Kind[]).map((k) => (
                    <button
                        key={k}
                        type="button"
                        onClick={() => setLineKind(k)}
                        className={`flex items-center gap-1 rounded-full border px-3 py-1 text-xs ${lineKind === k ? 'bg-foreground text-background' : ''}`}
                    >
                        <span className="inline-block h-0.5 w-4" style={{ background: KIND_COLOR[k] }} />
                        {KIND_LABEL[k]}
                    </button>
                ))}
            </div>

            <div className="grid gap-3 lg:grid-cols-[1fr_320px]">
                <div className="bg-muted/30 h-[520px] overflow-hidden rounded-md border">
                    <ReactFlow
                        nodes={nodes}
                        edges={edges}
                        nodeTypes={nodeTypes}
                        onNodesChange={onNodesChange}
                        onEdgesChange={onEdgesChange}
                        onConnect={onConnect}
                        onNodeClick={(_, n) => setSelected(n.type === 'office' ? { type: 'node', id: n.id } : null)}
                        onEdgeClick={(_, e) => setSelected({ type: 'edge', id: e.id })}
                        onPaneClick={() => setSelected(null)}
                        fitView
                        fitViewOptions={{ padding: 0.2 }}
                        deleteKeyCode={null}
                        proOptions={{ hideAttribution: true }}
                    >
                        <Background gap={20} />
                        <Controls showInteractive={false} />
                    </ReactFlow>
                </div>

                <aside className="space-y-3 rounded-md border p-3 text-sm">
                    {selectedNode && (
                        <OfficePanel
                            data={selectedNode.data as OfficeData}
                            members={members}
                            roles={roles}
                            requisitionTypes={requisitionTypes}
                            onChange={(patch) => updateOffice(selectedNode.id, patch)}
                        />
                    )}
                    {selectedEdge && (
                        <LinePanel
                            edge={selectedEdge}
                            nodes={nodes}
                            requisitionTypes={requisitionTypes}
                            onChange={(patch) => updateLine(selectedEdge.id, patch)}
                        />
                    )}
                    {selected && (selectedNode || selectedEdge) ? (
                        <Button variant="outline" size="sm" className="text-destructive w-full" onClick={remove}>
                            <Trash2 className="mr-1 h-4 w-4" /> Remove this {selected.type === 'node' ? 'office' : 'line'}
                        </Button>
                    ) : (
                        <div className="text-muted-foreground space-y-2 text-xs">
                            <p className="text-foreground font-medium">How to draw</p>
                            <p>1. “Add office” for each desk that signs: Procurement, Finance, CEO / Director…</p>
                            <p>2. Click an office to choose its people.</p>
                            <p>3. Drag from a box’s right dot to another box’s left dot. Pick the line type first.</p>
                            <p>4. Click a line to limit it, e.g. only store requisitions, or only above an amount.</p>
                            <p>An office is skipped when its rule doesn’t fit the document, or when the only person in it raised the document.</p>
                        </div>
                    )}
                </aside>
            </div>
        </section>
    );
}

/**
 * Group maps: use this saved map in other companies. Each company gets its own
 * linked copy; pressing again later sends the latest saved change to them.
 */
function ShareMap({ workflow, targets }: { workflow: Workflow; targets: { id: number; name: string }[] }) {
    const linked = workflow.linked_company_ids;
    const [open, setOpen] = useState(false);
    const [chosen, setChosen] = useState<number[]>(linked);
    const [sending, setSending] = useState(false);
    const namesPeople = (workflow.graph?.nodes ?? []).some((n) => n.approver_type === 'user' || n.approver_type === 'users');
    const linkedNames = targets.filter((t) => linked.includes(t.id)).map((t) => t.name);

    const send = () => {
        setSending(true);
        router.post(
            route('erp.approvals.maps.share', workflow.id),
            { company_ids: chosen },
            { preserveScroll: true, preserveState: true, onFinish: () => setSending(false), onSuccess: () => setOpen(false) },
        );
    };

    return (
        <div className="rounded-md border border-blue-200 bg-blue-50/60 p-2 text-sm dark:border-blue-900 dark:bg-blue-950/30">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <p className="flex items-center gap-1 text-xs">
                    <Building2 className="h-4 w-4" />
                    {linkedNames.length > 0
                        ? `Group map: also in use at ${linkedNames.join(', ')}. After saving a change here, update them so every company follows the same route.`
                        : 'Use this map in your other companies instead of drawing it again in each one.'}
                </p>
                <Button size="sm" variant="outline" onClick={() => setOpen(!open)}>
                    <Link2 className="mr-1 h-4 w-4" /> {linkedNames.length > 0 ? 'Update linked companies' : 'Use in other companies'}
                </Button>
            </div>
            {open && (
                <div className="mt-2 space-y-2 border-t pt-2">
                    <p className="text-muted-foreground text-xs">
                        Copies the map as last saved. Each company keeps its own copy and history, and the copy replaces the map that company uses for
                        the same documents now. Offices set to a role or a head of department find the right people in each company.
                        {namesPeople &&
                            ' Offices naming people only work where those people belong; a company where they don’t is skipped and told why.'}
                    </p>
                    <div className="flex flex-wrap gap-x-4 gap-y-1">
                        <label className="flex items-center gap-2 text-xs font-medium">
                            <input
                                type="checkbox"
                                checked={chosen.length === targets.length}
                                onChange={(e) => setChosen(e.target.checked ? targets.map((t) => t.id) : [])}
                            />
                            All companies
                        </label>
                        {targets.map((t) => (
                            <label key={t.id} className="flex items-center gap-2 text-xs">
                                <input
                                    type="checkbox"
                                    checked={chosen.includes(t.id)}
                                    onChange={(e) => setChosen(e.target.checked ? [...chosen, t.id] : chosen.filter((id) => id !== t.id))}
                                />
                                {t.name}
                                {linked.includes(t.id) && <span className="text-blue-700 dark:text-blue-300">(linked)</span>}
                            </label>
                        ))}
                    </div>
                    <Button size="sm" onClick={send} disabled={sending || chosen.length === 0}>
                        {sending ? 'Copying…' : `Copy to ${chosen.length} compan${chosen.length === 1 ? 'y' : 'ies'}`}
                    </Button>
                </div>
            )}
        </div>
    );
}

function lineEdge(
    id: string,
    source: string,
    target: string,
    kind: Kind,
    label: string | null,
    condition: Condition,
    requisitionTypes: Record<string, string>,
): Edge {
    const rule = [
        condition.requisition_type ? (requisitionTypes[condition.requisition_type] ?? condition.requisition_type) : null,
        condition.min_amount ? `≥ ${condition.min_amount}` : null,
        condition.max_amount ? `≤ ${condition.max_amount}` : null,
    ]
        .filter(Boolean)
        .join(' ');
    const shown = [label, rule ? `if ${rule}` : null].filter(Boolean).join(' · ');

    return {
        id,
        source,
        target,
        type: 'smoothstep',
        data: { kind, condition, label },
        animated: kind === 'forward',
        style: { stroke: KIND_COLOR[kind], strokeWidth: 2, strokeDasharray: kind === 'send_back' ? '6 4' : undefined },
        markerEnd: { type: MarkerType.ArrowClosed, color: KIND_COLOR[kind] },
        ...(shown ? { label: shown, labelBgPadding: [4, 2] as [number, number], labelStyle: { fontSize: 11 } } : {}),
    };
}

function OfficeNode({ data, selected }: NodeProps) {
    const d = data as OfficeData;
    const Icon = d.approver_type === 'users' || d.approver_type === 'role' ? Users : UserRound;

    return (
        <div className={`bg-background w-52 rounded-lg border-2 px-3 py-2 shadow-sm ${selected ? 'border-primary' : 'border-border'}`}>
            <Handle type="target" position={Position.Left} className="!h-3 !w-3 !bg-slate-400" />
            <div className="flex items-center gap-2 font-medium">
                <Icon className="h-4 w-4 shrink-0" /> <span className="truncate">{d.name}</span>
            </div>
            <p
                className={`mt-1 text-xs ${d.approver_type !== 'department_head' && d.approver_type !== 'role' && d.approver_ids.length === 0 ? 'text-destructive' : 'text-muted-foreground'}`}
            >
                {d.who}
            </p>
            {d.conditionText && (
                <p className="mt-1 rounded bg-sky-50 px-1 text-[11px] text-sky-900 dark:bg-sky-950/40 dark:text-sky-200">{d.conditionText}</p>
            )}
            <Handle type="source" position={Position.Right} className="!h-3 !w-3 !bg-slate-600" />
        </div>
    );
}

function TerminalNode({ id, data }: NodeProps) {
    const d = data as { label: string; tone: 'start' | 'done' | 'back' };
    const Icon = d.tone === 'start' ? Flag : d.tone === 'done' ? CheckCircle2 : CornerUpLeft;
    const tone =
        d.tone === 'start'
            ? 'bg-slate-800 text-white'
            : d.tone === 'done'
              ? 'bg-emerald-600 text-white'
              : 'bg-amber-100 text-amber-900 dark:bg-amber-900/50 dark:text-amber-100';

    return (
        <div className={`flex items-center gap-2 rounded-full px-4 py-2 text-sm font-medium shadow-sm ${tone}`}>
            {id !== FIXED.start && <Handle type="target" position={Position.Left} className="!h-3 !w-3" />}
            <Icon className="h-4 w-4" /> {d.label}
            {id === FIXED.start && <Handle type="source" position={Position.Right} className="!h-3 !w-3" />}
        </div>
    );
}

function OfficePanel({
    data,
    members,
    roles,
    requisitionTypes,
    onChange,
}: {
    data: OfficeData;
    members: Member[];
    roles: RoleOption[];
    requisitionTypes: Record<string, string>;
    onChange: (patch: Partial<GraphNode>) => void;
}) {
    const [search, setSearch] = useState('');
    const kind = data.approver_type === 'user' ? 'users' : data.approver_type;
    const shown = members.filter((m) => `${m.name} ${m.email}`.toLowerCase().includes(search.toLowerCase()));

    return (
        <div className="space-y-3">
            <label className="block space-y-1">
                <span className="text-muted-foreground text-xs">Office name</span>
                <Input value={data.name} onChange={(e) => onChange({ name: e.target.value })} />
            </label>
            <div className="space-y-1">
                <span className="text-muted-foreground text-xs">Who signs here</span>
                <div className="grid grid-cols-3 gap-1">
                    {(
                        [
                            ['users', 'People'],
                            ['role', 'A role'],
                            ['department_head', 'Dept head'],
                        ] as const
                    ).map(([value, label]) => (
                        <button
                            key={value}
                            type="button"
                            onClick={() => onChange({ approver_type: value })}
                            className={`rounded border px-2 py-1 text-xs ${kind === value ? 'bg-foreground text-background' : ''}`}
                        >
                            {label}
                        </button>
                    ))}
                </div>
            </div>
            {kind === 'users' && (
                <div className="space-y-1">
                    <Input placeholder="Search people" value={search} onChange={(e) => setSearch(e.target.value)} />
                    <ul className="max-h-44 space-y-1 overflow-y-auto rounded border p-1">
                        {shown.map((m) => (
                            <li key={m.id}>
                                <label className="hover:bg-muted flex cursor-pointer items-center gap-2 rounded px-1 py-0.5">
                                    <input
                                        type="checkbox"
                                        checked={data.approver_ids.includes(m.id)}
                                        onChange={(e) =>
                                            onChange({
                                                approver_type: 'users',
                                                approver_ids: e.target.checked
                                                    ? [...data.approver_ids, m.id]
                                                    : data.approver_ids.filter((id) => id !== m.id),
                                            })
                                        }
                                    />
                                    <span className="truncate">{m.name}</span>
                                    <span className="text-muted-foreground ml-auto truncate text-[11px]">{m.role}</span>
                                </label>
                            </li>
                        ))}
                    </ul>
                    {data.approver_ids.length > 1 && (
                        <label className="flex items-center gap-2 text-xs">
                            <input type="checkbox" checked={data.require_all} onChange={(e) => onChange({ require_all: e.target.checked })} />
                            All of them must approve (otherwise any one is enough)
                        </label>
                    )}
                </div>
            )}
            {kind === 'role' && (
                <select
                    className="border-input bg-background h-9 w-full rounded-md border px-2"
                    value={data.role ?? ''}
                    onChange={(e) => onChange({ role: e.target.value })}
                >
                    <option value="">Choose a role</option>
                    {roles.map((r) => (
                        <option key={r.slug} value={r.slug}>
                            {r.name} ({r.holders})
                        </option>
                    ))}
                </select>
            )}
            {kind === 'department_head' && (
                <p className="text-muted-foreground text-xs">
                    The head of the requester’s department in People &amp; HR signs here; if none is set, their line manager.
                </p>
            )}
            <label className="block space-y-1">
                <span className="text-muted-foreground text-xs">Only for</span>
                <select
                    className="border-input bg-background h-9 w-full rounded-md border px-2"
                    value={data.condition.requisition_type ?? ''}
                    onChange={(e) => onChange({ condition: { ...data.condition, requisition_type: e.target.value || undefined } })}
                >
                    <option value="">Every document</option>
                    {Object.entries(requisitionTypes).map(([v, l]) => (
                        <option key={v} value={v}>
                            {l} requisitions
                        </option>
                    ))}
                </select>
            </label>
            <div className="grid grid-cols-2 gap-2">
                <label className="space-y-1">
                    <span className="text-muted-foreground text-xs">From amount</span>
                    <Input inputMode="decimal" value={data.min_amount ?? ''} onChange={(e) => onChange({ min_amount: e.target.value || null })} />
                </label>
                <label className="space-y-1">
                    <span className="text-muted-foreground text-xs">Up to amount</span>
                    <Input inputMode="decimal" value={data.max_amount ?? ''} onChange={(e) => onChange({ max_amount: e.target.value || null })} />
                </label>
            </div>
            <label className="block space-y-1">
                <span className="text-muted-foreground text-xs">Should sign within (hours)</span>
                <Input
                    inputMode="numeric"
                    value={data.sla_hours ?? ''}
                    onChange={(e) => onChange({ sla_hours: e.target.value ? Number(e.target.value) : null })}
                />
            </label>
        </div>
    );
}

function LinePanel({
    edge,
    nodes,
    requisitionTypes,
    onChange,
}: {
    edge: Edge;
    nodes: Node[];
    requisitionTypes: Record<string, string>;
    onChange: (patch: { kind?: Kind; label?: string | null; condition?: Condition }) => void;
}) {
    const d = edge.data as LineData;
    const nameOf = (id: string) => {
        const n = nodes.find((x) => x.id === id);
        return n?.type === 'office' ? (n.data as OfficeData).name : (n?.data as { label: string } | undefined)?.label;
    };
    const fromStart = edge.source === FIXED.start;
    const toDone = edge.target === FIXED.done;

    return (
        <div className="space-y-3">
            <p className="flex items-center gap-1 font-medium">
                {nameOf(edge.source)} <ArrowRight className="h-4 w-4" /> {nameOf(edge.target)}
            </p>
            <div className="space-y-1">
                <span className="text-muted-foreground text-xs">Line type</span>
                <div className="grid grid-cols-3 gap-1">
                    {(Object.keys(KIND_LABEL) as Kind[]).map((k) => (
                        <button
                            key={k}
                            type="button"
                            disabled={k !== 'approve' && (fromStart || toDone)}
                            onClick={() => onChange({ kind: k })}
                            className={`rounded border px-1 py-1 text-xs disabled:opacity-40 ${d.kind === k ? 'bg-foreground text-background' : ''}`}
                        >
                            {k === 'approve' ? 'Approve' : KIND_LABEL[k]}
                        </button>
                    ))}
                </div>
                <p className="text-muted-foreground text-[11px]">
                    {d.kind === 'approve'
                        ? 'Followed automatically when the office approves.'
                        : 'Shown to the office as a button it can choose instead of approving.'}
                </p>
            </div>
            <label className="block space-y-1">
                <span className="text-muted-foreground text-xs">Button / line label (optional)</span>
                <Input value={d.label ?? ''} onChange={(e) => onChange({ label: e.target.value || null })} />
            </label>
            <label className="block space-y-1">
                <span className="text-muted-foreground text-xs">Only when the requisition is</span>
                <select
                    className="border-input bg-background h-9 w-full rounded-md border px-2"
                    value={d.condition.requisition_type ?? ''}
                    onChange={(e) => onChange({ condition: { ...d.condition, requisition_type: e.target.value || undefined } })}
                >
                    <option value="">Any type</option>
                    {Object.entries(requisitionTypes).map(([v, l]) => (
                        <option key={v} value={v}>
                            {l}
                        </option>
                    ))}
                </select>
            </label>
            <div className="grid grid-cols-2 gap-2">
                <label className="space-y-1">
                    <span className="text-muted-foreground text-xs">Amount from</span>
                    <Input
                        inputMode="decimal"
                        value={d.condition.min_amount ?? ''}
                        onChange={(e) => onChange({ condition: { ...d.condition, min_amount: e.target.value || undefined } })}
                    />
                </label>
                <label className="space-y-1">
                    <span className="text-muted-foreground text-xs">Amount up to</span>
                    <Input
                        inputMode="decimal"
                        value={d.condition.max_amount ?? ''}
                        onChange={(e) => onChange({ condition: { ...d.condition, max_amount: e.target.value || undefined } })}
                    />
                </label>
            </div>
            {d.kind === 'approve' && (
                <p className="text-muted-foreground text-[11px]">
                    When an office has several approve lines, a line with a rule that fits wins; otherwise the plain one.
                </p>
            )}
        </div>
    );
}
