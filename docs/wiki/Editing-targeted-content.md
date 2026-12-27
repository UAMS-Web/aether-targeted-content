How to build a Targeted Content block so every visitor sees what you meant: the order of the rows, the default content, and what is public.

## The first row that matches wins

A visitor sees the first variant row, from the top, whose conditions match. Rows below it are never reached, even when they match too.

- **Put the narrowest row first.** A row for phones during a spring campaign belongs above a row for the spring campaign alone, or phones never reach it.
- **A row with no conditions matches everyone.** Everything below it is never shown, so keep such a row last, or use the default content instead.
- **`all` or `any`.** Under `all` every condition in the row must match; under `any` one is enough.
- **A broken condition does not match.** A condition with a required setting left empty does not match: under `all` its row is skipped, and under `any` the row's other conditions still decide. Two settings may be left empty on purpose. A date range with no start or no end is open on that side, and with neither it matches every visit. A region condition with no subdivisions matches the whole country. A row carrying a condition the site has turned off is left out of the page.
- **A condition you switch off is ignored.** Switching a condition off in its row's menu leaves the row's other conditions to decide; a row whose every condition is switched off matches everyone.
- **Check it with the preview.** The **Preview as a visitor** field at the end of the block takes a date, a device and the other values a visit carries, and shows which row that visit gets and, for each row that does not match, the first condition that fails. It reads the rows as the form holds them, unsaved changes included, and saves nothing.

## Always fill the default content

The default content is what a visitor sees when no row matches, and what the block shows when a row is left out of the page. It is required for that reason. Write it for everyone: a visitor who arrives without a campaign link, on an unrecognized device, outside every date range or before the browser script has run.

## Do not put private content in a variant the browser decides

A block whose rows check only the date, a campaign parameter or the device is decided in the visitor's browser, so the page can be cached whole. **Every one of those rows is in the page source of every visitor**, whichever row they are shown. Anyone can read a row meant for someone else.

- **Never put content in such a row that only some visitors may read**: a member's link, an unannounced offer or anything confidential.
- **A date range is not an embargo.** A row with a date range is in the page before its start and after its end, and the visitor's own clock decides it.
- **A row that checks whether the visitor is signed in, or their region, is sent only to the visitors it matches.** Such a block is rendered on the server for each visit, outside the page cache. A condition marked `(uncached)` in the Control Panel puts the block on that path; see [Delivery](Reference.md#delivery).

## Conditions marked in the Control Panel

- **`(uncached)`:** the block is rendered on the server for each visit. It costs the server work on every page view.
- **`(not shown yet)`:** a row carrying it is left out of the page for now. Use another condition, or leave the row out.
- **No mark:** the browser decides it.

[Conditions](Conditions.md) lists what each condition checks.
