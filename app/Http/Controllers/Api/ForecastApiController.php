<?php
namespace App\Http\Controllers\Api;
use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Services\ForecastService;
use Illuminate\Http\Request;
class ForecastApiController extends Controller
{
    protected ForecastService $forecastService;
    public function __construct(ForecastService $forecastService)
    {
        $this->forecastService = $forecastService;
    }
    public function forecast(Product $product, Request $request)
    {
        $horizon = max(7, min(90, (int) $request->input('horizon', 7)));
        return response()->json($this->forecastService->generateForecast($product, $horizon));
    }

    public function batch(Request $request, string $ids)
    {
        $horizon = max(7, min(90, (int) $request->input('horizon', 7)));
        $idList = array_slice(array_filter(array_map('intval', explode(',', $ids))), 0, 50);
        $forecasts = [];
        foreach (Product::whereIn('id', $idList)->get() as $product) {
            $forecasts[] = $this->forecastService->generateForecast($product, $horizon);
        }
        return response()->json(['forecasts' => $forecasts]);
    }
}
