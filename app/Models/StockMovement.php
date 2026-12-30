<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class StockMovement extends Model
{
    protected $fillable = ['product_id', 'supplier_id', 'user_id', 'type', 'quantity', 'quantity_before', 'quantity_after', 'unit_cost', 'total_cost', 'reference_type', 'reference_id', 'reference_number', 'stock_in_date', 'batch_id', 'notes', 'input_quantity', 'input_unit'];
    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'quantity_before' => 'integer',
            'quantity_after' => 'integer',
            'unit_cost' => 'decimal:2',
            'total_cost' => 'decimal:2',
            'stock_in_date' => 'datetime',
            'input_quantity' => 'integer',
        ];
    }
    public function product() { return $this->belongsTo(Product::class); }
    public function user() { return $this->belongsTo(User::class); }
    public function supplier() { return $this->belongsTo(Supplier::class); }
    public function batch() { return $this->belongsTo(StockBatch::class, 'batch_id'); }
}