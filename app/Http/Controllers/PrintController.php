<?php

namespace App\Http\Controllers;

use App\Enums\LogAction;
use App\Enums\Report;
use App\Models\Account;
use App\Models\ActivityLog;
use App\Models\CngUnit;
use App\Models\Contract;
use App\Models\ContractAdjustment;
use App\Models\CustomerPayment;
use App\Models\Operation;
use App\Models\Part;
use App\Models\PartReturn;
use App\Models\PartSale;
use App\Services\ActivityLogger;
use App\Services\ContractCalculator;
use App\Services\KistiHistory;
use App\Services\PartSaleCalculator;
use App\Services\ReportFile;
use App\Services\ReportTables;
use App\Support\Day;
use App\Support\Digits;
use App\Support\ReportTable;
use App\Support\Typed;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Bills to print from the browser. They never show cost or profit.
 */
class PrintController extends Controller
{
    /** Ten A4 pages of stickers. */
    private const MOST_LABELS = 240;

    public function __construct(private ContractCalculator $calculator, private PartSaleCalculator $partSales, private ActivityLogger $logger, private KistiHistory $kisti) {}

    public function contract(Contract $contract): View
    {
        abort_if($contract->isCancelled(), 404);
        $contract->load(['customer', 'unit.brand', 'unit.cngModel', 'unit.color', 'installments', 'creator']);
        $this->logger->record(LogAction::Printed, $contract, 'log.document.printed', $contract->logSummary());

        return view('print.contract', [
            'contract' => $contract,
            'position' => $this->calculator->positions(new Collection([$contract]))[$contract->id],
            'correctedOn' => $this->correctedOn(collect([$contract])),
        ]);
    }

    public function partSale(PartSale $partSale): View
    {
        abort_if($partSale->isCancelled(), 404);
        $partSale->load(['customer', 'items.part.brand', 'items.part.unit', 'charges', 'creator']);
        $this->logger->record(LogAction::Printed, $partSale, 'log.document.printed', $partSale->logSummary());

        return view('print.part-sale', [
            'sale' => $partSale,
            'sums' => $this->partSales->sums([$partSale->id])[$partSale->id],
            'correctedOn' => $this->correctedOn(collect([$partSale])),
        ]);
    }

    public function partReturn(PartReturn $partReturn): View
    {
        abort_if($partReturn->isCancelled(), 404);
        $partReturn->load(['partSale.customer', 'items.part.brand', 'items.part.unit', 'creator']);
        $this->logger->record(LogAction::Printed, $partReturn, 'log.document.printed', $partReturn->logSummary());

        return view('print.part-return', ['return' => $partReturn, 'correctedOn' => $this->correctedOn(collect([$partReturn]))]);
    }

    public function partLabels(Part $part, Request $request): View
    {
        abort_if($part->code === null, 404);

        return $this->labels($request, $part->code, $part->fullName(), route('parts.stock.show', $part));
    }

    public function cngLabels(CngUnit $cngUnit, Request $request): View
    {
        return $this->labels($request, $cngUnit->code(), $cngUnit->name().', '.$cngUnit->chassis_no, route('cng.stock.show', $cngUnit));
    }

    /**
     * Barcode stickers. They have no price, because that changes while the sticker stays.
     */
    private function labels(Request $request, string $code, string $name, string $back): View
    {
        $copies = (int) Digits::western(Typed::text($request->query('copies')));

        return view('print.labels', ['code' => $code, 'name' => $name, 'back' => $back, 'copies' => max(1, min(self::MOST_LABELS, $copies))]);
    }

    /**
     * A report with every row, for the days in the address.
     */
    public function report(Report $report, Request $request, ReportTables $tables): View
    {
        [$table, $days] = $this->reportOf($report, $request, $tables);
        $isTooLong = $table->isTooLongToPrint();

        if (! $isTooLong) {
            $this->logger->record(LogAction::Printed, null, 'log.report.printed', ['name' => 'trans:'.$report->labelKey(), 'days' => $days]);
        }

        return view('print.report', ['report' => $report, 'days' => $days, 'table' => $table, 'isTooLong' => $isTooLong]);
    }

    /**
     * The same report as an Excel file.
     */
    public function exportReport(Report $report, Request $request, ReportTables $tables, ReportFile $file): BinaryFileResponse
    {
        [$table, $days] = $this->reportOf($report, $request, $tables);
        $path = $file->write($table, $report->label(), $days);
        $this->logger->record(LogAction::Exported, null, 'log.report.exported', ['name' => 'trans:'.$report->labelKey(), 'days' => $days]);

        return response()->download($path, $report->value.' '.str_replace('/', '-', $days).'.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])->deleteFileAfterSend();
    }

    /**
     * @return array{ReportTable, string} the report, and its days for a heading
     */
    private function reportOf(Report $report, Request $request, ReportTables $tables): array
    {
        $from = $report->isAboutNow() ? CarbonImmutable::today() : Day::parse((string) $request->string('from'));
        $to = $report->isAboutNow() ? $from : Day::parse((string) $request->string('to'));
        abort_if($from === null || $to === null || $from->greaterThan($to), 404);

        $account = $report === Report::Journal && $request->filled('account') ? Account::query()->find($request->integer('account')) ?? abort(404) : null;

        return [$tables->make($report, $from, $to, $account?->id), $report->days($from, $to).($account === null ? '' : ', '.$account->label())];
    }

    /**
     * One receipt for everything received in one tap.
     */
    public function receipt(Operation $operation): View
    {
        $payments = CustomerPayment::query()->standing()->where('operation_id', $operation->id)
            ->with(['contract.customer', 'contract.unit.brand', 'contract.unit.cngModel', 'contract.unit.color', 'partSale.customer', 'creator'])->orderBy('id')->get();
        abort_if($payments->isEmpty(), 404);
        $settlements = ContractAdjustment::query()->standing()->whereIn('settlement_id', $payments->pluck('settlement_id')->filter())->get();

        $contracts = new Collection($payments->pluck('contract')->filter()->unique('id')->values()->all());

        foreach ($payments as $payment) {
            $this->logger->record(LogAction::Printed, $payment, 'log.document.printed', [...$payment->logSummary(), 'name' => $payment->receipt_no]);
        }

        return view('print.receipt', [
            'payments' => $payments,
            'settlements' => $settlements->keyBy('settlement_id'),
            'positions' => $this->calculator->positions($contracts),
            'covered' => array_map(fn (array $history): array => $history['payments'], $this->kisti->of($contracts)),
            'saleSums' => $this->partSales->sums($payments->pluck('part_sale_id')->filter()->unique()->all()),
            'correctedOn' => $this->correctedOn($payments->toBase()->concat($settlements)),
        ]);
    }

    /**
     * The last day one of these was corrected.
     *
     * @param  SupportCollection<int, Model>  $documents
     */
    private function correctedOn(SupportCollection $documents): ?CarbonImmutable
    {
        $last = $documents->map(fn (Model $document): ?string => ActivityLog::query()->where('action', LogAction::Updated)
            ->where('subject_type', $document->getMorphClass())->where('subject_id', $document->getKey())->max('created_at'))->filter()->max();

        return $last === null ? null : CarbonImmutable::parse($last);
    }
}
