<?php

namespace App\Console\Commands;

use App\Enums\BookingStatus;
use App\Jobs\SendBookingReminderJob;
use App\Models\Booking;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

class SendBookingRemindersCommand extends Command
{
    protected $signature = 'bookings:send-reminders';

    protected $description = 'Queue 24h and 2h reminder emails for confirmed bookings';

    public function handle(): int
    {
        $nowUtc = CarbonImmutable::now('UTC');

        $windows = [
            'reminder_24h' => [$nowUtc->addHours(23)->subMinutes(30), $nowUtc->addHours(24)->addMinutes(30)],
            'reminder_2h' => [$nowUtc->addHour()->addMinutes(30), $nowUtc->addHours(2)->addMinutes(30)],
        ];

        $dispatched = 0;

        foreach ($windows as $type => [$fromUtc, $toUtc]) {
            $bookings = Booking::query()
                ->where('status', BookingStatus::Confirmed->value)
                ->whereNotNull('customer_email')
                ->where('customer_email', '!=', '')
                ->whereBetween('start_at_utc', [$fromUtc, $toUtc])
                ->whereDoesntHave('notificationLogs', fn ($q) => $q->where('type', $type))
                ->get(['id']);

            foreach ($bookings as $booking) {
                SendBookingReminderJob::dispatch($booking->id, $type);
                $dispatched++;
            }
        }

        $this->info("Dispatched {$dispatched} reminder job(s).");

        return self::SUCCESS;
    }
}
