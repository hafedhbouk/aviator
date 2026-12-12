<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\CustomerAccountStatus;
use App\Enums\CustomerLinkStatus;
use App\Models\Customer;
use App\Models\CustomerAccount;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<CustomerAccount>
 */
class CustomerAccountFactory extends Factory
{
    protected static ?string $password;

    /**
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
            'status' => CustomerAccountStatus::Active,
            'link_status' => CustomerLinkStatus::None,
            'terms_accepted_at' => now(),
        ];
    }

    /**
     * Compte rattaché à une fiche client, vérifié par l'agence.
     */
    public function linked(?Customer $customer = null): static
    {
        return $this->state(fn (): array => [
            'customer_id' => $customer->id ?? Customer::factory(),
            'link_status' => CustomerLinkStatus::Verified,
        ]);
    }

    public function closed(): static
    {
        return $this->state(fn (): array => ['status' => CustomerAccountStatus::Closed]);
    }
}
