<?php

namespace App\Actions\Lending;

use App\Enums\LogAction;
use App\Enums\OperationType;
use App\Enums\PaymentPurpose;
use App\Exceptions\RequestAlreadySavedException;
use App\Models\Lending;
use App\Models\LendingCollection;
use App\Services\ActivityLogger;
use App\Services\LedgerService;
use App\Services\LendingCalculator;
use App\Services\OperationRunner;
use App\Services\PostingService;
use App\Support\BanglaText;
use App\Support\Choice;
use App\Support\Day;
use App\Support\Money;
use App\Support\PaymentLines;
use App\Support\Typed;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ReceiveLending
{
    public function __construct(
        private OperationRunner $operations,
        private PostingService $posting,
        private LedgerService $ledger,
        private LendingCalculator $calculator,
        private ActivityLogger $logger,
    ) {}

    /**
     * Take back lent money or a part of it, or let go of what will not come back.
     *
     * @param  array<string, mixed>  $data  lending_id, amount, principal, interest, date, note, lines
     * @param  list<int>|null  $seenRepeats  the same payments the owner was warned about. Null does not look for them.
     * @param  bool  $isWaived  let it go: no money moves, and the data has no principal, interest or lines
     *
     * @throws RequestAlreadySavedException
     */
    public function handle(string $requestId, array $data, ?array $seenRepeats = null, bool $isWaived = false): LendingCollection
    {
        Gate::authorize('owner');

        return $this->operations->run($requestId, OperationType::LendingCollection, function () use ($data, $seenRepeats, $isWaived): LendingCollection {
            $clean = $this->validate($data, isWaived: $isWaived);

            if ($seenRepeats !== null && $this->repeats($clean)->except($seenRepeats)->isNotEmpty()) {
                throw ValidationException::withMessages(['item' => __('loans.same_now')]);
            }

            $collection = new LendingCollection(['created_by' => Auth::id()]);
            // Money only comes in or does not move, so no account can go below zero.
            $this->posting->apply($clean['date'], true, fn () => $this->write($collection, $clean));
            $this->logger->record(LogAction::Created, $collection, 'log.document.created', $collection->logSummary(), [], $collection->logValues());

            return $collection;
        }, $data)->subject;
    }

    /**
     * Payments already saved with the same lending, amount and day. It can really happen twice, so this only warns.
     *
     * @param  array<string, mixed>  $clean  from validate()
     * @return Collection<int, LendingCollection>
     */
    public function repeats(array $clean): Collection
    {
        return LendingCollection::query()->standing()->with('creator')->where('lending_id', $clean['lending_id'])->where('is_waived', $clean['is_waived'])
            ->where('amount', $clean['amount'])->where('date', $clean['date']->toDateString())->orderBy('id')->get();
    }

    /**
     * @param  array<string, mixed>  $clean  from validate()
     *
     * @throws ValidationException when more comes back than was lent
     */
    public function write(LendingCollection $collection, array $clean): void
    {
        $collection->fill(collect($clean)->except('lines')->all())->save();
        $collection->unsetRelation('lending');
        $collection->setLines(PaymentPurpose::Payment, $clean['lines']);
        $this->ledger->sync($collection);
        $left = $this->calculator->sums([$collection->lending_id])[$collection->lending_id]['left'];

        if (Money::compare($left, '0') < 0) {
            throw ValidationException::withMessages([$collection->is_waived ? 'amount' : 'principal' => __('loans.more_than_left', ['amount' => Money::format(Money::add($left, $collection->principal))])]);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function validate(array $data, ?LendingCollection $existing = null, bool $isWaived = false): array
    {
        $isWaived = $existing === null ? $isWaived : $existing->is_waived;
        $amount = Money::parse(Typed::text($data['amount'] ?? null));
        $part = fn (string $field): ?string => ($typed = Typed::text($data[$field] ?? null)) === '' ? '0.00' : Money::parseOrZero($typed);
        $clean = [
            'lending_id' => Choice::any(Lending::query()->standing(), $data['lending_id'] ?? null),
            'is_waived' => $isWaived,
            'amount' => $amount,
            'principal' => $isWaived ? $amount : $part('principal'),
            'interest' => $isWaived ? '0.00' : $part('interest'),
            'date' => Day::parse(Typed::text($data['date'] ?? null)),
            'note' => BanglaText::normalize(Typed::text($data['note'] ?? null)) ?: null,
        ];
        $lentOn = $clean['lending_id'] === null ? null : Lending::query()->findOrFail($clean['lending_id'])->date;
        $canAdd = $clean['amount'] !== null && $clean['principal'] !== null && $clean['interest'] !== null;
        $left = $clean['lending_id'] === null ? null : Money::add(
            $this->calculator->sums([$clean['lending_id']])[$clean['lending_id']]['left'],
            (int) $existing?->lending_id === (int) $clean['lending_id'] ? $existing->principal : '0',
        );
        $errors = array_filter([
            'lending_id' => $clean['lending_id'] === null ? __('loans.choose_lending') : null,
            'amount' => match (true) {
                $clean['amount'] === null => __('money.wrong_amount'),
                $isWaived && $left !== null && Money::compare($clean['amount'], $left) > 0 => __('loans.more_than_left', ['amount' => Money::format($left)]),
                default => null,
            },
            'principal' => match (true) {
                $isWaived => null,
                $clean['principal'] === null => __('money.wrong_amount'),
                $canAdd && Money::compare(Money::add($clean['principal'], $clean['interest']), $clean['amount']) !== 0 => __('loans.split_differs', ['amount' => Money::format($clean['amount'])]),
                $canAdd && $left !== null && Money::compare($clean['principal'], $left) > 0 => __('loans.more_than_left', ['amount' => Money::format($left)]),
                default => null,
            },
            'interest' => $clean['interest'] === null ? __('money.wrong_amount') : null,
            'date' => Day::problem($clean['date']) ?? ($lentOn !== null && $clean['date']->lessThan($lentOn) ? __('loans.before_lent', ['date' => $lentOn->format('d/m/Y')]) : null),
            'note' => mb_strlen((string) $clean['note']) > 300 ? __('money.note_too_long') : null,
        ]);

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return [...$clean, 'lines' => $isWaived ? [] : PaymentLines::parse($data['lines'] ?? null, $clean['amount'], 'lines', $existing?->paymentLines->pluck('money_account_id')->all() ?? [])];
    }
}
