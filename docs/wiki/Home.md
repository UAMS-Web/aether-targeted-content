Aether Targeted Content adds a page builder block that shows different content to a visitor depending on display conditions: the date, a campaign parameter in the address, the visitor's device, the site they came from, whether they are signed in, and, where the site's edge sends it, their region. It is for the developers who install and configure it on a Statamic site, and the editors who build the variants.

A Targeted Content block holds variant rows, checked in order, and default content. Each row carries its own conditions, combined under `all` or `any`, and its own page builder blocks; a visitor sees the first row whose conditions match, or the default content when none does. No condition identifies or tracks a visitor: none writes a cookie, a session value, a cache entry or a log line, and none makes a network call.

**Note:** the add-on stores and validates the block, and decides which row matches a visit, but it does not yet render the matching row to visitors. How a page delivers it is tracked in [`UAMS-Web/aether-targeted-content#7`](https://github.com/UAMS-Web/aether-targeted-content/issues/7).

The [README](https://github.com/UAMS-Web/aether-targeted-content#readme) keeps an overview, the requirements and installation.

## Getting started

- [Installation (README)](https://github.com/UAMS-Web/aether-targeted-content#installation): add the package to a Statamic install and publish its configuration.

## Troubleshooting

- [Troubleshooting](Troubleshooting.md): one entry per symptom, with its cause and fix.

## Reference

- [Reference](Reference.md): the configuration keys, the conditions and their settings, the region headers, and the fields the block stores.

## Project

- [Project](Project.md): where the add-on is developed and how to report a problem.
