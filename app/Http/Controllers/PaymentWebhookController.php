<?php

namespace App\Http\Controllers;

use App\Actions\Payment\ProcessPaymentWebhookAction;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

// shortcut: Mock webhook parser cho P4-03, thay bang PayOS/VNPay webhook verify sau
class PaymentWebhookController extends Controller
{
    public function handleMock(Request $request, ProcessPaymentWebhookAction $action): JsonResponse
    {
        $secret = (string) config('services.payments.mock_webhook_secret', '');
        $signature = (string) $request->header('X-Webhook-Signature', '');

        if ($secret === '' || $signature === '') {
            return response()->json(['message' => 'Missing webhook signature.'], 401);
        }

        $expected = hash_hmac('sha256', $request->getContent(), $secret);
        if (! hash_equals($expected, $signature)) {
            return response()->json(['message' => 'Invalid webhook signature.'], 401);
        }

        $validated = $request->validate([
            'event_id' => ['required', 'string', 'max:128'],
            'booking_code' => ['required', 'string', 'max:32'],
            'gateway_ref' => ['required', 'string', 'max:128'],
            'amount' => ['required', 'integer', 'min:0'],
            'status' => ['required', 'in:succeeded,failed'],
        ]);

        $result = $action->execute([
            ...$validated,
            'provider' => 'mock',
        ]);

        return response()->json([
            'outcome' => $result['outcome'],
            'booking_status' => $result['booking_status'] ?? null,
        ], $result['http_status']);
    }
}
