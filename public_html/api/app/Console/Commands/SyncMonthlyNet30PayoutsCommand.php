<?php

namespace App\Console\Commands;

use App\Services\MonthlyPayoutLedgerService;
use Illuminate\Console\Command;

class SyncMonthlyNet30PayoutsCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'payouts:sync-monthly-net30';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Synchronize all monthly My ID Net-30/Net-60 payout cycles, holds, and Extra Earn totals';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $this->info('Synchronizing monthly Net-30/Net-60 payout cycles...');

        $summary = MonthlyPayoutLedgerService::syncMonthlyCycles();

        $this->table(
            ['Metric', 'Value'],
            [
                ['Synced Monthly Cycles', (string) $summary['synced_cycles']],
                ['My IDs Processed', (string) $summary['my_ids_processed']],
                ['Timestamp (UTC)', (string) $summary['as_of_utc']],
            ]
        );

        $this->info('Monthly Net-30/Net-60 synchronization complete.');

        return self::SUCCESS;
    }
}
