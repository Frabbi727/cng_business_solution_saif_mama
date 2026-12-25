<div class="flex flex-col gap-4">
    <x-button wire:click="openForm" class="max-sm:w-full sm:self-end"><x-icon name="plus" />{{ __('settings.add_user') }}</x-button>
    @error('user') <p role="alert" class="rounded-lg bg-act-pay/10 px-4 py-3 font-medium text-act-pay">{{ $message }}</p> @enderror
    <section class="overflow-hidden rounded-lg border border-line bg-white">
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
                        <p @class(['font-medium break-words', 'text-mute line-through' => ! $user->is_active])>{{ $user->name }}</p>
                        <p class="text-sm text-mute sm:hidden">{{ $user->phone }}, {{ $user->role->label() }}</p>
                        @unless ($user->is_active)<p class="text-sm text-mute">{{ __('settings.off') }}</p>@endunless
                    </td>
                    <td class="whitespace-nowrap tabular-nums max-sm:hidden">{{ $user->phone }}</td>
                    <td class="text-mute max-sm:hidden">{{ $user->role->label() }}</td>
                    <td class="w-px"><div class="flex justify-end">
                        <x-icon-button icon="edit" wire:click="edit({{ $user->id }})" :label="__('settings.edit').' '.$user->name" />
                        <x-icon-button icon="key" wire:click="startReset({{ $user->id }})" :label="__('settings.new_password_for', ['name' => $user->name])" />
                        <x-icon-button icon="power" wire:click="askToToggle({{ $user->id }})" :label="($user->is_active ? __('settings.switch_off') : __('settings.switch_on')).' '.$user->name" />
                    </div></td>
                </tr>
            @endforeach
        </x-list-table>
    </section>
    @if ($resettingId)
        <x-form-dialog :title="__('settings.new_password_for', ['name' => $users->firstWhere('id', $resettingId)?->name])" submit="resetPassword">
            <x-field name="newPassword" type="password" :label="__('auth.password_label')" :hint="__('settings.password_hint')" autocomplete="new-password" />
        </x-form-dialog>
    @elseif ($isFormOpen)
        <x-form-dialog :title="$editingId ? __('settings.change_user') : __('settings.add_user')">
            <div class="flex flex-col gap-4">
                @error('user') <p role="alert" class="rounded-lg bg-act-pay/10 px-4 py-3 font-medium text-act-pay">{{ $message }}</p> @enderror
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-field name="form.name" :label="__('settings.name')" maxlength="80" autocomplete="off" />
                    <x-field name="form.phone" type="tel" :label="__('auth.phone_label')" autocomplete="off" />
                </div>
                <x-field name="form.role" :label="__('settings.role')" :options="$roles" :hint="__('settings.role_hint')" />
                @unless ($editingId)
                    <x-field name="form.password" type="password" :label="__('auth.password_label')" :hint="__('settings.password_hint')" autocomplete="new-password" />
                @endunless
            </div>
        </x-form-dialog>
    @endif
    <x-confirm-dialog :message="$confirmMessage" :token="$confirmToken" />
</div>
