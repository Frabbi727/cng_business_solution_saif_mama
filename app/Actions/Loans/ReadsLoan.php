<?php

namespace App\Actions\Loans;

use App\Enums\LoanKind;
use App\Support\BanglaText;
use App\Support\Day;
use App\Support\Digits;
use App\Support\LoanSchedule;
use App\Support\Money;
use App\Support\Typed;
use Carbon\CarbonImmutable;

/**
 * Reads what was typed about a loan and its installments.
 */
trait ReadsLoan
{
    private const int MOST_INSTALLMENTS = 600;

    /**
     * @param  array<string, mixed>  $data  name, lender, kind, date, approved_amount, interest_rate, reference, end_date, note
     * @return array{array<string, mixed>, array<string, string>} the values, and what is wrong by field
     */
    private function readLoan(array $data): array
    {
        $text = fn (string $field): ?string => BanglaText::normalize(Typed::text($data[$field] ?? null)) ?: null;
        $kind = LoanKind::tryFrom(Typed::text($data['kind'] ?? null));
        $approved = Typed::text($data['approved_amount'] ?? null);
        $end = $kind === LoanKind::Cc ? Typed::text($data['end_date'] ?? null) : '';
        [$rate, $rateProblem] = $this->readRate($data);
        $clean = [
            'name' => $text('name'), 'lender' => $text('lender'), 'kind' => $kind, 'date' => Day::parse(Typed::text($data['date'] ?? null)),
            'approved_amount' => $approved === '' ? null : Money::parse($approved), 'interest_rate' => $rate,
            'reference' => $text('reference'), 'end_date' => $end === '' ? null : Day::parse($end), 'note' => $text('note'),
        ];

        return [$clean, array_filter([
            'name' => $this->nameProblem($clean['name']),
            'lender' => $this->nameProblem($clean['lender']),
            'kind' => $kind === null ? __('money.choose_type') : null,
            'date' => Day::problem($clean['date']),
            'approved_amount' => $approved !== '' && $clean['approved_amount'] === null ? __('money.wrong_amount') : null,
            'interest_rate' => $rateProblem,
            'reference' => mb_strlen((string) $clean['reference']) > 60 ? __('money.note_too_long') : null,
            'end_date' => match (true) {
                $end !== '' && $clean['end_date'] === null => __('money.wrong_date'),
                $clean['end_date'] !== null && $clean['date'] !== null && $clean['end_date']->lessThan($clean['date']) => __('loans.before_loan', ['date' => $clean['date']->format('d/m/Y')]),
                default => null,
            },
            'note' => mb_strlen((string) $clean['note']) > 300 ? __('money.note_too_long') : null,
        ])];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{?string, ?string} the rate, null when there is none, and what is wrong with it
     */
    private function readRate(array $data): array
    {
        $typed = Typed::text($data['interest_rate'] ?? null);
        $rate = $typed === '' ? '0.00' : Money::parseOrZero($typed);

        return match (true) {
            $rate === null || Money::compare($rate, '100') > 0 => [null, __('loans.wrong_rate')],
            default => [Money::isZero($rate) ? null : $rate, null],
        };
    }

    /**
     * @param  array<string, mixed>  $data  installments, installment_amount, every_months, first_due_date
     * @return array{?array<string, mixed>, array<string, string>} the plan, null when nothing was typed, and what is wrong by field
     */
    private function readPlan(array $data, ?string $principal, ?string $rate, ?CarbonImmutable $startsOn): array
    {
        $typed = array_map(fn (string $field): string => Typed::text($data[$field] ?? null), ['installments', 'installment_amount', 'first_due_date', 'every_months']);

        if (array_filter(array_slice($typed, 0, 3), fn (string $text): bool => $text !== '') === []) {
            return [null, []];
        }

        $count = preg_match('/^\d{1,3}$/D', Digits::western($typed[0])) === 1 ? (int) Digits::western($typed[0]) : 0;
        $count = $count <= self::MOST_INSTALLMENTS ? $count : 0;
        $amount = Money::parse($typed[1]);
        $first = Day::parse($typed[2]);
        // With one installment there is nothing in between.
        $every = $count === 1 ? 1 : (int) $typed[3];
        $errors = array_filter([
            'installments' => $count === 0 ? __('loans.wrong_installments', ['most' => self::MOST_INSTALLMENTS]) : null,
            'installment_amount' => $amount === null && ($count !== 1 || $typed[1] !== '') ? __('money.wrong_amount') : null,
            'every_months' => in_array($every, LoanSchedule::EVERY, true) ? null : __('money.choose_type'),
            'first_due_date' => match (true) {
                $first === null => __('money.wrong_date'),
                $startsOn !== null && $first->lessThan($startsOn) => __('loans.due_too_early', ['date' => $startsOn->format('d/m/Y')]),
                default => null,
            },
        ]);

        if ($errors !== [] || $principal === null || $startsOn === null) {
            return [null, $errors];
        }

        if (LoanSchedule::build($principal, $count, $amount, $every, $first, $rate, $startsOn) === []) {
            return [null, ['installment_amount' => __('loans.installments_too_small', ['amount' => Money::format($principal)])]];
        }

        return [[
            'starts_on' => $startsOn, 'principal' => $principal, 'interest_rate' => $rate, 'installments' => $count,
            'installment_amount' => $amount, 'every_months' => $every, 'first_due_date' => $first,
        ], []];
    }

    private function nameProblem(?string $name): ?string
    {
        return match (true) {
            $name === null => __('loans.write_this'),
            mb_strlen($name) > 80 => __('money.note_too_long'),
            default => null,
        };
    }
}
