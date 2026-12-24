<?php

namespace App\Models;

use App\Enums\AccountCode;
use App\Enums\AccountType;
use App\Services\OperationRunner;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * An account in the books.
 */
class Account extends Model
{
    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['type' => AccountType::class];
    }

    public static function fixed(AccountCode $code): self
    {
        return once(fn (): self => self::query()->where('code', $code->value)->sole());
    }

    /**
     * Add an account with the next free code in a range. Call it inside a transaction.
     */
    public static function addInRange(int $first, int $last, string $name, AccountType $type): self
    {
        OperationRunner::lock();

        $highest = self::query()->whereBetween('code', [(string) $first, (string) $last])->max('code');
        $code = $highest === null ? $first : (int) $highest + 1;

        if ($code > $last) {
            throw new LogicException("No free account code between {$first} and {$last}.");
        }

        return self::query()->create(['code' => (string) $code, 'name' => $name, 'type' => $type]);
    }

    /**
     * The name for the reader's language. Accounts the owner added keep the owner's words.
     */
    public function label(): string
    {
        return AccountCode::tryFrom($this->code) === null ? $this->name : __('accounts.'.$this->code);
    }
}
