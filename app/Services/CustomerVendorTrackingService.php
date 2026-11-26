<?php

namespace App\Services;

use App\Models\Order;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class CustomerVendorTrackingService
{
    // The customer sees "under review" until the vendor starts preparing (accepting alone is still review).
    private const STAGES = ['review', 'preparing', 'ready', 'shipping', 'delivered'];
    private const EVENTS = ['accepted', 'preparing', 'ready', 'shipping', 'delivered', 'canceled', 'rejected'];
    private const LEGACY = [
        'confirmed' => 'accepted', 'processing' => 'preparing', 'processed' => 'ready',
        'out_for_delivery' => 'shipping', 'delivered' => 'delivered', 'canceled' => 'canceled',
        'returned' => 'returned', 'failed' => 'failed',
    ];

    public function forOrder(Order $order): array
    {
        $portions = $this->actualProgress($order);
        $forced = app(CustomerStatusOverrideService::class)->effective([(int) $order->id])[(int) $order->id] ?? null;
        if (!$forced) return $portions;

        $target = ['pending' => 'review', 'confirmed' => 'review', 'processing' => 'preparing',
            'out_for_delivery' => 'shipping', 'delivered' => 'delivered'][$forced['status']];
        $rank = array_search($target, self::STAGES, true);
        return array_map(function (array $portion) use ($target, $rank, $forced) {
            $steps = [];
            foreach ($portion['steps'] as $step) {
                $index = array_search($step['stage'], self::STAGES, true);
                $steps[] = ['stage' => $step['stage'], 'done' => $index <= $rank, 'current' => $step['stage'] === $target,
                    'date' => $step['stage'] === $target ? (string) $forced['at'] : ($index < $rank ? $step['date'] : null)];
            }
            return ['stage' => $target, 'steps' => $steps];
        }, $portions ?: [$this->progress(collect())]);
    }

    private function actualProgress(Order $order): array
    {
        if ($order->seller_is !== 'seller') return [];

        if (Schema::hasTable('vendor_fulfillment_requests') && Schema::hasTable('vendor_fulfillment_events')) {
            $requests = DB::table('vendor_fulfillment_requests')->where('order_id', $order->id)
                ->where('seller_id', $order->seller_id)->where('status', '!=', 'reassigned')->orderBy('id')->pluck('id');
            if ($requests->isNotEmpty()) {
                $events = DB::table('vendor_fulfillment_events')->whereIn('request_id', $requests)
                    ->where('metadata->actor', 'seller')->where('metadata->actor_id', (int) $order->seller_id)
                    ->whereIn('event_type', self::EVENTS)
                    ->orderBy('id')->get(['request_id', 'event_type', 'created_at'])->groupBy('request_id');
                return $requests->map(fn ($id) => $this->progress($events->get($id, collect())))->all();
            }
        }

        if (!Schema::hasTable('order_status_histories')) return [$this->progress(collect(), false)];
        $history = $order->orderStatusHistory()->where('user_type', 'seller')->where('user_id', $order->seller_id)
            ->whereIn('status', array_keys(self::LEGACY))->orderBy('id')->get(['status', 'created_at'])
            ->map(fn ($entry) => (object) ['event_type' => self::LEGACY[$entry->status], 'created_at' => $entry->created_at]);
        return [$this->progress($history, false)];
    }

    private function progress(Collection $events, bool $showReady = true): array
    {
        $events = $events->map(fn ($event) => (object) ['event_type' => $event->event_type === 'accepted' ? 'review' : $event->event_type, 'created_at' => $event->created_at]);
        $stage = $events->last()?->event_type ?? 'review';
        $highest = $events->pluck('event_type')->reduce(function (int $rank, string $event) {
            $index = array_search($event, self::STAGES, true);
            return $index === false ? $rank : max($rank, $index);
        }, -1);
        $byStage = $events->keyBy('event_type');
        $steps = [];
        foreach (self::STAGES as $index => $step) {
            if (!$showReady && $step === 'ready' && !$byStage->has($step)) continue;
            $steps[] = ['stage' => $step, 'done' => $index <= max(0, $highest), 'current' => $stage === $step,
                'date' => $byStage->get($step)?->created_at];
        }

        return ['stage' => $stage, 'steps' => $steps];
    }
}
