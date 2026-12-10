<?php
declare(strict_types=1);

namespace Dueclic\Emailchef\Model;

class Fields
{
    public const CART = [
        'ab_cart_is_abandoned_cart' => false,
        'ab_cart_prod_id_pr_hr' => '', 'ab_cart_prod_name_pr_hr' => '',
        'ab_cart_prod_desc_pr_hr' => '', 'ab_cart_prod_pr_pr_hr' => '',
        'ab_cart_prod_url_pr_hr' => '', 'ab_cart_prod_url_img_pr_hr' => '', 'ab_cart_date' => '',
    ];

    public static function definitions(): array
    {
        $groups = [
            'text' => [
                'source' => 'Source', 'billing_company' => 'Company', 'billing_address_1' => 'Address',
                'billing_postcode' => 'ZIP code', 'billing_city' => 'City', 'billing_phone' => 'Phone',
                'billing_state' => 'State', 'billing_country' => 'Country', 'currency' => 'Currency',
                'all_ordered_product_ids' => 'Ordered product IDs', 'latest_order_product_ids' => 'Last order product IDs',
                'latest_order_status' => 'Last order status', 'latest_shipped_order_status' => 'Last shipped order status',
                'ab_cart_prod_name_pr_hr' => 'Abandoned cart product name', 'ab_cart_prod_desc_pr_hr' => 'Abandoned cart description',
                'ab_cart_prod_url_pr_hr' => 'Abandoned cart product URL', 'ab_cart_prod_url_img_pr_hr' => 'Abandoned cart image URL',
            ],
            'number' => [
                'customer_id' => 'Customer ID', 'total_ordered' => 'Total ordered', 'total_ordered_30d' => 'Total ordered in 30 days',
                'total_ordered_12m' => 'Total ordered in 12 months', 'total_orders' => 'Order count', 'latest_order_id' => 'Last order ID',
                'latest_order_amount' => 'Last order total', 'latest_shipped_order_id' => 'Last shipped order ID',
                'ab_cart_prod_pr_pr_hr' => 'Abandoned cart unit price', 'ab_cart_prod_id_pr_hr' => 'Abandoned cart product ID',
            ],
            'date' => [
                'store_registration_date' => 'Store registration date', 'latest_order_date' => 'Last order date',
                'latest_shipped_order_date' => 'Last shipped order date', 'ab_cart_date' => 'Abandoned cart date',
            ],
            'boolean' => ['ab_cart_is_abandoned_cart' => 'Abandoned cart'],
        ];
        $fields = [];
        foreach ($groups as $type => $labels) {
            foreach ($labels as $key => $label) {
                $fields[$key] = ['name' => $label, 'data_type' => $type, 'default_value' => ''];
            }
        }
        foreach (['newsletter' => ['yes', 'no', 'pending'], 'customer_type' => ['Customer', 'Guest']] as $key => $values) {
            $fields[$key] = [
                'name' => $key === 'newsletter' ? 'Agreed to newsletter' : 'Customer type', 'data_type' => 'select',
                'options' => array_map(static fn ($value) => ['text' => $value], $values),
                'default_value' => $key === 'newsletter' ? 'no' : '',
            ];
        }
        return $fields;
    }
}
