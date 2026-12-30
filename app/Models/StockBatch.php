<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class StockBatch extends Model
{
    protected $fillable = ['product_id', 'supplier_id', 'quantity', 'remaining', 'unit_cost', 'reference_number', 'stock_in_date', 'notes', 'input_quantity', 'input_unit'];
    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'remaining' => 'integer',
            'unit_cost' => 'decimal:2',
            'stock_in_date' => 'datetime',
        ];
    }
    public function product() { return $this->belongsTo(Product::class); }
    public function supplier() { return $this->belongsTo(Supplier::class); }
}
