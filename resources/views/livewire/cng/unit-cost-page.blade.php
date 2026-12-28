@use('App\Enums\UnitCostType')
@php($costs = array_values(array_filter((array) ($form['costs'] ?? []), 'is_array')))
@php($types = collect(UnitCostType::cases())->mapWithKeys(fn (UnitCostType $type): array => [$type->value => $type->label()])->all())
<div>
    <x-form-page :back="route('cng.stock.show', $unit)">
        <p class="border-b border-line pb-4 font-semibold break-words">{{ $unit->name() }}<span class="block text-sm font-normal text-mute">{{ __('cng.chassis_no') }}: {{ $unit->chassis_no }}</span></p>
        @foreach ($costs as $index => $cost)
            <fieldset wire:key="cost-{{ $index }}-{{ count($costs) }}" class="flex flex-col gap-3 border-b border-line pb-4">
                <legend class="sr-only">{{ __('cng.cost_number', ['number' => $index + 1]) }}</legend>
                <div class="grid gap-4 sm:grid-cols-3">
                    <x-field :name="'form.costs.'.$index.'.type'" :label="__('cng.cost_type')" :options="$types" wire:model.live="form.costs.{{ $index }}.type" />
                    <x-money-field :name="'form.costs.'.$index.'.amount'" :label="__('money.amount')" wire:model.live.debounce.500ms="form.costs.{{ $index }}.amount" />
                    <x-field :name="'form.costs.'.$index.'.name'" :label="__('cng.cost_name')" maxlength="80"
                        :hint="__(match ($cost['type'] ?? null) { UnitCostType::Decoration->value => 'cng.cost_name_optional', UnitCostType::Other->value => 'cng.cost_name_hint', default => 'cng.can_be_empty' })" />
                </div>
                @if (count($costs) > 1)
                    <button type="button" wire:click="removeCost({{ $index }})" class="min-h-control self-start font-medium text-act-pay underline">{{ __('cng.remove_cost') }}</button>
                @endif
            </fieldset>
        @endforeach
        <x-button type="button" variant="plain" wire:click="addCost" class="self-start"><x-icon name="plus" />{{ __('cng.another_cost') }}</x-button>
        @error('form.costs') <p role="alert" class="text-sm font-medium text-act-pay">{{ $message }}</p> @enderror
        <p class="flex flex-wrap items-baseline justify-between gap-x-4 rounded-lg bg-brand-pale px-4 py-3 text-brand-dark" aria-live="polite">
            <span>{{ __('cng.costs_total') }}</span>
            <span class="text-2xl font-bold whitespace-nowrap tabular-nums">{{ App\Support\Money::format($total) }}</span>
        </p>
        <div class="grid gap-4 sm:grid-cols-2">
            <x-field name="form.date" type="date" :label="__('money.date')" max="{{ today()->toDateString() }}" />
            <x-payment-lines field="lines" :lines="$form['lines'] ?? []" :$accounts :label="__('money.from_account')" way="out" :fixed="$total" />
        </div>
        <x-field name="form.note" :label="__('money.note')" maxlength="300" />
    </x-form-page>
    <x-confirm-dialog :message="$confirmMessage" :token="$confirmToken" />
</div>
