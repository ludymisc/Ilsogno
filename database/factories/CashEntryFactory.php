<?php

namespace Database\Factories;

use App\Models\CashEntry;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CashEntry>
 */
class CashEntryFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $type = fake()->randomElement([CashEntry::TYPE_INCOME, CashEntry::TYPE_EXPENSE]);

        return [
            'entry_date' => now()->toDateString(),
            'type' => $type,
            'category' => fake()->randomElement(CashEntry::CATEGORIES[$type]),
            'description' => fake()->optional()->sentence(3),
            'amount' => fake()->numberBetween(10000, 500000),
            'user_id' => fn () => User::query()->create([
                'name' => fake()->name(),
                'email' => fake()->unique()->safeEmail(),
                'password' => 'password',
                'role' => 'owner',
            ])->id,
        ];
    }

    public function income(?string $category = null): static
    {
        return $this->state(fn () => [
            'type' => CashEntry::TYPE_INCOME,
            'category' => $category ?? CashEntry::CATEGORY_OTHER_INCOME,
        ]);
    }

    public function expense(?string $category = null): static
    {
        return $this->state(fn () => [
            'type' => CashEntry::TYPE_EXPENSE,
            'category' => $category ?? CashEntry::CATEGORIES[CashEntry::TYPE_EXPENSE][0],
        ]);
    }
}
