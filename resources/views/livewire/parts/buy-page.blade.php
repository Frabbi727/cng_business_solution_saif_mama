<div>
    @if ($part)
        <x-form-page class="max-w-6xl!" :button="__('parts.review_purchase')">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 class="min-w-0 text-2xl font-bold break-words">{{ $part->fullName() }}</h2>
                <x-button variant="plain" wire:click="removeItem(0)"><x-icon name="search" class="size-4.5" />{{ __('parts.change_product') }}</x-button>
            </div>
            @error('form.items') <p role="alert" class="text-sm font-medium text-act-pay">{{ $message }}</p> @enderror
            <div class="grid items-start gap-5 lg:grid-cols-[minmax(0,1fr)_22rem]">
                <div class="flex min-w-0 flex-col gap-5"><x-part-buy-form :$part :$form :$suppliers :$accounts :$totals :$earlier :$about /></div>
                <div class="flex min-w-0 flex-col gap-4 lg:sticky lg:top-18"><x-part-buy-result :$part :$about /></div>
            </div>
            <x-field name="form.note" :label="__('money.note')" maxlength="300" />
        </x-form-page>
    @else
        <div class="max-w-3xl rounded-lg border border-line bg-white p-4 sm:p-6"><x-part-picker :$found :search="$partSearch" price /></div>
    @endif
    <x-review-dialog :review="$confirmReview" :token="$confirmToken" />
    <x-confirm-dialog :message="$confirmMessage" :token="$confirmToken" />
</div>
