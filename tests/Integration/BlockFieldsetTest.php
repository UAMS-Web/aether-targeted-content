<?php

declare(strict_types=1);

use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Statamic\Facades\Fieldset;
use Statamic\Fields\Blueprint;
use Statamic\Fields\Field;
use Statamic\Fields\Fields;
use Statamic\Fields\Fieldtype;
use Statamic\Fields\Validator;
use UAMSWeb\Aether\PageBuilder\BlockRegistry;
use UAMSWeb\Aether\PageBuilder\Fieldtypes\PageBuilder;
use UAMSWeb\Aether\TargetedContent\Conditions\CampaignParameter;
use UAMSWeb\Aether\TargetedContent\Conditions\Combinator;
use UAMSWeb\Aether\TargetedContent\Conditions\Condition;
use UAMSWeb\Aether\TargetedContent\Conditions\ConditionRegistry;
use UAMSWeb\Aether\TargetedContent\Conditions\DateRange;
use UAMSWeb\Aether\TargetedContent\Conditions\Device;
use UAMSWeb\Aether\TargetedContent\Conditions\Referrer;
use UAMSWeb\Aether\TargetedContent\Conditions\Region;
use UAMSWeb\Aether\TargetedContent\Conditions\SignedIn;
use UAMSWeb\Aether\TargetedContent\Conditions\VisitContext;
use UAMSWeb\Aether\TargetedContent\Fieldtypes\Conditions;
use UAMSWeb\Aether\TargetedContent\Fieldtypes\Preview;
use UAMSWeb\Aether\TargetedContent\Fieldtypes\TargetedBlocks;
use UAMSWeb\Aether\TargetedContent\Fieldtypes\Variants;
use UAMSWeb\Aether\TargetedContent\ServiceProvider;
use UAMSWeb\Aether\TargetedContent\Tests\Fixtures\FixedBrowserCondition;
use UAMSWeb\Aether\TargetedContent\Tests\Fixtures\FixedCondition;

/** The handle of the stand-in for another add-on's block. */
/**
 * The handles of the conditions the add-on registers, in order.
 */
const SHIPPED_CONDITIONS = [DateRange::HANDLE, CampaignParameter::HANDLE, Device::HANDLE, Referrer::HANDLE, SignedIn::HANDLE];

const FIXTURE_BLOCK = 'uamsweb_block_fixture_text';

beforeEach(function (): void {
    // Register the page builder's fieldtype, which a host finds in that add-on's src/Fieldtypes
    PageBuilder::register();

    // Register a second block, as another add-on would, from a read-only fixture fieldset
    Fieldset::addNamespace('targeted-fixtures', __DIR__.'/../Fixtures/fieldsets');
    app(BlockRegistry::class)->registerBlock(FIXTURE_BLOCK, 'targeted-fixtures::fixture_text', ['display' => 'Fixture text', 'group' => 'text']);
});

/**
 * A page's page builder field, as a host's page blueprint holds it.
 */
function pageBuilderFields(): Fields
{
    return new Fields([['handle' => 'page_builder', 'field' => ['type' => 'aether_page_builder']]]);
}

/**
 * The page builder fields filled with a list of blocks, as the Control Panel submits them.
 *
 * @param  array<array-key, mixed>  $blocks  The submitted blocks.
 */
function filledPage(array $blocks): Fields
{
    $filled = pageBuilderFields()->addValues(['page_builder' => $blocks]);
    if (! $filled instanceof Fields) {
        throw new LogicException('Fields::addValues() did not return fields.');
    }

    return $filled;
}

/**
 * The validation messages for a page holding these blocks, flattened; empty when it passes.
 *
 * @param  array<array-key, mixed>  $blocks  The submitted blocks.
 * @return array<string, list<string>> Messages by attribute.
 */
function pageErrors(array $blocks): array
{
    try {
        $validator = new Validator;
        $validator->fields(filledPage($blocks));
        $validator->validate();
    } catch (ValidationException $validationException) {
        /** @var array<string, list<string>> */
        return $validationException->errors();
    }

    return [];
}

/**
 * A stand-in block with a heading.
 *
 * @return array<string, mixed>
 */
function fixtureBlock(string $id, string $heading): array
{
    return ['_id' => $id, 'type' => FIXTURE_BLOCK, 'enabled' => true, 'heading' => $heading];
}

/**
 * A Targeted Content block with two variants and default content, as the Control Panel submits it.
 *
 * @param  array<array-key, mixed>  $overrides  Keys to replace on the block.
 * @return array<array-key, mixed>
 */
function targetedBlock(array $overrides = []): array
{
    return [
        '_id' => 'block-1',
        'type' => ServiceProvider::BLOCK,
        'enabled' => true,
        'variants' => [
            [
                '_id' => 'variant-1',
                'type' => 'variant',
                'enabled' => true,
                'label' => 'Spring campaign',
                'match' => 'all',
                'conditions' => [
                    ['_id' => 'condition-1', 'type' => CampaignParameter::HANDLE, 'enabled' => true, 'parameter' => 'utm_campaign', 'value' => 'spring'],
                ],
                'content' => [fixtureBlock('content-1', 'Spring is here')],
            ],
            [
                '_id' => 'variant-2',
                'type' => 'variant',
                'enabled' => true,
                'label' => 'Partner visitors',
                'match' => 'any',
                'conditions' => [
                    ['_id' => 'condition-2', 'type' => CampaignParameter::HANDLE, 'enabled' => true, 'parameter' => 'utm_source', 'value' => 'partner'],
                    ['_id' => 'condition-3', 'type' => CampaignParameter::HANDLE, 'enabled' => true, 'parameter' => 'ref', 'value' => 'partner'],
                ],
                'content' => [fixtureBlock('content-2', 'Welcome, partners'), fixtureBlock('content-3', 'More for partners')],
            ],
        ],
        'default_content' => [fixtureBlock('content-4', 'Welcome')],
        ...$overrides,
    ];
}

/** The message the nesting rule gives. */
const NESTED_MESSAGE = 'A Targeted Content block cannot be placed inside another Targeted Content block. Remove it from this content.';

/**
 * A value at a dotted path, or null when it is absent.
 *
 * @param  mixed  $value  The value to read.
 * @param  string  $path  The dotted path.
 */
function dig(mixed $value, string $path): mixed
{
    return data_get($value, $path);
}

/**
 * The array at a dotted path, failing the test when it is not one.
 *
 * @param  mixed  $value  The value to read.
 * @param  string  $path  The dotted path, or '' for the value itself.
 * @return array<array-key, mixed>
 */
function arrayAt(mixed $value, string $path = ''): array
{
    $found = $path === '' ? $value : data_get($value, $path);
    if (! is_array($found)) {
        throw new LogicException("Expected an array at '{$path}'.");
    }

    return $found;
}

/**
 * One key of each row of a list.
 *
 * @param  array<array-key, mixed>  $rows  The rows.
 * @param  string  $key  The key to read.
 * @return list<mixed>
 */
function pluck(array $rows, string $key): array
{
    return array_values(array_map(fn (mixed $row): mixed => is_array($row) ? ($row[$key] ?? null) : null, $rows));
}

/**
 * The fieldtype of a field with this config.
 *
 * @param  string  $type  The fieldtype handle.
 * @param  array<string, mixed>  $config  The field's own config.
 */
function fieldtypeOf(string $type, array $config = []): Fieldtype
{
    $fieldtype = new Field('field', ['type' => $type, ...$config])->fieldtype();
    if (! $fieldtype instanceof Fieldtype) {
        throw new LogicException("Field::fieldtype() did not return a fieldtype for '{$type}'.");
    }

    return $fieldtype;
}

/**
 * The values of fields after one of their passes, by handle.
 *
 * @param  mixed  $passed  What `Fields::process()` or `Fields::preProcess()` returned.
 * @return array<array-key, mixed>
 */
function valuesOf(mixed $passed): array
{
    if (! $passed instanceof Fields) {
        throw new LogicException('A Fields pass did not return fields.');
    }

    $values = $passed->values();
    if (! $values instanceof Collection) {
        throw new LogicException('Fields::values() did not return a collection.');
    }

    return $values->all();
}

/**
 * The config of a field of a fieldtype, as the fieldtype answers it.
 *
 * @param  string  $type  The fieldtype handle.
 * @param  array<string, mixed>  $config  The field's own config.
 * @return array<array-key, mixed>
 */
function fieldtypeConfig(string $type, array $config = []): array
{
    return arrayAt(fieldtypeOf($type, $config)->config());
}

/**
 * The block's fieldset config, as a list of fields.
 *
 * @return array<array-key, mixed>
 */
function blockFieldsetFields(): array
{
    return arrayAt(Fieldset::find('aether-targeted-content::'.ServiceProvider::BLOCK)?->contents(), 'fields');
}

/**
 * The block's fieldset field config of one handle.
 *
 * @return array<array-key, mixed>
 */
function blockField(string $handle): array
{
    foreach (blockFieldsetFields() as $field) {
        if (dig($field, 'handle') === $handle) {
            return arrayAt($field, 'field');
        }
    }

    throw new LogicException("No field '{$handle}' in the block's fieldset.");
}

/**
 * The fields of the `variant` set, as a list.
 *
 * @return array<array-key, mixed>
 */
function variantFields(): array
{
    return arrayAt(blockField('variants'), 'sets.variants.sets.variant.fields');
}

it("keeps its stored handles: variants and default content, and a variant's label, match, conditions and content", function (): void {
    expect(pluck(blockFieldsetFields(), 'handle'))->toBe(['variants', 'default_content', 'preview'])
        ->and(dig(blockField('preview'), 'type'))->toBe('aether_targeted_content_preview')
        ->and(dig(blockField('variants'), 'type'))->toBe('aether_targeted_content_variants')
        ->and(dig(blockField('default_content'), 'type'))->toBe('aether_targeted_content_blocks')
        ->and(array_keys(arrayAt(blockField('variants'), 'sets.variants.sets')))->toBe(['variant'])
        ->and(pluck(variantFields(), 'handle'))->toBe(['label', 'match', 'conditions', 'content'])
        ->and(array_map(fn (mixed $field): mixed => dig($field, 'field.type'), variantFields()))
        ->toBe(['text', 'button_group', 'aether_targeted_content_conditions', 'aether_targeted_content_blocks']);
});

it("offers the combinator's values as the match choices, defaulting to all", function (): void {
    $match = arrayAt(variantFields(), '1.field');

    expect(dig(variantFields(), '1.handle'))->toBe('match')
        ->and(array_keys(arrayAt($match, 'options')))->toBe(array_map(fn (Combinator $case): string => $case->value, Combinator::cases()))
        ->and($match['default'] ?? null)->toBe(Combinator::All->value);
});

it('tells editors that variants are checked top to bottom and the first match wins', function (): void {
    expect(dig(blockField('variants'), 'instructions'))->toContain('top to bottom')->toContain('first row whose conditions match');
});

it('offers inside a variant the blocks a page offers, without the Targeted Content block', function (): void {
    $page = arrayAt(fieldtypeConfig('aether_page_builder'), 'sets');
    $nested = arrayAt(fieldtypeConfig('aether_targeted_content_blocks'), 'sets');

    $expected = $page;
    unset($expected['interactive']);

    expect(arrayAt($page, 'interactive.sets'))->toHaveKey(ServiceProvider::BLOCK)
        ->and(arrayAt($page, 'text.sets'))->toHaveKey(FIXTURE_BLOCK)
        ->and($nested)->toBe($expected);
});

it('leaves a group the block shared with another block in place', function (): void {
    app(BlockRegistry::class)->registerBlock('uamsweb_block_fixture_interactive', 'targeted-fixtures::fixture_text', ['display' => 'Fixture interactive']);

    expect(array_keys(arrayAt(fieldtypeConfig('aether_targeted_content_blocks'), 'sets.interactive.sets')))->toBe(['uamsweb_block_fixture_interactive']);
});

it('removes only the block from grouped sets and keeps anything that is not a set group', function (mixed $groups, mixed $expected): void {
    expect(TargetedBlocks::withoutTargetedContent($groups))->toBe($expected);
})->with([
    'not an array' => [null, []],
    'a group emptied' => [['interactive' => ['display' => 'Interactive', 'sets' => [ServiceProvider::BLOCK => []]]], []],
    'a group kept' => [['text' => ['sets' => ['a' => []]]], ['text' => ['sets' => ['a' => []]]]],
    'a group with no sets list' => [['loose' => ['display' => 'Loose']], ['loose' => ['display' => 'Loose']]],
    'a value that is not a group' => [['odd' => 'x'], ['odd' => 'x']],
    'a loose value before a set group' => [['odd' => 'x', 'text' => ['sets' => [ServiceProvider::BLOCK => [], 'a' => []]]], ['odd' => 'x', 'text' => ['sets' => ['a' => []]]]],
]);

it("answers the page builder's config for a fieldtype with no field", function (): void {
    expect((new TargetedBlocks)->config('sets', 'fallback'))->toBe('fallback')
        ->and((new TargetedBlocks)->config())->toBeNull();
});

it('answers one config key, and the fallback for a key it lacks', function (): void {
    $fieldtype = fieldtypeOf('aether_targeted_content_blocks', ['button_label' => 'Add block']);

    expect($fieldtype->config('button_label'))->toBe('Add block')
        ->and($fieldtype->config('absent', 'fallback'))->toBe('fallback')
        ->and(fieldtypeConfig('aether_targeted_content_blocks'))->toHaveKey('sets');
});

it("offers one condition set per enabled condition, with each condition's fields and rules", function (): void {
    $sets = arrayAt(fieldtypeConfig('aether_targeted_content_conditions'), 'sets');
    $dateRange = new DateRange;

    expect(array_keys($sets))->toBe(['conditions'])
        ->and(array_keys(arrayAt($sets, 'conditions.sets')))->toBe(SHIPPED_CONDITIONS)
        ->and(dig($sets, 'conditions.display'))->toBe('Conditions')
        ->and(dig($sets, 'conditions.sets.'.DateRange::HANDLE.'.display'))->toBe('Date range')
        ->and(dig($sets, 'conditions.sets.'.DateRange::HANDLE.'.fields'))->toBe([
            ['handle' => 'start', 'field' => [...$dateRange->fields()['start'], 'validate' => $dateRange->rules()['start']]],
            ['handle' => 'end', 'field' => [...$dateRange->fields()['end'], 'validate' => $dateRange->rules()['end']]],
        ]);
});

it('names the path each condition puts the block on, in its set', function (): void {
    $sets = arrayAt(fieldtypeConfig('aether_targeted_content_conditions'), 'sets.conditions.sets');
    $browser = "Decided in the visitor's browser, where the page stays cached and every row the browser can decide is in its source, unless another condition in the block is marked (uncached).";
    $server = 'Needs the server: the whole block is rendered for each visit, outside the page cache, and only the matching row is sent.';
    $refused = 'Not delivered yet: a row with this condition is left out of the page, content and all.';

    // Expect the browser conditions unmarked, the server ones marked uncached, and referrer not shown
    expect(array_map(static fn (mixed $set): array => [data_get($set, 'display'), data_get($set, 'instructions')], $sets))->toBe([
        DateRange::HANDLE => ['Date range', $browser],
        CampaignParameter::HANDLE => ['Campaign parameter', $browser],
        Device::HANDLE => ['Device', $browser],
        Referrer::HANDLE => ['Referrer (not shown yet)', $refused],
        SignedIn::HANDLE => ['Signed-in state (uncached)', $server],
    ]);
});

it('tells the editor in the conditions field what an uncached condition costs', function (): void {
    // Read the conditions field of the block's variant set
    $fieldset = Fieldset::find('aether-targeted-content::uamsweb_block_targeted_content');
    $variantFields = collect(arrayAt($fieldset?->contents(), 'fields.0.field.sets.variants.sets.variant.fields'));
    $conditions = $variantFields->firstWhere('handle', 'conditions');

    // Expect instructions naming both marks and the uncached path's cost
    expect(data_get($conditions, 'field.instructions'))
        ->toBeString()
        ->toContain('(uncached)')
        ->toContain('(not shown yet)')
        ->toContain('every page view');
});

it('marks a site condition by its path: uncached when it needs the server, and not shown when the browser has no code for it', function (): void {
    // Register a site's own browser condition the script does not decide, and one that needs the server
    $registry = new ConditionRegistry;
    $registry->register(new FixedBrowserCondition('weekday'));
    $registry->register(new FixedBrowserCondition('membership', cacheSafe: false));

    // And, in a registry without the shipped conditions, one under a browser handle the script cannot read
    $registry->register(new FixedCondition('device'));

    $sets = Conditions::sets($registry);

    // Expect the first and the last not shown, and the second uncached
    expect(dig($sets, 'conditions.sets.weekday.display'))->toEndWith(' (not shown yet)')
        ->and(dig($sets, 'conditions.sets.membership.display'))->toEndWith(' (uncached)')
        ->and(dig($sets, 'conditions.sets.device.display'))->toEndWith(' (not shown yet)');
});

it('leaves a disabled condition out of the condition sets, and offers no group when none is enabled', function (): void {
    config()->set('aether-targeted-content.conditions.disabled', [DateRange::HANDLE]);
    $one = arrayAt(fieldtypeConfig('aether_targeted_content_conditions'), 'sets.conditions.sets');

    config()->set('aether-targeted-content.conditions.disabled', SHIPPED_CONDITIONS);
    $none = dig(fieldtypeConfig('aether_targeted_content_conditions'), 'sets');

    expect(array_keys($one))->toBe(array_values(array_diff(SHIPPED_CONDITIONS, [DateRange::HANDLE])))
        ->and($none)->toBe([]);
});

it("keeps a condition field's own validate list ahead of the condition's rules", function (): void {
    $registry = new ConditionRegistry;
    $registry->register(new class implements Condition
    {
        public function handle(): string
        {
            return 'fielded';
        }

        public function label(): string
        {
            return 'Fielded';
        }

        public function fields(): array
        {
            return [
                'listed' => ['type' => 'text', 'validate' => ['required']],
                'single' => ['type' => 'text', 'validate' => 'required'],
                'bare' => ['type' => 'text'],
            ];
        }

        public function rules(): array
        {
            return ['listed' => ['string', 'max:20'], 'single' => ['string']];
        }

        public function cacheSafe(): bool
        {
            return true;
        }

        public function matches(VisitContext $context, array $settings): bool
        {
            return true;
        }
    });

    expect(dig(Conditions::sets($registry), 'conditions.sets.fielded.fields'))->toBe([
        ['handle' => 'listed', 'field' => ['type' => 'text', 'validate' => ['required', 'string', 'max:20']]],
        ['handle' => 'single', 'field' => ['type' => 'text', 'validate' => ['required', 'string']]],
        ['handle' => 'bare', 'field' => ['type' => 'text', 'validate' => []]],
    ]);
});

it("answers one condition config key, and the replicator's config for a fieldtype with no field", function (): void {
    $fieldtype = fieldtypeOf('aether_targeted_content_conditions', ['button_label' => 'Add condition']);

    expect($fieldtype->config('button_label'))->toBe('Add condition')
        ->and($fieldtype->config('absent', 'fallback'))->toBe('fallback')
        ->and(fieldtypeConfig('aether_targeted_content_conditions'))->toHaveKey('sets')
        ->and((new Conditions)->config('sets', 'fallback'))->toBe('fallback')
        ->and((new Conditions)->config())->toBeNull();
});

it('keeps its fieldtypes out of the blueprint builder', function (): void {
    expect((new Conditions)->selectable())->toBeFalse()
        ->and((new TargetedBlocks)->selectable())->toBeFalse()
        ->and((new Variants)->selectable())->toBeFalse()
        ->and((new Preview)->selectable())->toBeFalse();
});

it('saves nothing for the preview, whatever the form holds for it, and gives a template nothing', function (mixed $held): void {
    // Save a block whose preview field holds a chosen visit
    $stored = arrayAt(valuesOf(filledPage([targetedBlock(['preview' => $held])])->process()), 'page_builder');

    // Expect the block saved without a preview key, and the field's own passes to give nothing
    expect(array_key_exists('preview', arrayAt($stored, '0')))->toBeFalse()
        ->and(array_keys(arrayAt($stored, '0')))->toBe(['id', 'type', 'enabled', 'variants', 'default_content'])
        ->and(fieldtypeOf('aether_targeted_content_preview')->process($held))->toBeNull()
        ->and(fieldtypeOf('aether_targeted_content_preview')->preProcess($held))->toBeNull()
        ->and(fieldtypeOf('aether_targeted_content_preview')->augment($held))->toBeNull();
})->with([
    'a chosen visit' => [['at' => '2027-03-01T09:00', 'device' => 'phone', 'signed_in' => true, 'roles' => ['editor']]],
    'text' => ['2027-03-01'],
    'nothing' => [null],
]);

it('validates, saves and reloads a block with several variants, each with its own conditions and content', function (): void {
    expect(pageErrors([targetedBlock()]))->toBe([]);

    // Save: process the submitted value into what the entry stores
    $stored = arrayAt(valuesOf(filledPage([targetedBlock()])->process()), 'page_builder');

    // Reload: preprocess the stored value for the Control Panel, then save it again
    $reloaded = pageBuilderFields()->addValues(['page_builder' => $stored]);
    $reloaded = $reloaded instanceof Fields ? arrayAt(valuesOf($reloaded->preProcess()), 'page_builder') : [];

    $saved = arrayAt(valuesOf(filledPage($reloaded)->process()), 'page_builder');

    $variants = arrayAt($stored, '0.variants');
    expect(dig($stored, '0.type'))->toBe(ServiceProvider::BLOCK)
        ->and(pluck($variants, 'label'))->toBe(['Spring campaign', 'Partner visitors'])
        ->and(pluck($variants, 'match'))->toBe(['all', 'any'])
        ->and(pluck($variants, 'id'))->toBe(['variant-1', 'variant-2'])
        ->and(array_map(fn (mixed $variant): array => array_column(arrayAt($variant, 'conditions'), 'value', 'parameter'), $variants))
        ->toBe([['utm_campaign' => 'spring'], ['utm_source' => 'partner', 'ref' => 'partner']])
        ->and(array_map(fn (mixed $variant): array => pluck(arrayAt($variant, 'content'), 'heading'), $variants))
        ->toBe([['Spring is here'], ['Welcome, partners', 'More for partners']])
        ->and(pluck(arrayAt($stored, '0.default_content'), 'heading'))->toBe(['Welcome'])
        ->and($saved)->toBe($stored);
});

it("refuses a Targeted Content block inside a variant's content, and names that field", function (): void {
    $errors = pageErrors([targetedBlock(['variants' => [[
        '_id' => 'variant-1', 'type' => 'variant', 'enabled' => true, 'label' => 'Nested', 'match' => 'all', 'conditions' => [],
        'content' => [targetedBlock(['_id' => 'inner'])],
    ]]])]);

    expect($errors['page_builder.0.variants.0.content'] ?? [])->toContain(NESTED_MESSAGE);
});

it('refuses a Targeted Content block inside the default content, after another block, and names that field', function (): void {
    $errors = pageErrors([targetedBlock(['default_content' => [fixtureBlock('content-9', 'Welcome'), targetedBlock(['_id' => 'inner'])]])]);

    expect($errors['page_builder.0.default_content'] ?? [])->toContain(NESTED_MESSAGE);
});

it('requires default content, and refuses an empty list', function (mixed $defaultContent): void {
    expect(pageErrors([targetedBlock(['default_content' => $defaultContent])]))->toHaveKey('page_builder.0.default_content');
})->with([
    'missing' => [null],
    'empty' => [[]],
]);

it('requires a variant label and a match of all or any', function (string $key, mixed $value, string $attribute): void {
    $block = targetedBlock();
    $variants = arrayAt($block, 'variants');
    $variants[0] = [...arrayAt($variants, '0'), $key => $value];
    $block['variants'] = $variants;

    expect(pageErrors([$block]))->toHaveKey($attribute);
})->with([
    'no label' => ['label', null, 'page_builder.0.variants.0.label'],
    'an unknown match' => ['match', 'most', 'page_builder.0.variants.0.match'],
]);

it("applies a condition's own rules inside a variant", function (): void {
    $block = targetedBlock();
    $variants = arrayAt($block, 'variants');
    $variants[0] = [...arrayAt($variants, '0'), 'conditions' => [['_id' => 'condition-9', 'type' => CampaignParameter::HANDLE, 'enabled' => true, 'parameter' => '', 'value' => 'spring']]];
    $block['variants'] = $variants;

    expect(pageErrors([$block]))->toHaveKey('page_builder.0.variants.0.conditions.0.parameter');
});

it('refuses a date range whose end is before its start inside a variant', function (): void {
    $block = targetedBlock();
    $variants = arrayAt($block, 'variants');
    $variants[0] = [...arrayAt($variants, '0'), 'conditions' => [[
        '_id' => 'condition-9', 'type' => DateRange::HANDLE, 'enabled' => true,
        'start' => '2026-03-10T15:00:00.000Z', 'end' => '2026-03-09T15:00:00.000Z',
    ]]];
    $block['variants'] = $variants;

    $passing = targetedBlock();
    $passingVariants = arrayAt($passing, 'variants');
    $passingVariants[0] = [...arrayAt($passingVariants, '0'), 'conditions' => [[
        '_id' => 'condition-9', 'type' => DateRange::HANDLE, 'enabled' => true,
        'start' => '2026-03-09T15:00:00.000Z', 'end' => '2026-03-10T15:00:00.000Z',
    ]]];
    $passing['variants'] = $passingVariants;

    expect(pageErrors([$block]))->toHaveKey('page_builder.0.variants.0.conditions.0.end')
        ->and(pageErrors([$passing]))->toBe([]);
});

it('refuses default content whose blocks are all turned off', function (): void {
    $block = targetedBlock(['default_content' => [[...fixtureBlock('content-9', 'Welcome'), 'enabled' => false]]]);

    expect(pageErrors([$block]))->toHaveKey('page_builder.0.default_content');
});

/**
 * A blueprint with a fully qualified handle, `collections.pages.page`, as an entry's has.
 */
function savedBlueprint(): Blueprint
{
    $blueprint = Statamic\Facades\Blueprint::make('page');
    $blueprint->setNamespace('collections.pages');

    return $blueprint;
}

/**
 * A parent whose blueprint has a fully qualified handle, as an entry's does.
 */
function savedParent(): object
{
    return new class
    {
        public function blueprint(): Blueprint
        {
            return savedBlueprint();
        }
    };
}

/**
 * The meta a fieldtype preloads for a field on a saved parent.
 *
 * @param  string  $type  The fieldtype handle.
 * @param  array<string, mixed>  $config  The field's own config.
 * @return array<array-key, mixed>
 */
function savedPreload(string $type, array $config = []): array
{
    $field = new Field('field', ['type' => $type, ...$config]);
    $field->setParent(savedParent());

    $fieldtype = $field->fieldtype();
    if (! $fieldtype instanceof Fieldtype) {
        throw new LogicException("Field::fieldtype() did not return a fieldtype for '{$type}'.");
    }

    return arrayAt($fieldtype->preload());
}

it('preloads each new set on a saved parent, where the stock replicator leaves them out', function (): void {
    $variantSets = dig(blockField('variants'), 'sets');

    expect(savedBlueprint()->fullyQualifiedHandle())->toBe('collections.pages.page')
        ->and(dig(savedPreload('replicator', ['sets' => $variantSets]), 'new'))->toBeNull()
        ->and(array_keys(arrayAt(savedPreload('aether_targeted_content_variants', ['sets' => $variantSets]), 'new')))->toBe(['variant'])
        ->and(array_keys(arrayAt(savedPreload('aether_targeted_content_conditions'), 'new')))->toBe(SHIPPED_CONDITIONS)
        ->and(array_keys(arrayAt(savedPreload('aether_targeted_content_conditions'), 'defaults')))->toBe(SHIPPED_CONDITIONS)
        ->and(array_keys(arrayAt(savedPreload('aether_targeted_content_blocks'), 'new')))->toBe([FIXTURE_BLOCK])
        ->and(array_keys(savedPreload('aether_targeted_content_conditions')))->toBe(['existing', 'new', 'defaults', 'collapsed']);
});

it('keeps the replicator preload as it is on a parent with no saved blueprint', function (): void {
    $field = new Field('field', ['type' => 'aether_targeted_content_conditions']);
    $fieldtype = $field->fieldtype();
    $meta = $fieldtype instanceof Fieldtype ? arrayAt($fieldtype->preload()) : [];

    expect(array_keys(arrayAt($meta, 'new')))->toBe(SHIPPED_CONDITIONS)
        ->and(array_keys($meta))->toBe(['existing', 'new', 'defaults', 'collapsed']);
});

/**
 * A Targeted Content block whose first variant carries these conditions.
 *
 * @param  list<array<string, mixed>>  $conditions  The variant's condition sets.
 * @return array<array-key, mixed>
 */
function blockWithConditions(array $conditions): array
{
    $block = targetedBlock();
    $variants = arrayAt($block, 'variants');
    $variants[0] = [...arrayAt($variants, '0'), 'conditions' => $conditions];

    return [...$block, 'variants' => $variants];
}

it('validates, saves and reloads the device, referrer and signed-in conditions inside a variant', function (): void {
    $block = blockWithConditions([
        ['_id' => 'condition-1', 'type' => Device::HANDLE, 'enabled' => true, 'devices' => ['phone', 'tablet']],
        ['_id' => 'condition-2', 'type' => Referrer::HANDLE, 'enabled' => true, 'hosts' => ['google.com', 'partner.example.org'], 'match' => 'domain'],
        ['_id' => 'condition-3', 'type' => SignedIn::HANDLE, 'enabled' => true, 'state' => 'roles', 'roles' => ['editor']],
    ]);

    $stored = arrayAt(valuesOf(filledPage([$block])->process()), 'page_builder');
    $reloaded = pageBuilderFields()->addValues(['page_builder' => $stored]);
    $reloaded = $reloaded instanceof Fields ? arrayAt(valuesOf($reloaded->preProcess()), 'page_builder') : [];

    $conditions = arrayAt($stored, '0.variants.0.conditions');
    expect(pageErrors([$block]))->toBe([])
        ->and(pluck($conditions, 'type'))->toBe(['device', 'referrer', 'signed_in'])
        ->and(dig($conditions, '0.devices'))->toBe(['phone', 'tablet'])
        ->and(dig($conditions, '1.hosts'))->toBe(['google.com', 'partner.example.org'])
        ->and(dig($conditions, '1.match'))->toBe('domain')
        ->and(dig($conditions, '2.state'))->toBe('roles')
        ->and(dig($conditions, '2.roles'))->toBe(['editor'])
        ->and(arrayAt(valuesOf(filledPage($reloaded)->process()), 'page_builder'))->toBe($stored);
});

it("applies the new conditions' rules inside a variant", function (array $condition, string $field): void {
    $passing = ['devices' => ['phone'], 'hosts' => ['google.com'], 'match' => 'domain', 'state' => 'signed_out'];

    expect(pageErrors([blockWithConditions([['_id' => 'condition-9', 'enabled' => true, ...stringKeyed($condition)]])]))
        ->toHaveKey('page_builder.0.variants.0.conditions.0.'.$field)
        ->and(pageErrors([blockWithConditions([['_id' => 'condition-9', 'enabled' => true, ...stringKeyed($condition), ...array_intersect_key($passing, [$field => true])]])]))
        ->toBe([]);
})->with([
    'a device with none chosen' => [['type' => 'device', 'devices' => []], 'devices'],
    'a referrer with no hosts' => [['type' => 'referrer', 'hosts' => [], 'match' => 'domain'], 'hosts'],
    'a referrer with an unknown match' => [['type' => 'referrer', 'hosts' => ['google.com'], 'match' => 'suffix'], 'match'],
    'a signed-in state with an unknown value' => [['type' => 'signed_in', 'state' => 'admin'], 'state'],
]);

it('requires roles inside a variant only when the signed-in state is a role', function (): void {
    $roles = blockWithConditions([['_id' => 'condition-9', 'type' => SignedIn::HANDLE, 'enabled' => true, 'state' => 'roles', 'roles' => []]]);
    $signedIn = blockWithConditions([['_id' => 'condition-9', 'type' => SignedIn::HANDLE, 'enabled' => true, 'state' => 'signed_in', 'roles' => []]]);

    expect(pageErrors([$roles]))->toHaveKey('page_builder.0.variants.0.conditions.0.roles')
        ->and(pageErrors([$signedIn]))->toBe([]);
});

it('validates, saves and reloads the region condition inside a variant once it is registered', function (): void {
    app(ConditionRegistry::class)->register(new Region);
    $block = blockWithConditions([
        ['_id' => 'condition-1', 'type' => Region::HANDLE, 'enabled' => true, 'countries' => ['USA', 'CAN'], 'subdivisions' => ['US-AR']],
    ]);

    $stored = arrayAt(valuesOf(filledPage([$block])->process()), 'page_builder');
    $reloaded = pageBuilderFields()->addValues(['page_builder' => $stored]);
    $reloaded = $reloaded instanceof Fields ? arrayAt(valuesOf($reloaded->preProcess()), 'page_builder') : [];

    expect(pageErrors([$block]))->toBe([])
        ->and(dig($stored, '0.variants.0.conditions.0.countries'))->toBe(['USA', 'CAN'])
        ->and(dig($stored, '0.variants.0.conditions.0.subdivisions'))->toBe(['US-AR'])
        ->and(arrayAt(valuesOf(filledPage($reloaded)->process()), 'page_builder'))->toBe($stored)
        ->and(pageErrors([blockWithConditions([['_id' => 'condition-1', 'type' => Region::HANDLE, 'enabled' => true, 'countries' => []]])]))
        ->toHaveKey('page_builder.0.variants.0.conditions.0.countries');
});
