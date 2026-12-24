<div class="grid items-start gap-4 lg:grid-cols-[2fr_3fr]">
    @if ($resettingId)
        <x-card :title="__('settings.new_password_for', ['name' => $users->firstWhere('id', $resettingId)?->name])">
            <form wire:submit="resetPassword" class="flex flex-col gap-4">
                <x-field name="newPassword" type="password" :label="__('auth.password_label')" :hint="__('settings.password_hint')" autocomplete="new-password" />
                <div class="flex gap-3">
                    <x-button type="submit">{{ __('common.save') }}</x-button>
                    <x-button variant="plain" wire:click="stop">{{ __('settings.stop_editing') }}</x-button>
                </div>
            </form>
        </x-card>
    @else
        <x-card :title="$editingId ? __('settings.change_user') : __('settings.add_user')">
            <form wire:submit="save" class="flex flex-col gap-4">
                <x-field name="form.name" :label="__('settings.name')" maxlength="80" autocomplete="off" />
                <x-field name="form.phone" type="tel" :label="__('auth.phone_label')" autocomplete="off" />
                <x-field name="form.role" :label="__('settings.role')" :options="$roles" :hint="__('settings.role_hint')" />
                @unless ($editingId)
                    <x-field name="form.password" type="password" :label="__('auth.password_label')" :hint="__('settings.password_hint')" autocomplete="new-password" />
                @endunless
                <div class="flex gap-3">
                    <x-button type="submit">{{ __('common.save') }}</x-button>
                    @if ($editingId)
                        <x-button variant="plain" wire:click="stop">{{ __('settings.stop_editing') }}</x-button>
                    @endif
                </div>
            </form>
        </x-card>
    @endif
    <x-card>
        @error('user') <p role="alert" class="mb-3 rounded-lg bg-act-pay/10 px-4 py-3 font-medium text-act-pay">{{ $message }}</p> @enderror
        <ul class="divide-y divide-line">
            @foreach ($users as $user)
                <li wire:key="user-{{ $user->id }}" class="flex flex-wrap items-center gap-x-3 gap-y-2 py-3">
                    <div class="min-w-40 flex-1">
                        <p @class(['font-medium break-words', 'text-mute line-through' => ! $user->is_active])>{{ $user->name }}</p>
                        <p class="text-sm text-mute">{{ $user->phone }} | {{ $user->role->label() }}@unless ($user->is_active) | {{ __('settings.off') }}@endunless</p>
                    </div>
                    <div class="flex flex-wrap gap-1">
                        <x-button variant="plain" class="px-3 text-sm" wire:click="edit({{ $user->id }})" :aria-label="__('settings.edit').' '.$user->name">{{ __('settings.edit') }}</x-button>
                        <x-button variant="plain" class="px-3 text-sm" wire:click="startReset({{ $user->id }})" :aria-label="__('settings.new_password_for', ['name' => $user->name])">{{ __('auth.password_label') }}</x-button>
                        <x-button variant="plain" class="px-3 text-sm" wire:click="askToToggle({{ $user->id }})" :aria-label="($user->is_active ? __('settings.switch_off') : __('settings.switch_on')).' '.$user->name">{{ $user->is_active ? __('settings.switch_off') : __('settings.switch_on') }}</x-button>
                    </div>
                </li>
            @endforeach
        </ul>
    </x-card>
    <x-confirm-dialog :message="$confirmMessage" :token="$confirmToken" />
</div>
