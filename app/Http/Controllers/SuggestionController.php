<?php

namespace App\Http\Controllers;

use App\Actions\Suggestions\CreateSuggestionAction;
use App\Http\Requests\Suggestions\StoreSuggestionRequest;
use Illuminate\Http\RedirectResponse;

class SuggestionController extends Controller
{
    public function __construct(
        private readonly CreateSuggestionAction $createSuggestionAction,
    ) {
    }

    public function store(StoreSuggestionRequest $request): RedirectResponse
    {
        $this->createSuggestionAction->execute(
            $request->validated(),
            $request->user()->branch_id,
            $request->user()->id,
        );

        return back()->with('success', '¡Gracias! Recibimos tu mensaje y lo revisaremos pronto.');
    }
}
