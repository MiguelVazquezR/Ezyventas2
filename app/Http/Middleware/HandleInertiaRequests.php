<?php

namespace App\Http\Middleware;

use App\Models\Subscription;
use App\Models\TutorialVideo;
use Illuminate\Http\Request;
use Inertia\Middleware;
use Spatie\Permission\Models\Permission;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    public function share(Request $request): array
    {
        return array_merge(parent::share($request), [
            'auth' => function () use ($request) {
                $user = $request->user();
                if (!$user) return null;

                $isOwner = !$user->roles()->exists();
                $subscription = $user->branch->subscription;

                $isSubscriptionActive = (bool)$subscription->currentVersion();
                $availableModuleNames = $isSubscriptionActive ? $subscription->getAvailableModuleNames() : [];

                $permissions = $isOwner
                    ? Permission::query()
                        ->whereIn('module', $availableModuleNames)
                        ->orWhere('module', 'Sistema')
                        ->pluck('name')
                    : ($isSubscriptionActive
                        ? $user->getAllPermissions()
                            ->filter(fn($p) => in_array($p->module, $availableModuleNames) || $p->module === 'Sistema')
                            ->pluck('name')
                        : collect([]));

                return [
                    'user' => $user,
                    'permissions' => $permissions,
                    'is_subscription_owner' => $isOwner,
                    'subscription' => [
                        'commercial_name' => $subscription->commercial_name,
                        'logo_url' => $subscription->logo_url,
                    ],
                    // Modo prueba: la cuenta nueva ve datos de ejemplo hasta que
                    // el propietario lo desactiva (acción irreversible).
                    'demo_mode' => [
                        'enabled' => $subscription->demoModeEnabled(),
                        'started_at' => $subscription->demo_mode_started_at?->toIso8601String(),
                        'can_deactivate' => $isOwner,
                    ],
                    'subscriptionWarning' => $user->id === 1 ? null : $subscription->getWarningData(),
                    'current_branch' => $user->branch,
                    'preferences' => $user->getPreferences(),
                    'active_modules' => $subscription->getActiveModuleKeys(),
                    'available_branches' => function () use ($user, $subscription) {
                        if ($user->id === 1) {
                            return Subscription::query()
                                ->whereHas('branches')
                                ->with(['branches:id,name,subscription_id'])
                                ->get(['id', 'commercial_name'])
                                ->map(fn($sub) => [
                                    'subscription_name' => $sub->commercial_name,
                                    'branches' => $sub->branches
                                ]);
                        }
                        return $subscription->branches()->get(['id', 'name']);
                    },
                ];
            },
            
            // Evaluamos notificaciones delegadas al modelo User de forma perezosa (lazy evaluation)
            'notifications' => fn() => $request->user() ? $request->user()->getGlobalNotifications() : null,

            // Support channels declared in config/support.php, shared so no view
            // hardcodes the WhatsApp number or the contact email.
            'support' => fn() => [
                'email' => $this->supportChannel('email')['value'] ?? null,
                'whatsapp_url' => $this->supportChannel('whatsapp')['url'] ?? null,
                'whatsapp_label' => $this->supportChannel('whatsapp')['value'] ?? null,
            ],

            // Notificaciones del sistema de referidos (para badge en topbar)
            'referralNotifications' => function () use ($request) {
                $user = $request->user();
                if (!$user) return null;

                return [
                    'pending_rewards_count' => $user->referralUsagesAsReferrer()
                        ->where('reward_status', 'pending')
                        ->count(),
                    'unseen_referrals_count' => $user->getUnseenReferralsCount(),
                    'has_referral_code' => (bool) $user->referralCode,
                ];
            },

            'flash' => fn() => [
                'success' => $request->session()->get('success'),
                'error' => $request->session()->get('error'),
                'warning' => $request->session()->get('warning'),
                'info' => $request->session()->get('info'),
                'print_data' => $request->session()->get('print_data'),
                'show_payment_modal' => $request->session()->get('show_payment_modal'),
                // Contra entrega orders: the POS opens its success modal with this
                // folio instead of showing a toast plus the ticket preview.
                'order_created' => $request->session()->get('order_created'),
                // Gift card just sold: the POS opens its success modal with the code
                // and the WhatsApp link of the card.
                'gift_card' => $request->session()->get('gift_card'),
                // Onboarding finale: one-shot payload the dashboard turns into the
                // welcome animation (confetti plus a thank-you message).
                'welcome_celebration' => $request->session()->get('welcome_celebration'),
            ],
            // Videotutoriales activos agrupados por módulo → sección (panel "Tutoriales").
            // Cada página consume solo los videos de su propio módulo.
            'tutorials' => fn () => $request->user()
                ? TutorialVideo::query()
                    ->active()
                    ->ordered()
                    ->get()
                    ->groupBy('module')
                    ->map(fn ($videos, $module) => [
                        'key'   => $module,
                        'label' => config("tutorials.modules.{$module}", $module),
                        'sections' => $videos
                            ->groupBy('section')
                            ->map(fn ($items, $section) => [
                                'title'  => $section,
                                'videos' => $items->map(fn (TutorialVideo $video) => [
                                    'id'          => $video->id,
                                    'title'       => $video->title,
                                    'description' => $video->description,
                                    'duration'    => $video->duration,
                                    'url'         => $video->url,
                                    'file_url'    => $video->file_url,
                                ])->values(),
                            ])
                            ->values(),
                    ])
                    ->values()
                : [],
            // Reutilizamos toda la lógica de cajas de los modelos, dejándolo super limpio
            'activeSession' => fn() => $request->user()?->getActiveCashRegisterSession(),
            'joinableSessions' => fn() => $request->user()?->getJoinableCashRegisterSessions() ?? [],
            'availableCashRegisters' => fn() => $request->user()?->getAvailableCashRegisters() ?? []
        ]);
    }

    /**
     * Support channel declared in config/support.php for the given type.
     *
     * @return array<string, string>|null
     */
    private function supportChannel(string $type): ?array
    {
        return collect(config('support.channels'))->firstWhere('type', $type);
    }
}