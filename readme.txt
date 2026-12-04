=== Where to Buy Affiliate Tools ===
Contributors: bignall
Tags: affiliate, warriorplus, jvzoo, ai writing, where to buy
Requires at least: 6.5
Tested up to: 7.1
Requires PHP: 8.1
Stable tag: 0.7.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Free add-on for Where to Buy: write items with AI, import WarriorPlus and JVZoo offers, cloak links and count clicks.

== Description ==

Formerly Where to Buy Pro. Free, with every feature included. Needs [Where to Buy](https://rbcreativesolutions.net/where-to-buy-plugin/) 0.14.0 or newer and [Offer Link Cloaker](https://rbcreativesolutions.net/offer-link-cloaker/), both free. If it saves you time, you can support its development: https://rbcreativesolutions.net/support/?plugin=where-to-buy-affiliate-tools

* **Write with AI**: a button in the item editor's Social posts box (and a bulk action in the Items list) that writes the short description, longer notes and social posts with Claude. It starts from what the item already says and reads the store or sales page when that isn't enough, in its own words, without prices or ratings. It can suggest the product image from a non-Amazon sales page. A "Product page for AI" field covers links that go through a bot check (WarriorPlus). The button only fills the form; bulk writing works in the background and marks items "Needs review". Needs your own Anthropic API key (Where to Buy → AI Writing, or the WTBP_ANTHROPIC_API_KEY constant).
* **Import Offers** (Where to Buy → Import Offers): tick your approved WarriorPlus offers, or paste JVZoo links, and get one Where to Buy item per offer. Each item uses the offer's cloaked /go/ link, so clicks are counted and the buy button hides itself if you're paused or banned, or the offer ends. Importing the same offer again finds the item you already have. WarriorPlus and JVZoo are added to your stores the first time they're needed.
* **Cloak this link**: tick it under any pasted store link in the item editor and saving makes a cloaked link for it (or reuses one you already have). Not offered for Amazon unless you switch it on under Where to Buy → Affiliate Tools, because Amazon's rules require that people can tell a link goes to Amazon.
* **Clicks**: each cloaked store link in the item editor shows its clicks this week, in 30 days and in all, and the items list has a "Clicks (30 days)" column. Counts come from Offer Link Cloaker's click log, using the item as the sub-ID, so a link shared by several items is counted per item.
* **Weekly link check**: an email listing store buttons that are hidden on published items, and why. Nothing is sent in weeks with no problems. Choose the address, or send it now, under Where to Buy → Affiliate Tools.
* **Image roles**: give an item any number of images in its Images box, drag them into order, and tick what each one is for: Primary (the featured image), or roles you add under Where to Buy → Affiliate Tools, such as Banner or Icon. A role can require a size, exactly or at least. One image can have several roles, and a role several images. Other tools can read them from the REST API (wtbp_images).
* **Browser extension**: add an item from any product page. It reads the title, description and images, lets you pick text and images by clicking them, and sends them with your affiliate links (or your cloaked links), categories and image roles. It can also update an item you already have. Your site copies the images into its Media Library. Connects with an Application Password.

Items and links made with Affiliate Tools are ordinary Where to Buy items and Offer Link Cloaker links, so they keep working if you remove it.

== Installation ==

1. Install and activate Where to Buy and Offer Link Cloaker.
2. Install this plugin from Plugins → Add New, or upload the zip, and activate it.
3. For Write with AI, add your Anthropic API key under Where to Buy → AI Writing.
4. For WarriorPlus offers, add your WarriorPlus API key under Offer Links → Settings, then use Where to Buy → Import Offers.

== Frequently Asked Questions ==

= Is it really free? =

Yes. Every feature works on every site, with no licence or account.

= What does Write with AI cost? =

The plugin is free. Writing uses your own Anthropic API key, and Anthropic bills you for what you use. Nothing is sent until you add a key.

= I used Where to Buy Pro. What do I do? =

Install Where to Buy Affiliate Tools, then deactivate and delete Where to Buy Pro. Your settings, items and links are kept.

== External services ==

Write with AI sends an item's title, short description, notes, categories and store links to Anthropic's API (https://api.anthropic.com) when you click "Write with AI" or use the bulk action. Claude may read those store pages with Anthropic's web fetch tool. Nothing is sent until you add an API key. Anthropic's terms: https://www.anthropic.com/legal/commercial-terms and privacy policy: https://www.anthropic.com/legal/privacy.

Before writing, your site follows each store link's redirects (HEAD requests to the store or network, such as warriorplus.com or jvzoo.com) to find the product page the link ends on. Nothing but the request itself is sent.

If you choose to register (free, optional, from the box on the plugin's screens), it sends your name, email address, site address, plugin version, WordPress version and language to RB Creative Solutions at rbcreativesolutions.net, and only when you submit the form. You confirm your address by email first. Registering means occasional emails about plugin updates; regular tips and news need their own tick box. Every email has an unsubscribe link. One registration covers all RB Creative Solutions plugins. Privacy policy: https://rbcreativesolutions.net/privacy-policy/

== Development ==

    composer install          # also prefixes WP Foundation into vendor-prefixed/ with Strauss
    composer test
    bin/build-zip.sh          # release zip in dist/

Releases: bump "Version:" in where-to-buy-affiliate-tools.php and "Stable tag:" here, add release-notes/vX.Y.Z.md, commit, push a tag vX.Y.Z. The Release workflow builds the zip and publishes a GitHub release.

== Upgrade Notice ==

= 0.7.0 =
The browser extension can now update items you already have. Update the plugin before the extension (0.2.0).

= 0.6.0 =
Adds the Where to Buy browser extension: add items from any product page.

= 0.5.0 =
Items can have any number of images, each with roles such as Banner or Icon.

= 0.4.1 =
Tidier code for the WordPress.org review. Nothing changes in how it works.

= 0.4.0 =
Renamed from Where to Buy Pro. Install this, then deactivate and delete Where to Buy Pro. Settings are kept.

== Changelog ==

= 0.7.0 =
* The browser extension (0.2.0) can update an item you already have: change its text, add or remove store links, add, remove or re-role images, and change categories.
* New items from the extension can have several store links.
* New REST routes: GET wtbp/v1/extractor/items (search), GET and POST wtbp/v1/extractor/items/<id>.

= 0.6.0 =
* New Where to Buy browser extension (Chrome, Edge, Brave): read a product page, pick text and images by clicking them, choose your affiliate link or a cloaked link, categories and image roles, and add it to your site as an item. The extension zip comes with each release.
* New REST routes for the extension under wtbp/v1/extractor (setup, links, items), using an Application Password.

= 0.5.0 =
* Image roles: give an item any number of images in its new Images box, drag them into order, and tick the roles each one is for. Primary is the featured image.
* Set up roles under Where to Buy → Affiliate Tools → Image roles. A role can require an image size, exactly or at least; images that don't fit can't be given it.
* One image can have several roles, and a role can have several images.
* The REST API shows an item's images and their roles in a new wtbp_images field.

= 0.4.1 =
* Tidier code for the WordPress.org review: the import form cleans its choices before using them, and the click counts query names its table the way WordPress recommends.
* Translations are left to WordPress to load, as it does for plugins on WordPress.org.

= 0.4.0 =
* New name: Where to Buy Affiliate Tools (formerly Where to Buy Pro), getting ready for WordPress.org. The plugin folder is now where-to-buy-affiliate-tools, and its settings page is Where to Buy → Affiliate Tools.
* Moving from Where to Buy Pro: install this version, then deactivate and delete Where to Buy Pro. Your settings are kept. If both are installed, a notice says so.
* For developers: the filters are now `where_to_buy_affiliate_tools_ai_base_url` and `where_to_buy_affiliate_tools_ai_timeout`. The `wtbp_` names still work, with a deprecation notice when debugging is on.

= 0.3.2 =
* Works with Offer Link Cloaker, the new name for Affiliate Link Cloaker, from either its new folder or the old one.

= 0.3.1 =
* Much smaller: Write with AI now calls Anthropic's Messages API through WordPress's own HTTP functions. The Anthropic PHP SDK and its libraries are gone, and the zip drops from 6.3 MB to about 160 KB.

= 0.3.0 =
* Free: no licence needed, every feature works on every site. Freemius is removed.
* A support box on Import Offers and Pro Settings, with optional free registration shared with Where to Buy.
* Uses Where to Buy's new hook names (where_to_buy_*). Needs Where to Buy 0.14.0 or newer.
* Built on WP Foundation 0.1.10.

= 0.2.1 =
* Write with AI ignores store bot-check pages (eBay sends automated visits to one) and no longer suggests replacing links because of them.

= 0.2.0 =
* Write with AI: writes an item's short description, longer notes and social posts with Claude, from the item's own text or its store page. Button in the Social posts box, bulk action in the Items list, Where to Buy → AI Writing settings (API key, model, effort, voice). Uses the official Anthropic PHP SDK, bundled and prefixed, with requests going through WordPress.
* Takes over the settings and API key from the Write with AI preview in Where to Buy 0.12.0.
* Needs Where to Buy 0.12.0 (Social posts). Built on WP Foundation 0.1.6.

= 0.1.1 =
* Buy a licence and Freemius's buy and renew links now open the product page, so buyers see the same prices, refund terms and support wording as on the website. Freemius's built-in pricing screen is turned off.

= 0.1.0 =
* First version: Import Offers (WarriorPlus, JVZoo), Cloak this link, click counts, weekly link check.
