Aether Targeted Content adds a page builder block that shows different content to a visitor depending on display conditions: the date, a campaign parameter in the address, the visitor's device, the site they came from, whether they are signed in, and, where the site's edge sends it, their region. It is for the developers who install and configure it on a Statamic site, and the editors who build the variants.

A Targeted Content block holds variant rows, checked in order, and default content. Each row carries its own conditions, combined under `all` or `any`, and its own page builder blocks; a visitor sees the first row whose conditions match, or the default content when none does. No condition identifies or tracks a visitor: none writes a cookie, a session value, a cache entry or a log line, and none makes a network call.

A block whose rows check only the date, the campaign parameter or the device is decided in the visitor's browser, so the page can be cached whole, and **every row's content is public:** it is in the page source of every visitor. A block with a row that checks whether the visitor is signed in, or their region, is rendered on the server for each visit instead, outside the page cache, and only the matching row is sent. A row that checks the referring site is left out of the page for now. See [Delivery](Reference.md#delivery).

The [README](https://github.com/UAMS-Web/aether-targeted-content#readme) keeps an overview, the requirements and installation.

## Getting started

- [Installation (README)](https://github.com/UAMS-Web/aether-targeted-content#installation): add the package to a Statamic install and publish its configuration.

## Guides

- [Editing targeted content](Editing-targeted-content.md): for editors: the order of the rows, the default content, and what is public.

## Troubleshooting

- [Troubleshooting](Troubleshooting.md): one entry per symptom, with its cause and fix.

## Reference

- [Conditions](Conditions.md): how a row is decided, each condition with what it reads and its `cacheSafe()` answer, and how a site adds its own.
- [Privacy](Privacy.md): what the add-on reads about a visit, from where, and what it never stores, logs or sends.
- [Reference](Reference.md): the configuration keys, the region headers, delivery, and the fields the block stores.

## Project

- [Project](Project.md): where the add-on is developed and how to report a problem.
