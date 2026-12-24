<?php

namespace App\Models;

use App\Enums\LogAction;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Append-only. The database refuses updates and deletes.
 */
class ActivityLog extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'action' => LogAction::class,
            'summary_data' => 'array',
            'old_values' => 'array',
            'new_values' => 'array',
            'created_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * The sentence for this row, in the reader's language. A value starting with "trans:" is a text key.
     */
    public function summary(): string
    {
        return __($this->summary_key, array_map(
            fn (mixed $value): mixed => is_string($value) && str_starts_with($value, 'trans:') ? __(substr($value, 6)) : $value,
            $this->summary_data,
        ));
    }
}
