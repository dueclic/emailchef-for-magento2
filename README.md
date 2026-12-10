# Emailchef for Magento 2

Connect a Magento Open Source website to an Emailchef mailing list using a **Consumer Key** and **Consumer Secret**. Synchronize customers, orders, newsletter subscriptions and abandoned carts. Each Magento website can use its own mailing list.

[Download the illustrated installation guide (PDF)](docs/installation-guide.pdf) · [Download the installable ZIP](https://github.com/dueclic/emailchef-for-magento2/releases/latest/download/plugin-magento2-emailchef.zip) · [Magento 1 module](https://github.com/dueclic/emailchef-for-magento)

## Installation

The following Magento Open Source and PHP combinations have been tested in Docker. Check [Adobe's system requirements](https://experienceleague.adobe.com/en/docs/commerce-operations/installation-guide/system-requirements) for the other services required by your Magento version.

| Magento Open Source | PHP |
| --- | --- |
| 2.4.7-p10 | 8.2 |
| 2.4.8-p5 | 8.4 |
| 2.4.9 | 8.5 |

Run the commands below as the Magento filesystem owner from the directory containing `bin/magento`. Choose one installation method per store.

### Install with Composer

Register the public GitHub repository and install the package.

```sh
composer config repositories.emailchef vcs https://github.com/dueclic/emailchef-for-magento2
composer require 'dueclic/module-emailchef:^1.0'
```

### Install from the release ZIP

Download [plugin-magento2-emailchef.zip](https://github.com/dueclic/emailchef-for-magento2/releases/latest/download/plugin-magento2-emailchef.zip) and its [SHA-256 checksum](https://github.com/dueclic/emailchef-for-magento2/releases/latest/download/plugin-magento2-emailchef.zip.sha256) into the same directory. To verify the download on Linux, run `sha256sum -c plugin-magento2-emailchef.zip.sha256` in that directory. From the Magento root, extract the package and check the module path.

```sh
unzip -o /path/to/plugin-magento2-emailchef.zip
test -f app/code/Dueclic/Emailchef/registration.php
```

### Enable the module and verify installation

Run these commands after installing with Composer or ZIP.

```sh
bin/magento module:enable Dueclic_Emailchef
bin/magento setup:upgrade
```

In production mode, compile dependency injection and deploy static content for your store's locales. This example deploys US English.

```sh
bin/magento setup:di:compile
bin/magento setup:static-content:deploy en_US
```

Clean the cache and confirm that Magento reports the module as enabled.

```sh
bin/magento cache:clean
bin/magento module:status Dueclic_Emailchef
```

Magento cron processes imports and queued changes. If the filesystem owner has no Magento entry in `crontab -l`, install it with `bin/magento cron:install`. For deployments with an external scheduler, make sure it runs Magento cron.

## Set up a website

Open **Marketing → Emailchef**. The account sidebar shows the current website, whether its credentials are saved, its destination list and whether synchronization is active. If you have multiple websites, use the website selector in the sidebar to switch. The wizard opens at the next setup step for that website.

### 1. Connection

1. Click **Configure credentials**. The **Get API keys** link opens the [Emailchef API key settings](https://app.emailchef.com/build/#/settings/apikeys), where you can generate a Consumer Key and Consumer Secret.
2. Enter both keys in the Magento configuration. Clear **Use Default** for any website-specific values. Set **Enable synchronization** to **Yes**, choose the cart delay (1–24 hours, default 24) and the customer import batch size (1–200, default 50). Click **Save Config**. Magento encrypts both credentials.
3. Click **Open setup wizard**, then **Test connection and show mailing lists**. A successful test opens the mailing list step and reports the account’s opt-in policy. If double opt-in is required, set **Stores → Configuration → Customers → Newsletter → Subscription Options → Need to Confirm** to **Yes** for all store views of that website.

You can also open these settings through **Stores → Configuration → Customers → Emailchef**. Choose **Default Config** to edit the values that websites inherit.

![Emailchef settings with native Magento credential fields, scope inheritance controls and a link back to the wizard.](docs/screenshots/configuration.png)

### 2. Mailing list

Select an existing list and click **Use this list**. To add one, expand **Create a mailing list**, enter its name and click **Create list**. Select the new list and click **Use this list** to continue. **Load mailing lists** refreshes the available choices. If synchronization is still inactive, the import step links back to **Website settings**.

![The mailing list step with the website summary, list selector and create-list option.](docs/screenshots/mailing-list.png)

### 3. Initial import

Click **Check list fields** to prepare the destination, then **Start or resume initial import**. Magento cron sends registered customers and guest newsletter subscribers. Click **Refresh status** to check the accepted record count. The import is **Complete** after the final batch. If a batch fails, correct the reported problem and click **Start or resume initial import** to continue from the last accepted batch.

![The initial import step with its status, accepted record count and import controls.](docs/screenshots/synchronization.png)

### Check abandoned cart deliveries

Open **Abandoned cart history** in the account sidebar. The counters summarize the selected list. The history covers 30 days of cart deliveries for the current website. Filter by **Accepted**, **Failed** or **Cleared** and open **Cart fields** for payload details when available. An accepted entry means Emailchef accepted the import request. Failed deliveries are retried after 15 minutes.

![The cart delivery history with per-list counters, filters and delivery results.](docs/screenshots/cart-history.png)

## What gets synchronized

- Customer, billing address, order, shipment and newsletter changes are queued for cron. Each contact includes the website's newsletter consent, order amounts and purchased products.
- The standard checkout offers an optional, initially unchecked newsletter subscription. Magento handles subscription and any required confirmation email when the order is placed.
- For carts with a saved email address, Emailchef receives the unit price, name, plain-text description, URL and image of the most expensive item. Emptying the cart or completing the purchase clears its cart fields.

## Testing and releases

On an empty Magento test installation with the module enabled, run `php tests/magento2-smoke.php /path/to/magento` from a repository checkout. The smoke test creates customers, products and an order, and uses simulated Emailchef HTTP responses.

Run `scripts/package.sh` to build the installable ZIP in `dist/`. GitHub Actions checks the archive layout and PHP syntax. Pushing a numeric tag such as `1.0.1` publishes the ZIP, its checksum and the illustrated PDF on the [releases page](https://github.com/dueclic/emailchef-for-magento2/releases) and makes that version available to Composer through the Git repository.
