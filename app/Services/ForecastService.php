<?php
namespace App\Services;
use App\Models\Forecast;
use App\Models\ForecastResult;
use App\Models\Product;
use Illuminate\Support\Facades\Http;
class ForecastService
{
    protected string $apiUrl;
    public function __construct()
    {
        $this->apiUrl = config('app.ai_service_url', 'http://127.0.0.1:8001');
    }
    public function generateForecast(Product $product, int $horizon = 30)
    {
        try {
            $response = Http::timeout(60)->get("{$this->apiUrl}/forecast/{$product->id}", [
                'horizon' => $horizon,
            ]);
            if ($response->successful()) {
                return $this->saveForecastResults($product, $response->json(), 'prophet', $horizon);
            }
        } catch (\Exception $e) {
            return $this->generateFallbackForecast($product, $horizon);
        }
        return $this->generateFallbackForecast($product, $horizon);
    }
    public function batchForecast(array $productIds, int $horizon = 30)
    {
        $results = [];
        try {
            $response = Http::timeout(120)->get("{$this->apiUrl}/batch/" . implode(',', $productIds), [
                'horizon' => $horizon,
            ]);
            if ($response->successful()) {
                $data = $response->json();
                foreach ($data['forecasts'] ?? [] as $item) {
                    $product = Product::find($item['product_id']);
                    if ($product) {
                        $results[] = $this->saveForecastResults($product, $item, 'prophet', $horizon);
                    }
                }
                return $results;
            }
        } catch (\Exception $e) {}
        foreach ($productIds as $id) {
            $product = Product::find($id);
            if ($product) {
                $results[] = $this->generateFallbackForecast($product, $horizon);
            }
        }
        return $results;
    }
    public function getReorderPoint(Product $product)
    {
        try {
            $response = Http::timeout(30)->get("{$this->apiUrl}/reorder/{$product->id}");
            if ($response->successful()) {
                return $response->json();
            }
        } catch (\Exception $e) {}
        return [
            'product_id' => $product->id,
            'reorder_point' => $product->minimum_stock,
            'reorder_quantity' => $product->maximum_stock - $product->current_stock,
        ];
    }
    protected function saveForecastResults(Product $product, array $data, string $method, int $horizon)
    {
        $forecast = Forecast::create([
            'product_id' => $product->id,
            'user_id' => auth()->id(),
            'period' => 'daily',
            'horizon' => $horizon,
            'status' => $data['status'] ?? 'completed',
        ]);
        $predictions = $data['predictions'] ?? $data['forecast'] ?? [];
        foreach ($predictions as $pred) {
            $date = is_array($pred) ? ($pred['date'] ?? $pred['ds'] ?? now()) : now();
            $qty = is_array($pred) ? ($pred['quantity'] ?? $pred['yhat'] ?? 0) : $pred;
            $lower = is_array($pred) ? ($pred['lower_bound'] ?? $pred['yhat_lower'] ?? null) : null;
            $upper = is_array($pred) ? ($pred['upper_bound'] ?? $pred['yhat_upper'] ?? null) : null;
            ForecastResult::create([
                'forecast_id' => $forecast->id,
                'forecast_date' => $date,
                'predicted_sales' => max(0, $qty),
                'lower_bound' => $lower ? max(0, $lower) : null,
                'upper_bound' => $upper ? max(0, $upper) : null,
            ]);
        }
        return $forecast->load('results');
    }
    protected function generateFallbackForecast(Product $product, int $horizon)
    {
        $forecast = Forecast::create([
            'product_id' => $product->id,
            'user_id' => auth()->id(),
            'period' => 'daily',
            'horizon' => $horizon,
            'status' => 'completed',
        ]);
        $avgDaily = max(1, $product->saleItems()->whereHas('sale', function ($q) {
            $q->where('created_at', '>=', now()->subDays(30));
        })->avg('quantity') ?: 1);
        for ($i = 1; $i <= $horizon; $i++) {
            ForecastResult::create([
                'forecast_id' => $forecast->id,
                'forecast_date' => now()->addDays($i)->toDateString(),
                'predicted_sales' => round($avgDaily),
            ]);
        }
        return $forecast->load('results');
    }
    public function getLatestForecasts(int $limit = 10)
    {
        return Forecast::with(['product', 'results'])
            ->orderBy('created_at', 'desc')
            ->limit($limit)
            ->get();
    }
}
