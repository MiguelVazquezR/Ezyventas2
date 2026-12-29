<?php

namespace App\Http\Controllers;

use App\Enums\TemplateContextType;
use App\Enums\TemplateType;
use App\Models\CustomFieldDefinition;
use App\Models\PrintTemplate;
use App\Models\Subscription;
use App\Services\GiftCards\GiftCardDesignService;
use App\Services\Printing\TemplatePreviewDataService;
use App\Services\Subscriptions\SubscriptionBrandingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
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
        private readonly SubscriptionBrandingService $branding,
        private readonly GiftCardDesignService $giftCardDesign,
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
                TemplateContextType::GIFT_CARD => 'Tarjeta de regalo',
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

    /**
     * Validation of the payload shared by the store and the update of a template.
     *
     * A gift card keeps a design instead of printable elements, so its config
     * has to describe the palette, the ornament and the background of the card.
     *
     * @return array<string, mixed>
     */
    private function templateRules(Request $request, Subscription $subscription): array
    {
        $rules = [
            'name' => 'required|string|max:255',
            'type' => ['required', Rule::in(array_column(TemplateType::cases(), 'value'))],
            ...$this->contextRules(),
            'is_default' => 'boolean',
            'content' => 'required|array',
            'content.config' => 'required|array',
            'content.elements' => 'required|array',
            'branch_ids' => 'required|array|min:1',
            'branch_ids.*' => ['required', Rule::in($subscription->branches->pluck('id'))],
        ];

        if ($request->input('type') !== TemplateType::GIFT_CARD->value) {
            return $rules;
        }

        // A gift card has nothing to print: its list of elements is always
        // empty, and "required" over an empty list would reject it.
        $rules['content.elements'] = ['array'];

        foreach (GiftCardDesignService::COLOR_KEYS as $color) {
            $rules["content.config.{$color}"] = ['required', 'string', 'regex:' . GiftCardDesignService::HEX_PATTERN];
        }

        $rules['content.config.ornament'] = ['required', Rule::in(GiftCardDesignService::ORNAMENTS)];
        $rules['content.config.pattern'] = ['required', Rule::in(GiftCardDesignService::PATTERNS)];

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    private function giftCardMessages(): array
    {
        $messages = [];

        foreach (['from' => 'el color inicial', 'to' => 'el color final', 'accent' => 'el color del adorno'] as $key => $label) {
            $messages["content.config.{$key}.required"] = "Elige {$label} de la tarjeta de regalo.";
            $messages["content.config.{$key}.regex"] = 'Los colores se capturan en formato hexadecimal, por ejemplo #FE6A12.';
        }

        $messages['content.config.ornament.required'] = 'Elige el adorno de la tarjeta de regalo.';
        $messages['content.config.ornament.in'] = 'El adorno seleccionado no es válido.';
        $messages['content.config.pattern.required'] = 'Elige el patrón de fondo de la tarjeta de regalo.';
        $messages['content.config.pattern.in'] = 'El patrón de fondo seleccionado no es válido.';

        return $messages;
    }

    /**
     * The gift card design of the business, if it already has one.
     */
    private function giftCardTemplate(Subscription $subscription): ?PrintTemplate
    {
        return $subscription->printTemplates()
            ->where('type', TemplateType::GIFT_CARD)
            ->orderBy('id')
            ->first();
    }

    /**
     * A business owns a single gift card design: the point of sale picks that
     * one, so a second copy would never be used.
     */
    private function ensureSingleGiftCard(Subscription $subscription, ?int $ignoreId = null): void
    {
        $exists = $subscription->printTemplates()
            ->where('type', TemplateType::GIFT_CARD)
            ->when($ignoreId, fn ($query) => $query->whereKeyNot($ignoreId))
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                'type' => 'Ya tienes un diseño de tarjeta de regalo. Edita el que ya existe en lugar de crear otro.',
            ]);
        }
    }

    /**
     * Content saved for a gift card template: the normalized design and no
     * printable elements, because the card is painted by the point of sale.
     *
     * @param  array<string, mixed>  $content
     * @return array{config: array<string, string>, elements: array<int, mixed>}
     */
    private function giftCardContent(array $content): array
    {
        return [
            'config' => $this->giftCardDesign->normalize($content['config'] ?? []),
            'elements' => [],
        ];
    }

    /**
     * Business the editors show inside their live preview: the very same name
     * and logo the point of sale paints on a printed document.
     *
     * @return array{name: string|null, logo_url: string|null}
     */
    private function previewBusiness(Subscription $subscription): array
    {
        return [
            'name' => $this->branding->name($subscription),
            'logo_url' => $this->branding->logoUrl($subscription),
        ];
    }

    /**
     * Images offered by the "Imagen del negocio" block: the logo registered in
     * the subscription comes first and the images uploaded to the gallery of the
     * business follow. The logo is managed on `/subscription`, so it carries no
     * id and is never listed as a gallery image.
     *
     * @return array<int, array{id: int|null, url: string, name: string, is_business_logo: bool}>
     */
    private function templateGallery(Subscription $subscription): array
    {
        $gallery = [];

        $logo = $subscription->getFirstMedia('logo');

        if ($logo) {
            $gallery[] = [
                'id' => null,
                'url' => $logo->getUrl(),
                'name' => 'Logo del negocio',
                'is_business_logo' => true,
            ];
        }

        foreach ($subscription->getMedia('template-images') as $media) {
            $gallery[] = [
                'id' => $media->id,
                'url' => $media->getUrl(),
                'name' => $media->name,
                'is_business_logo' => false,
            ];
        }

        return $gallery;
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

    public function create(Request $request): Response|RedirectResponse
    {
        $type = $request->query('type', 'ticket_venta');
        $subscription = Auth::user()->branch->subscription;

        // One design per business: when it already exists, its editor opens
        // instead of a second copy the point of sale would never paint.
        if ($type === TemplateType::GIFT_CARD->value) {
            $giftCard = $this->giftCardTemplate($subscription);

            if ($giftCard) {
                return redirect()->route('print-templates.edit', $giftCard);
            }
        }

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
            'tarjeta_regalo' => 'Template/CreateGiftCard',
            default => 'Template/CreateTicket',
        };

        return Inertia::render($view, [
            'branches' => $subscription->branches()->get(['id', 'name']),
            'templateImages' => $this->templateGallery($subscription),
            'templateLimit' => $limitData['limit'],
            'templateUsage' => $limitData['usage'],
            'customFieldDefinitions' => $customFieldDefinitions,
            'contextTypes' => $this->getContextOptions(),
            'templateType' => $type,
            'previewData' => $this->previewData->forBranch(Auth::user()->branch, $type),
            'previewBusiness' => $this->previewBusiness($subscription),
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

        $validated = $request->validate(
            $this->templateRules($request, $subscription),
            [...$this->contextMessages(), ...$this->giftCardMessages()],
        );

        $isGiftCard = $validated['type'] === TemplateType::GIFT_CARD->value;

        if ($isGiftCard) {
            $this->ensureSingleGiftCard($subscription);
        }

        $contexts = $isGiftCard
            ? [TemplateContextType::GIFT_CARD->value]
            : $this->resolveContexts($validated);

        $content = $isGiftCard
            ? $this->giftCardContent($validated['content'])
            : $validated['content'];

        DB::transaction(function () use ($validated, $contexts, $content, $subscription) {
            $template = $subscription->printTemplates()->create([
                'name' => $validated['name'],
                'type' => $validated['type'],
                'context_types' => $contexts,
                'is_default' => $validated['is_default'] ?? false,
                'content' => $content,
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

        $subscription = $printTemplate->subscription;

        $validated = $request->validate(
            $this->templateRules($request, $subscription),
            [...$this->contextMessages(), ...$this->giftCardMessages()],
        );

        $isGiftCard = $validated['type'] === TemplateType::GIFT_CARD->value;

        if ($isGiftCard) {
            $this->ensureSingleGiftCard($subscription, $printTemplate->id);
        }

        $contexts = $isGiftCard
            ? [TemplateContextType::GIFT_CARD->value]
            : $this->resolveContexts($validated);

        $content = $isGiftCard
            ? $this->giftCardContent($validated['content'])
            : $validated['content'];

        DB::transaction(function () use ($validated, $contexts, $content, $printTemplate) {
            $printTemplate->update([
                'name' => $validated['name'],
                'type' => $validated['type'],
                'context_types' => $contexts,
                'is_default' => $validated['is_default'] ?? false,
                'content' => $content,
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
            'tarjeta_regalo' => 'Template/CreateGiftCard',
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

        return Inertia::render($view, [
            'template' => $printTemplate,
            'printTemplate' => $printTemplate,
            'branches' => $subscription->branches()->get(['id', 'name']),
            'templateImages' => $this->templateGallery($subscription),
            'customFieldDefinitions' => $customFieldDefinitions,
            'contextTypes' => $this->getContextOptions(),
            'templateType' => $printTemplate->type->value,
            'previewData' => $this->previewData->forBranch(Auth::user()->branch, $printTemplate->type->value),
            'previewBusiness' => $this->previewBusiness($subscription),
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