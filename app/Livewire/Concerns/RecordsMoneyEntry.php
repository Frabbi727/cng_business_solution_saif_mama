<?php

namespace App\Livewire\Concerns;

use App\Actions\Money\RecordMoneyEntry;
use App\Enums\MoneyEntryType;
use App\Exceptions\BelowZeroException;
use App\Exceptions\RequestAlreadySavedException;
use App\Models\MoneyAccount;
use App\Models\MoneyEntry;
use App\Services\DayCloseService;
use App\Support\Money;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;

/**
 * The form, questions and saving shared by the pages that add a money entry.
 */
trait RecordsMoneyEntry
{
    use ConfirmsActions, MapsFormErrors, OwnerOnly;

    /** One id per entry, so a repeated tap cannot save it twice. */
    #[Locked]
    public string $requestId = '';

    /** An entry that an earlier tap had already saved with other values. */
    #[Locked]
    public ?int $savedEarlierId = null;

    /** @var array<string, mixed> */
    public array $form = [];

    protected function startEntry(MoneyEntryType $type): void
    {
        $this->requestId = (string) Str::uuid();
        $this->form = [
            'type' => $type->value,
            'date' => today()->toDateString(),
            'money_account_id' => (string) MoneyAccount::active()->orderBy('id')->value('id'),
            'to_money_account_id' => '',
            'amount' => '',
            'fee' => '',
            'note' => '',
        ];
    }

    protected function askToRecord(): void
    {
        $data = $this->withFormErrors(fn (): array => app(RecordMoneyEntry::class)->validate($this->form));
        $names = MoneyAccount::query()->pluck('name', 'id');

        $missed = app(DayCloseService::class)->isClosed($data['date']) ? __('money.missed_before_count').' ' : '';

        $this->savedEarlierId = null;
        $this->askToConfirm($missed.__($data['type']->confirmKey(), [
            'amount' => Money::format($data['amount']),
            'fee' => Money::format($data['fee']),
            'account' => $names[$data['money_account_id']],
            'to' => $names[$data['to_money_account_id']] ?? '',
            'date' => $data['date']->format('d/m/Y'),
        ]), 'store', [$this->requestId, $this->form, false]);
    }

    /**
     * @param  array<string, mixed>  $form
     */
    protected function store(string $requestId, array $form, bool $acceptBelowZero): void
    {
        try {
            $this->withFormErrors(fn (): MoneyEntry => app(RecordMoneyEntry::class)->handle($requestId, $form, $acceptBelowZero));
        } catch (BelowZeroException $exception) {
            $this->askToConfirm(__('money.confirm_below_zero', ['accounts' => implode(', ', $exception->accountNames)]), 'store', [$requestId, $form, true]);

            return;
        } catch (RequestAlreadySavedException $exception) {
            $this->savedEarlierId = $exception->operation->subject_id;
            $this->startEntry(MoneyEntryType::from($form['type']));

            return;
        }

        $this->startEntry(MoneyEntryType::from($form['type']));
        $this->notify(__('settings.saved'));
    }

    /**
     * @return array<int, string>
     */
    protected function accountOptions(): array
    {
        return MoneyAccount::active()->with('account')->orderBy('id')->get()
            ->mapWithKeys(fn (MoneyAccount $account): array => [$account->id => $account->name.' ('.Money::format($account->balance()).')'])
            ->all();
    }
}
