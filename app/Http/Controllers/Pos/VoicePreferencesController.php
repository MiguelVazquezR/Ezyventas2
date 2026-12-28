<?php

namespace App\Http\Controllers\Pos;

use App\Http\Controllers\Controller;
use App\Http\Requests\Voice\UpdateVoicePreferencesRequest;
use App\Services\SmartCheckout\SmartPosSettingsService;
use Illuminate\Http\JsonResponse;

/**
 * On/off switch of the voice product entry of the Point of Sale.
 *
 * PUT /pos/voice/preferences
 *
 * The switch is the switch itself, so it is deliberately **not** gated by
 * `smartpos_settings.voice_enabled`: it must work both to enable and to disable.
 * The subscription always comes from the authenticated user, never from the
 * payload.
 */
class VoicePreferencesController extends Controller
{
    public function __construct(
        private readonly SmartPosSettingsService $smartPosSettings,
    ) {}

    public function update(UpdateVoicePreferencesRequest $request): JsonResponse
    {
        $user = $request->user();

        $settings = $this->smartPosSettings->updatePreferences(
            (int) $user->branch->subscription_id,
            $request->validated(),
        );

        return response()->json([
            'message' => 'Preferencias actualizadas.',
            'voice_enabled' => (bool) $settings->voice_enabled,
        ]);
    }
}
