<div class="flex flex-col gap-4">
    @error('user') <p role="alert" class="rounded-lg bg-act-pay/10 px-4 py-3 font-medium text-act-pay">{{ $message }}</p> @enderror
    <x-panel>
        <x-slot:toolbar><x-button :href="route('settings.users.new')" class="max-sm:w-full sm:ml-auto"><x-icon name="plus" />{{ __('settings.add_user') }}</x-button></x-slot:toolbar>
        <x-list-table>
            <x-slot:head>
                <th scope="col">{{ __('settings.name') }}</th>
                <th scope="col" class="max-sm:hidden">{{ __('auth.phone_label') }}</th>
                <th scope="col" class="max-sm:hidden">{{ __('settings.role') }}</th>
                <th scope="col"><span class="sr-only">{{ __('common.actions') }}</span></th>
            </x-slot:head>
            @foreach ($users as $user)
                <tr wire:key="user-{{ $user->id }}">
                    <td>
                        <p class="font-medium break-words">{{ $user->name }}@unless ($user->is_active)<x-badge class="ml-2">{{ __('settings.off') }}</x-badge>@endunless</p>
                        <p class="text-sm text-mute sm:hidden">{{ $user->phone }}, {{ $user->role->label() }}</p>
                    </td>
                    <td class="whitespace-nowrap tabular-nums max-sm:hidden">{{ $user->phone }}</td>
                    <td class="text-mute max-sm:hidden">{{ $user->role->label() }}</td>
                    <td class="w-px py-1!"><div class="flex justify-end">
                        <x-icon-button icon="edit" :href="route('settings.users.edit', $user)" :label="__('settings.edit').' '.$user->name" />
                        <x-icon-button icon="key" wire:click="startReset({{ $user->id }})" :label="__('settings.new_password_for', ['name' => $user->name])" />
                        <x-icon-button icon="power" wire:click="askToToggle({{ $user->id }})" :label="($user->is_active ? __('settings.switch_off') : __('settings.switch_on')).' '.$user->name" />
                    </div></td>
                </tr>
            @endforeach
        </x-list-table>
    </x-panel>
    @if ($resettingId)
        <x-form-dialog :title="__('settings.new_password_for', ['name' => $users->firstWhere('id', $resettingId)?->name])" submit="resetPassword">
            <x-field name="newPassword" type="password" :label="__('auth.password_label')" :hint="__('settings.password_hint')" autocomplete="new-password" />
        </x-form-dialog>
    @endif
    <x-confirm-dialog :message="$confirmMessage" :token="$confirmToken" />
</div>
