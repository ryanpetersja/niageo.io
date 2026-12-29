<?php

namespace App\Observers;

use App\Models\Payment;
use App\Services\Game\GameLedger;

/** Every payment recorded is money in on the game ledger (docs/game.md). */
class PaymentObserver
{
    public function __construct(private GameLedger $ledger) {}

    public function created(Payment $payment): void
    {
        $this->ledger->recordPayment($payment);
    }

    public function deleted(Payment $payment): void
    {
        $this->ledger->forgetPayment($payment);
    }
}
