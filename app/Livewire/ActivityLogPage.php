<?php

namespace App\Livewire;

use App\Enums\LogAction;
use App\Livewire\Concerns\OwnerOnly;
use App\Livewire\Concerns\WithFilters;
use App\Models\ActivityLog;
use App\Models\User;
use App\Support\BanglaText;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Arr;
use Livewire\Attributes\Url;
use Livewire\Component;

class ActivityLogPage extends Component
{
    use OwnerOnly, WithFilters;

    private const NOBODY = 'none';

    #[Url]
    public string $userId = '';

    #[Url]
    public string $action = '';

    #[Url]
    public string $itemType = '';

    #[Url]
    public string $search = '';

    /**
     * @return Builder<ActivityLog>
     */
    private function query(): Builder
    {
        $query = ActivityLog::query()->with('user');
        $this->filterDates($query, 'created_at');

        if ($this->userId === self::NOBODY) {
            $query->whereNull('user_id');
        } elseif ($this->userId !== '') {
            $query->where('user_id', (int) $this->userId);
        }

        return $query
            ->when($this->action !== '', fn (Builder $query) => $query->where('action', $this->action))
            ->when($this->itemType !== '', fn (Builder $query) => $query->where('subject_type', $this->itemType))
            ->when(trim($this->search) !== '', fn (Builder $query) => $this->search($query, BanglaText::normalize(trim($this->search))));
    }

    /**
     * Rows store a text key and its values, so look in the values and in the sentences of the current language.
     *
     * @param  Builder<ActivityLog>  $query
     */
    private function search(Builder $query, string $words): void
    {
        $like = '%'.addcslashes($words, '%_\\').'%';
        $sentences = collect(Arr::dot(['log' => __('log')]))
            ->filter(fn (string $sentence): bool => mb_stripos(BanglaText::normalize($sentence), $words) !== false)
            ->keys();

        $query->where(function (Builder $query) use ($like, $sentences): void {
            $query->whereIn('summary_key', $sentences)->orWhereLike('reason', $like)->orWhereLike('ip_address', $like);

            foreach (['summary_data', 'old_values', 'new_values'] as $column) {
                $query->orWhereRaw("exists (select 1 from jsonb_each_text(case jsonb_typeof({$column}) when 'object' then {$column} else '{}' end) as pair where pair.value ilike ?)", [$like]);
            }
        });
    }

    public function render(): View
    {
        return view('livewire.activity-log-page', [
            'logs' => $this->page($this->query(), 'created_at'),
            'users' => ['' => __('filters.all'), self::NOBODY => __('filters.nobody')] + User::query()->orderBy('name')->orderBy('id')->pluck('name', 'id')->all(),
            'actions' => ['' => __('filters.all')] + collect(LogAction::cases())->mapWithKeys(fn (LogAction $action): array => [$action->value => $action->label()])->all(),
            'itemTypes' => ['' => __('filters.all')] + collect(array_keys(Relation::morphMap()))->mapWithKeys(fn (string $type): array => [$type => __('enums.item_type.'.$type)])->all(),
        ])->title(__('menu.activity'));
    }
}
