<?php

namespace App\Models;

use App\Enums\Role;
use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use Database\Factories\TicketFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property TicketStatus $status
 * @property TicketPriority $priority
 */
#[Fillable([
    'customer_id',
    'assignee_id',
    'subject',
    'status',
    'priority',
    'requester_name',
    'requester_email',
    'tracking_token',
])]
class Ticket extends Model
{
    /** @use HasFactory<TicketFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => TicketStatus::class,
            'priority' => TicketPriority::class,
        ];
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }

    /**
     * @return HasMany<Message, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    /**
     * @return HasMany<Attachment, $this>
     */
    public function attachments(): HasMany
    {
        return $this->hasMany(Attachment::class);
    }

    /**
     * @return HasMany<TicketEvent, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(TicketEvent::class);
    }

    public function resolvedCompanyId(): ?int
    {
        if ($this->customer_id === null) {
            return null;
        }

        $this->loadMissing('customer');

        return $this->customer?->company_id;
    }

    /**
     * @param  Builder<Ticket>  $query
     */
    public function scopeOpen(Builder $query): void
    {
        $query->whereIn('status', [
            TicketStatus::Open,
            TicketStatus::InProgress,
            TicketStatus::WaitingCustomer,
        ]);
    }

    /**
     * @param  Builder<Ticket>  $query
     */
    public function scopeClosed(Builder $query): void
    {
        $query->whereIn('status', [
            TicketStatus::Resolved,
            TicketStatus::Closed,
        ]);
    }

    /**
     * @param  Builder<Ticket>  $query
     */
    public function scopeVisibleTo(Builder $query, User $staff): void
    {
        if ($staff->role === Role::Admin) {
            return;
        }

        $companyIds = $staff->companies()->select('companies.id');

        $query->where(function (Builder $q) use ($companyIds): void {
            $q->whereNull('customer_id')
                ->orWhereHas('customer', function (Builder $customerQuery) use ($companyIds): void {
                    $customerQuery->whereNull('company_id')
                        ->orWhereIn('company_id', $companyIds);
                });
        });
    }
}
