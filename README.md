# Aether Targeted Content

A Statamic add-on (`uams-web/aether-targeted-content`) that adds a page builder block showing different content to a visitor depending on display conditions. The block is planned as a list of condition rows, each holding a page builder, with the first row whose conditions the visitor meets shown.

## What it holds

- The Targeted Content page builder block, `uamsweb_block_targeted_content`, registered with [the page builder](https://github.com/UAMS-Web/aether-page-builder) in its Interactive group. Its fieldset is served as `aether-targeted-content::uamsweb_block_targeted_content` and is a placeholder with no fields yet.

The conditions, the block's fields and how the matching row reaches the visitor are not built yet; they are tracked in this repository's issues.

## Requirements

- PHP 8.4 or later
- Statamic 6.43.2 or later
- [`uams-web/aether-page-builder`](https://github.com/UAMS-Web/aether-page-builder) 0.2 or later, which Composer installs with the add-on

## Installation

```bash
composer require uams-web/aether-targeted-content
```

Statamic discovers the service provider through `extra.laravel.providers` in `composer.json`, so there is nothing to register by hand. To change the add-on's settings, publish its configuration to the host's `config/` directory:

```bash
php artisan vendor:publish --tag=aether-targeted-content-config
```

Two settings keep the block out of the page builder's picker. Either one is enough:

- `aether-targeted-content.register_block` set to `false` leaves the block unregistered.
- The page builder's `aether-page-builder.blocks.disabled` list naming `uamsweb_block_targeted_content` hides the registered block.

## License

MIT. See [`LICENSE`](LICENSE).

## Development

- [Development guide](docs/DEVELOPMENT.md): the host application the add-on is exercised in, and the commands to run.
- [Submission checklist](docs/SUBMISSION.md): the Packagist and Marketplace steps.
- `composer ci` runs the gate: repository guards, Pint, Rector, Larastan and Pest.
