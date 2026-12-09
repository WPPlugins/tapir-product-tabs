=== TapirWP Product Tabs for WooCommerce ===
Contributors: tapirwp
Tags: woocommerce, product tabs, custom tabs, tabs, woocommerce tabs
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Add custom tabs to WooCommerce products, reuse saved tabs across products, and migrate from Custom Product Tabs (YIKES) in one click.

== Description ==

TapirWP Product Tabs adds extra tabs to your WooCommerce product pages: size charts, care guides, ingredients, shipping details, warranty, downloads or anything else your customers ask about.

* **Custom tabs per product.** Add as many as you need from the product editor, with the visual editor, media, shortcodes and embeds.
* **Saved tabs.** Write a tab once and use it on many products. Edit it later and every product updates.
* **Order control.** Move tabs up and down; they appear after the default WooCommerce tabs and before reviews.
* **One-click migration from Custom Product Tabs for WooCommerce (YIKES).** TapirWP Product Tabs reads the tabs that plugin stored, copies them, and leaves the original data untouched, so you can go back at any time. While both plugins are active, no tab is shown twice.
* **Product CSV export and import.** Tabs travel with WooCommerce's own product export (tick "Export custom meta") and import, including saved tabs, which are matched by title or created on the destination site.
* **Translation ready.**
* **Works with classic and block themes**, with High-Performance Order Storage, and with WP-CLI (`wp tapirtabs import-yikes`).
* **No tracking, no external requests, no locked features.**

= Moving from Custom Product Tabs for WooCommerce? =

If your shop uses Custom Product Tabs for WooCommerce (YIKES) and you want a plugin tested with current WordPress and WooCommerce versions, TapirWP Product Tabs can take over without retyping anything:

1. Install TapirWP Product Tabs next to the old plugin.
2. Open **Products → Import tabs**. It tells you how many products and saved tabs it found before it changes anything.
3. Press **Import tabs**. Large catalogues are processed in batches of 100 products, so the import does not time out.
4. Check a few products, then deactivate the old plugin. Its data stays in your database.

Product tabs and saved tabs are both imported. A saved tab that was used unchanged stays shared between its products; one you had edited on a single product is kept as that product's own tab, with your edits. Tab titles are imported as plain text. Products whose old tabs have no title are left as they are.

= For developers =

* `tapirtabs_product_tabs` filters the custom tabs of a product.
* `tapirtabs_tab_content` filters the HTML of a tab.
* `tapirtabs_show_tab_heading` hides the heading printed inside the tab panel.

== Installation ==

1. Install and activate WooCommerce.
2. Install and activate TapirWP Product Tabs.
3. Edit a product and open **Product data → Custom tabs**.
4. To reuse a tab, create it in **Products → Product tabs** and add it to products from the same panel.

== Frequently Asked Questions ==

= How do I migrate from Custom Product Tabs for WooCommerce? =

Go to **Products → Import tabs** and press **Import tabs**. Check a few products and then deactivate the old plugin. Its data is not modified or deleted.

= Which versions has it been tested with? =

WordPress 7.2, WooCommerce 11.3 and PHP 8.3. The code is checked for compatibility with PHP 7.4 and later.

= Does the import change my existing tabs? =

No. Products that already have TapirWP tabs are skipped unless you tick the option to replace them.

= My page builder breaks the tab content. =

TapirWP Product Tabs formats tab content with its own filter instead of `the_content`, which avoids most page builder conflicts. Shortcodes, blocks and embeds still work.

= What happens to my tabs if I uninstall TapirWP Product Tabs? =

Deleting the plugin removes its own data. Add `define( 'TAPIRTABS_KEEP_DATA', true );` to `wp-config.php` to keep it.

== Screenshots ==

1. Custom tabs on the product page, next to the default WooCommerce tabs.
2. The Custom tabs panel in the product editor.
3. Saved tabs, with the number of products that use each one.
4. One-click import from Custom Product Tabs for WooCommerce.

== Changelog ==

= 0.1.0 =
* First version: custom tabs per product, saved tabs, product CSV export and import, importer from Custom Product Tabs for WooCommerce.
