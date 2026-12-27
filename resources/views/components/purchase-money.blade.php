{{-- What is paid now, the other cost, the note and the totals of a purchase. Pair with the App\Livewire\Concerns\BuysFromSupplier trait. --}}
@props(['form', 'accounts', 'totals', 'extraHint', 'note' => true])
<div class="grid gap-4 sm:grid-cols-2">
    <div class="flex flex-col gap-3 rounded-xl border border-line p-4">
        <x-money-field name="form.paid_now" :label="__('cng.paid_now')" :hint="__('cng.paid_now_hint')" wire:model.live.debounce.500ms="form.paid_now" />
        <x-payment-lines field="paid_lines" :lines="$form['paid_lines'] ?? []" :$accounts :label="__('money.from_account')" />
    </div>
    <div class="flex flex-col gap-3 rounded-xl border border-line p-4">
        <x-money-field name="form.extra_cost" :label="__('cng.extra_cost')" :hint="$extraHint" wire:model.live.debounce.500ms="form.extra_cost" />
        <x-payment-lines field="extra_lines" :lines="$form['extra_lines'] ?? []" :$accounts :label="__('money.from_account')" />
    </div>
</div>
{{-- One line for both, because they may leave the same account. --}}
<x-balance-after :parts="[
    ['out' => true, 'lines' => 'form.paid_lines', 'amounts' => ['form.paid_now']],
    ['out' => true, 'lines' => 'form.extra_lines', 'amounts' => ['form.extra_cost']],
]" />
@if ($note)<x-field name="form.note" :label="__('money.note')" maxlength="300" />@endif
<dl class="grid grid-cols-2 gap-4 rounded-xl bg-brand-pale p-4 text-brand-dark">
    <div><dt>{{ __('cng.goods_total') }}</dt><dd class="text-2xl font-bold whitespace-nowrap tabular-nums">{{ App\Support\Money::format($totals['goods']) }}</dd></div>
    <div><dt>{{ str_starts_with($totals['dena'], '-') ? __('people.advance') : __('people.dena') }}</dt><dd class="text-2xl font-bold whitespace-nowrap tabular-nums">{{ App\Support\Money::format(ltrim($totals['dena'], '-')) }}</dd></div>
</dl>
