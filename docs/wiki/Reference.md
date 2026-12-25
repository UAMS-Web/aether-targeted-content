The add-on's settings, read from `config/aether-targeted-content.php` once the host publishes it (`php artisan vendor:publish --tag=aether-targeted-content-config`).

| Key | Values | Default | Effect |
| --- | --- | --- | --- |
| `register_block` | `true`, `false` | `true` | Whether the add-on registers the Targeted Content block (`uamsweb_block_targeted_content`) with the page builder. `false` leaves the block out of the page builder's picker. |
| `conditions.disabled` | a list of condition handles | `[]` | The display conditions to turn off. A turned-off condition is left out of the enabled conditions, and a row that still uses one is left out of the page, with a warning in the log naming the condition. A single handle as a string turns that one off. The add-on ships `date_range`, `campaign_parameter`, `device`, `referrer`, `signed_in` and, while `region.country_header` is set, `region`. |
| `region.country_header` | a request header's name, such as `CF-IPCountry` | `null` | The header the site's edge sets to the visitor's country. While it is empty the `region` condition is not registered or offered to editors. See [Region headers](#region-headers). |
| `region.subdivision_header` | a request header's name, such as `CF-Region-Code` | `null` | The header the site's edge sets to the visitor's state or province. Optional: without it, a `region` condition that names subdivisions never matches. |

The page builder's own `aether-page-builder.blocks.disabled` list also hides the block when it names `uamsweb_block_targeted_content`, whatever `register_block` is set to.

## Conditions

The conditions the add-on registers. Settings are stored beside `type` in each condition set. `cacheSafe()` answers whether the condition reads only what every visitor's browser also holds (the page's URL, the referrer, the user agent and the clock), so a statically cached page could decide it in the browser; `false` means it needs something only the server knows for that visitor. Being cache-safe is not enough on its own: the browser decides only `date_range`, `campaign_parameter` and `device`; see [Delivery](#delivery).

| Handle | Settings | Matches | `cacheSafe()` |
| --- | --- | --- | --- |
| `date_range` | `start`, `end`: a date and time, each optional | A visit between the two, both inclusive, on the site's clock (`app.timezone`). In the browser, the visitor's own clock is compared with those two instants. | `true` |
| `campaign_parameter` | `parameter`, `value`: text, both required | A visit whose query parameter `parameter` equals `value` exactly. | `true` |
| `device` | `devices`: any of `phone`, `tablet`, `desktop`, at least one | A visit whose user agent reads as one of them. An empty or unrecognized agent (a command-line client, a crawler that names no device) and a television match none. A crawler that sends a phone's or a desktop's agent, as Google's smartphone crawler does, reads as that device, and an iPad that asks for desktop sites reads as a desktop. | `true` |
| `referrer` | `hosts`: a list of hosts, at least one; `match`: `domain` (default) or `exact` | A visit whose `Referer` host is on the list or, under `domain`, a subdomain of one (`google.com` matches `www.google.com`, not `cdn-google.com`). Only the host is read; the path and query string are ignored. Case is ignored, and an entry typed as a URL is read for its host. | `true` |
| `signed_in` | `state`: `signed_out`, `signed_in` (default) or `roles`; `roles`: role handles, required when `state` is `roles` | A guest; any signed-in user; or a signed-in user holding any of the roles, directly or through a group. A super user without the role does not match, and a guest's roles are never read. | `false` |
| `region` | `countries`: countries from Statamic's `countries` dictionary, stored as ISO 3166-1 alpha-3 codes (`USA`), at least one; `subdivisions`: optional ISO 3166-2 codes (`US-AR`) | A visit whose country header names one of the countries and, when subdivisions are chosen in that country, whose subdivision header names one of them. A chosen country with no subdivision chosen in it matches as a whole, and an entry that is not a whole code is ignored. Registered only while `region.country_header` is set. | `false` |

A setting that cannot be read does not match. No condition writes a cookie, a session value, a cache entry or a log line, and none makes a network call.

### Region headers

The add-on never looks up an IP address and keeps no location. A site that wants the `region` condition must sit behind an edge (a CDN or load balancer) that sets the visitor's location in request headers, and name those headers in `region.country_header` and `region.subdivision_header`. The edge must provide:

- **Country:** an ISO 3166-1 alpha-2 code, such as `US`. Case and surrounding spaces are ignored. A value that is missing, empty or not a country Statamic's `countries` dictionary knows (an edge's `XX` for unknown or `T1` for Tor) matches no country, so the visitor sees the default content.
- **Subdivision, optional:** an ISO 3166-2 code, whole (`US-AR`) or without its country (`AR`, read as one in the visitor's country). A whole code for another country does not match.
- **Trust:** the edge must set or overwrite these headers on every request. A header the edge passes through from the browser can be forged by the visitor.

For example, Cloudflare's `CF-IPCountry` and `CF-Region-Code` (with its visitor location headers turned on), or Amazon CloudFront's `CloudFront-Viewer-Country` and `CloudFront-Viewer-Country-Region`, fit these names. A site without such an edge has no region condition.

## Delivery

A block takes one of two paths, chosen from the conditions its rows carry. A row's turned-off conditions are skipped when choosing, as when matching.

| Path | Chosen when | Where the row is picked | What the page holds |
| --- | --- | --- | --- |
| Server | any row carries a condition that is not cache-safe: `signed_in`, `region`, or a site condition whose `cacheSafe()` is `false` | on the server, for each visit, in Statamic's uncached region (`nocache`) | only the matching row, or the default content |
| Browser | no row does | in the visitor's browser, by the add-on's script | every row the browser can decide, inert, and the default content |

On either path, a row carrying a cache-safe condition the browser has no code for, `referrer` or a site condition, is refused: it is left out of the page with its content. So is a row naming a condition the configuration turns off or the add-on does not know.

In the Control Panel, each condition's name says its path: `(uncached)` after a condition that puts the block on the server path, `(not shown yet)` after one that leaves its row out, and nothing after one the browser decides. The block's Conditions field says the same in its instructions.

### Server path

- **What is cached.** The rest of the page keeps its static cache. The block's container, `data-aether-targeted-content-server`, holds Statamic's uncached region, which is rendered for each visit.
- **How the row is picked.** The server reads the visit (the query string, the user agent, the clock, the signed-in user and the configured region headers) and shows the first row that matches, deciding every row, the cache-safe ones included. A date range is read on the server's clock.
- **Under full static caching.** Statamic serves the page's file and its script then asks the server for the region, so the block is empty until that request returns. The add-on reads the visit's query parameters from the page's address that request carries.
- **The cost.** On every page view, Statamic finds the page's entry and rebuilds its cascade (its globals and the like) for the uncached region, then the add-on renders the block. Under half static caching this happens inside the page's own request; under full static caching it is an extra request from each visitor's browser, after a request for a CSRF token. The cost on a given site is not measured here.
- **What it depends on.** The guarantee that one visitor's row never reaches another holds only where Statamic's static caching serves the page, or where nothing caches the page's HTML at all. An outer `{{ cache }}` tag around the block, or a CDN that caches the page's HTML, stores the first visitor's row and serves it to everyone.

### Browser path

The block is decided in the visitor's browser, so a page carrying it can be cached whole: every visitor gets the same HTML.

- **The rows.** Each variant row the browser can decide is rendered into the page inside a `template` element, which the browser neither shows nor loads. Its `data-aether-targeted-content-variant` attribute holds the row's plan: `match` and each condition's type and settings, read by the add-on as the server reads them (a date range's ends become instants on the site's clock, `app.timezone`).
- **The default content.** It is rendered as usual, inside `data-aether-targeted-content-default`, and is what a visitor sees without the script.
- **The script.** `vendor/aether-targeted-content/frontend/targeted-content.js` loads right after each block, without `defer`, so it runs before the rest of the page is parsed. It puts the first row that matches in place of the default content and marks the block `data-aether-targeted-content-decided`. It reads only the address's query string, the user agent and the clock, and stores and sends nothing. `php please install` publishes it, or `php artisan vendor:publish --tag=aether-targeted-content`.
- **The browser list.** The browser decides only `date_range`, `campaign_parameter` and `device`. A site condition is not on it, even one that is cache-safe and implements `BrowserCondition`, because the script has no code for it.
- **A row that would close its template.** A `template` element's content cannot be escaped, so a row whose rendered content closes the `template` early, as a raw `</template>` from a site's own HTML or embed block would, puts the rest of the row into the page as live markup. The add-on reads each row's rendered content as the browser's HTML parser does, and leaves out a row that would close its `template` early, content and all, logging a warning with the row's label and the page's path. A balanced `template` inside a row, as Alpine's `x-if` in the page builder's video and form blocks uses, is kept. A row whose content holds both `<noscript` and `</template` is also left out, because a browser with scripts on reads `noscript` content differently. A row whose blocks hold an uncached region (`nocache`) is left out too, with its own warning. Statamic runs its static cache middleware on every front-end route, whether or not static caching is on, so the region is a placeholder when the row is checked and is filled in afterward. Only on a route outside Statamic's front end does the region render in place and get checked with the rest of the row. On the server path no `template` is used, and the matching row is rendered as it is.

**Warning:** row content on the browser path is public. Every row the browser can decide is in the page source of every visitor, whichever row they are shown, so never put content in a variant that only some visitors may read. That includes timing: a row with a date range is in the page before its start and after its end, and the visitor's own clock decides it, so a date range is not an embargo.

**Note:** on a visitor's first page with the block, the browser may briefly show the default content while the script downloads. Once the script is cached, the row is usually in place before the block is painted.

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
| `preview` | `aether_targeted_content_preview` | Nothing: a Control Panel control that previews the block as a chosen visitor (see [Preview](#preview)). The field always processes to nothing, so no value is saved under it. |

`aether_targeted_content_blocks` offers the blocks the page builder registry offers a page, less the Targeted Content block. A save that carries a Targeted Content block anywhere inside a variant's `content` or the `default_content`, at any depth, is refused with "A Targeted Content block cannot be placed inside another Targeted Content block. Remove it from this content." None of the add-on's four fieldtypes is offered in the blueprint builder.

The three replicators each preload the meta of a new set on every parent, so adding a variant, a condition or a block inside a saved Targeted Content block does not call Statamic's set endpoint, which cannot see sets built in a fieldtype's `config()`. Adding the Targeted Content block itself to a page builder on an entry goes through the page builder's own field, which has that defect until `UAMS-Web/aether-page-builder#176` is fixed.

## Preview

The block's `preview` field previews it as a chosen visitor in the Control Panel. The visit is made of the values below, each a labelled form control; anything left empty is absent from the visit.

| Value | Read as |
| --- | --- |
| Date and time | The visit's moment, in the site's time zone (`app.timezone`), as a `date_range` reads its settings. |
| Device | A user agent of that class (phone, tablet or desktop), or none, for a visit whose device cannot be told. |
| Came from (referrer host) | The referring address: a host such as `google.com`, or a full address kept as given. |
| Signed in, and roles | Whether a user is signed in, and the handles of the roles chosen; roles count only for a signed-in visit. |
| Campaign parameter and value | One query parameter of the visit's address. |
| Country code and subdivision code | The values the configured region headers would carry. Offered only while the `region` condition is registered. |

The control posts the variants as the form holds them, without their content, and the visit to the Control Panel route `aether-targeted-content/preview` (named `statamic.cp.aether-targeted-content.preview`), which needs a signed-in Control Panel user. The route processes the variants as a save would and decides them as the page would: the block takes the server path when a row needs the server, a row its path refuses is left out, and the first row that matches is shown. The answer lists every variant the editor left on with one of four states: shown, matches but a variant above it is shown, does not match (with the first condition that fails), or left out of the page; and each condition the editor left on, with whether the visit meets it and a note for one that is not registered or is turned off. Nothing the editor chooses is stored in the entry, the session or a cookie.

The preview does not run the checks the page makes on a row's content (a row whose content would close its `template` early, or holds an uncached region, is still left out of the page; see [Troubleshooting](Troubleshooting#a-variant-is-missing-from-the-page)), and it reads a browser-path date on the site's clock where the page reads the visitor's.

## Example

```php
// config/aether-targeted-content.php
return [
    'register_block' => false,
];
```
