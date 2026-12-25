{{-- Pair with the App\Livewire\Concerns\RecordsMoneyEntry trait. --}}
@props(['id'])
@if ($id)
    @php($entry = App\Models\MoneyEntry::query()->findOrFail($id))
    <div role="alert" class="mb-4 max-w-2xl rounded-lg bg-act-sell/10 px-4 py-3 font-medium">
        <p>{{ __('money.saved_earlier', ['amount' => App\Support\Money::format($entry->amount)]) }}</p>
        <a href="{{ route('money.entries.edit', $entry) }}" class="inline-flex min-h-control items-center text-brand-dark hover:underline">{{ __('money.correct_entry') }}</a>
    </div>
@endif
