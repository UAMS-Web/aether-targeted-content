# Aether Targeted Content

A Statamic add-on (`uams-web/aether-targeted-content`) that adds a page builder block showing different content to a visitor depending on display conditions. The block is a list of variants, each with its own conditions and its own page builder, and default content for everyone no variant matches.

## What it holds

- The Targeted Content page builder block, `uamsweb_block_targeted_content`, registered with [the page builder](https://github.com/UAMS-Web/aether-page-builder) in its Interactive group. Its fieldset is served as `aether-targeted-content::uamsweb_block_targeted_content`: `variants`, a replicator of variant rows (a label, `all` or `any`, the conditions and the content), and the required `default_content`. Each variant's content and the default content are a page builder offering every block a page's page builder offers except the Targeted Content block itself, which a save refuses anywhere inside either of them. The stored handles are listed in the [reference](docs/wiki/Reference.md#stored-fields).
- The display conditions a row can carry, each a class implementing `UAMSWeb\Aether\TargetedContent\Conditions\Condition` and registered by handle on the `ConditionRegistry` the provider binds. Six ship: `date_range` (a start and an end, both inclusive and either optional, read on the site's clock, `app.timezone`), `campaign_parameter` (a named query parameter equal to a value, exactly), `device` (a phone, a tablet or a desktop, read from the user agent), `referrer` (the referring host on a list, or a subdomain of one), `signed_in` (a guest, any signed-in user, or one with a chosen role) and `region` (a country and optional subdivision that the site's edge sends in configured headers; offered only while a country header is configured, and the add-on never looks up an address). Each says through `cacheSafe()` whether it reads only what a visitor's browser also holds; the answers are on [Conditions](docs/wiki/Conditions.md), with how a site adds its own condition. A row's conditions combine under `all` or `any`, a row with none always matches, and an entry naming an unknown or turned-off condition does not match. A condition reads only a `VisitContext`: the query parameters, the referrer, the user agent, the configured country and subdivision headers, the time, whether a user is signed in and the user's role handles. [Privacy](docs/wiki/Privacy.md) lists each value and states what the add-on never stores, logs or sends, and [Editing targeted content](docs/wiki/Editing-targeted-content.md) is the guide for editors.

A block reaches the visitor by one of two paths, chosen from the conditions its rows carry.

- **The server path.** A block with a row carrying a condition that is not cache-safe (`signed_in`, `region`, or one a site adds that says so) is rendered for each visit inside Statamic's uncached region (`nocache`), and the server picks the row: only that row, or the default content, is sent, and the rest of the page keeps its static cache. The cost is a server render of the block, and Statamic's rebuild of the page's cascade for it, on every page view, and under full static caching an extra request from the visitor's browser before the block appears. Do not wrap such a block in a `{{ cache }}` tag or cache the page's HTML at a CDN: either would store one visitor's row and serve it to everyone. Every row on this path is decided on the server, the cache-safe ones included.
- **The browser path.** Any other block is decided in the browser, so a page carrying it can be cached whole. Every visitor gets the same HTML: each variant row the browser can decide is rendered inert, in a `template` element, and the default content is rendered as usual. A small script that the add-on publishes, `targeted-content.js`, runs right after the block and puts the first matching row in place of the default content; without it, the default content stays. The browser decides only `date_range`, `campaign_parameter` and `device`, and reads a date range on the visitor's own clock.

On either path, a row carrying a cache-safe condition the browser has no code for (`referrer`, or one a site adds) is left out of the page with its content, and so is a browser-path row whose content would close its `template` early and put the rest of the row into the page as live markup, as a stray `</template>` from a raw HTML block would. A browser-path row whose blocks hold an uncached region (`nocache`) is left out too, since Statamic fills that content in after the check on every front-end route, whether or not static caching is on. A balanced `template` inside a row, as Alpine uses, is kept. In the Control Panel each condition's name says its path: `(uncached)` for one that puts the block on the server path, and `(not shown yet)` for one that leaves its row out.

**Previewing a block as a chosen visitor.** The block's last field, `preview`, is a control in the Control Panel: choose a date and time (in the site's time zone), a device, a referrer host, signed-in state and roles, a campaign parameter and its value, and, while the region condition is on, a country and subdivision code, then ask which variant that visit gets. The answer comes from the variants as they are in the form, unsaved changes included, decided the way the page decides them: each variant is listed as shown, matching below the one shown, not matching (naming the first condition that fails) or left out of the page, with each condition's result, and a visit no variant matches is told it gets the default content. The chosen values are sent to the Control Panel route `aether-targeted-content/preview` and answered there; they are never stored in the entry, the session or a cookie. The browser path is previewed with the server's conditions, which the browser script mirrors, and a date is read on the site's clock rather than a visitor's.

**Row content on the browser path is public.** Every row the browser can decide is in the page source of every visitor, whichever row they are shown and whenever they visit, so a variant must never hold content that only some visitors may read, and a date range does not keep content secret before it starts.

## Requirements

- PHP 8.4 or later
- Statamic 6.43.2 or later
- [`uams-web/aether-page-builder`](https://github.com/UAMS-Web/aether-page-builder) 0.2 or later, which Composer installs with the add-on

## Installation

```bash
composer require uams-web/aether-targeted-content
```

Statamic discovers the service provider through `extra.laravel.providers` in `composer.json`, so there is nothing to register by hand. The browser script publishes to `public/vendor/aether-targeted-content/frontend/` when `php please install` runs, or with:

```bash
php artisan vendor:publish --tag=aether-targeted-content
```

To change the add-on's settings, publish its configuration to the host's `config/` directory:

```bash
php artisan vendor:publish --tag=aether-targeted-content-config
```

Two settings keep the block out of the page builder's picker. Either one is enough:

- `aether-targeted-content.register_block` set to `false` leaves the block unregistered.
- The page builder's `aether-page-builder.blocks.disabled` list naming `uamsweb_block_targeted_content` hides the registered block.

`aether-targeted-content.conditions.disabled` lists conditions to turn off by handle. A row naming a condition that is turned off, or no longer registered, is left out of the page, and the log names the condition, at most once an hour for each condition. A site adds a condition of its own by registering it from a service provider's `boot()`:

```php
app(\UAMSWeb\Aether\TargetedContent\Conditions\ConditionRegistry::class)->register(new MyCondition);
```

## License

MIT. See [`LICENSE`](LICENSE).

## Development

- [Development guide](docs/DEVELOPMENT.md): the host application the add-on is exercised in, and the commands to run.
- [Submission checklist](docs/SUBMISSION.md): the Packagist and Marketplace steps.
- `composer ci` runs the gate: repository guards, Pint, Rector, Larastan and Pest.
