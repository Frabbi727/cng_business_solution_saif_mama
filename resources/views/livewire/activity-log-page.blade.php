@php
    $colours = ['created' => 'bg-act-buy', 'updated' => 'bg-act-receive', 'deleted' => 'bg-act-pay', 'login_failed' => 'bg-act-sell', 'access_refused' => 'bg-act-sell'];
@endphp
<div class="flex flex-col gap-4">
    <x-filter-bar :preset="$preset" :error="$dateError">
        <x-field name="userId" :label="__('filters.user')" :options="$users" wire:model.live="userId" />
        <x-field name="action" :label="__('filters.action')" :options="$actions" wire:model.live="action" />
        <x-field name="itemType" :label="__('filters.item')" :options="$itemTypes" wire:model.live="itemType" />
        <x-field name="search" type="search" :label="__('filters.search')" wire:model.live.debounce.300ms="search" />
    </x-filter-bar>
    <x-card>
        @if ($logs->isEmpty())
            <x-empty>{{ __('filters.no_rows') }}</x-empty>
        @else
            <p class="mb-2 text-sm text-mute">{{ __('filters.open_hint') }}</p>
            <ul class="divide-y divide-line">
                @foreach ($logs as $log)
                    <li wire:key="log-{{ $log->id }}">
                        <details class="group">
                            <summary class="grid min-h-14 list-none grid-cols-[1fr_auto] items-center gap-x-4 gap-y-1 py-2.5 hover:bg-page sm:grid-cols-[8.5rem_8rem_8rem_1fr_auto] [&::-webkit-details-marker]:hidden">
                                <time datetime="{{ $log->created_at->toIso8601String() }}" class="text-sm text-mute">{{ $log->created_at->format('d/m/Y H:i') }}</time>
                                <span class="order-last col-span-2 truncate text-sm sm:order-none sm:col-span-1 sm:text-base">{{ $log->user?->name ?? __('filters.nobody') }}</span>
                                <span><span class="rounded-md px-2 py-1 text-sm font-semibold text-white {{ $colours[$log->action->value] ?? 'bg-mute' }}">{{ $log->action->label() }}</span></span>
                                <span class="col-span-2 font-medium break-words sm:col-span-1">{{ $log->summary() }}</span>
                                <x-icon name="chevron" class="hidden size-4 transition-transform group-open:rotate-90 sm:block" />
                            </summary>
                            <div class="mb-3 flex flex-col gap-3 rounded-lg bg-page p-4">
                                @if ($log->changes() !== [])
                                    <table class="w-full table-fixed text-left">
                                        <thead class="text-sm text-mute">
                                            <tr><th class="w-1/3 pb-1 font-medium">{{ __('filters.field') }}</th><th class="pb-1 font-medium">{{ __('filters.old') }}</th><th class="pb-1 font-medium">{{ __('filters.new') }}</th></tr>
                                        </thead>
                                        <tbody>
                                            @foreach ($log->changes() as $change)
                                                <tr class="border-t border-line align-top"><th scope="row" class="py-1.5 pr-3 font-medium break-words">{{ $change['label'] }}</th><td class="py-1.5 pr-3 break-words">{{ $change['old'] }}</td><td class="py-1.5 break-words">{{ $change['new'] }}</td></tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                @endif
                                @if ($log->reason)
                                    <p><span class="text-mute">{{ __('filters.reason') }}:</span> {{ $log->reason }}</p>
                                @endif
                                <p class="text-sm break-words text-mute">{{ __('filters.device') }}: {{ collect([$log->ip_address, $log->user_agent])->filter()->join(', ') ?: __('common.none') }}</p>
                            </div>
                        </details>
                    </li>
                @endforeach
            </ul>
        @endif
        {{ $logs->links('components.pagination') }}
    </x-card>
</div>
