# Decision log

The canonical record of **why** this repository is the way it is: the reasoning and the **rejected alternatives** behind decisions that have closed. It is the guard against silently relitigating a settled decision.

**Consult it before acting.** Before proposing a change, reopening a question, or picking an approach, check here first: the path under consideration may already be a decided-and-recorded one, or an explicitly rejected one. If it is, follow the record (or make the case to revisit it); do not quietly re-decide.

**When a seam closes, record the verdict in both places.** Capture the *what*, *why* and rejected alternatives **here** (the cross-ticket index) **and** in the GitHub issue's `## Decision` section (the per-ticket record), keeping the two in sync. This file does not replace the issue tracker, which stays the system of record for a single ticket's status.

See the [`design-decision-forks`](../.claude/rules/design-decision-forks.md) rule for how a fork is surfaced and driven to resolution before its verdict lands here.

## How to add an entry

Oldest first, one entry per closed decision, so **a new entry is appended to the end of the file**. Keep it terse; the issue carries the depth. Each entry is preceded by exactly one blank line, which `.claude/skills/decision-log/scripts/check-decision-log-order.mjs` enforces along with the date order. The file is marked `merge=union` in `.gitattributes`, so two branches that each append an entry merge without a conflict.

```markdown
## YYYY-MM-DD: <short decision title> (<#issue or area>)

**Decision.** <what was decided, in a sentence or two>

**Why.** <the reasoning that settled it>

**Rejected.** <the alternatives considered, and why each lost>

**Companion.** <link to the GitHub issue holding the full reasoning>
```

---

## 2026-12-05: A template repository skips the wiki currency check (#134)

**Decision.** `publish-wiki.yml` runs `check-wiki-current.mjs` before publishing, except where `github.event.repository.is_template` is true.

**Why.** The template's `docs/wiki/` pages are skeletons that hold placeholder text on purpose, so the check would fail every publish there. A generated repository is not a template, so its copy of the workflow runs the check with no edit. If the field were ever absent from the event, the check would run, which fails the publish and leaves the wiki as it was.

**Rejected.** A condition on the repository name: a rename of the template's name through a generated repository's files could carry the skip into it. Filling in the skeletons so that they pass: the placeholder text is what an add-on replaces. Removing the step from the template's copy: the add-ons would not inherit it.

**Companion.** `UAMS-Web/statamic-addon-template#134`.

## 2026-12-14: The `statamic/cms` floor is `^6.43.2` (#197)

**Decision.** `composer.json` requires `statamic/cms` `^6.43.2`, as every repository of the organization does.

**Why.** `uams-web/patches-statamic-cms` pins an exact 6.43 release and the version in use is 6.43 or later. Under `^6.35`, only the `Compatibility (lowest statamic/cms)` job installed the older releases, resolving to the oldest one the constraint allowed; every other job and `composer.lock` ran 6.43.

**Rejected.** Keeping `^6.35`: it promised compatibility with 6.35 through 6.42, which only the lowest-version job installed and no site of the organization runs, while the patched and deployed releases are 6.43 or later.

**Companion.** `UAMS-Web/statamic-addon-template#197`.

## 2026-12-14: Pest also runs on Windows (#201)

**Decision.** The chain's `pest` job runs on `windows-latest` as well as `ubuntu-latest` (`windows-jobs: pest`). No job runs on macOS, and every other job stays on Linux. Add-ons already generated from the template keep their own workflow.

**Why.** Two failures of parallel Pest workers happen only on Windows (`UAMS-Web/aether-logo-list#89`, `UAMS-Web/aether-multisite-forms#126`), and Ubuntu cannot reproduce either.

**Rejected.** Linux only, which leaves both guards untested where they matter. Windows and macOS legs: no failure that only macOS shows is on record.

**Companion.** `UAMS-Web/statamic-addon-template#201`.

## 2026-12-23: Started from the add-on template, as `UAMSWeb\Aether\TargetedContent` (#1)

**Decision.** This repository started from `UAMS-Web/statamic-addon-template@1c96701`. The package is `uams-web/aether-targeted-content`, the namespace `UAMSWeb\Aether\TargetedContent` (mapped to `src/`), and the configuration handle `aether-targeted-content`. It starts with the template's copy of the synced files, which gets no updates until the first sync from `UAMS-Web/uams-claude-skills` (`UAMS-Web/uams-claude-skills#1295`). It has no `LICENSE`, and `composer.json` has no `license` field.

**Why.** Every add-on in the Aether ecosystem sits under `UAMSWeb\Aether\`, and no family groups this one with another package, so it takes the `UAMSWeb\Aether\<Product>` shape. The configuration handle is the package name without its vendor, as Statamic reads it. The license waits on the general decision from UAMS legal in `UAMS-Web/uams-statamic#261`.

**Rejected.** A family level such as `UAMSWeb\Aether\PageBuilder\TargetedContent`: no other package shares it, and a level can be added only by a rename. Copying a license from an existing add-on: legal has not decided which license applies.

**Companion.** `UAMS-Web/aether-targeted-content#1`.

## 2026-12-23: The add-on is MIT licensed, ahead of UAMS legal's decision (#21)

**Decision.** `aether-targeted-content` is MIT licensed: a `LICENSE` file with the MIT text, copyright 2026 UAMS Web Services (the `authors` entry in `composer.json`), and `"license": "MIT"` in `composer.json`. The README's License section names it and links the file, and `tests/Unit/ReadmeTest.php` and `tests/Unit/SubmissionReadinessTest.php` pin both. This supersedes the "no license yet" part of the entry that started the repository.

**Why.** Josh ruled on 2026-12-23 that the Aether add-ons are MIT licensed, and a public package needs a declared license. The file can change if UAMS legal decides otherwise in `UAMS-Web/uams-statamic#261`, which no longer gates this.

**Rejected.** Waiting for UAMS legal before declaring a license.

**Companion.** `UAMS-Web/aether-targeted-content#21`.

## 2026-12-23: Conditions fail closed, and a date range reads the site's clock (#5)

**Decision.** A condition entry whose type is unknown or turned off does not match, and neither does a condition whose settings cannot be read (missing, of the wrong type, or not a date). Under `all` that fails the row; under `any` the row can still match on another entry. The date range condition reads its start and end in `app.timezone`, the zone Statamic's date fieldtype saves a date and time in, and includes both ends, to the minute the fieldtype saves (an end of 17:00 includes 17:00:59). Its end is checked against its start with `after_or_equal:{this}.start`, because Statamic validates a replicator set's fields under the set's prefix and resolves only `{this}.` to it; a bare `start` would compare against the top of the entry. An entry the editor turned off in the replicator (`enabled: false`) is left out, as Statamic's own augmentation leaves it out, so a row whose entries are all turned off matches. A handle is snake case, checked to the end of the string (`\z`, not `$`, which accepts a trailing newline).

**Why.** A targeted row shows content to a chosen audience; when the add-on cannot tell whether a visitor is in that audience, showing it to everyone is the worse failure, and the default row remains for everyone else. Reading the dates in another zone would move a 9:00 start by the server's offset.

**Rejected.** Treating an unknown condition as matching, so that turning a condition off widens every row that uses it. Throwing on an unreadable setting while a page renders, which would take the page down for one bad row.

**Companion.** `UAMS-Web/aether-targeted-content#5`.

## 2026-12-23: The block stores variants and default content, through three fieldtypes of its own (#6)

**Decision.** The Targeted Content block's fieldset holds `variants` and a required `default_content`.
- `variants` is `aether_targeted_content_variants`, the stock replicator with one set, `variant`, holding `label`, `match`, `conditions` and `content`. `match` stores the `Combinator` values, `all` and `any`.
- `conditions` is `aether_targeted_content_conditions`, a replicator whose sets are built from the enabled conditions each time its config is read. Each condition's `rules()` are added to its fields' `validate`.
- `content` and `default_content` are `aether_targeted_content_blocks`, a subclass of the page builder's fieldtype. It drops the Targeted Content block from the registry's sets, and adds `NoNestedTargetedContent`, a rule that refuses a set whose `type` is the block at any depth of the value.
- All three preload `new` and `defaults` on every parent (`PreloadsNewSets`), as `aether-email-builder`'s content field does.

**Why.**
- A condition another add-on registers, or one a later ticket adds, appears without a fieldset change, and stored entries keep their handles.
- Hiding the block from the picker is not enough. Statamic validates a set whose type its field does not offer against no fields, so a pasted or posted nested block would be saved without the rule. A block inside another block's own replicator would also pass a check of the top level only.
- On an entry, Statamic leaves the new-set meta out of a replicator's preload. The editor then asks `fieldtypes/replicator/set`, which reads the blueprint's raw `sets`, empty for a field built in `config()`. It returned a server error for every path through the page builder in a host on Statamic 6.45.0. `variants` needs the preload too: its own sets are in the fieldset, but the endpoint reaches it only through the page builder.

**Rejected.**
- Listing the conditions' fields in the fieldset by hand, which every new condition would have to edit.
- A page builder option for excluding blocks, which would be a change to `aether-page-builder` for one consumer.
- Leaving `default_content` optional, which the ticket rules out: a visitor no variant matches must see something.
- Leaving `variants` the stock `replicator`: adding a variant to a saved block would fail.

**Companion.** `UAMS-Web/aether-targeted-content#6`; the page builder's own field has the same preload gap, `UAMS-Web/aether-page-builder#176`.

## 2026-12-24: Each condition declares whether it is cache safe, and the visit context knows a guest from a user (#8)

**Decision.** The `Condition` contract gains `cacheSafe(): bool`. It answers whether the condition reads only what every visitor's browser also holds: the page's URL, the referrer, the user agent and the clock. `date_range`, `campaign_parameter`, `device` and `referrer` answer `true`, and `signed_in` answers `false`. `VisitContext` gains `signedIn`, and `fromRequest()` takes the signed-in user (or null) in place of a list of roles, so a guest's roles are never read and a user with no roles is still signed in. The device class is read by a small ruleset in `DeviceClass`, from the user agent only. A referrer is compared by host alone.
- `device` answers null, and so matches nothing, for an empty or unrecognized agent and for a television, whose agent also carries tablet or desktop tokens. A crawler that sends a phone's agent, as Google's smartphone crawler does, reads as a phone, which is the content Google indexes for phones. An iPad that asks for desktop sites sends a Mac's agent and reads as a desktop.
- `referrer`'s `domain` match needs a dot boundary, so `google.com` does not match `cdn-google.com`.
- `signed_in` matches roles by handle; a super user is not treated as holding every role.

**Why.**
- #7 decides how a page delivers a condition. That needs each condition to say what it reads, so the answer describes inputs, not a delivery path.
- A list of roles cannot tell a guest from a signed-in user who has none.
- Nothing is released yet, so the contract change breaks no site.

**Rejected.**
- Treating an unrecognized agent as a desktop, which would show desktop content to crawlers and scripts.
- A plain "ends with" for hosts.
- Matching a super user under any role, which would make a role condition match every administrator previewing the page.

**Companion.** `UAMS-Web/aether-targeted-content#8`; the delivery decision is `UAMS-Web/aether-targeted-content#7`.

## 2026-12-24: The region condition reads the edge's headers and is offered only when they are configured (#9)

**Decision.** `region` matches one or more countries and, optionally, ISO 3166-2 subdivisions. It reads only request headers named in `region.country_header` and `region.subdivision_header`, both `null` by default, and the provider registers it only while the country header is set.
- Countries are chosen from Statamic's `countries` dictionary, which stores alpha-3 codes. The edge's alpha-2 header is mapped to them through the same dictionary, in memory. An unrecognized value matches nothing.
- Subdivisions are entered as whole ISO 3166-2 codes, and narrow only their own country: a chosen country with no subdivision chosen in it matches as a whole. A header value without its country is read as one in the visitor's country.
- `VisitContext` carries `country` and `subdivision` in place of the single `region` value. `fromRequest()` takes the two header names after the user.
- `cacheSafe()` is `false`.

**Why.**
- The ticket rules out any lookup by address.
- An edge that already knows the visitor's location is the only source that needs neither a database nor a third party.
- The dictionary gives editors a searchable list without the add-on shipping its own.
- A bare subdivision code such as `AR` names different places in different countries, so an editor's entry carries its country.

**Rejected.**
- Storing alpha-2 codes through a hand-built country list, a second list beside Statamic's.
- Offering the condition with no header configured, where it could never match.
- A free-text subdivision without its country.

**Companion.** `UAMS-Web/aether-targeted-content#9`.

## 2026-12-24: The block is decided in the browser for the cache-safe conditions, and a row it cannot decide is left out (#31)

**Decision.** Following the hybrid chosen on #7, the browser path is built first.
- Every row the browser can decide is rendered in a `template` element carrying its plan as JSON, and the default content is rendered as usual. A plain script, published to `public/vendor/aether-targeted-content/frontend/`, loads after each block without `defer` and shows the first matching row.
- A condition reaches the browser only when its handle is on `BrowserPlan::BROWSER_HANDLES` (`date_range`, `campaign_parameter` and `device`, the ones the script has code for), it implements `BrowserCondition`, whose `browserSettings()` normalizes its settings in PHP (a date range's ends become epoch milliseconds on the site's clock), and it is cache-safe and enabled. A site's own condition is refused even when it implements the interface. `referrer` stays off the list until the project owner decides it.
- A row carrying any other condition is refused: left out of the page with its content. An unreadable setting becomes a `never` entry, which does not match, as on the server.

**Why.**
- A `template` element is inert: it is not shown, and its images and scripts do not load until a row is chosen.
- Normalizing in PHP keeps the script's copy of each condition small, and the device tokens are tested in both languages against one fixture, `tests/Fixtures/user-agents.json`.
- Leaving a refused row out keeps a condition the browser cannot decide from shipping that row's content to every visitor.
- A script that runs right after the block, rather than at the end of the page, keeps the default content from showing in most visits.

**Rejected.**
- Hiding rows with `hidden` or CSS, which loads every row's images.
- An inline script, which a content security policy without `unsafe-inline` would block.
- Showing a refused row's content to every visitor, which would ignore the condition the editor chose.

**Companion.** `UAMS-Web/aether-targeted-content#31`; the server path is `UAMS-Web/aether-targeted-content#32`.

## 2026-12-24: A block with a condition that is not cache-safe is picked on the server, in Statamic's uncached region (#32)

**Decision.** Following the hybrid chosen on #7, the server path completes the browser path from #31.
- A block takes the server path when any row carries an enabled condition whose `cacheSafe()` is `false` (`signed_in`, `region`, or a site's own). The block is then rendered inside Statamic's `nocache` region, and the `aether_targeted_content:pick` tag shows the first row that matches, or the default content. The rest of the page keeps its static cache.
- On that path the server decides every row, the cache-safe ones included. A row carrying a cache-safe condition the browser has no code for (`referrer`, or a site's own) is refused on both paths, as is a row naming an unknown or turned-off condition.
- Under full static caching the region is rendered by Statamic's `/!/nocache` request, so the visit's query parameters are read from the page address it carries.
- Each condition's set in the Control Panel says its path: `(uncached)` or `(not shown yet)` after its name, with instructions; the block's Conditions field states the rule and its cost.

**Why.**
- #7 decided that a condition needing the server forces an uncached render for that block only.
- Deciding every row on the server keeps a block's answer from one place, so the browser path's rows never ship on a page whose block also needs the server.
- `referrer` stays off both paths: whether it goes to the browser is the project owner's open question on #7, and on the server path under full static caching the request's referrer is the page itself.
- Set names reach the editor in each condition's row without a Control Panel component of the add-on's own.

**Rejected.**
- Deciding each row on its own path inside one block, which would need the browser and the server to agree on row order across two renders.
- A per-block badge computed in the Control Panel, which needs a component of the add-on's own; the set names carry the same information per condition.
- Evaluating `referrer` on the server path, which reads the wrong referrer under full static caching.

**Companion.** `UAMS-Web/aether-targeted-content#32`; the decision is `UAMS-Web/aether-targeted-content#7`, and the browser path `UAMS-Web/aether-targeted-content#31`.

## 2026-12-24: A browser-path row whose content would close its `template` early is left out (#35)

**Decision.**
- The browser path renders each row's content first, in the `aether_targeted_content:variant` tag pair, which also writes the row's `template` element.
- Content holding `</template` is parsed by PHP's HTML parser (`Dom\HTMLDocument`) inside a `template` followed by a marker with a random id, so content cannot forge it. The row is left out, content and all, unless the marker directly follows that `template`. A warning names the row's label and the page's path, without the query string.
- Content holding both `<noscript` and `</template` is left out without parsing.
- The server path is unchanged, since it uses no `template`.

**Why.**
- A `template` element's content cannot be escaped. A stray end tag closes the row early, and the rest of the row becomes live markup every visitor sees, with any scripts running.
- A site can register a raw HTML block, and nothing would stop an editor placing it in a variant.
- The page builder's own video and form blocks render balanced `template` pairs for Alpine's `x-if`. A plain search for `</template` would leave every such row out, and only a parse tells a balanced pair from an early close, or from a `<template>` hidden in a comment.
- PHP's parser runs with scripting off, so it reads `noscript` content as markup, while a browser with scripting on reads it as text and can see an end tag the parser here does not.
- A campaign link's query string can carry a visitor's details, so the log names the path without it.

**Rejected.**
- Documenting only that a raw HTML block must not be placed in a variant: the failure is a script running on every visitor's page.
- Refusing any `</template`, which drops rows built from shipped blocks.
- Escaping or rewriting the end tag inside the content, which changes markup the editor wrote.
- Refusing content without `</template` that an unclosed raw-text element (`textarea`, `plaintext`) ends inside: what it swallows stays inside the `template`, hidden, so no row content leaks.

**Residual.** Content filled in after the page renders, by an uncached region (`nocache`) inside a row's blocks, is not read; no shipped block uses one. Closed by #41, below.

**Companion.** `UAMS-Web/aether-targeted-content#35`, a follow-up to `UAMS-Web/aether-targeted-content#31`.

## 2026-12-24: A browser-path row holding an uncached region is left out (#41)

**Decision.**
- When a browser-path row's rendered content holds Statamic's uncached-region placeholder (matched with `NoCacheReplacer::PATTERN`), the `aether_targeted_content:variant` tag leaves the row out, content and all, and logs a warning with the row's label and the page's path.
- Statamic adds its static cache middleware to every front-end route (`statamic.web`), whatever the strategy, so on a site's pages the region is always deferred and the row always left out. Only on a route without that middleware does the region render in place, and the row is then kept and checked like any other.

**Why.**
- The region is only a placeholder when the row is checked; Statamic fills it in afterward, so a stray `</template>` in it would reach the page unchecked, the leak #35 closed for every other row.
- A region filled in for each visit also defeats the browser path's purpose, a row the page cache can hold.

**Rejected.**
- Documenting only that a block with an uncached region must not be placed in a variant: the failure is a script running on every visitor's page, the reason #35 refused rather than documented.
- Checking the filled-in content when Statamic replaces the placeholder: that runs in Statamic's response replacer, outside the add-on, for every region on the page.
- Moving such a block to the server path: a row's blocks do not say whether they use `nocache` until they render, after the path is chosen.

**Residual.**
- A site's own replacer, registered in `statamic.static_caching.replacers`, also runs after the check; none of Statamic's own carries markup.
- The left-out row's region is still pushed to Statamic's uncached-region session before the row is dropped. Under full static caching, each visit's `/!/nocache` request renders it and returns its HTML in the JSON, where the script finds no placeholder for it, so nothing reaches the page; it costs one extra render.

**Companion.** `UAMS-Web/aether-targeted-content#41`, a follow-up to `UAMS-Web/aether-targeted-content#35`.

## 2026-12-24: The matching row reaches the visitor through a hybrid, built in the browser first (#7)

**Decision.** Option 3 on #7, the hybrid, chosen by the project owner:
- Cache-safe conditions (date range, campaign parameter, and device class from a signal safe to cache on) are decided in the visitor's browser, so the page keeps its static cache.
- Conditions that need the server (signed-in state, role, region) put that block alone on an uncached render.
- Row content may never be private, because the browser path ships every row it can decide to every visitor.

**Why.**
- A statically cached page is the same HTML for every visitor, so a choice made on the server would be frozen into the cache for the first visitor's match.
- The common case, the cache-safe conditions, keeps static caching, and the server path is paid for only by a block whose editor chose a condition that needs it.

**Rejected.**
- Server-side for every block, which gives up static caching wherever the block is used.
- Client-side only, which cannot decide role or region.

**Residual.** The cost of the uncached path on a given site is not measured, and the cache-safe list may need to grow once editors choose conditions.

**Companion.** `UAMS-Web/aether-targeted-content#7`; built by `UAMS-Web/aether-targeted-content#31` (the browser path) and `UAMS-Web/aether-targeted-content#32` (the server path).

## 2026-12-24: A row left out for a missing condition is logged at most once an hour (#43)

**Decision.**
- When a variant row names a condition, left on in the row, that the registry does not hold (no class registered under the handle, or the handle on `aether-targeted-content.conditions.disabled`), a warning names the handle and the page's path, without the query string.
- "Once" means at most once an hour for each handle: `MissingConditions` writes a key for the handle with the application cache's `add()`, which only the first caller in the hour wins, and an instance scoped to the request remembers the handles it has seen, so a page with many rows reads the cache once for each.
- On Statamic's `nocache` request, which renders a server-path block under full static caching, the path is read from the page address the request carries, as the tag reads the visit's query parameters.
- The check runs in the `Variants` fieldtype's augmentation, where both paths' plans are built, so it covers both.

**Why.**
- Both paths already left such a row out silently, so a row that vanished after a condition was removed from the configuration left no trace.
- A server-path block is rendered again on every visit, inside Statamic's uncached region, under half and full static caching alike, so a limit held only for the request would log the handle for every visitor.

**Rejected.**
- Once per request, which on a server-path block is once per visit (found in review, before merge).
- Once per render of each row, which repeats the line for every row and block naming the handle.
- Once per process, held in a static property, which on a long-running worker logs a handle once for its whole life and never again.
- Logging from `BrowserPlan` and `ServerPlan`, which cannot tell a missing condition from one the path cannot decide (`referrer`) without a second registry lookup in each.

**Residual.**
- A render outside a visit (Live Preview, a search index build, a console command) logs that request's path.
- A row left out for another reason (an unreadable `match`, a set type without fields) is not logged; this covers missing conditions only.

**Companion.** `UAMS-Web/aether-targeted-content#43`, spun off from `UAMS-Web/aether-targeted-content#10`.

## 2026-12-24: The Control Panel preview decides the form's rows on the server, as the page would (#12)

**Decision.**
- The preview is a field of the block, `preview`, of a fieldtype that processes to nothing, so the replicator leaves it out of what it saves. Its component reads the block's rows beside it in the publish form and posts them, without their content, with the chosen visit to a Control Panel route.
- The route processes the rows as a save would and decides them with the delivery code: the same path choice, the same plans (a row its path refuses is left out) and the same `ConditionEvaluator`. Each condition is also checked on its own, so a row that does not match names the first condition that fails.
- The simulated visit is a `VisitContext` built from the request alone. A device class becomes a user agent of that class, a referrer host a referring address, and a campaign parameter a query parameter, so each condition reads the simulation exactly as it reads a visit.

**Why.**
- Deciding on the server keeps one implementation of every condition; the browser script decides only three of them, and a site's own conditions exist only in PHP.
- Reading the form, not the saved entry, lets an editor check a change before saving it, which is when the answer is useful.
- A field in the block puts the control beside the rows it explains, without a screen of its own or an entry action that would need the entry saved first.

**Rejected.**
- Running the browser script against the form in the Control Panel, which covers three conditions and none that needs the server.
- A preview from the saved entry, which hides the effect of unsaved changes.
- Keeping the simulated visit in the session, so it survives a reload, which the ticket rules out.

**Residual.**
- The preview does not run the checks on a row's content (a stray `</template>`, an uncached region), which still leave such a row out of the page.
- A browser-path date range is read on the site's clock in the preview and on the visitor's clock on the page.

**Companion.** `UAMS-Web/aether-targeted-content#12`.
