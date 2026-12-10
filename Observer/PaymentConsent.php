<?php
declare(strict_types=1);

namespace Dueclic\Emailchef\Observer;

use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;

class PaymentConsent implements ObserverInterface
{
    public function execute(Observer $observer): void
    {
        $input = $observer->getEvent()->getInput();
        $data = (array)$input->getAdditionalData();
        $quote = $observer->getEvent()->getPayment()->getQuote();
        $quote->setData('emailchef_subscribe', ($data['emailchef_subscribe'] ?? '') === '1' ? 1 : 0);
        unset($data['emailchef_subscribe']);
        $input->setAdditionalData($data);
    }
}
