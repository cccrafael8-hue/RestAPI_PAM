<?php

namespace App\Http\Controllers\Api\V1\Customer;

use App\Http\Controllers\Controller;
use App\Http\Requests\Customer\CheckoutPreviewRequest;
use App\Http\Requests\Customer\StoreCheckoutRequest;
use App\Http\Resources\CheckoutOrderResource;
use App\Services\Order\CheckoutService;
use Illuminate\Http\JsonResponse;

class CheckoutController extends Controller
{
    public function __construct(
        private readonly CheckoutService $checkoutService,
    ) {
    }

    public function preview(CheckoutPreviewRequest $request): JsonResponse
    {
        $summary = $this->checkoutService->preview(
            $request->user(),
            $request->validated(),
        );

        return response()->json([
            'success' => true,
            'data' => $summary,
        ]);
    }

    public function store(StoreCheckoutRequest $request): JsonResponse
    {
        $result = $this->checkoutService->createOrder(
            $request->user(),
            $request->validated(),
        );

        if ($result['conflict']) {
            return response()->json([
                'success' => false,
                'message' => $result['message'],
                'errors' => [
                    'adjustments' => $result['adjustments'],
                ],
            ], 409);
        }

        return response()->json([
            'success' => true,
            'message' => 'Pesanan berhasil dibuat. Silakan lanjutkan pembayaran.',
            'data' => new CheckoutOrderResource($result['order']),
        ], 201);
    }
}