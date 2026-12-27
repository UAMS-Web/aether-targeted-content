One entry per symptom: what the reader sees, its cause, and the fix.

- [The region condition is not offered](#the-region-condition-is-not-offered)
- [A region condition never matches](#a-region-condition-never-matches)
- [A condition no longer matches after a configuration change](#a-condition-no-longer-matches-after-a-configuration-change)
- [A save is refused for a nested Targeted Content block](#a-save-is-refused-for-a-nested-targeted-content-block)
- [Visitors always see the default content](#visitors-always-see-the-default-content)
- [A variant is missing from the page](#a-variant-is-missing-from-the-page)
- [A block appears late, or not at all, under full static caching](#a-block-appears-late-or-not-at-all-under-full-static-caching)
- [Fixed](#fixed)

## The region condition is not offered

The condition picker in a variant lists no `region` condition.

**Cause:** `region` is registered only while `region.country_header` names a header. Its default is `null`.

**Fix:** publish the configuration (`php artisan vendor:publish --tag=aether-targeted-content-config`) and set `region.country_header` to the header the site's edge sets to the visitor's country, such as `CF-IPCountry`. See [Region headers](Reference.md#region-headers) for what the edge must provide.

## A region condition never matches

A variant with a `region` condition is never the one a visitor sees.

**Cause:** one of these:

- The edge does not send the configured header, or sends a value that is not a country code, such as Cloudflare's `XX` for unknown or `T1` for Tor.
- The condition names subdivisions in the visitor's country and `region.subdivision_header` is empty, so no subdivision is read.

**Fix:** confirm the edge sets both headers on every request under the names in `region.country_header` and `region.subdivision_header`, or choose no subdivisions in that country so the condition matches the whole country.

## A condition no longer matches after a configuration change

A variant that used to match stops matching once `conditions.disabled` lists a condition it uses, or once `region.country_header` is emptied.

**Cause:** a row that names an unknown or turned-off condition is left out of the page whole, even when it combines its conditions under `any` and another of them would match. The visitor sees a later row or the default content.

**Fix:** take the handle out of `conditions.disabled` (or set the header again), or edit the variant to drop the condition.

## A save is refused for a nested Targeted Content block

Saving the entry fails with "A Targeted Content block cannot be placed inside another Targeted Content block. Remove it from this content."

**Cause:** a variant's content or the default content holds a Targeted Content block, at any depth.

**Fix:** remove the inner block; put its rows into the outer block's variants instead.

## Visitors always see the default content

No visitor ever sees a variant, even one whose conditions they meet, and the browser's console or network panel shows a missing `targeted-content.js`.

**Cause:** the browser script is not published, so nothing replaces the default content.

**Fix:** run `php artisan vendor:publish --tag=aether-targeted-content` (or `php please install`), and check that `public/vendor/aether-targeted-content/frontend/targeted-content.js` is served.

## A variant is missing from the page

A variant never shows, and its content is not in the page source.

**Cause:** one of four:

- The variant carries a condition neither path decides: `referrer`, or a cache-safe condition the site registered. Such a row is left out of the page, content and all. Its condition's name ends in `(not shown yet)` in the Control Panel.
- The variant names a condition that is not registered, as after a site removes its own, or one the `aether-targeted-content.conditions.disabled` config turns off. Such a row is left out on either path, and the log holds a warning, "Targeted Content left out a variant row naming a condition that is not registered or is turned off", naming the condition's handle and the page's path. It is logged at most once an hour for each condition, held in the application's cache, however many rows, pages or visits name it, so an older occurrence may be the only one in the log. A render outside a visit, such as a Live Preview or a search index build, logs the path of that request.
- On the browser path, the variant's content would close its `template` early, as a stray `</template>` from a raw HTML or embed block does. Such a row is left out, and the log holds a warning, "Targeted Content left out a variant row whose content would close its `template` early", naming the row's label and the page's path. A `noscript` in content that also holds `</template` has the same effect.
- On the browser path, one of the variant's blocks renders an uncached region (`nocache`). This applies whether or not static caching is on. Such a row is left out, and the log holds a warning, "Targeted Content left out a variant row holding an uncached region, whose content is filled in after the row is checked", naming the row's label and the page's path.

**Fix:** remove that condition from the variant (or register it, or take it off the disabled list), remove the stray `</template>` (or the `noscript`) from its content, or replace the block that uses `nocache`. See [Delivery](Reference.md#delivery).

## A block appears late, or not at all, under full static caching

A block whose rows check the signed-in state or the region shows nothing at first, or never fills in, while the rest of the page shows at once.

**Cause:** such a block is on the server path, in Statamic's uncached region. Under full static caching the page's file holds only a placeholder, and Statamic's script fills it with a second request once the page loads. If that request fails, or a content security policy blocks Statamic's script, the block stays empty.

**Fix:** check the browser's network panel for the `/!/nocache` request and its answer. If the wait is too long, remove the conditions marked `(uncached)` from the block's variants so it takes the browser path. See [Server path](Reference.md#server-path).

## Fixed

Problems fixed in a release stay here, with the release that fixed them, instead of being deleted.

### Adding the Targeted Content block to an entry fails

With `aether-page-builder` earlier than 0.10.0, choosing the Targeted Content block, or any other block, in a page builder field on an entry fails in the Control Panel.

**Cause:** the page builder's own field could not add a block on an entry: [`UAMS-Web/aether-page-builder#176`](https://github.com/UAMS-Web/aether-page-builder/issues/176). `aether-page-builder` 0.10.0 fixes it, and the add-on accepts 0.2 or later. Inside a saved Targeted Content block, adding a variant, a condition or a block works on any of them, because the add-on's own fieldtypes do not call the endpoint that failed.

**Fix:** update `uams-web/aether-page-builder` to 0.10.0 or later.
