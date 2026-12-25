<?php

use App\Actions\Cng\ReturnCng;
use App\Actions\Cng\SettleContract;
use App\Actions\Expenses\CorrectExpense;
use App\Actions\Money\CorrectMoneyEntry;
use App\Enums\AccountCode;
use App\Enums\LogAction;
use App\Enums\Report;
use App\Livewire\Reports\ReportPage;
use App\Models\Account;
use App\Models\ActivityLog;
use App\Models\Customer;
use App\Models\JournalLine;
use App\Models\MoneyAccount;
use App\Models\Part;
use App\Models\Supplier;
use App\Models\User;
use App\Services\ReportService;
use App\Services\ReportTables;
use App\Support\Money;
use App\Support\ReportTable;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-20 11:00', 'Asia/Dhaka'));
    $this->actingAs(User::factory()->owner()->create());
    recordMoney('owner_in', '1000000', ['date' => '2026-11-01']);
    $this->table = fn (Report $report, string $from = '2026-12-01', string $to = '2026-12-31'): ReportTable => app(ReportTables::class)->make($report, CarbonImmutable::parse($from), CarbonImmutable::parse($to));
    $this->rows = fn (Report $report, string ...$days): array => iterator_to_array(($this->table)($report, ...$days)->all(), false);
});

it('shows for each money account what it had, got, gave and has', function () {
    recordMoney('owner_out', '1000', ['date' => '2026-12-05']);
    recordMoney('other_income', '300', ['date' => '2026-12-06']);
    $table = ($this->table)(Report::Cash);
    expect(collect($table->rows[0])->only(['opening', 'in', 'out', 'closing'])->all())->toBe(['opening' => '1000000.00', 'in' => '300.00', 'out' => '1000.00', 'closing' => '999300.00'])
        ->and($table->totals['closing'])->toBe(MoneyAccount::sole()->balance());
});

it('lists every customer with baki, and what is overdue since when', function () {
    $contract = sellCng(buyCng([cngRow()], ['date' => '2026-12-01'])->units->sole(), ['date' => '2026-12-01', 'first_due_date' => '2026-12-10']);
    $part = Part::factory()->create();
    buyParts([partRow($part, '10', '5000')]);
    $other = Customer::factory()->create(['name' => 'Parts Buyer']);
    sellParts([saleRow($part, '1', '650')], ['customer_id' => (string) $other->id, 'paid_now' => '150']);
    Customer::factory()->create(['name' => 'Owes Nothing']);

    $rows = collect(($this->rows)(Report::Baki));
    expect($rows->pluck('name')->all())->toBe([$contract->customer->name, 'Parts Buyer'])
        ->and($rows[0]['overdue'])->toBe($contract->installments->first()->amount)->and($rows[0]['since'])->toBe('2026-12-10')
        ->and($rows[1]['baki'])->toBe('500.00')->and($rows[1]['overdue'])->toBe('0.00')
        ->and(($this->table)(Report::Baki)->totals['baki'])->toBe(balanceOf(AccountCode::CustomerBaki));
});

it('lists what the shop owes: suppliers and unpaid bills', function () {
    buyParts([partRow(Part::factory()->create(), '10', '5000')], ['supplier_id' => (string) Supplier::factory()->create(['name' => 'Rahim Traders'])->id, 'paid_now' => '2000']);
    recordExpense('4000', ['pay' => 'none']);
    expect(array_column(($this->rows)(Report::Dena), 'amount', 'name'))->toBe(['Rahim Traders' => '3000.00', 'দোকান ভাড়া' => '4000.00'])
        ->and(($this->table)(Report::Dena)->totals['amount'])->toBe('7000.00');
});

it('lists the CNGs and the parts in stock with what they are worth', function () {
    $units = oldPurchase([cngRow(['price' => '400000']), cngRow(['price' => '300000'])])->units;
    sellCng($units[0]);
    $part = Part::factory()->create(['min_stock' => '20']);
    buyParts([partRow($part, '10', '5000')]);
    Part::factory()->create(['is_active' => false]);

    expect(($this->rows)(Report::CngStock))->toHaveCount(1)->and(($this->table)(Report::CngStock)->totals['cost'])->toBe('300000.00')->toBe(balanceOf(AccountCode::CngStock))
        ->and(($this->rows)(Report::PartsStock))->toHaveCount(1)->and(($this->table)(Report::PartsStock)->totals['value'])->toBe('5000.00')->toBe(balanceOf(AccountCode::PartsStock))
        ->and(($this->rows)(Report::PartsStock)[0])->toMatchArray(['qty' => '10.000', 'average' => '500.00', 'low' => __('parts.low')]);
});

it('adds up expenses by name and what they were for', function () {
    recordExpense('100');
    recordExpense('200', ['division' => 'cng']);
    recordExpense('50', ['division' => 'cng']);
    recordExpense('999', ['period' => '2026-11']);
    expect(($this->rows)(Report::Expenses))->toHaveCount(1)
        ->and(collect(($this->rows)(Report::Expenses)[0])->only(['cng', 'parts', 'common', 'total'])->all())->toBe(['cng' => '250.00', 'parts' => '0.00', 'common' => '100.00', 'total' => '350.00']);
});

it('shows the profit of each CNG, the same as the books', function () {
    $units = oldPurchase([cngRow(['price' => '450000']), cngRow(['price' => '450000'])])->units;
    $settled = sellCng($units[0]);
    receiveKisti($settled, '27500');
    changeContract(SettleContract::class, $settled, ['received' => '272500']);
    $returned = sellCng($units[1], ['customer_id' => (string) Customer::factory()->create()->id]);
    changeContract(ReturnCng::class, $returned, ['agreed_value' => '300000', 'refund' => '0']);

    $rows = collect(($this->rows)(Report::CngProfit))->keyBy('contract');
    expect($rows)->toHaveCount(2)->and($rows[$settled->contract_no]['interest'])->not->toBe('0.00')->and($rows[$settled->contract_no]['loss'])->toBe('-2500.00')
        ->and(($this->table)(Report::CngProfit)->totals['profit'])->toBe(app(ReportService::class)->profit(CarbonImmutable::parse('2026-12-01'), CarbonImmutable::parse('2026-12-31'))['cng']['total'])
        ->and(($this->rows)(Report::CngProfit, '2026-11-01', '2026-11-30'))->toBe([]);
});

it('gives the accountant books that balance', function () {
    sellCng(buyCng([cngRow()], ['paid_now' => '100000'])->units->sole());
    recordExpense('4000', ['pay' => 'none']);
    recordMoney('owner_out', '1000', ['date' => '2026-12-05']);
    $trial = ($this->table)(Report::TrialBalance);
    $sheet = collect(($this->rows)(Report::BalanceSheet));
    $of = fn (string $section): string => Money::sum($sheet->where('section', __("reports.{$section}"))->pluck('amount'));
    $journal = ($this->table)(Report::Journal, '2026-11-01');

    expect($trial->totals['closing_debit'])->toBe($trial->totals['closing_credit'])->not->toBe('0.00')
        ->and($of('assets'))->toBe(Money::add($of('liabilities'), $of('owner_part')))->not->toBe('0.00')
        ->and($journal->totals['debit'])->toBe($journal->totals['credit'])->and(Money::sum(array_column(iterator_to_array($journal->all(), false), 'debit')))->toBe($journal->totals['debit'])
        ->and(($this->table)(Report::TrialBalance, '2026-10-01', '2026-10-31')->rows)->toBe([]);
});

it('opens each report, on the screen and to print, for the owner only', function (Report $report) {
    recordExpense('4000', ['pay' => 'none']);
    $print = route('print.reports', ['report' => $report->value, 'from' => '2026-12-01', 'to' => '2026-12-31']);
    $this->get(route('reports.'.$report->value))->assertOk()->assertSee(route('print.reports', ['report' => $report->value]))->assertDontSee('reports.column');
    $this->get($print)->assertOk()->assertSee($report->label())->assertDontSee('reports.column');
    $this->actingAs(User::factory()->create());
    $this->get(route('reports.'.$report->value))->assertForbidden();
    $this->get($print)->assertForbidden();
})->with(Report::cases());

it('shows 25 rows a page, but totals and print have them all', function () {
    foreach (range(1, 30) as $number) {
        buyParts([partRow(Part::factory()->create(['name' => sprintf('Item %02d', $number)]), '1', '100')]);
    }

    Livewire::withQueryParams([])->test(ReportPage::class, ['report' => Report::PartsStock])->assertSee('Item 25')->assertDontSee('Item 26')->assertSee('৳3,000')->call('gotoPage', 2)->assertSee('Item 26');
    $this->get(route('print.reports', ['report' => 'parts-stock']))->assertSee('Item 01')->assertSee('Item 30')->assertSee('৳3,000');
});

it('refuses wrong dates and reports that do not exist', function () {
    $this->get(route('print.reports', ['report' => 'cash', 'from' => '2026-12-20', 'to' => '2026-12-01']))->assertNotFound();
    $this->get(route('print.reports', ['report' => 'cash', 'from' => 'x', 'to' => 'y']))->assertNotFound();
    $this->get('/print/reports/nothing')->assertNotFound();
});

it('stays balanced and agrees with the books after random work and corrections', function (int $seed) {
    $random = randomizer($seed);
    $pick = fn (array $from): mixed => $from[$random->getInt(0, count($from) - 1)];
    $part = Part::factory()->create();
    buyParts([partRow($part, '500', '250000')], ['date' => '2026-11-01', 'paid_now' => '100000']);
    $done = [];

    foreach (range(1, 25) as $step) {
        $amount = (string) $random->getInt(100, 5000);
        match ($pick(['expense', 'income', 'sale', 'owner', 'delete', 'cng'])) {
            'expense' => $done[] = recordExpense($amount, ['division' => $pick(['cng', 'parts', 'common']), 'pay' => $pick(['all', 'none'])]),
            'income' => recordMoney('other_income', $amount, ['date' => '2026-12-10']),
            'sale' => sellParts([saleRow($part, (string) $random->getInt(1, 5), '650')], ['customer_id' => (string) Customer::factory()->create()->id, 'paid_now' => '100']),
            'owner' => recordMoney('owner_out', $amount, ['date' => '2026-12-12']),
            'delete' => $done === [] ? null : correctDocument(CorrectExpense::class, array_pop($done), null),
            'cng' => receiveKisti(sellCng(buyCng([cngRow()])->units->sole(), ['customer_id' => (string) Customer::factory()->create()->id]), $amount),
        };
    }

    $sheet = collect(($this->rows)(Report::BalanceSheet));
    $of = fn (string $section): string => Money::sum($sheet->where('section', __("reports.{$section}"))->pluck('amount'));
    $trial = ($this->table)(Report::TrialBalance)->totals;
    $profit = app(ReportService::class)->profit(CarbonImmutable::parse('2026-12-01'), CarbonImmutable::parse('2026-12-31'));
    expect($of('assets'))->toBe(Money::add($of('liabilities'), $of('owner_part')))->and($trial['closing_debit'])->toBe($trial['closing_credit'])->and($trial['opening_debit'])->toBe($trial['opening_credit'])->and($trial['period_debit'])->toBe($trial['period_credit'])
        ->and(($this->table)(Report::Baki)->totals['baki'])->toBe(balanceOf(AccountCode::CustomerBaki))
        ->and(Money::sub(($this->table)(Report::CngProfit)->totals['profit'], ($this->table)(Report::Expenses)->totals['cng']))->toBe($profit['cng']['total'])
        ->and(($this->table)(Report::Profit)->totals['amount'])->toBe(Money::sum(app(ReportService::class)->profitByMonth(CarbonImmutable::parse('2026-12-01'), CarbonImmutable::parse('2026-12-31'))));
})->with([1, 2, 3]);

it('writes in the activity log who printed which report', function () {
    $this->get(route('print.reports', ['report' => 'cash', 'from' => '2026-12-01', 'to' => '2026-12-20']))->assertOk();
    $log = ActivityLog::query()->where('action', LogAction::Printed)->sole();
    expect($log->summary())->toBe(__('log.report.printed', ['name' => Report::Cash->label(), 'days' => '01/12/2026 - 20/12/2026']));
    $this->get(route('activity'))->assertOk()->assertSee($log->summary());
});

it('says what a date or number under a name is', function () {
    sellCng(buyCng([cngRow()], ['date' => '2026-12-01'])->units->sole(), ['date' => '2026-12-01', 'first_due_date' => '2026-12-10']);
    Livewire::test(ReportPage::class, ['report' => Report::Baki])->assertSee(__('reports.column.since').' 10/12/2026');
    Livewire::test(ReportPage::class, ['report' => Report::CngProfit])->assertSee(__('reports.column.chassis').' ');
});

it('asks for fewer days instead of printing more rows than a page can hold', function () {
    postTestEntry('1', Account::fixed(AccountCode::OwnerDrawings), date: '2026-10-05');
    $line = JournalLine::query()->orderByDesc('id')->first();
    DB::transaction(function () use ($line) {
        DB::insert("insert into journal_lines (journal_entry_id, account_id, debit, credit, division) select ?, ?, (n % 2), 1 - (n % 2), 'common' from generate_series(1, ?) n", [$line->journal_entry_id, $line->account_id, ReportTable::MOST_PRINTED]);
    });
    $url = fn (string $to): string => route('print.reports', ['report' => 'journal', 'from' => '2026-10-01', 'to' => $to]);
    $this->get($url('2026-10-31'))->assertOk()->assertSee(__('reports.too_long', ['most' => number_format(ReportTable::MOST_PRINTED)]))->assertDontSee('<table', false);
    $this->get($url('2026-10-04'))->assertOk()->assertSee('<table', false);
});

it('does not write in the log that a report was printed when it was too long', function () {
    postTestEntry('1', Account::fixed(AccountCode::OwnerDrawings), date: '2026-10-05');
    $line = JournalLine::query()->orderByDesc('id')->first();
    DB::transaction(function () use ($line) {
        DB::insert("insert into journal_lines (journal_entry_id, account_id, debit, credit, division) select ?, ?, (n % 2), 1 - (n % 2), 'common' from generate_series(1, ?) n", [$line->journal_entry_id, $line->account_id, ReportTable::MOST_PRINTED]);
    });
    $this->get(route('print.reports', ['report' => 'journal', 'from' => '2026-10-01', 'to' => '2026-10-31']))->assertOk();
    expect(ActivityLog::query()->where('action', LogAction::Printed)->count())->toBe(0);
});

it('heads a report that counts everything up to a day with that day only', function () {
    $report = 'balance-sheet';
    $this->get(route('print.reports', ['report' => $report, 'from' => '2026-12-01', 'to' => '2026-12-20']))->assertOk()->assertDontSee('01/12/2026')->assertSee('20/12/2026');
    expect(ActivityLog::query()->where('action', LogAction::Printed)->sole()->summary_data['days'])->toBe('20/12/2026');
});

it('shows what each account had before the days, what happened on them, and what it has after', function () {
    recordMoney('owner_out', '1000', ['date' => '2026-12-01']);
    recordMoney('other_income', '300', ['date' => '2026-12-15']);
    recordMoney('owner_out', '50', ['date' => '2026-12-16']);
    $table = ($this->table)(Report::TrialBalance, '2026-12-01', '2026-12-15');
    $of = fn (AccountCode $code): array => array_values(collect(collect($table->rows)->firstWhere('code', $code->value))->only(['opening_debit', 'opening_credit', 'period_debit', 'period_credit', 'closing_debit', 'closing_credit'])->all());

    expect($of(AccountCode::OwnerCapital))->toBe([null, '1000000.00', null, null, null, '1000000.00'])
        ->and($of(AccountCode::OwnerDrawings))->toBe([null, null, '1000.00', null, '1000.00', null])
        ->and($of(AccountCode::OtherIncome))->toBe([null, null, null, '300.00', null, '300.00'])
        ->and(collect($table->rows)->firstWhere('code', '1000'))->toMatchArray(['opening_debit' => '1000000.00', 'period_debit' => '300.00', 'period_credit' => '1000.00', 'closing_debit' => '999300.00', 'closing_credit' => null])
        ->and($table->totals)->toBe(['opening_debit' => '1000000.00', 'opening_credit' => '1000000.00', 'period_debit' => '1300.00', 'period_credit' => '1300.00', 'closing_debit' => '1000300.00', 'closing_credit' => '1000300.00'])
        ->and(array_slice(array_keys($table->columns), 0, 2))->toBe(['code', 'name']);
});

it('has the same turnover as the journal after a correction, and keeps the old days as they were', function () {
    $before = ($this->table)(Report::TrialBalance, '2026-11-01', '2026-11-30')->totals;
    $entry = recordMoney('owner_out', '1000', ['date' => '2026-12-05']);
    correctDocument(CorrectMoneyEntry::class, $entry, ['date' => '2026-12-05', 'money_account_id' => $entry->money_account_id, 'to_money_account_id' => '', 'amount' => '700', 'fee' => '', 'note' => '']);
    $trial = ($this->table)(Report::TrialBalance);
    $journal = ($this->table)(Report::Journal);

    expect($trial->totals['period_debit'])->toBe($journal->totals['debit'])->toBe('2700.00')
        ->and($trial->totals['closing_debit'])->toBe('1000000.00')
        ->and(collect($trial->rows)->firstWhere('code', AccountCode::OwnerDrawings->value))->toMatchArray(['period_debit' => '1700.00', 'period_credit' => '1000.00', 'closing_debit' => '700.00', 'closing_credit' => null])
        ->and(($this->table)(Report::TrialBalance, '2026-11-01', '2026-11-30')->totals)->toBe($before);
});

it('shows a report as a table with its totals under it', function () {
    Livewire::test(ReportPage::class, ['report' => Report::TrialBalance])->assertSeeHtml('<table')->assertSeeHtml('<tfoot')->assertSee(__('reports.column.opening_debit'))->assertSee(__('reports.trial_matches'));
});

it('groups the balance sheet under headings with their own totals', function () {
    recordMoney('owner_in', '50000');
    recordMoney('owner_out', '2000');

    $html = Livewire::test(ReportPage::class, ['report' => Report::BalanceSheet])->html();

    expect(substr_count($html, 'data-group'))->toBe(2)
        ->and(strip_tags(Str::between($html, 'data-group', '</tr>')))->toContain(__('reports.assets'))->toContain('৳10,48,000');
});

it('names the date and entry of a journal entry once, above its lines', function () {
    recordMoney('owner_in', '50000');

    $html = Livewire::test(ReportPage::class, ['report' => Report::Journal])
        ->assertSeeInOrder([__('reports.column.date'), __('reports.column.entry'), __('reports.column.name'), __('reports.column.debit')])->html();

    expect(substr_count($html, 'data-repeats'))->toBe(1);
});
