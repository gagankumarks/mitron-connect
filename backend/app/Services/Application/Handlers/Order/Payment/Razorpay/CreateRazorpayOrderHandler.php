<?php

namespace HiEvents\Services\Application\Handlers\Order\Payment\Razorpay;

use HiEvents\DomainObjects\OrderDomainObject;
use HiEvents\Repositories\Interfaces\OrderRepositoryInterface;
use RuntimeException;

/**
 * Creates a Razorpay Order on the Razorpay API and returns the order_id + key_id
 * so the Flutter SDK can open the checkout sheet.
 *
 * Razorpay requires amounts in the SMALLEST currency unit (paise for INR).
 * Hi.Events already stores prices in smallest units, so no conversion needed.
 */
class CreateRazorpayOrderHandler
{
    public function __construct(
        private readonly OrderRepositoryInterface $orderRepository,
    ) {
    }

    public function handle(string $orderShortId): array
    {
        $keyId     = config('services.razorpay.key_id');
        $keySecret = config('services.razorpay.key_secret');

        if (empty($keyId) || empty($keySecret)) {
            throw new RuntimeException(
                'Razorpay is not configured. Please set RAZORPAY_KEY_ID and RAZORPAY_KEY_SECRET in .env'
            );
        }

        /** @var OrderDomainObject|null $order */
        $order = $this->orderRepository->findFirstWhere(['short_id' => $orderShortId]);

        if ($order === null) {
            throw new RuntimeException("Order '$orderShortId' not found.");
        }

        // totalGross is already in the smallest unit (paise). Razorpay expects integer paise.
        $amountInPaise = (int) round(($order->getTotalGross() ?? 0));

        if ($amountInPaise <= 0) {
            throw new RuntimeException('Cannot create a Razorpay order for a zero-amount order.');
        }

        // Call the Razorpay Orders API directly via cURL
        // (avoids requiring the composer package if not installed yet)
        $currency = strtoupper($order->getCurrency() ?? 'INR');

        $payload = json_encode([
            'amount'          => $amountInPaise,
            'currency'        => $currency,
            'receipt'         => $orderShortId,
            'payment_capture' => 1,  // auto-capture
        ]);

        $ch = curl_init('https://api.razorpay.com/v1/orders');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $payload,
            CURLOPT_USERPWD        => "$keyId:$keySecret",
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
            CURLOPT_TIMEOUT        => 30,
        ]);

        $responseBody = curl_exec($ch);
        $httpCode     = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError    = curl_error($ch);
        curl_close($ch);

        if ($curlError) {
            throw new RuntimeException("Razorpay API connection failed: $curlError");
        }

        $response = json_decode($responseBody, true);

        if ($httpCode !== 200 || empty($response['id'])) {
            $errorDesc = $response['error']['description'] ?? $responseBody;
            throw new RuntimeException("Razorpay order creation failed: $errorDesc");
        }

        return [
            'razorpay_order_id' => $response['id'],
            'razorpay_key_id'   => $keyId,
            'amount'            => $amountInPaise,
            'currency'          => $currency,
        ];
    }
}
