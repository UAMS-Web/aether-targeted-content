The add-on's settings, read from `config/aether-targeted-content.php` once the host publishes it (`php artisan vendor:publish --tag=aether-targeted-content-config`).

| Key | Values | Default | Effect |
| --- | --- | --- | --- |
| `register_block` | `true`, `false` | `true` | Whether the add-on registers the Targeted Content block (`uamsweb_block_targeted_content`) with the page builder. `false` leaves the block out of the page builder's picker. |
| `conditions.disabled` | a list of condition handles | `[]` | The display conditions to turn off. A turned-off condition is left out of the enabled conditions, and a row that still uses one does not match. A single handle as a string turns that one off. The add-on ships `date_range`, `campaign_parameter`, `device`, `referrer` and `signed_in`. |

The page builder's own `aether-page-builder.blocks.disabled` list also hides the block when it names `uamsweb_block_targeted_content`, whatever `register_block` is set to.

## Conditions

The conditions the add-on registers. Settings are stored beside `type` in each condition set. `cacheSafe()` answers whether the condition reads only what every visitor's browser also holds (the page's URL, the referrer, the user agent and the clock), so a statically cached page can still decide it in the browser; `false` means it needs something only the server knows for that visitor. How a page delivers each kind is not decided yet (`UAMS-Web/aether-targeted-content#7`).

| Handle | Settings | Matches | `cacheSafe()` |
| --- | --- | --- | --- |
| `date_range` | `start`, `end`: a date and time, each optional | A visit between the two, both inclusive, on the site's clock (`app.timezone`). | `true` |
| `campaign_parameter` | `parameter`, `value`: text, both required | A visit whose query parameter `parameter` equals `value` exactly. | `true` |
| `device` | `devices`: any of `phone`, `tablet`, `desktop`, at least one | A visit whose user agent reads as one of them. An empty or unrecognized agent (a command-line client, a crawler that names no device) and a television match none. A crawler that sends a phone's or a desktop's agent, as Google's smartphone crawler does, reads as that device, and an iPad that asks for desktop sites reads as a desktop. | `true` |
| `referrer` | `hosts`: a list of hosts, at least one; `match`: `domain` (default) or `exact` | A visit whose `Referer` host is on the list or, under `domain`, a subdomain of one (`google.com` matches `www.google.com`, not `cdn-google.com`). Only the host is read; the path and query string are ignored. Case is ignored, and an entry typed as a URL is read for its host. | `true` |
| `signed_in` | `state`: `signed_out`, `signed_in` (default) or `roles`; `roles`: role handles, required when `state` is `roles` | A guest; any signed-in user; or a signed-in user holding any of the roles, directly or through a group. A super user without the role does not match, and a guest's roles are never read. | `false` |

A setting that cannot be read does not match. No condition writes a cookie, a session value, a cache entry or a log line.

## Stored fields

The Targeted Content block (`uamsweb_block_targeted_content`) stores these handles in an entry. They are stable: a later condition adds a set inside `conditions`, never a field, so stored entries keep working.

| Handle | Fieldtype | Holds |
| --- | --- | --- |
| `variants` | `aether_targeted_content_variants` | The variant rows, in the order they are checked. Each is a set of type `variant`. |
| `variants.*.label` | `text`, required | A name for the variant, shown to editors only. |
| `variants.*.match` | `button_group`, required | `all` (every condition must match) or `any` (one is enough). A variant with no conditions always matches. |
| `variants.*.conditions` | `aether_targeted_content_conditions` | The variant's conditions, one set per condition, stored under the condition's handle (see [Conditions](#conditions)) with its settings beside `type`. The sets offered are the enabled conditions. |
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
