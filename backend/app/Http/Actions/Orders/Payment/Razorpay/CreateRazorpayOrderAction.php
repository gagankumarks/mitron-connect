<?php

namespace HiEvents\Http\Actions\Orders\Payment\Razorpay;

use HiEvents\Http\Actions\BaseAction;
use HiEvents\Services\Application\Handlers\Order\Payment\Razorpay\CreateRazorpayOrderHandler;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class CreateRazorpayOrderAction extends BaseAction
{
    public function __construct(
        private readonly CreateRazorpayOrderHandler $handler,
    ) {
    }

    public function __invoke(int $eventId, string $orderShortId): JsonResponse
    {
        try {
            $result = $this->handler->handle($orderShortId);
        } catch (Throwable $e) {
            return $this->errorResponse($e->getMessage(), Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return $this->jsonResponse([
            'razorpay_order_id' => $result['razorpay_order_id'],
            'razorpay_key_id'   => $result['razorpay_key_id'],
            'amount'            => $result['amount'],
            'currency'          => $result['currency'],
        ]);
    }
}
