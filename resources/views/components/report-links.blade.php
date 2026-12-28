{{-- Print a report, or get it as an Excel file, with every row of the chosen days. --}}
@props(['report', 'from', 'to', 'account' => ''])
@php($address = ['report' => $report->value, ...($report->isAboutNow() ? [] : ['from' => $from, 'to' => $to]), ...($account === '' ? [] : ['account' => $account])])
<div class="flex flex-wrap gap-2">
    <x-button variant="plain" :href="route('print.reports', $address)"><x-icon name="print" class="size-4.5" />{{ __('common.print') }}</x-button>
    <x-button variant="plain" :href="route('export.reports', $address)"><x-icon name="list" class="size-4.5" />{{ __('reports.excel') }}</x-button>
</div>
