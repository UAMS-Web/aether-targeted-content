<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Add-on configuration
|--------------------------------------------------------------------------
|
| Statamic merges this file into the application's config under the add-on's
| handle (the package name without its vendor: `aether-targeted-content`), so
| `config('aether-targeted-content.register_block')` reads it. The host
| publishes it to its own `config/` directory with:
|
|     php artisan vendor:publish --tag=aether-targeted-content-config
|
*/

return [

    // Whether the add-on registers its Targeted Content block with the page builder.
    // `true` (the default) offers the block in the page builder's block picker; `false`
    // leaves it unregistered, as though the add-on were not installed. The page builder's
    // own `aether-page-builder.blocks.disabled` list, naming the handle
    // `uamsweb_block_targeted_content`, turns the block off too, whatever this is set to.
    'register_block' => true,

    // The display conditions to turn off, by handle, such as `['campaign_parameter']`. A
    // turned-off condition is left out of the enabled conditions, and a row that still uses
    // one does not match. The add-on ships `date_range`, `campaign_parameter`, `device`,
    // `referrer`, `signed_in` and, while a country header is set below, `region`.
    'conditions' => [
        'disabled' => [],
    ],

    // The request headers the site's edge sets with the visitor's location, by name, such as
    // `CF-IPCountry`. The add-on never looks up an address: it only reads these headers. The
    // `region` condition is registered only while `country_header` is set. The country header
    // must carry an ISO 3166-1 alpha-2 code (`US`); the subdivision header, which is optional,
    // an ISO 3166-2 code with or without its country (`US-AR` or `AR`).
    'region' => [
        'country_header' => null,
        'subdivision_header' => null,
    ],

];
