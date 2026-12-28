<div>
    <x-form-page :back="route('loans.lent')" :button="__('money.check_entry')">
        <fieldset class="flex flex-col gap-3">
            <legend class="float-left mb-1 w-full text-sm font-medium text-mute">{{ __('loans.borrower') }}</legend>
            @if ($borrower)
                <div class="flex items-center justify-between gap-4 rounded-lg bg-page px-4 py-3">
                    <p class="min-w-0 break-words"><span class="font-semibold">{{ $borrower->name }}</span><span class="block text-sm text-mute">{{ $borrower->phone }}</span></p>
                    <x-button variant="plain" wire:click="changeBorrower">{{ __('cng.change') }}</x-button>
                </div>
            @elseif (is_array($form['new_borrower'] ?? null))
                <div class="grid items-start gap-4 sm:grid-cols-2">
                    <x-field name="form.new_borrower.name" :label="__('settings.name')" maxlength="80" autocomplete="off" />
                    <x-field name="form.new_borrower.phone" type="tel" :label="__('people.phone')" maxlength="20" autocomplete="off" />
                </div>
                <div><x-button variant="plain" wire:click="changeBorrower">{{ __('loans.old_borrower') }}</x-button></div>
            @else
                <x-search-field name="borrowerSearch" :label="__('loans.search_borrower')" class="sm:max-w-none!" />
                @if ($found->isNotEmpty())
                    <ul class="divide-y divide-line">
                        @foreach ($found as $choice)
                            <li wire:key="borrower-{{ $choice->id }}"><button type="button" wire:click="chooseBorrower({{ $choice->id }})" class="min-h-control w-full px-2 py-2 text-left hover:bg-brand-pale"><span class="font-medium break-words">{{ $choice->name }}</span><span class="block text-sm text-mute">{{ $choice->phone }}</span></button></li>
                        @endforeach
                    </ul>
                @elseif (trim($borrowerSearch) !== '')
                    <p class="text-sm text-mute">{{ __('loans.no_borrower_found') }}</p>
                @endif
                <div><x-button variant="plain" wire:click="startBorrower"><x-icon name="plus" class="size-4.5" />{{ __('loans.add_borrower') }}</x-button></div>
            @endif
            @error('form.borrower_id') <p role="alert" class="text-sm font-medium text-act-pay">{{ $message }}</p> @enderror
        </fieldset>
        <x-lending-fields :$form :$accounts :$percentIs />
    </x-form-page>
    <x-review-dialog :review="$confirmReview" :token="$confirmToken" />
    <x-confirm-dialog :message="$confirmMessage" :token="$confirmToken" />
</div>
