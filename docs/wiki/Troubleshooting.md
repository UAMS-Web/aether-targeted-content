One entry per symptom: what the reader sees, its cause, and the fix.

- [Adding the Targeted Content block to an entry fails](#adding-the-targeted-content-block-to-an-entry-fails)
- [The region condition is not offered](#the-region-condition-is-not-offered)
- [A region condition never matches](#a-region-condition-never-matches)
- [A condition no longer matches after a configuration change](#a-condition-no-longer-matches-after-a-configuration-change)
- [A save is refused for a nested Targeted Content block](#a-save-is-refused-for-a-nested-targeted-content-block)
- [Fixed](#fixed)

## Adding the Targeted Content block to an entry fails

Choosing the Targeted Content block, or any other block, in a page builder field on an entry fails in the Control Panel.

**Cause:** the page builder's own field cannot add a block on an entry until [`UAMS-Web/aether-page-builder#176`](https://github.com/UAMS-Web/aether-page-builder/issues/176) is fixed. Inside a saved Targeted Content block, adding a variant, a condition or a block works, because the add-on's own fieldtypes do not call the endpoint that fails.

**Fix:** none in this add-on; it follows the page builder release that fixes `#176`.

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

**Cause:** a row that names an unknown or turned-off condition does not match, so the visitor sees a later row or the default content.

**Fix:** take the handle out of `conditions.disabled` (or set the header again), or edit the variant to drop the condition.

## A save is refused for a nested Targeted Content block

Saving the entry fails with "A Targeted Content block cannot be placed inside another Targeted Content block. Remove it from this content."

**Cause:** a variant's content or the default content holds a Targeted Content block, at any depth.

**Fix:** remove the inner block; put its rows into the outer block's variants instead.

## Fixed

Problems fixed in a release stay here, with the release that fixed them, instead of being deleted.
