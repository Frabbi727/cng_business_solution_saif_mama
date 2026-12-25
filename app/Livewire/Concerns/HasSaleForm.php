<?php

namespace App\Livewire\Concerns;

use App\Actions\Cng\SellCng;
use App\Enums\DiscountType;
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
        [$terms] = app(SellCng::class)->terms($this->form, $existing);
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
            'isKisti' => $terms['principal'] === null || Money::compare($terms['principal'], '0') > 0,
        ];
    }
}
