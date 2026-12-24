# Aether Targeted Content

A Statamic add-on (`uams-web/aether-targeted-content`) that adds a page builder block showing different content to a visitor depending on display conditions. The block is a list of variants, each with its own conditions and its own page builder, and default content for everyone no variant matches.

## What it holds

- The Targeted Content page builder block, `uamsweb_block_targeted_content`, registered with [the page builder](https://github.com/UAMS-Web/aether-page-builder) in its Interactive group. Its fieldset is served as `aether-targeted-content::uamsweb_block_targeted_content`: `variants`, a replicator of variant rows (a label, `all` or `any`, the conditions and the content), and the required `default_content`. Each variant's content and the default content are a page builder offering every block a page's page builder offers except the Targeted Content block itself, which a save refuses anywhere inside either of them. The stored handles are listed in the [reference](docs/wiki/Reference.md#stored-fields).
- The display conditions a row can carry, each a class implementing `UAMSWeb\Aether\TargetedContent\Conditions\Condition` and registered by handle on the `ConditionRegistry` the provider binds. Six ship: `date_range` (a start and an end, both inclusive and either optional, read on the site's clock, `app.timezone`), `campaign_parameter` (a named query parameter equal to a value, exactly), `device` (a phone, a tablet or a desktop, read from the user agent), `referrer` (the referring host on a list, or a subdomain of one), `signed_in` (a guest, any signed-in user, or one with a chosen role) and `region` (a country and optional subdivision that the site's edge sends in configured headers; offered only while a country header is configured, and the add-on never looks up an address). Each says through `cacheSafe()` whether it reads only what a visitor's browser also holds; the answers are in the [reference](docs/wiki/Reference.md#conditions). A row's conditions combine under `all` or `any`, a row with none always matches, and an entry naming an unknown or turned-off condition does not match. A condition reads only a `VisitContext`: the query parameters, the referrer, the user agent, the configured country and subdivision headers, the time, whether a user is signed in and the user's role handles.

The block reaches the visitor through the browser, so a page carrying it can be cached whole. Every visitor gets the same HTML: each variant row the browser can decide is rendered inert, in a `template` element, and the default content is rendered as usual. A small script that the add-on publishes, `targeted-content.js`, runs right after the block and puts the first matching row in place of the default content; without it, the default content stays. The browser decides only `date_range`, `campaign_parameter` and `device`. A row carrying any other condition (`referrer`, `signed_in`, `region`, or one a site adds, even a cache-safe one) is left out of the page with its content until a server-side path exists (`UAMS-Web/aether-targeted-content#32`). A date range is read on the visitor's own clock.

**Row content is public.** Every row the browser can decide is in the page source of every visitor, whichever row they are shown and whenever they visit, so a variant must never hold content that only some visitors may read, and a date range does not keep content secret before it starts.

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

`aether-targeted-content.conditions.disabled` lists conditions to turn off by handle. A site adds a condition of its own by registering it from a service provider's `boot()`:

```php
app(\UAMSWeb\Aether\TargetedContent\Conditions\ConditionRegistry::class)->register(new MyCondition);
```

## License

MIT. See [`LICENSE`](LICENSE).

## Development

- [Development guide](docs/DEVELOPMENT.md): the host application the add-on is exercised in, and the commands to run.
- [Submission checklist](docs/SUBMISSION.md): the Packagist and Marketplace steps.
- `composer ci` runs the gate: repository guards, Pint, Rector, Larastan and Pest.
