<div class="flex flex-col gap-4">
    @error('backup') <p role="alert" class="rounded-lg bg-act-pay/10 px-4 py-3 font-medium text-act-pay">{{ $message }}</p> @enderror
    @if ($nightlyIsMissing)<p role="alert" class="rounded-lg bg-sun px-4 py-3 font-medium text-sun-ink">{{ __('backup.nightly_missing') }}</p>@endif
    <x-card>
        <div class="grid items-start gap-5 lg:grid-cols-2">
            <div class="flex flex-col items-start gap-3">
                <p>{{ __('backup.every_night', ['keep' => App\Services\ShopBackups::KEEP]) }}</p>
                <p class="text-sm text-mute">{{ __('backup.keep_copy') }}</p>
                <x-button wire:click="make" wire:loading.attr="disabled" class="max-sm:w-full"><x-icon name="shield" />{{ __('backup.make') }}</x-button>
            </div>
            <div class="flex flex-col gap-2">
                <x-field name="upload" type="file" :label="__('backup.upload')" :hint="__('backup.upload_hint')" accept=".dump" class="py-2" />
                <p wire:loading wire:target="upload" role="status" class="text-sm text-mute">{{ __('backup.uploading') }}</p>
            </div>
        </div>
    </x-card>
    <x-panel>
        @if ($backups->isEmpty())
            <x-empty icon="shield">{{ __('backup.none') }}</x-empty>
        @else
            <x-list-table>
                <x-slot:head>
                    <th scope="col">{{ __('backup.made_at') }}</th>
                    <th scope="col" class="max-sm:hidden">{{ __('settings.kind') }}</th>
                    <th scope="col" class="text-right max-sm:hidden">{{ __('backup.size') }}</th>
                    <th scope="col"><span class="sr-only">{{ __('common.actions') }}</span></th>
                </x-slot:head>
                @foreach ($backups as $backup)
                    @php($date = $backup['made_at']->format('d/m/Y H:i'))
                    <tr wire:key="backup-{{ $backup['name'] }}">
                        <td class="tabular-nums"><p class="font-medium">{{ $date }}</p><p class="text-sm text-mute sm:hidden">{{ $backup['kind']->label() }}</p></td>
                        <td class="max-sm:hidden"><x-badge>{{ $backup['kind']->label() }}</x-badge></td>
                        <td class="text-right whitespace-nowrap text-mute tabular-nums max-sm:hidden">{{ Number::fileSize($backup['size'], 1) }}</td>
                        <x-row-actions>
                            <x-icon-button icon="in" wire:click="download('{{ $backup['name'] }}')" :label="__('backup.download').': '.$date" />
                            <x-icon-button icon="undo" wire:click="start('{{ $backup['name'] }}')" :label="__('backup.restore').': '.$date" />
                        </x-row-actions>
                    </tr>
                @endforeach
            </x-list-table>
        @endif
    </x-panel>
    @if ($chosen)
        @php($date = $chosen['made_at']->format('d/m/Y H:i'))
        <x-form-dialog :title="__('backup.restore_title', ['date' => $date])" submit="restore" close="stop" :button="__('backup.restore_button')">
            <div class="flex flex-col gap-4">
                <p role="alert" class="rounded-lg bg-act-pay/10 px-4 py-3 font-medium text-act-pay">{{ __('backup.restore_warning', ['date' => $date]) }}</p>
                <p>{{ __('backup.restore_after') }}</p>
                <x-field name="password" type="password" :label="__('backup.your_password')" autocomplete="current-password" />
                <p wire:loading wire:target="restore" role="status" class="font-medium">{{ __('backup.restoring') }}</p>
            </div>
        </x-form-dialog>
    @endif
</div>
