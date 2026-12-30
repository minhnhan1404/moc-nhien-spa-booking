<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Admin\DispatchPromoCampaignAction;
use App\Enums\MembershipTier;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\PromoCampaign;
use App\Models\Voucher;
use App\Services\PromoAudienceService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

class PromoCampaignController extends Controller
{
    public function index(Request $request): Response
    {
        $business = Business::query()->first();
        $timezone = $business?->timezone ?: 'Asia/Ho_Chi_Minh';

        $campaigns = PromoCampaign::query()
            ->when($business !== null, fn ($q) => $q->where('business_id', $business->id))
            ->with('voucher:id,code,name')
            ->withCount([
                'logs as sent_count' => fn ($q) => $q->where('status', 'sent'),
                'logs as skipped_count' => fn ($q) => $q->where('status', 'skipped'),
                'logs as failed_count' => fn ($q) => $q->where('status', 'failed'),
            ])
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (PromoCampaign $campaign): array => [
                'id' => $campaign->id,
                'title' => $campaign->title,
                'subject' => $campaign->subject,
                'body' => $campaign->body,
                'voucher_code' => $campaign->voucher?->code,
                'voucher_name' => $campaign->voucher?->name,
                'inactive_days' => $campaign->inactive_days,
                'min_tier' => $campaign->min_tier?->value,
                'min_tier_label' => $campaign->min_tier?->label(),
                'status' => $campaign->status,
                'total_recipients' => $campaign->total_recipients,
                'sent_count' => (int) ($campaign->sent_count ?? 0),
                'skipped_count' => (int) ($campaign->skipped_count ?? 0),
                'failed_count' => (int) ($campaign->failed_count ?? 0),
                'sent_at_display' => $campaign->sent_at_utc
                    ? CarbonImmutable::instance($campaign->sent_at_utc)->setTimezone($timezone)->format('H:i d/m/Y')
                    : null,
                'queued_at_display' => $campaign->queued_at_utc
                    ? CarbonImmutable::instance($campaign->queued_at_utc)->setTimezone($timezone)->format('H:i d/m/Y')
                    : null,
            ]);

        $activeVouchers = Voucher::query()
            ->when($business !== null, fn ($q) => $q->where('business_id', $business->id))
            ->where('is_active', true)
            ->orderBy('code')
            ->get(['id', 'code', 'name'])
            ->map(fn (Voucher $v): array => ['id' => $v->id, 'code' => $v->code, 'name' => $v->name])
            ->values()
            ->all();

        return Inertia::render('Admin/Campaigns/Index', [
            'campaigns' => $campaigns,
            'activeVouchers' => $activeVouchers,
            'canManage' => $request->user()?->role === UserRole::Owner,
            'tierOptions' => array_map(
                static fn (MembershipTier $t): array => ['value' => $t->value, 'label' => $t->label()],
                MembershipTier::cases()
            ),
        ]);
    }

    public function previewCount(Request $request, PromoAudienceService $audienceService): JsonResponse
    {
        $rawTier = $request->query('min_tier');
        $minTier = is_string($rawTier) && $rawTier !== '' ? MembershipTier::tryFrom($rawTier) : null;
        $inactiveDays = max(0, min(365, (int) $request->query('inactive_days', 14)));

        return response()->json([
            'count' => $audienceService->eligibleQuery($inactiveDays, $minTier)->count(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $business = Business::query()->firstOrFail();

        $request->merge([
            'voucher_id' => $request->input('voucher_id') === '' ? null : $request->input('voucher_id'),
            'min_tier' => $request->input('min_tier') === '' ? null : $request->input('min_tier'),
        ]);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'subject' => ['required', 'string', 'max:180'],
            'body' => ['required', 'string', 'max:5000'],
            'voucher_id' => ['nullable', 'integer', Rule::exists('vouchers', 'id')->where('business_id', $business->id)],
            'inactive_days' => ['required', 'integer', 'min:0', 'max:365'],
            'min_tier' => ['nullable', Rule::enum(MembershipTier::class)],
        ], [
            'title.required' => 'Vui lòng nhập tên chiến dịch.',
            'subject.required' => 'Vui lòng nhập tiêu đề email.',
            'body.required' => 'Vui lòng nhập nội dung email.',
            'inactive_days.min' => 'Số ngày vắng mặt không hợp lệ.',
        ]);

        $campaign = PromoCampaign::query()->create([
            'business_id' => $business->id,
            'title' => $validated['title'],
            'subject' => $validated['subject'],
            'body' => $validated['body'],
            'voucher_id' => $validated['voucher_id'] ?? null,
            'inactive_days' => (int) $validated['inactive_days'],
            'min_tier' => $validated['min_tier'] ?? null,
            'status' => 'draft',
            'total_recipients' => 0,
            'created_by' => $request->user()?->id,
        ]);

        return back()->with('success', "Đã tạo chiến dịch nháp \"{$campaign->title}\".");
    }

    public function send(PromoCampaign $campaign, DispatchPromoCampaignAction $action): RedirectResponse
    {
        try {
            $updated = $action->execute($campaign->id);
        } catch (RuntimeException $e) {
            return back()->withErrors(['campaign' => $e->getMessage()]);
        }

        return back()->with('success', "Đã đưa chiến dịch \"{$updated->title}\" vào hàng đợi gửi tới {$updated->total_recipients} khách hàng.");
    }
}
