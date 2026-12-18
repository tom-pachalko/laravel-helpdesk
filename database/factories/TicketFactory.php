<?php

namespace Database\Factories;

use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Models\Ticket;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Ticket>
 */
class TicketFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'company_id' => null,
            'customer_id' => null,
            'assignee_id' => null,
            'subject' => fake()->sentence(6),
            'status' => TicketStatus::Open,
            'priority' => TicketPriority::Medium,
            'requester_name' => fake()->name(),
            'requester_email' => fake()->safeEmail(),
            'tracking_token' => (string) Str::uuid(),
        ];
    }

    public function companyLess(): static
    {
        return $this->state(fn (array $attributes) => [
            'company_id' => null,
        ]);
    }
}
