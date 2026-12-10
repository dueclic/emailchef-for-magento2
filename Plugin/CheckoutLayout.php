<?php
declare(strict_types=1);

namespace Dueclic\Emailchef\Plugin;

use Dueclic\Emailchef\Model\Settings;
use Magento\Checkout\Block\Checkout\LayoutProcessor;
use Magento\Customer\Model\Session;
use Magento\Store\Model\StoreManagerInterface;

class CheckoutLayout
{
    public function __construct(private Settings $settings, private StoreManagerInterface $stores, private Session $customer)
    {
    }

    public function afterProcess(LayoutProcessor $subject, array $layout): array
    {
        $store = $this->stores->getStore();
        if ($this->settings->listId((int)$store->getWebsiteId())
            && $this->settings->allowCheckoutSubscription((int)$store->getId(), !$this->customer->isLoggedIn())) {
            $payment = &$layout['components']['checkout']['children']['steps']['children']['billing-step']['children']['payment'];
            if (isset($payment['children']['beforeMethods'])) {
                $payment['children']['beforeMethods']['children']['emailchef-consent'] = [
                    'component' => 'Dueclic_Emailchef/js/view/consent',
                ];
            }
        }
        return $layout;
    }
}
