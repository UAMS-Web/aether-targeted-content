<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\TargetedContent\Tags;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Statamic\Facades\User;
use Statamic\Fields\Value;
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
     * A `template` element's content cannot be escaped, so content that renders `</template`
     * would close the row early and turn the rest of it into live markup every visitor sees.
     * Such a row is left out, content and all, as a row without a plan is, and a warning is
     * logged. Case is ignored, as the browser's parser ignores it.
     */
    public function variant(): string
    {
        $plan = $this->params->get('plan');
        if (! \is_string($plan) || $plan === '') {
            return '';
        }

        $content = (string) $this->parse();
        if (stripos($content, '</template') !== false) {
            Log::warning('Targeted Content left out a variant row whose content renders `</template`, which would close the row early.', ['url' => request()->fullUrl()]);

            return '';
        }

        return '<template data-aether-targeted-content-variant="'.htmlspecialchars($plan, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'">'.$content.'</template>';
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
