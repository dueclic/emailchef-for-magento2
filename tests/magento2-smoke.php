<?php
declare(strict_types=1);

use Dueclic\Emailchef\Model\{Api, Contact, Fields, Queue, Settings, Sync};
use GuzzleHttp\Client;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Psr7\Response;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\Product;
use Magento\Customer\Model\Customer;
use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\Config\ReinitableConfigInterface;
use Magento\Framework\App\Config\Storage\WriterInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\App\State;
use Magento\Newsletter\Model\Subscriber;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Model\Quote;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Quote\Api\CartManagementInterface;
use Magento\Quote\Api\PaymentMethodManagementInterface;
use Magento\Quote\Api\Data\PaymentInterface;
use Magento\Store\Model\StoreManagerInterface;
use Psr\Http\Message\RequestInterface;

// Run against a fresh, disposable Magento installation. Creates persistent test fixtures.
require ($argv[1] ?? getcwd()) . '/app/bootstrap.php';
$om = Bootstrap::create(BP, $_SERVER)->getObjectManager();
$om->get(State::class)->setAreaCode('frontend');
$resource = $om->get(ResourceConnection::class);
$db = $resource->getConnection();
function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}
foreach (['customer_entity', 'sales_order', 'newsletter_subscriber', 'catalog_product_entity'] as $name) {
    check(!(int)$db->fetchOne($db->select()->from($resource->getTableName($name), 'COUNT(*)')), 'Use an empty test database.');
}
$stores = $om->get(StoreManagerInterface::class);
$store = $stores->getDefaultStoreView();
$stores->setCurrentStore($store->getId());
$site = (int)$store->getWebsiteId();
$list = 77;
$writer = $om->get(WriterInterface::class);
foreach (['enabled' => 1, 'batch_size' => 1, 'cart_hours' => 1, 'list_id' => $list] as $key => $value) {
    $writer->save('emailchef/general/' . $key, $value, 'websites', $site);
}
foreach (['consumer_key', 'consumer_secret'] as $key) {
    $writer->save('emailchef/general/' . $key, $om->get(Magento\Framework\Encryption\EncryptorInterface::class)->encrypt('fixture'), 'websites', $site);
}
foreach (['system/smtp/disable', 'newsletter/subscription/confirm', 'payment/checkmo/active', 'carriers/flatrate/active'] as $path) {
    $writer->save($path, 1, 'websites', $site);
}
$om->get(ReinitableConfigInterface::class)->reinit();

$reject = false;
$imports = [];
$handler = static function (RequestInterface $r) use (&$imports, &$reject) {
    check($r->getHeaderLine('consumerKey') === 'fixture', 'Expected the test key in the API header');
    $path = $r->getUri()->getPath();
    $body = json_decode((string)$r->getBody(), true);
    if (str_ends_with($path, '/accounts/current')) {
        $result = ['policy_details' => ['single_optin' => true]];
    } elseif (str_ends_with($path, '/customfields')) {
        $result = $r->getMethod() === 'GET' ? [['place_holder' => 'unmanaged']] : ['status' => 'OK'];
    } elseif (str_ends_with($path, '/integrations')) {
        $result = $r->getMethod() === 'GET' ? [] : ['status' => 'OK'];
    } elseif (str_ends_with($path, '/import')) {
        $contacts = $body['instance_in']['contacts'];
        if ($reject) {
            $result = ['id' => 2, 'contacts' => 0, 'validation_errors' => [['item_index' => 0]]];
        } else {
            foreach ($contacts as $row) {
                $imports[] = array_column($row, 'value', 'placeholder');
            }
            $result = ['id' => 2, 'contacts' => count($contacts), 'validation_errors' => []];
        }
    } else {
        throw new LogicException('Unexpected Emailchef route');
    }
    return Create::promiseFor(new Response(200, [], json_encode($result, JSON_THROW_ON_ERROR)));
};
$api = new Api($om->get(Settings::class), new Client(['handler' => $handler]), $om->get(Psr\Log\LoggerInterface::class));
$sync = $om->create(Sync::class, ['api' => $api]);
$queue = $om->get(Queue::class);
$email = 'customer@example.invalid';
$guest = 'guest@example.invalid';
$customer = $om->create(Customer::class);
$customer->setWebsiteId($site)->setStoreId($store->getId())->setEmail($email)
    ->setFirstname('Test')->setLastname('Customer')->save();
$subscriber = $om->create(Subscriber::class);
$subscriber->setStoreId($store->getId())->setSubscriberEmail($guest)
    ->setSubscriberStatus(Subscriber::STATUS_NOT_ACTIVE)->save();
check(count($queue->due($site, $list)) === 2, 'Magento events must enqueue both contacts');
$sync->action($site, 'start');
$reject = true;
$sync->run($site);
$job = $sync->state($site, $list);
check($job['status'] === 'failed' && (int)$job['cursor_id'] === 0, 'Rejected batch advanced the cursor');
$reject = false;
$sync->action($site, 'start');
for ($i = 0; $i < 4; $i++) {
    $sync->run($site);
}
$job = $sync->state($site, $list);
check($job['status'] === 'complete' && (int)$job['accepted'] === 2, 'Resumed import did not finish');
check($imports[0]['first_name'] === 'Test' && $imports[0]['newsletter'] === 'no', 'Customer mapping');
check($imports[1]['email'] === $guest && $imports[1]['newsletter'] === 'pending', 'Guest pending consent');
$subscriber->setSubscriberStatus(Subscriber::STATUS_SUBSCRIBED)->save();
$sync->run($site);
check(end($imports)['newsletter'] === 'yes', 'Confirmed subscription');
$subscriber->setSubscriberStatus(Subscriber::STATUS_UNSUBSCRIBED)->save();
$sync->run($site);
check(end($imports)['newsletter'] === 'no', 'Unsubscribe');

$quote = $om->create(Quote::class)->setStore($store)->setIsActive(true)->setCustomerIsGuest(true)->setCustomerEmail($guest);
foreach (['Premium' => 49, 'Basic' => 12] as $name => $price) {
    $product = $om->create(Product::class);
    $product->setSku('emailchef-' . strtolower($name))->setName($name)->setAttributeSetId(4)->setWebsiteIds([$site])
        ->setStatus(1)->setVisibility(4)->setTypeId('simple')->setPrice($price)->setWeight(1)
        ->setShortDescription('<p>First &amp; second</p>')->setStockData(['qty' => 20, 'is_in_stock' => 1]);
    $product = $om->get(ProductRepositoryInterface::class)->save($product);
    $om->get(Magento\Framework\Indexer\IndexerRegistry::class)->get('cataloginventory_stock')->reindexAll();
    $product = $om->get(ProductRepositoryInterface::class)->get($product->getSku(), false, $store->getId(), true);
    $quote->addProduct($product, 1);
}
$quote->collectTotals();
$om->get(CartRepositoryInterface::class)->save($quote);
check(!$queue->due($site, $list), 'Cart became due before the delay');
$q = $resource->getTableName('dueclic_emailchef_queue');
check((int)$db->fetchOne($db->select()->from($q, 'COUNT(*)')->where('quote_id = ?', $quote->getId())) === 1,
    'Magento quote save did not schedule cart');
$db->update($q, ['available_at' => gmdate('Y-m-d H:i:s')], ['quote_id = ?' => $quote->getId()]);
$sync->run($site);
$cart = end($imports);
check($cart['ab_cart_prod_name_pr_hr'] === 'Premium' && (float)$cart['ab_cart_prod_pr_pr_hr'] === 49.0, 'Highest unit price');
check($cart['ab_cart_prod_desc_pr_hr'] === 'First & second' && filter_var($cart['ab_cart_prod_url_img_pr_hr'], FILTER_VALIDATE_URL),
    'Cart description or image URL');
check($queue->history($site, 1)[0]['result'] === 'accepted', 'Cart history was not recorded');
$address = ['firstname' => 'Guest', 'lastname' => 'Buyer', 'street' => '1 Example Road', 'city' => 'Los Angeles',
    'region' => 'California', 'region_id' => 12, 'postcode' => '90001', 'country_id' => 'US',
    'email' => $guest, 'telephone' => '5550100'];
$quote->setCheckoutMethod('guest');
$om->get(CartRepositoryInterface::class)->save($quote);
$shipping = $om->create(Magento\Checkout\Api\Data\ShippingInformationInterface::class);
$shipping->setShippingAddress($om->create(Magento\Quote\Model\Quote\Address::class)->addData($address))
    ->setBillingAddress($om->create(Magento\Quote\Model\Quote\Address::class)->addData($address))
    ->setShippingCarrierCode('flatrate')->setShippingMethodCode('flatrate');
$om->get(Magento\Checkout\Api\ShippingInformationManagementInterface::class)->saveAddressInformation($quote->getId(), $shipping);
$payment = $om->create(PaymentInterface::class);
$payment->setMethod('checkmo')->setAdditionalData(['emailchef_subscribe' => '1']);
$om->get(PaymentMethodManagementInterface::class)->set($quote->getId(), $payment);
$orderId = $om->get(CartManagementInterface::class)->placeOrder($quote->getId());
$order = $om->get(OrderRepositoryInterface::class)->get($orderId);
$sync->run($site);
$contact = $om->get(Contact::class)->snapshot($site, $guest);
check((int)$contact['total_orders'] === 1 && (float)$contact['total_ordered'] === (float)$order->getBaseGrandTotal(), 'Order totals');
check($contact['newsletter'] === 'pending', 'Checkout opt-in should await native newsletter confirmation');
check($contact['latest_order_id'] === (int)$orderId && in_array((string)$product->getId(), explode(',', $contact['latest_order_product_ids']), true), 'Order and product IDs');
check($queue->history($site, 1)[0]['result'] === 'cleared', 'Purchased cart was not cleared');
check(array_diff(array_keys($contact), ['first_name', 'last_name', 'email'], array_keys(Fields::definitions())) === [], 'Undeclared custom field');
$queue->schedule($site, $list, $guest);
$old = $queue->due($site, $list)[0];
$queue->schedule($site, $list, $guest);
$queue->finish($old, [], null);
check(count($queue->due($site, $list)) === 1, 'Concurrent update was lost');
echo "Customer, newsletter, import recovery, cart history, order and queue checks passed.\n";
