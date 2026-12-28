<?php

namespace App\Http\Controllers;

use App\Enums\TemplateContextType;
use App\Enums\TemplateType;
use App\Models\CustomFieldDefinition;
use App\Models\PrintTemplate;
use App\Services\Printing\TemplatePreviewDataService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PrintTemplateController extends Controller implements HasMiddleware
{
    public function __construct(
        private readonly TemplatePreviewDataService $previewData,
    ) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:settings.templates.access', only: ['index']),
            new Middleware('can:settings.templates.create', only: ['create', 'store']),
            // NUEVO: Agregamos toggleDefault a los permisos de edición
            new Middleware('can:settings.templates.edit', only: ['edit', 'update', 'toggleDefault']), 
            new Middleware('can:settings.templates.delete', only: ['destroy']),
        ];
    }

    private function getTemplateLimitData()
    {
        $subscription = Auth::user()->branch->subscription;
        $currentVersion = $subscription->versions()->latest('start_date')->first();
        $limit = -1;
        if ($currentVersion) {
            $limitItem = $currentVersion->items()->where('item_key', 'limit_print_templates')->first();
            if ($limitItem) {
                $limit = $limitItem->quantity;
            }
        }
        // Seeded trial templates do not consume the plan limit: they are handed
        // over to the merchant when the trial ends, so counting them would leave
        // the account without room for its own templates from minute one.
        $usage = $subscription->printTemplates()->where('is_demo', false)->count();
        return ['limit' => $limit, 'usage' => $usage];
    }

    /**
     * Modules a template can be assigned to. The label says where the merchant
     * will find the template, not how it is stored.
     */
    private function getContextOptions(): array
    {
        return collect(TemplateContextType::cases())->map(fn($case) => [
            'value' => $case->value,
            'label' => match($case) {
                TemplateContextType::POS => 'Punto de venta',
                TemplateContextType::TRANSACTION => 'Historial de ventas',
                TemplateContextType::PRODUCT => 'Productos',
                TemplateContextType::CUSTOMER => 'Clientes',
                TemplateContextType::SERVICE_ORDER => 'Órdenes de servicio',
                TemplateContextType::QUOTE => 'Cotizaciones',
                TemplateContextType::CASH_REGISTER => 'Corte de caja',
                TemplateContextType::GENERAL => 'General (todos los módulos de venta)',
            }
        ])->values()->toArray();
    }

    /**
     * Contexts of the payload as a list of values: the current editors send
     * `context_types`, the quote editors and the tests still send one
     * `context_type`.
     *
     * @param  array<string, mixed>  $validated
     * @return array<int, string>
     */
    private function resolveContexts(array $validated): array
    {
        $contexts = $validated['context_types'] ?? [$validated['context_type'] ?? null];

        return array_values(array_unique(array_filter(array_map(
            fn ($context) => $context instanceof TemplateContextType ? $context->value : $context,
            $contexts,
        ), fn ($context) => is_string($context) && $context !== '')));
    }

    /**
     * @return array<string, mixed>
     */
    private function contextRules(): array
    {
        return [
            'context_types' => ['required_without:context_type', 'array', 'min:1'],
            'context_types.*' => [Rule::enum(TemplateContextType::class)],
            'context_type' => ['required_without:context_types', Rule::enum(TemplateContextType::class)],
        ];
    }

    /**
     * @return array<string, string>
     */
    private function contextMessages(): array
    {
        return [
            'context_types.required_without' => 'Elige al menos un módulo donde usarás la plantilla.',
            'context_types.min' => 'Elige al menos un módulo donde usarás la plantilla.',
            'context_types.*.enum' => 'El módulo seleccionado no es válido.',
            'context_type.required_without' => 'Elige al menos un módulo donde usarás la plantilla.',
            'context_type.enum' => 'El módulo seleccionado no es válido.',
        ];
    }

    public function index(): Response
    {
        $subscription = Auth::user()->branch->subscription;

        $templates = PrintTemplate::where('subscription_id', $subscription->id)
            ->with('branches:id,name')
            ->latest()
            ->get();

        $limitData = $this->getTemplateLimitData();

        return Inertia::render('Template/Index', [
            'templates' => $templates,
            'templateLimit' => $limitData['limit'],
            'templateUsage' => $limitData['usage'],
        ]);
    }

    public function create(Request $request): Response
    {
        $type = $request->query('type', 'ticket_venta');
        $subscription = Auth::user()->branch->subscription;

        $limitData = $this->getTemplateLimitData();

        // Determinar el módulo de campos personalizados según el tipo de plantilla
        $customFieldModule = match ($type) {
            'cotizacion' => 'quotes',
            'recibo_servicio' => 'service_orders',
            default => null,
        };

        $customFieldDefinitions = $customFieldModule
            ? CustomFieldDefinition::where('subscription_id', $subscription->id)
                ->where('module', $customFieldModule)
                ->get()
            : collect();

        $view = match ($type) {
            'etiqueta' => 'Template/CreateLabel',
            'cotizacion', 'recibo_servicio' => 'Template/CreateQuoteTemplate',
            default => 'Template/CreateTicket',
        };

        return Inertia::render($view, [
            'branches' => $subscription->branches()->get(['id', 'name']),
            'templateImages' => $subscription->getMedia('template-images')->map(fn($media) => ['id' => $media->id, 'url' => $media->getUrl(), 'name' => $media->name]),
            'templateLimit' => $limitData['limit'],
            'templateUsage' => $limitData['usage'],
            'customFieldDefinitions' => $customFieldDefinitions,
            'contextTypes' => $this->getContextOptions(),
            'templateType' => $type,
            'previewData' => $this->previewData->forBranch(Auth::user()->branch, $type),
        ]);
    }

    public function store(Request $request)
    {
        $limitData = $this->getTemplateLimitData();
        if ($limitData['limit'] !== -1 && $limitData['usage'] >= $limitData['limit']) {
            throw ValidationException::withMessages([
                'limit' => 'Has alcanzado el límite de plantillas de tu plan.'
            ]);
        }

        $subscription = Auth::user()->branch->subscription;

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'type' => ['required', Rule::in(array_column(TemplateType::cases(), 'value'))],
            ...$this->contextRules(),
            'is_default' => 'boolean', 
            'content' => 'required|array',
            'content.config' => 'required|array',
            'content.elements' => 'required|array',
            'branch_ids' => 'required|array|min:1',
            'branch_ids.*' => ['required', Rule::in($subscription->branches->pluck('id'))],
        ], $this->contextMessages());

        $contexts = $this->resolveContexts($validated);

        DB::transaction(function () use ($validated, $contexts, $subscription) {
            $template = $subscription->printTemplates()->create([
                'name' => $validated['name'],
                'type' => $validated['type'],
                'context_types' => $contexts,
                'is_default' => $validated['is_default'] ?? false, 
                'content' => $validated['content'],
            ]);
            $template->branches()->attach($validated['branch_ids']);
        });

        return redirect()->route('print-templates.index')->with('success', 'Plantilla creada con éxito.');
    }

    public function update(Request $request, PrintTemplate $printTemplate)
    {
        if ($printTemplate->subscription_id !== Auth::user()->branch->subscription_id) {
            abort(403);
        }

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'type' => ['required', Rule::in(array_column(TemplateType::cases(), 'value'))],
            ...$this->contextRules(),
            'is_default' => 'boolean', 
            'content' => 'required|array',
            'content.config' => 'required|array',
            'content.elements' => 'required|array',
            'branch_ids' => 'required|array|min:1',
            'branch_ids.*' => ['required', Rule::in($printTemplate->subscription->branches->pluck('id'))],
        ], $this->contextMessages());

        $contexts = $this->resolveContexts($validated);

        DB::transaction(function () use ($validated, $contexts, $printTemplate) {
            $printTemplate->update([
                'name' => $validated['name'],
                'type' => $validated['type'],
                'context_types' => $contexts,
                'is_default' => $validated['is_default'] ?? false, 
                'content' => $validated['content'],
            ]);
            $printTemplate->branches()->sync($validated['branch_ids']);
        });

        return redirect()->route('print-templates.index')->with('success', 'Plantilla actualizada con éxito.');
    }

    // --- NUEVO: Método para cambiar rápidamente el estado default ---
    public function toggleDefault(PrintTemplate $printTemplate)
    {
        if ($printTemplate->subscription_id !== Auth::user()->branch->subscription_id) {
            abort(403);
        }

        $printTemplate->update([
            'is_default' => !$printTemplate->is_default
        ]);

        return redirect()->back();
    }

    public function edit(PrintTemplate $printTemplate): Response
    {
        if ($printTemplate->subscription_id !== Auth::user()->branch->subscription_id) {
            abort(403);
        }

        $view = match ($printTemplate->type->value) {
            'etiqueta' => 'Template/CreateLabel',
            'cotizacion', 'recibo_servicio' => 'Template/CreateQuoteTemplate',
            default => 'Template/CreateTicket',
        };

        $subscription = Auth::user()->branch->subscription;
        $printTemplate->load('branches:id,name');

        // Determinar el módulo de campos personalizados según el tipo de plantilla
        $customFieldModule = match ($printTemplate->type->value) {
            'cotizacion' => 'quotes',
            'recibo_servicio' => 'service_orders',
            default => null,
        };

        $customFieldDefinitions = $customFieldModule
            ? CustomFieldDefinition::where('subscription_id', $subscription->id)
                ->where('module', $customFieldModule)
                ->get()
            : collect();

        $templateImages = $subscription->getMedia('template-images')->map(fn($media) => [
            'id' => $media->id,
            'url' => $media->getUrl(),
            'name' => $media->name,
        ]);

        return Inertia::render($view, [
            'template' => $printTemplate,
            'printTemplate' => $printTemplate,
            'branches' => $subscription->branches()->get(['id', 'name']),
            'templateImages' => $templateImages,
            'customFieldDefinitions' => $customFieldDefinitions,
            'contextTypes' => $this->getContextOptions(),
            'templateType' => $printTemplate->type->value,
            'previewData' => $this->previewData->forBranch(Auth::user()->branch, $printTemplate->type->value),
        ]);
    }

    public function destroy(PrintTemplate $printTemplate)
    {
        if ($printTemplate->subscription_id !== Auth::user()->branch->subscription_id) {
            abort(403);
        }
        $printTemplate->delete();
        return redirect()->back()->with('success', 'Plantilla eliminada con éxito.');
    }

    public function storeMedia(Request $request)
    {
        $request->validate(['image' => ['required', 'image', 'max:2048']]);
        $subscription = Auth::user()->branch->subscription;
        $media = $subscription->addMediaFromRequest('image')->toMediaCollection('template-images');
        return response()->json(['id' => $media->id, 'url' => $media->getUrl(), 'name' => $media->name]);
    }

    /**
     * Removes an image from the gallery of the subscription.
     */
    public function destroyMedia(int $media): JsonResponse
    {
        $subscription = Auth::user()->branch->subscription;

        $image = $subscription->getMedia('template-images')->firstWhere('id', $media);

        if (!$image) {
            abort(404);
        }

        $image->delete();

        return response()->json(['deleted' => $media]);
    }
}