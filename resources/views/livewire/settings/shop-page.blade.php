<div class="grid items-start gap-4 lg:grid-cols-[3fr_2fr]">
    <x-card>
        <form wire:submit="save" class="flex flex-col gap-4">
            <x-field name="form.name" :label="__('settings.shop_name')" required />
            <x-field name="form.address" type="textarea" :label="__('settings.address')" />
            <div class="grid gap-4 sm:grid-cols-2">
                <x-field name="form.phone" type="tel" :label="__('settings.phone')" />
                <x-field name="form.second_phone" type="tel" :label="__('settings.second_phone')" />
            </div>
            <x-field name="form.email" type="email" :label="__('settings.email')" />
            <x-field name="form.bill_footer" type="textarea" :label="__('settings.bill_footer')" :hint="__('settings.bill_footer_hint')" />
            <x-field name="logo" type="file" :label="__('settings.logo')" :hint="__('settings.logo_hint')" accept="image/jpeg,image/png,image/webp" class="py-2" />
            <p wire:loading wire:target="logo" role="status" class="text-sm text-mute">{{ __('settings.uploading') }}</p>
            <x-toggle name="form.show_logo" :label="__('settings.show_logo')" />
            <div class="flex justify-end border-t border-line pt-4"><x-button type="submit" class="max-sm:w-full" wire:loading.attr="disabled" wire:target="logo"><x-icon name="check" class="size-4.5" />{{ __('common.save') }}</x-button></div>
        </form>
    </x-card>
    <x-card :title="__('settings.bill_preview')">
        <x-bill-header />
        <p class="py-10 text-center text-mute">{{ __('settings.bill_items_here') }}</p>
        @if ($settings->bill_footer)
            <p class="border-t border-line pt-3 text-center">{{ $settings->bill_footer }}</p>
        @endif
        @if ($settings->logo_path)
            <x-button variant="plain" class="mt-4" wire:click="askToRemoveLogo">{{ __('settings.remove_logo') }}</x-button>
        @endif
    </x-card>
    <x-confirm-dialog :message="$confirmMessage" :token="$confirmToken" />
</div>
