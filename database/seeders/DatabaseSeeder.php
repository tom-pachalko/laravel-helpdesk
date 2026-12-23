<?php

namespace Database\Seeders;

use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Message;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $company = Company::query()->create([
            'name' => 'Acme Support',
        ]);

        User::factory()->admin()->create([
            'name' => 'Demo Admin',
            'email' => 'admin@example.com',
        ]);

        $agent = User::factory()->agent()->create([
            'name' => 'Demo Agent',
            'email' => 'agent@example.com',
        ]);
        $agent->companies()->attach($company);

        $customer = Customer::factory()->create([
            'company_id' => $company->id,
            'name' => 'Demo Customer',
            'email' => 'customer@example.com',
        ]);

        $companyTicket = Ticket::factory()->create([
            'company_id' => $company->id,
            'customer_id' => $customer->id,
            'assignee_id' => $agent->id,
            'subject' => 'Cannot reset password',
            'status' => TicketStatus::Open,
            'priority' => TicketPriority::High,
            'requester_name' => $customer->name,
            'requester_email' => $customer->email,
            'tracking_token' => null,
        ]);

        Message::factory()->create([
            'ticket_id' => $companyTicket->id,
            'customer_id' => $customer->id,
            'user_id' => null,
            'body' => 'I cannot reset my password from the portal.',
        ]);

        Message::factory()->create([
            'ticket_id' => $companyTicket->id,
            'customer_id' => null,
            'user_id' => $agent->id,
            'body' => 'Thanks — we are looking into this.',
            'is_internal' => false,
        ]);

        $generalTicket = Ticket::factory()->companyLess()->create([
            'customer_id' => null,
            'assignee_id' => null,
            'subject' => 'Guest inquiry about billing',
            'status' => TicketStatus::Open,
            'priority' => TicketPriority::Medium,
            'requester_name' => 'Guest User',
            'requester_email' => 'guest@example.com',
        ]);

        Message::factory()->create([
            'ticket_id' => $generalTicket->id,
            'customer_id' => null,
            'user_id' => null,
            'body' => 'How do invoices work for guests?',
        ]);
    }
}
