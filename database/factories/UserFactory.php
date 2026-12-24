<?php

namespace Database\Factories;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'phone' => fake()->unique()->numerify('017########'),
            'password' => static::$password ??= Hash::make('password'),
            'role' => UserRole::Salesman,
            'locale' => 'bn',
            'is_active' => true,
            'remember_token' => Str::random(10),
        ];
    }

    public function owner(): static
    {
        return $this->state(['role' => UserRole::SuperAdmin]);
    }

    public function salesman(): static
    {
        return $this->state(['role' => UserRole::Salesman]);
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }
}
