<?php

namespace App\Observers;

use App\Models\SubscriptionBill;
use App\Services\Game\GameLedger;

/** Marking a bill paid is money out on the game ledger (docs/game.md). */
class SubscriptionBillObserver
{
    public function __construct(private GameLedger $ledger) {}

    public function updated(SubscriptionBill $bill): void
    {
        if ($bill->wasChanged('last_paid_at') && $bill->last_paid_at) {
            $this->ledger->recordBillPayment($bill);
        }
    }
}
