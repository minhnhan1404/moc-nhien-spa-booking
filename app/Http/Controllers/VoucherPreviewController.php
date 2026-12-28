<?php

namespace App\Http\Controllers;

use App\Models\Service;
use App\Models\Voucher;
use App\Services\VoucherService;
use App\Support\PhoneNumber;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

class VoucherPreviewController extends Controller
{
    public function __invoke(Request $request, VoucherService $voucherService): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:40'],
            'service_id' => ['required', 'integer', 'exists:services,id'],
            'customer_phone' => ['nullable', 'string', 'max:32'],
        ], [
            'code.required' => 'Vui lòng nhập mã giảm giá.',
        ]);

        $code = VoucherService::normalizeCode($validated['code']);
        $service = Service::query()->where('is_active', true)->findOrFail($validated['service_id']);
        $voucher = Voucher::query()
            ->where('business_id', $service->business_id)
            ->where('code', $code)
            ->first();

        if ($voucher === null) {
            return response()->json([
                'valid' => false,
                'message' => 'Mã giảm giá không tồn tại.',
            ], 422);
        }

        $cleanPhone = PhoneNumber::clean($validated['customer_phone'] ?? null);
        $normalizedPhone = is_string($cleanPhone) && preg_match(PhoneNumber::VN_REGEX, $cleanPhone)
            ? PhoneNumber::normalizeLocal($cleanPhone)
            : null;

        $subtotal = $service->price;

        try {
            $discount = $voucherService->evaluate(
                $voucher,
                $subtotal,
                $request->user(),
                $normalizedPhone,
                CarbonImmutable::now('UTC'),
                isPreview: true
            );
        } catch (RuntimeException $e) {
            return response()->json([
                'valid' => false,
                'message' => $e->getMessage(),
            ], 422);
        }

        $total = max(0, $subtotal - $discount);
        $deposit = min($service->computeDepositAmount(), $total);

        return response()->json([
            'valid' => true,
            'code' => $voucher->code,
            'name' => $voucher->name,
            'subtotal_amount' => $subtotal,
            'discount_amount' => $discount,
            'total_amount' => $total,
            'deposit_amount' => $deposit,
            'message' => 'Áp dụng mã giảm giá thành công.',
        ]);
    }
}
