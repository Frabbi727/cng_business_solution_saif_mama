<?php

namespace App\Actions\Lending;

use App\Enums\LendingInterest;
use App\Enums\LogAction;
use App\Enums\OperationType;
use App\Enums\PaymentPurpose;
use App\Exceptions\BelowZeroException;
use App\Exceptions\RequestAlreadySavedException;
use App\Models\Borrower;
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

class LendMoney
{
    public function __construct(
        private OperationRunner $operations,
        private PostingService $posting,
        private LedgerService $ledger,
        private LendingCalculator $calculator,
        private ActivityLogger $logger,
        private SaveBorrower $borrowers,
    ) {}

    /**
     * Lend money, to a borrower already on the list or to a new one.
     *
     * @param  array<string, mixed>  $data  borrower_id or new_borrower, description, amount, already_running, date, return_date, interest_type, interest_value, note, lines
     * @param  list<int>|null  $seenRepeats  the same lendings the owner was warned about. Null does not look for them.
     *
     * @throws BelowZeroException
     * @throws RequestAlreadySavedException
     */
    public function handle(string $requestId, array $data, bool $acceptBelowZero = false, ?array $seenRepeats = null): Lending
    {
        Gate::authorize('owner');

        return $this->operations->run($requestId, OperationType::Lending, function () use ($data, $acceptBelowZero, $seenRepeats): Lending {
            $clean = $this->validate($data);

            if ($seenRepeats !== null && $this->repeats($clean)->except($seenRepeats)->isNotEmpty()) {
                throw ValidationException::withMessages(['item' => __('loans.same_now')]);
            }

            $lending = new Lending(['created_by' => Auth::id()]);
            $this->posting->apply($clean['date'], $acceptBelowZero, fn () => $this->write($lending, $clean));
            $this->logger->record(LogAction::Created, $lending, 'log.document.created', $lending->logSummary(), [], $lending->logValues());

            return $lending;
        }, $data)->subject;
    }

    /**
     * Lendings already saved with the same borrower, amount and day. It can really happen twice, so this only warns.
     *
     * @param  array<string, mixed>  $clean  from validate()
     * @return Collection<int, Lending>
     */
    public function repeats(array $clean): Collection
    {
        return Lending::query()->standing()->with('creator')->where('borrower_id', $clean['borrower_id'])
            ->where('amount', $clean['amount'])->where('date', $clean['date']->toDateString())->orderBy('id')->get();
    }

    /**
     * @param  array<string, mixed>  $clean  from validate()
     *
     * @throws ValidationException when more came back already than would be lent
     */
    public function write(Lending $lending, array $clean): void
    {
        if ($clean['new_borrower'] !== null) {
            $clean['borrower_id'] = $this->borrowers->handle($clean['new_borrower'])->id;
        }

        $lending->fill(collect($clean)->except('lines', 'new_borrower')->all())->save();
        $lending->unsetRelation('borrower');
        $lending->setLines(PaymentPurpose::Payment, $clean['lines']);
        $this->ledger->sync($lending);

        if ($lending->wasRecentlyCreated) {
            return;
        }

        $collections = $lending->collections()->standing()->with(LendingCollection::entryRelations())->orderBy('date')->get();

        if ($collections->isNotEmpty() && $collections->first()->date->lessThan($lending->date)) {
            throw ValidationException::withMessages(['date' => __('loans.back_before', ['date' => $collections->first()->date->format('d/m/Y')])]);
        }

        if (Money::compare($this->calculator->sums([$lending->id])[$lending->id]['left'], '0') < 0) {
            throw ValidationException::withMessages(['amount' => __('loans.less_than_back', ['amount' => Money::format(Money::sum($collections->pluck('principal')))])]);
        }

        // The money back belongs to the same borrower, also in the books.
        $collections->each(fn ($collection) => $this->ledger->sync($collection));
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function validate(array $data, ?Lending $existing = null): array
    {
        $isNew = is_array($data['new_borrower'] ?? null);
        $typedReturn = Typed::text($data['return_date'] ?? null);
        $typedInterest = Typed::text($data['interest_value'] ?? null);
        $clean = [
            'borrower_id' => $isNew ? null : Choice::any(Borrower::query(), $data['borrower_id'] ?? null),
            'description' => BanglaText::normalize(Typed::text($data['description'] ?? null)) ?: null,
            'amount' => Money::parse(Typed::text($data['amount'] ?? null)),
            'already_running' => filter_var($data['already_running'] ?? false, FILTER_VALIDATE_BOOL),
            'date' => Day::parse(Typed::text($data['date'] ?? null)),
            'return_date' => $typedReturn === '' ? null : Day::parse($typedReturn),
            'interest_type' => LendingInterest::tryFrom(Typed::text($data['interest_type'] ?? null)),
            'note' => BanglaText::normalize(Typed::text($data['note'] ?? null)) ?: null,
        ];
        $hasInterest = $clean['interest_type'] !== null && $clean['interest_type'] !== LendingInterest::None;
        $value = $hasInterest ? Money::parse($typedInterest) : '0.00';
        $isPercent = $clean['interest_type'] === LendingInterest::Percent;

        $errors = array_filter([
            'borrower_id' => ! $isNew && $clean['borrower_id'] === null ? __('loans.choose_borrower') : null,
            'description' => mb_strlen((string) $clean['description']) > 200 ? __('money.note_too_long') : null,
            'amount' => $clean['amount'] === null ? __('money.wrong_amount') : null,
            'date' => Day::problem($clean['date']),
            'return_date' => match (true) {
                $typedReturn !== '' && $clean['return_date'] === null => __('money.wrong_date'),
                $clean['return_date'] !== null && $clean['date'] !== null && $clean['return_date']->lessThan($clean['date']) => __('loans.return_before'),
                default => null,
            },
            'interest_type' => $clean['interest_type'] === null ? __('money.choose_type') : null,
            'interest_value' => match (true) {
                $value === null => __('money.wrong_amount'),
                $isPercent && Money::compare($value, '100') > 0 => __('loans.percent_too_high'),
                default => null,
            },
            'note' => mb_strlen((string) $clean['note']) > 300 ? __('money.note_too_long') : null,
        ]);

        if ($isNew) {
            try {
                $new = $this->borrowers->validate($data['new_borrower']);
            } catch (ValidationException $exception) {
                $errors += collect($exception->errors())->mapWithKeys(fn (array $messages, string $field): array => ["new_borrower.{$field}" => $messages])->all();
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return [
            ...$clean,
            'new_borrower' => $new ?? null,
            'interest_value' => $value,
            'interest' => $isPercent ? Money::share($clean['amount'], $value, '100') : $value,
            'lines' => $clean['already_running'] ? [] : PaymentLines::parse($data['lines'] ?? null, $clean['amount'], 'lines', $existing?->paymentLines->pluck('money_account_id')->all() ?? []),
        ];
    }
}
