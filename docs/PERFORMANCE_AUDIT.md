# Performance audit

The project defines explicit storefront/admin latency budgets in `config/performance/budgets.json` for 10k, 100k and 500k product profiles.

Run static readiness without a deployed store:

`php bin/performance-audit.php 500k`

Run live HTTP probes against a deployed environment:

`PERF_BASE_URL=https://shop.example PERF_PRODUCT_PATH=/actual-product PERF_CATEGORY_PATH=/actual-category php bin/performance-audit.php 100k`

The live runner performs repeated requests and evaluates p95 latency. It is intentionally not presented as a substitute for full load testing. Production certification must run realistic concurrent traffic with a populated MySQL and MariaDB dataset and record category, search, product, cart, checkout, admin catalog, imports, sitemap/feed generation and background workers.

Required test datasets are 10,000, 100,000 and 500,000 products with representative variants, prices, stock, categories, attributes, media and orders. Query plans must be captured with EXPLAIN/EXPLAIN ANALYZE before adding indexes. New indexes are accepted only for measured hot paths and must be checked for write-amplification and redundancy.

The current SOURCE package has no database or web server in its release artifact, so a static-readiness result is not a performance claim.

## Concurrent traffic profile

The repository includes `qa/load/k6-storefront.js`. Run the same populated database at progressively higher concurrency, for example `VUS=50`, `VUS=250` and `VUS=1000`, while collecting DB, PHP-FPM, queue and host metrics. Do not treat virtual-user count as a capacity guarantee: the accepted capacity is the highest level that remains inside the configured p95/p99/error budgets on the target topology.

## Core Web Vitals

- Real visitors: a quarter of the visits report LCP, CLS and INP once, when the page is hidden (`/rum/vitals`, no identifiers, table `mc_web_vital`, kept 90 days). Admin → Analytics → Traffic → Site speed shows the 75th percentile per page kind and device, rated against the Google limits (LCP 2500 ms, INP 200 ms, CLS 0.1).
- Lab: `tests/e2e/web-vitals.spec.ts` keeps CLS under 0.1 and LCP under 4 s on the home page, catalogue and cart, and checks that the first catalogue cards are loaded at once (`loading=eager`, `fetchpriority=high` for the first two).
- The first request for a picture size that was not generated yet builds it on the spot, which can make the first visitor's LCP several seconds slower; warm the media cache after a large import.

The dedicated Performance and network audit workflow measures cold/warm browser loads on real demo routes at desktop, simulated 4G and slow 3G, records LCP, CLS, TTFB and transfer bytes, and exercises Workbox offline behavior. Demo results are not a production capacity claim.

For the dedicated audit only, E2E_STATIC_CACHE=1 enables static cache headers, ETags and precompressed assets in the local PHP router. This distinguishes production-like warm loads from the default PHP development server. The report identifies the six largest transferred resources per route. Network-adaptive search cancels obsolete requests and increases debounce on constrained connections; optional quick-view description fetching is omitted on slow links or Save-Data, while the product link remains available.

Default light/dark branding is lazy loaded so the hidden variant is not fetched until selected. Hero and promotional images use named media srcsets; offscreen catalog cards have low fetch priority. Speculative navigation is disabled when the request carries Save-Data: on. The dedicated audit checks these properties and simulates public media cache headers as well as build assets.

The separate Server cache and SQL audit runs on isolated demo databases for filesystem, Redis and Valkey profiles. It records representative read-only EXPLAIN JSON plans, first/repeated HTTP timings, concurrent 4/8-client traffic, Redis/Valkey hit counters and memory snapshots. It requires shared cache hits for the two distributed profiles. These are demo smoke measurements, not certification of 10k/100k/500k catalogs. Equivalent filter permutations now share a cache identity without changing query semantics.

Large catalog load audit: isolated MySQL and Valkey jobs generate exactly 10,000, 100,000 and 500,000 products, with real SEO routes, prices, category membership, variants and SQL search documents. The synthetic additions are single-variant digital products in one locale/category, without extra inventory or images; this is a cardinality baseline, not a realistic full-store certification. The seed script refuses all databases except the explicitly authorized disposable loopback CI database. Reports include fixture size, SQL plans, repeated HTTP latency and 4/8/16-client throughput. Do not extrapolate results to production capacity.

Motion: catalog skeletons mirror the existing product count, card dimensions and responsive grid; initial SSR never waits for skeletons. Resource-constrained clients use a light animation budget based on Save-Data, connection type, device memory and CPU count. Same-origin cross-document View Transitions opt in only with full motion, sufficient resources and browser support. Touch/constrained clients avoid backdrop blur and animated shadows. Dedicated rendering diagnostics sample frame cadence and long tasks; shared CI FPS is informational, not a hardware guarantee.

The rendering probe also records CDP TaskDuration, ScriptDuration, LayoutDuration and RecalcStyleDuration deltas with normal and 4x CPU throttling. These describe main-thread work during the sampled interaction, not whole-device CPU utilization. The catalog skeleton regression asserts the original card width and reserved height.

Skeleton verification now exercises all seven visual concepts at 320, 390, 768 and 1440 CSS pixels, comparing card count, grid columns and reserved dimensions, and capturing the loading state. Load audits log the exact failed HTTP route and partial measurements rather than concealing a timeout.

Homepage product blocks now use the existing context-sensitive catalog cache and omit total counts when there is no pager. The active home layout is loaded once. Large-catalog failures preserve MySQL statement digests and active query diagnostics. Theme tests intercept only the exact pagination URL and wait for handlers before unregistering them.

Large-catalog audit runs full SQL reindex as an independent measured CLI step before HTTP traffic, preserving elapsed time and peak RSS. The scale profiles no longer execute pseudo-cron on storefront requests. This matches the documented independent scheduler deployment, not a relaxation of HTTP timeouts. The cart skeleton test uses a real fetch response gated in browser code rather than engine-dependent route interception.

Observed in the 500k run: translation batch scans examined 1,502,490,990 rows and variant scans 1,501,500,000 rows. Batch document reads now use existing product-leading indexes, and the expensive paginated candidate/count queries explicitly retain indexed join order. Catalog cache TTL begins after computation, not before it. Synthetic products now use the actual default store locale, active default market and its currency, and the HTTP audit checks the returned product and search content, not just status. ANALYZE TABLE is run after fixture import in CI; this is not a substitute for testing organic production data.


## Release 26: database-first profiling

The core schema already uses BIGINT UNSIGNED clustered keys and BINARY(16) public UUIDv7 IDs; PublicIdFactory generates UUIDv7. Doctrine DBAL reads associative arrays, not ORM entities. Typed attribute rows are a bounded EAV-like model, with indexed numeric/boolean/hash values. Keep dynamic merchant attributes normalized until a representative benchmark proves a JSON projection helps; generated columns are appropriate for fixed, measured fields, not every user-defined attribute. Preserve MySQL/MariaDB portability.

Database runtime QA now verifies InnoDB plus the existing utf8mb4_unicode_ci contract and compact ID types on the hot core tables. Forum board listing batches latest-topic lookups in two queries regardless of board count (one when empty). Correlated SQL still needs EXPLAIN on populated forums; the reduced round trips alone are not a measured latency claim.

Run the k6 read-only workload against a disposable or explicitly authorized staging shop with a populated database:
`BASE_URL=https://staging.example SEARCH_TERM=scaleitem FORUM_ENABLED=1 PRODUCT_PATH=/known-product VUS=50 DURATION=2m k6 run qa/load/k6-storefront.js`
It enforces HTTP 200 and per-route p95/p99 thresholds; use the actual canonical routes and enable forum only where installed. It measures guest cart reads, not add-to-cart/checkout mutations.

Capture a baseline before modifying indexes: use a bounded slow-query capture in staging (long_query_time=0.1, log_queries_not_using_indexes only during a controlled sample), record the previous settings and restore them after the run. Restrict slow-log access because SQL may contain customer data; analyze locally with pt-query-digest and retain sanitized aggregates only. Do not change global logging automatically on shared hosting. Compare EXPLAIN, query count, p95/p99, CPU, peak RSS, rows examined and write overhead on identical datasets. SPX/Blackfire are optional staging profilers, never required for ordinary hosting.

Existing durable outbox and leased workers are not replaced wholesale by Messenger; assess each task's retry, idempotency, locking and cron budget before migration. Redis/Valkey are optional existing profiles. Test FrankenPHP/RoadRunner separately for per-request state reset and store/customer isolation. No worker mode, Rust sidecar or order partitioning is enabled by this change.


### Bounded slow-query and k6 capture (release 26)

The large-catalog CI matrix now runs k6 on 10k/100k/500k disposable MySQL fixtures after the existing HTTP audit. The 30-second/10-VU guest workload covers catalog, search, product, cart, home and forum; the optional catalog API is disabled unless explicitly selected. The script refuses non-loopback or non-disposable database configuration, captures slow/no-index statements at 0.1 seconds, restores global settings, and stores only a pt-query-digest fingerprint profile, k6 summary and exit code. The k6 result is a separate warm-workload measurement, not an SPX/Blackfire trace or a cold capacity guarantee. A nonzero k6 exit fails the step. Raw SQL is not uploaded.

Prior 500k run (commit c4c79c79): first catalog 14202 ms, search 16130 ms, product 2432 ms; repeated p95 86, 74, 81 ms respectively. The statement digest included fixture generation and plan probes, not just HTTP. In particular, category counts and recommendation ranking scanned millions of rows. The category count now joins from the indexed category membership relation while retaining DISTINCT, visibility and store/market predicates. Recommendation eligibility now starts from the exact union of shared-category and same-brand candidates before scoring; all original score formulas and visibility filters are retained. Measure before accepting a speedup or adding further indexes. The SQL plan report also lists actual engine/table collations and non-default text column collations (binary JSON/identifier exceptions require individual review). No bulk ALTER, production logging change, full-page cache or worker-runtime switch was performed.


### Follow-up: repeat cost and recommendation regression

Run 46612707474: 10k passed k6; 100k and 500k exceeded thresholds. At 500k, first catalog/search/product were 12055/14361/3091 ms (previous 14202/16130/2432). Warm sequential p95 96/77/82 ms. k6 p95 catalog 6190, product 6180, forum 4630 ms. Comparisons are separate CI runs, not controlled causal measurements. The cumulative statement digest includes setup/probes; menu fallback images executed 622 times for 20.992 s total and 17,142,320 rows examined; recommendation query executed seven times for 29.620 s total. The candidate union alone did not resolve large shared categories.

This change sums shared-category and brand contributions once, skips attribute scoring only when the source has no attribute rows, and uses the existing 120-second versioned candidate-ID memo; stock filtering and recommendation hydration are still executed separately. Menu fallback images (including empty results) now use a store/market scoped, versioned 60-second shared cache, with publication and hidden-product checks. Facet and product-card TTLs start after computation. Thresholds remain unchanged. No new indexes or claimed acceleration until the new workload passes. Prices, stock and order validation are not cached by the new menu/recommendation-ID paths.


### Bounded facet warming and private workspace writes

The facet job was scheduled hourly with a ten-minute projection TTL, leaving a nominal fifty-minute gap. The scheduler now runs every 15 minutes with a 30-minute TTL, prioritizes main catalog contexts, refreshes near-expiry entries only, and limits the start of new work to a 30-second soft budget. Only eight popular categories per context are targeted by default cron; manual commands keep their previous defaults. Popular category selection is reused across locales/currencies of the same store and market. A single slow query can exceed the budget, and not every category is guaranteed to be warmed; live SQL remains the fallback. Private workspace, dashboard layout and saved-view writes no longer flush catalog cache or facet projections; unknown admin mutations continue to invalidate conservatively. Category price-range calculation now resolves winning prices only for matching variants with identical eligibility and priority rules; the global catalog retains its existing window query. These are candidate improvements pending runtime verification, not measured speedup claims.


### Request-local storefront context lookup

The 500k workload for 5baec76c passed product, forum, search, cart and home thresholds; only catalog failed (p95 2570 ms). Product/forum p95 fell from 6180/4630 to 218/224 ms across separate runs. Cumulative digest counted 58,332 store-domain lookups (8.030 s) and 56,905 default-market lookups (10.336 s), including fixture/setup work. Store and market mapping now reuse successful public lookups within the current Request only; cache identity includes host, store and requested market. Customer group, locale and currency resolution remain independent, and unknown hosts with multiple active stores remain denied. Unmapped single-store fallback uses one LIMIT 2 read rather than count plus read. Unit tests cover repeat lookup, cross-host and market isolation, and ambiguous hosts. Slow-query fingerprint reports are printed in CI for the bounded k6 sample, separate from the cumulative digest. No production global setting or thresholds changed.


### Category tile work reduction and count plan comparison

The existing 200-row name/newest candidate window now sorts before enriching: only displayed tiles need counts or fallback images. Popular sorting still requires every candidate count. Leaf counts omit redundant DISTINCT (membership uniqueness), branch counts retain DISTINCT, and the existing versioned memo reuses counts across tile order/limit variants. Fallback photos and counts now enforce active store/market, publication dates and hidden status. The 120-second memo is unchanged and remains bounded, not an exact real-time counter.

The disposable plan audit now compares the existing exact catalog count (product + eligible price EXISTS) with a price/variant-driven DISTINCT count, recording three timed samples and both EXPLAIN plans. It also inventories actual migrated indexes and flags potential overlapping non-unique leading prefixes for manual review. No production query switch to the alternative and no index deletion until measured results and constraints are reviewed. Time-sensitive fixture eligibility is evaluated live in both variants; equality is reported, not assumed.


### Release gate and residual catalog load

Run 46616655577 at 500k: only catalog exceeded k6 latency thresholds. Isolated slow-log profile recorded 116 single-product-table reads totaling 12.89 seconds, one price facet query 3.41 seconds and one brand facet query 2.54 seconds. Demo showcase's repeated global published-product count is now scoped to store and market and memoized using the existing 120-second generation key. Live facet fallback metadata has a five-minute TTL, still shorter than scheduled projections; no price or inventory validation TTL is changed. Exact SKU/GTIN/MPN redirects now enforce active market, publication and hidden-product checks. Stable PHP 8.6 runtime tests on MySQL 8.4 and MariaDB 10.11/11.4 passed for 4297ebb0; browser checks and final SHA need completion. Publisher targets 4.0.26 and retains all sixteen gates and checksum verification. No threshold change, forced merge or release bypass.

### Post-release 26: avoid unnecessary requests and dashboard work

The full admin icon library is requested only when a configured icon preview needs it or the picker opens, not on ordinary catalog pages. Catalog product picker searches abort superseded fetches and invalidate older results immediately, including when input is cleared. Forum notification requests retain the configured 15/30/60-second interval across page visibility events. AI batch progress polling permits only one status read in flight and avoids painting stale results while a manual round is running. The dashboard reorder query aggregates sales for the last 30 days first, restricting stock and name lookups to sold variants; the store scope, cancellation filter, quantity and availability calculation are retained. The existing full-page refresh on batch state/review changes remains until the associated action buttons can be updated safely. These changes are not measured speedup claims; the dedicated browser audit now checks zero unsolicited icon-library requests and one on demand. No cache invalidation or schema changes.

### Follow-up: measured 500k cold-query cost and related-SKU request fan-out

Run 46901271857 passed 10k and 100k but failed 500k k6 p95 for search (14.2 s), catalog (6.12 s), product (4.18 s) and home (1.59 s); zero HTTP errors. The isolated exact-count comparison returned 500,000 with both plans, median 4129.89 ms for product EXISTS and 3691.29 ms for price-driven DISTINCT. Use the latter only for the unfiltered global catalog; selective filters retain their current query. Equality is now a blocking assertion in the disposable plan audit. The five largest slow-query fingerprints account for approximately 99.8% of captured slow-query time; broad SQL search and recommendation cold computation still need separate profiling. No latency thresholds, price rules or stock validation changed.

Related/complementary SKU pickers hydrate up to 20 existing labels using a single exact, store/locale-scoped lookup rather than up to 20 substring queries per field. The interactive lookup cancels superseded requests. The endpoint bounds batch size to 20, and dedicated network QA verifies known SKUs, absent SKUs and rejection of an oversized request. These are candidate changes, not a measured overall speedup.

### Follow-up: batch progress and incremental DOM work

Batch progress previously performed one grouped count and one error-list query for every displayed batch. The grouped counts are now fetched for the bounded batch ID set in a single query, and error details are requested only for batches with failures. The HTML controller also reuses provider results and the review count in its state payload. The admin accessibility observer now processes added subtrees and affected existing controls rather than rescanning the entire document after every mutation. Unit/browser regressions cover multi-store batch isolation and dynamically inserted control labels. The scale audit compares broad substring search count plans with identical visibility and price eligibility; no production search semantics or latency budgets are changed. Live measurements and CI remain required.

### Follow-up: queue-only cache invalidation and unchanged progress updates

Verified that AI batch creation, pause/resume/cancel/retry and rejection mutate only the AI batch/job tables. Those exact routes no longer invalidate the storefront catalog generation or delete facet projections. Processing and applying translations still invalidate conservatively, including when a partial write might precede an error. The subscriber test covers both sides. Unchanged progress counters and bars no longer receive redundant DOM assignments. This is a targeted exemption, not per-product cache invalidation; no changes to price, inventory or search eligibility. The preceding scale runs remain necessary for measured results.

### Follow-up: replace batch status fragments instead of navigating

Status transitions and review/error count changes used to reload the entire administration document. The existing authenticated batch GET route now supports an explicit fragment response using the same Twig partials as the initial page. Only the batch articles, review link and usage label are replaced; the form, navigation, manual-run button and progress message remain in place. Polls skip hidden tabs, concurrent requests, manual processing and inactive batches. CSRF forms, permissions, server-side escaping and manual action redirects remain unchanged. The real limit-transition browser test verifies the document survives and pause/resume controls are present. No change to search ranking, thresholds or release assets. Runtime verification is required.

### Release candidate follow-up: broad search count and exact recommendation shortcut

On the failed 500k run 46907599572, the diagnostic found equal broad document-search counts (499835): product EXISTS 6359.88 ms, price-driven DISTINCT 5468.57 ms. The latter is now used for the built-in indexed search without additional filters or category, preserving every existing document predicate and price/visibility requirement. External candidates and selective filters retain their existing plans. The 500k k6 failure remained real (search p95 15.16 s, catalog 4.05 s, product 4.12 s, home 1.52 s); no latency thresholds were changed. For recommendations, a source with no attributes and at most one category can use the exact maximum-score candidates in descending product-ID order. A full maximum-score page is mathematically identical to the aggregate result; single-signal cases are also exact. If both signals exist but too few candidates qualify, or the source has multiple categories/attributes, the original full aggregation is used. The disposable fixture now compares the returned IDs and measures both plans when the shortcut applies. No change to live stock checks or manual relations. This remains a candidate pending CI.
