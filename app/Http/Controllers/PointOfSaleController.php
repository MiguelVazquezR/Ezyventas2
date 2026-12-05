<?php

namespace App\Http\Controllers;

use App\Enums\CashRegisterSessionStatus;
use App\Enums\CustomerBalanceMovementType;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\TemplateContextType;
use App\Enums\TemplateType;
use App\Enums\TransactionStatus;
use App\Models\CashRegister;
use App\Models\CashRegisterSession;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Product;
use App\Models\ServiceOrder;
use App\Models\Order;
use App\Models\Transaction;
use App\Services\Catalog\ProductCatalogService;
use App\Services\Customers\CustomerReadService;
use App\Services\SmartCheckout\SmartPosSettingsService;
use App\Services\TransactionPaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Illuminate\Validation\Rule;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Laravel\Jetstream\Agent;

class PointOfSaleController extends Controller implements HasMiddleware
{
    /** Rows each channel contributes to the merged orders board. */
    private const BOARD_LIMIT = 25;

    public static function middleware(): array
    {
        return [
            new Middleware('can:pos.access', only: ['index', 'searchCustomers', 'customerSummary', 'checkEntity', 'getOnlineOrders', 'getCounterOrders', 'getLayawayOrders', 'getCreditOrders', 'updateOnlineOrderStatus']),
            new Middleware('can:pos.create_sale', only: ['checkout']),
        ];
    }

    public function __construct(
        protected TransactionPaymentService $transactionPaymentService,
        private readonly ProductCatalogService $productCatalog,
        private readonly SmartPosSettingsService $smartPosSettings,
        private readonly CustomerReadService $customerReadService,
    ) {}

    public function index(Request $request): Response
    {
        $user = Auth::user();
        $branchId = $user->branch_id;
        $isOwner = !$user->roles()->exists();

        $activeSession = $user->cashRegisterSessions()
            ->where('status', CashRegisterSessionStatus::OPEN)
            ->whereHas('cashRegister', fn($q) => $q->where('branch_id', $branchId))
            ->with([
                'cashRegister:id,name',
                'users:id,name',
                'opener:id,name',
                'transactions' => fn($q) => $q->with([
                    'customer:id,name',
                    'user:id,name'
                ])->latest(),
                'cashMovements' => fn($q) => $q->with([
                    'user:id,name'
                ])->latest(),
                'payments.transaction' => function ($query) {
                    $query->with(['customer:id,name', 'user:id,name']);
                },
            ])
            ->first();

        $joinableSessions = [];
        $availableCashRegisters = [];

        if (!$activeSession) {
            $joinableSessions = CashRegisterSession::where('status', CashRegisterSessionStatus::OPEN)
                ->whereHas('cashRegister', fn($q) => $q->where('branch_id', $branchId))
                ->with('cashRegister:id,name', 'opener:id,name')
                ->get();

            $availableCashRegisters = CashRegister::where('branch_id', $user->branch_id)
                ->where('is_active', true)
                ->where('in_use', false)
                ->select('id', 'name')
                ->get();
        }

        // Bank accounts of the money flows that happen inside the POS: opening a
        // session, refunding a cancellation and charging a transfer payment. The
        // label is built here so every select shows the same readable option.
        $userBankAccounts = ($isOwner ? $user->branch->bankAccounts() : $user->bankAccounts())
            ->get()
            ->each(function ($account) {
                $identifier = $account->account_number ?? $account->card_number;
                $lastDigits = $identifier ? ' (...' . substr($identifier, -4) . ')' : '';
                $account->name = "{$account->account_name} - {$account->bank_name}{$lastDigits}";
            });

        if ($activeSession) {
            $paymentTotals = $activeSession->payments
                ->where('status', 'completado')
                ->groupBy('payment_method.value')
                ->map->sum('amount');

            $activeSession->totals = [
                'cash' => $paymentTotals['efectivo'] ?? 0,
                'card' => $paymentTotals['tarjeta'] ?? 0,
                'transfer' => $paymentTotals['transferencia'] ?? 0,
                'balance' => $paymentTotals['saldo'] ?? 0,
            ];
        }

        $search = $request->input('search');
        $categoryId = $request->input('category');
        $availableTemplates = $user->branch->printTemplates()
            ->whereIn('type', [TemplateType::SALE_TICKET, TemplateType::LABEL])
            ->whereIn('context_type', [TemplateContextType::POS, TemplateContextType::GENERAL])
            ->get();

        // Bulk scale ("Modo Caja Inteligente"): the business preference decides
        // whether the cashier can weigh at all; the permissions only refine it.
        // One read of the row feeds the whole prop (flags + settings).
        $smartPosRow = $this->smartPosSettings->forSubscription((int) $user->branch->subscription_id);
        $scaleEnabled = (bool) $smartPosRow->scale_enabled;

        $props = [
            'products' => $this->getProductsData($search, $categoryId),
            'categories' => Category::getPosCategories($user->branch->subscription_id, $branchId),
            'customers' => $this->getCustomersData(),
            'defaultCustomer' => $this->getDefaultCustomerData(),
            'filters' => $request->only(['search', 'category']),
            'activePromotions' => $this->productCatalog->activePromotions($user->branch->subscription_id),
            'activeSession' => $activeSession,
            'joinableSessions' => $joinableSessions,
            'availableCashRegisters' => $availableCashRegisters,
            'availableTemplates' => $availableTemplates,
            'userBankAccounts' => $userBankAccounts,
            'hasOnlineStore' => $this->branchHasOnlineStore($user),
            'scale' => [
                'enabled' => $scaleEnabled,
                // The scale has no permission of its own: every POS user may use
                // and configure it. Only the business preference can hide it.
                'can_use' => true,
                'can_configure' => true,
                'settings' => $scaleEnabled
                    ? $this->smartPosSettings->normalizeScaleSettings($smartPosRow->scale_settings)
                    : null,
                // The switches themselves, so the panel can render them even
                // while the feature is off.
                'preferences' => [
                    'scale' => (bool) $smartPosRow->scale_enabled,
                    'smart_checkout' => (bool) $smartPosRow->smart_checkout_enabled,
                ],
            ],
        ];

        $agent = new Agent();
        $view = ($agent->isMobile() || $agent->isTablet()) ? 'POS/IndexMobile' : 'POS/Index';

        return Inertia::render($view, $props);
    }

    public function searchCustomers(Request $request)
    {
        $query = $request->input('query');
        $branchId = Auth::user()->branch_id;

        if (!$query) {
            return response()->json([]);
        }

        $customers = Customer::where('branch_id', $branchId)
            ->where(function ($q) use ($query) {
                $q->where('name', 'like', "%{$query}%")
                    ->orWhere('phone', 'like', "%{$query}%");
            })
            ->limit(20)
            ->select('id', 'name', 'phone', 'address', 'balance', 'credit_limit')
            ->orderBy('name')
            ->get()
            ->map(fn($c) => [
                'id' => $c->id,
                'name' => $c->name,
                'phone' => $c->phone,
                'address' => $c->address,
                'balance' => (float) $c->balance,
                'credit_limit' => (float) $c->credit_limit,
                'available_credit' => (float) $c->available_credit,
            ]);

        return response()->json($customers);
    }

    /**
     * Customer snapshot for the POS popover: balance, available credit and the
     * layaways and counter orders that are still open. Read only.
     */
    public function customerSummary(Customer $customer): JsonResponse
    {
        // A POS user only reads customers of its own branch: any other one is
        // indistinguishable from a missing record.
        if ((int) $customer->branch_id !== (int) Auth::user()->branch_id) {
            abort(404);
        }

        return response()->json($this->customerReadService->posSummary($customer));
    }

    public function checkEntity(Request $request)
    {
        $query = trim($request->input('query'));
        if (!$query) return response()->json(null);

        $branchId = Auth::user()->branch_id;

        $transaction = Transaction::where('branch_id', $branchId)
            ->where('folio', $query)
            ->first(['id', 'folio']);

        if ($transaction) {
            return response()->json([
                'found' => true,
                'type' => 'transaction',
                'id' => $transaction->id,
                'label' => "Venta Folio: {$transaction->folio}",
                'message' => "¿Deseas ver los detalles de la venta {$transaction->folio}?"
            ]);
        }

        $serviceOrder = ServiceOrder::where('branch_id', $branchId)
            ->where('folio', $query)
            ->first(['id', 'folio']);

        if ($serviceOrder) {
            return response()->json([
                'found' => true,
                'type' => 'service_order',
                'id' => $serviceOrder->id,
                'label' => "Orden de Servicio: {$serviceOrder->folio}",
                'message' => "¿Ir a detalles de la Orden de Servicio {$serviceOrder->folio}?"
            ]);
        }

        $customer = Customer::where('branch_id', $branchId)
            ->where(function ($q) use ($query) {
                $q->where('phone', $query)
                    ->orWhere('name', 'like', $query);
            })
            ->first(['id', 'name', 'phone']);

        if ($customer) {
            return response()->json([
                'found' => true,
                'type' => 'customer',
                'id' => $customer->id,
                'label' => "Cliente: {$customer->name}",
                'message' => "Se encontró al cliente {$customer->name}. ¿Ir a detalles?"
            ]);
        }

        return response()->json(['found' => false]);
    }

    public function checkout(Request $request)
    {
        $validated = $request->validate([
            'cash_register_session_id' => 'required|exists:cash_register_sessions,id',
            'cartItems' => 'required|array|min:1',
            'cartItems.*.id' => 'required|exists:products,id',
            'cartItems.*.product_attribute_id' => 'nullable|exists:product_attributes,id',
            // No `min` here on purpose: a bulk product sold with the scale needs
            // 0.750 kg. The minimum of every line is enforced by
            // assertWeighableQuantities() right after this block, so with the
            // scale disabled the rule behaves exactly as the old `min:1`.
            'cartItems.*.quantity' => 'required|numeric',
            'cartItems.*.unit_price' => 'required|numeric|min:0',
            'cartItems.*.description' => 'required|string',
            'cartItems.*.discount' => 'required|numeric',
            'cartItems.*.discount_reason' => 'nullable|string|max:255',
            'customerId' => 'nullable|exists:customers,id',
            'guest_name' => 'nullable|string|max:255', // NUEVO: Para modo comandas/comida
            'subtotal' => 'required|numeric',
            'total_discount' => 'nullable|numeric',
            'total' => 'required|numeric',
            'payments' => 'sometimes|array',
            'payments.*.amount' => 'required|numeric|min:0.01',
            'payments.*.method' => ['required', Rule::in(array_column(PaymentMethod::cases(), 'value'))],
            'payments.*.bank_account_id' => 'nullable|exists:bank_accounts,id',
            'payments.*.notes' => 'nullable|string|max:255',
            'use_balance' => 'required|boolean',
            'layaway_expiration_date' => 'nullable|date',
        ]);

        $user = Auth::user();

        // Decision D1: fractional quantities are only allowed for weighable
        // products and only while the business has the scale enabled.
        $this->assertWeighableQuantities(
            $validated['cartItems'],
            $this->smartPosSettings->scaleEnabledFor($user),
        );

        $customer = $validated['customerId'] ? Customer::find($validated['customerId']) : null;

        try {
            $transaction = $this->transactionPaymentService->handleNewSale(
                $validated,
                $user,
                $customer,
                TransactionStatus::PENDING,
                CustomerBalanceMovementType::CREDIT_SALE
            );

            return redirect()->route('pos.index')
                ->with('success', 'Venta registrada con Éxito. Folio: ' . $transaction->folio)
                ->with('print_data', ['type' => 'pos', 'id' => $transaction->id]);
        } catch (\Exception $e) {
            return redirect()->back()->with('error', 'Error al procesar la venta: ' . $e->getMessage());
        }
    }

    public function createLayaway(Request $request)
    {
        $validated = $request->validate([
            'cash_register_session_id' => 'required|exists:cash_register_sessions,id',
            'cartItems' => 'required|array|min:1',
            'cartItems.*.id' => 'required|exists:products,id',
            'cartItems.*.product_attribute_id' => 'nullable|exists:product_attributes,id',
            'cartItems.*.quantity' => 'required|numeric|min:1',
            'cartItems.*.unit_price' => 'required|numeric|min:0',
            'cartItems.*.description' => 'required|string',
            'cartItems.*.discount' => 'required|numeric',
            'cartItems.*.discount_reason' => 'nullable|string|max:255',
            'customerId' => 'nullable|exists:customers,id',
            'guest_name' => 'nullable|string|max:255', // NUEVO: Por si acaso se usa en apartados sin cliente
            'subtotal' => 'required|numeric',
            'total_discount' => 'nullable|numeric',
            'total' => 'required|numeric',
            'payments' => 'sometimes|array',
            'payments.*.amount' => 'required|numeric|min:0.01',
            'payments.*.method' => ['required', Rule::in(array_column(PaymentMethod::cases(), 'value'))],
            'payments.*.bank_account_id' => 'nullable|exists:bank_accounts,id',
            'payments.*.notes' => 'nullable|string|max:255',
            'use_balance' => 'required|boolean',
            'layaway_expiration_date' => 'required|date|after:today',
        ]);

        $user = Auth::user();
        // Nota: Para un apartado lo ideal es tener un customer registrado, 
        // pero lo dejamos igual por compatibilidad de código.
        $customer = $validated['customerId'] ? Customer::find($validated['customerId']) : null;

        try {
            $transaction = $this->transactionPaymentService->handleNewSale(
                $validated,
                $user,
                $customer,
                TransactionStatus::ON_LAYAWAY,
                CustomerBalanceMovementType::LAYAWAY_DEBT
            );

            return redirect()->route('pos.index')
                ->with('success', 'Apartado registrado con Éxito. Folio: ' . $transaction->folio)
                ->with('print_data', ['type' => 'pos', 'id' => $transaction->id]);
        } catch (\Exception $e) {
            return redirect()->back()->with('error', 'Error al procesar el apartado: ' . $e->getMessage());
        }
    }

    private function getProductsData($search = null, $categoryId = null)
    {
        $branchId = Auth::user()->branch_id;

        $paginatedProducts = $this->productCatalog
            ->queryForBranch($branchId, ['search' => $search, 'category_id' => $categoryId])
            ->cursorPaginate(20)
            ->withQueryString();

        $paginatedProducts->through(
            fn (Product $product) => $this->productCatalog->payload($product, $branchId)
        );

        return $paginatedProducts;
    }

    private function getCustomersData()
    {
        $branchId = Auth::user()->branch_id;
        return Customer::where('branch_id', $branchId)
            ->limit(20)
            ->select('id', 'name', 'phone', 'address', 'balance', 'credit_limit')
            ->orderBy('name')
            ->get()
            ->map(fn($c) => [
                'id' => $c->id,
                'name' => $c->name,
                'phone' => $c->phone,
                'address' => $c->address,
                'balance' => (float) $c->balance,
                'credit_limit' => (float) $c->credit_limit,
                'available_credit' => (float) $c->available_credit,
            ]);
    }

    private function getDefaultCustomerData()
    {
        return [
            'id' => null,
            'name' => 'Público en General',
            'phone' => '',
            'address' => null,
            'balance' => 0.0,
            'credit_limit' => 0.0,
            'available_credit' => 0.0,
        ];
    }

    /**
     * Fetch online store orders for the POS modal (JSON).
     */
    public function getOnlineOrders(Request $request): \Illuminate\Http\JsonResponse
    {
        $user = Auth::user();
        $subscriptionId = $user->branch->subscription_id;

        $statusFilter = $request->input('status');

        $query = Order::with(['items', 'storeConfig:id,store_name'])
            ->where('subscription_id', $subscriptionId)
            ->when($statusFilter, fn($q) => $q->where('status', $statusFilter))
            ->latest();

        $orders = $query->paginate(15)->withQueryString();

        // Count by status for tabs (raw query returns stdClass, not models)
        $counts = Order::where('subscription_id', $subscriptionId)
            ->selectRaw('status, COUNT(*) as count')
            ->groupBy('status')
            ->pluck('count', 'status')
            ->toArray();

        return response()->json([
            'orders' => $orders->through(fn (Order $order) => $this->onlineOrderCardPayload($order)),
            'counts' => $counts,
            'statuses' => collect(OrderStatus::cases())->map(fn(OrderStatus $s) => [
                'value' => $s->value,
                'label' => $s->label(),
                'color' => $s->color(),
            ]),
        ]);
    }

    /**
     * One online store order as the POS card renders it: the same shape the counter
     * cards use, so a single card shows both channels and only the money keys come
     * empty (the store never touches the till).
     */
    private function onlineOrderCardPayload(Order $order): array
    {
        return [
            'id' => $order->id,
            // Where the order came from: the merged board shows both channels.
            'source' => 'online',
            'order_number' => $order->formatted_order_number,
            'customer_id' => null,
            'customer_name' => $order->customer_name,
            'customer_phone' => $order->customer_phone,
            'customer_balance' => 0.0,
            'customer_available_credit' => 0.0,
            'delivery_type' => $order->delivery_type,
            'payment_method' => $order->payment_method,
            'status' => [
                'value' => $order->status->value,
                'label' => $order->status->label(),
                'color' => $order->status->color(),
            ],
            'all_statuses' => collect(OrderStatus::cases())
                ->reject(fn (OrderStatus $status) => $status === $order->status)
                ->map(fn (OrderStatus $status) => [
                    'value' => $status->value,
                    'label' => $status->label(),
                ])->values(),
            'total' => (float) $order->total,
            // Nothing is collected here: the store handles its own payments.
            'paid_amount' => null,
            'remaining_due' => null,
            'expiration_date' => null,
            'days_to_expire' => null,
            'items_count' => $order->items->count(),
            'items' => $order->items->map(fn ($item) => [
                'product_name' => $item->product_name,
                'quantity' => (float) $item->quantity,
                'unit_price' => (float) $item->unit_price,
                'subtotal' => (float) $item->subtotal,
            ])->values(),
            'order_detail_url' => route('online-store.orders.show', $order->id),
            'created_at' => $order->created_at->toISOString(),
            'scheduled_at' => null,
            'whats_app_link' => $order->whats_app_link,
        ];
    }

    /**
     * Pending orders of every channel in one single board.
     *
     * The counter keeps its delivery flow and the online store keeps its own
     * statuses, but both share the card shape and are told apart by `source`, so
     * the cashier reads one list and still knows where each order came from.
     * Read only: money and delivery move from their own actions.
     */
    public function getCounterOrders(Request $request): JsonResponse
    {
        $user = Auth::user();
        $branchId = (int) $user->branch_id;
        $subscriptionId = (int) $user->branch->subscription_id;
        $statusFilter = $request->input('status') ?: null;
        $flowStatuses = TransactionStatus::deliveryFlow();
        $flowValues = array_map(fn (TransactionStatus $status) => $status->value, $flowStatuses);
        $hasOnlineStore = $this->branchHasOnlineStore($user);

        // Each channel has its own statuses: a filter simply hides the other one.
        $counterCards = ! $statusFilter || in_array($statusFilter, $flowValues, true)
            ? $this->counterOrderCards($branchId, $statusFilter ? [$statusFilter] : $flowValues)
            : [];

        $onlineCards = $hasOnlineStore && $this->isOnlineStoreStatus($statusFilter)
            ? $this->onlineOrderCards($subscriptionId, $statusFilter)
            : [];

        // Soonest scheduled delivery first; an online order falls back to the
        // moment it was placed. Both are ISO strings, so they sort as text.
        $cards = collect($counterCards)
            ->concat($onlineCards)
            ->sortBy(fn (array $card) => $card['scheduled_at'] ?? $card['created_at'])
            ->values();

        return response()->json([
            'orders' => $cards,
            'counts' => $this->boardCounts($branchId, $subscriptionId, $flowValues, $hasOnlineStore),
            'statuses' => $this->boardStatuses($flowStatuses, $hasOnlineStore),
        ]);
    }

    /**
     * Counter orders of the merged board, soonest delivery first.
     *
     * @param  array<int, string>  $statuses  Statuses to list, already filtered.
     * @return array<int, array<string, mixed>>
     */
    private function counterOrderCards(int $branchId, array $statuses): array
    {
        return Transaction::query()
            ->where('branch_id', $branchId)
            ->whereIn('status', $statuses)
            ->with(['items', 'customer:id,name,phone,balance,credit_limit'])
            ->orderBy('delivery_date')
            ->limit(self::BOARD_LIMIT)
            ->get()
            ->map(fn (Transaction $transaction) => $this->orderCardPayload($transaction))
            ->all();
    }

    /**
     * Online store orders of the merged board, newest first.
     *
     * @return array<int, array<string, mixed>>
     */
    private function onlineOrderCards(int $subscriptionId, ?string $status): array
    {
        return Order::query()
            ->where('subscription_id', $subscriptionId)
            ->when($status, fn ($query) => $query->where('status', $status))
            ->with('items')
            ->latest()
            ->limit(self::BOARD_LIMIT)
            ->get()
            ->map(fn (Order $order) => $this->onlineOrderCardPayload($order))
            ->all();
    }

    /**
     * How many orders wait in each status: the counter ones plus, when the store
     * module is active, the online ones (both flows never share a status value).
     *
     * @param  array<int, string>  $flowValues
     * @return array<string, int>
     */
    private function boardCounts(int $branchId, int $subscriptionId, array $flowValues, bool $hasOnlineStore): array
    {
        $counts = Transaction::query()
            ->where('branch_id', $branchId)
            ->whereIn('status', $flowValues)
            ->selectRaw('status, COUNT(*) as count')
            ->groupBy('status')
            ->pluck('count', 'status')
            ->toArray();

        if (! $hasOnlineStore) {
            return $counts;
        }

        Order::query()
            ->where('subscription_id', $subscriptionId)
            ->selectRaw('status, COUNT(*) as count')
            ->groupBy('status')
            ->pluck('count', 'status')
            ->each(function ($count, string $status) use (&$counts) {
                $counts[$status] = ($counts[$status] ?? 0) + (int) $count;
            });

        return $counts;
    }

    /**
     * Filter chips of the board: the counter statuses, plus the online store ones
     * when the branch has the store module active.
     *
     * @param  array<int, TransactionStatus>  $flowStatuses
     */
    private function boardStatuses(array $flowStatuses, bool $hasOnlineStore): Collection
    {
        $transactionStatuses = collect($flowStatuses)->map(fn (TransactionStatus $status) => [
            'value' => $status->value,
            'label' => $status->label(),
            'color' => $status->color(),
        ]);

        if (! $hasOnlineStore) {
            return $transactionStatuses->values();
        }

        return $transactionStatuses
            ->concat(collect(OrderStatus::cases())->map(fn (OrderStatus $status) => [
                'value' => $status->value,
                'label' => $status->label(),
                'color' => $status->color(),
            ]))
            ->values();
    }

    /** Without the store module there is no online channel to merge in the board. */
    private function branchHasOnlineStore($user): bool
    {
        return in_array('module_online_store', $user->branch?->subscription?->getActiveModuleKeys() ?? [], true);
    }

    /** A board filter belongs to the online store when there is none or it is an order status. */
    private function isOnlineStoreStatus(?string $status): bool
    {
        if ($status === null) {
            return true;
        }

        return in_array($status, array_map(fn (OrderStatus $case) => $case->value, OrderStatus::cases()), true);
    }

    /**
     * Apartados that still owe money: the layaway tab of the orders modal.
     */
    public function getLayawayOrders(Request $request): JsonResponse
    {
        return $this->transactionOrders($request, [TransactionStatus::ON_LAYAWAY], ['layaway_expiration_date']);
    }

    /**
     * Credit sales to settle: open credit and orders delivered but not paid.
     */
    public function getCreditOrders(Request $request): JsonResponse
    {
        return $this->transactionOrders(
            $request,
            [TransactionStatus::PENDING, TransactionStatus::DELIVERED_UNPAID],
            ['layaway_expiration_date', 'created_at'],
        );
    }

    /**
     * Listing shared by every transaction tab of the orders modal: the same
     * filters, the same card payload and the same status chips, so all the tabs
     * behave the same way.
     *
     * @param  array<int, TransactionStatus>  $flowStatuses  Statuses the tab lists.
     * @param  array<int, string>  $orderBy  Columns the tab sorts by.
     */
    private function transactionOrders(Request $request, array $flowStatuses, array $orderBy): JsonResponse
    {
        $user = Auth::user();
        $statusFilter = $request->input('status');
        $flowValues = array_map(fn (TransactionStatus $status) => $status->value, $flowStatuses);

        $query = Transaction::query()
            ->where('branch_id', $user->branch_id)
            ->whereIn('status', $statusFilter ? [$statusFilter] : $flowValues)
            ->with(['items', 'customer:id,name,phone,balance,credit_limit']);

        foreach ($orderBy as $column) {
            $query->orderBy($column);
        }

        $orders = $query->paginate(15)->withQueryString();

        // Count by status for the filter chips of the modal.
        $counts = Transaction::query()
            ->where('branch_id', $user->branch_id)
            ->whereIn('status', $flowValues)
            ->selectRaw('status, COUNT(*) as count')
            ->groupBy('status')
            ->pluck('count', 'status')
            ->toArray();

        return response()->json([
            'orders' => $orders->through(fn (Transaction $order) => $this->orderCardPayload($order)),
            'counts' => $counts,
            'statuses' => collect($flowStatuses)->map(fn (TransactionStatus $status) => [
                'value' => $status->value,
                'label' => $status->label(),
                'color' => $status->color(),
            ])->values(),
        ]);
    }

    /**
     * One transaction as the orders modal card renders it. Counter orders,
     * apartados and credit sales share the shape, so a single card shows them all
     * and every action (collect, reschedule, cancel) finds its data in place.
     */
    private function orderCardPayload(Transaction $transaction): array
    {
        $contact = is_array($transaction->contact_info) ? $transaction->contact_info : [];
        $expiration = $transaction->layaway_expiration_date;
        $total = (float) $transaction->total;
        // One query per row: remaining_due would ask for total_paid again.
        $paid = (float) $transaction->total_paid;

        return [
            'id' => $transaction->id,
            // Where the order came from: the merged board shows both channels.
            'source' => 'counter',
            'order_number' => $transaction->folio,
            'customer_id' => $transaction->customer_id,
            'customer_name' => $contact['name'] ?? $transaction->customer?->name ?? 'Público en general',
            'customer_phone' => $contact['phone'] ?? $transaction->customer?->phone ?? '',
            // The payment dialog shows the store-wide standing of the client, so it
            // travels with the card instead of asking for it again.
            'customer_balance' => (float) ($transaction->customer?->balance ?? 0),
            'customer_available_credit' => (float) ($transaction->customer?->available_credit ?? 0),
            'delivery_type' => ($contact['fulfillment'] ?? 'delivery') === 'pickup' ? 'pickup' : 'delivery',
            'payment_method' => null,
            'status' => [
                'value' => $transaction->status->value,
                'label' => $transaction->status->label(),
                'color' => $transaction->status->color(),
            ],
            // Transaction statuses are read only here: money and delivery move
            // from their own actions, each one with its own rules.
            'all_statuses' => [],
            'total' => $total,
            'paid_amount' => $paid,
            'remaining_due' => max(0, $total - $paid),
            // Due date of an apartado or a credit sale (null on a plain order).
            'expiration_date' => $expiration?->toDateString(),
            'days_to_expire' => $expiration
                ? (int) now()->startOfDay()->diffInDays($expiration->copy()->startOfDay(), false)
                : null,
            'items_count' => $transaction->items->count(),
            'items' => $transaction->items->map(fn ($item) => [
                'product_name' => $item->description,
                'quantity' => (float) $item->quantity,
                'unit_price' => (float) $item->unit_price,
                'subtotal' => (float) $item->line_total,
            ])->values(),
            'order_detail_url' => route('transactions.show', $transaction->id),
            'created_at' => $transaction->created_at->toISOString(),
            'scheduled_at' => $transaction->delivery_date?->toISOString(),
            'whats_app_link' => null,
        ];
    }

    /**
     * Update an online store order status from the POS modal (JSON).
     */
    public function updateOnlineOrderStatus(Request $request, Order $order): \Illuminate\Http\JsonResponse
    {
        $user = Auth::user();

        if ($order->subscription_id !== $user->branch->subscription_id) {
            return response()->json(['message' => 'No autorizado.'], 403);
        }

        $validated = $request->validate([
            'status' => ['required', Rule::enum(OrderStatus::class)],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $newStatus = OrderStatus::from($validated['status']);
        $oldStatus = $order->status;

        $order->update(['status' => $newStatus]);

        // Restore stock when cancelling an order
        if ($newStatus === OrderStatus::Cancelled) {
            $this->restoreOrderStock($order);
        }

        $order->logStatusChange($oldStatus, $newStatus, $validated['note'] ?? null, $user->id);

        return response()->json([
            'message' => "Pedido actualizado a '{$newStatus->label()}'.",
            'status' => [
                'value' => $newStatus->value,
                'label' => $newStatus->label(),
                'color' => $newStatus->color(),
            ],
            'all_statuses' => collect(OrderStatus::cases())
                ->reject(fn(OrderStatus $s) => $s === $newStatus)
                ->map(fn(OrderStatus $s) => [
                    'value' => $s->value,
                    'label' => $s->label(),
                ])->values(),
        ]);
    }

    /**
     * Enforces the minimum quantity of every cart line at checkout.
     *
     * `cartItems.*.quantity` lost its `min:1` rule because a bulk product sold
     * with the scale must accept 0.750 kg (decision D1). With the scale disabled
     * this method reproduces the previous behaviour exactly — every line needs at
     * least 1 unit and the error message is the one Laravel itself produces for
     * `min:1` — and it makes no database query at all.
     *
     * With the scale enabled, only bulk products of the cashier's branch sold by
     * weight accept 0.001; anything else keeps requiring 1.
     *
     * @param  array<int, array<string, mixed>>  $cartItems
     *
     * @throws ValidationException
     */
    private function assertWeighableQuantities(array $cartItems, bool $scaleEnabled): void
    {
        if (!$scaleEnabled) {
            foreach ($cartItems as $index => $item) {
                $this->assertMinimumQuantity(
                    (int) $index,
                    (float) ($item['quantity'] ?? 0),
                    1,
                );
            }

            return;
        }

        $weighableProductIds = $this->weighableProductIds(
            array_map(static fn ($item) => (int) ($item['id'] ?? 0), $cartItems),
            (int) Auth::user()->branch_id,
        );

        foreach ($cartItems as $index => $item) {
            $isWeighable = in_array((int) ($item['id'] ?? 0), $weighableProductIds, true);

            $this->assertMinimumQuantity(
                (int) $index,
                (float) ($item['quantity'] ?? 0),
                $isWeighable ? 0.001 : 1,
            );
        }
    }

    /**
     * @throws ValidationException
     */
    private function assertMinimumQuantity(int $index, float $quantity, float $minimum): void
    {
        if ($quantity >= $minimum) {
            return;
        }

        $attribute = 'cartItems.' . $index . '.quantity';

        // The message is rebuilt with a real validation instead of being copied,
        // so the wording stays identical to what the `numeric|min:N` rule produced
        // (Spanish translations live in lang/es/validation.php). The index is kept
        // in the payload so the message names the offending line.
        $reference = Validator::make(
            ['cartItems' => [$index => ['quantity' => $quantity]]],
            ['cartItems.*.quantity' => 'required|numeric|min:' . $minimum],
        );

        $message = (string) $reference->errors()->first($attribute);

        if ($message === '') {
            $message = (string) trans('validation.min.numeric', [
                'attribute' => $attribute,
                'min' => $minimum,
            ]);
        }

        throw ValidationException::withMessages([
            $attribute => $message,
        ]);
    }

    /**
     * Cart product ids that can be weighed: bulk products of the branch whose
     * measure unit is a weight unit (D3). One query for the whole cart.
     *
     * @param  array<int, int>  $productIds
     * @return array<int, int>
     */
    private function weighableProductIds(array $productIds, int $branchId): array
    {
        $productIds = array_values(array_unique(array_filter($productIds)));

        if ($productIds === []) {
            return [];
        }

        return Product::query()
            ->whereIn('id', $productIds)
            ->whereHas('branches', fn ($query) => $query->where('branches.id', $branchId))
            ->get(['id', 'is_bulk', 'measure_unit'])
            ->filter(fn (Product $product) => $product->is_bulk
                && SmartPosSettingsService::isWeightUnit($product->measure_unit))
            ->pluck('id')
            ->map(static fn ($id) => (int) $id)
            ->all();
    }

    /**
     * Restore stock for all items in a cancelled order.
     */
    private function restoreOrderStock(Order $order): void
    {
        $order->loadMissing('items');

        $branch = \App\Models\Branch::where('subscription_id', $order->subscription_id)->first();
        if (!$branch) return;

        foreach ($order->items as $orderItem) {
            $product = \App\Models\Product::find($orderItem->product_id);
            if ($product) {
                $product->restock(
                    $branch->id,
                    $orderItem->quantity,
                    null,
                    "Reposición por cancelación de pedido en línea #{$order->formatted_order_number}"
                );
            }
        }

        // Cancel the linked transaction if exists
        $transaction = $order->saleTransaction;
        if ($transaction && !in_array($transaction->status->value, ['cancelado', 'reembolsado'])) {
            $transaction->update(['status' => \App\Enums\TransactionStatus::CANCELLED]);
        }
    }
}
