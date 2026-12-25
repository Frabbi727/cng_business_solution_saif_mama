<?php

namespace App\Models;

use App\Enums\AccountCode;
use App\Enums\DiscountType;
use App\Enums\Division;
use App\Enums\PaymentPurpose;
use App\Ledger\Document;
use App\Ledger\EntryDraft;
use App\Ledger\EntryLine;
use App\Models\Concerns\CanBeCancelled;
use App\Models\Concerns\HasPaymentLines;
use App\Support\BanglaText;
use App\Support\Digits;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/**
 * One bill of mobil and parts. Someone who pays all of it needs no name.
 */
class PartSale extends Model implements Document
{
    use CanBeCancelled, HasPaymentLines;

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            ...$this->documentCasts(), 'discount_type' => DiscountType::class, 'discount_value' => 'decimal:2', 'discount_amount' => 'decimal:2',
            'total' => 'decimal:2', 'paid_now' => 'decimal:2', 'advance_used' => 'decimal:2', 'advance_kept' => 'decimal:2',
        ];
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * @return HasMany<PartSaleItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(PartSaleItem::class)->orderBy('id');
    }

    /**
     * @return HasMany<PartSaleCharge, $this>
     */
    public function charges(): HasMany
    {
        return $this->hasMany(PartSaleCharge::class)->with('type')->orderBy('id');
    }

    /**
     * Everything that happened after the sale, in its original order, deleted ones included.
     *
     * @return Collection<int, BakiEvent>
     */
    public function events(): Collection
    {
        return collect([CustomerPayment::class, PartSaleWaiver::class, PartReturn::class])
            ->flatMap(fn (string $model): EloquentCollection => $model::query()->with(['paymentLines', 'creator'])->where('part_sale_id', $this->id)->get()->each->setRelation('partSale', $this))
            ->sortBy('sequence')->values();
    }

    public function billNo(): string
    {
        return $this->sale_no;
    }

    public function buyerName(): string
    {
        return $this->customer?->name ?? __('parts.walk_in');
    }

    public function isBelowCost(): bool
    {
        return $this->items->contains(fn (PartSaleItem $item): bool => Money::compare($item->line_total, $item->cost_total) < 0);
    }

    /**
     * By bill number, customer or product.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function search(Builder $query, string $typed): void
    {
        $text = trim(BanglaText::normalize($typed));

        if ($text !== '') {
            $query->where(fn (Builder $query) => $query
                ->whereLike('sale_no', '%'.addcslashes(Digits::western($text), '%_\\').'%')
                ->orWhereIn('customer_id', Customer::query()->search($text)->select('id'))
                ->orWhereIn('id', PartSaleItem::query()->whereIn('part_id', Part::query()->search($text)->select('id'))->select('part_sale_id')));
        }
    }

    public function entryDrafts(): array
    {
        if ($this->isCancelled()) {
            return [];
        }

        $entry = fn (string $side, AccountCode $code, string $amount): EntryLine => EntryLine::$side(Account::fixed($code), $amount, Division::Parts);
        $baki = Money::sub($this->total, $this->paid_now);
        $gross = Money::sum($this->items->map(fn (PartSaleItem $item): string => $item->gross()));
        $charges = Money::sum($this->charges->pluck('amount'));
        $cost = Money::sum($this->items->pluck('cost_total'));
        $ofCustomer = fn (string $side, AccountCode $code, string $amount): array => Money::isZero($amount) ? [] : [EntryLine::$side(Account::fixed($code), $amount, Division::Parts, customerId: $this->customer_id)];

        return [new EntryDraft('part_sale', CarbonImmutable::parse($this->date), [
            ...$this->moneyIn(PaymentPurpose::Payment, Division::Parts),
            ...$ofCustomer('debit', AccountCode::CustomerBaki, $baki),
            ...$ofCustomer('debit', AccountCode::CustomerAdvance, $this->advance_used),
            ...$ofCustomer('credit', AccountCode::CustomerBaki, $this->advance_used),
            ...$ofCustomer('credit', AccountCode::CustomerAdvance, $this->advance_kept),
            $entry('debit', AccountCode::DiscountGiven, Money::sub(Money::add($gross, $charges), $this->total)),
            $entry('credit', AccountCode::PartsSales, $gross),
            $entry('credit', AccountCode::ExtraCharges, $charges),
            $entry('debit', AccountCode::PartsCost, $cost),
            $entry('credit', AccountCode::PartsStock, $cost),
        ])];
    }

    public static function entryRelations(): array
    {
        return ['paymentLines', 'items', 'charges'];
    }

    public function entryTitle(): string
    {
        return __('enums.item_type.part_sale').' '.$this->sale_no;
    }

    public function entryDetail(): ?string
    {
        return collect([$this->buyerName(), $this->note])->filter()->join(', ');
    }

    public function correctionUrl(): string
    {
        return route('parts.sales.show', $this);
    }

    public function logValues(): array
    {
        $this->load(['customer', 'items.part.brand', 'items.part.unit', 'charges']);

        return array_filter([
            'date' => $this->date->toDateString(),
            'customer' => $this->buyerName(),
            'items' => $this->items->map(fn (PartSaleItem $item): string => $item->describe())->join('; '),
            'discount' => match ($this->discount_type) {
                null => null,
                DiscountType::Flat => Money::format($this->discount_amount),
                DiscountType::Percent => $this->discount_value.'% = '.Money::format($this->discount_amount),
            },
            'charges' => $this->charges->map(fn (PartSaleCharge $charge): string => $charge->describe())->join('; ') ?: null,
            'total' => $this->total,
            'paid_now' => $this->paid_now,
            'advance_used' => Money::isZero($this->advance_used) ? null : $this->advance_used,
            'advance_kept' => Money::isZero($this->advance_kept) ? null : $this->advance_kept,
            'money_account' => $this->linesInWords(PaymentPurpose::Payment),
            'note' => $this->note,
        ], fn (?string $value): bool => $value !== null);
    }

    public function logSummary(): array
    {
        return ['type' => 'trans:enums.item_type.part_sale', 'name' => $this->sale_no, 'amount' => Money::format($this->total)];
    }
}
