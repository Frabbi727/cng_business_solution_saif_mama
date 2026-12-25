<?php

namespace App\Livewire\Concerns;

use App\Enums\ProductKind;
use App\Models\Part;
use App\Models\ShopSetting;
use App\Services\ProductTiles;
use App\Support\Digits;
use App\Support\Quantity;

/**
 * The products to tap on a sale, and the box that takes a search, a code or a quantity with a code. Pair with HasPartSaleForm.
 */
trait ShowsProductTiles
{
    private const TILES_AT_A_TIME = 60;

    public string $kind = 'mobil';

    /** The page opens on the frequent products when there are at least this many, or when they are all there is. */
    private const ENOUGH_FREQUENT = 4;

    /** frequent, all or a category id. Empty opens the frequent ones, when there are enough. */
    public string $tab = '';

    public int $shown = self::TILES_AT_A_TIME;

    public function updatedKind(): void
    {
        $this->reset('tab', 'shown', 'partSearch');
    }

    public function updatedTab(): void
    {
        $this->reset('shown', 'partSearch');
    }

    public function updatedPartSearch(): void
    {
        $this->reset('shown');
        $this->resetErrorBag('partSearch');
    }

    public function showMore(): void
    {
        $this->shown = max(0, $this->shown) + self::TILES_AT_A_TIME;
    }

    /**
     * Enter in the search box, which a barcode scanner also sends: "8901", or "5*8901" for five.
     */
    public function enterCode(): void
    {
        $this->resetErrorBag('partSearch');
        [$qty, $text] = $this->typedCode();

        if ($text === '') {
            return;
        }

        $byCode = Part::query()->offered()->whereRaw('lower(code) = lower(?)', [Digits::western($text)])->limit(1)->pluck('id');
        $ids = $byCode->isNotEmpty() ? $byCode : Part::query()->offered()->ofKind($this->kind())->search($text)->limit(2)->pluck('id');

        if ($qty === null || $ids->isEmpty()) {
            $this->addError('partSearch', $qty === null ? __('parts.wrong_quantity') : __('parts.code_unknown'));
        } elseif ($ids->count() === 1) {
            $this->addPart($ids->first(), $qty);
        }
    }

    /**
     * @return array{?string, string} the quantity before a star, null when it is wrong, and the rest
     */
    private function typedCode(): array
    {
        $typed = trim($this->partSearch);

        return preg_match('/^([^*]*)\*(.*)$/u', $typed, $match) === 1 ? [Quantity::parse(trim($match[1])), trim($match[2])] : ['1', $typed];
    }

    private function kind(): ProductKind
    {
        $kind = ProductKind::tryFrom($this->kind) ?? ProductKind::Mobil;

        return $kind === ProductKind::Spare && ! ShopSetting::current()->sells_spare_parts ? ProductKind::Mobil : $kind;
    }

    /**
     * @return array<string, mixed>
     */
    private function tileOptions(): array
    {
        $tiles = app(ProductTiles::class);
        $kind = $this->kind();
        $search = $this->typedCode()[1];
        $categories = $tiles->categories($kind);
        $frequent = $tiles->frequent($kind);
        $openTab = match (true) {
            $this->tab === 'all', array_key_exists($this->tab, $categories) => $this->tab,
            $this->tab === 'frequent' && $frequent->isNotEmpty() => 'frequent',
            default => $frequent->isNotEmpty() && $frequent->count() >= min(self::ENOUGH_FREQUENT, $tiles->for($kind, null, '', self::ENOUGH_FREQUENT)->count()) ? 'frequent' : 'all',
        };
        // One more than shown, to know whether there are more.
        $found = $openTab === 'frequent' && $search === '' ? $frequent
            : $tiles->for($kind, $openTab === 'all' || $openTab === 'frequent' || $search !== '' ? null : (int) $openTab, $search, max(0, $this->shown) + 1);

        return [
            'openKind' => $kind,
            'kinds' => ShopSetting::current()->sells_spare_parts ? ProductKind::cases() : [],
            'openTab' => $openTab,
            'tabs' => ($frequent->isEmpty() ? [] : ['frequent' => __('parts.frequent')]) + ['all' => __('filters.all')] + (count($categories) > 1 ? $categories : []),
            'tiles' => $found->take($openTab === 'frequent' && $search === '' ? $found->count() : $this->shown),
            'hasMore' => ($openTab !== 'frequent' || $search !== '') && $found->count() > $this->shown,
        ];
    }
}
