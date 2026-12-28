<div>
    <x-money-page>
        <x-saved-earlier :id="$savedEarlierId" />
        <x-form-page :title="__('money.new_entry')" :button="__('money.check_entry')">
            <x-money-direction name="form.type" :label="__('money.what_happened')" :$out :$in />
            <x-money-entry-fields :$accounts :$comesIn />
        </x-form-page>
        <x-slot:history>
            <x-money-history :title="__('money.entered_before')" :rows="$entries" :search-label="__('money.search_entries')" :$search :$preset :error="$dateError">
                <x-slot:actions><a href="{{ route('money.entries') }}" class="text-sm font-medium text-brand-dark hover:underline">{{ __('menu.money_entries') }}</a></x-slot:actions>
            </x-money-history>
        </x-slot:history>
    </x-money-page>
    <x-review-dialog :review="$confirmReview" :token="$confirmToken" />
    <x-confirm-dialog :message="$confirmMessage" :token="$confirmToken" />
</div>
