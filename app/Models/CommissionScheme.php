<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Carbon\CarbonInterface;
use Database\Factories\CommissionSchemeFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CommissionScheme extends Model
{
    use BelongsToTenant;

    /** @use HasFactory<CommissionSchemeFactory> */
    use HasFactory;

    protected $fillable = ['commission_rate', 'valid_from', 'valid_to'];

    protected function casts(): array
    {
        return [
            'commission_rate' => 'decimal:4',
            'valid_from' => 'datetime',
            'valid_to' => 'datetime',
        ];
    }

    /**
     * Skema komisi yang berlaku pada waktu $at (interval setengah-terbuka [valid_from, valid_to)).
     *
     * @param  Builder<CommissionScheme>  $query
     */
    public function scopeEffectiveAt(Builder $query, CarbonInterface $at): void
    {
        $query->where('valid_from', '<=', $at)
            ->where(function (Builder $q) use ($at): void {
                $q->whereNull('valid_to')->orWhere('valid_to', '>', $at);
            });
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
