<?php
namespace App\Services;
use App\Models\Product;
use App\Models\Stock;
use App\Models\StockBatch;
use App\Models\StockMovement;
use Illuminate\Support\Facades\DB;

class InventoryService
{
    public function getStockLevels()
    {
        return Product::with('category')->orderBy('current_stock')->get();
    }
    public function getLowStockProducts()
    {
        return Product::with(['category', 'supplier'])
            ->where('current_stock', '<=', DB::raw('minimum_stock'))
            ->where('is_active', true)
            ->orderBy('current_stock')
            ->get();
    }
    public function getOutOfStockProducts()
    {
        return Product::with(['category', 'supplier'])
            ->where('current_stock', '<=', 0)
            ->where('is_active', true)
            ->get();
    }
    public function getSlowMovingProducts(int $thresholdDays = 90)
    {
        $cutoff = now()->subDays($thresholdDays);
        return Product::where('is_active', true)
            ->whereDoesntHave('saleItems', function ($q) use ($cutoff) {
                $q->whereHas('sale', function ($sq) use ($cutoff) {
                    $sq->where('created_at', '>=', $cutoff);
                });
            })->get();
    }

    /**
     * Stock-In. Quantity can be entered in base units (pcs) or in the
     * product's packaging unit (e.g. box); it is converted to base units
     * for stock tracking. inputQuantity/inputUnit record the original entry.
     */
    public function addStock(Product $product, int $quantity, string $notes = null, ?int $userId = null, ?int $supplierId = null, float $unitCost = 0, float $sellingPrice = 0, ?\Carbon\Carbon $stockInDate = null, ?string $referenceNumber = null, ?int $inputQuantity = null, ?string $inputUnit = null)
    {
        $inputQty = $inputQuantity ?? $quantity;
        $inputU = $inputUnit ?? 'pcs';

        $conversion = 1;
        if ($inputU !== 'pcs' && $product->units_per_package > 0) {
            $conversion = (int) $product->units_per_package;
        }
        $baseQty = (int) round($inputQty * $conversion);
        if ($baseQty < 1) { $baseQty = $quantity; }

        $before = $product->current_stock;
        $product->increment('current_stock', $baseQty);
        $after = $product->current_stock;

        // unit cost interpretation depends on the selected unit:
        //  - per piece (pcs): cost applies to each base unit; total = baseQty × cost
        //  - per package (box): cost applies to the whole package; total = inputQty × cost; per-piece = cost ÷ conversion
        $inputU = $inputU ?? 'pcs';
        if ($inputU !== 'pcs') {
            $totalCost = round($inputQty * $unitCost, 2);
            $perPieceCost = $conversion > 0 ? round($unitCost / $conversion, 4) : $unitCost;
        } else {
            $totalCost = round($baseQty * $unitCost, 2);
            $perPieceCost = $unitCost;
        }

        // Keep the product's cost/selling price in sync with the latest Stock-In.
        if ($perPieceCost > 0) {
            $product->cost_price = $perPieceCost;
        }
        // Selling price is NOT set here — it lives on /admin/stocks.
        // Remember packaging unit + conversion for future stock-ins.
        if ($inputU !== 'pcs' && $inputU !== '' && $inputU !== null) {
            if (empty($product->packaging_unit)) {
                $product->packaging_unit = $inputU;
            }
            if ($conversion > 1) {
                $product->units_per_package = $conversion;
            }
        }
        $product->save();

        // FIFO: each Stock-In becomes its own batch — never merged.
        $batch = StockBatch::create([
            'product_id' => $product->id,
            'supplier_id' => $supplierId,
            'quantity' => $baseQty,
            'remaining' => $baseQty,
            'unit_cost' => $unitCost,
            'reference_number' => $referenceNumber,
            'stock_in_date' => $stockInDate ?? now(),
            'notes' => $notes,
            'input_quantity' => $inputQty,
            'input_unit' => $inputU,
        ]);

        StockMovement::create([
            'product_id' => $product->id,
            'supplier_id' => $supplierId,
            'user_id' => $userId,
            'type' => 'in',
            'quantity' => $baseQty,
            'quantity_before' => $before,
            'quantity_after' => $after,
            'unit_cost' => $unitCost,
            'total_cost' => $totalCost,
            'reference_type' => 'stock_in',
            'reference_id' => $batch->id,
            'reference_number' => $referenceNumber,
            'stock_in_date' => $stockInDate ?? now(),
            'batch_id' => $batch->id,
            'notes' => $notes,
            'input_quantity' => $inputQty,
            'input_unit' => $inputU,
        ]);

        $this->syncInventoryRecord($product->id, $after);
        return $product;
    }

    public function removeStock(Product $product, int $quantity, string $notes = null, ?int $userId = null)
    {
        if ($product->current_stock < $quantity) {
            throw new \Exception("Insufficient stock");
        }
        $before = $product->current_stock;
        $product->decrement('current_stock', $quantity);
        $after = $product->current_stock;
        StockMovement::create([
            'product_id' => $product->id,
            'user_id' => $userId,
            'type' => 'out',
            'quantity' => $quantity,
            'quantity_before' => $before,
            'quantity_after' => $after,
            'reference_type' => 'stock_out',
            'notes' => $notes,
        ]);
        $this->syncInventoryRecord($product->id, $after);
        return $product;
    }

    public function updateProductStockOnSale(Product $product, int $quantity, ?int $userId = null, ?int $saleId = null, ?int $supplierId = null)
    {
        if ($product->current_stock < $quantity) {
            throw new \Exception('Insufficient stock');
        }
        // When a supplier is chosen, you can only sell what that supplier still has.
        if ($supplierId) {
            $supplierAvail = StockBatch::where('product_id', $product->id)
                ->where('supplier_id', $supplierId)
                ->where('remaining', '>', 0)->sum('remaining');
            if ($supplierAvail < $quantity) {
                throw new \Exception('Insufficient stock for this supplier');
            }
        }
        $before = $product->current_stock;
        $product->decrement('current_stock', $quantity);
        $after = $product->current_stock;

        // FIFO: consume from the oldest batches first; scoped to the chosen supplier when given.
        $remaining = $quantity;
        $batches = StockBatch::where('product_id', $product->id)
            ->where('remaining', '>', 0)
            ->when($supplierId, fn ($q) => $q->where('supplier_id', $supplierId))
            ->orderBy('stock_in_date')
            ->orderBy('id')
            ->get();
        foreach ($batches as $batch) {
            if ($remaining <= 0) break;
            $take = min($remaining, $batch->remaining);
            $batch->decrement('remaining', $take);
            $remaining -= $take;
        }

        StockMovement::create([
            'product_id' => $product->id,
            'user_id' => $userId,
            'type' => 'sale',
            'quantity' => $quantity,
            'quantity_before' => $before,
            'quantity_after' => $after,
            'reference_type' => 'sale',
            'reference_id' => $saleId,
            'supplier_id' => $supplierId,
            'notes' => null,
        ]);
        $this->syncInventoryRecord($product->id, $after);
        return $product;
    }

    public function getTotalInventoryValue()
    {
        return Product::where('is_active', true)
            ->select(DB::raw('SUM(current_stock * cost_price) as total_value'))
            ->value('total_value') ?? 0;
    }

    private function syncInventoryRecord(int $productId, int $quantity): void
    {
        Stock::updateOrCreate(
            ['product_id' => $productId],
            ['quantity' => $quantity]
        );
    }
}
