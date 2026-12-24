<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\TargetedContent\Delivery;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use UAMSWeb\Aether\TargetedContent\Conditions\Condition;
use UAMSWeb\Aether\TargetedContent\Conditions\ConditionRegistry;

/**
 * Logs a variant row left out because it names a condition the registry does not hold.
 *
 * Both delivery paths refuse such a row, so it disappears from the page without a trace. A
 * condition is missing when no class is registered under its handle, as after a site removes
 * one, or when the `aether-targeted-content.conditions.disabled` config list turns it off.
 *
 * Each missing handle is logged at most once an hour, with the page's path and no visitor data.
 * A block on the server path is rendered again for every visit, in Statamic's uncached region,
 * so the hour is held in the application's cache, and an instance (one per request) also
 * remembers the handles it has seen so a page with many rows reads the cache once for each.
 */
final class MissingConditions
{
    /**
     * How long, in seconds, a logged handle stays quiet.
     */
    public const int QUIET_SECONDS = 3600;

    /**
     * The handles already seen in this request.
     *
     * @var array<string, true>
     */
    private array $logged = [];

    /**
     * Read conditions from a registry.
     *
     * @param  ConditionRegistry  $registry  The registry the conditions are looked up in.
     */
    public function __construct(private readonly ConditionRegistry $registry) {}

    /**
     * Log each condition the row names, left on, that the registry does not hold.
     *
     * @param  array<array-key, mixed>  $variant  The row as stored: `match` and `conditions`.
     */
    public function report(array $variant): void
    {
        $conditions = $variant['conditions'] ?? [];
        if (! \is_array($conditions)) {
            return;
        }

        foreach ($conditions as $entry) {
            // Only an entry the editor left on, naming a handle, can be missing
            if (! \is_array($entry) || ($entry['enabled'] ?? true) === false) {
                continue;
            }

            $type = $entry['type'] ?? null;
            if (! \is_string($type) || $this->registry->find($type) instanceof Condition || isset($this->logged[$type])) {
                continue;
            }

            // Log it unless it was logged within the hour, naming the handle and the page's path
            // `isset()` reads any value but null as set, so the value stored is not observable
            // @pest-mutate-ignore: TrueToFalse
            $this->logged[$type] = true;
            if (Cache::add('aether-targeted-content.missing-condition.'.sha1($type), true, self::QUIET_SECONDS)) {
                Log::warning('Targeted Content left out a variant row naming a condition that is not registered or is turned off.', [
                    'condition' => $type,
                    'path' => self::pagePath(),
                ]);
            }
        }
    }

    /**
     * The page's path, without its query string, as Laravel's `Request::path()` gives it.
     *
     * Under full static caching a server-path block is rendered by Statamic's `nocache` request,
     * which carries the page's address in its body, so the path is read from that address.
     */
    private static function pagePath(): string
    {
        $request = request();
        $url = $request->routeIs('statamic.nocache') ? $request->input('url') : null;
        if (! \is_string($url)) {
            return $request->path();
        }

        $path = parse_url($url, PHP_URL_PATH);
        $path = \is_string($path) ? trim($path, '/') : '';

        return $path === '' ? '/' : $path;
    }
}
