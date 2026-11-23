=== Where to Buy Pro ===
Contributors: bignall
Tags: affiliate, warriorplus, jvzoo, cloaking, where to buy
Requires at least: 6.5
Tested up to: 6.8
Requires PHP: 8.1
Stable tag: 0.1.1
License: GPLv2 or later

Pro add-on for Where to Buy. Turns your WarriorPlus and JVZoo offers into items, cloaks store links from the item screen, shows clicks for each item and store, and emails you when links stop working.

== Description ==

Needs Where to Buy 0.10.0 or newer and Affiliate Link Cloaker (both free).

* **Import Offers** (Where to Buy → Import Offers): tick your approved WarriorPlus offers, or paste JVZoo links, and get one Where to Buy item per offer. Each item uses the offer's cloaked /go/ link, so clicks are counted and the buy button hides itself if you're paused or banned, or the offer ends. Importing the same offer again finds the item you already have. WarriorPlus and JVZoo are added to your stores the first time they're needed.
* **Cloak this link**: tick it under any pasted store link in the item editor and saving makes a cloaked link for it (or reuses one you already have). Not offered for Amazon unless you switch it on in Pro Settings, because Amazon's rules require that people can tell a link goes to Amazon.
* **Clicks**: each cloaked store link in the item editor shows its clicks this week, in 30 days and in all, and the items list has a "Clicks (30 days)" column. Counts come from Affiliate Link Cloaker's click log, using the item as the sub-ID, so a link shared by several items is counted per item.
* **Weekly link check**: an email listing store buttons that are hidden on published items, and why. Nothing is sent in weeks with no problems. Choose the address, or send it now, in Pro Settings.

Items and links made with Pro are ordinary Where to Buy items and Affiliate Link Cloaker links, so they keep working if the licence lapses or Pro is removed.

== Development ==

    composer install          # also prefixes WP Foundation into vendor-prefixed/ with Strauss
    composer test
    bin/build-zip.sh          # release zip in dist/

Releases: bump "Version:" in where-to-buy-pro.php and "Stable tag:" here, add release-notes/vX.Y.Z.md, commit, push a tag vX.Y.Z. The Release workflow builds the zip, publishes a GitHub release and uploads the zip to Freemius (as pending) when the FREEMIUS_DEV_* secrets are set. Licensing stays off until Licence::ID and Licence::PUBLIC_KEY are filled in; the release workflow refuses to build without them.

== Changelog ==

= 0.1.1 =
* Buy a licence and Freemius's buy and renew links now open the product page, so buyers see the same prices, refund terms and support wording as on the website. Freemius's built-in pricing screen is turned off.

= 0.1.0 =
* First version: Import Offers (WarriorPlus, JVZoo), Cloak this link, click counts, weekly link check.
