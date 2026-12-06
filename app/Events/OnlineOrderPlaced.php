<?php

namespace App\Events;

use App\Models\Order;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * A customer just placed an order in the online store.
 *
 * Every POS terminal of the business listens to this channel, so a new order
 * shows up in the orders dialog without reloading the page: the cashier reviews
 * it and moves it out of "pendiente". The event travels with the fresh count of
 * orders still to review, so the badge of the button never drifts.
 */
class OnlineOrderPlaced implements ShouldBroadcastNow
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
        return 'online-order.placed';
    }

    /**
     * Everything the terminal needs to announce the order without asking again.
     *
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        $order = $this->order;

        return [
            'id' => $order->id,
            'order_number' => $order->formatted_order_number,
            'customer_name' => $order->customer_name,
            'total' => (float) $order->total,
            'delivery_type' => $order->delivery_type,
            'payment_method' => $order->payment_method,
            'payment_method_label' => $order->paymentMethodLabel(),
            'status' => $order->status->value,
            'status_label' => $order->status->label(),
            'created_at' => $order->created_at?->toISOString(),
            'pending_review_count' => Order::pendingReviewCount((int) $order->subscription_id),
        ];
    }
}
