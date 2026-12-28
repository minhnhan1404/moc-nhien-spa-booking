<?php

namespace App\Console\Commands;

use App\Actions\Booking\ExpireStaleBookingsAction;
use Illuminate\Console\Command;

class ExpireStaleBookingsCommand extends Command
{
    protected $signature = 'bookings:expire-stale';

    protected $description = 'Expire overdue pending_payment booking holds and release their slots';

    public function handle(ExpireStaleBookingsAction $action): int
    {
        $count = $action->execute();
        $this->info("Expired {$count} stale booking(s).");

        return self::SUCCESS;
    }
}
