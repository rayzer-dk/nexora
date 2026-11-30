<?php

declare(strict_types=1);

return [
    'sku' => ['sku', 'model', 'артикул', 'код', 'product_code', 'vendorcode', 'article', 'id'],
    'name' => ['name', 'title', 'назва', 'название', 'product_name', 'model_name'],
    'price' => ['price', 'ціна', 'цена', 'regular_price'],
    'currency' => ['currency', 'currencyid', 'валюта'],
    'stock_quantity' => ['stock_quantity', 'quantity', 'qty', 'stock', 'quantity_in_stock', 'кількість', 'остаток'],
    'unit_code' => ['unit_code', 'unit', 'одиниця'],
    'gtin' => ['gtin', 'ean', 'upc', 'barcode'],
    'mpn' => ['mpn'],
    'brand' => ['brand', 'manufacturer', 'vendor', 'бренд', 'виробник', 'производитель'],
    'category_ids' => ['category_ids'],
    'slug' => ['slug', 'seo_url', 'keyword'],
    'short_description' => ['short_description', 'summary'],
    'description' => ['description', 'опис', 'описание'],
    'status' => ['status'],
    'product_type' => ['product_type', 'type'],
];
