<?php

namespace App\Livewire\Parts;

use App\Actions\Parts\BuyParts;
use App\Enums\PriceMode;
use App\Enums\ProductKind;
use App\Livewire\Concerns\HasPartsPurchaseForm;
use App\Livewire\Concerns\OwnerOnly;
use App\Livewire\Concerns\SavesOnce;
use App\Models\MoneyAccount;
use App\Models\Part;
use App\Models\PartCategory;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\ShopSetting;
use App\Models\Supplier;
use App\Services\DayCloseService;
use App\Services\PartReplay;
use App\Services\ProductHistory;
use App\Services\PurchasePreview;
use App\Support\Day;
use App\Support\Money;
use App\Support\Quantity;
use App\Support\SellingPrice;
use App\Support\Typed;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Buys one product at a time, beside its stock, cost and selling price.
 */
class BuyPage extends Component
{
    use HasPartsPurchaseForm, OwnerOnly, SavesOnce, WithPagination;

    /** @var array<string, mixed> */
    public array $form = [];

    public string $categoryId = '';

    /** low, all or none. Empty until the owner chooses: what is low when there is any, or else all. */
    public string $show = '';

    public function mount(): void
    {
        $this->start();
    }

    private function start(): void
    {
        $this->startRequest();
        $this->reset('categoryId', 'show');
        $this->resetPage();
        $this->form = [
            'date' => today()->toDateString(), 'supplier_id' => '', 'invoice_no' => '', 'note' => '', 'items' => [], 'price' => $this->noPrice(),
            'extra_cost' => '', 'extra_lines' => $this->firstLine(), 'paid_now' => '', 'paid_lines' => $this->firstLine(),
        ];
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['partSearch', 'categoryId', 'show'], true)) {
            $this->resetPage();
        }
    }

    /**
     * Choose the product. Another one takes its place, and what was typed for the first is gone.
     */
    public function addPart(int $id): void
    {
        $part = Part::query()->offered()->find($id);
        $this->reset('partSearch');

        if ($part !== null && ! in_array($id, $this->pickedIds(), true)) {
            $this->form['items'] = [$this->newItem($part)];
            $this->form['price'] = $this->noPrice();
            $this->resetErrorBag();
        }
    }

    /**
     * A price cannot be worked out from a cost that is not known yet, so the present one is kept.
     */
    public function updatedForm(mixed $typed, ?string $key = null): void
    {
        $part = $key === 'date' ? $this->part() : null;

        if ($part !== null && $this->mode()->needsAverage() && $this->hasEntriesAfter($part)) {
            $this->form['price'] = $this->noPrice();
        }
    }

    public function save(): void
    {
        if (count($this->typedItems()) > 1) {
            throw ValidationException::withMessages(['form.items' => __('parts.one_product')]);
        }

        $form = Arr::except($this->form, ['price', 'sale_price']);
        $data = $this->withFormErrors(fn (): array => app(BuyParts::class)->validate($form));
        $part = $this->part();
        $about = $this->about($part, app(PurchasePreview::class)->earlier($part, 1)->first());

        if ($about['price'] === null) {
            $isUnknown = $about['hasLater'] && $about['mode']->needsAverage();

            throw ValidationException::withMessages(["form.price.{$about['mode']->value}" => $isUnknown ? __('parts.after_unknown') : __('money.wrong_amount')]);
        }

        // Without a price the present one stays, also when it is changed elsewhere meanwhile.
        $this->askToReview($this->reviewOf($part, $data, $about), 'store', [
            $this->requestId, $about['mode'] === PriceMode::Keep ? $form : [...$form, 'sale_price' => $about['price']],
        ]);
    }

    /**
     * @param  array<string, mixed>  $form
     */
    protected function store(string $requestId, array $form, bool $acceptBelowZero = false): void
    {
        $purchase = $this->saveOnce(fn (): Purchase => app(BuyParts::class)->handle($requestId, $form, $acceptBelowZero), 'store', [$requestId, $form, true]);

        if ($purchase !== null) {
            // The Back button brings this page back as it was left, so it is left ready for the next purchase.
            $this->start();
            $this->savedAndOpen('parts.stock.show', $purchase->items()->value('part_id'));
        }
    }

    /**
     * @return array{mode: string, profit: string, percent: string, typed: string}
     */
    private function noPrice(): array
    {
        return ['mode' => PriceMode::Keep->value, 'profit' => '', 'percent' => '', 'typed' => ''];
    }

    private function part(): ?Part
    {
        return Part::query()->with(['brand', 'unit'])->find($this->pickedIds()[0] ?? null);
    }

    private function mode(): PriceMode
    {
        return PriceMode::tryFrom($this->typedPrice('mode')) ?? PriceMode::Keep;
    }

    private function typedPrice(string $field): string
    {
        $price = $this->form['price'] ?? null;

        return Typed::text(is_array($price) ? $price[$field] ?? null : null);
    }

    private function hasEntriesAfter(Part $part): bool
    {
        $day = Day::parse(Typed::text($this->form['date'] ?? null));

        return $day !== null && app(PartReplay::class)->hasEntriesAfter($part, $day);
    }

    /**
     * What follows from the values typed so far.
     *
     * @return array{hasLater: bool, after: array{qty: string, value: string, average: string}|null, each: ?string, change: array{isDearer: bool, amount: string, percent: string}|null, mode: PriceMode, prices: array<string, ?string>, price: ?string, warnings: list<string>}
     */
    private function about(Part $part, ?PurchaseItem $last): array
    {
        $item = $this->typedItems()[0] ?? [];
        $qty = Quantity::parse(Typed::text($item['qty'] ?? null));
        $total = Money::parse(Typed::text($item['total'] ?? null));
        $typedExtra = Typed::text($this->form['extra_cost'] ?? null);
        $extra = $typedExtra === '' ? '0.00' : Money::parseOrZero($typedExtra);
        $preview = app(PurchasePreview::class);
        $hasLater = $this->hasEntriesAfter($part);
        $after = $hasLater ? null : $preview->after($part, Day::parse(Typed::text($this->form['date'] ?? null)), $qty, $total, $extra);

        $mode = $this->mode();
        $prices = [];

        foreach (PriceMode::cases() as $case) {
            if (! $hasLater || ! $case->needsAverage()) {
                $prices[$case->value] = SellingPrice::from($case, $this->typedPrice($case->value), $part->sale_price, $after['average'] ?? null);
            }
        }

        $price = $prices[$mode->value] ?? null;
        $each = $qty === null || $total === null ? null : PurchasePreview::each($total, $qty);

        return [
            'hasLater' => $hasLater, 'after' => $after, 'each' => $each, 'change' => $each === null || $last === null ? null : $this->change($each, $last),
            'mode' => $mode, 'prices' => $prices, 'price' => $price,
            'warnings' => $each === null || $extra === null || $price === null ? [] : $preview->warnings($price, $after['average'] ?? null, $qty, $total, $extra, $last),
        ];
    }

    /**
     * How far the buying price is from the last one. Null when it is the same.
     *
     * @return array{isDearer: bool, amount: string, percent: string}|null
     */
    private function change(string $each, PurchaseItem $last): ?array
    {
        $lastEach = PurchasePreview::each($last->line_total, $last->qty);
        $difference = Money::sub($each, $lastEach);

        if (Money::isZero($difference) || Money::isZero($lastEach)) {
            return null;
        }

        $amount = ltrim($difference, '-');

        return [
            'isDearer' => $amount === $difference, 'amount' => $amount,
            'percent' => preg_replace('/\.0$/', '', bcround(bcdiv(bcmul($amount, '100', 2), $lastEach, 6), 1)),
        ];
    }

    /**
     * Everything about the purchase, from the same figures that are saved.
     *
     * @param  array<string, mixed>  $data  the clean values
     * @param  array<string, mixed>  $about
     * @return array<string, mixed>
     */
    private function reviewOf(Part $part, array $data, array $about): array
    {
        [$item] = $data['items'];
        $accounts = MoneyAccount::query()->findMany(array_column($data['paid_lines'], 'money_account_id'))->pluck('name', 'id');
        $dena = Money::sub($item['line_total'], $data['paid_now']);
        $sum = fn (string $label, string $value, string $tone = ''): array => ['label' => $label, 'value' => $value, 'tone' => $tone];
        $change = fn (?string $before, string $after): string => $before === null || $before === $after ? $after : "{$before} → {$after}";
        $cost = $part->averageCost();
        $after = $about['after'];

        return [
            'title' => __('parts.check_purchase'),
            'warnings' => [
                ...(app(DayCloseService::class)->isClosed($data['date']) ? [__('money.missed_before_count')] : []),
                ...($about['hasLater'] ? [__('parts.after_unknown')] : []),
                ...$about['warnings'],
            ],
            'facts' => array_values(array_filter([
                ['label' => __('money.date'), 'value' => $data['date']->format('d/m/Y')],
                ['label' => __('people.supplier'), 'value' => Supplier::query()->findOrFail($data['supplier_id'])->name],
                $data['invoice_no'] === null ? null : ['label' => __('cng.invoice_no'), 'value' => $data['invoice_no']],
                $data['note'] === null ? null : ['label' => __('money.note'), 'value' => $data['note']],
            ])),
            'items' => [[
                'name' => $part->fullName(), 'detail' => Quantity::format($item['qty']).' '.$part->unit->name.', '.__('parts.each', ['amount' => Money::format($about['each'])]),
                'discount' => null, 'total' => Money::format($item['line_total']),
            ]],
            'sums' => array_values(array_filter([
                Money::isZero($data['extra_cost']) ? null : $sum(__('cng.extra_cost'), Money::format($data['extra_cost'])),
                ...array_map(fn (array $line): array => $sum(__('cng.paid_now').': '.$accounts[$line['money_account_id']], Money::format($line['amount'])), $data['paid_lines']),
                Money::isZero($dena) ? null : $sum(str_starts_with($dena, '-') ? __('people.advance') : __('people.dena'), Money::format(ltrim($dena, '-')), str_starts_with($dena, '-') ? 'change' : 'due'),
                $after === null ? null : $sum(__('parts.in_stock'), $change(Quantity::format($part->qty_on_hand), Quantity::format($after['qty']).' '.$part->unit->name)),
                $after === null ? null : $sum(__('parts.average_cost'), $change($cost === null ? null : Money::format($cost), Money::format($after['average'])), 'result'),
                $sum(__('parts.sale_price'), $change(Money::format($part->sale_price), Money::format($about['price'])), 'result'),
            ])),
            'confirm' => __('parts.confirm_purchase'),
        ];
    }

    /**
     * The products to choose from, the shortest of its low stock level first.
     *
     * @return array<string, mixed>
     */
    private function choices(): array
    {
        $parts = Part::query()->offered()->search($this->partSearch)->inCategory($this->categoryId);
        $counts = [
            'low' => (clone $parts)->low()->count(),
            'all' => (clone $parts)->count(),
            'none' => (clone $parts)->where('qty_on_hand', '<=', 0)->count(),
        ];
        // A search looks through everything, so a product that is not low is found too.
        $show = array_key_exists($this->show, $counts) ? $this->show : ($counts['low'] > 0 && trim($this->partSearch) === '' ? 'low' : 'all');
        $page = $parts->when($show === 'low', fn ($query) => $query->low())->when($show === 'none', fn ($query) => $query->where('qty_on_hand', '<=', 0))
            ->with(['brand', 'unit'])->orderByRaw('case when qty_on_hand <= min_stock then min_stock - qty_on_hand end desc nulls last')->orderBy('name')->orderBy('id')->paginate(25);

        return [
            'parts' => $page, 'counts' => $counts, 'shown' => $show, 'last' => app(ProductHistory::class)->lastPurchases($page->modelKeys()),
            'categories' => PartCategory::filterChoices(ShopSetting::current()->sells_spare_parts ? null : ProductKind::Mobil),
        ];
    }

    public function render(): View
    {
        $part = $this->part();
        $earlier = $part === null ? null : app(PurchasePreview::class)->earlier($part);

        return view('livewire.parts.buy-page', [
            ...$this->partsPurchaseOptions(), 'accounts' => $this->moneyAccounts(), 'part' => $part, 'earlier' => $earlier,
            ...($part === null ? $this->choices() : []),
            'about' => $part === null ? null : $this->about($part, $earlier->first()),
        ])->title(__('menu.parts_buy'));
    }
}
