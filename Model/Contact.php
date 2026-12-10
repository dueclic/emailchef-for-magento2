<?php
declare(strict_types=1);

namespace Dueclic\Emailchef\Model;

use Magento\Framework\App\ResourceConnection;
use Magento\Newsletter\Model\Subscriber;
use Magento\Store\Model\StoreManagerInterface;

class Contact
{
    public function __construct(private ResourceConnection $resource, private StoreManagerInterface $stores)
    {
    }

    /** Build the same website-scoped snapshot for live changes and the initial import. */
    public function snapshot(int $websiteId, string $email): array
    {
        $db = $this->resource->getConnection();
        $website = $this->stores->getWebsite($websiteId);
        $storeIds = $website->getStoreIds();
        $customer = $db->fetchRow($db->select()->from($this->resource->getTableName('customer_entity'),
            ['entity_id', 'firstname', 'lastname', 'created_at', 'default_billing'])
            ->where('website_id = ?', $websiteId)->where('email = ?', $email));
        $status = (int)$db->fetchOne($db->select()->from($this->resource->getTableName('newsletter_subscriber'), 'subscriber_status')
            ->where('store_id IN (?)', $storeIds)->where('subscriber_email = ?', $email)->order('subscriber_id DESC')->limit(1));
        $orders = $db->select()->from(['o' => $this->resource->getTableName('sales_order')], [])
            ->where('o.store_id IN (?)', $storeIds)->where('o.customer_email = ?', $email);
        $last = $db->fetchRow((clone $orders)->columns(['entity_id', 'created_at', 'status', 'base_grand_total',
            'billing_address_id', 'customer_firstname', 'customer_lastname', 'base_currency_code'])
            ->order(['o.created_at DESC', 'o.entity_id DESC'])->limit(1));
        $contact = [
            'email' => $email, 'source' => 'Magento', 'customer_type' => $customer ? 'Customer' : 'Guest',
            'newsletter' => match ($status) {
                Subscriber::STATUS_SUBSCRIBED => 'yes',
                Subscriber::STATUS_NOT_ACTIVE, Subscriber::STATUS_UNCONFIRMED => 'pending',
                default => 'no',
            },
            'currency' => $last['base_currency_code'] ?? $website->getDefaultStore()->getBaseCurrencyCode(),
        ];
        if ($customer) {
            $contact['customer_id'] = (int)$customer['entity_id'];
            $contact['store_registration_date'] = substr($customer['created_at'], 0, 10);
        }
        foreach (['firstname' => 'first_name', 'lastname' => 'last_name'] as $name => $placeholder) {
            $value = $customer[$name] ?? $last['customer_' . $name] ?? '';
            if ($value !== '') {
                $contact[$placeholder] = $value;
            }
        }

        $address = false;
        if (!empty($customer['default_billing'])) {
            $address = $db->fetchRow($db->select()->from($this->resource->getTableName('customer_address_entity'))
                ->where('entity_id = ?', (int)$customer['default_billing']));
        }
        if (!$address && !empty($last['billing_address_id'])) {
            $address = $db->fetchRow($db->select()->from($this->resource->getTableName('sales_order_address'))
                ->where('entity_id = ?', (int)$last['billing_address_id']));
        }
        if ($address) {
            foreach (['company' => 'company', 'address_1' => 'street', 'postcode' => 'postcode', 'city' => 'city',
                'phone' => 'telephone', 'state' => 'region', 'country' => 'country_id'] as $field => $column) {
                $contact['billing_' . $field] = (string)($address[$column] ?? '');
            }
        }

        $totals = (clone $orders)->columns([
            'total_orders' => new \Zend_Db_Expr('COUNT(*)'),
            'total_ordered' => new \Zend_Db_Expr('COALESCE(SUM(o.base_grand_total), 0)'),
        ]);
        foreach (['total_ordered_30d' => 30, 'total_ordered_12m' => 365] as $field => $days) {
            $totals->columns([$field => new \Zend_Db_Expr("COALESCE(SUM(CASE WHEN o.created_at >=
                DATE_SUB(UTC_TIMESTAMP(), INTERVAL $days DAY) THEN o.base_grand_total ELSE 0 END), 0)")]);
        }
        $contact += $db->fetchRow($totals);
        if (!$last) {
            return $contact;
        }
        $items = (clone $orders)->join(['i' => $this->resource->getTableName('sales_order_item')],
            'i.order_id = o.entity_id', [])->where('i.parent_item_id IS NULL')->where('i.product_id IS NOT NULL')
            ->distinct()->columns('i.product_id')->order('i.product_id');
        $contact += [
            'latest_order_id' => (int)$last['entity_id'], 'latest_order_date' => substr($last['created_at'], 0, 10),
            'latest_order_amount' => $last['base_grand_total'], 'latest_order_status' => $last['status'],
            'all_ordered_product_ids' => implode(',', $db->fetchCol($items)),
            'latest_order_product_ids' => implode(',', $db->fetchCol((clone $items)->where('o.entity_id = ?', $last['entity_id']))),
        ];
        $shipment = $db->fetchRow((clone $orders)->join(['s' => $this->resource->getTableName('sales_shipment')],
            's.order_id = o.entity_id', [])->columns(['order_id' => 'o.entity_id', 'date' => 's.created_at', 'o.status'])
            ->order(['s.created_at DESC', 's.entity_id DESC'])->limit(1));
        if ($shipment) {
            $contact += [
                'latest_shipped_order_id' => (int)$shipment['order_id'],
                'latest_shipped_order_date' => substr($shipment['date'], 0, 10),
                'latest_shipped_order_status' => $shipment['status'],
            ];
        }
        return $contact;
    }
}
