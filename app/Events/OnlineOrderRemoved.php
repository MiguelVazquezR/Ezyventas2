<?php

namespace App\Events;

use App\Models\Order;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * The store discarded an unpaid Mercado Pago order (failed or abandoned
 * checkout), so the terminals drop it from the board and from the review badge.
 *
 * The order no longer exists when this fires: only the data read before the
 * deletion travels with the event.
 */
class OnlineOrderRemoved implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets;

    public function __construct(
        public int $orderId,
        public int $subscriptionId,
        public string $orderNumber,
        public int $pendingReviewCount,
    ) {}

    /**
     * @return array<int, \Illuminate\Broadcasting\Channel>
     */
    public function broadcastOn(): array
    {
        return [new PrivateChannel('online-orders.' . $this->subscriptionId)];
    }

    public function broadcastAs(): string
    {
        return 'online-order.removed';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'id' => $this->orderId,
            'order_number' => $this->orderNumber,
            'pending_review_count' => $this->pendingReviewCount,
        ];
    }
}
