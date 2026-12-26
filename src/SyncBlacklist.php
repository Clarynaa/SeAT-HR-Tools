<?php

namespace Clarynaa\Hr;

use Illuminate\Console\Command;

class SyncBlacklist extends Command
{
    protected $signature = 'hr:sync-blacklist';
    protected $description = 'Reconcile the dedicated blacklist squad with current character affiliations';

    public function handle(Blacklist $blacklist): int
    {
        $blacklist->sync();
        $this->info('Blacklist squad reconciled.');

        return self::SUCCESS;
    }
}
