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
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;

/**
 * The form, questions and saving shared by the pages that add a money entry.
 */
trait RecordsMoneyEntry
{
    use ConfirmsActions, MapsFormErrors, OwnerOnly, ReviewsMoney, ShowsMoneyHistory;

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
        $type = $data['type'];
        $account = $names[$data['money_account_id']];
        $isTransfer = $type === MoneyEntryType::Transfer;
        $hasFee = ! Money::isZero($data['fee']);

        $this->savedEarlierId = null;
        $this->askToReview($this->moneyInRows(
            $type->label(),
            [
                'from' => $type->comesIn() ? $type->otherSide() : $account,
                'to' => $isTransfer ? $names[$data['to_money_account_id']] : ($type->comesIn() ? $account : $type->otherSide()),
                'amount' => $data['amount'],
            ],
            $data['date'],
            $data['note'],
            [
                ...($hasFee ? [['label' => __('money.charge_from', ['name' => $account]), 'value' => Money::format($data['fee']), 'tone' => '']] : []),
                ...$this->accountSums($isTransfer
                    ? [$data['money_account_id'] => Money::negate(Money::add($data['amount'], $data['fee'])), $data['to_money_account_id'] => $data['amount']]
                    : [$data['money_account_id'] => $type->comesIn() ? $data['amount'] : Money::negate($data['amount'])]),
            ],
            app(DayCloseService::class)->isClosed($data['date']) ? [__('money.missed_before_count')] : [],
        ), 'store', [$this->requestId, $this->form, false]);
    }

    /**
     * @param  array<string, mixed>  $form
     */
    protected function store(string $requestId, array $form, bool $acceptBelowZero): void
    {
        try {
            $this->withFormErrors(fn (): MoneyEntry => app(RecordMoneyEntry::class)->handle($requestId, $form, $acceptBelowZero));
        } catch (BelowZeroException $exception) {
            $this->askToConfirm($exception->question(), 'store', [$requestId, $form, true]);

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
     * Earlier entries of these kinds, found by kind, account, note or amount.
     *
     * @param  list<MoneyEntryType>  $types
     */
    private function entryHistory(array $types): LengthAwarePaginator
    {
        return $this->historyRows(
            MoneyEntry::query()->with(['moneyAccount', 'toMoneyAccount'])->whereIn('type', $types),
            fn (Builder $query, string $words, string $like) => $query
                ->orWhereLike('note', $like)
                ->orWhereIn('type', array_filter($types, fn (MoneyEntryType $type): bool => mb_stripos($type->label(), $words) !== false))
                ->orWhereHas('moneyAccount', fn (Builder $account) => $account->whereLike('name', $like))
                ->orWhereHas('toMoneyAccount', fn (Builder $account) => $account->whereLike('name', $like)),
            fn (MoneyEntry $entry): array => [
                'way' => $entry->type === MoneyEntryType::Transfer ? 'moved' : ($entry->type->comesIn() ? 'in' : 'out'),
                'title' => $entry->toMoneyAccount === null ? $entry->entryTitle() : $entry->moneyAccount->name.' → '.$entry->toMoneyAccount->name,
                'detail' => match (true) {
                    $entry->toMoneyAccount === null => $entry->moneyAccount->name,
                    Money::isZero($entry->fee) => '',
                    default => __('money.fee_of', ['fee' => Money::format($entry->fee)]),
                },
                'note' => $entry->note,
                'url' => route('money.entries.edit', $entry),
            ],
        );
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
