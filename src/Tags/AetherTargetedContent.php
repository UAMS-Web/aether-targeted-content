<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\TargetedContent\Tags;

use Statamic\Tags\Tags;

/**
 * Gives the Targeted Content block's view the address of the browser script it loads.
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
}
