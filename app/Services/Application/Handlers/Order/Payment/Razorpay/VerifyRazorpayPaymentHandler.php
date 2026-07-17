<?php

namespace HiEvents\Services\Application\Handlers\Order\Payment\Razorpay;

use HiEvents\DomainObjects\Enums\PaymentProviders;
use HiEvents\DomainObjects\Generated\OrderDomainObjectAbstract;
use HiEvents\DomainObjects\OrderDomainObject;
use HiEvents\DomainObjects\Status\OrderPaymentStatus;
use HiEvents\DomainObjects\Status\OrderStatus;
use HiEvents\Repository\Interfaces\OrderRepositoryInterface;
use HiEvents\Services\Domain\Mail\SendOrderDetailsService;
use HiEvents\Repository\Interfaces\EventRepositoryInterface;
use HiEvents\DomainObjects\OrganizerDomainObject;
use HiEvents\DomainObjects\EventSettingDomainObject;
use HiEvents\Repository\Eloquent\Value\Relationship;
use HiEvents\DomainObjects\AttendeeDomainObject;
use HiEvents\DomainObjects\OrderItemDomainObject;
use HiEvents\DomainObjects\Status\AttendeeStatus;
use HiEvents\Repository\Interfaces\AttendeeRepositoryInterface;
use RuntimeException;
use Throwable;

/**
 * Verifies the Razorpay HMAC-SHA256 signature and marks the Hi.Events order as COMPLETE.
 *
 * Security: The signature is computed as
 *     HMAC-SHA256(razorpay_order_id + "|" + razorpay_payment_id, key_secret)
 * This must match the `razorpay_signature` from the Razorpay SDK callback.
 */
class VerifyRazorpayPaymentHandler
{
    public function __construct(
        private readonly OrderRepositoryInterface  $orderRepository,
        private readonly AttendeeRepositoryInterface $attendeeRepository,
        private readonly EventRepositoryInterface  $eventRepository,
        private readonly SendOrderDetailsService   $sendOrderDetailsService,
    ) {
    }

    /**
     * @throws Throwable
     */
    public function handle(
        string $orderShortId,
        string $razorpayOrderId,
        string $razorpayPaymentId,
        string $razorpaySignature,
    ): OrderDomainObject {
        $keySecret = config('services.razorpay.key_secret');

        if (empty($keySecret)) {
            throw new RuntimeException(
                'Razorpay key secret is not configured. Set RAZORPAY_KEY_SECRET in .env'
            );
        }

        // --- Signature Verification (security-critical) ---
        $expectedSignature = hash_hmac(
            'sha256',
            $razorpayOrderId . '|' . $razorpayPaymentId,
            $keySecret,
        );

        if (!hash_equals($expectedSignature, $razorpaySignature)) {
            throw new RuntimeException('Razorpay signature verification failed. Payment rejected.');
        }

        // --- Load and update the order ---
        /** @var OrderDomainObject|null $order */
        $order = $this->orderRepository
            ->loadRelation(OrderItemDomainObject::class)
            ->loadRelation(AttendeeDomainObject::class)
            ->findFirstWhere(['short_id' => $orderShortId]);

        if ($order === null) {
            throw new RuntimeException("Order '$orderShortId' not found.");
        }

        // Mark order as COMPLETE + record Razorpay as the payment provider
        $this->orderRepository->updateFromArray($order->getId(), [
            OrderDomainObjectAbstract::STATUS         => OrderStatus::COMPLETED->name,
            OrderDomainObjectAbstract::PAYMENT_STATUS => OrderPaymentStatus::PAYMENT_RECEIVED->name,
            OrderDomainObjectAbstract::PAYMENT_PROVIDER => PaymentProviders::RAZORPAY->value,
        ]);

        // Activate all attendees that were waiting for payment
        $this->attendeeRepository->updateWhere(
            attributes: ['status' => AttendeeStatus::ACTIVE->name],
            where: [
                'order_id' => $order->getId(),
                'status'   => AttendeeStatus::AWAITING_PAYMENT->name,
            ],
        );

        // Reload the updated order with relationships for the response
        $updatedOrder = $this->orderRepository
            ->loadRelation(OrderItemDomainObject::class)
            ->loadRelation(AttendeeDomainObject::class)
            ->findById($order->getId());

        // Send confirmation email
        try {
            $event = $this->eventRepository
                ->loadRelation(new Relationship(OrganizerDomainObject::class, name: 'organizer'))
                ->loadRelation(new Relationship(EventSettingDomainObject::class))
                ->findById($order->getEventId());

            $this->sendOrderDetailsService->sendCustomerOrderSummary(
                order: $updatedOrder,
                event: $event,
                organizer: $event->getOrganizer(),
                eventSettings: $event->getEventSettings(),
                invoice: null,
            );
        } catch (Throwable) {
            // Email failure should not roll back the payment confirmation
        }

        return $updatedOrder;
    }
}
