What the add-on reads about a visit, and what it never does with it. A site's own privacy policy is outside this page.

## The guarantees

- **No condition identifies or tracks a visitor.** A condition answers one question about the current visit and keeps nothing.
- **No condition stores visitor data.** None writes a cookie, a session value or a cache entry, and none logs anything about the visit.
- **No condition calls another service.** None makes a network call, and none looks up an IP address or a location.
- **The browser script stores and sends nothing.** On the browser path, the script reads three values in the visitor's browser, decides the block there and sends nothing back.

An architecture test fails when a class under `UAMSWeb\Aether\TargetedContent\Conditions` refers to cookies, sessions, the cache, logging or an HTTP client, and when one other than `VisitContext` reads the request. It reads direct references only, so it holds the add-on's own conditions to these guarantees, not a site's; see [Adding a site condition](Conditions.md#adding-a-site-condition).

## What is read on the server

A visit is read once per block, into a `VisitContext`, from these values and no others:

| Value | Read from | Read by |
| --- | --- | --- |
| The query parameters | the page's address. Under full static caching, the block is rendered by Statamic's `nocache` request, and the parameters are read from the page's address that request carries in its `url` field. | `campaign_parameter` |
| The referrer | the `Referer` header | `referrer` |
| The user agent | the `User-Agent` header | `device` |
| The visitor's country | the header named in `region.country_header`, only when one is set | `region` |
| The visitor's subdivision | the header named in `region.subdivision_header`, only when one is set | `region` |
| The time | the server's clock, on the site's time zone (`app.timezone`) | `date_range` |
| Whether a user is signed in | Statamic's current user | `signed_in` |
| The signed-in user's role handles | that user's roles, including those through a group; a guest's are never read | `signed_in` |

Nothing else about the visitor is read: not the IP address, a cookie, the session's contents, the user's name or email, or any other header. A header that is not configured is not read.

Two more request values are read, neither about the visitor: whether the request is Statamic's `nocache` request, to know where the query parameters come from, and the page's path, without its query string, to name the page in a log warning (see below).

## What is read in the browser

On the browser path the add-on's script reads:

| Value | Read from | Decides |
| --- | --- | --- |
| The query string | `window.location.search` | `campaign_parameter` |
| The user agent | `window.navigator.userAgent` | `device` |
| The time | the visitor's clock, `Date.now()` | `date_range` |

The rows' plans it compares them with are in the page itself. Every row the browser can decide is in the page source of every visitor; see [Editing targeted content](Editing-targeted-content.md) for what that means for content.

## The Control Panel preview

The block's preview field reads no visitor at all. Its request comes from an editor signed in to the Control Panel and carries the block's rows and the visit the editor chose (the values listed under [Preview](Reference.md#preview)), and it is decided from those alone. Nothing chosen is stored: the answer is the only place the chosen values go, and none is written to the entry, the session or a cookie.

## What the add-on does write

Two things outside the visit are written, and neither carries visitor data:

- **A warning in the site's log** when a row is left out of the page. It names the reason, the row's label or the condition's handle, and the page's path without its query string.
- **A cache entry per missing condition**, keyed by the condition's handle, so the warning for a condition that is not registered or is turned off is logged at most once an hour.
