<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Product extends Model
{
    use SoftDeletes;
    protected $fillable = ['name', 'brand', 'slug', 'sku', 'barcode', 'description', 'category_id', 'supplier_id', 'cost_price', 'selling_price', 'minimum_stock', 'maximum_stock', 'current_stock', 'unit', 'packaging_unit', 'units_per_package', 'is_active', 'image'];

    protected function casts(): array
    {
        return [
            'cost_price' => 'decimal:2',
            'selling_price' => 'decimal:2',
            'minimum_stock' => 'integer',
            'maximum_stock' => 'integer',
            'current_stock' => 'integer',
            'units_per_package' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function category()
    {
        return $this->belongsTo(Category::class);
    }

    public function supplier()
    {
        return $this->belongsTo(Supplier::class);
    }

    public function saleItems()
    {
        return $this->hasMany(SaleItem::class);
    }

    public function stocks()
    {
        return $this->hasMany(Stock::class);
    }

    public function stockMovements()
    {
        return $this->hasMany(StockMovement::class);
    }

    public function forecasts()
    {
        return $this->hasMany(Forecast::class);
    }

    public function forecastResults()
    {
        return $this->hasMany(ForecastResult::class);
    }

}
