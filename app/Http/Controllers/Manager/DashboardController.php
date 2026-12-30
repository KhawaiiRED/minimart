<?php

namespace App\Http\Controllers\Manager;

use App\Http\Controllers\Controller;
use App\Models\Sale;
use App\Models\Product;
use App\Models\SaleItem;
use App\Services\InventoryService;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    protected InventoryService $inventoryService;

    public function __construct(InventoryService $inventoryService)
    {
        $this->inventoryService = $inventoryService;
    }

    public function index()
    {
        $todaySales = Sale::whereDate('created_at', today())->sum('total_amount');
        $weekSales = Sale::whereBetween('created_at', [now()->startOfWeek(), now()->endOfWeek()])->sum('total_amount');
        $monthSales = Sale::whereMonth('created_at', now()->month)->whereYear('created_at', now()->year)->sum('total_amount');

        $lowStockCount = Product::whereColumn('current_stock', '<=', 'minimum_stock')
            ->where('is_active', true)->count();
        $outOfStockCount = Product::where('current_stock', '<=', 0)
            ->where('is_active', true)->count();
        $inventoryValue = $this->inventoryService->getTotalInventoryValue();

        $recentSales = Sale::with('user')->latest()->take(10)->get();

        $chartData = Sale::select(
            DB::raw('DATE(created_at) as date'),
            DB::raw('SUM(total_amount) as total')
        )
            ->whereDate('created_at', '>=', now()->subDays(7))
            ->groupBy('date')
            ->orderBy('date')
            ->get();

        return view('manager.dashboard', compact(
            'todaySales', 'weekSales', 'monthSales',
            'lowStockCount', 'outOfStockCount', 'inventoryValue',
            'recentSales', 'chartData'
        ));
    }
}