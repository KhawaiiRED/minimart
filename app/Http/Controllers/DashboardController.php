<?php

namespace App\Http\Controllers;

use App\Models\Sale;
use App\Models\Product;
use App\Models\SaleItem;
use App\Services\InventoryService;
use App\Services\SalesService;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    protected InventoryService $inventoryService;
    protected SalesService $salesService;

    public function __construct(InventoryService $inventoryService, SalesService $salesService)
    {
        $this->inventoryService = $inventoryService;
        $this->salesService = $salesService;
    }

    public function index()
    {
        $user = auth()->user();
        
        if ($user->role === 'manager') {
            return redirect()->route('manager.dashboard');
        }
        if ($user->role === 'cashier') {
            return redirect()->route('cashier.pos');
        }

        return redirect()->route('admin.dashboard');
    }
}
