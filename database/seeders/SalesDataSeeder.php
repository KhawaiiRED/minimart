<?php
namespace Database\Seeders;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use Illuminate\Database\Seeder;

class SalesDataSeeder extends Seeder
{
    const USER_ID = 3;

    public function run(): void
    {
        $products = Product::where('is_active', true)->get()->keyBy('id');
        $allIds = $products->keys()->toArray();

        $cacheItems = [1, 2, 3, 4, 8, 23, 24, 25, 38, 39, 50, 66, 67];
        $weekendBeer = [89, 90, 91];
        $rice = [80, 81, 82];
        $premium = [33, 34, 36, 37, 62, 63];

        $invoiceIndex = 1;
        $totalDays = 60;
        $startDate = now()->subDays($totalDays)->startOfDay();

        foreach (range(0, $totalDays - 1) as $dayOffset) {
            $date = $startDate->copy()->addDays($dayOffset);
            $dayOfWeek = $date->dayOfWeek;
            $isWeekend = $dayOfWeek === 0 || $dayOfWeek === 6;
            $isFriday = $dayOfWeek === 5;

            $numSales = $isWeekend ? rand(12, 20) : rand(7, 12);

            for ($s = 0; $s < $numSales; $s++) {
                $hour = $this->pickHour($dayOfWeek);
                $minute = rand(0, 59);
                $saleTime = $date->copy()->addHours($hour)->addMinutes($minute);
                $numItems = rand(1, 6);
                $items = [];

                for ($i = 0; $i < $numItems; $i++) {
                    $pick = rand(0, 100);
                    if ($pick < 40 && !empty($cacheItems)) {
                        $pid = $cacheItems[array_rand($cacheItems)];
                    } elseif ($pick < 55 && $isWeekend && !empty($weekendBeer)) {
                        $pid = $weekendBeer[array_rand($weekendBeer)];
                    } elseif ($pick < 60 && !empty($rice)) {
                        $pid = $rice[array_rand($rice)];
                    } elseif ($pick < 65 && rand(0, 2) === 0 && !empty($premium)) {
                        $pid = $premium[array_rand($premium)];
                    } else {
                        $pid = $allIds[array_rand($allIds)];
                    }

                    if (!isset($products[$pid])) continue;
                    $p = $products[$pid];
                    if ($p->selling_price <= 0) continue;

                    $qty = rand(1, $p->selling_price > 100 ? 1 : ($p->selling_price > 50 ? 2 : 3));
                    $unitPrice = $p->selling_price;

                    $items[] = [
                        'product_id' => $pid,
                        'quantity' => $qty,
                        'unit_price' => $unitPrice,
                        'subtotal' => $qty * $unitPrice,
                    ];
                }

                if (empty($items)) continue;

                $subtotal = collect($items)->sum('subtotal');
                $total = round($subtotal, 2);

                $sale = Sale::create([
                    'invoice_number' => 'INV-' . str_pad($invoiceIndex++, 8, '0', STR_PAD_LEFT),
                    'user_id' => self::USER_ID,
                    'customer_id' => null,
                    'subtotal' => $subtotal,
                    'tax' => 0,
                    'discount' => 0,
                    'total_amount' => $total,
                    'paid_amount' => $total,
                    'change_amount' => 0,
                    'payment_method' => 'cash',
                    'payment_status' => 'paid',
                    'created_at' => $saleTime,
                    'updated_at' => $saleTime,
                ]);

                foreach ($items as $item) {
                    $si = SaleItem::create([
                        'sale_id' => $sale->id,
                        'product_id' => $item['product_id'],
                        'quantity' => $item['quantity'],
                        'unit_price' => $item['unit_price'],
                        'quantity_discount' => 0,
                        'subtotal' => $item['subtotal'],
                    ]);
                    $si->created_at = $saleTime;
                    $si->updated_at = $saleTime;
                    $si->save();
                }
            }
        }

        $this->command->info('Sales data generated for ' . $totalDays . ' days.');
    }

    private function pickHour(int $dayOfWeek): int
    {
        $weights = [];
        for ($h = 0; $h < 24; $h++) {
            $base = 1;
            if ($h >= 7 && $h <= 9) $base = 8;
            elseif ($h >= 11 && $h <= 13) $base = 12;
            elseif ($h >= 16 && $h <= 19) $base = 15;
            elseif ($h >= 20 && $h <= 22) $base = 10;
            else $base = 2;
            if ($dayOfWeek === 0 || $dayOfWeek === 6) {
                if ($h >= 10 && $h <= 20) $base = (int)($base * 1.4);
            }
            if ($dayOfWeek === 5 && $h >= 17 && $h <= 22) $base = (int)($base * 1.5);
            $weights[$h] = $base;
        }
        $total = array_sum($weights);
        $r = mt_rand(0, $total * 100) / 100;
        foreach ($weights as $h => $w) {
            $r -= $w;
            if ($r <= 0) return $h;
        }
        return 23;
    }
}
