<div class="flex max-w-2xl flex-col gap-4">
    <x-card :title="$entry->entryTitle().': '.App\Support\Money::format($entry->amount)">
        <p class="text-mute">{{ $entry->date->format('d/m/Y') }}, {{ $entry->entryDetail() }}</p>
        <p class="text-sm text-mute">{{ __('money.written_by', ['name' => $entry->creator->name, 'time' => $entry->created_at->format('d/m/Y H:i')]) }}</p>
        @if ($entry->isCancelled())
            <div class="mt-4 rounded-lg bg-act-pay/10 px-4 py-3">
                <p class="font-semibold text-act-pay">{{ __('money.already_deleted') }}</p>
                <p>{{ __('money.deleted_by', ['name' => $entry->canceller->name, 'time' => $entry->cancelled_at->format('d/m/Y H:i')]) }}</p>
                <p>{{ __('filters.reason') }}: {{ $entry->cancel_reason }}</p>
            </div>
        @endif
    </x-card>
    @unless ($entry->isCancelled())
        <x-card>
            @error('item') <p role="alert" class="mb-4 rounded-lg bg-act-pay/10 px-4 py-3 font-medium text-act-pay">{{ $message }}</p> @enderror
            <form wire:submit="previewChange" class="flex flex-col gap-4">
                <x-money-entry-fields :transfer="$isTransfer" :$accounts />
                <x-field name="form.reason" :label="__('money.reason')" :hint="__('money.reason_hint')" maxlength="300" />
                <div class="flex flex-wrap gap-3">
                    <x-button type="submit">{{ __('money.see_changes') }}</x-button>
                    <x-button variant="danger" wire:click="previewDelete">{{ __('money.delete_entry') }}</x-button>
                </div>
            </form>
        </x-card>
    @endunless
    <x-entry-history :$entry />
    <a href="{{ route('money.entries') }}" class="inline-flex min-h-control items-center self-start font-medium text-brand-dark hover:underline">{{ __('money.back_to_entries') }}</a>
    <x-correction-preview :$preview :token="$correctionId" :deletes="$previewedForm === null" :refreshed="$previewRefreshed" />
</div>
