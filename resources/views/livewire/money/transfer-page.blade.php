<div>
    <x-saved-earlier :id="$savedEarlierId" />
    <x-card class="max-w-2xl">
        @if (count($accounts) < 2)
            <x-empty>{{ __('money.need_two_accounts') }}</x-empty>
            <x-button class="mt-4" :href="route('money.accounts')">{{ __('money.add_account') }}</x-button>
        @else
            <form wire:submit="save" class="flex flex-col gap-4">
                <x-money-entry-fields transfer :$accounts />
                <x-button type="submit" class="self-start">{{ __('common.save') }}</x-button>
            </form>
        @endif
    </x-card>
    <x-confirm-dialog :message="$confirmMessage" :token="$confirmToken" />
</div>
