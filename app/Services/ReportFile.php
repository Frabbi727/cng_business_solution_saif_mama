<?php

namespace App\Services;

use App\Support\ReportTable;
use Carbon\CarbonImmutable;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Writer;

/**
 * Writes a report with every row to an Excel file.
 */
class ReportFile
{
    private const array FORMATS = ['text' => '@', 'date' => 'dd/mm/yyyy', 'money' => '#,##0.00', 'quantity' => '#,##0.###'];

    /**
     * @return string where the file is. The caller deletes it.
     */
    public function write(ReportTable $table, string $heading, string $days): string
    {
        $path = tempnam(sys_get_temp_dir(), 'report');
        $options = new Options(SHOULD_USE_INLINE_STRINGS: true);
        $options->setColumnWidthForRange(18, 1, count($table->columns));
        $bold = (new Style)->withFontBold(true);
        $writer = new Writer($options);
        $writer->openToFile($path);

        foreach (array_filter([$heading, $days, $table->hint]) as $line) {
            $writer->addRow($this->texts([$line], $line === $heading ? $bold : null));
        }

        $writer->addRow($this->texts(array_column($table->columns, 'label'), $bold));
        $styles = array_map(fn (string $format): Style => (new Style)->withFormat($format), self::FORMATS);

        foreach ($table->all() as $row) {
            $writer->addRow($this->row($table, $row, $styles));
        }

        if ($table->totals !== []) {
            $writer->addRow($this->row($table, [array_key_first($table->columns) => __('parts.total'), ...$table->totals], array_map(fn (Style $style): Style => $style->withFontBold(true), $styles)));
        }

        $writer->close();

        return $path;
    }

    /**
     * @param  list<string>  $texts
     */
    private function texts(array $texts, ?Style $style): Row
    {
        return new Row(array_map(fn (string $text): Cell => new Cell\StringCell($text, $style), $texts));
    }

    /**
     * @param  array<string, ?string>  $row
     * @param  array<string, Style>  $styles  by column type
     */
    private function row(ReportTable $table, array $row, array $styles): Row
    {
        $cells = [];

        foreach ($table->columns as $column => ['type' => $type]) {
            $cells[] = $this->cell($row[$column] ?? null, $type, $styles[$type]);
        }

        return new Row($cells);
    }

    /**
     * Text is always written as text, so a name starting with = never runs as a formula.
     * Excel keeps numbers as floats itself. Nothing is calculated here, the amount is only handed over.
     */
    private function cell(?string $value, string $type, Style $style): Cell
    {
        return match (true) {
            $value === null || $value === '' => new Cell\EmptyCell(null, $style),
            $type === 'date' => new Cell\DateTimeCell(CarbonImmutable::parse($value), $style),
            $type === 'text' => new Cell\StringCell($value, $style),
            default => new Cell\NumericCell((float) $value, $style),
        };
    }
}
