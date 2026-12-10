<?php
declare(strict_types=1);

namespace Dueclic\Emailchef\Observer;

use Dueclic\Emailchef\Model\Queue;
use Dueclic\Emailchef\Model\Settings;
use Magento\Customer\Model\Address;
use Magento\Customer\Model\Customer;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Newsletter\Model\Subscriber;
use Magento\Quote\Model\Quote;
use Magento\Sales\Model\Order;
use Magento\Store\Model\StoreManagerInterface;

class QueueChange implements ObserverInterface
{
    public function __construct(private Settings $settings, private Queue $queue, private StoreManagerInterface $stores)
    {
    }

    public function execute(Observer $observer): void
    {
        $entity = $observer->getEvent()->getData('data_object');
        if ($entity instanceof Address) {
            $entity = $entity->getCustomer();
            if (!$entity) {
                return;
            }
        } elseif ($entity instanceof Order\Shipment) {
            $entity = $entity->getOrder();
        }
        $website = $entity instanceof Customer ? (int)$entity->getWebsiteId()
            : (int)$this->stores->getStore($entity->getStoreId())->getWebsiteId();
        $list = $this->settings->listId($website);
        if (!$website || !$list) {
            return;
        }
        if ($entity instanceof Quote && ($entity->isDeleted() || !$entity->getIsActive() || !$entity->getItemsCount())) {
            $this->queue->closeCart($website, $list, (int)$entity->getId());
            return;
        }
        $email = match (true) {
            $entity instanceof Customer => $entity->getEmail(),
            $entity instanceof Subscriber => $entity->getSubscriberEmail(),
            default => $entity->getCustomerEmail(),
        };
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return;
        }
        if ($entity instanceof Quote) {
            $this->queue->schedule($website, $list, $email, (int)$entity->getId(), $this->settings->cartDelay($website));
        } else {
            $this->queue->schedule($website, $list, $email);
            if ($entity instanceof Order && $entity->getQuoteId()) {
                $this->queue->closeCart($website, $list, (int)$entity->getQuoteId());
            }
        }
    }
}
