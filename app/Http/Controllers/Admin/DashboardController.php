<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Supplier;
use App\Models\Category;
use App\Services\ReportService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class DashboardController extends Controller
{
    protected ReportService $reportService;

    public function __construct(ReportService $reportService)
    {
        $this->reportService = $reportService;
    }

    public function index()
    {
        /* ── Headline KPIs ─────────────────────────────────── */
        $todaySales = (clone $this->salesQuery())->whereDate('created_at', today())->sum('total_amount');
        $yesterdaySales = (clone $this->salesQuery())->whereDate('created_at', today()->subDay())->sum('total_amount');
        $todayTransactions = (clone $this->salesQuery())->whereDate('created_at', today())->count();
        $todayAvgOrder = $todayTransactions > 0 ? $todaySales / $todayTransactions : 0;

        $monthSales = (clone $this->salesQuery())->whereMonth('created_at', now()->month)->whereYear('created_at', now()->year)->sum('total_amount');
        $prevMonthSales = (clone $this->salesQuery())
            ->whereMonth('created_at', now()->subMonthNoOverflow()->month)
            ->whereYear('created_at', now()->subMonthNoOverflow()->year)
            ->sum('total_amount');
        $yearSales = (clone $this->salesQuery())->whereYear('created_at', now()->year)->sum('total_amount');

        /* ── Inventory counters ───────────────────────────── */
        $products = Product::where('is_active', true)->get(['id', 'name', 'sku', 'current_stock', 'minimum_stock', 'cost_price', 'selling_price']);
        $totalProducts = Product::count();
        $outOfStockCount = $products->where('current_stock', '<=', 0)->count();
        $criticalStockCount = $products->filter(fn ($p) => $p->current_stock > 0 && $p->current_stock <= max(1, (int) ceil($p->minimum_stock * 0.5)))->count();
        $lowStockProducts = $products->filter(fn ($p) => $p->current_stock > max(1, (int) ceil($p->minimum_stock * 0.5)) && $p->current_stock <= $p->minimum_stock)->count();
        $healthyStockCount = max(0, $totalProducts - $outOfStockCount - $criticalStockCount - $lowStockProducts);
        $activeUsers = User::where('is_active', true)->count();
        $totalCategories = Category::count();
        $totalSuppliers = Supplier::count();

        /* ── Analytics series (daily / weekly / monthly) ──── */
        $dailyChart = $this->seriesByDay(7);
        $weeklyChart = $this->seriesByWeek(12);
        $monthlyChart = $this->seriesByMonth(12);

        /* ── Revenue vs Expenses (COGS) vs Profit, 6 months ─ */
        $cogsRows = DB::table('sale_items')
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->join('products', 'products.id', '=', 'sale_items.product_id')
            ->selectRaw("DATE_FORMAT(sales.created_at, '%Y-%m') as ym")
            ->selectRaw('SUM(sale_items.quantity * products.cost_price) as cogs')
            ->whereNull('sales.deleted_at')
            ->whereRaw('sale_items.created_at >= ?', [now()->subMonths(5)->startOfMonth()])
            ->groupBy('ym')
            ->pluck('cogs', 'ym');

        $revenueRows = Sale::selectRaw("DATE_FORMAT(created_at, '%Y-%m') as ym")
            ->selectRaw('SUM(total_amount) as revenue')
            ->where('created_at', '>=', now()->subMonths(5)->startOfMonth())
            ->groupBy('ym')
            ->pluck('revenue', 'ym');

        $financeLabels = [];
        $financeRevenue = [];
        $financeExpenses = [];
        $financeProfit = [];
        for ($i = 5; $i >= 0; $i--) {
            $month = now()->subMonths($i);
            $ym = $month->format('Y-m');
            $rev = (float) ($revenueRows[$ym] ?? 0);
            $cogs = (float) ($cogsRows[$ym] ?? 0);
            $financeLabels[] = $month->format('M');
            $financeRevenue[] = round($rev, 2);
            $financeExpenses[] = round($cogs, 2);
            $financeProfit[] = round($rev - $cogs, 2);
        }

        /* ── Smart restocking recommendations ─────────────── */
        $velocity = SaleItem::query()
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->selectRaw('sale_items.product_id, SUM(sale_items.quantity) as sold_30d')
            ->where('sale_items.created_at', '>=', now()->subDays(30))
            ->groupBy('sale_items.product_id')
            ->pluck('sold_30d', 'product_id');

        $recommendations = Product::with(['supplier:id,name'])
            ->where('is_active', true)
            ->whereColumn('current_stock', '<=', DB::raw('minimum_stock'))
            ->orderBy('current_stock')
            ->limit(6)
            ->get()
            ->map(function ($p) use ($velocity) {
                $dailyRate = (($velocity[$p->id] ?? 0) ?: 3) / 30; // fallback assumption: 3 units/mo
                $daysLeft = $dailyRate > 0 ? (int) floor($p->current_stock / $dailyRate) : null;
                return (object) [
                    'product' => $p,
                    'stock' => $p->current_stock,
                    'reorder_level' => $p->minimum_stock,
                    'suggested_qty' => max($p->minimum_stock * 2 - $p->current_stock, 10),
                    'daily_rate' => round($dailyRate, 2),
                    'depletion_date' => $daysLeft !== null ? now()->addDays(min($daysLeft, 365)) : null,
                    'days_left' => $daysLeft,
                    'supplier' => $p->supplier,
                ];
            });

        $fastMovers = SaleItem::query()
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->join('products', 'products.id', '=', 'sale_items.product_id')
            ->selectRaw('products.id, products.name, SUM(sale_items.quantity) as total_qty')
            ->where('sale_items.created_at', '>=', now()->subDays(30))
            ->groupBy('products.id', 'products.name')
            ->orderByDesc('total_qty')
            ->limit(4)
            ->get();

        /* ── Top selling products widget ──────────────────── */
        $topProducts = $this->reportService->bestSellingProducts(5);

        /* ── Recent sales table ───────────────────────────── */
        $recentSales = Sale::with(['user:id,name', 'items'])->orderBy('created_at', 'desc')->take(8)->get();

        /* ── Activity timeline (movements + sales) ────────── */
        $movements = StockMovement::with(['product:id,name', 'user:id,name'])
            ->latest()->take(8)->get()
            ->map(fn ($m) => (object) [
                'type' => 'movement',
                'verb' => $m->type === 'IN' || $m->type === 'in' ? 'Inventory Updated' : ($m->type === 'ADJUST' ? 'Stock Adjusted' : 'Stock Released'),
                'icon' => $m->type === 'IN' || $m->type === 'in' ? 'boxes-stacked' : 'sliders',
                'color' => $m->type === 'IN' || $m->type === 'in' ? 'success' : 'warning',
                'detail' => sprintf('%s · %s (%+d)', $m->product->name ?? 'Product', ucfirst(strtolower($m->type ?? 'update')), $m->quantity),
                'actor' => $m->user->name ?? 'System',
                'at' => $m->created_at,
            ]);

        $salesFeed = $recentSales->take(5)->map(fn ($s) => (object) [
            'type' => 'sale',
            'verb' => 'Sale Completed',
            'icon' => 'cash-register',
            'color' => 'primary',
            'detail' => sprintf('%s · ₱%s · %s', $s->invoice_number, number_format($s->total_amount, 2), $s->user->name ?? 'Cashier'),
            'actor' => $s->user->name ?? 'Cashier',
            'at' => $s->created_at,
        ]);

        $activityFeed = $movements->concat($salesFeed)
            ->sortByDesc(fn ($a) => $a->at)
            ->take(7)
            ->values();

        /* ── Cashier performance ──────────────────────────── */
        $cashierSales = Sale::select('user_id', DB::raw('COUNT(*) as transactions'), DB::raw('SUM(total_amount) as total'))
            ->whereDate('created_at', today())
            ->with('user:id,name')
            ->groupBy('user_id')
            ->get();

        $chartData = $dailyChart;
        $topProductToday = SaleItem::select('product_id', DB::raw('SUM(quantity) as total_qty'))
            ->whereHas('sale', fn ($q) => $q->whereDate('created_at', today()))
            ->with('product:id,name')
            ->groupBy('product_id')
            ->orderByDesc('total_qty')
            ->first();

        return view('admin.dashboard', compact(
            'todaySales', 'yesterdaySales', 'todayTransactions', 'todayAvgOrder',
            'monthSales', 'prevMonthSales', 'yearSales',
            'totalProducts', 'totalCategories', 'totalSuppliers', 'activeUsers',
            'lowStockProducts', 'outOfStockCount', 'criticalStockCount', 'healthyStockCount',
            'dailyChart', 'weeklyChart', 'monthlyChart',
            'financeLabels', 'financeRevenue', 'financeExpenses', 'financeProfit',
            'recommendations', 'fastMovers', 'topProducts',
            'recentSales', 'activityFeed', 'cashierSales', 'topProductToday'
        ) + ['chartData' => $chartData]);
    }

    protected function salesQuery()
    {
        return Sale::query();
    }

    protected function seriesByDay(int $days)
    {
        $start = now()->subDays($days - 1)->startOfDay();
        $rows = Sale::selectRaw('DATE(created_at) as bucket, SUM(total_amount) as total')
            ->where('created_at', '>=', $start)
            ->groupBy('bucket')->pluck('total', 'bucket');
        $out = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $d = now()->subDays($i);
            $out[] = ['label' => $d->format('D M d'), 'value' => (float) ($rows[$d->toDateString()] ?? 0)];
        }
        return collect($out);
    }

    protected function seriesByWeek(int $weeks)
    {
        $start = now()->subWeeks($weeks - 1)->startOfWeek();
        $rows = Sale::selectRaw("DATE_FORMAT(DATE_SUB(created_at, INTERVAL WEEKDAY(created_at) DAY), '%x-%v') as bucket, SUM(total_amount) as total")
            ->where('created_at', '>=', $start)
            ->groupBy('bucket')->pluck('total', 'bucket');
        $out = [];
        for ($i = $weeks - 1; $i >= 0; $i--) {
            $w = now()->subWeeks($i)->startOfWeek();
            $key = $w->format('o-\WW');
            $isoKey = sprintf('%04d-%02d', (int)$w->format('o'), (int)$w->format('W'));
            $val = $rows[$isoKey] ?? $rows[$key] ?? 0;
            $out[] = ['label' => $w->format('M d'), 'value' => (float) $val];
        }
        return collect($out);
    }

    protected function seriesByMonth(int $months)
    {
        $start = now()->subMonths($months - 1)->startOfMonth();
        $rows = Sale::selectRaw("DATE_FORMAT(created_at, '%Y-%m') as bucket, SUM(total_amount) as total")
            ->where('created_at', '>=', $start)
            ->groupBy('bucket')->pluck('total', 'bucket');
        $out = [];
        for ($i = $months - 1; $i >= 0; $i--) {
            $m = now()->subMonthsNoOverflow($i);
            $out[] = ['label' => $m->format('M y'), 'value' => (float) ($rows[$m->format('Y-m')] ?? 0)];
        }
        return collect($out);
    }

    public function exportTodaySales(\App\Services\XlsxExporter $xlsx)
    {
        $sales = Sale::with('user', 'items.product')
            ->whereDate('created_at', today())
            ->orderBy('created_at')
            ->get();

        $headers = ['Invoice', 'Cashier', 'Items', 'Subtotal (₱)', 'Discount (₱)', 'Total (₱)', 'Paid (₱)', 'Change (₱)', 'Payment', 'Status', 'Date'];

        $rows = $sales->map(fn (Sale $sale) => [
            $sale->invoice_number,
            $sale->user->name ?? 'N/A',
            ['v' => (int) $sale->items->sum('quantity'), 'type' => 'n'],
            ['v' => (float) $sale->subtotal, 'type' => 'n'],
            ['v' => (float) $sale->discount, 'type' => 'n'],
            ['v' => (float) $sale->total_amount, 'type' => 'n'],
            ['v' => (float) $sale->paid_amount, 'type' => 'n'],
            ['v' => (float) $sale->change_amount, 'type' => 'n'],
            ucfirst($sale->payment_method),
            ucfirst($sale->payment_status ?? 'paid'),
            $sale->created_at?->format('Y-m-d h:i A') ?? '—',
        ])->all();

        $rows[] = [];
        $rows[] = ['', 'Summary'];
        $rows[] = ['', 'Transactions', ['v' => $sales->count(), 'type' => 'n']];
        $rows[] = ['', 'Items Sold', ['v' => (int) $sales->sum(fn ($s) => $s->items->sum('quantity')), 'type' => 'n']];
        $rows[] = ['', 'Total Revenue (₱)', ['v' => round((float) $sales->sum('total_amount'), 2), 'type' => 'n']];

        $path = $xlsx->build('Today Sales', $headers, $rows);

        return response()->download($path, 'today-sales-' . today()->format('Y-m-d') . '.xlsx')
            ->deleteFileAfterSend(true);
    }
}
