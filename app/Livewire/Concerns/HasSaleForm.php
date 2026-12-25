<?php

namespace App\Livewire\Concerns;

use App\Actions\Cng\SellCng;
use App\Enums\DiscountType;
use App\Enums\InterestMode;
use App\Enums\UnitStatus;
use App\Models\CngUnit;
use App\Models\Contract;
use App\Support\Day;
use App\Support\KistiSchedule;
use App\Support\Money;
use App\Support\Typed;
use Carbon\CarbonImmutable;

/**
 * The boxes of a CNG sale, for a new one and for correcting one.
 */
trait HasSaleForm
{
    use HasPaymentLines, PicksCustomer;

    public string $unitSearch = '';

    protected function lineFields(): array
    {
        return ['lines'];
    }

    public function chooseUnit(int $id): void
    {
        $this->form['cng_unit_id'] = (string) $id;
        $this->unitSearch = '';
        $this->resetErrorBag('form.cng_unit_id');
    }

    public function changeUnit(): void
    {
        $this->form['cng_unit_id'] = '';
    }

    /**
     * The last day of the month of the sale.
     */
    public function firstKistiThisMonth(): void
    {
        $this->form['first_due_date'] = $this->saleDay()->endOfMonth()->toDateString();
    }

    /**
     * The same day in the next month.
     */
    public function firstKistiNextMonth(): void
    {
        $this->form['first_due_date'] = $this->saleDay()->addMonthNoOverflow()->toDateString();
    }

    private function saleDay(): CarbonImmutable
    {
        return Day::parse(Typed::text($this->form['date'] ?? null)) ?? today()->toImmutable();
    }

    /**
     * @return array<string, mixed>
     */
    private function saleOptions(?Contract $existing = null): array
    {
        $unitId = Typed::text($this->form['cng_unit_id'] ?? null);
        [$terms, $problems] = app(SellCng::class)->terms($this->form, $existing);
        $total = $terms['principal'] === null || $terms['interest_total'] === null ? null : Money::add($terms['principal'], $terms['interest_total']);
        $rows = $total === null || ! $terms['tenure_months'] ? [] : KistiSchedule::build($total, $terms['tenure_months'], $terms['first_due_date'] ?? today()->toImmutable());

        return [
            ...$this->customerOptions(),
            'unit' => CngUnit::query()->with(['brand', 'cngModel', 'color'])->find(ctype_digit($unitId) && strlen($unitId) < 19 ? (int) $unitId : 0),
            'units' => CngUnit::query()->with(['brand', 'cngModel', 'color'])->where('status', UnitStatus::InStock)->search($this->unitSearch)->orderBy('id')->limit(8)->get(),
            'discountTypes' => ['' => __('cng.no_discount')] + collect(DiscountType::cases())->mapWithKeys(fn (DiscountType $type): array => [$type->value => $type->label()])->all(),
            'terms' => $terms,
            'total' => $total,
            'kisti' => $rows[0]['amount'] ?? null,
            'plan' => $this->interestPlan($terms, $problems, $total, $rows, $existing),
            'isKisti' => $terms['principal'] === null || Money::compare($terms['principal'], '0') > 0,
        ];
    }

    /**
     * How the interest and the kisti are worked out, or what is still missing for that.
     *
     * @param  array<string, mixed>  $terms
     * @param  array<string, string>  $problems
     * @param  list<array{number: int, due_date: string, amount: string}>  $rows
     * @return array{by: string, canUseRate: bool, problem: ?string, interest: ?string, kisti: ?string, first: ?string, rows: list<array{number: int, due_date: string, amount: string}>}
     */
    private function interestPlan(array $terms, array $problems, ?string $total, array $rows, ?Contract $existing): array
    {
        $canUseRate = app(SellCng::class)->rateMode($existing) !== InterestMode::Manual;
        $by = Typed::text($this->form['interest_by'] ?? null) ?: (Typed::text($this->form['interest_total'] ?? null) === '' ? 'rate' : 'taka');

        return [
            'by' => $canUseRate ? $by : 'taka',
            'canUseRate' => $canUseRate,
            'problem' => $rows !== [] ? null : match (true) {
                $terms['sale_price'] === null => __('cng.plan_needs_price'),
                isset($problems['interest_rate']) && Typed::text($this->form['interest_rate'] ?? null) === '' && ! isset($problems['months']) => __('cng.plan_needs_rate'),
                default => $problems['discount_value'] ?? $problems['down_payment'] ?? $problems['months'] ?? $problems['interest_rate'] ?? $problems['interest_total'] ?? null,
            },
            'interest' => $rows === [] ? null : $this->interestInWords($terms),
            'kisti' => $rows === [] ? null : $this->kistiInWords($total, $rows),
            'first' => $rows[0]['amount'] ?? null,
            'rows' => $terms['first_due_date'] === null ? [] : $rows,
        ];
    }

    /**
     * @param  array<string, mixed>  $terms
     */
    private function interestInWords(array $terms): string
    {
        $words = [
            'principal' => Money::format($terms['principal']),
            'rate' => $terms['interest_rate'] === null ? '' : preg_replace('/\.?0+$/', '', Money::add($terms['interest_rate'], '0')),
            'months' => $terms['tenure_months'],
        ];

        return match ($terms['interest_mode']) {
            InterestMode::PerYear => __('cng.interest_per_year_worked', $words),
            InterestMode::WholeContract => __('cng.interest_once_worked', $words),
            InterestMode::Manual => __('cng.interest_typed'),
        };
    }

    /**
     * @param  non-empty-list<array{number: int, due_date: string, amount: string}>  $rows
     */
    private function kistiInWords(string $total, array $rows): string
    {
        $last = $rows[count($rows) - 1]['amount'];
        $words = ['total' => Money::format($total), 'months' => count($rows), 'last' => Money::format($last)];

        return __(Money::compare($last, $rows[0]['amount']) === 0 ? 'cng.kisti_worked' : 'cng.kisti_worked_last', $words);
    }
}
