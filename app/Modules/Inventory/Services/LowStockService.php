<?php

namespace App\Modules\Inventory\Services;

use App\Modules\Core\Models\Company;
use App\Modules\Inventory\Models\InventoryProduct;
use Illuminate\Database\Eloquent\Builder;

/**
 * Products that have a reorder level and whose stock in the company's own
 * (internal) locations is at or below it. Services and inactive products never count.
 */
class LowStockService
{
    /** Quantity on hand in internal locations, for use inside a query on inventory_products. */
    public const ON_HAND_SQL = "(select coalesce(sum(li.quantity), 0) from stock_move_lines li join stock_locations si on si.id = li.to_location_id where li.product_id = inventory_products.id and si.usage = 'internal')"
        ." - (select coalesce(sum(lo.quantity), 0) from stock_move_lines lo join stock_locations so on so.id = lo.from_location_id where lo.product_id = inventory_products.id and so.usage = 'internal')";

    public function query(Company $company): Builder
    {
        return InventoryProduct::query()
            ->where('inventory_products.company_id', $company->id)
            ->where('inventory_products.is_active', true)
            ->where('inventory_products.type', '!=', 'service')
            ->whereNotNull('inventory_products.reorder_level')
            ->whereRaw('('.self::ON_HAND_SQL.') <= inventory_products.reorder_level');
    }

    public function count(Company $company): int
    {
        return $this->query($company)->count();
    }
}
