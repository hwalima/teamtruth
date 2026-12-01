<?php

namespace App\Modules\Requisitions\Services;

use App\Modules\Core\Models\Company;
use App\Modules\Requisitions\Models\Requisition;
use App\Modules\Requisitions\Models\RequisitionType;
use Illuminate\Support\Collection;

/**
 * The requisition types a company uses. Every company starts with the
 * standard list and can add, rename and hide types; the key never changes,
 * so old requisitions and workflows keep pointing at the same type.
 */
class RequisitionTypeService
{
    /** @var array<int, Collection<int, RequisitionType>> */
    private array $cache = [];

    /** @return Collection<int, RequisitionType> */
    public function all(Company $company): Collection
    {
        if (isset($this->cache[$company->id])) {
            return $this->cache[$company->id];
        }
        $types = RequisitionType::query()->withoutGlobalScopes()->where('company_id', $company->id)
            ->orderBy('sort')->orderBy('id')->get();
        if ($types->isEmpty()) {
            $this->createDefaults($company);
            $types = RequisitionType::query()->withoutGlobalScopes()->where('company_id', $company->id)
                ->orderBy('sort')->orderBy('id')->get();
        }

        return $this->cache[$company->id] = $types;
    }

    /**
     * Types people can choose now, as key => name. A hidden type is added
     * back when it is the one already on the document being edited.
     *
     * @return array<string, string>
     */
    public function options(Company $company, ?string $keep = null): array
    {
        return $this->all($company)
            ->filter(fn (RequisitionType $t): bool => $t->is_active || $t->key === $keep)
            ->mapWithKeys(fn (RequisitionType $t): array => [$t->key => $t->name])
            ->all();
    }

    /** @return array<string, string> every type, hidden ones included */
    public function labels(Company $company): array
    {
        return $this->all($company)->mapWithKeys(fn (RequisitionType $t): array => [$t->key => $t->name])->all();
    }

    public function label(Company $company, ?string $key): string
    {
        return $this->labels($company)[$key] ?? Requisition::TYPES[$key] ?? ucwords(str_replace('_', ' ', (string) $key));
    }

    public function forget(Company $company): void
    {
        unset($this->cache[$company->id]);
    }

    private function createDefaults(Company $company): void
    {
        $sort = 0;
        $now = now();
        RequisitionType::query()->insert(collect(Requisition::TYPES)->map(fn (string $name, string $key): array => [
            'company_id' => $company->id,
            'key' => $key,
            'name' => $name,
            'is_active' => true,
            'sort' => $sort++,
            'created_at' => $now,
            'updated_at' => $now,
        ])->values()->all());
    }
}
