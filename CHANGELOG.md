# Changelog

## 4.1.0 — dependency and compatibility refresh

- Update compatible stable Composer and npm packages, retaining PHP 8.4 and Symfony 8.1.
- Refresh local Flag Icons and Lucide resources while preserving saved icon names.
- Add positive recovery filesystem roundtrip testing and correct a PHPUnit fixture.
- Preserve database schema 92, extension API 2.0 and the mandatory 17-workflow publication gate.

## 4.0.28 — security hardening release candidate

- Run installer PHP probes and Source Guard tests directly, without a shell.
- Reject relative executable search paths; update installer diagnostics in ten locales.
- Validate recovery archive metadata and allocate an independent, random staging directory.
- Add recovery path regression tests and require dependency registry security audit alongside all sixteen existing release gates.
- Patch vulnerable dependencies: Guzzle 8.6.5, PSR-7 3.6.1, cross-spawn 7.1.2 and minimatch 11.0.12.
- Database schema remains 92; no new migrations.

## 4.0.27 — 2026-12-03

- Reduce unnecessary admin requests, cancel superseded search, batch related SKU lookups and defer the icon library.
- Batch AI progress SQL, keep catalog caches for queue-only actions, and update batch status fragments without navigating.
- Optimize exact catalog and indexed search counts; use an exact top-score recommendation shortcut where applicable.
- Preserve the full sixteen-workflow publication gate, unchanged latency thresholds, and schema 92.

## 4.0.26 — 2026-12-01

- Personal navigation and table column layout editing with explicit apply/cancel, keyboard and pointer support.
- Authenticated storefront-to-admin editing shortcut with store scope, MFA and no-store response.
- Quick search personal-data permission checks and request cancellation.
- Dashboard presets and per-administrator widget widths, with bounded reorder animations.
- Separate size budgets and regression contracts. Publication is deferred until the development stage is complete.

## Unreleased

## 4.0.25 — release candidate

- Merchant usability, product duplication, primary category canonical URLs, and guided onboarding.
- Indexed catalog import, background queue, mapped-field and SKU price-only update policies.
- Select CSV export columns, default to SKU and price, and stream the single-language CSV export in bounded batches.
- Align release metadata and enable the complete 16-workflow release gate; publication requires successful CI.

## 4.0.23 — in development

- Add live browser performance audit on desktop and throttled mobile networks, including cold/warm navigation and cache isolation checks.
- Correct HTTP performance probe routes, response validation and p95 calculation.

## 4.0.22 — 2026-11-27

- Seven distinct storefront concepts including Forest; independent layouts, palette and interactions.
- Fix missing blog layout/columns defaults and use typography tokens in concept CSS.
- Require comparative visual, accessibility and responsive checks before publication.

## 4.0.21 — 2026-11-27

- Performance: native Vite minifiers, lazy carousel initialization, streamlined catalogue requests, bounded category queries, faster admin tables, cached facet projections and reduced background animation activity.
- Images: restrict generated formats, collect stale variants, optional disk budget and idle eviction, storage statistics, reuse identical small image data and omit regenerable cache from backups.
- Dependencies: stable Symfony 8.1 security patches, Twig 3.31.1, Doctrine Migrations 3.10.0, Vite 8.4.0, Lucide Vue 1.82.0, CodeMirror View 6.44.2, Commands 6.11.2, Playwright 1.65.1 and axe-core Playwright 4.14.1. Tiptap remains 3.35.0 pending compatible peer resolution. Symfony 8.2 RC is evaluated separately; no prerelease in production.
- Installer: verifies Composer 2 runtime metadata and built Vite asset integrity before allowing installation. Image cache policy defaults remain disabled and are included in environment setup.
- Database schema stays at 91; no new migrations.

## 4.0.20 — 2026-11-23

Version 4.0.20 is written in PlatformVersion, release.json, release-manifest.json, package.json, package-lock.json, the default theme, README, README_EN and INSTALL_UK. No migrations.

- Logs and errors: "Unique errors" groups the filtered entries with a repeat counter, "Reset filter" returns the plain journal, "Copy selected" copies the ticked unique errors; the header log icon shows the number of unique errors (cached per file). Log files are never modified.
- Dependencies updated (Composer lock and npm); see `docs/releases/v4.0.20.md`.

## 4.0.17 — 2026-11-15

Version 4.0.17 is written in PlatformVersion, release.json, release-manifest.json, package.json, package-lock.json, the default theme, the demo tag, README, README_EN and INSTALL_UK. No migrations.

- Currency names follow the language of the page: the admin currency menu, Languages and currencies, and the store settings show "Долар США", "Доллар США" or "US Dollar" by the interface language of the administrator (`currency_name()` and `Core\I18n\CurrencyName`, ICU data); the name stored with the currency (English) is used only for a currency ICU does not know.

## 4.0.16 — 2026-11-15

Version 4.0.16 is written in PlatformVersion, release.json, release-manifest.json, package.json, package-lock.json, the default theme, the demo tag, README, README_EN and INSTALL_UK. No migrations.

- Russian is a full third language next to Ukrainian and English: the admin (6717 texts), the storefront (1678), runtime messages (2135) and the core, API and maintenance texts are translated; before only 13 admin texts and a part of the storefront existed. The three interface languages of the admin are Ukrainian, English and Russian.
- A product or category opened in a language that has no translation yet shows the text of the default language with a note, so a price can be edited without typing a name; saving the form without changing the text keeps it a copy (it follows the default text) and it becomes a translation only when its text is changed. The check mark of a language counts only real translations.
- Admin top bar: the currency is a button with the currency symbol and a list of the store currencies with their names (as on the storefront); the select is gone.
- Fixed: the delete button of a product in the list is attached to a hidden form with `form="del-..."`, and the confirmation of that form did not open: a product was deleted without asking. A button outside its form now opens the confirmation of the form.
- Tests: a language that has only a copy stays a copy; the test removes the product it created.

## 4.0.15 — 2026-11-15

Version 4.0.15 is written in PlatformVersion, release.json, release-manifest.json, package.json, package-lock.json, the default theme, the demo tag, README, README_EN and INSTALL_UK. No migrations.

- Languages are named, never shown as codes: 47 places in the admin, the storefront and the messages showed "uk-UA", "en-GB" and the like (headings, buttons, notices, table cells, selects, the account form, flash messages about missing translations, AI progress). One source of names: `Core\I18n\LanguageName` (intl, in the language itself, without the country) and the Twig function `locale_name()` for the admin and the storefront; the three earlier copies of this logic are removed. Two-letter codes ("EN") next to names or instead of a missing flag are gone too.
- A new store language is chosen from a list of languages with their country ("Polski (Polska)"), not typed as a code; the names are filled in from it.
- Top bar: the content language is a select again (flag only for the interface language); the storefront account chooses the language from the store languages instead of a free-text code.
- Server-side sorting by column header on the paged lists that sorted only the visible page: blog, subscribers, SEO redirects, activity log, PRRO receipts, catalogue quality; the stock requests headers now show the server sort state. `Core\Database\ListOrder` builds every such ORDER BY (whitelisted key, ASC/DESC, tiebreaker; products and orders use it too). The headers stay sortable on a page with a single row.
- Fixed: the PRRO receipts list showed receipts of every store; refund fiscalization did not check that the refund belongs to the order of the current store.
- Date picker: the month title capitalises only its first letter ("Листопад 2026 р.").
- Removed unused translation keys `admin.appearance.translating_notice`, `admin.product.locale_note`, `admin.product.locale_note2`, `admin.ai.translate_progress` and the language code fields of the "add language" form.

## 4.0.14 — 2026-11-15

Version 4.0.14 is written in PlatformVersion, release.json, release-manifest.json, package.json, package-lock.json, the default theme, the demo tag, README, README_EN and INSTALL_UK. No migrations.

- Admin top bar: the content language and the interface language are flag buttons in one row (instead of two selects); each opens a list of languages with flags, the default one marked. The list of interface languages starts with the default set at installation or in Languages and currencies; language names come from intl (a pack added later is named too, "Русский" instead of "ru-RU").
- The language set in the store settings is called "default" everywhere (it was "main"); the content languages are ordered the same in the top bar and in every language bar: default first, then the order of the settings.
- Product list: a "Translations" column with one flag per store language (translated / name only / missing) and "done/total"; it sorts by the number of translated languages.
- Fixed: languages that had no translation showed the copy of the default language (an is_fallback row) in the product and category forms and on the translations page, with a check mark; saving the form turned the copy into a translation that no longer followed the default text. Fallback copies are now shown as empty and stay fallbacks unless text is typed; a fallback row that becomes a translation is replaced as a whole.
- One rule for "translated" in the product form, the translations page and the list: own name and a description with text (a category: a name). The tab mark counts every field of the language and ignores empty editor HTML.
- The text editor of a language that is not on screen starts when that language is opened (one editor instead of one per language).
- Removed dead code: `StatusLabelTwigExtension` (its `status_label` filter was always replaced by the one of `StorefrontUiTwigExtension`), the unused Twig functions and filters `content_lang_tabs`, `storefront_cart_units`, `storefront_category_tree`, `storefront_locales`, `storefront_currencies`, `ui_catalog`, `forum_ugc`, `seo_text` with the methods behind them, the translation keys `js_lang_tabs` and `admin.translations.all_hint`.

## 4.0.13 — 2026-11-15

Version 4.0.13 is written in PlatformVersion, release.json, release-manifest.json, package.json, package-lock.json, the default theme, the demo tag, README, README_EN and INSTALL_UK. No migrations.

- Flags: one source for the whole system. `resources/icons/flags.json` is built from flag-icons 7.5.0 (MIT, `tools/build-flag-icons.mjs`); flags whose coat of arms would weigh 10–180 KB (Spain, Portugal, Serbia, Croatia, Kazakhstan, Moldova, Brazil and others) use simplified versions from `tools/flag-overrides.json`. `ui_flag()` draws a flag as an inline SVG image for a locale or region; the storefront switcher and every admin language tab use it. The hand-drawn admin flags (`assets/shared/flags.js`: a US flag with two visible stripes, Nordic flags without a cross) and the separate storefront SVG set are removed.
- Language tabs are the same everywhere in the admin: enabled store languages only, the main language first and marked "main", the header content language opened first, flag + language name without the country, ✓/• completeness, "Add language". Notification templates no longer list disabled languages with country names; the landing editor shows the store languages instead of a fixed list of six; field tabs built in the browser (units, badges, delivery, navigation, SEO templates, storefront texts) copy the server-rendered bar and start on the content language instead of the last remembered one.
- Category form: the other languages are typed in the same form as in the product form (name, text, H1, title, meta description, SEO URL); new categories save them too. Product form: H1 and SEO URL per language. Both forms: "Copy from <main language>" and "Translate with AI" for the language on screen.
- Fixed: interface texts of an admin page followed a template variable named `locale` (the content language or a loop over languages), so "Units" showed "Name"/"Short label" in English and notification templates switched the labels to the language being edited. In the admin the labels now always follow the administrator's interface language; e-mails keep the language of the recipient (`ui_locale`).
- Fixed: saving another language from the product form erased its H1 (the form did not send it and the whole translation row was overwritten). An existing translation now changes only in the fields that were sent.
- Fixed: the language tab list was indented by the general list padding of the admin.
- Tests: LocaleFlagTest, UiTextLocaleTest, e2e for the category form languages and "copy from".

## 4.0.12 — 2026-11-15

Version 4.0.12 is written in PlatformVersion, release.json, release-manifest.json, package.json, package-lock.json, the default theme, the demo tag, README, README_EN and INSTALL_UK. No migrations.

- Product form: one language bar for the whole form (like OpenCart). The name, short description, description and SEO title/description of every enabled language are typed in the place of the main fields; the tab marks a language as filled (check mark) or missing. The bar stays visible while scrolling, a required name of a language that is not on screen opens that language before the browser reports the error. The separate "Translations" section is removed. A single-language store sees no bar.
- Admin header: the content-language select and the interface-language select are marked with different icons and short codes (UK, EN, RU); the first one chooses which language of the data is shown in lists, the second one the language of the admin UI.
- Accessibility: the goal progress bars of the dashboard have an accessible name; the tables of CRM connections can be scrolled from the keyboard.
- e2e: product-translations-inline follows the new form.

## 4.0.11 — 2026-11-14

Version 4.0.11 is written in PlatformVersion, release.json, release-manifest.json, package.json, package-lock.json, the default theme, the demo tag, README, README_EN and INSTALL_UK. No migrations. Found by the full e2e run on PHP 8.4 (429 tests).

- Blog: the size (`s`, `m`, `l`) and the side (`left`, `right`) of an article image set in the admin were ignored on the page: the defaults of `pages/blog.css` (`width: 100%`, `margin`) were loaded after the core rules and won over them since the stylesheet was split by page. The defaults now have no specificity, so the figure is 200/300/400 px and floats again.
- e2e tests brought in line with the product: the store name in the header (the default Nexora logo is shown until a brand is set), the structured data node of the store (`OnlineStore`), the visible SEO hints of the product form (the translation tabs carry hidden copies) and the translations link of the product card.

## 4.0.10 — 2026-11-14

Version 4.0.10 is written in PlatformVersion, release.json, release-manifest.json, package.json, package-lock.json, the default theme, the demo tag, README, README_EN and INSTALL_UK. No migrations.

- Google Pay: every attempt carries its own token and the idempotency key is built from it, so two requests at once (a double tap, a retry) charged the card twice. One attempt per order runs at a time (`GET_LOCK`); the status is read again under the lock and the second request gets "payment closed".

## 4.0.9 — 2026-11-14

Money and customer-data fixes. Version 4.0.9 is written in PlatformVersion, release.json, release-manifest.json, package.json, package-lock.json, the default theme, the demo tag, README, README_EN and INSTALL_UK. No migrations. Run on PHP 8.4.27 and MariaDB 10.11: PHPUnit 555 tests, PHPStan, PHPCS, Deptrac (0 violations), lint:container/twig, e2e (order integrity, withdrawal, customer groups, admin menu crawl, console sweep).

- Gift card and loyalty points: when an order's payment failed, expired or the order was cancelled, the card balance and the points were given back; a payment that arrived late (second attempt, a notification from the provider) then marked the order paid without spending them again, so the buyer kept the discount and the balance. A late payment, and a manual "mark as paid", now spend the card and the points again; if the balance no longer covers it the order stays paid and gets the event `payment.rewards_not_reapplied` for the manager. A refund of such an order gives them back once more. Spending and giving back alternate (transactions `reapply` and `restore_*:N`); existing data is read as before. New test `RewardsLatePaymentTest` (runs on a MySQL/MariaDB `DATABASE_URL`, session-only tables).
- Administration, customers: the list, the export, the customer card, the quick search and the customer group change showed customers and orders of every store; they are limited to the customers of the store being managed (`mc_store_customer`). The `personal_data.view` permission is still not enforced (listed in the access matrix only).
- New test `PromotionRedemptionRecorderTest` for the customer-group discount fix of 4.0.8 (a foreign key violation without it).

## 4.0.8 — 2026-11-14

Security and correctness fixes from a read-only audit of 4.0.7 (admin, platform, checkout, payments). Version 4.0.8 is written in PlatformVersion, release.json, release-manifest.json, package.json, package-lock.json, the default theme, the demo tag, README, README_EN and INSTALL_UK. No migrations. Checked by PHPStan, PHPCS, source guard, encoding and release static checks; PHPUnit and e2e were NOT run because the audit environment has no PHP 8.4.

- Checkout: a buyer in a customer group with a discount could not place an order. The group discount was written to `mc_order_promotion` and `mc_promotion_redemption` with `promotion_id = 0`, which violates the foreign key to `mc_promotion` and rolled the order back. The discount is part of the order totals; only real promotions are recorded now.
- Admin access: a role with only `admin_users.manage` could grant itself `ROLE_SUPER_ADMIN`. Anyone but a super administrator can no longer assign `ROLE_SUPER_ADMIN`, edit a super administrator, change his own roles, edit a system role, or hand out permissions he does not hold himself.
- Recovery: restoring an uploaded archive (no signature, it can replace code, `.env` and the administrator tables) and downloading a snapshot (it contains `.env`) are limited to a super administrator.
- Checkout promotions: coupon and gift card codes could be tried without limit in the preview and in the order. Every try now counts against the limiter `checkout_coupon` (15 per 5 minutes per address); above it the answer is "temporarily unavailable".
- Withdrawal form (`/withdrawal`): sent the confirmation to any address without a rate limit. It goes through `PublicFormProtection` (honeypot, rate limit, captcha) like the other public forms.
- E-mail: values put into an HTML notification template (customer name, tracking number) are escaped; a visitor could put HTML into the name of a guest order.
- Payments: a WayForPay refund was always sent in UAH although the invoice may be USD or EUR; `OnlinePaymentProviderInterface::refund()` takes the currency of the order (optional last argument, existing implementations accept it).
- Supplier feeds: the address check only looked at the host name as a string (`http://[::1]/`, a numeric host, a name resolving to a private address passed) and redirects were followed freely. The address goes through `OutboundUrlPolicy` and each redirect (up to 3) is checked again; the Basic password is not sent to another host. The check is stricter than before: an address with `user:pass@` (use the Basic login fields), a host name with non-ASCII letters (use the punycode form) or a host without a dot is refused; a relative `Location` without a leading `/` is not followed.
- Installer: `.env` values with `$` (a database password, the store name) are written escaped, so Dotenv does not expand them.
- PRRO: a receipt can be created only for an order of the store being managed.

Carried from Unreleased:

- Storefront header, footer and landing page: until the owner sets a brand title, logo or icon in Appearance, the Nexora logo is shown (a light variant on dark themes) instead of the store name and the shopping-bag placeholder. A brand title, logo or icon set in Appearance replaces it; the installed store name is no longer used as the visible brand. e2e `storefront.spec.ts` checks the default logo.

## 4.0.7 — 2026-11-13

Fix of the 4.0.6 archive: it was built with Composer 1, which drops `vendor/composer/InstalledVersions.php`, and the installer stopped with "dependencies have been installed with Composer 1". The packagers now require Composer 2 and the package verifier rejects an archive without that file. Also: the installer language selector works, product translations are typed in the product form, and a double-sent checkout form returns the one order. Version 4.0.7 is written in PlatformVersion, release.json, release-manifest.json, package.json, package-lock.json, the default theme, the demo tag, README, README_EN and INSTALL_UK.

- Installer (`setup.php`): the language selector now switches the page at once (it had no handler and only worked without JavaScript); the failure message names the log file (`var/log/installer.log`) where the diagnostic code is explained.
- Product form: the other languages are typed in the form itself (General tab → Translations: one tab per language with name, short description, description and SEO title/description) and saved together with the product, on create and on edit; the language bar above the tabs is gone. A language left empty is skipped.
- Checkout: the same form sent twice at once (double click, retry) returns the order the first request created instead of an error page; e2e `order-integrity` also checks that a later price change leaves the order and what the buyer sees unchanged.
- Admin accessibility (WCAG 2.2 AA): the audit of all 93 menu screens found 8 groups of violations; fixed. Controls without a visible label get a name from the table header, title or field name (`initAccessibleNames`), icon-only buttons and image links are named, the all-sections button no longer sits inside `role=tablist`, language tabs are toggle buttons, checkboxes are 24 px, links in text are underlined, code blocks that scroll take focus. New CI checks: every admin screen, the signed-in customer account and the keyboard (skip link, visible focus, menu from the keyboard).
- `docs/TZ_AUDIT.md`: the specification audited section by section, each item marked as checked by a run, partly checked, not checked or deviating.

## 4.0.6 — 2026-11-12

Architecture release: module boundaries enforced by Deptrac (32 → 0 violations). Version 4.0.6 is written in PlatformVersion, release.json, release-manifest.json, package.json, package-lock.json, the default theme, the demo tag, README, README_EN and INSTALL_UK. No migrations, no behaviour changes.

- Architecture: Core no longer depends on modules (Deptrac: 0 violations). Extension providers reach their module through `ExtensionProviderSinkInterface` (one sink per capability in Payment, Shipping, ProductPage, Ai); `commerce:work` and the terminate subscriber drain every `DeferredWorkerInterface` (Notification's outbox is one); the installer takes `?DemoDataInstallerInterface` and hashes the first administrator through the `AdminAccount` marker; `AdminExtensionRouteController` moved to `Modules\Admin\Http`. Extension SDK methods and the `commerce:work` output are unchanged; `TrustedExtensionContext`/`TrustedExtensionRuntimeLoader` constructors take `ExtensionProviderSinks` instead of five registries (internal).
- Architecture: the 16 Application→Infrastructure/Http dependencies reported by Deptrac now go through contracts (`Storefront\Contract\{MoneyFormatter,StorefrontCatalogReader,PickupPointResolver,CatalogCacheVersion}Interface`, `Content\Contract\LatestArticlesInterface`, `Appearance\Contract\StorefrontPresentationReaderInterface`, `Catalog\Application\ProductEditQueryInterface::variantsForEdit`, `SupportChat\Application\TelegramApiInterface`, `GoogleCommerce\Application\MerchantApiInterface`, `Seo\Domain\SitemapVisibility`). Behaviour is unchanged; the cross-module baseline in `config/architecture/module_boundaries.json` is empty. Deptrac: 32 → 16 violations (all Core→Modules).

## 4.0.5 — 2026-11-12

Storefront speed (CSS split by page), accessibility of search, security patches of Symfony. Version 4.0.5 is written in PlatformVersion, release.json, release-manifest.json, package.json, package-lock.json, the default theme, the demo tag, README, README_EN and INSTALL_UK. No migrations.

- Storefront search: the live suggestions are a proper combobox (`role=combobox`/`listbox`/`option`, `aria-expanded`, `aria-activedescendant`); Arrow Up/Down move over the suggestions and Enter opens the highlighted one.
- Catalog paging: the newest request wins (earlier ones are aborted). Before, a click or the Back button during loading was ignored and the address no longer matched the grid.
- Build: the asset budgets are now measured on the compiled files in `public/build` (before, on the old copies in `public/assets`, which let the real size pass unnoticed); the limits are set to the current sizes so the guard catches growth. ESLint knows `PerformanceObserver` (the lint error in the Web Vitals code). The favicon links in the default theme are no longer printed twice.
- Security: `composer.lock` updated to the patched Symfony 8.1.10-8.1.11 line (63 packages, patch/minor only); `composer audit` reported 22 advisories (trusted-proxy ranges, HtmlSanitizer, http-foundation access_control/host, MIME header injection and others) and reports none now.
- Storefront CSS is split by page: `storefront.css` keeps what several page groups share (19.5 KB Brotli, was 29.1 KB); rules used by one group only moved to `assets/storefront/pages/{product,cart,home,account,blog}.css`, loaded through `page_css` like the forum and landing styles (1.5-4.4 KB Brotli each). Measured with Playwright coverage: the CSS a page downloads fell from 235 KB to 146-175 KB raw and the used share rose from 9-20 % to 12-27 %; full-page screenshots of 16 pages in light/dark and desktop/mobile are pixel-identical. Each file has its own budget in `config/performance/asset-budgets.json`.

## 4.0.4 — 2026-11-09

Google Merchant Center features, the Google Pay button, phone layout fixes and photo/badge fixes. Version 4.0.4 is written in PlatformVersion, release.json, release-manifest.json, package.json, package-lock.json, the default theme, the demo tag, README, README_EN and INSTALL_UK.

Migration `Version20270102010000` (database schema 90) adds the new settings columns to `mc_tracking_settings`. Also:

- Product page: the main photo fits its frame on wide screens instead of being cut at the bottom (the frame height comes from aspect-ratio + max-height, so the photo is now placed by position, not by a percentage height).
- Product badges (Sale, New, Bestseller): a restyled rectangle with an icon by default.

Google Merchant Center features. Migration `Version20270102010000` (database schema 90) adds the new settings columns to `mc_tracking_settings`.

- Admin → Analytics and pixels: Google Ads conversion ID and purchase label, Google Customer Reviews Merchant Center ID with the estimated delivery days, and the loyalty program label. Only validated identifiers are stored; the tags load after the visitor accepts marketing cookies.
- Order confirmation page: one Google Ads purchase conversion (with the order number as the transaction ID) and the Google Customer Reviews survey opt-in. Neither is sent for an order that waits for payment or is cancelled.
- Product reviews feed for Google (XML 2.3) at `/feeds/{store}/google-reviews`: published reviews of published products that have a page link; products with reviews turned off are left out. The address is shown in Admin → Feeds.
- Loyalty program in Merchant Center: with the points program on and a label set, the Google XML feed and the Merchant API product sync carry `loyalty_program` with the points a buyer earns (same rule as the points for a paid order).
- Google Pay button: a new payment method "Google Pay" (Admin → Integrations → Connections → Google Pay, needs Stripe connected). The order is placed first, then the buyer lands on `/payment/google-pay/{order}` with the Google Pay button; the card token Google returns is charged through a Stripe PaymentIntent (3-D Secure redirect supported). The PaymentIntent id is the payment reference, so refunds and cancelling work through Stripe; the Stripe webhook also needs `payment_intent.succeeded` and `payment_intent.payment_failed`. TEST environment works without Google approval, PRODUCTION needs the merchant ID and Google's approval.
- Phones, header: the service links (About, Delivery, …) are one menu button instead of a clipped line, the catalogue button is an icon so the search gets the width.
- Phones, spacing: the product page no longer swallows the gap before "Similar products" (an unclosed `<small>` in the question form had put the following blocks inside it), the quick order button has a gap under the buy button, the catalogue toolbar shows the count on its own line.
- Phones, bottom bars: the page padding follows the real height of the checkout and buy bars (`--mc-bar-pad`), the floating buttons (up, chat, cookies) lift over the bar by its real height, the footer keeps room for them.
- uk-UA / ru-RU: the carrier is "Нова пошта" / "Новая почта" instead of "Nova Post".

## 4.0.3 — 2026-10-26

Photo scaling for product images (fit, limited enlargement, dark background, per place, with a preview), fixes found by the review of 4.0.2, and the browser test fixes of the CI. Version 4.0.3 is written in PlatformVersion, release.json, release-manifest.json, package.json, package-lock.json, the default theme, the demo tag, README, README_EN and INSTALL_UK. No new migration.

- Product photos: Admin → Appearance → Storefront has photo scaling next to the background. Background: none, white or dark. Scaling: fit the whole photo (no crop) or fill the frame (crop). Enlarging small photos: never, up to 2x, up to 3x (the default) or without a limit; a photo smaller than its frame is no longer stretched past that factor. The common values can be overridden for catalogue cards, the main product photo and the thumbnails, and a preview shows the effect before saving. Everything is drawn by CSS: the photo files and the cache are not touched, so changing a setting needs no new image files.
- Gallery: the size of the original is passed to the page; a stored size under 16 px is treated as unknown.
- Landing page: the language and currency switchers are readable in the light theme (they were white on white).
- Cart: the "Remove" link button is at least 32 px high.
- 404 log: the "people" filter no longer lists old rows written before the User-Agent was stored; they show under "all". A phone brand "Cubot" is no longer taken for a bot.
- Page builder links: `tel:` values may contain plain spaces (`tel:+380 44 123 45 67`).
- Product blocks: the data-source value of "custom text" and "info card" blocks is read in one place.
- Module settings: reading one value and reading all values share the same default rule.
- Forum and landing styles: the layered overrides are merged into the base rules; the computed styles of the live pages did not change.
- Tests: one `loginAdmin` helper for the browser tests instead of 84 copies; reflection set-up moved into test factories; AVIF checks are separate tests that are skipped visibly when PHP cannot write AVIF.

## 4.0.2 — 2026-10-21

Fixes after 4.0.1: IndexNow new key, e-mail that does not break a request when the server cannot send, migrations that run on a clean database and can be run again, database schema number 89, and the findings of the code, security and correctness review. Version 4.0.2 is written in PlatformVersion, release.json, release-manifest.json, package.json, package-lock.json, the default theme, the demo tag, README, README_EN and INSTALL_UK. Migration Version20270101050000 runs on update.

- IndexNow: the "New key" button makes a new key (the old key file stops opening); a shop that never pressed it keeps its current key.
- Mail: a MAILER_DSN the server cannot use (native://default with a sendmail_path that lacks -t or -bs, as in Laragon) no longer breaks the request or the notification worker; the message stays in the queue with the error and is retried.
- Media: an AVIF size is queued only for a picture that exists, in the current generation, and while the queue holds fewer than 5000 jobs.
- 404 log: an address that a person opened once is no longer switched back to "bots" by a later bot visit.
- Database schema number is 89 (three migrations were added after 88); the migrations of 4.0.1 can be run again after a failed update.
- Builder presence table (mc_layout_presence) was created with the server default collation; a new migration converts it to utf8mb4_unicode_ci like every other table (the database hardening check failed on it).
- Module diagnostics: the signature line says "Declared as a trusted release" (it is read from the module manifest, the signature is checked at install, not on this page).
- Marketplace connections: the sync tables are scrollable on a phone (they were wider than the 390 px screen).
- Page builder: the "fix the fields" notice is built with DOM calls instead of insertAdjacentHTML (the XSS hardening check rejects that sink).
- Icons: heart-handshake, bug and calculator added to the icon library; the GitHub icon on the support page is replaced by git-branch.
- Tests: the crontab test accepts a Windows PHP path; the newsletter e2e test opens the home page, where the block is on by default.

## 4.0.1 — 2026-10-18

Version 4.0.1 is written in PlatformVersion, release.json, release-manifest.json, package.json, package-lock.json, the default theme, the demo tag, README, README_EN and INSTALL_UK. The section collects the fixes listed as "Unreleased" after 4.0.0 (the last items below) and the page builder build. Migrations Version20270101030000 (mc_layout_presence) and Version20270101040000 (mc_not_found_log.last_user_agent, is_bot) run on update. Modules declaring `^3.x || ^4.0` install without changes.

- Page builder, block panel: built-in blocks and blocks from modules are edited with fields from the block description (text, number, list, colour, image, link, multilingual text); the server checks the values on save (link, number range, HEX colour, list option). Layouts saved by 4.0.0 keep every value.
- Page builder, module blocks: blocks from modules are shown on the home page, category, cart, product and checkout, in their place in the layout.
- Page builder, undo and preview: Undo / Redo (up to 100 steps); every edit saves the draft and refreshes the preview of the real page; category, cart, product and checkout show the draft only with a preview token, customers keep seeing the published version.
- Page builder, two editors: saving and publishing compare the layout version; when someone else saved first, the editor sees who and when and chooses to reload or overwrite; an overwritten draft goes to the history. The builder shows who else has the same page open.
- Page builder: after publishing, the builder no longer opens the older auto-saved draft (the edit looked lost); publishing moves that draft to the archive.
- Landing page and forum use the storefront style. With the cart switched off, comparison, the sticky buy bar, related products and product blocks show no buy buttons and no availability.
- Inquiries: "Found it cheaper" shows the product, the competitor link and price in the e-mail subject and the inquiry card.
- Cache menu shows the size of the storefront filter cache and of the application cache and can recount it. The AI key can be shown; a saved key is marked.
- 404 log stores the User-Agent and marks bots, with a filter people / bots; selected addresses get a redirect in one action without duplicates. The SEO template legend lists only the variables of the selected type.
- Module log: installs and updates are filtered by module and action and exported to CSV without settings and secrets. A module diagnostics page shows compatibility, signature, permissions, migrations and recent events of the module.
- Fixes from the check of this build: breadcrumbs on the store page, the auto-fix button on a narrow screen, the size of contact links in the header.
- Internal: the market warehouse is chosen in one place (MarketStockLocation::locationId instead of six copies of the SQL); a test covers the transfer of module settings on update and their absence after rollback; the i18n hard-coded text check works on Windows.

- AI batch translation: a job that needs more requests than are left today no longer holds up the smaller jobs of the batch, and the batch no longer switches between "running" and "limit" all day (it wakes up on a new day or when the limit is raised); "Retry failed" does nothing for a cancelled batch (the button is hidden); a name that reads the same in both languages is not sent again after the AI translated the product; two clicks on "Start" no longer queue every job twice (MySQL lock); the counts "for review" and the progress bars refresh without a reload. Glossary: saving keeps the fixed translations of languages that are switched off.
- Extension settings: an update starts from the lower version whose settings were saved last (edits made after a rollback are no longer lost); a secret of a field the new version no longer has is not carried over, not given to the module and removed on the next save; a secret that cannot be decrypted (vault key replaced) no longer empties all settings of the module, only itself, with a log entry; TrustedExtensionContext::setting() reads one row.
- Admin: AI bulk actions in the product list appear only with an AI provider switched on; menu item «Вітрина» in Ukrainian; help popovers near the right edge open to the left, the icon no longer stands before a label written in a span; the explanation under a checkbox starts on its own line; a wrong quick stock value shows one message, not two; a market without an active warehouse gets its own message instead of "skipped without stock tracking", and the product form reads the stock of the same active warehouse as the list; the roles page fits a 390 px screen; better contrast of the OpenCart card in the migration centre.
- Bonus package Store_Health_Endpoint_v1.0.0.zip is signed again, with the new publisher key nexora.bonus.2027 (added to config/extensions/trusted-publishers.json; nexora.bonus.2026 stays trusted), and installs on 4.0. The secret half of the key is kept outside the repository.
- Images: sizes are made with libvips (its `vips` tool) when the server has it and with GD otherwise; a size libvips fails to make is made with GD. libvips also makes AVIF where PHP's GD cannot, so "AVIF with a WebP fallback" works on more servers. The AVIF of a photo that is not a main product photo is no longer encoded during the page request: the request queues it and gets the WebP of the same size (cached 5 minutes), and `commerce:media:warm` (every 15 minutes) makes the queued AVIF files. Media library > Image processing shows the engine and the queue length. New optional settings `MEDIA_IMAGE_ENGINE` (auto | gd) and `MEDIA_VIPS_BINARY`. New dependency symfony/process. JPEG XL is not made (only Safari shows it).

## 4.0.0 — 2026-10-17

Version 4.0.0 is written in PlatformVersion, release.json, release-manifest.json, package.json, package-lock.json, the default theme, the demo tag, README, README_EN and INSTALL_UK. The section collects the changes listed as "Unreleased" after 3.97.23 (below) and this build. Migration Version20270101010000 adds mc_ai_glossary, mc_ai_batch and mc_ai_batch_job.

- Catalogue lists: the category list shows the number of products in each category, counting subcategories without duplicates (the number of the category itself is in the tip), in the tree and in search mode; the number links to the product list filtered by that category, and that filter now includes subcategories. Products: a "Stock" column with an inline field like the quick price (Enter or leaving the field saves, Esc restores, only numbers >= 0 with up to 6 decimals, a comma counts as a dot); a product with variants shows the sum and a "Variants (N)" link instead of the field. Bulk action "Zero stock" sets every variant of the selected products to 0 at the market's warehouse, with a confirmation, an "Undo" notice and products without a stock record counted as skipped. The status column is a switch only; the state is in its title and aria-label.
- AI result shown: every AI helper shows a preview of each generated field (300 characters, "Show in full"), the field it went into and "Show field", which opens the right tab, scrolls to the field and highlights it for 2 s. "Inserted" is reported only for fields that were written; when no field is found the preview has a "Copy" button, and an empty answer for a field is named. The photo card and the draft write only into the fields of their own product form. The reply buttons for reviews and questions had their target selectors as literal Twig text and never matched; fixed.
- Rich-text editor colours: the text and background colour buttons open one panel with a saturation/brightness field and a hue strip (mouse, touch, keyboard), a HEX field with preview and "Apply" (Enter applies, an invalid value is highlighted), one row of 10 popular colours, one row of up to 10 recent colours kept in the browser separately for text and background, and "No colour".
- Logo only: with "Show the shop name" off, or with an empty brand name and a logo, the name is no longer shown in the header (desktop and mobile line), footer, landing page and checkout footer; the page title, alt, aria, og:site_name and JSON-LD keep the shop name. Store e-mails take the shop name instead of "Nexora Commerce". Logo height in the header is a setting (32-96 px, default 48, at most 260 px wide, 44 px on phones); the logo field says the recommended file size (520x130 px, 4:1, PNG/SVG/WebP with a transparent background).
- Batch translation (Catalogue → AI batch translation): products, categories and brands into the chosen languages, "untranslated only" (no translation, empty fields or a copy of the main language; the default) or "translate everything again" (asks first). Jobs run in the background through the scheduler task ai_batch (every 5 minutes, 50 s per run, command commerce:ai:batch) and with "Process now"; progress per language (done, failed, left); pause, resume, cancel, "Retry failed" (a job fails after 3 attempts with the reason). When the daily AI limit is used up the batch shows "Paused until tomorrow (limit)" and continues the next day. Starting again does not duplicate jobs that are still waiting.
- One request per product and language: the new AI task translate_fields sends all short fields of one entity and language as one JSON request; fields over 6,000 characters go in parts as before. The translation page of a product uses it too.
- Glossary (System → AI assistant): terms that are never translated (replaced by markers before the request and put back after; a translation that loses a marker is refused) and terms with a fixed translation per language. It applies to single translations, "Translate all languages", batch translation and translation services from extensions.
- Bulk AI on selected products: "AI: descriptions", "AI: SEO meta" and "AI: translate selected" in the product list bulk actions. Generated texts go to "For review" (before / after) and reach the product only after "Apply" or "Apply all"; "Reject" drops them; an applied result can be undone. "Empty fields only" is the default.
- Hints: help icons with what the field does, an example and where to get the value on Appearance → Storefront, the product and category lists and forms, translations, AI settings, batch translation and review. New help page "Getting started" (10 steps from installation to the first order, docs/GETTING_STARTED_UK.md), linked from the dashboard.
- Modules: docs/DEVELOPER_MODULES_UK.md — from scaffold to installation and update, four examples that pack and validate (settings, product block, remote integration with a webhook, signed trusted PHP module with an event, a cron task and an admin page), a cheat sheet of events, slots and contracts, debugging, and what a module can and cannot change. Extension core fixes found while writing it: multilingual setting fields are saved per store language; settings are carried over to a new module version (new fields get their defaults) and a trusted module reads them through TrustedExtensionContext::settings(); commerce.order.cancelled, commerce.order.completed and commerce.payment.status_changed carry store_id and reach API webhook subscribers; commerce:extension:list-events prints the 10 events the core publishes (--all adds the reserved names).
- Admin access: the AI photo card route and the PRRO receipt send route now have permission mappings; sending a receipt is limited to the store of the admin context.
- Extension core constraint: the `core` field of a module manifest accepts alternatives with `||` (for example `^3.4.8 || ^4.0.0`); the package validator and the update preflight check use the same rule. The first-party manifests (bonus extensions and themes, documentation examples) say `^3.x || ^4.0`, so they install on 4.0.
- Release: tools/package-production.php builds the production archive on Windows and Linux without rsync or zip (same checks and exclusions as package-production.sh, vendor without dev packages installed in the stage copy, release manifest and SHA256SUMS).
- Merged from main (owner's changes made in parallel with this build): quality tooling (PHPStan with a strict level 5 profile, PHPCS with forbidden shell functions, Rector main-only workflow, Deptrac, source integrity and duplicate-code CI jobs) and the shared Quality Fixer agent for Codex and Claude Code; runtime errors of AI, CRM, marketplace, migration, messaging and installment payment providers are localized; the installer writes every messenger and installment environment variable (OFF by default); admin and storefront CSS use the shared radius, layer, shadow and type tokens; genuine Lucide icons; fiscal receipt and AI product import admin routes are explicitly authorized; the source-map-js advisory is fixed in the npm lockfile; a Nexora project support page in the admin.
- Known issue: the bonus package Store_Health_Endpoint_v1.0.0.zip is not re-signed and does not install on 4.0; re-sign it with `php bin/console commerce:extension:pack bonus/extensions/src/nexora.store_health -o bonus/extensions/packages/Store_Health_Endpoint_v1.0.0.zip`, then `php bin/console commerce:extension:sign bonus/extensions/packages/Store_Health_Endpoint_v1.0.0.zip <path to the nexora.bonus.2026 secret key>`.
- Not in this release: extension block settings in the page builder inspector, Undo/Redo, live preview and a guard against two people editing one page are planned as a separate builder build.
- Tests: PHPUnit 420 tests, 3 known Windows environment failures (WebPush key generation in OpenSSL x2, crontab path). An admin menu crawl opens every left-menu item without an error.

### Changes after 3.97.23 (listed as Unreleased before)

- AI: a draft or a translation now appears in the visual editor at once and stays when the description is edited afterwards (before, the editor kept showing the old text and the first keystroke threw the AI text away). Category AI fills both the intro and the SEO text and starts from the current text. Long texts (descriptions, articles) are translated in parts and joined back whole instead of being cut at 6,000 characters. "Translate all" asks before replacing existing translations ("Cancel" fills only untranslated fields), and the source language is sent with every translation. Any ISO language can be a target. Photo cards without a visible brand no longer fail, characteristics returned as a list are accepted. Claude gets room for long answers (16,000 tokens), GPT-5/o-series run with low reasoning effort, timeouts are 120 s, a cut-off or blocked answer and the provider's own error message are shown. Built-in Claude list: Sonnet 5.5, Opus 5.5, Haiku 5.5, Fable 5.1. Ukrainian UI says «ШІ» everywhere.
- Storefront: "Similar products" only come from the same category or brand (shared store-wide values such as warranty or shipping time no longer make water "similar" to headphones); the demo links neighbours of the same category only. The coupon banner of the demo says "Special offer" instead of "Check Promotions Engine".
- Admin: the print button of waybill stickers works under the content security policy (it had an inline handler the browser blocked); a "Choose image" click on Appearance → Storefront made while the page is still loading is no longer lost.

- Forum: new hero with counters and one pill search, calmer board and topic cards. Landing: richer default hero (chart, coloured cards, soft glow). Editor toolbar selects show their values. Hotline.ua XML feed. SEO templates: shorter hints. Connections: translated option values.

- Captcha: slider (drag to the end) is the default built-in challenge; it seals time, real pointer events and speed unevenness into the answer, rejects jumps, too-fast/too-slow drags and has hidden trap fields; the "pick the picture" style stays selectable.
- Admin: roles/permissions page rewritten (translated labels, risk badges); header context stays in one row; dashboard hides empty widgets; quality monitor says why a fix did not help.

- Captcha: the built-in challenge is now “pick the named picture among four” (no distorted letters), refreshable without reload; 6 languages.
- Store data: country is a dropdown, the domains field is gone (domains stay as they are); catalogue-only mode no longer shows availability labels/buttons; currency switcher is hidden where there is no catalogue (landing, forum).
- AI provider test and IndexNow now say the real reason (provider status/message, key-file check) instead of a generic error; the AI test works before the provider is switched on.
- Admin tables: row action icons stay in one line; exchange-rate cells no longer wrap.

- Admin: left menu now highlights the current page for Tax/VAT, Connections, CRM order connections, API keys, carriers, update and storefront contacts; quick cache menu in the header (what each cache holds, sizes, clear button that returns to the same page); stronger header contrast.

Customisable dashboard, carrier keys in the admin, replies to returns, options and variants, test fixes. Checked on PHP 8.4 + MySQL 8.4 + Chromium (changed specs pass); the full CI pass is still to do.

- Dashboard: "Customise" lets each administrator drag the blocks (or move them with the arrows) and hide or show them; the layout is saved per administrator and can be reset to the default. Migration Version20261231130000 adds mc_admin_dashboard_layout.
- Carriers: the keys of every delivery service (Nova Post, Ukrposhta, Delivery, DHL, GLS, Meest) can be typed on the Carriers page. They are stored in var/config/carrier-secrets.json (outside the web root), are never shown again and win over the same names in .env. Saving needs the system-settings permission.
- Returns: "Reply to the customer" sends a message by e-mail without changing the status and writes it to the return history; history events and statuses are translated.
- Options and variants: three-step strip (options, create variants, set price and stock), quick-start presets (colour, size, memory, material, gift wrapping), a counter of the variants that will be created, compact variant cards.
- Language bar: SEO templates, the landing page and notification templates use the shared language bar.
- Media settings: a warning appears when the server's PHP cannot write AVIF; the preset then still serves WebP.
- Tests brought in line with the code: dashboard order (quick actions above the figures), own redirects (first form of the page), option fields (the test adds an option if the product has none), sale price instead of the hidden old-price field, mobile payment radio (no forced click under the sticky bar), category SEO (waits for the save redirect), appearance colours (sets the light scheme first), AVIF (skipped on a server without an AVIF encoder).
- Drag and drop (a grip handle on each item, also movable with the arrow keys on the focused handle): option values, options and extra choices of a product; delivery and payment methods (the checkout now follows the chosen order); menu items (saved at once, within the same parent); characteristics; benefit cards and the landing page lists (features, steps, reviews, FAQ). The page builders already had it.
- Test run on a real database (MySQL 8.4, PHP 8.4, Chromium): the changed specs pass; the upload spec waits for its lazy script (marker data-media-ready); the option and SEO-template specs no longer depend on one product id or on the first language tab.
- Public API v1, write side: products, stock, prices and orders can be created and updated with API keys (new scopes), idempotent, with OpenAPI; keys are managed in the admin.
- Instalments: monobank "Покупка частинами" and PrivatBank "Оплата частинами" as payment methods (webhooks and bank polling); keys of payment services are typed on System → Integrations → Connections (stored in var/config/integration-secrets.json, never shown again). Not verified against the live banks: the code follows their public documentation and is tested against stand-ins.
- Import from other platforms: Shopify, WooCommerce, PrestaShop, Prom.ua, Horoshop and any product table (CSV/XLSX/XML) with a dry run, a queue for the photos, 301 redirects and rollback. Migration Version20261231140000.
- Order connections: every new or changed order can be sent to a CRM (KeyCRM, SalesDrive, Bitrix24 presets) or any address with an editable JSON template, a signed request (HMAC) and a secret header; a log of the sends. Migration Version20261231150000. The preset field names are best-effort; check them against the CRM.
- Telegram and Viber for customers: after the order the customer opens the shop's bot with a one-time link and receives every status of that order; /stop switches it off. Never linked by phone number. Webhooks are registered from the Connections page. Migration Version20261231160000 adds mc_messenger_link.
- Marketplaces (Prom.ua): orders from Prom become shop orders once each (matched by the offer id of the Prom feed or by SKU, with the Prom price and delivery text and a note in the order), stock and price are pushed only when they change, and the shop status goes back to Prom ("received", "delivered", "canceled"). Keys and switches on System → Integrations → Connections → Marketplaces, a "Run now" button, a log, the scheduler task marketplace_sync every 5 minutes and the command commerce:marketplace:sync. New marketplaces are one class implementing MarketplaceAdapterInterface. Migration Version20261231170000. Written from the public Prom documentation and tested against a stand-in, not against a live Prom shop; Rozetka and Epicentr stay on their feeds until their seller API access can be checked.
- FOP package (Admin → FOP: income limit): income of the year (payments received by the date of payment, less refunds) against the limit of the single-tax group (167 / 834 / 1167 minimum wages, the minimum wage and an own limit are editable because the figures change every year), the percent used, the room left, a forecast for year end, income by month and quarter, a warning on the dashboard when the warning level is reached, and a CSV book of income for any period for the accountant. A working tool, not tax advice. New order document "Видаткова накладна" (delivery note, numbered VN-yyyy-nnnnnn) next to the invoice and the packing slip. Migration Version20261231180000.
- Store director (Admin → Director, its own switch, off by default): every day it proposes up to three actions from the shop's own numbers, the most useful first: unanswered inquiries, orders waiting for payment, fast-selling products about to run out, products that have not sold for two months. The list is made once a day and shown on the dashboard. The one action that changes data is a reversible sale price (size set on the page, old price kept, "Undo" gives it back unless the price was changed meanwhile); the others open the place to act. The rules are plain and run inside the shop; no language model is used. Migration Version20261231190000.
- VAT / OSS (Admin → VAT / OSS): VAT collected by the country of the buyer per quarter (orders, net, VAT, gross, refunds) with a CSV, the base of a One-Stop-Shop return; and a check of an EU VAT number in VIES (valid, name, address; clear answers for an invalid number, an unavailable service and nonsense input). A helper report, not a tax return. The VIES request follows the public REST description and is tested against a stand-in; the address can be changed with VIES_API_BASE.
- Stripe in Europe: a new optional setting STRIPE_PAYMENT_METHODS (Connections → Payments → Stripe), for example card,ideal,blik,klarna,sepa_debit, asks Stripe Checkout for those methods (iDEAL, BLIK, Klarna, SEPA debit and other local methods); empty keeps Stripe's own choice from the dashboard. Each method must also be switched on in the Stripe dashboard and suit the order currency.
- VAT number of a business buyer at checkout: it is checked in VIES when the order is placed (never blocks the order, never changes the price); the order page shows whether a zero rate (reverse charge) can apply: valid number of another EU country, the shop's own country, invalid, VIES unavailable, or not an EU number. Migration Version20261231200000.
- Reverse charge (Admin → VAT / OSS, off by default): when it is on and VIES confirms the VAT number of a business of another EU country given at checkout, the VAT of the goods is taken off the order total (the order records vat_relief_minor and the mode reverse_charge), the invoice shows "VAT removed (reverse charge)" with the note and the buyer's number, and the checkout tells the buyer about it. A domestic, invalid, unreachable or non-EU number leaves the VAT as it is. The VAT of the delivery is not separated, so check the setting with your accountant. Migration Version20261231220000.
- Upgrade: before it reads the files, upgrade.php repairs directories the web server cannot open (0755) and unreadable files (0644), a common result of unpacking over FTP or with Windows tools; the number of repaired entries goes to var/log/upgrade.log.
- Admin and storefront polish: popovers built on <details> (help tips with the question mark, switchers, menus, column picker) close on a click or tap outside, on Escape, and when another one opens; the question mark is centred on the line of its heading; icon buttons in table cells are always one row, or a compact block of two rows (2 columns for 4 icons, 3 for 5-6), also where the template did not wrap them (a script groups them). Google feed: variants of one product share item_group_id, a single item has none; items without GTIN and MPN carry identifier_exists=no.
- Storefront: a setting "Background under product photos" (Appearance → Storefront; none by default, or white) is applied to every place a photo is shown (cards, gallery, related, cart, compare, search); the dark theme no longer paints white tiles by itself. The home hero shows the same picture in the light and the dark theme. Carousels (product sliders) go round without a jump back to the start (the slides are repeated and the track is moved by one set while it is still; data-loop="off" keeps a strip with ends). Filter lists keep a gap between the values and the scrollbar. Checkout builder: the shipping block can hide the region choice and the city / branch search separately (the buyer then types one address); Twig switches written as |default(true) ignored a "false" and are fixed (checkout company block, home categories block).
- Order board (Orders → Order board): the orders as columns (New, Preparing, Ready for pickup, Shipped, Delivered in the last 14 days); a card is dragged to another stage (or moved with its select, also with the keyboard) and the status changes exactly as on the order page, with the same notice to the customer; a refused move puts the card back and says why. Waybill stickers: select orders in the list and press "Print stickers" for a 100 x 100 mm page per order with the recipient, delivery point, cash-on-delivery amount, comment and a Code 128 barcode of the waybill number (or the order number when there is none).
- Quick view: every product card has an eye button that opens the product in a dialog (photo, price, availability, the description of the product page, add to cart) without leaving the list; Escape or a click outside closes it, buying closes it and updates the cart.
- Product card from a photo (product form, with an AI provider switched on): upload a JPEG, PNG or WebP photo (up to 4 MB) and an optional hint; the model drafts the name, short and full description and notes with the brand and characteristics, and the form fills in; nothing is saved until the person saves, and the instruction forbids inventing a model, size, material or certificate. Works with Claude, OpenAI and Gemini (providers from extensions need to implement ImageTextGenerationProviderInterface). Tested against the request formats of the three providers with stand-ins, not against the live services.
- Quick add (Products → Quick add): one screen for a new product with the photo, name, price, stock, category and texts (the photo helper of the assistant fills the name and texts from the picked photo); the product is created as a draft and opens in the full form for the rest.
- Affiliate programme (Marketing → Affiliate programme): partners with a link ?ref=CODE; the visitor carries the code in a 30-day cookie, an order in that time earns the partner a percentage of the goods (not the delivery), a partner earns nothing on their own orders (same e-mail), unknown or paused codes are ignored. The page shows visits, orders, sales, pending / due (completed orders) / paid commission per partner and a "Pay out" action that records the payout (the money is sent by the owner). Migration Version20261231210000.
- Banner carousel (home builder): neighbouring banners with the new switch "Show as a slide of the banner carousel" become one carousel instead of a row, like the banner module of OpenCart: swipe, arrows, dots, autoplay every N seconds (0 = off, default 5, set on the first slide) that stops on hover, focus, a touch, a hidden tab, reduced motion and data saving; slides out of sight are not reachable with the keyboard. Banners without the switch work as before. The first picture of a carousel is loaded with high priority.
- PageSpeed (mobile product page, 99/100 before): the main product photo is preloaded from the head, so it no longer waits for the stylesheets; accessibility findings fixed: the thumbnail strip is a group, the shop link and the rating link have accessible names that contain their visible text. Still open from that report: the 30 KB storefront stylesheet is mostly unused on one page (a per-page split would cut about 25 KB and 0.3 s of render blocking), and the related-product photos are slightly larger than needed.
- Storefront fixes from the owner's list: checkout and registration ask for "Surname and first name" (new text full_name); the checkout page has no newsletter block and no footer columns (a quiet line only); the newsletter block is shown only on the pages ticked in Appearance → Storefront → Footer (default: home, blog, pages; never on product, catalog, cart); after a swipe in the product gallery the next tap opened the viewer only on the third try (a leftover one-time click guard after each swipe, now a 350 ms guard); in the cart and the slide-in cart a tap on "+" or "−" of one line cancelled the pending update of another line (one shared timer, now one per line) and a stale transition handler could hide the drawer after it was opened again; the catalog button of the header always shows the word "Каталог".
- Admin fixes from the owner's list: subscribers show the source in words and whether the address belongs to a customer who ordered or only subscribed (new filter "Type"); the VIES page says that VIES covers EU numbers only and where Ukrainian numbers are checked; traffic lists (sources, pages, entry pages, campaigns) can show 10, 25, 50 or 100 rows; the media picker has numbered pages and the total instead of "Load more"; the header name of the shop can be switched off (logo only) with "Show the shop name next to the logo"; the colours of the top strip stand in one row; English is drawn with the American flag everywhere; feed centre: language tabs with flag and name, currency chosen from the shop's currencies, copy button next to the URL; notification centre: statuses, channels and types in words; gift cards: card controls moved to their own full-width row (the narrow cell broke the table) and the loyalty form explains how points are earned and spent; the content-language select in the admin header shows the language name.
- Home builder: product blocks can be a grid or a carousel and choose their list (catalogue order, recommended = best sellers, new arrivals) and how many; several product blocks can be added; a new block "Recently viewed" can be placed anywhere (shops that never placed it keep it at the bottom); banners and banner carousels can run across the whole window ("Full window width" on the first banner). Automation rules: the text is a multi-line field with 18 variables (items, phone, e-mail, comment, payment, link and others) inserted with a click and ready-made example messages.
- Date and time fields (admin forms and product add-ons): a styled calendar with month arrows, today, a time selector and "Clear" replaces the browser's own picker; the value keeps the same format, typing still works, `data-native-picker` on an input keeps the browser's picker.
- Storefront stylesheet: forum and landing styles moved out of the shared file into their own (loaded only by those pages): 254 KB -> 226 KB raw for every other page. A deeper split (product, cart, content) needs a coverage run per page first.
- Promotions: the product condition has a picker (search by name or SKU, names as chips) instead of typing ids; GET /admin/api/catalog/products?ids=1,2 answers names for chosen ids. Language tabs built from labels (units, SEO templates, delivery and payment methods, benefits) show the language name without the country part instead of the bare code.
- Floating contact buttons: WhatsApp (new field, migration Version20261231230000) and drawn marks for Viber, WhatsApp, Telegram and Messenger instead of a generic bubble; third-party chat: a loading delay in seconds (the click on the chat button still loads it at once). Hints written with help.hint() are now an info icon next to the field name (a popover) instead of small text under the field. Rich-text editor: colour popover with popular colours, a HEX field (#RGB, #RRGGBB, #RRGGBBAA), the native picker and recent colours; the anchor button is on the main toolbar; image properties (alt text, tooltip, displayed width with 300/600/1000 presets; double-click on a picture) and an alt text made from the file name when none is given; the font-size select is no longer cut. Built-in information pages: the hint explains how to get an own address (duplicate the page). File library: centred upload button; forms: no second save button on a new form.
- Checkout builder: new block "Delivery address" (country, city, street and house or a branch, apartment, postcode). It appears when the shop has no delivery service to choose (or always, with the switch "Show even when delivery services exist"); the typed address becomes the one address line of the order, the chosen country goes to the delivery destination, and the delivery is "to the address" when no carrier is picked. Articles: the related-products field (SKU) is a search by name or code with names as chips.
- Storefront colours: new optional colours for links and links on hover, headings H1/H2/H3, header text and icons, secondary text, borders, block and card background and the cookie banner (background, text, button); an empty value keeps the theme. Landing page: any number of benefits, numbers, steps, reviews and questions (add / remove / drag), the order and visibility of every section (hero, numbers, benefits, steps, reviews, questions, three own blocks of text + picture + button, the contact form and the call-back, quote and consultation forms as sections of the page), page colours (accent, background, text, tinted sections, first screen) and a picture picker from the library; the header menu shows only the sections that are on the page.
- Still open: the contrast test (needs its findings file from a run), Russian admin catalogue, other browsers in CI, vector search (skipped on request), extra columns for supplier price lists.

## 3.97.23 — 2026-10-10

- Browser test for product controls follows the customer-group select. Last full Chromium run: 387 passed, 15 failed; after the fixes above and re-runs only the known older failures remain (contrast, AVIF picture, own redirects, option price action, dashboard order, mobile payment radio, old price field).

## 3.97.22 — 2026-10-10

Browser-test run (Chromium): the tests that still expected the old forms were brought in line with the new ones.

- Admin forum topic page: the actions of a message (hide with reason, delete, ban) sit in one row and no longer overlap.
- Tests follow the intended changes: no code field in customer groups and custom fields (made from the name), SEO URL inside the folded "More" block of the product form, badge background and text colour pickers, mandatory reason when a moderator hides a message, checkout form scoped to avoid the call-back form fields.

## 3.97.21 — 2026-10-10

Bugs found by the first run on PHP 8.4 with a real database.

- Saving a product or category translation failed (the address field of the language was not passed into the transaction) - fixed; this also broke the demo installation.
- The file library routes had no permission mapping - now they follow the media permissions (view / manage).

## 3.97.20 — 2026-10-10

Full verification run.

- Lint errors in the admin script fixed (unused values and argument).
- Checked: typecheck, eslint (0 errors), stylelint, asset build, all tools/check-*.mjs, all bin/*-check.php that need no database, Twig lint, PHP syntax of every file.
- Checked on a clean MariaDB 10.11: all 124 migrations apply in order (including the new 2026-12-29..31 ones); forum schema and OpenCart import runtime checks pass.
- Not runnable in the build sandbox (PHP 8.3 only, the project needs 8.4): PHPUnit (258 of 279 pass, the other 21 stop on PHP 8.4 syntax), kernel boot, Playwright E2E.

## 3.97.19 — 2026-10-10

OpenCart import no longer stops on bad records.

- A record with errors (one product out of a thousand) no longer blocks the whole import: it is skipped, everything else is loaded.
- After the import the page lists every skipped record - type, source id and the reason - so it can be fixed in the old shop or added by hand.

## 3.97.18 — 2026-10-10

Carriers in one place, waybill weight counted automatically.

- New "Carriers" page (under Shipments): every delivery service with what it can do (rates, waybills, tracking, returns), whether it is connected, and which server settings it still lacks - names only, values are never shown. A note says where the keys live (the .env file written by the installer).
- Order page: the weight for the Nova Poshta waybill is the sum of the products' weights; a warning appears when some products have no weight.

## 3.97.17 — 2026-10-10

Fixes found by the project's own static checks (run once over the work of 3.96.7-3.97.16).

- Checks run and clean: Twig syntax of all 261 templates, icons, CSS coverage, design tokens, i18n/template keys, runtime string audit, order documents, forum, security, XSS, SEO baseline, UX, system completeness, release contract.
- Fixed: an icon that was not in the built icon set, a dynamic translation key (now an explicit list), a non-standard breakpoint, a raw font size, classes without styles, README headings (the logo now comes after the version heading), three untranslated error texts, the order-document check now looks for the PDF code in its new place.

## 3.97.16 — 2026-10-10

- Product questions: the answer is e-mailed also to guests who left only an e-mail address (before, only registered customers got it).

## 3.97.15 — 2026-10-10

Shipments list: dates, search, sorting, export.

- Shipments: filter by date range and by tracking number, order number or customer; sort by creation or update date, status, order or carrier (either direction); download the filtered list as CSV. The filters sit in one compact row.

## 3.97.14 — 2026-10-10

Import from OpenCart without a command line, compact variant editor.

- Migration centre: a form to import from an OpenCart / ocStore 3 shop right in the admin (shared hosting has no console): database server, name, user, password (used for the request only, never saved), table prefix, optional folder with the old photos. "Check" only reads and shows counts and problems; "Import" runs only when the check has no errors. The command-line tool stays.
- Product variants: each variant shows SKU, price, stock and status; unit, GTIN, MPN, weight and size are folded into "More options" (same for adding a variant).

## 3.97.13 — 2026-10-10

Badge colours: background and text.

- Product badges (new, sale, bestseller, your own): a free colour now has a background picker and a text picker, each with its HEX box shown once (the page used to add a second, confusing HEX box next to the picker). A live preview shows the badge. An empty text colour is chosen automatically by contrast.
- Migration Version20261231120000 widens the badge tone column so the text colour fits ("#background:#text").

## 3.97.12 — 2026-10-10

Subcategory tiles and coloured service cards.

- Storefront: subcategories on a category page are photo tiles (grid) again; the page always rendered them as small round chips because of a wrong default.
- Customer service page: the five overview cards are coloured by state with icons (the same card standard as the order page).

## 3.97.11 — 2026-10-10

One language bar per page, B2B overview.

- Pages with many per-language fields (delivery and payment methods, benefits): a single language bar at the top of the page, instead of one bar for every method.
- B2B: coloured overview cards (companies, waiting for approval, price lists, turnover, unpaid); the table header no longer breaks the column alignment; the company edit form opened inside the table keeps within the page width.

## 3.97.10 — 2026-10-10

Import progress and a fuller export.

- Import wizard: "apply" runs in steps of 100 rows with a progress bar that shows how many rows are done, created, updated and failed, and lists the first errors. "Preview" works as before. (Matching the file's columns to the shop's fields, with suggestions and saved profiles, was already in the wizard.)
- Product export: new columns - category names, page address (url), h1, meta title, meta description, the main photo and all photos (relative addresses). The importer ignores the columns it does not know, so an export can be edited and imported back.

## 3.97.9 — 2026-10-10

Text editor and spelling.

- The rich text editor offers an emoji palette (a 😊 button with about 80 common emoji that are inserted as plain text) instead of the inline-icon picker; icons already placed in old texts still display.
- Spell checking: every large text field of the admin (letters, descriptions, notes) gets the browser's spell checker, in the language of the content (the language tab or the page language). Code fields are left alone.

## 3.97.8 — 2026-10-10

Quick order is visible, customer requests are answered from the request.

- Quick order: switched on by default; the window asks for name and phone, plus an optional e-mail and comment. The comment arrives with the request.
- Customer requests (admin): compact cards instead of a wide table, coloured status cards with an "All" tab, the product photo and link, tap-to-call and mail links, the order of the request kept (new first).
- Answer from the request: "Reply" sends the text to the customer by e-mail in the shop's letter style or by SMS (when the SMS gateway is on); the request moves to "In progress" and a dated note records how it was answered.
- Request statuses are translated.

## 3.97.7 — 2026-10-10

Customer groups you can actually use.

- A customer's group is chosen from the list of real groups (with their names) in the customer card and in the customer list; the list filter offers every group, also the ones with no customers yet. Before, it was a free text field and only groups that already had customers could be filtered.
- A new group needs only a name (the technical code is made from it); the group list no longer shows codes, the customer count links to the filtered customer list.
- The page now explains where a group works: after sign-in, in the customer card, and as per-product group prices.

## 3.97.6 — 2026-10-10

Fewer technical fields, price lists from a file.

- Extra product fields: only the name and the type are asked; the technical code is built from the name (no need to invent "warranty_months"), and the code and sort columns are gone from the list.
- Suppliers: a price list can be uploaded from the computer (XML, YML or CSV up to 100 MB) instead of a link; it is stored privately and used by every run until a new file replaces it. A link is still possible.

## 3.97.5 — 2026-10-10

Confirmation page and readable codes.

- E-mail confirmation: the link opens its own result page (confirmed / link invalid) with buttons to the account, the sign-in and the shop, instead of dropping the visitor on the home or login page.
- Order events: the details cell shows labelled values (status changes, amounts in money, yes/no) instead of raw JSON; dates are shortened to minutes.
- Returns: status, reason and resolution are translated in the list and in the return card; attribute types ("text", "decimal", ...) are translated in the catalog attributes form.

## 3.97.4 — 2026-10-10

Orders, invoices and shipments.

- Order page: the four top cards are coloured by state (order status, payment, amount, customer) with icons; ordered items show the product photo; quantities no longer carry six zeros ("2" instead of "2.000000") in orders, invoices, e-mails, the cart, checkout and the product list.
- Invoices and packing slips: the shop logo and a small photo of each product are embedded (works in the PDF too); the delivery data reads as the carrier plus city and address instead of raw JSON; document type and date are readable in the order's document list.
- One click "Send to customer" next to every document: the PDF goes to the customer's e-mail as an attachment with a ready subject and text.
- Shipments: the registration form asks only for the carrier (a list) and the tracking number; the rest is under "More options". A hand-typed tracking number can be corrected with the pencil icon; the change is dated and signed ("edited ..."), written to the shipment history and copied to the delivery record. Numbers created by the carrier cannot be edited by hand.
- Migration Version20261231110000 adds mc_shipment.tracking_edited_at and tracking_edited_by.

## 3.97.3 — 2026-10-10

New Nexora logo.

- New brand files in public/assets/branding: the mark (nexora-mark.png, 192/512 and a maskable 512), the horizontal and stacked logos with transparent background, each in a dark-text and a light-text (nexora-logo-light) version, favicon.ico (16-64 px), favicon-32.png and the 180 px touch icon.
- Used in the admin (sidebar, sign-in and two-step pages, tab icon), the installer and upgrade pages, the storefront's default tab icon, the web app manifest (real 192 and 512 icons plus a maskable one when the store has no icon of its own), and the README.
- The old SVG mark and logo are removed.

## 3.97.2 — 2026-10-10

File libraries for product documents and digital downloads.

- New "Files" page in the admin (next to the photo library) with two libraries: documents (PDF/TXT, public) and digital downloads (private). Folders, search, new folder, upload from the computer.
- The product form no longer asks for a file from the computer: "Choose a document" and "Choose a file for download" open a window with the same library (folders, search, new folder, upload). A file uploaded in that window is chosen at once. One file can be attached to any number of products.
- A new digital product opens on its "Digital files" section right after it is created, with a prompt to add the file.
- Migration Version20261231100000 adds mc_file_folder and mc_file_item. The old direct upload still works for existing forms and integrations.

## 3.97.1 — 2026-10-10

Product card, first pass: fewer fields, real controls instead of text codes.

- Prices by customer group are rows: pick a group from the list, enter the price, add as many rows as there are groups. Quantity price breaks are rows too ("from quantity" and price) instead of a "5=450, 10=420" text.
- "Related products" and "Bought together" are filled through a search box (by name or article) with chips, and a "Suggest from the category" button; the stored value is still the list of articles.
- The "Old price" field is gone from the form (the stored value is kept); the sale price with its start and end date is the way to run a discount.
- Rarely used fields (page address, unit, GTIN, MPN, purchase mode, button text, delivery note) are folded into "More options".
- Characteristics no longer show technical codes.
- New admin endpoint /admin/catalog/products/lookup (product search for the pickers).

## 3.97.0 — 2026-10-10

Languages in the URL.

- The default language stays at the root ("/catalog"); every other language has its own prefix ("/ru/catalog", "/en/catalog"; "/en-us/" and "/en-gb/" when two languages share a code). The prefix is cut off before routing, so every page works in every language, and generated links, forms, redirects and plain "/path" links of the page carry it again.
- "?lang=ru-RU" is now a one-time switch: it sets the language cookie and redirects to the language address. A returning visitor who chose another language is sent from the root to the prefixed address (pages only; forms, AJAX, files and feeds are not redirected).
- Every product, category, article and the home page carries hreflang links for all its languages (with x-default), and the canonical address of a prefixed page is the prefixed one. The sitemap lists prefixed addresses for non-default languages, and robots.txt blocks the private pages in every language.
- The language switcher links directly to the same page's address in the other language (the product's own address when it has one).
- Admin: the translation page of a product or category has an editable page address (URL) for each language; changing it keeps the old address as a redirect.
- Last-known-good page cache is kept per language; the canonical-host redirect keeps the language prefix.

## 3.96.9 — 2026-10-10

Interface fixes from the first review round.

- Product page: badges (sale, new, discount) sit on the photo, like in the catalog card, not next to the title.
- Admin security: copy buttons for the TOTP secret and for all recovery codes.
- Admin tables: the "Actions" column and its header are centred.
- Admin tabs are now clearly visible: bordered buttons, the active one filled with the accent colour.
- Admin forms: the Save button is repeated in the page header, so the long forms do not need scrolling to save.
- Category tree: folded on the first visit, then each branch stays open or folded as the admin left it; a drag handle marks rows that can be moved.
- The separate "Image ALT" admin page is gone: photos without their own ALT text get it from the name automatically on the storefront.

## 3.96.8 — 2026-10-10

Forum: reasons for hidden messages, reports reach moderators, topic header, slow mode.

- Hiding a message now takes a reason (storefront moderators and admin). The author gets an e-mail with the reason and a quote of the message, and still sees the hidden message with the reason in the topic (nobody else does).
- A report on a message from the topic now also e-mails the moderators of that topic (the admin queue is unchanged).
- Topic header: moderators of the topic and the admin can pin a formatted note (rules, summary, links) above the messages on every page of the topic.
- Slow mode: a topic can allow one message per member every N seconds; moderators of the topic are exempt. Set by a moderator in the topic or by the admin.
- Migration Version20261230100000 adds mc_forum_post.hidden_reason, mc_forum_topic.header_text and mc_forum_topic.slow_mode_seconds. Run migrations before opening forum topics.
- Header and slow-mode changes are written to the moderator log.
- Not run in this release: the full E2E/CI suite (accumulated for one pass).

## 3.96.7 — 2026-10-10

Hidden products stay hidden, itemised partial return receipts, forum warnings and moderator log.

- Catalog: a product hidden from the catalog no longer appears in "Related" and "Complementary" blocks (manual and automatic), in category product counts, in filter facets or in the sitemap. It stays reachable by its direct link.
- PRRO: a partial-refund receipt now lists real goods. It uses the items of a return request when their refunds add up to the refunded amount, or whole units of a single order line; otherwise it keeps the single "Partial refund" line.
- Forum: members can be warned (1-3 points, expiring). Three active points ban the member automatically for seven days. A new "Warnings" tab in the forum admin lists and revokes them.
- Forum: every ban, warning, hide, restore and delete by the shop team or a topic moderator is written to a moderator log (new "Moderator log" tab).
- Migration Version20261229100000 adds mc_forum_warning and mc_forum_mod_log; moderation keeps working before it runs.
- Not run in this release: the full E2E/CI suite (accumulated for one pass).

## 3.96.6 — 2026-10-06

PHP 8.4 CSV deprecations removed.

- fgetcsv() and fputcsv() calls in supplier feeds, product feeds, catalog import/export, universal import, admin audit/stock-request exports and analytics export now pass the $escape parameter explicitly (empty string, RFC 4180), so PHP 8.4 raises no deprecation and the behaviour stays the same on PHP 9.
- Forum: the destructive "delete message" form no longer uses an inline onsubmit handler (blocked by CSP); the storefront runtime confirms any form with data-confirm.
- Admin: Demo data and PRRO controllers no longer show raw exception messages for unexpected errors; they log the exception and show a generic message.
- Checks: forum-community-v2-check expects the real post vote route (storefront_forum_post_vote); i18n-template-check enforces only uk-UA and en-US (other catalogs are not maintained for now).
- Test suite: PendingMigrationsTest no longer errors in tearDown when pdo_sqlite is missing and the test is skipped.

## 3.96.5 — 2026-10-06

Browser installer writes the canonical-host and supplier-host settings.

- The installer now includes COMMERCE_CANONICAL_REDIRECT and COMMERCE_SUPPLIER_ALLOW_PRIVATE_HOSTS in the generated environment file (required by the production release check).
