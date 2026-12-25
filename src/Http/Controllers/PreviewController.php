<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\TargetedContent\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use LogicException;
use Statamic\Facades\Fieldset;
use Statamic\Fields\Field;
use UAMSWeb\Aether\TargetedContent\Preview\RowExplainer;
use UAMSWeb\Aether\TargetedContent\Preview\SimulatedVisit;
use UAMSWeb\Aether\TargetedContent\ServiceProvider;

/**
 * Answers the Control Panel preview: which of a block's rows a chosen visit gets, and why.
 *
 * The request carries the block's rows as the editor holds them, unsaved changes included,
 * and the simulated visit. The rows are processed as a save would process them, without their
 * content, and decided against the visit. Nothing is stored: the response is the only place
 * the simulated values go, and none of them is written to the entry, the session or a cookie.
 */
final class PreviewController
{
    /**
     * Explain the rows for the simulated visit.
     *
     * @param  Request  $request  The preview request: `rows` and `visit`.
     * @param  RowExplainer  $explainer  Decides and explains the rows.
     */
    public function __invoke(Request $request, RowExplainer $explainer): JsonResponse
    {
        // Read the rows and the simulated visit
        $request->validate([
            ...SimulatedVisit::rules(),
            'rows' => ['present', 'array'],
            'rows.*' => ['array'],
            'rows.*.type' => ['required', 'string'],
        ]);

        // Process the rows as a save would, leaving out their content, which no condition reads
        $rows = [];
        foreach ($request->array('rows') as $row) {
            if (\is_array($row)) {
                unset($row['content']);
                $rows[] = $row;
            }
        }

        // The add-on registers the fieldset and its variants field, so the guard below only narrows
        // the types for static analysis and no request reaches it
        // @pest-mutate-ignore: RemoveNullSafeOperator
        $field = Fieldset::find('aether-targeted-content::'.ServiceProvider::BLOCK)?->fields()->get('variants');
        // @pest-mutate-ignore: InstanceOfToTrue
        if (! $field instanceof Field) {
            throw new LogicException('The Targeted Content fieldset has no variants field.');
        }

        $field->setValue($rows);
        $processed = $field->process();
        // A field's `process()` returns the field, so the check only narrows its untyped return
        // @pest-mutate-ignore: InstanceOfToTrue
        $stored = $processed instanceof Field ? $processed->value() : null;

        /** @var list<array<array-key, mixed>> $variants The replicator's processed value is a list of rows. */
        $variants = \is_array($stored) ? $stored : [];

        // Explain the stored rows for the visit
        return response()->json($explainer->explain(
            $variants,
            SimulatedVisit::context($request->array('visit')),
        ));
    }
}
