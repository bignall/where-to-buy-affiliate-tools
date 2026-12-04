# Where to Buy – browser extension

Take a product's title, description and images from any web page and add it to your Where to Buy site as an item, with your affiliate link or one of your cloaked links. Needs Where to Buy Affiliate Tools 0.7.0 or newer on the site.

## Install

1. Unzip `where-to-buy-extension-<version>.zip`.
2. In Chrome (or Edge, Brave, any Chromium browser), open `chrome://extensions`, turn on **Developer mode**, click **Load unpacked** and choose the unzipped folder.
3. Pin the extension to the toolbar.

## Connect it to WordPress

1. In WordPress, go to **Users → Profile → Application Passwords**, enter a name such as "Where to Buy extension" and click **Add New Application Password**. Copy the password it shows. Application Passwords need an HTTPS site.
2. Open the extension's **Settings** (right-click the icon → Options) and enter your site address, WordPress user name and the Application Password.
3. Click **Save & test connection** and allow access to your site when Chrome asks.

The password is stored only in this browser. You can revoke it any time from your WordPress profile.

## Use it

1. Open the product's page and click the extension's button. A side panel opens and stays open while you work on the page.
2. Click **Read this page**. It fills in the title, short description and the page's address as the store link, picks the store from the link, and lists the page's images. It reads the shop's product data, social sharing tags and large images on the page.
3. Use **Pick** next to a field, then click text on the page to use it (select part of the text first to use just that). **Pick** on Longer notes adds to what's there. **Pick an image on the page** adds any image you click, from this page or another one. You can also paste an image address.
4. For the link, paste your affiliate link, or choose **Use a cloaked link** and pick one of your Offer Link Cloaker links. Click **Add link** to add another store's link; a link filled in when you save is added too.
5. Tick categories (or type new ones), tick the images to use and their image roles. Roles an image doesn't fit can't be ticked. Primary becomes the featured image.
6. Click **Add as a draft** (or **Add and publish**, if Where to Buy → Affiliate Tools → Imported items is set to publish). Your site copies the images into its Media Library.

## Update an item you already have

1. Choose **Update an item** at the top of the panel and search for the item.
2. Its title, descriptions, store links, categories and images load into the panel. **Undo changes** puts them back as they are on your site.
3. Change what you need. **Read this page** and **Pick** add to the item: fields that already have text are kept, and the page's images are offered unticked. Add a link for another store, remove a store, tick or untick images (unticking takes the image off the item; it stays in your Media Library), and change image roles.
4. Click **Save changes**. The item keeps its status (draft or published).

If an item's notes have formatting (links, lists or headings), the panel says so. Leave the notes as they are to keep the formatting: they're only saved when you change them.

Amazon images are flagged: Amazon's rules don't allow copying its product images. Following each affiliate program's rules is up to you.

## Permissions

- **The page you're on:** read when you click Read this page or Pick. Chrome allows this on the tab where you clicked the extension's button. On other pages it asks once for permission to read the sites you use it on.
- **Your WordPress site:** requested when you save Settings.
- **storage:** your settings, and the item you're working on until you add it.
- **side panel:** to stay open beside the page.

## Development

`bin/build-extension-zip.sh` builds the zip; the release workflow attaches it to each GitHub release.
