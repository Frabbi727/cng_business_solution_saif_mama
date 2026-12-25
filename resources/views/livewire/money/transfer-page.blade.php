<div>
    <x-saved-earlier :id="$savedEarlierId" />
    @if (count($accounts) < 2)
        <x-panel class="max-w-2xl"><x-empty icon="money">{{ __('money.need_two_accounts') }}<x-slot:action><x-button :href="route('money.accounts.new')"><x-icon name="plus" />{{ __('money.add_account') }}</x-button></x-slot:action></x-empty></x-panel>
    @else
        <x-form-page class="max-w-2xl!"><x-money-entry-fields transfer :$accounts /></x-form-page>
    @endif
    <x-confirm-dialog :message="$confirmMessage" :token="$confirmToken" />
</div>
