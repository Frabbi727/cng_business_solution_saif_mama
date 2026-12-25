{{-- Print a report with every row of the chosen days. --}}
@props(['report', 'from', 'to'])
<x-button variant="plain" :href="route('print.reports', ['report' => $report->value, ...($report->isAboutNow() ? [] : ['from' => $from, 'to' => $to])])">{{ __('common.print') }}</x-button>
