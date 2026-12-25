<?php

namespace App\Livewire\Concerns;

use App\Actions\Customers\ReceivePayment;
use App\Enums\ContractStatus;
use App\Models\Contract;
use App\Models\Customer;
use App\Models\CustomerPayment;
use App\Models\MoneyAccount;
use App\Models\Operation;
use App\Models\PartSale;
use App\Services\ContractCalculator;
use App\Services\DayCloseService;
use App\Services\PartSaleCalculator;
use App\Support\KistiSchedule;
use App\Support\Money;
use App\Support\Typed;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Gate;

/**
 * Receiving money from a customer: filling in kisti, showing everything before it is saved, and saving it once.
 */
trait CollectsMoney
{
    use HasPaymentLines, SavesOnce;

    protected function lineFields(): array
    {
        return ['lines'];
    }

    /**
     * Fill in what is left of the first open kisti, late ones included. With 2 or 3 the customer pays ahead.
     */
    public function fillKisti(int $contractId, int $count): void
    {
        $contract = Contract::query()->where('status', ContractStatus::Active)->find($contractId);

        if ($contract !== null && array_key_exists($contractId, (array) ($this->form['amounts'] ?? []))) {
            $this->form['amounts'][$contractId] = KistiSchedule::leftOfFirst(app(ContractCalculator::class)->schedule($contract), max(1, $count));
            $this->resetErrorBag();
        }
    }

    /**
     * @param  array<string, mixed>  $form
     * @return array{string, array<mixed>, array<mixed>, string, array<mixed>} date, amounts, lines, note, sales
     */
    private function collectionInput(array $form): array
    {
        return [Typed::text($form['date'] ?? null), (array) ($form['amounts'] ?? []), (array) ($form['lines'] ?? []), Typed::text($form['note'] ?? null), (array) ($form['sales'] ?? [])];
    }

    /**
     * Check what was typed, and show the whole collection before it is saved with storeCollection().
     */
    protected function reviewCollection(Customer $customer): void
    {
        $receive = app(ReceivePayment::class);
        $data = $this->withFormErrors(fn (): array => $receive->validate($customer->id, ...$this->collectionInput($this->form)));
        $repeats = $receive->repeats($data);
        $warnings = $repeats->map(fn (CustomerPayment $payment): string => __('people.same_payment', [
            'receipt' => $payment->receipt_no, 'amount' => Money::format($payment->amount), 'name' => $payment->creator->name, 'time' => $payment->created_at->format('d/m/Y H:i'),
        ]))->all();

        if (Gate::allows('owner') && app(DayCloseService::class)->isClosed($data['date'])) {
            array_unshift($warnings, __('money.missed_before_count'));
        }

        $this->askToReview($this->collectionInRows($customer, $data, $warnings), 'storeCollection', [$this->requestId, $customer->id, $this->form, $repeats->modelKeys()]);
    }

    /**
     * @param  array<string, mixed>  $data  from ReceivePayment::validate()
     * @param  list<string>  $warnings
     * @return array<string, mixed> for askToReview()
     */
    private function collectionInRows(Customer $customer, array $data, array $warnings): array
    {
        $bills = new Collection(array_column($data['bills'], 'bill'));
        $contracts = $bills->whereInstanceOf(Contract::class)->values();
        $positions = app(ContractCalculator::class)->positions($contracts->loadMissing(['unit.brand', 'unit.cngModel', 'unit.color']));
        $sales = app(PartSaleCalculator::class)->sums($bills->whereInstanceOf(PartSale::class)->pluck('id')->all());
        $accounts = MoneyAccount::query()->findMany(array_column($data['lines'], 'money_account_id'))->pluck('name', 'id');
        $items = [];
        $due = '0.00';

        foreach ($data['bills'] as ['bill' => $bill, 'amount' => $amount]) {
            $isContract = $bill instanceof Contract;
            $due = Money::add($due, $isContract ? $positions[$bill->id]['due'] : $sales[$bill->id]['due']);
            $items[] = [
                'name' => $isContract ? $bill->contract_no.', '.$bill->unit->name() : $bill->sale_no,
                'detail' => $isContract ? $this->kistiCovered($positions[$bill->id]['schedule'], $amount) : __('enums.item_type.part_sale'),
                'discount' => null,
                'total' => Money::format($amount),
            ];
        }

        $left = Money::sub($due, $data['total']);

        return [
            'title' => __('people.check_collection'),
            'warnings' => $warnings,
            'facts' => array_values(array_filter([
                ['label' => __('people.customer'), 'value' => $customer->name],
                ['label' => __('people.phone'), 'value' => (string) $customer->phone],
                ['label' => __('money.date'), 'value' => $data['date']->format('d/m/Y')],
                $data['note'] === null ? null : ['label' => __('money.note'), 'value' => $data['note']],
            ])),
            'items' => $items,
            'sums' => [
                ['label' => __('people.total_received'), 'value' => Money::format($data['total']), 'tone' => 'total'],
                ...array_map(fn (array $line): array => ['label' => $accounts[$line['money_account_id']], 'value' => Money::format($line['amount']), 'tone' => '', 'detail' => $line['note'] ?? null], $data['lines']),
                ['label' => __('people.baki_before'), 'value' => Money::format($due), 'tone' => ''],
                ['label' => __('people.baki_after'), 'value' => Money::format($left), 'tone' => Money::isZero($left) ? 'result' : 'due'],
            ],
            'confirm' => __('people.confirm_collection'),
        ];
    }

    /**
     * Such as "Instalment 3 (10/03/2027) ৳27,500, Instalment 4 (10/04/2027) ৳12,500, ৳15,000 left".
     *
     * @param  list<array<string, mixed>>  $schedule
     */
    private function kistiCovered(array $schedule, string $amount): string
    {
        return collect(KistiSchedule::fill($schedule, $amount))->map(fn (array $part): string => __(Money::isZero($part['left']) ? 'cng.covers_kisti' : 'cng.covers_part', [
            'number' => $part['number'], 'date' => CarbonImmutable::parse($part['due_date'])->format('d/m/Y'), 'amount' => Money::format($part['amount']), 'left' => Money::format($part['left']),
        ]))->join(', ');
    }

    /**
     * @param  array<string, mixed>  $form
     * @param  list<int>  $seenRepeats
     */
    protected function storeCollection(string $requestId, int $customerId, array $form, array $seenRepeats): void
    {
        $operation = $this->saveOnce(
            fn (): Operation => app(ReceivePayment::class)->handle($requestId, $customerId, ...$this->collectionInput($form), seenRepeats: $seenRepeats),
            'storeCollection', [$requestId, $customerId, $form, $seenRepeats],
        );

        if ($operation !== null) {
            $this->collected($operation);
            $this->notify(__('settings.saved'));
        }
    }

    /**
     * What the page does once the money is saved.
     */
    abstract protected function collected(Operation $operation): void;
}
