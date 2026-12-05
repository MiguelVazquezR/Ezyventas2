<?php

namespace App\Actions\Suggestions;

use App\Models\Suggestion;
use Illuminate\Support\Str;

class CreateSuggestionAction
{
    /**
     * Stores the feedback sent from the sidebar dialog. The dialog collects a
     * single free-text field, so the title is derived from the description.
     */
    public function execute(array $data, int $branchId, ?int $userId = null): Suggestion
    {
        $description = trim($data['description']);

        return Suggestion::create([
            'branch_id'   => $branchId,
            'user_id'     => $userId,
            'category'    => $data['category'],
            'title'       => Str::limit($description, 80),
            'description' => $description,
            'status'      => 'pending',
            'priority'    => $data['category'] === 'bug' ? 'high' : 'medium',
        ]);
    }
}
