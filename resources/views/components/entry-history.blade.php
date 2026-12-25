{{-- Everything that was done to one entry, newest first. It can show costs, so it is for the owner only. --}}
@props(['entry'])
@can('owner')
    @php($logs = app(App\Services\ActivityHistory::class)->of($entry))
    @if ($logs->isNotEmpty())
        <x-card :title="__('filters.history')"><x-activity-rows :$logs :linked="false" /></x-card>
    @endif
@endcan
