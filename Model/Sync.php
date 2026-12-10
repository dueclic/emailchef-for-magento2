<?php
declare(strict_types=1);

namespace Dueclic\Emailchef\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Lock\LockManagerInterface;
use Magento\Framework\UrlInterface;
use Magento\Newsletter\Model\Subscriber;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;
use Psr\Log\LoggerInterface;

class Sync
{
    public function __construct(
        private ResourceConnection $resource,
        private Settings $settings,
        private ScopeConfigInterface $config,
        private StoreManagerInterface $stores,
        private LockManagerInterface $locks,
        private Api $api,
        private Contact $contacts,
        private Queue $queue,
        private Cart $carts,
        private LoggerInterface $logger
    ) {
    }

    public function state(int $website, int $list): array
    {
        $db = $this->resource->getConnection();
        return $db->fetchRow($db->select()->from($this->resource->getTableName('dueclic_emailchef_sync'))
            ->where('website_id = ?', $website)->where('list_id = ?', $list)) ?: [];
    }

    private function save(int $website, int $list, array $fields): void
    {
        $this->resource->getConnection()->insertOnDuplicate($this->resource->getTableName('dueclic_emailchef_sync'),
            ['website_id' => $website, 'list_id' => $list] + $fields, array_keys($fields));
    }

    public function websiteUrl(int $website): string
    {
        return $this->stores->getWebsite($website)->getDefaultStore()->getBaseUrl(UrlInterface::URL_TYPE_WEB, true);
    }

    private function checkConfirmation(int $website): void
    {
        foreach ($this->stores->getWebsite($website)->getStoreIds() as $storeId) {
            if (!$this->config->isSetFlag(Subscriber::XML_PATH_CONFIRMATION_FLAG, ScopeInterface::SCOPE_STORE, $storeId)) {
                throw new LocalizedException(__('Enable newsletter confirmation for every store view of this website. The Emailchef account requires double opt-in.'));
            }
        }
    }

    private function setupKey(int $website): string
    {
        return hash('sha256', $this->settings->value($website, 'consumer_key') . '|' . $this->websiteUrl($website));
    }

    private function prepare(int $website, int $list): void
    {
        $confirm = $this->api->requiresConfirmation($website);
        if ($confirm) {
            $this->checkConfirmation($website);
        }
        $this->api->prepare($website, $list, $this->websiteUrl($website));
        $this->save($website, $list, [
            'prepared' => 1, 'setup_key' => $this->setupKey($website), 'check_after' => gmdate('Y-m-d H:i:s', time() + 86400),
            'require_confirmation' => (int)$confirm, 'setup_error' => null,
        ]);
    }

    public function action(int $website, string $action): void
    {
        $list = $this->settings->listId($website);
        if (!$list) {
            throw new LocalizedException(__('Enable Emailchef and select a mailing list first.'));
        }
        $lock = 'dueclic_emailchef_' . $website;
        if (!$this->locks->lock($lock, 0)) {
            throw new LocalizedException(__('A worker is processing this website. Try again after this batch.'));
        }
        try {
            $job = $this->state($website, $list);
            if ($action === 'prepare' || (int)($job['prepared'] ?? 0) !== 1 || ($job['setup_key'] ?? '') !== $this->setupKey($website)) {
                $this->prepare($website, $list);
            }
            if ($action === 'start') {
                $fields = ['status' => 'running', 'last_error' => null];
                if (!in_array($job['status'] ?? '', ['running', 'failed'], true)) {
                    $fields += ['cursor_id' => 0, 'phase' => 'customers', 'accepted' => 0];
                }
                $this->save($website, $list, $fields);
            }
        } finally {
            $this->locks->unlock($lock);
        }
    }

    private function batch(int $website, int $list, array $job): void
    {
        $db = $this->resource->getConnection();
        $limit = $this->settings->batchSize($website);
        $customers = $job['phase'] === 'customers';
        if ($customers) {
            $query = $db->select()->from($this->resource->getTableName('customer_entity'), ['entity_id', 'email'])
                ->where('website_id = ?', $website);
            $id = 'entity_id';
        } else {
            $query = $db->select()->from($this->resource->getTableName('newsletter_subscriber'),
                ['subscriber_id', 'subscriber_email'])->where('customer_id = 0')
                ->where('store_id IN (?)', $this->stores->getWebsite($website)->getStoreIds());
            $id = 'subscriber_id';
        }
        $rows = $db->fetchPairs($query->where("$id > ?", (int)$job['cursor_id'])->order($id)->limit($limit));
        if ($rows) {
            $contacts = [];
            foreach ($rows as $email) {
                $contacts[] = $this->contacts->snapshot($website, $email);
            }
            $this->api->import($website, $list, $contacts);
        }
        $fields = ['accepted' => $job['accepted'] + count($rows), 'last_error' => null];
        if (count($rows) === $limit) {
            $fields['cursor_id'] = array_key_last($rows);
        } elseif ($customers) {
            $fields += ['phase' => 'subscribers', 'cursor_id' => 0];
        } else {
            $fields['status'] = 'complete';
        }
        $this->save($website, $list, $fields);
    }

    /** One worker per website. A terminated worker resumes from the last acknowledged batch. */
    public function run(int $website): void
    {
        $list = $this->settings->listId($website);
        $lock = 'dueclic_emailchef_' . $website;
        if (!$list || !$this->locks->lock($lock, 0)) {
            return;
        }
        try {
            $job = $this->state($website, $list);
            $setupKey = $this->setupKey($website);
            $checkDue = ($job['check_after'] ?? '') <= gmdate('Y-m-d H:i:s') || ($job['setup_key'] ?? '') !== $setupKey;
            if ($checkDue) {
                try {
                    $this->prepare($website, $list);
                } catch (LocalizedException $e) {
                    $this->save($website, $list, [
                        'prepared' => 0, 'setup_key' => $setupKey, 'check_after' => gmdate('Y-m-d H:i:s', time() + 900),
                        'setup_error' => mb_substr($e->getMessage(), 0, 255),
                    ]);
                    return;
                }
                $job = $this->state($website, $list);
            }
            if (empty($job['prepared'])) {
                return;
            }
            if ($job['require_confirmation']) {
                $this->checkConfirmation($website);
            }
            if ($job['status'] === 'running') {
                try {
                    $this->batch($website, $list, $job);
                } catch (\Exception $e) {
                    $this->save($website, $list, ['status' => 'failed', 'last_error' => $this->error($e)]);
                }
            }
            foreach ($this->queue->due($website, $list) as $row) {
                $contact = [];
                $error = null;
                try {
                    $contact = match (true) {
                        (bool)$row['clear_cart'] => ['email' => $row['email']] + Fields::CART,
                        $row['kind'] === 'cart' => $this->carts->snapshot($website, (int)$row['quote_id'], $row['email']),
                        default => $this->contacts->snapshot($website, $row['email']),
                    };
                    $this->api->import($website, $list, [$contact]);
                } catch (\Exception $e) {
                    $error = $this->error($e);
                    $this->logger->warning('Emailchef delivery failed', ['website' => $website, 'queue_id' => $row['id'], 'reason' => $error]);
                }
                $this->queue->finish($row, $contact, $error);
            }
        } finally {
            $this->locks->unlock($lock);
        }
    }

    private function error(\Exception $e): string
    {
        return $e instanceof LocalizedException ? mb_substr($e->getMessage(), 0, 255)
            : (string)__('Could not build or save the Magento contact data (%1).', get_class($e));
    }
}
