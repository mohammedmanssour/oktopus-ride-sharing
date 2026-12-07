<?php

namespace Modules\Billing\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Modules\Billing\Enums\LedgerEntryType;
use Modules\Billing\Models\LedgerEntry;

/**
 * The payments of a trip, from the ledger. The trip stores no payment status: the status of its latest
 * payment is the answer (open point 9).
 */
trait HasPayments
{
    /**
     * Every money movement of the trip.
     *
     * @return HasMany<LedgerEntry, $this>
     */
    public function ledgerEntries(): HasMany
    {
        return $this->hasMany(LedgerEntry::class, 'trip_id');
    }

    /**
     * The trip's newest payment; none until the completion.
     *
     * @return HasOne<LedgerEntry, $this>
     */
    public function latestPayment(): HasOne
    {
        return $this->ledgerEntries()->one()->ofMany(
            ['id' => 'max'],
            fn (Builder $entries) => $entries->where('type', LedgerEntryType::Payment),
        );
    }
}
