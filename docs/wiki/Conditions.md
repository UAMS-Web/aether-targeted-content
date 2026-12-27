The display conditions a variant row can carry: how a row is decided, what each condition reads, and how a site adds its own.

## How a row is decided

- **Rows are checked in order, and the first that matches is shown.** A later row that would also match is never reached. When no row matches, the visitor sees the block's default content.
- **A row's conditions combine under `all` or `any`.** Under `all` every condition must match; under `any` one is enough. A row with no conditions always matches, so it hides every row below it.
- **A condition fails closed.** A required setting that is missing, or any setting that cannot be read (of the wrong type or unparseable), does not match, and neither does an entry naming a condition that is not registered or is turned off. A condition never shows content to a visitor it was not meant for because its settings were broken. An optional setting left empty is not broken: `date_range` with neither `start` nor `end` matches every visit, and `region` with no `subdivisions` matches the whole country.
- **A condition reads only the visit.** Each condition is handed a `VisitContext` and nothing else: the query parameters, the referrer, the user agent, the configured region headers, the time, whether a user is signed in and the signed-in user's role handles. [Privacy](Privacy.md) lists each request value and where it comes from.
- **`cacheSafe()` says what a condition reads.** `true` means the answer depends only on what every visitor's browser also holds (the page's URL, the referrer, the user agent and the clock), so a statically cached page could decide it in the browser. `false` means it needs something only the server knows for that visitor. How a block is delivered follows from it; see [Delivery](Reference.md#delivery).

## The shipped conditions

Settings are stored beside `type` in each condition set.

| Handle | Reads | Settings | Matches | `cacheSafe()` |
| --- | --- | --- | --- | --- |
| `date_range` | the time | `start`, `end`: a date and time, each optional | A visit between the two, both inclusive, with an empty one leaving that side open, on the site's clock (`app.timezone`). In the browser, the visitor's own clock is compared with those two instants. | `true` |
| `campaign_parameter` | the query parameters | `parameter`, `value`: text, both required | A visit whose query parameter `parameter` equals `value` exactly. | `true` |
| `device` | the user agent | `devices`: any of `phone`, `tablet`, `desktop`, at least one | A visit whose user agent reads as one of them. An empty or unrecognized agent (a command-line client, a crawler that names no device) and a television match none. A crawler that sends a phone's or a desktop's agent, as Google's smartphone crawler does, reads as that device, and an iPad that asks for desktop sites reads as a desktop. | `true` |
| `referrer` | the referrer | `hosts`: a list of hosts, at least one; `match`: `domain` (default) or `exact` | A visit whose `Referer` host is on the list or, under `domain`, a subdomain of one (`google.com` matches `www.google.com`, not `cdn-google.com`). Only the host is read; the path and query string are ignored. Case is ignored, and an entry typed as a URL is read for its host. | `true` |
| `signed_in` | whether a user is signed in, and the user's role handles | `state`: `signed_out`, `signed_in` (default) or `roles`; `roles`: role handles, required when `state` is `roles` | A guest; any signed-in user; or a signed-in user holding any of the roles, directly or through a group. A super user without the role does not match, and a guest's roles are never read. | `false` |
| `region` | the configured country and subdivision headers | `countries`: countries from Statamic's `countries` dictionary, stored as ISO 3166-1 alpha-3 codes (`USA`), at least one; `subdivisions`: optional ISO 3166-2 codes (`US-AR`) | A visit whose country header names one of the countries and, when subdivisions are chosen in that country, whose subdivision header names one of them. A chosen country with no subdivision chosen in it matches as a whole, and an entry that is not a whole code is ignored. Registered only while `region.country_header` is set; see [Region headers](Reference.md#region-headers). | `false` |

Being cache-safe is not enough for the browser to decide a condition: the browser decides only `date_range`, `campaign_parameter` and `device`. A row carrying `referrer` is left out of the page on either path for now.

## Turning a condition off

List its handle under `conditions.disabled` in `config/aether-targeted-content.php`. A turned-off condition is not offered to editors, and a row that still carries one is left out of the page, with a warning in the log naming the condition. See [Reference](Reference.md).

## Adding a site condition

A site or another add-on adds a condition by implementing `UAMSWeb\Aether\TargetedContent\Conditions\Condition` and registering an instance on the `ConditionRegistry` the add-on binds, from a service provider's `boot()`:

```php
use UAMSWeb\Aether\TargetedContent\Conditions\ConditionRegistry;

public function boot(): void
{
    $this->app->make(ConditionRegistry::class)->register(new \App\Targeting\Members());
}
```

The interface asks for:

- `handle()`: the snake-case handle the condition is stored under. It must not be one the add-on ships.
- `label()`: the name an editor picks it by.
- `fields()` and `rules()`: the Statamic field config and the Laravel validation rules of each setting, keyed by the setting's handle.
- `cacheSafe()`: whether the condition reads only what the browser also holds.
- `matches(VisitContext $context, array $settings)`: whether the visit meets the condition. Read only `$context`, and return `false` for settings that cannot be read.

**Return `false` from `cacheSafe()`.** A site condition is decided on the server path only: a block whose row carries one is rendered on the server for each visit, outside the page cache. A site condition that returns `true` is left out of the page on both paths, because the browser script has no code for it, even one that implements `BrowserCondition`.

**Keep to the guarantees on [Privacy](Privacy.md).** A condition that writes a cookie, a session value or a cache entry, logs the visit, or calls another service breaks what the add-on promises a site's visitors. The add-on's own conditions are held to that by an architecture test; a site condition is held to it only by its author.
