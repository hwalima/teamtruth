<?php

namespace App\Modules\Hrm\Services;

use App\Models\User;
use App\Modules\Core\Models\Company;
use App\Modules\Core\Services\CompanyContext;
use App\Modules\Core\Services\ErpRoleService;
use App\Modules\Hrm\Enums\ContractStatus;
use App\Modules\Hrm\Enums\EmployeeStatus;
use App\Modules\Hrm\Models\Contract;
use App\Modules\Hrm\Models\EmployeeDocument;
use App\Modules\Hrm\Notifications\HrExpiryAlertNotification;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Throwable;

/**
 * The daily HR alert: employee documents inside their warning period
 * (each document says how many days ahead it warns) and active contracts
 * ending within 30 days. Each person gets one summary with the items their
 * role covers, and each item is reported once until its date changes.
 */
class ExpiryAlertService
{
    public const CONTRACT_WARNING_DAYS = 30;

    public function __construct(private ErpRoleService $roles) {}

    /** @return array{documents: int, contracts: int, recipients: int} */
    public function run(Company $company, ?CarbonImmutable $today = null): array
    {
        $today ??= CarbonImmutable::today();
        $context = app(CompanyContext::class);
        $previous = $context->activeCompany();
        $context->setActiveCompany($company);

        try {
            $documents = $this->documentsDue($company, $today);
            $contracts = $this->contractsDue($company, $today);
            if ($documents->isEmpty() && $contracts->isEmpty()) {
                return ['documents' => 0, 'contracts' => 0, 'recipients' => 0];
            }

            $members = $company->activeUsers()->get();
            $documentReaders = $members->filter(fn (User $u) => $this->roles->allows($company, $u, 'erp.hrm.employee.manage'));
            $contractReaders = $members->filter(fn (User $u) => $this->roles->allows($company, $u, 'erp.hrm.contract.manage'));

            $told = 0;
            foreach ($documentReaders->merge($contractReaders)->unique('id') as $user) {
                $mine = [
                    'documents' => $documentReaders->contains('id', $user->id) ? $documents : collect(),
                    'contracts' => $contractReaders->contains('id', $user->id) ? $contracts : collect(),
                ];
                if ($mine['documents']->isEmpty() && $mine['contracts']->isEmpty()) {
                    continue;
                }
                try {
                    $user->notify(new HrExpiryAlertNotification($company, $this->documentLines($mine['documents'], $today), $this->contractLines($mine['contracts'], $today)));
                    $told++;
                } catch (Throwable $exception) {
                    report($exception);
                }
            }

            // Only mark items as reported when someone could be told about them.
            $sentDocuments = $documentReaders->isNotEmpty() ? $documents : collect();
            $sentContracts = $contractReaders->isNotEmpty() ? $contracts : collect();
            $sentDocuments->each(fn (EmployeeDocument $d) => $d->forceFill(['is_expired_alert_sent' => true])->saveQuietly());
            $sentContracts->each(fn (Contract $c) => $c->forceFill(['end_alert_sent_at' => now()])->saveQuietly());

            return ['documents' => $sentDocuments->count(), 'contracts' => $sentContracts->count(), 'recipients' => $told];
        } finally {
            $context->setActiveCompany($previous);
        }
    }

    /** @return Collection<int, EmployeeDocument> */
    public function documentsDue(Company $company, CarbonImmutable $today): Collection
    {
        return EmployeeDocument::query()
            ->with('employee:id,employee_number,first_name,middle_name,last_name,status')
            ->where('company_id', $company->id)
            ->where('is_expired_alert_sent', false)
            ->whereNotNull('expiry_date')
            ->whereDate('expiry_date', '<=', $today->addDays(3660)->toDateString())
            ->whereHas('employee', fn ($q) => $q->whereNotIn('status', [EmployeeStatus::Terminated->value]))
            ->orderBy('expiry_date')
            ->get()
            ->filter(fn (EmployeeDocument $d) => $d->expiry_date->lte($today->addDays(max(0, (int) ($d->alert_before_days ?? 30)))))
            ->values();
    }

    /** @return Collection<int, Contract> */
    public function contractsDue(Company $company, CarbonImmutable $today): Collection
    {
        return Contract::query()
            ->with('employee:id,employee_number,first_name,middle_name,last_name')
            ->where('company_id', $company->id)
            ->where('status', ContractStatus::Active->value)
            ->whereNull('end_alert_sent_at')
            ->whereNotNull('end_date')
            ->whereDate('end_date', '<=', $today->addDays(self::CONTRACT_WARNING_DAYS)->toDateString())
            ->orderBy('end_date')
            ->get();
    }

    /** @return list<array{text: string, link: string}> */
    private function documentLines(Collection $documents, CarbonImmutable $today): array
    {
        return $documents->map(fn (EmployeeDocument $d) => [
            'text' => sprintf('%s: %s %s', $d->employee?->full_name ?? 'Employee', $d->title, $this->when($d->expiry_date, $today, 'expires', 'expired')),
            'link' => route('erp.hrm.employees.show', $d->employee_id, absolute: false),
        ])->values()->all();
    }

    /** @return list<array{text: string, link: string}> */
    private function contractLines(Collection $contracts, CarbonImmutable $today): array
    {
        return $contracts->map(fn (Contract $c) => [
            'text' => sprintf('%s: contract %s', $c->employee?->full_name ?? 'Employee', $this->when($c->end_date, $today, 'ends', 'ended')),
            'link' => route('erp.hrm.contracts.show', $c->id, absolute: false),
        ])->values()->all();
    }

    private function when($date, CarbonImmutable $today, string $future, string $past): string
    {
        $days = (int) $today->diffInDays(CarbonImmutable::parse($date->toDateString()), false);

        return match (true) {
            $days < 0 => "{$past} on ".$date->format('j M Y'),
            $days === 0 => "{$future} today",
            $days === 1 => "{$future} tomorrow",
            default => "{$future} on ".$date->format('j M Y')." (in {$days} days)",
        };
    }
}
