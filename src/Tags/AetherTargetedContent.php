<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\TargetedContent\Tags;

use Carbon\CarbonImmutable;
use Dom\HTMLDocument;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Statamic\Facades\User;
use Statamic\Fields\Value;
use Statamic\StaticCaching\Replacers\NoCacheReplacer;
use Statamic\Tags\Tags;
use UAMSWeb\Aether\TargetedContent\Conditions\Combinator;
use UAMSWeb\Aether\TargetedContent\Conditions\ConditionEvaluator;
use UAMSWeb\Aether\TargetedContent\Conditions\VisitContext;

/**
 * The Targeted Content block view's helpers: the browser script's address and its rows, and the
 * server path for a block whose conditions need the server.
 */
class AetherTargetedContent extends Tags
{
    /**
     * The address of the script that shows the matching row, published by `php please install`
     * (or `php artisan vendor:publish --tag=aether-targeted-content`).
     */
    public function scriptSrc(): string
    {
        return asset('vendor/aether-targeted-content/frontend/targeted-content.js');
    }

    /**
     * A variant row for the browser: the pair's content, rendered, inside a `template` element
     * carrying the row's plan, given as `plan`.
     *
     * A `template` element's content cannot be escaped, so content that closes the `template`
     * early turns the rest of the row into live markup every visitor sees. Such a row is left
     * out, content and all, as a row without a plan is, and a warning is logged with the row's
     * `label` and the page's path. A balanced `template` inside the content, as Alpine's
     * `x-if` uses, is kept.
     *
     * A row holding an uncached region (`nocache`) is left out too: on a route Statamic's static
     * cache middleware runs on, which is every front-end route whatever the strategy, the region
     * is a placeholder here, filled in after this check, so its content cannot be read.
     */
    public function variant(): string
    {
        $plan = $this->params->get('plan');
        if (! \is_string($plan) || $plan === '') {
            return '';
        }

        $content = (string) $this->parse();
        if (preg_match(NoCacheReplacer::PATTERN, $content) === 1) {
            $this->leaveOut('Targeted Content left out a variant row holding an uncached region, whose content is filled in after the row is checked.');

            return '';
        }

        if (! self::staysInside($content)) {
            $this->leaveOut('Targeted Content left out a variant row whose content would close its `template` early.');

            return '';
        }

        return '<template data-aether-targeted-content-variant="'.htmlspecialchars($plan, ENT_QUOTES, 'UTF-8').'">'.$content.'</template>';
    }

    /**
     * Log that a variant row was left out, with the row's `label` and the page's path.
     *
     * @param  string  $message  Why the row was left out.
     */
    private function leaveOut(string $message): void
    {
        $label = $this->params->get('label');
        Log::warning($message, [
            'row' => \is_string($label) ? $label : null,
            'path' => request()->path(),
        ]);
    }

    /**
     * Whether rendered content stays inside a `template` element around it, as a browser parses it.
     *
     * Content without `</template` cannot close the element, so it is not parsed. Otherwise the
     * content is parsed by the HTML parser inside a `template` followed by a marker whose id is
     * random, so the content cannot forge it, and stays inside when the marker directly follows
     * that `template`. That parser reads `noscript` content as
     * markup, as a browser with scripts off does, while a browser with scripts on reads it as
     * text, which can hide an end tag from the parser here; content with both is refused.
     *
     * @param  string  $content  The row's rendered content.
     */
    private static function staysInside(string $content): bool
    {
        if (stripos($content, '</template') === false) {
            return true;
        }

        if (stripos($content, '<noscript') !== false) {
            return false;
        }

        // Any length of random id keeps content from forging it
        // @pest-mutate-ignore: DecrementInteger, IncrementInteger
        $marker = bin2hex(random_bytes(16));
        $document = HTMLDocument::createFromString('<!DOCTYPE html><html><head></head><body><template>'.$content.'</template><i id="'.$marker.'"></i></body></html>', LIBXML_NOERROR, 'UTF-8');

        return $document->getElementById($marker)?->previousSibling === $document->querySelector('body > template');
    }

    /**
     * Whether any of the block's rows, given as `variants`, needs the server, which puts the
     * whole block on the uncached path.
     */
    public function needsServer(): bool
    {
        foreach ($this->rows() as $row) {
            if (data_get($row, 'needs_server') === true) {
                return true;
            }
        }

        return false;
    }

    /**
     * The first of the block's rows, given as `variants`, that matches this visit, decided on
     * the server: `matched` and, when a row matched, its `row`.
     *
     * Rendered inside the host's uncached region, so it runs on each visit. A row the server
     * path refuses (no `server_plan`) is skipped.
     *
     * @return array{matched: bool, row?: mixed}
     */
    public function pick(): array
    {
        $evaluator = app(ConditionEvaluator::class);
        $context = $this->visit();
        foreach ($this->rows() as $row) {
            $plan = data_get($row, 'server_plan');
            if (! \is_array($plan)) {
                continue;
            }

            $match = $plan['match'] ?? null;
            $combinator = \is_string($match) ? Combinator::tryFrom($match) : null;
            $conditions = $plan['conditions'] ?? null;
            if ($combinator instanceof Combinator && \is_array($conditions) && $evaluator->matches($context, $combinator, self::entries($conditions))) {
                return ['matched' => true, 'row' => $row];
            }
        }

        return ['matched' => false];
    }

    /**
     * A plan's condition entries, each with only its named settings.
     *
     * @param  array<array-key, mixed>  $conditions  The plan's stored entries.
     * @return list<array<string, mixed>>
     */
    private static function entries(array $conditions): array
    {
        $entries = [];
        foreach ($conditions as $entry) {
            if (\is_array($entry)) {
                // A stored entry's keys are all names, so the filter only states that for the type
                // @pest-mutate-ignore: UnwrapArrayFilter
                $entries[] = array_filter($entry, \is_string(...), ARRAY_FILTER_USE_KEY);
            }
        }

        return $entries;
    }

    /**
     * The block's rows, from the `variants` parameter. A field's `Value` iterates its rows itself.
     *
     * @return iterable<mixed>
     */
    private function rows(): iterable
    {
        $variants = $this->params->get('variants');

        return is_iterable($variants) ? $variants : [];
    }

    /**
     * This visit, as the conditions read it.
     *
     * Under full static caching the uncached region is rendered by Statamic's `nocache` request,
     * which the page's script sends with the page's address in its body. The visit's query
     * parameters are then read from that address, trimmed and with an empty value read as absent,
     * as Laravel's default middleware reads a page's own.
     */
    private function visit(): VisitContext
    {
        $request = request();
        $url = $request->routeIs('statamic.nocache') ? $request->input('url') : null;
        if (\is_string($url)) {
            parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
            $request = $request->duplicate(array_map(static function (mixed $value): mixed {
                $trimmed = \is_string($value) ? Str::trim($value) : $value;

                return $trimmed === '' ? null : $trimmed;
            }, $query));
        }

        return VisitContext::fromRequest(
            $request,
            CarbonImmutable::now(),
            User::current(),
            $this->configured('aether-targeted-content.region.country_header'),
            $this->configured('aether-targeted-content.region.subdivision_header'),
        );
    }

    /**
     * A configured header name, or `null` when none is set.
     *
     * @param  string  $key  The configuration key.
     */
    private function configured(string $key): ?string
    {
        $value = config($key);

        return \is_string($value) ? $value : null;
    }
}
