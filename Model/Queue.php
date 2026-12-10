<?php
declare(strict_types=1);

namespace Dueclic\Emailchef\Model;

use Magento\Framework\App\ResourceConnection;

class Queue
{
    public function __construct(private ResourceConnection $resource)
    {
    }

    public function schedule(int $website, int $list, string $email, ?int $quoteId = null, int $delay = 0): void
    {
        $row = [
            'website_id' => $website, 'list_id' => $list, 'email' => $email,
            'kind' => $quoteId === null ? 'contact' : 'cart', 'quote_id' => $quoteId, 'clear_cart' => 0,
            'revision' => bin2hex(random_bytes(16)), 'available_at' => gmdate('Y-m-d H:i:s', time() + $delay),
        ];
        $this->resource->getConnection()->insertOnDuplicate($this->resource->getTableName('dueclic_emailchef_queue'),
            $row, ['quote_id', 'revision', 'available_at', 'clear_cart']);
    }

    /** A purchase or an emptied quote may only clear its own previously tracked cart. */
    public function closeCart(int $website, int $list, int $quoteId): void
    {
        $this->resource->getConnection()->update($this->resource->getTableName('dueclic_emailchef_queue'), [
            'revision' => bin2hex(random_bytes(16)), 'available_at' => gmdate('Y-m-d H:i:s'), 'clear_cart' => 1,
        ], ['website_id = ?' => $website, 'list_id = ?' => $list, 'quote_id = ?' => $quoteId]);
    }

    public function due(int $website, int $list): array
    {
        $db = $this->resource->getConnection();
        return $db->fetchAll($db->select()->from($this->resource->getTableName('dueclic_emailchef_queue'))
            ->where('website_id = ?', $website)->where('list_id = ?', $list)
            ->where('available_at <= ?', gmdate('Y-m-d H:i:s'))->order(['available_at', 'id'])->limit(20));
    }

    public function finish(array $row, array $contact, ?string $error): void
    {
        $db = $this->resource->getConnection();
        $queue = $this->resource->getTableName('dueclic_emailchef_queue');
        $where = ['id = ?' => (int)$row['id'], 'revision = ?' => $row['revision']];
        $active = !empty($contact['ab_cart_is_abandoned_cart']);
        $db->beginTransaction();
        try {
            if ($row['kind'] === 'cart') {
                $db->insert($this->resource->getTableName('dueclic_emailchef_cart_history'), [
                    'website_id' => $row['website_id'], 'list_id' => $row['list_id'], 'quote_id' => $row['quote_id'],
                    'email' => $row['email'], 'product' => mb_substr($contact['ab_cart_prod_name_pr_hr'] ?? '', 0, 255),
                    'payload' => json_encode(array_intersect_key($contact, Fields::CART), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                    'result' => $error !== null ? 'failed' : ($active ? 'accepted' : 'cleared'), 'message' => $error,
                ]);
            }
            if ($error !== null) {
                $db->update($queue, ['available_at' => gmdate('Y-m-d H:i:s', time() + 900)], $where);
            } elseif ($active) {
                $db->update($queue, ['available_at' => null], $where);
            } else {
                $db->delete($queue, $where);
            }
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollBack();
            throw $e;
        }
    }

    public function history(int $website, int $page, string $result = ''): array
    {
        $db = $this->resource->getConnection();
        $query = $db->select()->from($this->resource->getTableName('dueclic_emailchef_cart_history'))
            ->where('website_id = ?', $website)->order('id DESC');
        if (in_array($result, ['accepted', 'cleared', 'failed'], true)) {
            $query->where('result = ?', $result);
        }
        // One additional row tells the dashboard whether the next page exists.
        return $db->fetchAll($query->limit(21, (max(1, $page) - 1) * 20));
    }

    public function stats(int $website, int $list): array
    {
        $db = $this->resource->getConnection();
        $counts = $db->fetchPairs($db->select()->from($this->resource->getTableName('dueclic_emailchef_cart_history'),
            ['result', 'total' => new \Zend_Db_Expr('COUNT(*)')])->where('website_id = ?', $website)
            ->where('list_id = ?', $list)->where('created_at >= ?', gmdate('Y-m-d H:i:s', time() - 7 * 86400))->group('result'));
        $counts['pending'] = (int)$db->fetchOne($db->select()->from($this->resource->getTableName('dueclic_emailchef_queue'), 'COUNT(*)')
            ->where('website_id = ?', $website)->where('list_id = ?', $list)->where('kind = ?', 'cart')->where('available_at IS NOT NULL'));
        return $counts + ['accepted' => 0, 'failed' => 0];
    }

    public function purgeHistory(): void
    {
        $this->resource->getConnection()->delete($this->resource->getTableName('dueclic_emailchef_cart_history'),
            ['created_at < ?' => gmdate('Y-m-d H:i:s', time() - 30 * 86400)]);
    }
}
