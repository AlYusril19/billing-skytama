<?php

namespace Database\Factories;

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
            'master_user_id' => fake()->unique()->numberBetween(1, 9_999_999),
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
            // Default test: superadmin Gudang (akses penuh, lihat Gate::before).
            // Test hak akses memakai ->withoutAccess() / ->withBillingRole().
            'role' => 'superadmin',
            'status' => 'aktif',
        ];
    }

    /** User Gudang biasa tanpa role Billing. */
    public function withoutAccess(): static
    {
        return $this->state(fn () => ['role' => 'staff']);
    }

    /** User Gudang biasa dengan role Billing tertentu (role harus sudah ada). */
    public function withBillingRole(string ...$roles): static
    {
        return $this->withoutAccess()->afterCreating(fn (User $user) => $user->assignRole($roles));
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }
}
