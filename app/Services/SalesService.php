<?php
namespace App\Services;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Product;
use Illuminate\Support\Facades\DB;
class SalesService
{
    public function recordSale(array $data)
    {
        return DB::transaction(function () use ($data) {
            $invoice = 'INV-' . strtoupper(uniqid());
            $subtotal = 0;
            foreach ($data['items'] as $item) {
                $product = Product::findOrFail($item['product_id']);
                if ($product->current_stock < $item['quantity']) {
                    throw new \Exception("Insufficient stock for {$product->name}");
                }
                $subtotal += $product->selling_price * $item['quantity'];
            }
            $tax = $subtotal * 0.12;
            $discount = $data['discount'] ?? 0;
            $total = $subtotal + $tax - $discount;
            $paid = $data['paid_amount'] ?? $total;
            $change = max(0, $paid - $total);
            $sale = Sale::create([
                'invoice_number' => $invoice,
                'user_id' => auth()->id(),
                'subtotal' => $subtotal,
                'tax' => $tax,
                'discount' => $discount,
                'total_amount' => $total,
                'payment_method' => $data['payment_method'] ?? 'cash',
                'paid_amount' => $paid,
                'change_amount' => $change,
                'notes' => $data['notes'] ?? null,
            ]);
            foreach ($data['items'] as $item) {
                $product = Product::findOrFail($item['product_id']);
                $price = $product->selling_price;
                SaleItem::create([
                    'sale_id' => $sale->id,
                    'product_id' => $product->id,
                    'quantity' => $item['quantity'],
                    'unit_price' => $price,
                    'subtotal' => $price * $item['quantity'],
                ]);
                $product->decrement('current_stock', $item['quantity']);
            }
            return $sale;
        });
    }
    public function getTodaySales()
    {
        return Sale::with('items.product')
            ->whereDate('created_at', today())
            ->orderBy('created_at', 'desc')
            ->get();
    }
    public function getSalesByDateRange($start, $end)
    {
        return Sale::with('items.product', 'user')
            ->whereBetween('created_at', [$start, $end])
            ->orderBy('created_at', 'desc')
            ->get();
    }
    public function getSalesSummary($period = 'daily', $date = null)
    {
        $date = $date ? now()->parse($date) : now();
        $query = Sale::query();
        if ($period === 'daily') {
            $query->whereDate('created_at', $date);
        } elseif ($period === 'monthly') {
            $query->whereYear('created_at', $date->year)->whereMonth('created_at', $date->month);
        }
        return $query->orderBy('created_at', 'desc')->get();
    }
}
