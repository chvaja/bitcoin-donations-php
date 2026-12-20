# WordPress plugin

The plugin lives in `wordpress/`. It is a thin wrapper: it turns the WordPress settings into the core configuration, supplies WordPress implementations of the core's HTTP client and state store, and prints the core's results. It has no address, payment or validation logic of its own.

## Build

```
php tools/build-wordpress-plugin.php <plugin-version> [core-version] [output-dir]
```

`tools/build-wordpress-plugin.php` is the single list of what a release contains and the only writer of the version number. It copies `wordpress/` and the used parts of the core into `build/self-custody-donations-for-bitcoin/`, renames the core's namespace to `BitcoinDonationsWp\Core`, adds the direct-access guard to each core file, and fills in the version, the bundled core version and the changelog section of `readme.txt`. The plugin has its own version numbers; each release needs a section in `wordpress/CHANGELOG`.

## Settings page

The page has a Status box (what visitors see, what waits, the payment check; from `Runtime::status()` over the core's `Setup::inspect()` report), then the sections On-chain, Lightning, Shown to donors and a collapsed Payment check (advanced). The on-chain source is a choice of three: wallet, address list, single fixed address. Lightning only is not a mode: leave the chosen source empty and fill in a Lightning field. An old stored mode `lightning` is migrated on read (`SettingsSanitizer::withDefaults()`). Problems (red) and what waits for the owner (yellow) appear at the top of the Status box in WordPress's own notice styles. Without GMP the Wallet source is disabled with a short reason instead of a general notice. The "Check Lightning address" button is a submit button of the settings form: the Settings API saves the form (nonce and capability checked by `options.php`), then `Settings::addLightningCheckToRedirect()` runs `Setup::checkLightning()` once on the just-saved value; a script hides the button while the field is empty; Lightning entries are not confirmed. The fixed address and Lightning-only contact no payment-check service and need no GMP; `Runtime` only maps the source to the core's inputs, or to none, and the core does the rest (see [Installation](installation.md#a-single-fixed-address) and [Lightning](lightning.md#lightning-only)).

`admin/settings.js` (loaded on this page only) only shows the field of the chosen source and the address type for a bare xpub/tpub; without it every field is shown. The "Try it on signet first" button saves the public signet test addresses of `demo/addresses.txt`, which the build ships as `data/signet-demo-addresses.txt`. "Test connection" asks the service once about the first saved address.

## Where the logic lives

- `Runtime` and `SettingsSanitizer` contain every decision and call no WordPress function; they are covered by tests in `tests/WordPress/`.
- `Plugin`, `Settings`, `AdminPage`, `Shortcode`, `Block`, `SiteHealth`, `Privacy` are WordPress glue.
- State is kept in options (`bitcoin_donations_state`, `bitcoin_donations_lock`), never in files: the uploads folder is public and a state file would reveal the number of donations.

## Translations

`wordpress/languages/` holds the settings-page translations (machine translations, English is the source): the template `.pot`, one `.po` and compiled `.mo` per language, and JSON files for the block editor. The widget has its own translation table and is not part of these files. After changing a translatable string, regenerate the template with WP-CLI (`wp i18n make-pot wordpress wordpress/languages/self-custody-donations-for-bitcoin.pot --slug=self-custody-donations-for-bitcoin --exclude=languages`), remove the version from its `Project-Id-Version` line, update the `.po` files (`msgmerge`), recompile (`msgfmt`) and regenerate the JSON (`wp i18n make-json`). `Plugin::loadTranslations()` loads the files; the build copies the folder as it is.

## Button text

The text of the button that opens the donation dialog is the widget's `donate` text, passed through the core's own `texts` mechanism (`Runtime::config()`); the plugin adds no text logic. A site-wide value is the setting `button_text` ("Button text" in Shown to donors); a placement can override it with the shortcode attribute `button` (`[bitcoin_donate button="..."]`) or the block attribute `button` (a field in the block sidebar). The placement's value wins; empty means the next level, and finally the widget's built-in text in the page language. Every value is cleaned by `SettingsSanitizer::cleanButtonText()` (plain text, one line, 40 characters).

## Payment description

The plugin always passes a description to the core: the "Label" setting, or the site name when the field is empty (`Runtime::config()`). The dialog therefore shows the description line under its title by default, with the site name; an empty field means the site name, not "no line". Hide the line with CSS (`.bd-description { display: none; }`, see `docs/appearance.md`).

## Privacy texts

The payment check runs from a WP-cron event about once a minute; rendering a page only reads the stored state. `SECURITY.md` is the source of truth for what the payment-check service can see. The readme (External services), `includes/Privacy.php` and the settings page text restate it for their audiences. When the behaviour towards the service changes, update all of them.
