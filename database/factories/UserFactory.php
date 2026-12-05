<?php

namespace Database\Factories;

use App\Models\OwnerVerification;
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
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
            // Visitors by default; use ->owner() or ->admin() for the other roles
            'role' => 'user',
        ];
    }

    // A business owner (not yet verified)
    public function owner(): static
    {
        return $this->state(['role' => 'owner']);
    }

    // A business owner whose business an admin has verified (can manage places)
    public function verifiedOwner(): static
    {
        return $this->owner()->afterCreating(function (User $user) {
            $verification = new OwnerVerification([
                'business_name' => $user->name . ' Business',
                'business_address' => 'Calauan, Laguna',
                'business_phone' => '0917 000 0000',
                'applicant_role' => 'owner',
                'registration_type' => 'dti',
                'registration_number' => 'DTI-' . $user->id,
            ]);
            $verification->forceFill(['user_id' => $user->id, 'status' => OwnerVerification::STATUS_APPROVED])->save();
        });
    }

    public function admin(): static
    {
        return $this->state(['role' => 'admin']);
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
