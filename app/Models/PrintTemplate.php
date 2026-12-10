<?php

namespace App\Models;

use App\Traits\HasSubscription;
use App\Enums\TemplateContextType;
use App\Enums\TemplateType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

class PrintTemplate extends Model implements HasMedia
{
    use HasFactory, InteractsWithMedia, HasSubscription;

    protected $fillable = [
        'subscription_id',
        'name',
        'type',
        'context_type',
        'context_types',
        'content',
        'is_default',
        'is_demo',
    ];

    protected $casts = [
        'type' => TemplateType::class,
        'context_types' => 'array',
        'content' => 'array',
        'is_default' => 'boolean',
        'is_demo' => 'boolean',
    ];

    /**
     * A template prints in one or several modules. `context_types` keeps the
     * whole list and `context_type` mirrors the first one, because the mobile
     * API and the cash register cut were built around a single context.
     */
    protected static function booted(): void
    {
        static::saving(function (PrintTemplate $template): void {
            $contexts = $template->contexts();

            $template->context_types = $contexts;
            $template->context_type = $contexts[0] ?? TemplateContextType::GENERAL->value;
        });
    }

    /**
     * Modules the template appears in, always normalized to a list of values.
     * A row saved before the list existed falls back to its single context.
     *
     * @return array<int, string>
     */
    public function contexts(): array
    {
        $contexts = array_filter(array_map(
            fn ($context) => $context instanceof TemplateContextType ? $context->value : $context,
            is_array($this->context_types) ? $this->context_types : [],
        ), fn ($context) => is_string($context) && $context !== '');

        if ($contexts !== []) {
            return array_values(array_unique($contexts));
        }

        $primary = $this->context_type instanceof TemplateContextType
            ? $this->context_type->value
            : $this->context_type;

        return is_string($primary) && $primary !== '' ? [$primary] : [];
    }

    /**
     * Templates that print in any of the given contexts, so one ticket can be
     * offered by the point of sale and the sales history at the same time.
     */
    public function scopeForContexts(Builder $query, TemplateContextType|string ...$contexts): Builder
    {
        $values = array_values(array_unique(array_map(
            fn (TemplateContextType|string $context) => $context instanceof TemplateContextType
                ? $context->value
                : $context,
            $contexts,
        )));

        if ($values === []) {
            return $query;
        }

        return $query->where(function (Builder $query) use ($values): void {
            // Rows saved before the list existed only carry `context_type`.
            $query->whereIn('context_type', $values);

            foreach ($values as $value) {
                $query->orWhereJsonContains('context_types', $value);
            }
        });
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    public function branches(): BelongsToMany
    {
        return $this->belongsToMany(Branch::class, 'branch_print_template');
    }
}