<?php
namespace App\Http\Controllers\Admin;
use App\Http\Controllers\Controller;
use App\Models\Forecast;
use App\Models\ForecastResult;
use App\Models\Product;
use App\Services\ForecastService;
use Illuminate\Http\Request;
use Barryvdh\DomPDF\Facade\Pdf;
class ForecastController extends Controller
{
    protected ForecastService $forecastService;
    public function __construct(ForecastService $forecastService) { $this->forecastService = $forecastService; }
    public function index(Request $request) {
        $products = Product::where('is_active', true)->orderBy('name')->get();
        $selectedProduct = null;
        $forecast = null;
        $reorder = null;
        $historicalSales = collect();
        if ($request->has('product_id')) {
            $selectedProduct = Product::findOrFail($request->product_id);
        $horizon = (int) $request->input('horizon', 30);
            $forecast = $this->forecastService->generateForecast($selectedProduct, $horizon);
            $selectedProduct->load('forecasts.results');
            $reorder = $this->forecastService->getReorderPoint($selectedProduct);
            $historicalSales = \App\Models\SaleItem::selectRaw('DATE(sales.created_at) as date, SUM(sale_items.quantity) as total')
                ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
                ->where('sale_items.product_id', $selectedProduct->id)
                ->where('sales.created_at', '>=', now()->subDays(90))
                ->groupBy('date')
                ->orderBy('date')
                ->pluck('total', 'date');
        }
        $recentForecasts = Forecast::with('product')->latest()->take(10)->get();

        // ── Future outlook analysis for the selected product ────────────
        $analysis = null;
        $forecastRecords = collect();
        if ($selectedProduct && $forecast) {
            $results = $forecast->results->sortBy('forecast_date')->values();
            $totalFc = (float) $results->sum('predicted_sales');
            $n = max(1, $results->count());
            $avgDaily = $totalFc / $n;

            $chunk = max(1, (int) ceil($n / 3));
            $firstThird = (float) $results->take($chunk)->avg('predicted_sales');
            $lastThird = (float) $results->slice(-$chunk)->avg('predicted_sales');
            $momentum = $firstThird > 0 ? ($lastThird - $firstThird) / $firstThird : ($lastThird > 0 ? 1 : 0);

            $hist = collect($historicalSales);
            $last30 = (float) $hist->filter(fn ($v, $k) => $k >= now()->subDays(30)->toDateString())->sum();
            $prev30 = (float) $hist->filter(fn ($v, $k) => $k >= now()->subDays(60)->toDateString() && $k < now()->subDays(30)->toDateString())->sum();
            $growth = $prev30 > 0 ? ($last30 - $prev30) / $prev30 : ($last30 > 0 ? 1 : 0);
            $recentAvg = $last30 / 30;

            $clamp = fn ($v) => max(-1, min(1, $v));
            $demandRatio = $recentAvg > 0 ? $avgDaily / $recentAvg : ($avgDaily > 0 ? 1.5 : 1.0);
            $demandScore = max(0, min(2, $demandRatio)) / 2 * 100;
            $momentumScore = ($clamp($momentum) + 1) / 2 * 100;
            $trendScore = ($clamp($growth) + 1) / 2 * 100;
            $score = round(0.4 * $demandScore + 0.3 * $momentumScore + 0.3 * $trendScore);

            $outlookKey = ($momentum + $growth) / 2;
            $outlook = $outlookKey >= 0.1 ? 'Rising' : ($outlookKey <= -0.1 ? 'Declining' : 'Stable');

            $fcTrend = $momentum * 100;
            $recentPct = $growth * 100;
            $fcPart = $fcTrend >= 5 ? sprintf('forecast climbing %.0f%% across the horizon', $fcTrend)
                : ($fcTrend <= -5 ? sprintf('forecast easing %.0f%% across the horizon', abs($fcTrend)) : 'forecast holding steady');
            $trendPart = $recentPct >= 5 ? sprintf('sales up %.0f%% vs prior 30 days', $recentPct)
                : ($recentPct <= -5 ? sprintf('sales down %.0f%% vs prior 30 days', abs($recentPct)) : 'sales flat vs prior 30 days');

            $reason = sprintf('%s · %s · %s units projected over %d days (₱%s)',
                $fcPart, $trendPart, number_format($totalFc), $horizon, number_format($totalFc * $selectedProduct->selling_price, 0));
            $verdict = $outlook === 'Rising'
                ? 'Yes — strong future demand, good to sell and stock'
                : ($outlook === 'Declining' ? 'Caution — demand is fading, avoid overstocking' : 'OK — steady demand, safe to keep selling');

            $analysis = compact('totalFc', 'avgDaily', 'momentum', 'growth', 'score', 'outlook', 'reason', 'verdict', 'demandRatio');

            $forecastRecords = Forecast::where('product_id', $selectedProduct->id)
                ->with('results')
                ->latest()
                ->take(10)
                ->get();
        }

        return view('admin.forecasts.index', compact('products', 'selectedProduct', 'forecast', 'reorder', 'recentForecasts', 'historicalSales', 'analysis', 'forecastRecords'));
    }
    /** Export a single product's forecast as .xlsx */
    public function exportXlsx(Request $request, \App\Services\XlsxExporter $xlsx)
    {
        $selectedProduct = Product::find($request->input('product_id'));
        if (!$selectedProduct) {
            return redirect()->route('admin.forecasts.index')->with('error', 'Select a product first');
        }
        $horizon = (int) $request->input('horizon', 30);
        $forecast = $this->forecastService->generateForecast($selectedProduct, $horizon);

        $headers = ['Date', 'Forecast Units', 'Low Est.', 'High Est.'];
        $rows = $forecast->results->sortBy('forecast_date')->map(fn (ForecastResult $r) => [
            $r->forecast_date->format('M d, Y'),
            ['v' => (int) $r->predicted_sales, 'type' => 'n'],
            $r->lower_bound !== null ? ['v' => (int) $r->lower_bound, 'type' => 'n'] : '—',
            $r->upper_bound !== null ? ['v' => (int) $r->upper_bound, 'type' => 'n'] : '—',
        ])->values()->all();

        $total = (float) $forecast->results->sum('predicted_sales');
        $count = max(1, $forecast->results->count());
        $avg = $total / $count;

        $rows[] = [];
        $rows[] = ['', 'Summary'];
        $rows[] = ['', 'Product', $selectedProduct->name];
        $rows[] = ['', 'Horizon', ['v' => $horizon, 'type' => 'n']];
        $rows[] = ['', 'Total projected (' . $horizon . ' days)', ['v' => (int) $total, 'type' => 'n']];
        $rows[] = ['', 'Avg daily units', ['v' => round($avg, 1), 'type' => 'n']];
        $rows[] = ['', 'Projected revenue (₱)', ['v' => round($total * (float) $selectedProduct->selling_price, 2), 'type' => 'n']];
        $rows[] = ['', 'Generated', now()->format('M d, Y h:i A')];

        $path = $xlsx->build('Forecast - ' . $selectedProduct->name, $headers, $rows);
        $filename = 'forecast-' . preg_replace('/[^A-Za-z0-9]+/', '-', $selectedProduct->name) . '-' . $horizon . 'd-' . now()->format('Ymd-His') . '.xlsx';

        return response()->download($path, $filename)->deleteFileAfterSend(true);
    }

    public function create() { $products = Product::where('is_active', true)->orderBy('name')->get(); return view('admin.forecasts.create', compact('products')); }
    public function store(Request $request)
    {
        $data = $request->validate(['product_id' => 'required|exists:products,id', 'horizon' => 'required|integer|min:1|max:365']);
        $product = Product::findOrFail($data['product_id']);
        $forecast = $this->forecastService->generateForecast($product, $data['horizon']);
        return redirect()->route('admin.forecasts.index', ['product_id' => $product->id, 'horizon' => $data['horizon']])->with('success', 'Forecast generated for ' . $product->name);
    }
    public function batchStore(Request $request)
    {
        $data = $request->validate(['horizon' => 'required|integer|min:1|max:365']);
        $products = Product::where('is_active', true)->pluck('id')->toArray();
        if (empty($products)) {
            return redirect()->route('admin.forecasts.index')->with('error', 'No active products found');
        }
        $this->forecastService->batchForecast($products, $data['horizon']);
        return redirect()->route('admin.forecasts.index')->with('success', 'Forecast generated for all ' . count($products) . ' products');
    }

    public function multiForecast(Request $request)
    {
        $products = Product::where('is_active', true)->orderBy('name')->get();
        $selectedProducts = collect();
        $forecasts = [];
        $horizon = (int) $request->input('horizon', 30);

        if ($request->has('product_ids')) {
            $ids = $request->input('product_ids');
            if (is_string($ids)) {
                $ids = array_filter(array_map('trim', explode(',', $ids)));
            }
            $ids = array_map('intval', (array)$ids);
            $selectedProducts = Product::whereIn('id', $ids)->get();

            foreach ($selectedProducts as $product) {
                $forecast = $this->forecastService->generateForecast($product, $horizon);
                $forecasts[$product->id] = $forecast;
            }
        }

        $historicalPerProduct = [];
        if ($selectedProducts->count()) {
            foreach ($selectedProducts as $product) {
                $historicalPerProduct[$product->id] = \App\Models\SaleItem::selectRaw('DATE(sales.created_at) as date, SUM(sale_items.quantity) as total')
                    ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
                    ->where('sale_items.product_id', $product->id)
                    ->where('sales.created_at', '>=', now()->subDays(90))
                    ->groupBy('date')->orderBy('date')->pluck('total', 'date')->toArray();
            }
        }

        $productsJson = $products->map(function($p) {
            return ['id' => $p->id, 'name' => $p->name, 'sku' => $p->sku ?? '', 'barcode' => $p->barcode ?? ''];
        })->values()->toArray();
        
        $selectedIds = $selectedProducts->pluck('id')->toArray();

        $ranking = $this->futureRanking($selectedProducts, $forecasts, $historicalPerProduct);

        return view('admin.forecasts.multi', compact('products', 'selectedProducts', 'forecasts', 'horizon', 'productsJson', 'selectedIds', 'historicalPerProduct', 'ranking'));
    }


    /** Future Demand Potential ranking: 40% projected demand + 30% forecast trajectory + 30% recent growth */
    /** Export the multi-product forecast (summary + daily matrix) as .xlsx */
    public function multiExportXlsx(Request $request, \App\Services\XlsxExporter $xlsx)
    {
        $ids = $request->input('product_ids');
        if (is_string($ids)) {
            $ids = array_filter(array_map('trim', explode(',', $ids)));
        }
        $ids = array_map('intval', (array) ($ids ?: []));
        $selectedProducts = Product::whereIn('id', $ids)->orderBy('name')->get();
        if ($selectedProducts->isEmpty()) {
            return redirect()->route('admin.forecasts.multi')->with('error', 'Select at least one product first');
        }

        $horizon = (int) $request->input('horizon', 30);
        $forecasts = [];
        $historicalPerProduct = [];
        foreach ($selectedProducts as $product) {
            $forecasts[$product->id] = $this->forecastService->generateForecast($product, $horizon);
            $historicalPerProduct[$product->id] = \App\Models\SaleItem::selectRaw('DATE(sales.created_at) as date, SUM(sale_items.quantity) as total')
                ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
                ->where('sale_items.product_id', $product->id)
                ->where('sales.created_at', '>=', now()->subDays(90))
                ->groupBy('date')->orderBy('date')->pluck('total', 'date')->toArray();
        }
        $ranking = $this->futureRanking($selectedProducts, $forecasts, $historicalPerProduct);

        // ── Section 1: future-demand ranking ──
        $headers = ['Rank', 'Product', 'Outlook', 'Trend (30d)', 'Projected Units', 'Avg/Day', 'Future Score', 'Why / Verdict'];
        $rows = [];
        foreach ($ranking as $i => $r) {
            $rows[] = [
                ['v' => $i + 1, 'type' => 'n'],
                $r['product']->name,
                $r['outlook'],
                sprintf('%s%.0f%%', $r['growth'] >= 0 ? '+' : '', $r['growth'] * 100),
                ['v' => (int) $r['total'], 'type' => 'n'],
                ['v' => $r['avgDaily'], 'type' => 'n'],
                ['v' => $r['score'], 'type' => 'n'],
                $r['reason'] . ' — ' . $r['verdict'],
            ];
        }

        $totalAll = (float) $ranking->sum('total');
        $rows[] = [];
        $rows[] = ['', 'Horizon (days)', ['v' => $horizon, 'type' => 'n']];
        $rows[] = ['', 'Total projected units', ['v' => (int) $totalAll, 'type' => 'n']];
        $rows[] = ['', 'Generated', now()->format('M d, Y h:i A')];
        $rows[] = [];

        // ── Section 2: daily forecast matrix ──
        $productIds = $selectedProducts->pluck('id')->all();
        $dateSet = [];
        foreach ($productIds as $pid) {
            foreach ($forecasts[$pid]->results as $res) {
                $dateSet[$res->forecast_date->toDateString()] = true;
            }
        }
        ksort($dateSet);

        $rows[] = [['v' => 'Daily Forecast (units)', 'type' => 'h']];
        $matrixHeader = [['v' => 'Date', 'type' => 'h']];
        foreach ($selectedProducts as $p) {
            $matrixHeader[] = ['v' => $p->name, 'type' => 'h'];
        }
        $rows[] = $matrixHeader;

        foreach (array_keys($dateSet) as $date) {
            $row = [date('M d, Y', strtotime($date))];
            foreach ($productIds as $pid) {
                $hit = $forecasts[$pid]->results->first(fn ($res) => $res->forecast_date->toDateString() === $date);
                $row[] = ['v' => $hit ? (int) $hit->predicted_sales : 0, 'type' => 'n'];
            }
            $rows[] = $row;
        }

        $path = $xlsx->build('Multi Forecast', $headers, $rows);
        $filename = 'multi-forecast-' . $horizon . 'd-' . now()->format('Ymd-His') . '.xlsx';

        return response()->download($path, $filename)->deleteFileAfterSend(true);
    }

    private function futureRanking($selectedProducts, array $forecasts, array $historicalPerProduct)
    {
        $ranking = collect();
        if ($selectedProducts->count()) {
            $stats = [];
            $maxAvg = 0;
            foreach ($selectedProducts as $product) {
                $results = isset($forecasts[$product->id])
                    ? $forecasts[$product->id]->results->sortBy('forecast_date')->values()
                    : collect();
                $total = (float) $results->sum('predicted_sales');
                $n = max(1, $results->count());
                $avgDaily = $total / $n;
                $maxAvg = max($maxAvg, $avgDaily);

                // Forecast trajectory: last third vs first third of horizon
                $chunk = max(1, (int) ceil($n / 3));
                $firstThird = (float) $results->take($chunk)->avg('predicted_sales');
                $lastThird = (float) $results->slice(-$chunk)->avg('predicted_sales');
                $momentum = $firstThird > 0 ? ($lastThird - $firstThird) / $firstThird : ($lastThird > 0 ? 1 : 0);

                // Recent sales trend: last 30 days vs prior 30 days
                $hist = $historicalPerProduct[$product->id] ?? [];
                $within = function (array $hist, string $from, string $to) {
                    $sum = 0;
                    foreach ($hist as $date => $qty) {
                        if ($date >= $from && $date <= $to) $sum += $qty;
                    }
                    return $sum;
                };
                $last30 = $within($hist, now()->subDays(30)->toDateString(), now()->toDateString());
                $prev30 = $within($hist, now()->subDays(60)->toDateString(), now()->subDays(31)->toDateString());
                $growth = $prev30 > 0 ? ($last30 - $prev30) / $prev30 : ($last30 > 0 ? 1 : 0);

                $clamp = fn($v) => max(-1, min(1, $v));
                $momentumScore = ($clamp($momentum) + 1) / 2 * 100;
                $trendScore    = ($clamp($growth) + 1) / 2 * 100;

                $stats[] = compact('product', 'results', 'total', 'avgDaily', 'momentum', 'growth', 'momentumScore', 'trendScore');
            }
            foreach ($stats as $idx => $s) {
                $stats[$idx]['demandScore'] = $maxAvg > 0 ? ($s['avgDaily'] / $maxAvg) * 100 : 0;
                $stats[$idx]['score'] = round(0.4 * $stats[$idx]['demandScore'] + 0.3 * $s['momentumScore'] + 0.3 * $s['trendScore']);
                $outlookKey = ($s['momentum'] + $s['growth']) / 2;
                $stats[$idx]['outlook'] = $outlookKey >= 0.1 ? 'Rising'
                    : ($outlookKey <= -0.1 ? 'Declining' : 'Stable');

                // Plain-language explanation: why this product is (or isn't) good to sell in the future
                $fcTrend = $s['momentum'] * 100;
                $recent  = $s['growth'] * 100;
                $fcPart = $fcTrend >= 5 ? sprintf('forecast climbing %.0f%% across the horizon', $fcTrend)
                    : ($fcTrend <= -5 ? sprintf('forecast easing %.0f%% across the horizon', abs($fcTrend)) : 'forecast holding steady');
                $trendPart = $recent >= 5 ? sprintf('sales up %.0f%% vs prior 30 days', $recent)
                    : ($recent <= -5 ? sprintf('sales down %.0f%% vs prior 30 days', abs($recent)) : 'sales flat vs prior 30 days');
                $stats[$idx]['reason'] = sprintf('%s · %s · %s units projected (₱%s)',
                    $fcPart, $trendPart, number_format($s['total']), number_format($s['total'] * $s['product']->selling_price, 0));
                $stats[$idx]['verdict'] = $stats[$idx]['outlook'] === 'Rising'
                    ? 'Yes — strong future demand, good to sell and stock'
                    : ($stats[$idx]['outlook'] === 'Declining'
                        ? 'Caution — demand is fading, avoid overstocking'
                        : 'OK — steady demand, safe to keep selling');
            }
            $ranking = collect($stats)->sortByDesc('score')->values();
        }
        return $ranking;
    }

    public function show(Product $product, Request $request)
    {
        $horizon = (int) $request->input('horizon', 30);
        $forecast = $this->forecastService->generateForecast($product, $horizon);
        $product->load('forecasts.results');
        return view('admin.forecasts.show', compact('product', 'forecast', 'horizon'));
    }

    public function downloadPdf(Product $product, Request $request)
    {
        $horizon = (int) $request->input('horizon', 30);
        $forecast = $this->forecastService->generateForecast($product, $horizon);
        $product->load('forecasts.results');
        $reorder = $this->forecastService->getReorderPoint($product);

        $pdf = Pdf::loadView('admin.forecasts.pdf.single', compact('product', 'forecast', 'horizon', 'reorder'))
            ->setPaper('a4', 'portrait')
            ->setOptions([
                'isHtml5ParserEnabled' => true,
                'isRemoteEnabled' => false,
                'defaultFont' => 'helvetica',
                'isFontSubsettingEnabled' => true,
            ]);

        $filename = 'forecast-' . $product->slug . '-' . $horizon . 'd-' . now()->format('Y-m-d') . '.pdf';
        return $pdf->download($filename);
    }

    public function downloadMultiPdf(Request $request)
    {
        $horizon = (int) $request->input('horizon', 30);
        $selectedProducts = collect();
        $forecasts = [];

        $ids = $request->input('product_ids');
        if (is_string($ids)) {
            $ids = array_filter(array_map('trim', explode(',', $ids)));
        }
        $ids = array_map('intval', (array)($ids ?? []));
        
        if (!empty($ids)) {
            $selectedProducts = Product::whereIn('id', $ids)->get();
            foreach ($selectedProducts as $product) {
                $forecast = $this->forecastService->generateForecast($product, $horizon);
                $forecasts[$product->id] = $forecast;
            }
        }

        $pdf = Pdf::loadView('admin.forecasts.pdf.multi', compact('selectedProducts', 'forecasts', 'horizon'))
            ->setPaper('a4', 'landscape')
            ->setOptions([
                'isHtml5ParserEnabled' => true,
                'isRemoteEnabled' => false,
                'defaultFont' => 'helvetica',
                'isFontSubsettingEnabled' => true,
            ]);

        $filename = 'forecast-multi-' . $selectedProducts->count() . 'products-' . $horizon . 'd-' . now()->format('Y-m-d') . '.pdf';
        return $pdf->download($filename);
    }
}
