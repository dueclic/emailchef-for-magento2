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

## Connect to Emailchef

1. Generate a **Consumer Key** and **Consumer Secret** in the [Emailchef API key settings](https://app.emailchef.com/build/#/settings/apikeys).
2. In Magento Admin, open **Stores → Configuration → Customers → Emailchef**. Choose **Default Config** for shared settings or select a specific website. At website scope, clear **Use Default** for each value you want to override.
3. Enter both credentials and click **Save Config**. Magento encrypts both values. Under **Marketing → Emailchef**, choose the website and click **Test connection and show mailing lists**. A successful test shows the account's opt-in policy and any available lists.
4. Select a mailing list and click **Use this list**. To create one, enter a **New list name**, click **Create list**, then select it and click **Use this list**.
5. Return to the Emailchef configuration for that website. Set **Enable synchronization** to **Yes**. Set **Abandoned cart delay (hours)** to 1–24 (default 24) and **Customers per initial import batch** to 1–200 (default 50). Click **Save Config**.
6. If the connection test reports that double opt-in is required, set **Stores → Configuration → Customers → Newsletter → Subscription Options → Need to Confirm** to **Yes** for every store view of that website.

![Magento 2 configuration showing the scope selector, credentials, mailing list ID, cart delay and import batch size.](docs/screenshots/configuration.png)

## Start and verify the first import

1. Open **Marketing → Emailchef** and choose the website. Click **Check list fields** to prepare the destination list.
2. Click **Start or resume initial import**. Magento cron sends registered customers and guest newsletter subscribers. Refresh the dashboard to see **Import status** and **Accepted records**. The state changes to **complete** after the last batch. If a batch fails, correct the reported problem and click the same button to resume from the last accepted batch.
3. In **Abandoned cart history**, use **Accepted**, **Failed** or **Cleared** to filter deliveries. The dashboard keeps 30 days of history. An **accepted** entry means Emailchef accepted the import request. Failed deliveries are retried after 15 minutes.

![Magento 2 Marketing dashboard showing list selection, a completed initial import and filtered cart history controls.](docs/screenshots/synchronization.png)

## What gets synchronized

- Customer, billing address, order, shipment and newsletter changes are queued for cron. Each contact includes the website's newsletter consent, order amounts and purchased products.
- The standard checkout offers an optional, initially unchecked newsletter subscription. Magento handles subscription and any required confirmation email when the order is placed.
- For carts with a saved email address, Emailchef receives the unit price, name, plain-text description, URL and image of the most expensive item. Emptying the cart or completing the purchase clears its cart fields.

## Testing and releases

On an empty Magento test installation with the module enabled, run `php tests/magento2-smoke.php /path/to/magento` from a repository checkout. The smoke test creates customers, products and an order, and uses simulated Emailchef HTTP responses.

Run `scripts/package.sh` to build the installable ZIP in `dist/`. GitHub Actions checks the archive layout and PHP syntax. Pushing a numeric tag such as `1.0.0` publishes the ZIP and its checksum on the [releases page](https://github.com/dueclic/emailchef-for-magento2/releases) and makes that version available to Composer through the Git repository.
