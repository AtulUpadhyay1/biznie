<?php

namespace App\Console\Commands;

use App\Services\Calls\SellerCallService;
use Illuminate\Console\Command;

/**
 * Rings sellers who have not priced a live RFQ (Setting → AI Call to Seller)
 * and collects the results of calls whose webhook has not arrived.
 */
class CallPendingSellers extends Command
{
    protected $signature = 'biznie:call-sellers';

    protected $description = 'Call sellers who have not entered a price on a live RFQ';

    public function handle(SellerCallService $calls): int
    {
        // Results first: a call that is over must not wait on new ones dialling.
        $this->info('Results collected: ' . $calls->pollResults() . '.');
        $this->info('Calls placed: ' . $calls->callDueSellers() . '.');

        return self::SUCCESS;
    }
}
