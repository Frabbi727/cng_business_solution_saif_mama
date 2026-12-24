<?php

namespace App\Services;

use App\Enums\LogAction;
use App\Models\ActivityLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class ActivityLogger
{
    private const SECRET_KEYS = ['password', 'password_confirmation', 'current_password', 'remember_token'];

    public function __construct(private OperationRunner $operations) {}

    /**
     * Save one log row. Call it inside the same transaction as the action it describes.
     *
     * @param  array<string, mixed>  $summaryData
     * @param  array<string, mixed>  $old
     * @param  array<string, mixed>  $new
     */
    public function record(
        LogAction $action,
        ?Model $subject,
        string $summaryKey,
        array $summaryData = [],
        array $old = [],
        array $new = [],
        ?string $reason = null,
    ): ActivityLog {
        return ActivityLog::create([
            'user_id' => Auth::id(),
            'action' => $action,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'summary_key' => $summaryKey,
            'summary_data' => $this->withoutSecrets($summaryData),
            'old_values' => $this->withoutSecrets($old),
            'new_values' => $this->withoutSecrets($new),
            'reason' => $reason,
            'ip_address' => request()->ip(),
            'user_agent' => request()->userAgent(),
            'operation_id' => $this->operations->current()?->id,
        ]);
    }

    /**
     * @param  array<array-key, mixed>  $values
     * @return array<array-key, mixed>
     */
    private function withoutSecrets(array $values): array
    {
        $clean = [];

        foreach ($values as $key => $value) {
            if (in_array($key, self::SECRET_KEYS, true)) {
                continue;
            }

            $clean[$key] = is_array($value) ? $this->withoutSecrets($value) : $value;
        }

        return $clean;
    }
}
