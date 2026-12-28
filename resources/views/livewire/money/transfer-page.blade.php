<div>
    <x-money-page>
        <x-saved-earlier :id="$savedEarlierId" />
        @if (count($accounts) < 2)
            <x-panel><x-empty icon="money">{{ __('money.need_two_accounts') }}<x-slot:action><x-button :href="route('money.accounts.new')"><x-icon name="plus" />{{ __('money.add_account') }}</x-button></x-slot:action></x-empty></x-panel>
        @else
            <x-form-page :title="__('money.new_entry')" :button="__('money.check_entry')"><x-money-entry-fields transfer :$accounts :from="$form['money_account_id'] ?? null" /></x-form-page>
        @endif
        <x-slot:history>
            <x-money-history :title="__('money.moved_before')" :rows="$entries" :search-label="__('money.search_moved')" :$search :$preset :error="$dateError">
                <x-slot:actions><a href="{{ route('money.entries') }}" class="text-sm font-medium text-brand-dark hover:underline">{{ __('menu.money_entries') }}</a></x-slot:actions>
            </x-money-history>
        </x-slot:history>
    </x-money-page>
    <x-review-dialog :review="$confirmReview" :token="$confirmToken" />
    <x-confirm-dialog :message="$confirmMessage" :token="$confirmToken" />
</div>
