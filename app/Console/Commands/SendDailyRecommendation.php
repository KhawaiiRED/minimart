<?php

namespace App\Console\Commands;

use App\Models\Notification;
use App\Models\SaleItem;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class SendDailyRecommendation extends Command
{
    protected $signature = 'recommend:best-product';
    protected $description = 'Send a daily notification to admins recommending the best product today';

    /** Hour of day the daily notification is due. */
    private const SEND_HOUR = 20;

    /** Types that satisfy the "already sent today" guard. */
    private const TYPES = ['daily_recommendation', 'daily_no_sales'];

    public function handle()
    {
        // The scheduler ticks every minute so it can catch up after an outage.
        // Do nothing until the notification is actually due — no DB query before this.
        if (now()->hour < self::SEND_HOUR) {
            $this->comment('Not due yet (due at ' . self::SEND_HOUR . ':00). Skipping.');
            return;
        }

        $today = today()->toDateString();
        $alreadySent = Notification::whereIn('type', self::TYPES)
            ->whereDate('created_at', $today)
            ->exists();
        if ($alreadySent) {
            $this->info('Daily notification already sent today. Skipping.');
            return;
        }

        $admins = User::where('role', 'admin')->where('is_active', true)->get();
        if ($admins->isEmpty()) {
            $this->warn('No active admin users found.');
            return;
        }

        $best = $this->findBestProduct();

        if (!$best) {
            // Still notify so a quiet store never looks like a broken scheduler.
            $title = 'No recent sales';
            $message = 'No sales recorded in the last 30 days. Check store activity, product availability and cashier usage.';
            foreach ($admins as $admin) {
                Notification::create([
                    'user_id' => $admin->id,
                    'type' => 'daily_no_sales',
                    'title' => $title,
                    'message' => $message,
                    'icon' => 'triangle-exclamation',
                    'color' => 'warning',
                    'is_read' => false,
                ]);
            }
            $this->warn("No sales data — sent 'no recent sales' notice to {$admins->count()} admin(s).");
            return;
        }

        $product = $best->product;
        $periodLabel = match ($best->period) {
            'today' => 'today',
            'yesterday' => 'yesterday',
            'last7days' => 'in the last 7 days',
            'last30days' => 'in the last 30 days',
            default => 'recently',
        };

        $title = 'Best product ' . ($best->period === 'today' ? 'today' : 'recommendation');
        $message = sprintf(
            '%s is your best seller %s — %d unit(s) sold worth ₱%s. Keep it in stock!',
            $product->name,
            $periodLabel,
            $best->total_quantity,
            number_format($best->total_revenue, 2)
        );

        foreach ($admins as $admin) {
            Notification::create([
                'user_id' => $admin->id,
                'type' => 'daily_recommendation',
                'title' => $title,
                'message' => $message,
                'icon' => 'trophy',
                'color' => 'success',
                'is_read' => false,
            ]);
        }

        $this->info("Notification sent to {$admins->count()} admin(s): {$product->name}");
    }

    private function findBestProduct(): ?object
    {
        // Widest window last, so short windows win when they have data.
        $periods = ['today', 'yesterday', 'last7days', 'last30days'];

        foreach ($periods as $label) {
            $query = SaleItem::select(
                'product_id',
                DB::raw('SUM(quantity) as total_quantity'),
                DB::raw('SUM(subtotal) as total_revenue')
            )->with('product')->groupBy('product_id')->orderByDesc('total_quantity');

            match ($label) {
                'today' => $query->whereHas('sale', fn($q) => $q->whereDate('created_at', today())),
                'yesterday' => $query->whereHas('sale', fn($q) => $q->whereDate('created_at', today()->subDay())),
                'last7days' => $query->where('created_at', '>=', now()->subDays(6)->startOfDay()),
                default => $query->where('created_at', '>=', now()->subDays(29)->startOfDay()),
            };

            $row = $query->first();
            if ($row && $row->product) {
                $row->period = $label;
                return $row;
            }
        }

        return null;
    }
}
