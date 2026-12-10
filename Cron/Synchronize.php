<?php
declare(strict_types=1);

namespace Dueclic\Emailchef\Cron;

use Dueclic\Emailchef\Model\Queue;
use Dueclic\Emailchef\Model\Sync;
use Magento\Store\Model\StoreManagerInterface;
use Psr\Log\LoggerInterface;

class Synchronize
{
    public function __construct(private Sync $sync, private Queue $queue, private StoreManagerInterface $stores, private LoggerInterface $logger)
    {
    }

    public function execute(): void
    {
        foreach ($this->stores->getWebsites() as $website) {
            try {
                $this->sync->run((int)$website->getId());
            } catch (\Exception $e) {
                $this->logger->error('Emailchef website synchronization failed', ['website' => $website->getId(), 'exception' => $e]);
            }
        }
        $this->queue->purgeHistory();
    }
}
