<?php

use App\Enums\LoanEntryType;
use App\Enums\LogAction;
use App\Enums\Report;
use App\Models\ActivityLog;
use App\Models\Borrower;
use App\Models\Part;
use App\Models\Supplier;
use App\Models\User;
use App\Services\ReportTables;
use App\Support\Money;
use Carbon\CarbonImmutable;
use OpenSpout\Reader\XLSX\Reader;

/**
 * Download a report and read the file back.
 *
 * @return list<list<mixed>>
 */
function exportedRows(Report $report, string $from = '2026-12-01', string $to = '2026-12-20'): array
{
    $response = test()->get(route('export.reports', ['report' => $report->value, 'from' => $from, 'to' => $to]))->assertOk()->assertDownload();
    $reader = new Reader;
    $reader->open($response->getFile()->getPathname());
    $rows = [];

    foreach ($reader->getSheetIterator() as $sheet) {
        foreach ($sheet->getRowIterator() as $row) {
            $rows[] = $row->toArray();
        }
    }

    $reader->close();

    return $rows;
}

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-20 11:00', 'Asia/Dhaka'));
    $this->actingAs(User::factory()->owner()->create());
    recordMoney('owner_in', '1000000', ['date' => '2026-11-01']);
});

it('has the same rows and totals as the report', function (Report $report) {
    $unit = oldPurchase([cngRow(), cngRow()], ['paid_now' => '100000'])->units->first();
    sellCng($unit);
    buyParts([partRow(Part::factory()->create(), '10.5', '5000')]);
    recordExpense('4000.75', ['pay' => 'none']);
    loanEntry(LoanEntryType::Repaid, addLoan('5000'), '600', ['principal' => '500', 'interest' => '100']);
    receiveLending(lendMoney(Borrower::factory()->create(), '1000'), '300', '250', '50');

    $table = app(ReportTables::class)->make($report, CarbonImmutable::parse('2026-12-01'), CarbonImmutable::parse('2026-12-20'));
    $rows = exportedRows($report);
    $labels = array_column($table->columns, 'label');
    $header = array_search($labels, $rows, true);
    expect($header)->not->toBeFalse()->and($rows[0][0])->toBe($report->label());

    $data = array_slice($rows, $header + 1);
    $expected = iterator_to_array($table->all(), false);
    expect($expected)->not->toBe([])->and($data)->toHaveCount(count($expected) + ($table->totals === [] ? 0 : 1));

    foreach (array_keys($table->columns) as $index => $column) {
        if ($table->columns[$column]['type'] === 'money') {
            foreach ($expected as $number => $row) {
                expect(Money::add((string) ($data[$number][$index] ?? '') ?: '0', '0'))->toBe(Money::add($row[$column] ?? '0', '0'));
            }

            if (isset($table->totals[$column])) {
                expect(Money::add((string) end($data)[$index], '0'))->toBe(Money::add($table->totals[$column], '0'));
            }
        }
    }
})->with(Report::cases());

it('has every row, not only one page', function () {
    foreach (range(1, 30) as $number) {
        buyParts([partRow(Part::factory()->create(['name' => sprintf('Item %02d', $number)]), '1', '100')]);
    }

    expect(collect(exportedRows(Report::PartsStock))->flatten()->filter(fn (mixed $value): bool => is_string($value) && str_contains($value, 'Item '))->count())->toBe(30);
});

it('writes numbers as numbers, dates as dates, and a name that looks like a formula as text', function () {
    $supplier = Supplier::factory()->create(['name' => '=1+1']);
    buyParts([partRow(Part::factory()->create(), '10', '5000')], ['supplier_id' => (string) $supplier->id, 'paid_now' => '2000']);
    $row = collect(exportedRows(Report::Dena))->firstWhere(0, '=1+1');
    expect($row)->not->toBeNull()->and($row[2])->toEqual(3000)->not->toBeString();

    buyCng([cngRow()], ['date' => '2026-12-05']);
    expect(collect(exportedRows(Report::CngStock))->flatten()->contains(fn (mixed $value): bool => $value instanceof DateTimeInterface && $value->format('Y-m-d') === '2026-12-05'))->toBeTrue();
});

it('writes in the activity log who exported which report', function () {
    exportedRows(Report::Cash);
    $log = ActivityLog::query()->where('action', LogAction::Exported)->sole();
    expect($log->summary())->toBe(__('log.report.exported', ['name' => Report::Cash->label(), 'days' => '01/12/2026 - 20/12/2026']));
});

it('is only for the owner, and refuses wrong dates', function () {
    $url = fn (array $data): string => route('export.reports', ['report' => 'cash', ...$data]);
    $this->get($url(['from' => '2026-12-20', 'to' => '2026-12-01']))->assertNotFound();
    $this->get(route('reports.cash'))->assertSee(route('export.reports', ['report' => 'cash']));
    $this->actingAs(User::factory()->create());
    $this->get($url(['from' => '2026-12-01', 'to' => '2026-12-20']))->assertForbidden();
});
