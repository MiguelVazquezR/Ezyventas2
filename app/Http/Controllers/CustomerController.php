<?php

namespace App\Http\Controllers;

use App\Enums\TemplateContextType;
use App\Enums\TemplateType;
use App\Enums\TransactionStatus;
use App\Http\Requests\StoreCustomerRequest;
use App\Http\Requests\UpdateCustomerPhoneRequest;
use App\Http\Requests\UpdateCustomerRequest;
use App\Models\Billing\Invoice;
use App\Models\CashRegister;
use App\Models\Customer;
use App\Models\ServiceOrder;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class CustomerController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('can:customers.access', only: ['index']),
            new Middleware('can:customers.create', only: ['create', 'store']),
            new Middleware('can:customers.see_details', only: ['show', 'printStatement']),
            new Middleware('can:customers.edit', only: ['edit', 'update', 'adjustBalance']),
            new Middleware('can:customers.delete', only: ['destroy', 'batchDestroy']),
        ];
    }

    public function index(Request $request): Response
    {
        $user = Auth::user();

        $query = Customer::query()
            ->where('branch_id', $user->branch_id)
            ->withSum('layawayItems as layaway_items_quantity_sum', 'quantity');

        if ($request->has('search')) {
            $searchTerm = $request->input('search');
            $query->where(function ($q) use ($searchTerm) {
                $q->where('name', 'LIKE', "%{$searchTerm}%")
                    ->orWhere('company_name', 'LIKE', "%{$searchTerm}%")
                    ->orWhere('email', 'LIKE', "%{$searchTerm}%")
                    ->orWhere('phone', 'LIKE', "%{$searchTerm}%");
            });
        }

        // Contadores de las pastillas: se calculan antes del filtro de estatus
        // para que el usuario siempre vea el total de cada grupo.
        $statusCounts = [
            'all' => (clone $query)->count(),
            'debt' => (clone $query)->withDebt()->count(),
            'layaway' => (clone $query)->withLayaways()->count(),
        ];

        $statusFilter = $request->input('status');

        if ($statusFilter === 'debt') {
            $query->withDebt();
        } elseif ($statusFilter === 'layaway') {
            $query->withLayaways();
        }

        $query->orderBy($request->input('sortField', 'created_at'), $request->input('sortOrder', 'desc'));

        $customers = $query->paginate($request->input('rows', 20))->withQueryString();

        $customers->getCollection()->transform(function ($customer) {
            $customer->append('available_credit');

            return $customer;
        });

        return Inertia::render('Customer/Index', [
            'customers' => $customers,
            'filters' => $request->only(['search', 'sortField', 'sortOrder', 'status']),
            'statusCounts' => $statusCounts,
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Customer/Create');
    }

    public function store(StoreCustomerRequest $request)
    {
        $validated = $request->validated();
        $initialBalance = $validated['initial_balance'] ?? 0;
        unset($validated['initial_balance']);

        DB::transaction(function () use ($validated, $initialBalance, $request) {
            $customer = Customer::create(array_merge($validated, [
                'branch_id' => Auth::user()->branch_id,
                'balance' => 0,
                'address' => $request->input('address', []),
                'fiscal_address' => $request->input('fiscal_address'),
            ]));

            // Usamos el nuevo método delegado al modelo
            if ($initialBalance != 0) {
                $customer->manualBalanceAdjustment('add', $initialBalance, 'Saldo Inicial registrado al crear cliente.');
            }
        });

        return redirect()->route('customers.index')->with('success', 'Cliente creado con éxito.');
    }

    public function show(Customer $customer): Response
    {
        $customer->load([
            'transactions' => function ($query) {
                $query->with([
                    'items',
                    'user',
                    'transactionable' => function (MorphTo $morphTo) {
                        $morphTo->morphWith([
                            ServiceOrder::class => ['items'],
                        ]);
                    },
                ])->orderBy('created_at', 'desc');
            },
            'layawayTransactions' => function ($query) {
                $query->with(['payments', 'items'])->orderBy('created_at', 'desc');
            },
        ]);

        $user = Auth::user();
        $subscription = $user->branch?->subscription;

        // Facturas CFDI del cliente — solo se cargan cuando el suscriptor tiene
        // contratado el módulo de facturación (module_billing).
        $customerInvoices = collect();

        if ($subscription?->billingEnabled()) {
            $customerInvoices = Invoice::forBranch($user->branch_id)
                ->forCustomer($customer->id)
                ->with([
                    'fiscalProfile:id,razon_social,rfc',
                    'items',
                    // Venta (transacción) de la que se generó la factura (1:1).
                    // total / total_paid / remaining_due son accesores añadidos.
                    'transaction:id,folio,customer_id,branch_id,user_id,status,channel,subtotal,shipping_cost,total_discount,total_tax,currency,notes,created_at,transactionable_id,transactionable_type,layaway_expiration_date',
                    'transaction.user:id,name',
                ])
                ->orderByDesc('created_at')
                ->get();
        }

        $availableTemplates = $user->branch->printTemplates()
            ->whereIn('type', [TemplateType::SALE_TICKET, TemplateType::LABEL])
            ->forContexts(TemplateContextType::CUSTOMER, TemplateContextType::GENERAL)
            ->get();

        $availableCashRegisters = CashRegister::where('branch_id', $user->branch_id)
            ->where('is_active', true)
            ->where('in_use', false)
            ->get(['id', 'name']);

        $userBankAccounts = (! $user->roles()->exists())
            ? $user->branch->bankAccounts()->get()
            : $user->bankAccounts()->get();

        // Aprovechamos que "Transaction" ya expone total_paid y remaining_due automáticamente
        $formattedLayaways = $customer->layawayTransactions->map(fn ($transaction) => [
            'id' => $transaction->id,
            'folio' => $transaction->folio,
            'created_at' => $transaction->created_at->toDateTimeString(),
            'total_amount' => $transaction->total,
            'total_paid' => $transaction->total_paid, // Reutilizado de Transaction.php
            'pending_amount' => $transaction->remaining_due, // Reutilizado de Transaction.php
            'total_items_quantity' => $transaction->items->sum('quantity'),
            'layaway_expiration_date' => $transaction->layaway_expiration_date,
            'items' => $transaction->items,
        ]);

        $purchases = $customer->transactions->filter(
            fn ($transaction) => ! in_array($transaction->status, [
                TransactionStatus::CANCELLED,
                TransactionStatus::REFUNDED,
                TransactionStatus::CHANGED,
            ], true),
        );

        $lastPurchase = $purchases->sortByDesc('created_at')->first();

        $purchaseSummary = [
            'count' => $purchases->count(),
            'total' => round($purchases->sum(fn ($transaction) => (float) $transaction->total), 2),
            'items' => round($purchases->sum(fn ($transaction) => $transaction->items->sum('quantity')), 3),
            'last_purchase_at' => $lastPurchase?->created_at?->toDateTimeString(),
            'last_purchase_total' => $lastPurchase ? round((float) $lastPurchase->total, 2) : 0,
        ];

        return Inertia::render('Customer/Show', [
            'customer' => $customer,
            'purchaseSummary' => $purchaseSummary,
            'historicalMovements' => $customer->historical_movements,
            'availableCashRegisters' => $availableCashRegisters,
            'userBankAccounts' => $userBankAccounts,
            'activeLayaways' => $formattedLayaways,
            'availableTemplates' => $availableTemplates,
            'customerInvoices' => $customerInvoices,
        ]);
    }

    public function edit(Customer $customer): Response
    {
        return Inertia::render('Customer/Edit', [
            'customer' => $customer,
        ]);
    }

    public function update(UpdateCustomerRequest $request, Customer $customer)
    {
        $data = $request->validated();
        if ($request->has('address')) {
            $data['address'] = $request->input('address');
        }
        if ($request->has('fiscal_address')) {
            $data['fiscal_address'] = $request->input('fiscal_address');
        }

        $customer->update($data);

        return redirect()->route('customers.index')->with('success', 'Cliente actualizado con éxito.');
    }

    /**
     * Updates only the customer phone (used from the print dialog to send the
     * ticket through WhatsApp).
     */
    public function updatePhone(UpdateCustomerPhoneRequest $request, Customer $customer)
    {
        $customer->update(['phone' => $request->validated()['phone']]);

        return response()->json([
            'success' => true,
            'phone' => $customer->phone,
            'message' => 'Teléfono actualizado con éxito.',
        ]);
    }

    public function adjustBalance(Request $request, Customer $customer)
    {
        $validated = $request->validate([
            'adjustment_type' => ['required', Rule::in(['add', 'set_total'])],
            'amount' => ['required', 'numeric'],
            'notes' => ['required', 'string', 'max:255'],
        ]);

        // Delegamos al modelo el cálculo matemático y el guardado en BD.
        DB::transaction(fn () => $customer->manualBalanceAdjustment(
            $validated['adjustment_type'],
            $validated['amount'],
            'Ajuste manual: '.$validated['notes']
        ));

        return redirect()->back()->with('success', 'Saldo del cliente ajustado con éxito.');
    }

    public function destroy(Customer $customer)
    {
        $customer->delete();

        return redirect()->route('customers.index')->with('success', 'Cliente eliminado con éxito.');
    }

    public function batchDestroy(Request $request)
    {
        $request->validate(['ids' => 'required|array']);
        Customer::whereIn('id', $request->input('ids'))->delete();

        return redirect()->route('customers.index')->with('success', 'Clientes seleccionados eliminados.');
    }

    public function printStatement(Customer $customer): Response
    {
        $customer->load(['branch.subscription']);

        return Inertia::render('Customer/PrintStatement', [
            'customer' => $customer,
            'movements' => $customer->historical_movements,
        ]);
    }
}
