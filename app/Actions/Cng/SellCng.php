<?php

namespace App\Actions\Cng;

use App\Actions\People\ReadsBuyer;
use App\Actions\People\SaveCustomer;
use App\Enums\ContractStatus;
use App\Enums\DiscountType;
use App\Enums\InterestMode;
use App\Enums\LogAction;
use App\Enums\OperationType;
use App\Enums\PaymentPurpose;
use App\Enums\UnitStatus;
use App\Exceptions\BelowCostException;
use App\Exceptions\RequestAlreadySavedException;
use App\Exceptions\SamePhoneException;
use App\Models\CngUnit;
use App\Models\Contract;
use App\Models\ShopSetting;
use App\Services\ActivityLogger;
use App\Services\ContractReplay;
use App\Services\DayCloseService;
use App\Services\OperationRunner;
use App\Services\PostingService;
use App\Services\UnitReplay;
use App\Support\BanglaText;
use App\Support\Choice;
use App\Support\Day;
use App\Support\Digits;
use App\Support\Discount;
use App\Support\DocumentNumber;
use App\Support\InterestSuggestion;
use App\Support\Money;
use App\Support\PaymentLines;
use App\Support\Typed;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class SellCng
{
    use ReadsBuyer;

    public const MOST_MONTHS = 120;

    public function __construct(
        private OperationRunner $operations,
        private PostingService $posting,
        private DayCloseService $days,
        private ContractReplay $contracts,
        private UnitReplay $units,
        private SaveCustomer $customers,
        private ActivityLogger $logger,
    ) {}

    /**
     * @param  array<string, mixed>  $data  date, cng_unit_id, customer_id or new_customer, sale_price, discount_type, discount_value,
     *                                      down_payment, lines, months, interest_by (rate or taka), interest_rate, interest_total, first_due_date, note
     *
     * @throws BelowCostException when the owner has not agreed yet to sell below cost
     * @throws SamePhoneException when another customer has the phone of the new one
     * @throws RequestAlreadySavedException
     */
    public function handle(string $requestId, array $data, bool $acceptBelowCost = false, bool $acceptSamePhone = false): Contract
    {
        Gate::authorize('sell');

        try {
            return $this->operations->run($requestId, OperationType::CngSale, function () use ($data, $acceptBelowCost, $acceptSamePhone): Contract {
                $clean = $this->validate($data);
                $this->refuseBelowCost($clean, $acceptBelowCost);

                if ($clean['new_customer'] !== null) {
                    $clean['customer_id'] = $this->customers->handle($clean['new_customer'], acceptSamePhone: $acceptSamePhone)->id;
                }

                $contract = new Contract(['contract_no' => DocumentNumber::next(Contract::class, 'contract_no', 'K'), 'created_by' => Auth::id()]);
                // A sale only brings money in, so no account can go below zero.
                $this->posting->apply($clean['date'], true, fn () => $this->write($contract, $clean));
                $this->logger->record(
                    LogAction::Created, $contract, $contract->isBelowCost() ? 'log.contract.below_cost' : 'log.document.created',
                    $contract->logSummary(), [], $contract->logValues(),
                );

                return $contract;
            }, $data)->subject;
        } catch (BelowCostException $exception) {
            // Outside the operation, so the refusal stays in the log.
            throw $this->answerBelowCost($exception, $data);
        }
    }

    /**
     * Check a typed sale before asking for confirmation. The page asks the owner about a price below cost itself.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     *
     * @throws BelowCostException
     * @throws SamePhoneException
     */
    public function check(array $data, bool $acceptBelowCost = false, bool $acceptSamePhone = false): array
    {
        Gate::authorize('sell');
        $clean = $this->validate($data);

        try {
            $this->refuseBelowCost($clean, $acceptBelowCost);
        } catch (BelowCostException $exception) {
            throw $this->answerBelowCost($exception, $data);
        }

        if ($clean['new_customer'] !== null && ! $acceptSamePhone) {
            $this->customers->askAboutSamePhone($clean['new_customer']['phone']);
        }

        return $clean;
    }

    /**
     * Save the sale, then work out its cost, kisti and entries. Also used to correct one.
     *
     * @param  array<string, mixed>  $clean  from validate()
     */
    public function write(Contract $contract, array $clean): void
    {
        $unit = CngUnit::query()->findOrFail($clean['cng_unit_id']);
        $contract->fill([...collect($clean)->except('lines', 'new_customer')->all(), 'unit_cost' => $contract->unit_cost ?? $unit->total_cost, 'status' => $contract->status ?? ContractStatus::Active])->save();
        $contract->unsetRelation('customer')->unsetRelation('unit');
        $contract->setLines(PaymentPurpose::Payment, $clean['lines']);
        $this->units->run($unit);
        $this->contracts->run($contract);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  Contract|null  $existing  the sale being corrected
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function validate(array $data, ?Contract $existing = null): array
    {
        [$terms, $errors] = $this->terms($data, $existing);
        $unit = CngUnit::query()->with('purchase')->find(Choice::any(CngUnit::query(), $data['cng_unit_id'] ?? null));
        $isOwnUnit = $unit !== null && $unit->id === $existing?->cng_unit_id;
        [$buyer, $buyerErrors] = $this->readBuyer($data, $existing === null, $existing?->customer_id);
        $errors += $buyerErrors;

        $clean = [
            ...$terms,
            'cng_unit_id' => $unit?->id,
            ...$buyer,
            'note' => BanglaText::normalize(Typed::text($data['note'] ?? null)) ?: null,
        ];
        $errors += array_filter([
            'cng_unit_id' => match (true) {
                $unit === null => __('cng.choose_unit'),
                ! $isOwnUnit && $unit->status !== UnitStatus::InStock => __('cng.already_sold'),
                default => null,
            },
            'customer_id' => $clean['customer_id'] === null && ! is_array($data['new_customer'] ?? null) ? __('people.choose_customer') : null,
            'note' => mb_strlen((string) $clean['note']) > 300 ? __('money.note_too_long') : null,
        ]);

        if (! isset($errors['date']) && $unit?->purchase !== null && $clean['date']->lessThan($unit->purchase->date)) {
            $errors['date'] = __('cng.sold_before_purchase');
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        if ($existing === null) {
            $this->days->refuseIfClosed(Auth::user(), $clean['date']);
        }

        return [...$clean, 'lines' => PaymentLines::parse($data['lines'] ?? null, $clean['down_payment'], 'lines', $existing?->paymentLines->pluck('money_account_id')->all() ?? [])];
    }

    /**
     * Work out the sums of a sale from what is typed. A value that cannot be read is null and has a message.
     *
     * @param  array<string, mixed>  $data
     * @return array{array<string, mixed>, array<string, string>} values and messages
     */
    public function terms(array $data, ?Contract $existing = null): array
    {
        $text = fn (string $field): string => Digits::western(Typed::text($data[$field] ?? null));
        $date = Day::parse($text('date'));
        $price = Money::parse($text('sale_price'));
        $type = DiscountType::tryFrom($text('discount_type'));
        $discountValue = $type === null || $text('discount_value') === '' ? '0.00' : Money::parseOrZero($text('discount_value'));
        $type = $discountValue !== null && Money::isZero($discountValue) ? null : $type;
        $discount = $price === null || $discountValue === null ? null : Discount::amount($type, $discountValue, $price);
        $down = $text('down_payment') === '' ? '0.00' : Money::parseOrZero($text('down_payment'));
        $principal = $price === null || $discount === null || $down === null ? null : Money::sub($price, Money::add($discount, $down));
        $isKisti = $principal === null || Money::compare($principal, '0') > 0;
        $months = $isKisti ? (preg_match('/^\d{1,3}$/D', $text('months')) === 1 ? (int) $text('months') : 0) : 0;
        $isWrongMonths = $isKisti && ($months < 1 || $months > self::MOST_MONTHS);
        [$interest, $interestErrors] = $this->interest($text, $isKisti, $isWrongMonths ? null : $principal, $months, $existing);
        $first = $isKisti ? Day::parse($text('first_due_date')) : null;

        return [[
            'date' => $date,
            'sale_price' => $price,
            'discount_type' => $type,
            'discount_value' => $discountValue,
            'discount_amount' => $discount,
            'down_payment' => $down,
            'principal' => $principal,
            'tenure_months' => $isWrongMonths ? null : $months,
            'first_due_date' => $first,
            ...$interest,
        ], array_filter([
            'date' => Day::problem($date),
            'sale_price' => $price === null ? __('money.wrong_amount') : null,
            'discount_value' => match (true) {
                $discountValue === null => __('money.wrong_amount'),
                $price !== null && $discount === null => __('cng.discount_too_much'),
                default => null,
            },
            'down_payment' => match (true) {
                $down === null => __('money.wrong_amount'),
                $principal !== null && Money::compare($principal, '0') < 0 => __('cng.down_too_much'),
                default => null,
            },
            'months' => $isWrongMonths ? __('cng.wrong_months', ['most' => self::MOST_MONTHS]) : null,
            'first_due_date' => $isKisti ? $this->firstKistiProblem($first, $date) : null,
            ...$interestErrors,
        ])];
    }

    /**
     * How a rate becomes taka. A contract keeps the way it was made with. Manual means that a rate cannot be used.
     */
    public function rateMode(?Contract $existing = null): InterestMode
    {
        return $existing !== null && $existing->interest_mode !== InterestMode::Manual ? $existing->interest_mode : ShopSetting::current()->interest_mode;
    }

    /**
     * The owner chooses the rate or types the interest. For a salesman it always follows the settings.
     *
     * @param  callable(string): string  $text
     * @return array{array{interest_rate: ?string, interest_mode: InterestMode, interest_total: ?string}, array<string, ?string>}
     */
    private function interest(callable $text, bool $isKisti, ?string $principal, int $months, ?Contract $existing): array
    {
        $setting = ShopSetting::current();
        $isOwner = Gate::allows('owner');
        $rate = ! $isOwner || $text('interest_rate') === '' ? $setting->interest_rate : Money::parseOrZero($text('interest_rate'));
        $rate = $rate !== null && Money::compare($rate, '100') <= 0 ? $rate : null;
        $mode = $this->rateMode($existing);
        $isTyped = match ($text('interest_by')) {
            'rate' => false,
            'taka' => true,
            default => $text('interest_total') !== '',
        };

        if (! $isKisti) {
            return [['interest_rate' => $rate ?? $setting->interest_rate ?? '0.00', 'interest_mode' => $mode, 'interest_total' => '0.00'], []];
        }

        if ($isOwner && $isTyped) {
            $total = Money::parseOrZero($text('interest_total'));

            return [
                ['interest_rate' => $rate ?? $setting->interest_rate ?? '0.00', 'interest_mode' => InterestMode::Manual, 'interest_total' => $total],
                ['interest_total' => $total !== null ? null : ($text('interest_total') === '' ? __('cng.interest_missing') : __('money.wrong_amount'))],
            ];
        }

        if (! $isOwner && $rate === null) {
            return [['interest_rate' => null, 'interest_mode' => $mode, 'interest_total' => null], ['interest_total' => __('cng.rate_missing')]];
        }

        if ($mode === InterestMode::Manual) {
            return [
                ['interest_rate' => $rate, 'interest_mode' => $mode, 'interest_total' => null],
                ['interest_total' => $isOwner ? __('cng.interest_missing') : __('cng.interest_by_owner')],
            ];
        }

        return [
            ['interest_rate' => $rate, 'interest_mode' => $mode, 'interest_total' => $rate === null || $principal === null ? null : InterestSuggestion::for($mode, $rate, $principal, $months)],
            ['interest_rate' => $rate === null ? __('cng.wrong_rate') : null],
        ];
    }

    private function firstKistiProblem(?CarbonImmutable $first, ?CarbonImmutable $date): ?string
    {
        return match (true) {
            $first === null => __('money.wrong_date'),
            $date === null => null,
            $first->lessThan($date) => __('cng.first_kisti_too_early'),
            $first->greaterThan($date->addMonthsNoOverflow(12)) => __('cng.first_kisti_too_late'),
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>  $clean
     *
     * @throws BelowCostException
     */
    private function refuseBelowCost(array $clean, bool $accept): void
    {
        $shortfall = Money::sub(CngUnit::query()->findOrFail($clean['cng_unit_id'])->total_cost, Money::sub($clean['sale_price'], $clean['discount_amount']));

        if (Money::compare($shortfall, '0') > 0 && ! ($accept && Gate::allows('owner'))) {
            throw new BelowCostException($shortfall);
        }
    }

    /**
     * The owner gets the question. A salesman is refused without learning the cost, and the try is logged.
     *
     * @param  array<string, mixed>  $data
     */
    private function answerBelowCost(BelowCostException $exception, array $data): BelowCostException|ValidationException
    {
        if (Gate::allows('owner')) {
            return $exception;
        }

        $unit = CngUnit::query()->findOrFail((int) $data['cng_unit_id']);
        [$terms] = $this->terms($data);
        $this->logger->record(LogAction::AccessRefused, $unit, 'log.contract.refused_below_cost', [
            'name' => $unit->chassis_no, 'amount' => Money::format(Money::sub($terms['sale_price'], $terms['discount_amount'])),
        ]);

        return ValidationException::withMessages(['sale_price' => __('cng.price_too_low')]);
    }
}
