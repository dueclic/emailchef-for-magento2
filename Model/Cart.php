<?php
declare(strict_types=1);

namespace Dueclic\Emailchef\Model;

use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Helper\Image;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\App\Area;
use Magento\Framework\UrlInterface;
use Magento\Store\Model\App\Emulation;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Store\Model\StoreManagerInterface;

class Cart
{
    public function __construct(
        private CartRepositoryInterface $quotes,
        private ProductRepositoryInterface $products,
        private StoreManagerInterface $stores,
        private Image $images,
        private Emulation $emulation
    ) {
    }

    public function snapshot(int $website, int $quoteId, string $email): array
    {
        $empty = ['email' => $email, 'source' => 'Magento'] + Fields::CART;
        try {
            $quote = $this->quotes->get($quoteId);
        } catch (NoSuchEntityException $e) {
            return $empty;
        }
        $store = $this->stores->getStore($quote->getStoreId());
        if (!$quote->getIsActive() || (int)$store->getWebsiteId() !== $website
            || strcasecmp((string)$quote->getCustomerEmail(), $email) !== 0) {
            return $empty;
        }
        $top = null;
        foreach ($quote->getAllVisibleItems() as $item) {
            if ($top === null || (float)$item->getPrice() > (float)$top->getPrice()) {
                $top = $item;
            }
        }
        if (!$top) {
            return $empty;
        }
        $product = $this->products->getById($top->getProductId(), false, $store->getId());
        $plainText = static function ($html): string {
            return trim((string)preg_replace('/\s+/u', ' ', html_entity_decode(
                strip_tags((string)preg_replace('/<(?:br\s*\/?|\/p|\/div)>/i', ' ', (string)$html)),
                ENT_QUOTES | ENT_HTML5, 'UTF-8'
            )));
        };
        $description = $plainText($product->getShortDescription()) ?: $plainText($product->getDescription());
        $this->emulation->startEnvironmentEmulation($store->getId(), Area::AREA_FRONTEND, true);
        try {
            $image = $product->getImage();
            $imageUrl = $image && $image !== 'no_selection'
                ? rtrim($store->getBaseUrl(UrlInterface::URL_TYPE_MEDIA), '/') . '/catalog/product/' . ltrim($image, '/')
                : $this->images->getDefaultPlaceholderUrl('image');
            $productUrl = $product->getUrlModel()->getUrl($product, ['_scope' => $store->getId(), '_nosid' => true]);
        } finally {
            $this->emulation->stopEnvironmentEmulation();
        }

        return [
            'email' => $email, 'source' => 'Magento', 'ab_cart_is_abandoned_cart' => true,
            'ab_cart_prod_id_pr_hr' => (int)$product->getId(), 'ab_cart_prod_name_pr_hr' => (string)$top->getName(),
            'ab_cart_prod_desc_pr_hr' => mb_substr($description, 0, 255), 'ab_cart_prod_pr_pr_hr' => $top->getPrice(),
            'ab_cart_prod_url_pr_hr' => $productUrl,
            'ab_cart_prod_url_img_pr_hr' => $imageUrl, 'ab_cart_date' => substr((string)$quote->getUpdatedAt(), 0, 10),
        ];
    }
}
