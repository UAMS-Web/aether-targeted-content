<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\TargetedContent\Fieldtypes\Concerns;

use Statamic\Fields\Field;

/**
 * Makes a replicator whose sets come from `config()` preload the meta of a new set on every parent.
 *
 * On a parent whose blueprint has a fully qualified handle (an entry), Statamic's
 * replicator leaves `new` and `defaults` out of its preload, and the editor asks
 * `fieldtypes/replicator/set` for them when a set is added. That endpoint reads the
 * `sets` stored in the blueprint, and a fieldtype that builds its sets in `config()`
 * stores none, so adding a set fails there with a server error. Preloading them here
 * means the editor never calls the endpoint. The same defect in the page builder's own
 * fieldtypes is `UAMS-Web/aether-page-builder#176`.
 */
trait PreloadsNewSets
{
    /**
     * The replicator's preload, with `new` and `defaults` filled whatever the parent.
     *
     * Statamic calls a fieldtype's preload only for a field, so the field is always set.
     *
     * @return array{existing: mixed, new: mixed, defaults: mixed, collapsed: mixed} The meta the Control Panel reads.
     */
    #[\Override]
    public function preload(): array
    {
        // Keep the replicator's meta as it is when it already holds the new sets
        /** @var array{existing: mixed, new: mixed, defaults: mixed, collapsed: mixed} $meta */
        $meta = parent::preload();
        if ($meta['new'] !== null) {
            return $meta;
        }

        // Preload a copy of the field with no parent, for which the replicator always includes them
        /** @var Field $field */
        $field = $this->field();
        $detached = clone $field;
        $detached->setParent(null);

        /** @var self $copy */
        $copy = $detached->fieldtype();
        $unsaved = $copy->preload();

        return [...$meta, 'new' => $unsaved['new'], 'defaults' => $unsaved['defaults']];
    }
}
