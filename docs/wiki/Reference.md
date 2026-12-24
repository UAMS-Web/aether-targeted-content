The add-on's settings, read from `config/aether-targeted-content.php` once the host publishes it (`php artisan vendor:publish --tag=aether-targeted-content-config`).

| Key | Values | Default | Effect |
| --- | --- | --- | --- |
| `register_block` | `true`, `false` | `true` | Whether the add-on registers the Targeted Content block (`uamsweb_block_targeted_content`) with the page builder. `false` leaves the block out of the page builder's picker. |
| `conditions.disabled` | a list of condition handles | `[]` | The display conditions to turn off. A turned-off condition is left out of the enabled conditions, and a row that still uses one does not match. A single handle as a string turns that one off. The add-on ships `date_range` and `campaign_parameter`. |

The page builder's own `aether-page-builder.blocks.disabled` list also hides the block when it names `uamsweb_block_targeted_content`, whatever `register_block` is set to.

## Stored fields

The Targeted Content block (`uamsweb_block_targeted_content`) stores these handles in an entry. They are stable: a later condition adds a set inside `conditions`, never a field, so stored entries keep working.

| Handle | Fieldtype | Holds |
| --- | --- | --- |
| `variants` | `aether_targeted_content_variants` | The variant rows, in the order they are checked. Each is a set of type `variant`. |
| `variants.*.label` | `text`, required | A name for the variant, shown to editors only. |
| `variants.*.match` | `button_group`, required | `all` (every condition must match) or `any` (one is enough). A variant with no conditions always matches. |
| `variants.*.conditions` | `aether_targeted_content_conditions` | The variant's conditions, one set per condition, stored under the condition's handle (`date_range`, `campaign_parameter`) with its settings beside `type`. The sets offered are the enabled conditions. |
| `variants.*.content` | `aether_targeted_content_blocks` | The page builder blocks a visitor sees when this variant is the first to match. |
| `default_content` | `aether_targeted_content_blocks`, required | The page builder blocks a visitor sees when no variant matches. It must hold at least one block. |

`aether_targeted_content_blocks` offers the blocks the page builder registry offers a page, less the Targeted Content block. A save that carries a Targeted Content block anywhere inside a variant's `content` or the `default_content`, at any depth, is refused with "A Targeted Content block cannot be placed inside another Targeted Content block. Remove it from this content." None of the add-on's three fieldtypes is offered in the blueprint builder.

Each of the three preloads the meta of a new set on every parent, so adding a variant, a condition or a block inside a saved Targeted Content block does not call Statamic's set endpoint, which cannot see sets built in a fieldtype's `config()`. Adding the Targeted Content block itself to a page builder on an entry goes through the page builder's own field, which has that defect until `UAMS-Web/aether-page-builder#176` is fixed.

## Example

```php
// config/aether-targeted-content.php
return [
    'register_block' => false,
];
```
