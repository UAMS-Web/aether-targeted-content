<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\TargetedContent\Delivery;

use Illuminate\Support\Facades\Log;
use UAMSWeb\Aether\TargetedContent\Conditions\Condition;
use UAMSWeb\Aether\TargetedContent\Conditions\ConditionRegistry;

/**
 * Logs a variant row left out because it names a condition the registry does not hold.
 *
 * Both delivery paths refuse such a row, so it disappears from the page without a trace. A
 * condition is missing when no class is registered under its handle, as after a site removes
 * one, or when the `aether-targeted-content.conditions.disabled` config list turns it off. Each
 * missing handle is logged once per request (the container holds one instance for each), with
 * the page's path and no visitor data, however many rows or blocks on the page name it.
 */
final class MissingConditions
{
    /**
     * The handles already logged in this request.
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

            // Log it once, naming the handle and the page's path without the query string
            $this->logged[$type] = true;
            Log::warning('Targeted Content left out a variant row naming a condition that is not registered or is turned off.', [
                'condition' => $type,
                'path' => request()->path(),
            ]);
        }
    }
}
