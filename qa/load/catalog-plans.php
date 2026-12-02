<?php

declare(strict_types=1);

// Read-only plan samples on the disposable CI catalog, not a claim about full application queries.
$url = parse_url((string) getenv('DATABASE_URL'));
if (!is_array($url) || !isset($url['host'], $url['path'])) {
    throw new RuntimeException('DATABASE_URL required');
}
$pdo = new PDO(sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $url['host'], $url['port'] ?? 3306, ltrim($url['path'], '/')), urldecode($url['user'] ?? ''), urldecode($url['pass'] ?? ''), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$scope = $pdo->query("SELECT sp.store_id,mp.market_id,pt.locale,sr.path AS product_path,p.id AS product_id FROM mc_product p JOIN mc_store_product sp ON sp.product_id=p.id JOIN mc_store s ON s.id=sp.store_id AND s.status='active' JOIN mc_market_product mp ON mp.product_id=p.id AND mp.market_id=(SELECT MIN(m.id) FROM mc_market m WHERE m.store_id=s.id AND m.status='active') JOIN mc_product_translation pt ON pt.product_id=p.id AND pt.store_id=sp.store_id AND pt.locale=s.default_locale JOIN mc_seo_route sr ON sr.entity_public_id=p.public_id AND sr.entity_type='product' AND sr.store_id=sp.store_id AND sr.locale=pt.locale WHERE p.status='published' AND sp.status='active' AND mp.status='active' ORDER BY p.id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
if (!$scope) {
    throw new RuntimeException('Published fixture product required');
}
$store = (int) $scope['store_id'];
$market = (int) $scope['market_id'];
$product = (int) $scope['product_id'];
$queries = [
    'visible_count' => "SELECT COUNT(DISTINCT p.id) FROM mc_product p JOIN mc_store_product sp ON sp.product_id=p.id AND sp.store_id=$store AND sp.status='active' JOIN mc_market_product mp ON mp.product_id=p.id AND mp.market_id=$market AND mp.status='active' WHERE p.status='published' AND NOT EXISTS (SELECT 1 FROM mc_product_extra x WHERE x.product_id=p.id AND x.hidden=1)",
    'newest_page' => "SELECT p.id FROM mc_product p JOIN mc_store_product sp ON sp.product_id=p.id AND sp.store_id=$store AND sp.status='active' JOIN mc_market_product mp ON mp.product_id=p.id AND mp.market_id=$market AND mp.status='active' WHERE p.status='published' ORDER BY p.id DESC LIMIT 24",
    'category_count' => "SELECT COUNT(DISTINCT pc.product_id) FROM mc_product_category pc JOIN mc_product p ON p.id=pc.product_id AND p.status='published' JOIN mc_store_product sp ON sp.product_id=p.id AND sp.store_id=$store AND sp.status='active' JOIN mc_market_product mp ON mp.product_id=p.id AND mp.market_id=$market AND mp.status='active' WHERE pc.category_id=(SELECT MIN(category_id) FROM mc_product_category WHERE product_id=$product) AND NOT EXISTS (SELECT 1 FROM mc_product_extra pxh WHERE pxh.product_id=p.id AND pxh.hidden=1)",
    'primary_variant' => "SELECT id FROM mc_product_variant WHERE product_id=$product AND status='active' AND sort_order=0",
    'product_route' => "SELECT path FROM mc_seo_route WHERE store_id=$store AND entity_type='product' AND entity_public_id=(SELECT public_id FROM mc_product WHERE id=$product)",
];
$report = ['products' => (int) $pdo->query('SELECT COUNT(*) FROM mc_product')->fetchColumn(), 'product_path' => '/' . ltrim((string) $scope['product_path'], '/'), 'locale' => $scope['locale'], 'queries' => []];
foreach ($queries as $name => $sql) {
    $plan = $pdo->query('EXPLAIN FORMAT=JSON ' . $sql)->fetchColumn();
    $samples = [];
    for ($i = 0; $i < 20; ++$i) {
        $start = hrtime(true);
        $pdo->query($sql)->fetchAll();
        $samples[] = (hrtime(true) - $start) / 1e6;
    }
    sort($samples);
    $report['queries'][$name] = ['p95_ms' => $samples[18], 'plan' => json_decode((string) $plan, true, 512, JSON_THROW_ON_ERROR)];
}
// Compare the exact unfiltered catalog count against a price/variant-driven alternative.
// Both retain store, market, locale, visibility, primary variant and live price eligibility.
$locale = $pdo->quote((string) $scope['locale']);
$currency = $pdo->quote((string) $pdo->query("SELECT default_currency FROM mc_market WHERE id=$market")->fetchColumn());
$visibility = "p.status='published' AND sp.status='active' AND mp.status='active'
    AND (sp.published_at IS NULL OR sp.published_at<=UTC_TIMESTAMP(6))
    AND (mp.published_at IS NULL OR mp.published_at<=UTC_TIMESTAMP(6))
    AND NOT EXISTS (SELECT 1 FROM mc_product_extra pxh WHERE pxh.product_id=p.id AND pxh.hidden=1)";
$price = "px.store_id=$store AND (px.market_id=$market OR px.market_id IS NULL) AND px.currency=$currency
    AND px.customer_group='default' AND px.price_list_id IS NULL AND px.min_quantity<=1
    AND (px.max_quantity IS NULL OR px.max_quantity>=1)
    AND (px.starts_at IS NULL OR px.starts_at<=UTC_TIMESTAMP(6))
    AND (px.ends_at IS NULL OR px.ends_at>UTC_TIMESTAMP(6))";
$membership = "JOIN mc_store_product sp ON sp.product_id=p.id AND sp.store_id=$store
    JOIN mc_market_product mp ON mp.product_id=p.id AND mp.market_id=$market
    JOIN mc_product_translation pt ON pt.product_id=p.id AND pt.store_id=$store AND pt.locale=$locale";
$countVariants = [
    'product_exists' => "SELECT COUNT(*) FROM mc_product p $membership
        WHERE EXISTS (SELECT 1 FROM mc_product_variant v JOIN mc_price px FORCE INDEX (idx_price_context) ON px.variant_id=v.id AND $price
            WHERE v.product_id=p.id AND v.status='active' AND v.sort_order=0) AND $visibility",
    'price_join_distinct' => "SELECT COUNT(DISTINCT p.id) FROM mc_price px
        JOIN mc_product_variant v ON v.id=px.variant_id AND v.status='active' AND v.sort_order=0
        JOIN mc_product p ON p.id=v.product_id $membership WHERE $price AND $visibility",
];
$report['exact_count_comparison'] = [];
foreach ($countVariants as $name => $sql) {
    $plan = $pdo->query('EXPLAIN FORMAT=JSON ' . $sql)->fetchColumn();
    $samples = [];
    $count = null;
    for ($i = 0; $i < 3; ++$i) {
        $start = hrtime(true);
        $count = (int) $pdo->query($sql)->fetchColumn();
        $samples[] = (hrtime(true) - $start) / 1e6;
    }
    sort($samples);
    $report['exact_count_comparison'][$name] = ['count' => $count, 'median_ms' => $samples[1], 'samples_ms' => $samples, 'plan' => json_decode((string) $plan, true, 512, JSON_THROW_ON_ERROR)];
}
$report['exact_count_matches'] = $report['exact_count_comparison']['product_exists']['count'] === $report['exact_count_comparison']['price_join_distinct']['count'];
if (!$report['exact_count_matches']) {
    throw new RuntimeException('Exact catalog count strategies disagree on the disposable fixture');
}

// Compare search count plans on the same broad substring used by the k6 fixture.
$searchMatch = "sd.store_id=$store AND sd.locale=$locale AND sd.document LIKE '%scaleitem%'";
$searchVariants = [
    'product_exists' => $countVariants['product_exists'] . " AND EXISTS (SELECT 1 FROM mc_search_document sd WHERE sd.product_id=p.id AND $searchMatch)",
    'document_join_price' => $countVariants['price_join_distinct'] . " AND EXISTS (SELECT 1 FROM mc_search_document sd WHERE sd.product_id=p.id AND $searchMatch)",
];
$report['search_count_comparison'] = [];
foreach ($searchVariants as $name => $sql) {
    $plan = $pdo->query('EXPLAIN FORMAT=JSON ' . $sql)->fetchColumn();
    $start = hrtime(true);
    $count = (int) $pdo->query($sql)->fetchColumn();
    $report['search_count_comparison'][$name] = ['count' => $count, 'ms' => (hrtime(true) - $start) / 1e6, 'plan' => json_decode((string) $plan, true, 512, JSON_THROW_ON_ERROR)];
}
if ($report['search_count_comparison']['product_exists']['count'] !== $report['search_count_comparison']['document_join_price']['count']) {
    throw new RuntimeException('Search count strategies disagree on the disposable fixture');
}

// Compare the exact top-score recommendation shortcut on the seeded product when applicable.
$sourceBrand = $pdo->query("SELECT brand_id FROM mc_product WHERE id=$product")->fetchColumn();
$sourceCategories = $pdo->query("SELECT category_id FROM mc_product_category WHERE product_id=$product ORDER BY category_id LIMIT 2")->fetchAll(PDO::FETCH_COLUMN);
$hasAttributes = (bool) $pdo->query("SELECT 1 FROM mc_product_attribute_value WHERE product_id=$product LIMIT 1")->fetchColumn();
$hasBrand = $sourceBrand !== false && $sourceBrand !== null;
if (!$hasAttributes && count($sourceCategories) <= 1 && ($hasBrand || $sourceCategories !== [])) {
    $conditions = [];
    if ($hasBrand) {
        $conditions[] = 'p2.brand_id=' . (int) $sourceBrand;
    }
    if ($sourceCategories !== []) {
        $conditions[] = 'EXISTS (SELECT 1 FROM mc_product_category pc2 WHERE pc2.product_id=p2.id AND pc2.category_id=' . (int) $sourceCategories[0] . ')';
    }
    $same = implode(' AND ', $conditions);
    $eligible = "JOIN mc_store_product sp2 ON sp2.product_id=p2.id AND sp2.store_id=$store AND sp2.status='active'
                 JOIN mc_market_product mp2 ON mp2.product_id=p2.id AND mp2.market_id=$market AND mp2.status='active'
                 WHERE p2.id<>$product AND p2.status='published'
                 AND NOT EXISTS (SELECT 1 FROM mc_product_extra pxh WHERE pxh.product_id=p2.id AND pxh.hidden=1)";
    $recommendationQueries = [
        'original' => "SELECT p2.id FROM (
            SELECT product_id,SUM(score) AS base_score FROM (
                SELECT same_brand.id AS product_id,6 AS score FROM mc_product source JOIN mc_product same_brand ON same_brand.brand_id=source.brand_id WHERE source.id=$product
                UNION ALL
                SELECT other.product_id,10 AS score FROM mc_product_category own JOIN mc_product_category other ON other.category_id=own.category_id WHERE own.product_id=$product
            ) contributions GROUP BY product_id
        ) candidates JOIN mc_product p2 ON p2.id=candidates.product_id $eligible ORDER BY candidates.base_score DESC,p2.id DESC LIMIT 8",
        'maximum_score' => "SELECT p2.id FROM mc_product p2 $eligible AND $same ORDER BY p2.id DESC LIMIT 8",
    ];
    $report['recommendation_comparison'] = [];
    foreach ($recommendationQueries as $name => $sql) {
        $start = hrtime(true);
        $ids = array_map('intval', $pdo->query($sql)->fetchAll(PDO::FETCH_COLUMN));
        $report['recommendation_comparison'][$name] = ['ids' => $ids, 'ms' => (hrtime(true) - $start) / 1e6];
    }
    $top = $report['recommendation_comparison']['maximum_score']['ids'];
    if ((count($top) === 8 || !$hasBrand || $sourceCategories === []) && $top !== $report['recommendation_comparison']['original']['ids']) {
        throw new RuntimeException('Recommendation strategies disagree on the disposable fixture');
    }
}

// Report overlapping leading index columns for review only; unique/FK constraints and optimizer use
// must be checked before any drop. Never change schema from a diagnostic script.
$indexes = $pdo->query("SELECT TABLE_NAME,INDEX_NAME,NON_UNIQUE,SEQ_IN_INDEX,COLUMN_NAME,SUB_PART,COLLATION
    FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND LEFT(TABLE_NAME,3)='mc_'
    ORDER BY TABLE_NAME,INDEX_NAME,SEQ_IN_INDEX")->fetchAll(PDO::FETCH_ASSOC);
$report['index_inventory'] = $indexes;
$byTable = [];
foreach ($indexes as $row) {
    $byTable[$row['TABLE_NAME']][$row['INDEX_NAME']][] = $row;
}
$overlaps = [];
foreach ($byTable as $table => $tableIndexes) {
    foreach ($tableIndexes as $name => $parts) {
        if ((int) $parts[0]['NON_UNIQUE'] !== 1) { continue; }
        $signature = static fn (array $rows): array => array_map(static fn (array $r): array => [$r['COLUMN_NAME'], $r['SUB_PART'], $r['COLLATION']], $rows);
        $prefix = $signature($parts);
        if (in_array(null, array_column($parts, 'COLUMN_NAME'), true)) { continue; }
        foreach ($tableIndexes as $other => $otherParts) {
            if ($other === $name || count($otherParts) < count($parts)) { continue; }
            if ($prefix === array_slice($signature($otherParts), 0, count($parts))) {
                $overlaps[] = ['table' => $table, 'index' => $name, 'covering_prefix' => $other];
            }
        }
    }
}
$report['index_prefix_review'] = $overlaps;

// Inventory every text collation and engine without changing existing data. MariaDB JSON aliases may use utf8mb4_bin deliberately.
$report['schema_engines'] = $pdo->query("SELECT ENGINE,TABLE_COLLATION,COUNT(*) AS tables_count FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_TYPE='BASE TABLE' AND LEFT(TABLE_NAME,3)='mc_' GROUP BY ENGINE,TABLE_COLLATION")->fetchAll(PDO::FETCH_ASSOC);
$report['text_collations'] = $pdo->query("SELECT TABLE_NAME,COLUMN_NAME,CHARACTER_SET_NAME,COLLATION_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND LEFT(TABLE_NAME,3)='mc_' AND COLLATION_NAME IS NOT NULL AND COLLATION_NAME<>'utf8mb4_unicode_ci' ORDER BY TABLE_NAME,COLUMN_NAME")->fetchAll(PDO::FETCH_ASSOC);
echo json_encode($report, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . PHP_EOL;
