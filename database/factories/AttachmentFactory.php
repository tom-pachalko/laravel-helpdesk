<?php

namespace Database\Factories;

use App\Models\Attachment;
use App\Models\Ticket;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Attachment>
 */
class AttachmentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'ticket_id' => Ticket::factory(),
            'message_id' => null,
            'disk' => 'local',
            'path' => 'tickets/'.fake()->uuid().'/file.pdf',
            'original_name' => 'file.pdf',
            'mime' => 'application/pdf',
            'size' => fake()->numberBetween(100, 10_000),
        ];
    }
}
