<?php

namespace App\Http\Controllers\Admin;

use App\Enums\MembershipTier;
use App\Enums\UserRole;
use App\Enums\VoucherDiscountType;
use App\Enums\VoucherRedemptionStatus;
use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\Voucher;
use App\Services\VoucherService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class VoucherController extends Controller
{
    public function index(Request $request): Response
    {
        $business = Business::query()->first();
        $timezone = $business?->timezone ?: 'Asia/Ho_Chi_Minh';

        $vouchers = Voucher::query()
            ->when($business !== null, fn ($q) => $q->where('business_id', $business->id))
            ->withCount([
                'redemptions as used_count' => fn ($q) => $q->whereIn('status', [
                    VoucherRedemptionStatus::Reserved->value,
                    VoucherRedemptionStatus::Confirmed->value,
                ]),
            ])
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (Voucher $voucher): array => [
                'id' => $voucher->id,
                'code' => $voucher->code,
                'name' => $voucher->name,
                'description' => $voucher->description ?? '',
                'discount_type' => $voucher->discount_type->value,
                'discount_value' => $voucher->discount_value,
                'max_discount_amount' => $voucher->max_discount_amount,
                'min_order_amount' => $voucher->min_order_amount,
                'usage_limit' => $voucher->usage_limit,
                'used_count' => (int) ($voucher->used_count ?? 0),
                'per_user_limit' => $voucher->per_user_limit,
                'min_tier' => $voucher->min_tier?->value ?? '',
                'min_tier_label' => $voucher->min_tier?->label(),
                'starts_at' => $voucher->starts_at_utc
                    ? CarbonImmutable::instance($voucher->starts_at_utc)->setTimezone($timezone)->format('Y-m-d\TH:i')
                    : '',
                'expires_at' => $voucher->expires_at_utc
                    ? CarbonImmutable::instance($voucher->expires_at_utc)->setTimezone($timezone)->format('Y-m-d\TH:i')
                    : '',
                'starts_at_display' => $voucher->starts_at_utc
                    ? CarbonImmutable::instance($voucher->starts_at_utc)->setTimezone($timezone)->format('H:i d/m/Y')
                    : null,
                'expires_at_display' => $voucher->expires_at_utc
                    ? CarbonImmutable::instance($voucher->expires_at_utc)->setTimezone($timezone)->format('H:i d/m/Y')
                    : null,
                'is_active' => $voucher->is_active,
            ]);

        return Inertia::render('Admin/Vouchers/Index', [
            'vouchers' => $vouchers,
            'canManage' => $request->user()?->role === UserRole::Owner,
            'timezone' => $timezone,
            'tierOptions' => array_map(
                static fn (MembershipTier $t): array => ['value' => $t->value, 'label' => $t->label()],
                MembershipTier::cases()
            ),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $business = Business::query()->firstOrFail();
        $timezone = $business->timezone ?: 'Asia/Ho_Chi_Minh';
        $data = $this->validatePayload($request, null, $timezone);
        $data['business_id'] = $business->id;
        $data['is_active'] = true;

        $voucher = Voucher::query()->create($data);

        return back()->with('success', "Đã tạo voucher {$voucher->code}.");
    }

    public function update(Request $request, Voucher $voucher): RedirectResponse
    {
        $business = Business::query()->firstOrFail();
        $timezone = $business->timezone ?: 'Asia/Ho_Chi_Minh';
        $data = $this->validatePayload($request, $voucher, $timezone);

        $voucher->update($data);

        return back()->with('success', "Đã cập nhật voucher {$voucher->code}.");
    }

    public function toggle(Voucher $voucher): RedirectResponse
    {
        $voucher->update(['is_active' => ! $voucher->is_active]);
        $state = $voucher->is_active ? 'bật' : 'tắt';

        return back()->with('success', "Đã {$state} voucher {$voucher->code}.");
    }

    /**
     * @return array<string, mixed>
     */
    private function validatePayload(Request $request, ?Voucher $voucher, string $timezone): array
    {
        $normalizedCode = VoucherService::normalizeCode(is_string($request->input('code')) ? $request->input('code') : null);
        $request->merge([
            'code' => $normalizedCode,
            'min_tier' => $request->input('min_tier') === '' ? null : $request->input('min_tier'),
            'max_discount_amount' => $request->input('max_discount_amount') === '' ? null : $request->input('max_discount_amount'),
            'usage_limit' => $request->input('usage_limit') === '' ? null : $request->input('usage_limit'),
            'per_user_limit' => $request->input('per_user_limit') === '' ? null : $request->input('per_user_limit'),
            'starts_at' => $request->input('starts_at') === '' ? null : $request->input('starts_at'),
            'expires_at' => $request->input('expires_at') === '' ? null : $request->input('expires_at'),
        ]);

        $discountRules = ['required', 'integer', 'min:1'];
        if ($request->input('discount_type') === VoucherDiscountType::Percent->value) {
            $discountRules[] = 'max:100';
        }

        $validated = $request->validate([
            'code' => [
                'required',
                'string',
                'max:40',
                'regex:/^[A-Z0-9_-]+$/',
                Rule::unique('vouchers', 'code')->ignore($voucher?->id),
            ],
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:1000'],
            'discount_type' => ['required', Rule::enum(VoucherDiscountType::class)],
            'discount_value' => $discountRules,
            'max_discount_amount' => ['nullable', 'integer', 'min:1'],
            'min_order_amount' => ['required', 'integer', 'min:0'],
            'usage_limit' => ['nullable', 'integer', 'min:1'],
            'per_user_limit' => ['nullable', 'integer', 'min:1'],
            'min_tier' => ['nullable', Rule::enum(MembershipTier::class)],
            'starts_at' => ['nullable', 'date'],
            'expires_at' => ['nullable', 'date', ...($request->filled('starts_at') ? ['after:starts_at'] : [])],
        ], [
            'code.required' => 'Vui lòng nhập mã giảm giá.',
            'code.regex' => 'Mã chỉ gồm chữ cái in hoa, số, dấu gạch dưới (_) hoặc gạch ngang (-).',
            'code.unique' => 'Mã giảm giá này đã tồn tại.',
            'name.required' => 'Vui lòng nhập tên chương trình.',
            'discount_value.max' => 'Phần trăm giảm không được vượt quá 100%.',
            'expires_at.after' => 'Thời gian kết thúc phải sau thời gian bắt đầu.',
        ]);

        $isPercent = $validated['discount_type'] === VoucherDiscountType::Percent->value;

        return [
            'code' => $validated['code'],
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
            'discount_type' => $validated['discount_type'],
            'discount_value' => (int) $validated['discount_value'],
            'max_discount_amount' => $isPercent ? ($validated['max_discount_amount'] ?? null) : null,
            'min_order_amount' => (int) $validated['min_order_amount'],
            'usage_limit' => $validated['usage_limit'] ?? null,
            'per_user_limit' => $validated['per_user_limit'] ?? null,
            'min_tier' => $validated['min_tier'] ?? null,
            'starts_at_utc' => ! empty($validated['starts_at'])
                ? CarbonImmutable::parse($validated['starts_at'], $timezone)->utc()
                : null,
            'expires_at_utc' => ! empty($validated['expires_at'])
                ? CarbonImmutable::parse($validated['expires_at'], $timezone)->utc()
                : null,
        ];
    }
}
