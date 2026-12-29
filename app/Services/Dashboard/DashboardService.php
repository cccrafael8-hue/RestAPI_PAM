<?php

namespace App\Services\Dashboard;

use App\Models\Order;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * F16 - Agregasi Dashboard Penjualan Admin.
 *
 * Pendapatan dan produk terlaris hanya dihitung dari pesanan yang
 * pembayarannya sudah diverifikasi (disetujui) oleh admin.
 */
class DashboardService
{
    /** @var array<int, string> */
    private const VERIFIED_ORDER_STATUSES = [
        Order::STATUS_DIPROSES,
        Order::STATUS_DIKIRIM,
        Order::STATUS_SELESAI,
    ];

    /**
     * @return array<string, mixed>
     */
    public function summary(int $days = 30, int $topLimit = 5): array
    {
        $days = max(1, min($days, 365));
        $now = CarbonImmutable::now();

        $currentStart = $now->subDays($days);
        $previousStart = $currentStart->subDays($days);

        $currentRevenue = $this->verifiedRevenue($currentStart, $now);
        $previousRevenue = $this->verifiedRevenue($previousStart, $currentStart);

        $growthPercent = match (true) {
            $previousRevenue > 0 => round((($currentRevenue - $previousRevenue) / $previousRevenue) * 100, 1),
            $currentRevenue > 0 => 100.0,
            default => 0.0,
        };

        $statusCounts = $this->orderStatusCounts($currentStart, $now);
        $bestSellers = $this->bestSellers($currentStart, $now, $topLimit);

        return [
            'period_days' => $days,
            'period_start' => $currentStart->toIso8601String(),
            'period_end' => $now->toIso8601String(),
            'total_revenue' => $currentRevenue,
            'previous_revenue' => $previousRevenue,
            'revenue_growth_percent' => $growthPercent,
            'status_counts' => $statusCounts,
            'best_sellers' => $bestSellers,
        ];
    }

    private function verifiedRevenue(CarbonImmutable $start, CarbonImmutable $end): float
    {
        $totalColumn = $this->resolveOrderTotalColumn();

        if ($totalColumn !== null) {
            $total = Order::query()
                ->whereIn('status', self::VERIFIED_ORDER_STATUSES)
                ->whereHas('payments', function ($query) use ($start, $end) {
                    $query->where('status', 'approved')
                        ->whereRaw('COALESCE(verified_at, updated_at) >= ?', [$start])
                        ->whereRaw('COALESCE(verified_at, updated_at) < ?', [$end]);
                })
                ->sum($totalColumn);

            return (float) $total;
        }

        $total = DB::table('payments')
            ->join('orders', 'orders.id', '=', 'payments.order_id')
            ->whereIn('orders.status', self::VERIFIED_ORDER_STATUSES)
            ->where('payments.status', 'approved')
            ->whereRaw('COALESCE(payments.verified_at, payments.updated_at) >= ?', [$start])
            ->whereRaw('COALESCE(payments.verified_at, payments.updated_at) < ?', [$end])
            ->sum('payments.amount');

        return (float) $total;
    }

    private function resolveOrderTotalColumn(): ?string
    {
        foreach (['total', 'total_amount', 'grand_total', 'total_price'] as $column) {
            if (Schema::hasColumn('orders', $column)) {
                return $column;
            }
        }

        return null;
    }

    /**
     * @return array<string, int>
     */
    private function orderStatusCounts(CarbonImmutable $start, CarbonImmutable $end): array
    {
        $rows = Order::query()
            ->select('status', DB::raw('COUNT(*) as total'))
            ->where('created_at', '>=', $start)
            ->where('created_at', '<=', $end)
            ->groupBy('status')
            ->pluck('total', 'status');

        return [
            'pending_payment' => (int) ($rows[Order::STATUS_MENUNGGU_PEMBAYARAN] ?? 0),
            'pending_verification' => (int) ($rows[Order::STATUS_MENUNGGU_VERIFIKASI] ?? 0),
            'need_shipping' => (int) ($rows[Order::STATUS_DIPROSES] ?? 0),
            'shipped' => (int) ($rows[Order::STATUS_DIKIRIM] ?? 0),
            'completed' => (int) ($rows[Order::STATUS_SELESAI] ?? 0),
            'cancelled' => (int) ($rows[Order::STATUS_DIBATALKAN] ?? 0),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function bestSellers(CarbonImmutable $start, CarbonImmutable $end, int $limit): array
    {
        return DB::table('order_items')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->whereIn('orders.status', self::VERIFIED_ORDER_STATUSES)
            ->whereExists(function ($query) use ($start, $end) {
                $query->select(DB::raw(1))
                    ->from('payments')
                    ->whereColumn('payments.order_id', 'orders.id')
                    ->where('payments.status', 'approved')
                    ->whereRaw('COALESCE(payments.verified_at, payments.updated_at) >= ?', [$start])
                    ->whereRaw('COALESCE(payments.verified_at, payments.updated_at) < ?', [$end]);
            })
            ->select(
                'order_items.product_id',
                'order_items.product_name as name',
                DB::raw('SUM(order_items.quantity) as sold_count'),
                DB::raw('SUM(order_items.subtotal) as revenue')
            )
            ->groupBy('order_items.product_id', 'order_items.product_name')
            ->orderByDesc('sold_count')
            ->limit($limit)
            ->get()
            ->map(fn (object $row, int $index) => [
                'rank' => $index + 1,
                'product_id' => (int) $row->product_id,
                'name' => $row->name,
                'sold_count' => (int) $row->sold_count,
                'revenue' => (float) $row->revenue,
            ])
            ->values()
            ->all();
    }
}

