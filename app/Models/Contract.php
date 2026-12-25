<?php

namespace App\Models;

use App\Enums\AccountCode;
use App\Enums\ContractStatus;
use App\Enums\DiscountType;
use App\Enums\Division;
use App\Enums\InterestMode;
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
 * The sale of one CNG, for cash or on kisti.
 */
class Contract extends Model implements Document
{
    use CanBeCancelled, HasPaymentLines;

    protected $guarded = ['id'];

    /** Cost is for the owner, so it never leaves the server with the model. */
    protected $hidden = ['unit_cost'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            ...$this->documentCasts(),
            'sale_price' => 'decimal:2',
            'discount_type' => DiscountType::class,
            'discount_value' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'unit_cost' => 'decimal:2',
            'down_payment' => 'decimal:2',
            'principal' => 'decimal:2',
            'interest_rate' => 'decimal:2',
            'interest_mode' => InterestMode::class,
            'interest_total' => 'decimal:2',
            'first_due_date' => 'immutable_date',
            'schedule_base' => 'decimal:2',
            'status' => ContractStatus::class,
            'closed_at' => 'immutable_date',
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
     * @return BelongsTo<CngUnit, $this>
     */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(CngUnit::class, 'cng_unit_id');
    }

    /**
     * @return HasMany<ContractInstallment, $this>
     */
    public function installments(): HasMany
    {
        return $this->hasMany(ContractInstallment::class)->orderBy('number');
    }

    /**
     * Everything that happened after the sale, in its original order, deleted ones included.
     * The payment of a settlement follows its maf, also when it was added by a later correction.
     *
     * @return Collection<int, ContractEvent>
     */
    public function events(): Collection
    {
        return self::eventsOf(new EloquentCollection([$this]))[$this->id];
    }

    /**
     * The events() of many contracts, without a query for each.
     *
     * @param  EloquentCollection<int, Contract>  $contracts
     * @return array<int, Collection<int, ContractEvent>> by contract id
     */
    public static function eventsOf(EloquentCollection $contracts): array
    {
        $byId = $contracts->keyBy('id');
        $all = fn (string $model): EloquentCollection => $model::query()->with(['paymentLines', 'creator'])->whereIn('contract_id', $byId->keys())->get()
            ->each(fn (ContractEvent $event) => $event->setRelation('contract', $byId[$event->contract_id]));

        $events = collect([CustomerPayment::class, ContractAdjustment::class, ContractReschedule::class, ContractReturn::class])->flatMap($all);
        $settledAt = $events->whereInstanceOf(ContractAdjustment::class)->whereNotNull('settlement_id')->pluck('sequence', 'settlement_id');
        $sorted = $events->sortBy(fn (ContractEvent $event): array => [
            $event instanceof CustomerPayment ? $settledAt[$event->settlement_id] ?? $event->sequence : $event->sequence, $event->sequence,
        ])->groupBy('contract_id');

        return $byId->map(fn (Contract $contract): Collection => $sorted->get($contract->id, collect())->values())->all();
    }

    public function billNo(): string
    {
        return $this->contract_no;
    }

    /**
     * What the customer pays for the CNG, without interest.
     */
    public function netPrice(): string
    {
        return Money::sub($this->sale_price, $this->discount_amount);
    }

    public function isBelowCost(): bool
    {
        return Money::compare($this->netPrice(), $this->unit_cost) < 0;
    }

    /**
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function search(Builder $query, string $typed): void
    {
        $text = trim(BanglaText::normalize($typed));

        if ($text !== '') {
            $query->where(fn (Builder $query) => $query
                ->whereLike('contract_no', '%'.addcslashes(Digits::western($text), '%_\\').'%')
                ->orWhereIn('customer_id', Customer::query()->search($text)->select('id'))
                ->orWhereIn('cng_unit_id', CngUnit::query()->search($text)->select('id')));
        }
    }

    public function entryDrafts(): array
    {
        if ($this->isCancelled()) {
            return [];
        }

        $entry = fn (string $side, AccountCode $code, string $amount): EntryLine => EntryLine::$side(Account::fixed($code), $amount, Division::Cng);

        return [new EntryDraft('sale', CarbonImmutable::parse($this->date), [
            ...$this->moneyIn(PaymentPurpose::Payment, Division::Cng),
            EntryLine::debit(Account::fixed(AccountCode::CustomerBaki), Money::add($this->principal, $this->interest_total), Division::Cng, customerId: $this->customer_id),
            $entry('debit', AccountCode::DiscountGiven, $this->discount_amount),
            $entry('credit', AccountCode::CngSales, $this->sale_price),
            $entry('credit', AccountCode::UnearnedInterest, $this->interest_total),
            $entry('debit', AccountCode::CngCost, $this->unit_cost),
            $entry('credit', AccountCode::CngStock, $this->unit_cost),
        ])];
    }

    public static function entryRelations(): array
    {
        return ['paymentLines'];
    }

    public function entryTitle(): string
    {
        return __('enums.item_type.contract').' '.$this->contract_no;
    }

    public function entryDetail(): ?string
    {
        return collect([$this->customer->name, $this->unit->chassis_no, $this->note])->filter()->join(', ');
    }

    public function correctionUrl(): string
    {
        return route('cng.contracts.edit', $this);
    }

    public function logValues(): array
    {
        $unit = $this->unit()->with(['brand', 'cngModel', 'color'])->firstOrFail();

        return array_filter([
            'date' => $this->date->toDateString(),
            'customer' => $this->customer()->value('name'),
            'cng' => $unit->name().', '.$unit->chassis_no,
            'sale_price' => $this->sale_price,
            'discount' => match ($this->discount_type) {
                null => null,
                DiscountType::Flat => Money::format($this->discount_amount),
                DiscountType::Percent => $this->discount_value.'% = '.Money::format($this->discount_amount),
            },
            'down_payment' => $this->down_payment,
            'money_account' => $this->linesInWords(PaymentPurpose::Payment),
            'interest_mode' => $this->interest_mode->value,
            'interest_rate' => $this->interest_rate,
            'interest_total' => $this->interest_total,
            'months' => (string) $this->tenure_months,
            'first_due_date' => $this->first_due_date?->toDateString(),
            'note' => $this->note,
        ], fn (?string $value): bool => $value !== null);
    }

    public function logSummary(): array
    {
        return ['type' => 'trans:enums.item_type.contract', 'name' => $this->contract_no, 'amount' => Money::format($this->netPrice())];
    }
}
