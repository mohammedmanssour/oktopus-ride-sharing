<?php

namespace Modules\Trips\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Billing\Enums\LedgerEntryStatus;
use Modules\Billing\Enums\LedgerEntryType;
use Modules\Trips\Models\Trip;

/**
 * The trips a user requested as a rider.
 */
trait RequestsTrips
{
    /**
     * @return HasMany<Trip, $this>
     */
    public function trips(): HasMany
    {
        return $this->hasMany(Trip::class, 'rider_id');
    }

    /**
     * Whether the rider has an open trip. A rider has one at most: the partial unique index enforces it.
     */
    public function hasOpenTrip(): bool
    {
        return $this->trips->contains(fn (Trip $trip): bool => $trip->status->isOpen());
    }

    /**
     * Whether the rider has an unpaid trip: a trip with a payment in the ledger and no payment that succeeded.
     * A pending payment counts, because the app does not know if the money moved. A trip with no payment in
     * the ledger is not unpaid.
     */
    public function hasUnpaidTrip(): bool
    {
        return $this->trips()
            ->whereHas('ledgerEntries', fn (Builder $entries) => $entries->where('type', LedgerEntryType::Payment))
            ->whereDoesntHave('ledgerEntries', fn (Builder $entries) => $entries
                ->where('type', LedgerEntryType::Payment)
                ->where('status', LedgerEntryStatus::Succeeded))
            ->exists();
    }
}
