<?php

namespace App\Jobs;

use App\Enums\UserRole;
use App\Mail\PromoCampaignMail;
use App\Models\PromoCampaign;
use App\Models\PromoCampaignLog;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

class SendPromoCampaignMailJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(
        public readonly int $campaignId,
        public readonly int $userId,
    ) {}

    public function handle(): void
    {
        $campaign = PromoCampaign::query()
            ->with(['business', 'voucher'])
            ->find($this->campaignId);

        if ($campaign === null) {
            return;
        }

        $log = PromoCampaignLog::claim($this->campaignId, $this->userId);
        if ($log === null) {
            return;
        }

        $user = User::query()->find($this->userId);
        $isEligible = $user !== null
            && $user->role === UserRole::Customer
            && $user->email_verified_at !== null
            && $user->marketing_opt_in === true
            && ! empty($user->email);

        if (! $isEligible) {
            $log->update([
                'status' => 'skipped',
                'error_message' => 'Khách hàng không còn đủ điều kiện nhận tin khuyến mãi.',
            ]);
            $this->markCampaignSentIfComplete($campaign);

            return;
        }

        $mailerName = config('mail.marketing_mailer') ?: config('mail.default');

        try {
            Mail::mailer($mailerName)
                ->to($user->email)
                ->send(new PromoCampaignMail($campaign, $user));

            $log->update([
                'status' => 'sent',
                'sent_at_utc' => CarbonImmutable::now('UTC'),
                'error_message' => null,
            ]);
        } catch (Throwable $e) {
            // Only remove our own non-sent claim so queue retries can re-attempt safely.
            PromoCampaignLog::query()
                ->whereKey($log->id)
                ->where('status', '!=', 'sent')
                ->delete();

            throw $e;
        }

        $this->markCampaignSentIfComplete($campaign);
    }

    public function failed(Throwable $exception): void
    {
        $log = PromoCampaignLog::query()
            ->where('campaign_id', $this->campaignId)
            ->where('user_id', $this->userId)
            ->first();

        if ($log === null) {
            PromoCampaignLog::query()->create([
                'campaign_id' => $this->campaignId,
                'user_id' => $this->userId,
                'status' => 'failed',
                'error_message' => Str::limit($exception->getMessage(), 250),
            ]);
        } elseif ($log->status !== 'sent') {
            $log->update([
                'status' => 'failed',
                'error_message' => Str::limit($exception->getMessage(), 250),
            ]);
        }

        $campaign = PromoCampaign::query()->find($this->campaignId);
        if ($campaign !== null) {
            $this->markCampaignSentIfComplete($campaign);
        }
    }

    private function markCampaignSentIfComplete(PromoCampaign $campaign): void
    {
        if ($campaign->status === 'sent' || $campaign->total_recipients <= 0) {
            return;
        }

        $processedCount = PromoCampaignLog::query()
            ->where('campaign_id', $campaign->id)
            ->whereIn('status', ['sent', 'skipped', 'failed'])
            ->count();

        if ($processedCount >= $campaign->total_recipients) {
            PromoCampaign::query()
                ->whereKey($campaign->id)
                ->where('status', '!=', 'sent')
                ->update([
                    'status' => 'sent',
                    'sent_at_utc' => CarbonImmutable::now('UTC'),
                ]);
        }
    }
}
