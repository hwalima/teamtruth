<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Modules\Core\Models\Company;
use App\Modules\Core\Models\CompanyErpRole;
use App\Modules\Core\Services\ApprovalMapService;
use App\Modules\Core\Services\CompanyContext;
use App\Modules\Core\Services\ErpRoleService;
use App\Modules\Purchase\Models\PurchaseBill;
use App\Modules\Purchase\Models\PurchaseOrder;
use App\Modules\Requisitions\Models\Requisition;
use App\Modules\Sales\Models\Quotation;
use App\Modules\Sales\Models\SalesOrder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Loads an approval map for a company from a short JSON description, so real
 * people and offices can be set up on the server without being written into
 * the code. It never creates accounts: people must already have a login.
 *
 * {
 *   "company": "Sample Mining",
 *   "document": "requisition",
 *   "requisition_type": null,     (optional: a type key, e.g. "purchase", for a workflow just for that type)
 *   "name": "Requisition approvals",
 *   "currency": "USD",
 *   "roles": {"buyer@example.com": "procurement-officer", "ceo@example.com": "director"},
 *   "offices": [
 *     {"key": "hod", "name": "Head of department", "dept_head": true, "only": "store_issue"},
 *     {"key": "buy", "name": "Procurement", "people": ["buyer@example.com"]},
 *     {"key": "fin", "name": "Finance", "role": "finance"},
 *     {"key": "ceo", "name": "CEO / Director", "people": ["ceo@example.com", "director@example.com"]}
 *   ],
 *   "lines": [["start", "hod", "approve", "store_issue"], ["start", "buy"], ["hod", "done"],
 *             ["buy", "fin"], ["fin", "ceo"], ["ceo", "done"], ["fin", "buy", "send_back"],
 *             ["fin", "requester", "send_back"]]
 * }
 */
class ImportApprovalWorkflow extends Command
{
    protected $signature = 'erp:workflow-import
        {--spec= : The workflow as JSON}
        {--file= : A JSON file holding the workflow}
        {--dry-run : Check everything and report, without saving}';

    protected $description = 'Load an approval map (offices, people and lines) for a company';

    private const DOCUMENTS = [
        'requisition' => Requisition::class,
        'purchase_order' => PurchaseOrder::class,
        'supplier_bill' => PurchaseBill::class,
        'quotation' => Quotation::class,
        'sales_order' => SalesOrder::class,
    ];

    public function handle(): int
    {
        $raw = $this->option('file') ? @file_get_contents((string) $this->option('file')) : $this->option('spec');
        $spec = json_decode((string) $raw, true);
        if (! is_array($spec)) {
            $this->error('Give the workflow as JSON with --spec=\'{...}\' or --file=path.json.');

            return self::FAILURE;
        }

        $company = $this->findCompany((string) ($spec['company'] ?? ''));
        if (! $company) {
            return self::FAILURE;
        }
        $documentClass = self::DOCUMENTS[$spec['document'] ?? 'requisition'] ?? null;
        if (! $documentClass) {
            $this->error('"document" must be one of: '.implode(', ', array_keys(self::DOCUMENTS)).'.');

            return self::FAILURE;
        }

        app(CompanyContext::class)->setActiveCompany($company);
        app(ErpRoleService::class)->createDefaultRoles($company);

        // Everyone named must already have a login.
        $emails = collect($spec['roles'] ?? [])->keys()
            ->merge(collect($spec['offices'] ?? [])->flatMap(fn ($o) => $o['people'] ?? []))
            ->map(fn ($e) => strtolower(trim((string) $e)))->unique()->values();
        $users = User::query()->whereIn(DB::raw('LOWER(email)'), $emails)->get()->keyBy(fn (User $u) => strtolower($u->email));
        $missing = $emails->reject(fn ($e) => $users->has($e));
        if ($missing->isNotEmpty()) {
            $this->error('These people have no login yet. Create their accounts first (Users page), then run this again:');
            $missing->each(fn ($e) => $this->line("  - {$e}"));

            return self::FAILURE;
        }

        $payload = [
            'name' => (string) ($spec['name'] ?? 'Approvals'),
            'approvable_type' => $documentClass,
            'applies_to' => $spec['requisition_type'] ?? null,
            'currency_code' => $spec['currency'] ?? null,
            'is_active' => (bool) ($spec['active'] ?? true),
            'nodes' => collect($spec['offices'] ?? [])->values()->map(fn (array $o, int $i): array => [
                'key' => (string) $o['key'],
                'name' => (string) ($o['name'] ?? $o['key']),
                'approver_type' => ! empty($o['dept_head']) ? 'department_head' : (isset($o['role']) ? 'role' : 'users'),
                'approver_ids' => collect($o['people'] ?? [])->map(fn ($e) => $users[strtolower(trim((string) $e))]->id)->all(),
                'role' => $o['role'] ?? null,
                'require_all' => (bool) ($o['all'] ?? false),
                'sla_hours' => $o['hours'] ?? null,
                'min_amount' => $o['min'] ?? null,
                'max_amount' => $o['max'] ?? null,
                'condition' => isset($o['only']) ? ['requisition_type' => $o['only']] : [],
                'x' => 240 + $i * 240,
                'y' => ! empty($o['dept_head']) ? -60 : 120,
            ])->all(),
            'links' => collect($spec['lines'] ?? [])->map(fn (array $l): array => [
                'from' => (string) $l[0],
                'to' => (string) $l[1],
                'kind' => (string) ($l[2] ?? 'approve'),
                'label' => null,
                'condition' => isset($l[3]) ? ['requisition_type' => $l[3]] : [],
            ])->all(),
        ];

        try {
            DB::beginTransaction();
            foreach ($spec['roles'] ?? [] as $email => $slug) {
                $this->giveRole($company, $users[strtolower(trim((string) $email))], (string) $slug);
            }
            foreach ($payload['nodes'] as $node) {
                foreach ($node['approver_ids'] as $id) {
                    $this->ensureMember($company, $users->firstWhere('id', $id));
                }
            }
            $owner = $company->users()->wherePivot('role', 'owner')->first() ?? $users->first();
            $workflow = app(ApprovalMapService::class)->save($company, null, $payload, $owner);
            if ($this->option('dry-run')) {
                DB::rollBack();
                $this->info('Dry run: everything checks out. Nothing was saved.');

                return self::SUCCESS;
            }
            DB::commit();
        } catch (ValidationException $e) {
            DB::rollBack();
            $this->error('The workflow has problems:');
            collect($e->errors())->flatten()->each(fn ($m) => $this->line("  - {$m}"));

            return self::FAILURE;
        }

        $this->info("Saved \"{$workflow->name}\" for {$company->name}: ".count($payload['nodes']).' offices, '.count($payload['links']).' lines. It is now the active workflow.');

        return self::SUCCESS;
    }

    private function findCompany(string $name): ?Company
    {
        $matches = Company::query()->where('name', $name)->get();
        if ($matches->isEmpty()) {
            $matches = Company::query()->where('name', 'like', '%'.$name.'%')->get();
        }
        if ($matches->count() !== 1) {
            $this->error($matches->isEmpty() ? "No company is called \"{$name}\"." : "Several companies match \"{$name}\": ".$matches->pluck('name')->join(', ').'.');

            return null;
        }

        return $matches->first();
    }

    /** Set someone's role in the company (adding them if needed); an owner stays owner. */
    private function giveRole(Company $company, User $user, string $slug): void
    {
        $role = CompanyErpRole::query()->where('company_id', $company->id)->where('slug', $slug)->first();
        if (! $role) {
            throw ValidationException::withMessages(['roles' => "There is no \"{$slug}\" role in {$company->name}."]);
        }
        $membership = $company->users()->whereKey($user->id)->first();
        if ($membership?->pivot->role === 'owner') {
            $this->line("  {$user->name} is the owner; role left as owner.");

            return;
        }
        $values = ['role' => $role->slug, 'erp_role_id' => $role->id, 'is_active' => true];
        $membership ? $company->users()->updateExistingPivot($user->id, $values) : $company->users()->attach($user->id, $values);
        $this->line("  {$user->name}: {$role->name}");
    }

    /** People placed in an office must be members; newcomers join with the basic member role. */
    private function ensureMember(Company $company, User $user): void
    {
        $membership = $company->users()->whereKey($user->id)->first();
        if ($membership && $membership->pivot->is_active) {
            return;
        }
        $role = CompanyErpRole::query()->where('company_id', $company->id)->where('slug', 'member')->firstOrFail();
        $values = ['role' => $membership->pivot->role ?? 'member', 'erp_role_id' => $membership->pivot->erp_role_id ?? $role->id, 'is_active' => true];
        $membership ? $company->users()->updateExistingPivot($user->id, $values) : $company->users()->attach($user->id, $values);
        $this->line("  {$user->name} added to {$company->name}");
    }
}
