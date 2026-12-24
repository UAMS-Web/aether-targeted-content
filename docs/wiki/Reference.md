The add-on's settings, read from `config/aether-targeted-content.php` once the host publishes it (`php artisan vendor:publish --tag=aether-targeted-content-config`).

| Key | Values | Default | Effect |
| --- | --- | --- | --- |
| `register_block` | `true`, `false` | `true` | Whether the add-on registers the Targeted Content block (`uamsweb_block_targeted_content`) with the page builder. `false` leaves the block out of the page builder's picker. |

The page builder's own `aether-page-builder.blocks.disabled` list also hides the block when it names `uamsweb_block_targeted_content`, whatever `register_block` is set to.

## Example

```php
// config/aether-targeted-content.php
return [
    'register_block' => false,
];
```
