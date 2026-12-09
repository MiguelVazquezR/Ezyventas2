<?php

namespace App\Http\Controllers;

use App\Http\Requests\CashRegisters\IndexCashRegisterRequest;
use App\Http\Requests\StoreCashRegisterRequest;
use App\Http\Requests\UpdateCashRegisterRequest;
use App\Models\CashRegister;
use App\Models\CashRegisterSession;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class CashRegisterController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('can:cash_registers.access', only: ['index', 'show']),
            new Middleware('can:cash_registers.manage', only: ['create', 'store', 'edit', 'update', 'destroy']),
        ];
    }

    /**
     * --- AÑADIDO: Función auxiliar para obtener datos del límite de cajas. ---
     */
    private function getCashRegisterLimitData()
    {
        $subscription = Auth::user()->branch->subscription;
        $currentVersion = $subscription->versions()->latest('start_date')->first();
        $limit = -1; // -1 significa ilimitado
        if ($currentVersion) {
            $limitItem = $currentVersion->items()->where('item_key', 'limit_cash_registers')->first();
            if ($limitItem) {
                $limit = $limitItem->quantity;
            }
        }
        $usage = $subscription->cashRegisters()->count();
        return ['limit' => $limit, 'usage' => $usage];
    }

    public function index(IndexCashRegisterRequest $request): Response
    {
        $user = Auth::user();
        $branchId = $user->branch_id;
        $validated = $request->validated();

        $sortField = $validated['sortField'] ?? 'name';
        $sortOrder = $validated['sortOrder'] ?? 'asc';
        $status = $validated['status'] ?? 'all';
        $sessionState = $validated['session'] ?? 'all';

        // Base query shared by the counters so the quick filter tabs always match the list.
        $baseQuery = CashRegister::query()
            ->where('branch_id', $branchId)
            ->search($validated['search'] ?? null);

        $counts = [
            'all' => (clone $baseQuery)->count(),
            'open' => (clone $baseQuery)->withSessionState('open')->count(),
            'closed' => (clone $baseQuery)->withSessionState('closed')->count(),
        ];

        $cashRegisters = (clone $baseQuery)
            ->with('branch:id,name')
            ->withStatus($status)
            ->withSessionState($sessionState)
            ->sorted($sortField, $sortOrder)
            ->paginate($validated['rows'] ?? 20)
            ->withQueryString();

        // --- AÑADIDO: Se pasan los datos del límite a la vista ---
        $limitData = $this->getCashRegisterLimitData();

        return Inertia::render('FinancialControl/CashRegister/Index', [
            'cashRegisters' => $cashRegisters,
            'filters' => [
                'search' => $validated['search'] ?? '',
                'status' => $status,
                'session' => $sessionState,
                'sortField' => $sortField,
                'sortOrder' => $sortOrder,
            ],
            'registerCounts' => $counts,
            'cashRegisterLimit' => $limitData['limit'],
            'cashRegisterUsage' => $limitData['usage'],
        ]);
    }

    public function create(): Response
    {
        // --- AÑADIDO: Se pasan los datos del límite a la vista ---
        $limitData = $this->getCashRegisterLimitData();

        return Inertia::render('FinancialControl/CashRegister/Create', [
            'cashRegisterLimit' => $limitData['limit'],
            'cashRegisterUsage' => $limitData['usage'],
        ]);
    }

    public function store(StoreCashRegisterRequest $request)
    {
        // --- AÑADIDO: Validación del límite de cajas ---
        $limitData = $this->getCashRegisterLimitData();
        if ($limitData['limit'] !== -1 && $limitData['usage'] >= $limitData['limit']) {
            throw ValidationException::withMessages([
                'limit' => 'Has alcanzado el límite de cajas registradoras de tu plan.'
            ]);
        }

        CashRegister::create(array_merge($request->validated(), [
            'branch_id' => Auth::user()->branch_id,
        ]));
        return redirect()->route('cash-registers.index')->with('success', 'Caja registradora creada con éxito.');
    }

    public function edit(CashRegister $cashRegister): Response
    {
        return Inertia::render('FinancialControl/CashRegister/Edit', [
            'cashRegister' => $cashRegister,
        ]);
    }

    public function update(UpdateCashRegisterRequest $request, CashRegister $cashRegister)
    {
        $cashRegister->update($request->validated());
        return redirect()->route('cash-registers.index')->with('success', 'Caja registradora actualizada con éxito.');
    }

    public function show(CashRegister $cashRegister): Response
    {
        $branch = $cashRegister->branch;

        $currentSession = $cashRegister->sessions()
            ->where('status', 'abierta')
            ->with([
                'opener:id,name',
                'users:id,name',
                'cashMovements.user:id,name',
                // Cargar la transacción, cliente y usuario para cada pago.
                'payments.transaction' => function ($query) {
                    $query->with(['customer:id,name', 'user:id,name']);
                },
                'transactions.user:id,name',
                'transactions.customer:id,name'
            ])
            ->first();

        $closedSessions = $cashRegister->sessions()
            ->where('status', 'cerrada')
            ->with('opener:id,name')
            ->latest('closed_at')
            ->paginate(10);

        $busyUserIds = CashRegisterSession::where('status', 'abierta')
            ->whereHas('cashRegister.branch.subscription', function ($query) use ($branch) {
                $query->where('id', $branch->subscription_id);
            })
            ->join('cash_register_session_user', 'cash_register_sessions.id', '=', 'cash_register_session_user.cash_register_session_id')
            ->pluck('cash_register_session_user.user_id');

        $branchUsers = $branch->users->map(function ($branchUser) use ($busyUserIds) {
            $branchUser->is_busy = $busyUserIds->contains($branchUser->id);
            return $branchUser;
        });

        // Obtener las cuentas bancarias de la sucursal.
        $user = auth()->user();
        $isOwner = !$user->roles()->exists();
        $userBankAccounts = null;

        if ($isOwner) {
            $userBankAccounts = $user->branch->bankAccounts()->get();
        } else {
            $userBankAccounts = $user->bankAccounts()->get();
        }

        return Inertia::render('FinancialControl/CashRegister/Show', [
            'cashRegister' => $cashRegister->load('branch'),
            'currentSession' => $currentSession,
            'closedSessions' => $closedSessions,
            'branchUsers' => $branchUsers,
            'userBankAccounts' => $userBankAccounts,
        ]);
    }

    public function destroy(CashRegister $cashRegister)
    {
        if ($cashRegister->sessions()->exists()) {
            return redirect()->back()->with(['error' => 'No se puede eliminar una caja con sesiones de historial.']);
        }
        $cashRegister->delete();
        return redirect()->route('cash-registers.index')->with('success', 'Caja registradora eliminada.');
    }
}
