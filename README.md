# Damba Conversational Agent (WordPress)

Connect a WordPress site to Damba, pick a public dossier, tune your Damba AI agent from the WordPress
admin and show its chat on the site. PHP 7.4+, sodium extension, WordPress 5.8+. No Composer dependency.

## Install

1. `node scripts/build-wordpress-zip.mjs` (from the repository root) writes `dist/damba-conversational-agent-<version>.zip`.
2. In WordPress: Plugins, Add New, Upload Plugin, activate.
3. Open the **Damba AI** menu, press **Connect to Damba**, sign in, choose the dossier and allow.
   If the redirect cannot work (private network), create a WordPress token in Damba (Configuration, Embed) and paste it under "Connect with a token".

## What it does

- Tabs: Dossier, Instructions, Documents, Actions, Visitors, Unanswered, Display, Usage. The settings live at Damba; WordPress reads and writes them through the API.
- Chat on the site: floating bubble on all pages (or only/except chosen pages), shortcode `[damba_agent mode="inline" height="520"]`, and the "Damba AI chat" block. Nothing shows until the dossier is published.
- On connection the site host is added to the dossier's allowed embed domains without removing the existing ones (an empty list, which means "everyone", is left empty).

## Security

- The token is stored encrypted (libsodium secretbox, key derived from the WordPress `auth` salt) and never shown, logged or sent to the browser.
- Every action checks a nonce and `manage_options`; the browser can only reach a closed list of dossier routes.
- The connection `state` is random, single use, kept 10 minutes and compared with `hash_equals`.
- Development: set `DAMBA_API_URL` and `DAMBA_APP_URL` in `wp-config.php` to point at a local Damba.
- Uninstalling deletes the stored options. Revoke the token in Damba too if the site is retired.

## Tests

Pure classes only, no WordPress needed: `composer install && composer test` in this folder (PHPUnit 9).

## Translations

`languages/damba-conversational-agent-fr_FR.po` is the source; the build script compiles the `.mo` into the zip. Block editor strings fall back to English until JSON translations are generated.

Out of scope: wordpress.org submission (license to decide), WooCommerce, multisite.

## Tests

Pure classes only: `composer install && composer test`. Manual trial in a real WordPress: see [TESTING.md](TESTING.md).
