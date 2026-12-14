=== Scrivot ===
Contributors: sebasegovia
Tags: chatbot, ai chatbot, live chat, woocommerce, customer support
Requires at least: 6.3
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

AI chatbot that answers your customers 24/7 on your website. With WooCommerce it knows your products, prices and stock, and sends the link to buy.

== Description ==

[Scrivot](https://scrivot.cl) is an AI agent that answers your customers on your website, WhatsApp and Instagram. It learns from your site on its own and, when someone wants to buy, it shares the product or a payment link.

This plugin connects your WordPress site with Scrivot in one click:

* **The chat shows up on your site automatically.** No code to copy or paste.
* **With WooCommerce, your agent knows your catalog:** name, price, sale price, stock, variations and the link to each product. Every change you make is sent automatically.
* **Manage everything from your Scrivot dashboard:** live conversations, take over a chat whenever you want, and get notified when a customer asks for a person.

Every new account starts with one month of Scrivot Pro for free, no credit card required. After that, Scrivot Pro is a paid subscription. Details at [scrivot.cl](https://scrivot.cl).

The plugin is available in English and Spanish.

== Installation ==

1. Install and activate the plugin.
2. Go to **Scrivot** in the WordPress menu and click **Connect with Scrivot**.
3. Sign in to your Scrivot account (or create one) and confirm the connection.
4. You are sent back to WordPress and the chat is already live on your site.

== Frequently Asked Questions ==

= Do I need WooCommerce? =

No. Without WooCommerce the plugin adds the chat to your site. With WooCommerce, your agent also knows your products.

= Do I need a Scrivot account? =

Yes. Scrivot is the service that runs the AI agent. You can create an account while connecting, with one month of Scrivot Pro for free.

= What happens if I disconnect or delete the plugin? =

The chat stops showing on your site. Your Scrivot account, conversations and products are kept.

= Does the plugin access my orders or customers? =

No. It only reads your products to send them to Scrivot.

== External services ==

This plugin connects to Scrivot (https://scrivot.cl), the service that provides the AI agent. Nothing is sent until you click **Connect with Scrivot**.

* **api.scrivot.cl** — When you connect, the plugin sends your site address, site name, whether WooCommerce is active, your store currency and a key generated for your site. While connected, the plugin checks the connection status once a day. With WooCommerce, it sends your products (name, description, price, stock, SKU, categories, image and link) when they change. Orders and customer data are never sent.
* **firebot.scrivot.cl** — Loads the chat on your site's pages. Conversations between your visitors and the chat are processed by Scrivot.

Terms of service: https://scrivot.cl/terminos
Privacy policy: https://scrivot.cl/privacidad

== Screenshots ==

1. Connect your site with Scrivot in one click.
2. Connected: the chat is live on your site and your WooCommerce products are synced.

== Changelog ==

= 1.0.1 =
* The chat script is only loaded over HTTPS.

= 1.0.0 =
* First release: one-click connection, chat on your site and WooCommerce product sync.
