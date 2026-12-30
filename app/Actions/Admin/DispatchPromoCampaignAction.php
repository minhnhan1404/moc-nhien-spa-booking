<?php

namespace App\Actions\Admin;

use App\Jobs\SendPromoCampaignMailJob;
use App\Models\PromoCampaign;
use App\Services\PromoAudienceService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class DispatchPromoCampaignAction
{
    public function __construct(
        private readonly PromoAudienceService $audienceService,
    ) {}

    public function execute(int $campaignId): PromoCampaign
    {
        return DB::transaction(function () use ($campaignId): PromoCampaign {
            $campaign = PromoCampaign::query()
                ->whereKey($campaignId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($campaign->status !== 'draft') {
                throw new RuntimeException('Chiến dịch đã được đưa vào hàng đợi hoặc đã gửi.');
            }

            $audienceQuery = $this->audienceService->eligibleQuery(
                $campaign->inactive_days,
                $campaign->min_tier
            );

            $totalRecipients = (clone $audienceQuery)->count();
            if ($totalRecipients === 0) {
                throw new RuntimeException('Hiện không có khách hàng nào đủ điều kiện nhận chiến dịch này.');
            }

            $campaign->update([
                'status' => 'queued',
                'total_recipients' => $totalRecipients,
                'queued_at_utc' => CarbonImmutable::now('UTC'),
            ]);

            $queueName = (string) (config('mail.marketing_queue') ?: 'default');
            $inactiveDays = $campaign->inactive_days;
            $minTier = $campaign->min_tier;
            $audienceService = $this->audienceService;

            DB::afterCommit(static function () use ($campaign, $queueName, $inactiveDays, $minTier, $audienceService): void {
                $audienceService->eligibleQuery($inactiveDays, $minTier)
                    ->select('id')
                    ->orderBy('id')
                    ->chunkById(100, static function ($users) use ($campaign, $queueName): void {
                        foreach ($users as $user) {
                            SendPromoCampaignMailJob::dispatch($campaign->id, $user->id)
                                ->onQueue($queueName);
                        }
                    });
            });

            return $campaign->fresh();
        });
    }
}
