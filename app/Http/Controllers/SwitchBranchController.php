<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class SwitchBranchController extends Controller
{
    /**
     * Actualiza la sucursal activa del usuario.
     */
    public function update(Branch $branch)
    {
        $user = Auth::user();

        // Verificación de seguridad: el usuario solo puede cambiar a sucursales de su propia suscripción.
        // EXCEPCIÓN: Si el usuario es el Super Admin (ID 1), permitimos el cambio entre suscripciones.
        if ($user->id !== 1 && $user->branch->subscription_id !== $branch->subscription_id) {
            abort(403, 'No tienes permiso para cambiar a esta sucursal.');
        }

        // Se actualiza la sucursal en el modelo del usuario.
        $user->branch_id = $branch->id;
        $user->save();

        // Keep the user on the current module so it reloads with the new branch context.
        $previousUrl = url()->previous();
        $isSwitchEndpoint = $previousUrl && str_contains($previousUrl, '/switch-branch/');
        $target = $previousUrl && ! $isSwitchEndpoint
            ? $this->withoutBranchFilter($previousUrl)
            : route('dashboard');

        return redirect()->to($target)->with('success', "Cambiado a la sucursal: {$branch->name}");
    }

    /**
     * Remove any branch_id query filter so the new active branch is respected.
     */
    private function withoutBranchFilter(string $url): string
    {
        $parts = parse_url($url);
        $query = [];

        if (isset($parts['query'])) {
            parse_str($parts['query'], $query);
        }

        unset($query['branch_id']);

        $baseUrl = explode('?', $url, 2)[0];

        return $query === [] ? $baseUrl : $baseUrl.'?'.http_build_query($query);
    }
}