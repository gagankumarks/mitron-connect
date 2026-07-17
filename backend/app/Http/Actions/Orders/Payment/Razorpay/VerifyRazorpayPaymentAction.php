<?php

namespace HiEvents\Http\Actions\Orders\Payment\Razorpay;

use HiEvents\Http\Actions\BaseAction;
use HiEvents\Services\Application\Handlers\Order\Payment\Razorpay\VerifyRazorpayPaymentHandler;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class VerifyRazorpayPaymentAction extends BaseAction
{
    public function __construct(
        private readonly VerifyRazorpayPaymentHandler $handler,
    ) {
    }

    public function __invoke(Request $request, int $eventId, string $orderShortId): JsonResponse
    {
        $validated = $request->validate([
            'razorpay_order_id'   => ['required', 'string'],
            'razorpay_payment_id' => ['required', 'string'],
            'razorpay_signature'  => ['required', 'string'],
        ]);

        try {
            $order = $this->handler->handle(
                orderShortId: $orderShortId,
                razorpayOrderId: $validated['razorpay_order_id'],
                razorpayPaymentId: $validated['razorpay_payment_id'],
                razorpaySignature: $validated['razorpay_signature'],
            );
        } catch (Throwable $e) {
            return $this->errorResponse($e->getMessage(), Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return $this->jsonResponse(['data' => $order]);
    }
}
