<?php

namespace App\Models;

use App\Enums\UserRole;
use App\Support\PhoneNumber;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

#[Fillable(['name', 'phone', 'password', 'locale'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory;

    public const PASSWORD_RULES = ['required', 'string', 'min:8', 'max:72'];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'locale' => 'bn',
        'is_active' => true,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'role' => UserRole::class,
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return Attribute<string, string>
     */
    protected function phone(): Attribute
    {
        return Attribute::set(fn (string $value): string => PhoneNumber::normalize($value));
    }

    public function isOwner(): bool
    {
        return $this->role === UserRole::SuperAdmin;
    }

    /**
     * Stop a change that would leave the shop without an owner who can log in.
     *
     * Call it inside the transaction that makes the change: the locked rows make a second request wait.
     *
     * @throws ValidationException
     */
    public static function refuseIfLastOwner(int $id): void
    {
        $owners = self::query()->where('role', UserRole::SuperAdmin)->where('is_active', true)->orderBy('id')->lockForUpdate()->pluck('id');

        if ($owners->all() === [$id]) {
            throw ValidationException::withMessages(['user' => __('settings.last_owner')]);
        }
    }

    /**
     * Log this user out everywhere, and forget "keep me logged in".
     */
    public function endSessions(?string $except = null): void
    {
        DB::table('sessions')->where('user_id', $this->id)->when($except, fn ($query) => $query->where('id', '!=', $except))->delete();
        $this->forceFill(['remember_token' => Str::random(60)])->save();
    }
}
