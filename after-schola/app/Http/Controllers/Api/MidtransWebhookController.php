<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\MidtransGateway;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Public Midtrans payment notification webhook (authenticated via SHA-512 signature_key). */
class MidtransWebhookController extends Controller
{
    public function __invoke(Request $request, MidtransGateway $gateway): JsonResponse
    {
        $data = $request->validate([
            'order_id' => ['required', 'string', 'max:80'],
            'status_code' => ['required', 'string', 'max:10'],
            'gross_amount' => ['required', 'numeric'],
            'signature_key' => ['required', 'string', 'max:255'],
            'transaction_status' => ['required', 'string', 'max:30'],
            'fraud_status' => ['nullable', 'string', 'max:30'],
            'payment_type' => ['nullable', 'string', 'max:40'],
            'transaction_id' => ['nullable', 'string', 'max:120'],
        ]);

        $tx = $gateway->handleWebhook($data);

        return response()->json([
            'message' => 'Webhook diproses.',
            'order_id' => $tx->order_id,
            'transaction_status' => $tx->transaction_status,
        ]);
    }
}
