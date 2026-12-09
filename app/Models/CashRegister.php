<?php

namespace App\Models;

use App\Traits\HasSubscription;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CashRegister extends Model
{
    use HasFactory, HasSubscription;
    
    protected $table = 'cash_registers';

    /**
     * Columns exposed for server-side sorting on the cash register index.
     */
    public const SORTABLE_COLUMNS = [
        'name',
        'is_active',
        'in_use',
        'created_at',
    ];

    protected $fillable = [
        'branch_id',
        'name',
        'is_active',
        'in_use',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'in_use' => 'boolean',
    ];

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
    
    public function sessions(): HasMany
    {
        return $this->hasMany(CashRegisterSession::class);
    }

    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);

        if ($term === '') {
            return $query;
        }

        return $query->where(function (Builder $builder) use ($term) {
            $builder->where('cash_registers.name', 'LIKE', "%{$term}%")
                ->orWhereHas('branch', function (Builder $branch) use ($term) {
                    $branch->where('name', 'LIKE', "%{$term}%");
                });
        });
    }

    public function scopeWithStatus(Builder $query, ?string $status): Builder
    {
        return match ($status) {
            'active' => $query->where('is_active', true),
            'inactive' => $query->where('is_active', false),
            default => $query,
        };
    }

    public function scopeWithSessionState(Builder $query, ?string $state): Builder
    {
        return match ($state) {
            'open' => $query->where('in_use', true),
            'closed' => $query->where('in_use', false),
            default => $query,
        };
    }

    public function scopeSorted(Builder $query, ?string $field, ?string $direction = 'asc'): Builder
    {
        $column = in_array($field, self::SORTABLE_COLUMNS, true) ? $field : 'name';
        $sortDirection = $direction === 'desc' ? 'desc' : 'asc';

        return $query->orderBy($column, $sortDirection);
    }

}