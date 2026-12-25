<?php

namespace App\Models;

use App\Enums\UnitStatus;
use App\Support\Digits;
use App\Support\Money;
use App\Support\VehicleNumber;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One CNG. Its cost and status are worked out by UnitReplay.
 */
class CngUnit extends Model
{
    protected $guarded = ['id'];

    /** Costs are for the owner, so they never leave the server with the model. */
    protected $hidden = ['purchase_price', 'carrying_cost', 'decoration_cost', 'total_cost'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['status' => UnitStatus::class, 'purchase_price' => 'decimal:2', 'carrying_cost' => 'decimal:2', 'decoration_cost' => 'decimal:2', 'total_cost' => 'decimal:2'];
    }

    /**
     * @return BelongsTo<Purchase, $this>
     */
    public function purchase(): BelongsTo
    {
        return $this->belongsTo(Purchase::class);
    }

    /**
     * @return BelongsTo<Brand, $this>
     */
    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    /**
     * @return BelongsTo<CngModel, $this>
     */
    public function cngModel(): BelongsTo
    {
        return $this->belongsTo(CngModel::class, 'model_id');
    }

    /**
     * @return BelongsTo<CngColor, $this>
     */
    public function color(): BelongsTo
    {
        return $this->belongsTo(CngColor::class);
    }

    /**
     * @return HasMany<CngUnitCost, $this>
     */
    public function costs(): HasMany
    {
        return $this->hasMany(CngUnitCost::class);
    }

    /**
     * Every sale of this CNG. A returned one can be sold again.
     *
     * @return HasMany<Contract, $this>
     */
    public function contracts(): HasMany
    {
        return $this->hasMany(Contract::class);
    }

    /**
     * The code of this CNG in the shop, such as C-0007. It never changes.
     */
    public function code(): string
    {
        return sprintf('C-%04d', $this->id);
    }

    /**
     * Brand, model and colour.
     */
    public function name(): string
    {
        return collect([$this->brand->name, $this->cngModel->name, $this->color?->name])->filter()->join(' ');
    }

    /**
     * What it cost on the day it was bought: the price, carrying and decoration.
     */
    public function boughtFor(): string
    {
        return Money::sum([$this->purchase_price, $this->carrying_cost, $this->decoration_cost]);
    }

    /**
     * For the owner's activity log: the name, both numbers and what it cost.
     */
    public function describe(): string
    {
        $isPriceOnly = Money::isZero($this->carrying_cost) && Money::isZero($this->decoration_cost);
        $cost = implode(' + ', array_map(Money::format(...), $isPriceOnly ? [$this->purchase_price] : [$this->purchase_price, $this->carrying_cost, $this->decoration_cost]));

        return "{$this->name()}, {$this->chassis_no} / {$this->engine_no}, {$cost}";
    }

    /**
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function search(Builder $query, string $typed): void
    {
        $key = VehicleNumber::key($typed);

        if ($key === '') {
            return;
        }

        $like = '%'.addcslashes($key, '%_\\').'%';
        $scannedId = preg_match('/^\s*c-(\d{4,18})\s*$/i', Digits::western($typed), $match) ? (int) $match[1] : null;
        $query->where(fn (Builder $query) => $query->whereLike('chassis_key', $like)->orWhereLike('engine_key', $like)
            ->when($scannedId !== null, fn (Builder $query) => $query->orWhere($query->qualifyColumn('id'), $scannedId)));
    }
}
