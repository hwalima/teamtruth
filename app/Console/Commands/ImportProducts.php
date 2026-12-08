<?php

namespace App\Console\Commands;

use App\Modules\Core\Models\Company;
use App\Modules\Core\Services\CompanyContext;
use App\Modules\Inventory\Models\InventoryCategory;
use App\Modules\Inventory\Models\InventoryProduct;
use App\Modules\Inventory\Models\InventoryUnit;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Loads a company's products from a short JSON description, so a customer's
 * price list can be set up on the server without being written into the code.
 * A product is matched on its SKU: new ones are created, existing ones get the
 * new name, price, category and selling options. Missing units and categories
 * are created.
 *
 * {
 *   "company": "Sample Mining",
 *   "colours": ["Blue", "Red"],          (optional: used by products with "colours": true)
 *   "products": [
 *     {"sku": "IBR-04", "name": "IBR roofing sheet 0.4mm", "unit": "m", "category": "Roofing",
 *      "price": 5.80, "by_length": true, "colours": true},
 *     {"sku": "NAIL", "name": "Roofing nails", "unit": "pkt", "price": 5, "description": "Per packet"}
 *   ]
 * }
 *
 * "by_length": the price is per metre and a sale is entered as pieces x length.
 * "colours": true for the shared list, a list of its own, or left out for none.
 */
class ImportProducts extends Command
{
    protected $signature = 'erp:products-import
        {--spec= : The products as JSON}
        {--file= : A JSON file holding the products}
        {--dry-run : Check everything and report, without saving}';

    protected $description = 'Create or update a company\'s products (prices, units, colours) from JSON';

    /** Unit abbreviations that measure length; any other new unit counts things. */
    private const LENGTH_UNITS = ['m', 'mm', 'cm', 'km', 'ft', 'in'];

    public function handle(): int
    {
        $raw = $this->option('file') ? @file_get_contents((string) $this->option('file')) : $this->option('spec');
        $spec = json_decode((string) $raw, true);
        if (! is_array($spec) || ! is_array($spec['products'] ?? null) || $spec['products'] === []) {
            $this->error('Give the products as JSON with --spec=\'{...}\' or --file=path.json, with a "company" and a "products" list.');

            return self::FAILURE;
        }

        $company = $this->findCompany((string) ($spec['company'] ?? ''));
        if (! $company) {
            return self::FAILURE;
        }

        $sharedColours = $this->colourList($spec['colours'] ?? []);
        $problems = [];
        foreach ($spec['products'] as $i => $item) {
            $row = $i + 1;
            if (! is_array($item) || trim((string) ($item['sku'] ?? '')) === '' || trim((string) ($item['name'] ?? '')) === '' || trim((string) ($item['unit'] ?? '')) === '') {
                $problems[] = "Product {$row} needs a sku, a name and a unit.";

                continue;
            }
            if (! preg_match('/^[A-Za-z0-9._-]+$/', (string) $item['sku'])) {
                $problems[] = "Product {$row}: the SKU may only use letters, numbers, dots, dashes and underscores.";
            }
            if (isset($item['price']) && (! is_numeric($item['price']) || $item['price'] < 0)) {
                $problems[] = "Product {$row}: the price must be a number of 0 or more.";
            }
            if (($item['colours'] ?? null) === true && $sharedColours === []) {
                $problems[] = "Product {$row} asks for the shared colours, but there is no \"colours\" list.";
            }
        }
        if ($problems !== []) {
            foreach ($problems as $problem) {
                $this->error($problem);
            }

            return self::FAILURE;
        }

        $context = app(CompanyContext::class);
        $previous = $context->activeCompany();
        $context->setActiveCompany($company);
        $dryRun = (bool) $this->option('dry-run');
        $created = $updated = 0;

        try {
            DB::transaction(function () use ($company, $spec, $sharedColours, $dryRun, &$created, &$updated): void {
                foreach ($spec['products'] as $item) {
                    $unit = $this->unit($company, trim((string) $item['unit']));
                    $category = trim((string) ($item['category'] ?? '')) !== '' ? $this->category($company, trim((string) $item['category'])) : null;
                    $colours = match (true) {
                        ($item['colours'] ?? null) === true => $sharedColours,
                        is_array($item['colours'] ?? null) => $this->colourList($item['colours']),
                        default => [],
                    };

                    $product = InventoryProduct::query()->where('company_id', $company->id)->where('sku', $item['sku'])->first();
                    $values = [
                        'name' => trim((string) $item['name']),
                        'category_id' => $category?->id,
                        'sale_price' => isset($item['price']) ? round((float) $item['price'], 4) : ($product?->sale_price ?? 0),
                        'description' => $item['description'] ?? $product?->description,
                        'metadata' => [
                            ...($product?->metadata ?? []),
                            'sold_by_length' => (bool) ($item['by_length'] ?? false),
                            'colours' => $colours,
                        ],
                        'is_active' => true,
                    ];

                    if ($product) {
                        $product->update($values);
                        $updated++;
                        $this->line("  updated  {$item['sku']}  {$values['name']}");
                    } else {
                        InventoryProduct::query()->create([
                            ...$values,
                            'company_id' => $company->id,
                            'sku' => $item['sku'],
                            'unit_id' => $unit->id,
                            'type' => 'storable',
                            'costing_method' => 'average',
                            'tracking' => 'none',
                            'cost_price' => 0,
                        ]);
                        $created++;
                        $this->line("  created  {$item['sku']}  {$values['name']}");
                    }
                }

                if ($dryRun) {
                    throw new \RuntimeException('dry-run');
                }
            });
        } catch (\RuntimeException $e) {
            if ($e->getMessage() !== 'dry-run') {
                throw $e;
            }
            $this->info("Dry run for {$company->name}: {$created} would be created and {$updated} updated. Nothing was saved.");

            return self::SUCCESS;
        } finally {
            $context->setActiveCompany($previous);
        }

        $this->info("{$company->name}: {$created} products created, {$updated} updated.");

        return self::SUCCESS;
    }

    private function unit(Company $company, string $abbreviation): InventoryUnit
    {
        $unit = InventoryUnit::query()->where('company_id', $company->id)
            ->where(fn ($q) => $q->where('abbreviation', $abbreviation)->orWhere('name', $abbreviation))
            ->first();
        if ($unit) {
            return $unit;
        }

        $category = in_array(strtolower($abbreviation), self::LENGTH_UNITS, true) ? 'length' : 'quantity';
        $hasBase = InventoryUnit::query()->where('company_id', $company->id)->where('category', $category)->where('is_base', true)->exists();
        $this->line("  new unit {$abbreviation}");

        return InventoryUnit::query()->create([
            'company_id' => $company->id,
            'name' => $abbreviation === 'm' ? 'Metre' : $abbreviation,
            'abbreviation' => $abbreviation,
            'category' => $category,
            'factor_to_base' => 1,
            'is_base' => ! $hasBase,
            'is_active' => true,
        ]);
    }

    private function category(Company $company, string $name): InventoryCategory
    {
        return InventoryCategory::query()->firstOrCreate(['company_id' => $company->id, 'name' => $name]);
    }

    /** @return list<string> */
    private function colourList(mixed $colours): array
    {
        return collect(is_array($colours) ? $colours : [])
            ->map(fn ($c) => trim((string) $c))->filter()->unique()->values()->all();
    }

    private function findCompany(string $name): ?Company
    {
        $matches = Company::query()->where('name', $name)->orWhere('code', $name)->get();
        if ($matches->isEmpty()) {
            $matches = Company::query()->where('name', 'like', '%'.$name.'%')->get();
        }
        if ($matches->count() !== 1) {
            $this->error($matches->isEmpty() ? "No company is called \"{$name}\"." : "Several companies match \"{$name}\": ".$matches->pluck('name')->join(', ').'.');

            return null;
        }

        return $matches->first();
    }
}
