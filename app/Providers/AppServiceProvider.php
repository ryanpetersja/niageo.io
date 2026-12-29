<?php

namespace App\Providers;

use App\Models\Payment;
use App\Models\SubscriptionBill;
use App\Observers\PaymentObserver;
use App\Observers\SubscriptionBillObserver;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Gate::define('manage-settings', fn ($user) => $user->isAdmin());
        Gate::define('manage-users', fn ($user) => $user->isAdmin());

        // The game ledger follows real money (docs/game.md).
        Payment::observe(PaymentObserver::class);
        SubscriptionBill::observe(SubscriptionBillObserver::class);
    }
}
