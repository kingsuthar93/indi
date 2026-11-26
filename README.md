# IndiBucket

Amazon vs Flipkart price comparison site in PHP and MySQL, built for Hostinger shared hosting. Mobile-first, with a bottom tab bar, a sticky buy bar on product pages, a product finder, a compare tool, sale countdowns, a guess-the-price game, a poll and a blog.

**Live demo with sample prices:** see the GitHub Pages link in this repo's About section. The demo uses made-up products and prices and runs without a server, so buy links, budget pages and guides only work on the real site.

## Affiliate rules this site follows

Both programmes have rules that shape what the site does. The defaults follow them; read this before changing anything.

| Rule | Where it comes from | What the site does |
|---|---|---|
| No price tracking or price alerts on your site unless Amazon agrees in writing | Amazon.in Participation Requirements, item 31 | Price history, deal scores, the "Is this a good price?" checker and email alerts are **off** (`price_tracking => false`). Turn on only with Amazon's written approval |
| Prices only from the store's own API, never typed in by hand | Amazon.in Operating Agreement §11.3.2; Flipkart Terms cl. 8 | The admin panel has no price fields. Prices come from the APIs; with an API off, that store shows a "Check price" link |
| Keep Amazon content for 24 hours at most | Amazon.in Operating Agreement §11.3.3 (13) | Any price older than 24 hours is hidden. Amazon titles and images are never stored |
| A date/time next to each price, plus the standard disclaimer | Amazon.in Operating Agreement §11.3.3 (14) | Every price shows "as of …", and the disclaimer is on product, compare and budget pages and in the footer |
| No promotion on Telegram (that month's payout becomes zero) | Flipkart Terms cl. 21 | Telegram is removed. Only Facebook, Instagram and YouTube links can be added (`social` in config) |

Things the site cannot enforce for you:

- Don't post affiliate links on Telegram or WhatsApp, and don't bid on "Amazon" or "Flipkart" as search ad keywords.
- Flipkart's terms say its content must not be used "in a manner intended to send sales to any site other than the Flipkart Site", while also allowing shopping comparison engines. Showing a cheaper Amazon price next to Flipkart's is a comparison; if in doubt, ask Flipkart affiliate support.
- Amazon.in's Participation Requirements (item 7) restrict Special Links on sites "designed or intended for use with a mobile phone". This is a normal responsive website, but it's worth confirming with Amazon when you write to them.

This is a summary of the published terms, not legal advice. Terms change; check the current versions.

## Live site on GitHub Pages (automatic)

`.github/workflows/build-site.yml` rebuilds the GitHub Pages site every 6 hours with real products:

1. `cron/discover.php` searches the Flipkart Affiliate API with the queries in `data/catalog.json` and keeps in-stock matches.
2. If the Amazon secrets are set, it looks each product up on Amazon and shows Amazon only when the brand, model words, RAM/storage (or mAh for power banks) and a believable price all match. Unsure matches are left out rather than guessed. Pairs you add in `data/catalog.json` (`{"pid": ..., "asin": ...}`) are always used.
3. `build/build_static.py` renders every page to static HTML and publishes it to the `gh-pages` branch.

Add these in **Settings > Secrets and variables > Actions > New repository secret**, then run **Actions > Build live site > Run workflow**:

| Secret | Value |
|---|---|
| `FLIPKART_AFFILIATE_ID` | Your Flipkart tracking ID |
| `FLIPKART_AFFILIATE_TOKEN` | Your Flipkart API token |
| `AMAZON_CREDENTIAL_ID` | Creators API credential ID (optional) |
| `AMAZON_CREDENTIAL_SECRET` | Creators API credential secret (optional) |
| `AMAZON_PARTNER_TAG` | Your Amazon tracking ID, e.g. `yourtag-21` (optional) |

Secrets stay private even though the repo is public. Never put keys in any file in this repo.
The static site has no admin panel, votes or poll. Built pages show the full date with every price and hide prices more than 24 hours old if the job stops.
GitHub may pause scheduled jobs on public repos after 60 days without activity; re-enable it from the Actions tab.

## Set up on Hostinger

1. **Upload.** In hPanel open File Manager, go to `public_html`, upload the zip and extract it so that `index.php` sits directly inside `public_html`. You can also deploy from this repo with hPanel > Advanced > Git.
2. **Create the database.** hPanel > Databases > MySQL Databases. Note the database name, username and password.
3. **Create the config file.** Copy `app/config.sample.php` to `app/config.php` and fill in `base_url`, the three `db` values and your API keys. Never commit `config.php`: it is in `.gitignore`.
4. **Run the installer.** Open `https://yourdomain/install.php`, choose an admin username and password. Leave "Load sample products" unticked for the real site.
5. **Delete `install.php`** from the server.
6. **Sign in** at `https://yourdomain/admin/` and add products with their Amazon ASIN and Flipkart Product ID.
7. **Schedule the fetch.** hPanel > Advanced > Cron Jobs, run every 6 hours:
   `/usr/bin/php /home/YOUR_USER/domains/YOUR_DOMAIN/public_html/cron/fetch.php`
   Prices older than 24 hours are hidden, so the cron job must keep running.
8. **Turn on HTTPS** for the domain in hPanel.

If product or blog links give a 404, set `'pretty_urls' => false` in `app/config.php`.

## API keys

- **Amazon:** Associates Central > Tools > Creators API. Fill `credential_id`, `credential_secret`, `credential_version` and `partner_tag` (your tracking ID).
- **Flipkart:** affiliate.flipkart.com > API. Fill `affiliate_id` and `affiliate_token`.

Set `enabled => true` for each, then press "Fetch prices now" on the admin dashboard. The log explains any API error. The API code has not yet been run against the live APIs, so the first fetch may need a small fix.

## Before launch

- The four starter guides are general advice. Edit them to fit your products.
- Review the About, Affiliate disclosure and Privacy pages (`page.php`).
- Check the sale dates in Admin > Sales. They are calendar markers, not dates announced by the stores.

## Files

| Path | Purpose |
|---|---|
| `index.php`, `product.php`, `best.php`, `compare.php`, `blog.php`, `page.php` | Public pages |
| `go.php` | Counts a click and redirects through your affiliate link |
| `api.php` | Votes and poll (alerts and checker only when tracking is on) |
| `admin/index.php` | Admin panel |
| `app/` | Config, database helpers, API clients (blocked from the web) |
| `cron/fetch.php` | Scheduled price fetch (command line only) |
| `assets/` | Styles and scripts |
