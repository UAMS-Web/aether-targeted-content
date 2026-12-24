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
        // Preload the field as the replicator does
        /** @var array{existing: mixed, new: mixed, defaults: mixed, collapsed: mixed} $meta */
        $meta = parent::preload();

        // Preload a copy with no parent and no saved sets, for which the replicator always includes the new sets
        /** @var Field $field */
        $field = $this->field();
        $detached = clone $field;
        $detached->setParent(null);
        // Clearing the value only spares the copy preloading the saved sets, whose meta is discarded,
        // so no output tells the copy with them from the copy without them.
        // @pest-mutate-ignore: RemoveMethodCall
        $detached->setValue(null);

        // Run the replicator's own preload on the copy, so this one is never re-entered
        /** @var self $copy */
        $copy = $detached->fieldtype();
        /** @var array{new: mixed, defaults: mixed} $unsaved */
        $unsaved = (fn (): mixed => parent::preload())->call($copy);

        return [...$meta, 'new' => $unsaved['new'], 'defaults' => $unsaved['defaults']];
    }
}
