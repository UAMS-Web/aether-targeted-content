# Aether Targeted Content

A Statamic add-on that adds a page builder block showing different content to a visitor depending on display conditions. The block is planned as a list of condition rows, each holding a page builder, with the first row whose conditions the visitor meets shown. None of it is built yet: the condition model, the block and its rendering are tracked in this repository's issues, starting with `UAMS-Web/aether-targeted-content#4`.

## Requirements

- PHP 8.4 or later
- Statamic 6.43.2 or later

## Installation

```bash
composer require uams-web/aether-targeted-content
```

Statamic discovers the service provider through `extra.laravel.providers` in `composer.json`, so there is nothing to register by hand. To change the add-on's settings, publish its configuration to the host's `config/` directory:

```bash
php artisan vendor:publish --tag=aether-targeted-content-config
```

## Development

- [Development guide](docs/DEVELOPMENT.md): the host application the add-on is exercised in, and the commands to run.
- [Submission checklist](docs/SUBMISSION.md): the Packagist and Marketplace steps.
- `composer ci` runs the gate: repository guards, Pint, Rector, Larastan and Pest.
