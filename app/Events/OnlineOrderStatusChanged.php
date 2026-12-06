<?php

namespace App\Events;

use App\Models\Order;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * A cashier moved an online store order to another status.
 *
 * The other POS terminals of the business refresh their board and drop the order
 * from the review badge, so two cashiers never work the same order twice.
 */
class OnlineOrderStatusChanged implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(public Order $order) {}

    /**
     * @return array<int, \Illuminate\Broadcasting\Channel>
     */
    public function broadcastOn(): array
    {
        return [new PrivateChannel('online-orders.' . $this->order->subscription_id)];
    }

    public function broadcastAs(): string
    {
        return 'online-order.status-changed';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        $order = $this->order;

        return [
            'id' => $order->id,
            'order_number' => $order->formatted_order_number,
            'status' => $order->status->value,
            'status_label' => $order->status->label(),
            'pending_review_count' => Order::pendingReviewCount((int) $order->subscription_id),
        ];
    }
}
