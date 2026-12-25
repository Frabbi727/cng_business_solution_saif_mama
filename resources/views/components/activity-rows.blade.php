{{-- Rows of the activity log. Press one to see what changed, which accounts moved and why. For the owner only. --}}
@props(['logs', 'linked' => true])
@php
    $history = app(App\Services\ActivityHistory::class);
    $rows = collect($logs instanceof Illuminate\Contracts\Pagination\Paginator ? $logs->items() : $logs);
    $rows = Illuminate\Database\Eloquent\Collection::make($rows);
    [$effects, $later, $links] = [$history->effects($rows), $history->later($rows), $linked ? $history->links($rows) : []];
    $tones = ['created' => 'good', 'updated' => 'warn', 'deleted' => 'bad', 'login_failed' => 'bad', 'access_refused' => 'bad'];
    $columns = 'sm:grid-cols-[8.5rem_8rem_8rem_1fr_1rem]';
@endphp
<div aria-hidden="true" title="{{ __('filters.open_hint') }}" class="hidden gap-x-4 border-b border-line bg-page px-4 py-2 text-sm font-medium text-mute sm:grid {{ $columns }}"><span>{{ __('money.date') }}</span><span>{{ __('filters.user') }}</span><span>{{ __('filters.action') }}</span><span>{{ __('common.entry') }}</span></div>
<ul class="divide-y divide-line">
    @foreach ($rows as $log)
        @php([$changes, $hasOld, $hasNew] = [$log->changes(), $log->old_values !== [], $log->new_values !== []])
        <li wire:key="log-{{ $log->id }}">
            <details class="group">
                <summary class="grid min-h-14 list-none grid-cols-[1fr_auto] items-center gap-x-4 gap-y-1 px-4 py-2.5 hover:bg-page {{ $columns }} [&::-webkit-details-marker]:hidden">
                    <time datetime="{{ $log->created_at->toIso8601String() }}" class="text-sm text-mute">{{ $log->created_at->format('d/m/Y H:i') }}</time>
                    <span class="order-last col-span-2 truncate text-sm sm:order-none sm:col-span-1 sm:text-base">{{ $log->user?->name ?? __('filters.nobody') }}</span>
                    <span><x-badge :tone="$tones[$log->action->value] ?? 'quiet'">{{ $log->action->label() }}</x-badge></span>
                    <span class="col-span-2 font-medium break-words sm:col-span-1">{{ $log->summary() }}
                        @isset ($later[$log->id])<span @class(['block text-sm', 'text-act-pay' => $later[$log->id] === App\Enums\LogAction::Deleted, 'text-mute' => $later[$log->id] !== App\Enums\LogAction::Deleted])>{{ $later[$log->id] === App\Enums\LogAction::Deleted ? __('filters.later_deleted') : __('filters.later_updated') }}</span>@endisset
                    </span>
                    <x-icon name="chevron" class="hidden size-4 transition-transform group-open:rotate-90 sm:block" />
                </summary>
                <div class="flex flex-col gap-4 border-t border-line bg-page p-4">
                    @if ($log->reason && $log->reason !== ($log->new_values['note'] ?? null))
                        <p class="break-words"><span class="text-mute">{{ __('filters.reason') }}:</span> {{ $log->reason }}</p>
                    @endif
                    @if ($changes !== [])
                        <table class="w-full table-fixed text-left">
                            <thead class="text-sm text-mute">
                                <tr>
                                    <th scope="col" class="w-1/3 pb-1 font-medium">{{ __('filters.field') }}</th>
                                    @if ($hasOld)<th scope="col" class="pb-1 font-medium">{{ __('filters.old') }}</th>@endif
                                    @if ($hasNew)<th scope="col" class="pb-1 font-medium">{{ __($hasOld ? 'filters.new' : 'filters.value') }}</th>@endif
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($changes as $change)
                                    <tr class="border-t border-line align-top">
                                        <th scope="row" class="py-1.5 pr-3 font-medium break-words">{{ $change['label'] }}</th>
                                        @if ($hasOld)<td class="py-1.5 pr-3 break-words">{{ $change['old'] }}</td>@endif
                                        @if ($hasNew)<td class="py-1.5 break-words">{{ $change['new'] }}</td>@endif
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    @endif
                    @if (($effects[$log->id] ?? []) !== [])
                        <table class="w-full text-left">
                            <thead class="text-sm text-mute">
                                <tr><th scope="col" class="pb-1 font-medium">{{ __('filters.accounts_moved') }}</th><th scope="col" class="pb-1 pl-3 text-right font-medium">{{ __('reports.column.debit') }}</th><th scope="col" class="pb-1 pl-3 text-right font-medium">{{ __('reports.column.credit') }}</th></tr>
                            </thead>
                            <tbody>
                                @foreach ($effects[$log->id] as $moved)
                                    <tr class="border-t border-line align-top">
                                        <th scope="row" class="py-1.5 font-medium break-words"><span class="mr-2 font-normal text-mute tabular-nums">{{ $moved['code'] }}</span>{{ $moved['name'] }}</th>
                                        @foreach (['debit', 'credit'] as $side)
                                            <td class="py-1.5 pl-3 text-right whitespace-nowrap tabular-nums">{{ App\Support\Money::isZero($moved[$side]) ? '' : App\Support\Money::format($moved[$side]) }}</td>
                                        @endforeach
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    @elseif ($log->operation_id !== null)
                        <p class="text-mute">{{ __('filters.no_accounts_moved') }}</p>
                    @endif
                    <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
                        <p class="min-w-0 text-sm break-words text-mute">{{ __('filters.device') }}: {{ collect([$log->ip_address, $log->user_agent])->filter()->join(', ') ?: __('common.none') }}</p>
                        @isset ($links[$log->id])<a href="{{ $links[$log->id] }}" class="font-medium text-brand-dark hover:underline">{{ __('filters.open_entry') }}</a>@endisset
                    </div>
                </div>
            </details>
        </li>
    @endforeach
</ul>
