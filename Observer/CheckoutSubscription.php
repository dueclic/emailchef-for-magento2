<?php
declare(strict_types=1);

namespace Dueclic\Emailchef\Observer;

use Dueclic\Emailchef\Model\Settings;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Newsletter\Model\SubscriptionManagerInterface;
use Magento\Store\Model\StoreManagerInterface;
use Psr\Log\LoggerInterface;

class CheckoutSubscription implements ObserverInterface
{
    public function __construct(
        private Settings $settings,
        private StoreManagerInterface $stores,
        private SubscriptionManagerInterface $subscriptions,
        private LoggerInterface $logger
    ) {
    }

    public function execute(Observer $observer): void
    {
        if (!$observer->getEvent()->getQuote()->getData('emailchef_subscribe')) {
            return;
        }
        $order = $observer->getEvent()->getOrder();
        $storeId = (int)$order->getStoreId();
        $website = (int)$this->stores->getStore($storeId)->getWebsiteId();
        $customer = (int)$order->getCustomerId();
        if (!$this->settings->listId($website) || !$this->settings->allowCheckoutSubscription($storeId, !$customer)) {
            return;
        }
        try {
            if ($customer) {
                $this->subscriptions->subscribeCustomer($customer, $storeId);
            } else {
                $this->subscriptions->subscribe((string)$order->getCustomerEmail(), $storeId);
            }
        } catch (\Exception $e) {
            // The order has already been placed. Newsletter errors must not cause another checkout attempt.
            $this->logger->error('Emailchef checkout subscription failed', ['order' => $order->getId(), 'exception' => $e]);
        }
    }
}
