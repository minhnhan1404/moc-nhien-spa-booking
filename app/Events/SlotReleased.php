<?php

namespace App\Events;

use Carbon\CarbonImmutable;
use Illuminate\Broadcasting\Channel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;

class SlotReleased implements ShouldBroadcast
{
    use Dispatchable;

    public readonly string $date;
    public readonly string $startTime;
    public readonly string $endTime;

    public function __construct(
        public readonly int $staffProfileId,
        CarbonImmutable|string $startAtUtc,
        CarbonImmutable|string $endAtUtc,
        string $timezone = 'Asia/Ho_Chi_Minh',
    ) {
        $startLocal = CarbonImmutable::parse($startAtUtc, 'UTC')->setTimezone($timezone);
        $endLocal = CarbonImmutable::parse($endAtUtc, 'UTC')->setTimezone($timezone);

        $this->date = $startLocal->toDateString();
        $this->startTime = $startLocal->format('H:i');
        $this->endTime = $endLocal->format('H:i');
    }

    /**
     * @return array<int, Channel>
     */
    public function broadcastOn(): array
    {
        return [
            new Channel("slots.{$this->staffProfileId}.{$this->date}"),
        ];
    }

    /**
     * @return array{staff_profile_id: int, date: string, start_time: string, end_time: string, status: string}
     */
    public function broadcastWith(): array
    {
        return [
            'staff_profile_id' => $this->staffProfileId,
            'date' => $this->date,
            'start_time' => $this->startTime,
            'end_time' => $this->endTime,
            'status' => 'available',
        ];
    }
}
