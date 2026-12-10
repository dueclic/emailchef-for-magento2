<?php
declare(strict_types=1);

namespace Dueclic\Emailchef\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;

class Settings
{
    public function __construct(private ScopeConfigInterface $config)
    {
    }

    public function value(int $website, string $key): string
    {
        return (string)$this->config->getValue('emailchef/general/' . $key, ScopeInterface::SCOPE_WEBSITE, $website);
    }

    public function listId(int $website): int
    {
        return $this->value($website, 'enabled') ? max(0, (int)$this->value($website, 'list_id')) : 0;
    }

    public function allowCheckoutSubscription(int $store, bool $guest): bool
    {
        return $this->config->isSetFlag('newsletter/general/active', ScopeInterface::SCOPE_STORE, $store)
            && (!$guest || $this->config->isSetFlag('newsletter/subscription/allow_guest_subscribe', ScopeInterface::SCOPE_STORE, $store));
    }

    public function batchSize(int $website): int
    {
        return max(1, min(200, (int)$this->value($website, 'batch_size')));
    }

    public function cartDelay(int $website): int
    {
        return 3600 * max(1, min(24, (int)$this->value($website, 'cart_hours')));
    }
}
