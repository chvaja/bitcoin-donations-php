# WordPress plugin

The plugin lives in `wordpress/`. It is a thin wrapper: it turns the WordPress settings into the core configuration, supplies WordPress implementations of the core's HTTP client and state store, and prints the core's results. It has no address, payment or validation logic of its own.

## Build

```
php tools/build-wordpress-plugin.php <plugin-version> [core-version] [output-dir]
```

`tools/build-wordpress-plugin.php` is the single list of what a release contains and the only writer of the version number. It copies `wordpress/` and the used parts of the core into `build/self-hosted-bitcoin-donations/`, renames the core's namespace to `BitcoinDonationsWp\Core`, adds the direct-access guard to each core file, and fills in the version, the bundled core version and the changelog section of `readme.txt`. The plugin has its own version numbers; each release needs a section in `wordpress/CHANGELOG`.

## Where the logic lives

- `Runtime` and `SettingsSanitizer` contain every decision and call no WordPress function; they are covered by tests in `tests/WordPress/`.
- `Plugin`, `Settings`, `AdminPage`, `Shortcode`, `Block`, `SiteHealth`, `Privacy` are WordPress glue.
- State is kept in options (`bitcoin_donations_state`, `bitcoin_donations_lock`), never in files: the uploads folder is public and a state file would reveal the number of donations.

## Privacy texts

`SECURITY.md` is the source of truth for what the payment-check service can see. The readme (External services), `includes/Privacy.php` and the settings page text restate it for their audiences. When the behaviour towards the service changes, update all of them.

## Release checklist (maintainer)

1. TODO: replace `.github/release-signing-key.asc` with the maintainer's public signing key.
2. TODO: create the GitHub environment `wordpress-org` with a required reviewer and the secrets `SVN_USERNAME` and `SVN_PASSWORD`.
3. TODO: pin the third-party actions in `.github/workflows/wordpress.yml` to commit SHAs.
4. TODO: add the wordpress.org username to `Contributors` in `wordpress/readme.txt`; add a banner and screenshots to `wordpress/.wordpress-org/`.
5. Add a section for the version to `wordpress/CHANGELOG`, push a signed tag `wordpress-v<version>`, and confirm the release on wordpress.org.
