<?php
declare(strict_types=1);

namespace Dueclic\Emailchef\Block\Adminhtml;

use Dueclic\Emailchef\Model\Queue;
use Dueclic\Emailchef\Model\Settings;
use Dueclic\Emailchef\Model\Sync;
use Magento\Backend\Block\Template;
use Magento\Backend\Model\Session;

class Dashboard extends Template
{
    public function __construct(Template\Context $context, private Settings $settings, private Sync $sync, private Queue $queue, private Session $session, array $data = [])
    {
        parent::__construct($context, $data);
    }

    public function websites(): array
    {
        return $this->_storeManager->getWebsites();
    }

    public function websiteId(): int
    {
        $websites = $this->websites();
        $id = (int)$this->getRequest()->getParam('website');
        return isset($websites[$id]) ? $id : (int)array_key_first($websites);
    }

    public function lists(): array
    {
        return (array)$this->session->getData('emailchef_lists_' . $this->websiteId());
    }

    public function listId(): int
    {
        return $this->settings->listId($this->websiteId());
    }

    public function syncState(): array
    {
        return $this->sync->state($this->websiteId(), $this->listId());
    }

    public function pageNumber(): int
    {
        return max(1, (int)$this->getRequest()->getParam('page'));
    }

    public function resultFilter(): string
    {
        $result = $this->getRequest()->getParam('result');
        return in_array($result, ['accepted', 'failed', 'cleared'], true) ? $result : '';
    }

    public function stats(): array
    {
        return $this->queue->stats($this->websiteId(), $this->listId());
    }

    public function history(): array
    {
        return $this->queue->history($this->websiteId(), $this->pageNumber(), $this->resultFilter());
    }
}
