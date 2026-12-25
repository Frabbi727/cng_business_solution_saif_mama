{{-- The page that corrects or deletes one document. Pair with the App\Livewire\Concerns\EditsDocument trait. The boxes go in the slot. --}}
@props(['document', 'amount', 'back', 'backLabel', 'preview', 'correctionId', 'deletes', 'refreshed', 'warning' => null, 'linked' => []])
<div {{ $attributes->class('flex max-w-3xl flex-col gap-4') }}>
    <x-card :title="$document->entryTitle().': '.App\Support\Money::format($amount)">
        <p class="break-words text-mute">{{ $document->date->format('d/m/Y') }}, {{ $document->entryDetail() }}</p>
        <p class="text-sm text-mute">{{ __('money.written_by', ['name' => $document->creator->name, 'time' => $document->created_at->format('d/m/Y H:i')]) }}</p>
        @if ($document->isCancelled())
            <div class="mt-4 rounded-lg bg-act-pay/10 px-4 py-3">
                <p class="font-semibold text-act-pay">{{ __('money.already_deleted') }}</p>
                <p>{{ __('money.deleted_by', ['name' => $document->canceller->name, 'time' => $document->cancelled_at->format('d/m/Y H:i')]) }}</p>
                <p>{{ __('filters.reason') }}: {{ $document->cancel_reason }}</p>
            </div>
        @endif
    </x-card>
    @unless ($document->isCancelled())
        <x-card>
            <x-item-error class="mb-4" />
            <form wire:submit="previewChange" class="flex flex-col gap-4">
                {{ $slot }}
                <x-field name="form.reason" :label="__('money.reason')" :hint="__('money.reason_hint')" maxlength="300" />
                <div class="flex flex-wrap gap-3">
                    <x-button type="submit">{{ __('money.see_changes') }}</x-button>
                    <x-button variant="danger" wire:click="previewDelete">{{ __('money.delete_entry') }}</x-button>
                </div>
                @if ($linked)
                    <div class="text-sm text-mute"><p>{{ __('money.deleted_together') }}</p><ul class="list-disc pl-5">@foreach ($linked as $line)<li>{{ $line }}</li>@endforeach</ul></div>
                @endif
                @if ($warning)<p class="text-sm text-mute">{{ $warning }}</p>@endif
            </form>
        </x-card>
    @endunless
    <x-entry-history :entry="$document" />
    <a href="{{ $back }}" class="inline-flex min-h-control items-center self-start font-medium text-brand-dark hover:underline">{{ $backLabel }}</a>
    <x-correction-preview :$preview :token="$correctionId" :$deletes :$refreshed :linked="$deletes ? $linked : []" :warning="$deletes ? $warning : null" />
</div>
