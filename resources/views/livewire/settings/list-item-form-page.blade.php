<div>
    <x-form-page :$back :another="$itemId === null ? __('common.save_add_another') : null" class="max-w-xl!">
        @if ($parentOptions !== null)
            <x-field name="form.parent_id" :label="$list === App\Enums\ListType::CngModels ? __('settings.brand') : __('settings.under_category')" :options="$parentOptions" wire:model.live="form.parent_id" />
        @endif
        <x-field name="form.name" :label="__('settings.name')" maxlength="80" autocomplete="off" />
        @if ($kinds !== null)<x-field name="form.kind" :label="__('settings.kind')" :options="$kinds" />@endif
        @if ($list === App\Enums\ListType::Brands)<x-field name="form.used_for" :label="__('settings.used_for')" :options="$brandUses" />@endif
    </x-form-page>
    <x-confirm-dialog :message="$confirmMessage" :token="$confirmToken" />
</div>
