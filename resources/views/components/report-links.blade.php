{{-- Print a report, or get it as an Excel file, with every row of the chosen days. --}}
@props(['report', 'from', 'to'])
@php($address = ['report' => $report->value, ...($report->isAboutNow() ? [] : ['from' => $from, 'to' => $to])])
<div class="flex flex-wrap gap-2">
    <x-button variant="plain" :href="route('print.reports', $address)">{{ __('common.print') }}</x-button>
    <x-button variant="plain" :href="route('export.reports', $address)">{{ __('reports.excel') }}</x-button>
</div>
