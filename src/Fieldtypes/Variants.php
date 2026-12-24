<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\TargetedContent\Fieldtypes;

use Statamic\Fieldtypes\Replicator;
use UAMSWeb\Aether\TargetedContent\Fieldtypes\Concerns\PreloadsNewSets;

/**
 * The variant rows of a Targeted Content block: a replicator whose sets are in the block's fieldset.
 *
 * It is the stock replicator except for its preload. The block sits inside the page
 * builder, whose blueprint config holds no `sets`, so the Control Panel's endpoint for
 * a new set cannot reach this field through it on an entry; preloading the new
 * variant's meta keeps the editor from calling that endpoint.
 */
class Variants extends Replicator
{
    use PreloadsNewSets;

    /**
     * The fieldtype handle the block's fieldset references.
     *
     * @var string
     */
    protected static $handle = 'aether_targeted_content_variants';

    /**
     * The name shown in the blueprint builder's fieldtype list.
     *
     * @var string
     */
    protected static $title = 'Targeted Content Variants';

    /**
     * The Control Panel component: the replicator editor.
     *
     * @var string
     */
    protected $component = 'replicator';

    /**
     * Keep the fieldtype out of the blueprint builder: it belongs to the block's own fieldset.
     *
     * @var bool
     */
    // A property default holds no executable line, so coverage reports it uncovered although
    // tests/Integration/BlockFieldsetTest.php pins the value.
    // @pest-mutate-ignore: FalseToTrue
    protected $selectable = false;
}
