# Gift Rocket — translations (free plugin)

**Text domain:** `wallet-ready-gift-cards-for-woocommerce`

WordPress loads compiled `.mo` files from this folder when the site locale is set (e.g. **Settings → General → Site Language**).

## Files

| File | Purpose |
|------|---------|
| `wallet-ready-gift-cards-for-woocommerce.pot` | Template for translators (all strings) |
| `wallet-ready-gift-cards-for-woocommerce-{locale}.po` | Human-edited translation (e.g. `bn_BD`, `es_ES`) |
| `wallet-ready-gift-cards-for-woocommerce-{locale}.mo` | Compiled binary used by WordPress (generate from `.po`) |

## Build / update (developers)

From the **free plugin root** (`wallet-ready-gift-cards-for-woocommerce/`), with [WP-CLI](https://wp-cli.org/) installed:

```bash
# Regenerate .pot from PHP sources
wp i18n make-pot . languages/wallet-ready-gift-cards-for-woocommerce.pot \
  --domain=wallet-ready-gift-cards-for-woocommerce \
  --exclude=vendor,languages,docs,node_modules

# Merge new strings into existing .po files (requires gettext msgmerge on PATH)
wp i18n update-po languages/wallet-ready-gift-cards-for-woocommerce.pot languages/

# Compile .mo files for WordPress
wp i18n make-mo languages/
```

On Windows (PowerShell), you can run `bin/build-languages.ps1` from the plugin root if WP-CLI phar is available.

## Generate all WordPress core locales (stubs)

From the free plugin root:

```bash
php bin/generate-all-locales.php --plugin=both
php bin/generate-all-locales.php --plugin=both --sync-pot   # also refresh .pot / .mo via WP-CLI
```

This creates empty `{domain}-{locale}.po` files for every locale on [WordPress.org core](https://api.wordpress.org/translations/core/1.0/) without overwriting existing translations (e.g. `bn_BD`, `es_ES`).

See `docs/I18N-RTL-PLAN.md` for RTL testing and maintenance.

### Arabic starter pack

High-visibility strings for locale `ar` are in `languages/seeds/ar-free.php` (and `ar-pro.php` for Pro). Apply and compile:

```bash
php bin/apply-ar-seed.php --plugin=both
```

## Add a new language

1. Run `php bin/generate-all-locales.php` (or copy the `.pot` to `wallet-ready-gift-cards-for-woocommerce-fr_FR.po`).
2. Translate `msgstr` entries in Poedit or Loco Translate.
3. Save and compile to `.mo` (Poedit: **Save** creates `.mo` automatically, or use `wp i18n make-mo`).
4. Upload both `.po` and `.mo` to this folder.

## Pro plugin

Pro-only strings use domain `wallet-ready-gift-cards-for-woocommerce-pro` in `wallet-ready-gift-cards-for-woocommerce-pro/languages/`. Install both language packs for full coverage.

Starter Pro files (empty `msgstr`, ready to translate): `wallet-ready-gift-cards-for-woocommerce-pro-bn_BD.po`, `wallet-ready-gift-cards-for-woocommerce-pro-es_ES.po` (plus compiled `.mo`).

## Loco Translate & WordPress.org

See the **Translations** section in the plugin `readme.txt` for site owners (Loco Translate, translate.wordpress.org language packs).
