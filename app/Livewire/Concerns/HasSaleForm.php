<?php

namespace App\Livewire\Concerns;

use App\Actions\Cng\SellCng;
use App\Enums\DiscountType;
use App\Enums\UnitStatus;
use App\Models\CngUnit;
use App\Models\Contract;
use App\Models\Customer;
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
    use HasPaymentLines;

    public string $unitSearch = '';

    public string $customerSearch = '';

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

    public function chooseCustomer(int $id): void
    {
        $this->form['customer_id'] = (string) $id;
        $this->form['new_customer'] = null;
        $this->customerSearch = '';
        $this->resetErrorBag('form.customer_id');
    }

    public function changeUnit(): void
    {
        $this->form['cng_unit_id'] = '';
    }

    public function changeCustomer(): void
    {
        $this->form['customer_id'] = '';
        $this->form['new_customer'] = null;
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
        $chosenId = fn (string $field): int => ctype_digit($id = Typed::text($this->form[$field] ?? null)) && strlen($id) < 19 ? (int) $id : 0;
        [$terms] = app(SellCng::class)->terms($this->form, $existing);
        $total = $terms['principal'] === null || $terms['interest_total'] === null ? null : Money::add($terms['principal'], $terms['interest_total']);
        $rows = $total === null || ! $terms['tenure_months'] ? [] : KistiSchedule::build($total, $terms['tenure_months'], $terms['first_due_date'] ?? today()->toImmutable());

        return [
            'unit' => CngUnit::query()->with(['brand', 'cngModel', 'color'])->find($chosenId('cng_unit_id')),
            'customer' => Customer::query()->find($chosenId('customer_id')),
            'units' => CngUnit::query()->with(['brand', 'cngModel', 'color'])->where('status', UnitStatus::InStock)->search($this->unitSearch)->orderBy('id')->limit(8)->get(),
            'customers' => trim($this->customerSearch) === '' ? collect() : Customer::query()->active()->search($this->customerSearch)->orderBy('name')->limit(8)->get(),
            'discountTypes' => ['' => __('cng.no_discount')] + collect(DiscountType::cases())->mapWithKeys(fn (DiscountType $type): array => [$type->value => $type->label()])->all(),
            'terms' => $terms,
            'total' => $total,
            'kisti' => $rows[0]['amount'] ?? null,
            'isKisti' => $terms['principal'] === null || Money::compare($terms['principal'], '0') > 0,
        ];
    }
}
