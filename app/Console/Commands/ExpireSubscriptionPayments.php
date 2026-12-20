<?php

namespace App\Console\Commands;

use App\Http\Controllers\Api\BillingController;
use Illuminate\Console\Command;

class ExpireSubscriptionPayments extends Command
{
    protected $signature = 'billing:expire-payment-orders';
    protected $description = 'Expire unpaid subscription payment requests after their 24-hour deadline';

    public function handle(BillingController $billing): int
    {
        $result = $billing->expirePendingPayments();
        $this->info("Checked {$result['checked']} payment request(s); expired {$result['expired']}; errors {$result['failed']}.");
        return $result['failed'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
