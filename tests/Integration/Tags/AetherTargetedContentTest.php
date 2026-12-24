<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Statamic\Facades\Antlers;
use Statamic\Fields\Value;
use Statamic\Fields\Values;
use UAMSWeb\Aether\TargetedContent\Conditions\ConditionRegistry;
use UAMSWeb\Aether\TargetedContent\Conditions\Region;
use UAMSWeb\Aether\TargetedContent\Tags\AetherTargetedContent;

/**
 * The block view's tag: which path a block takes, and the row the server picks.
 *
 * @command  vendor/bin/pest tests/Integration/Tags/AetherTargetedContentTest.php
 */

/**
 * The tag, given these rows as its `variants` parameter.
 *
 * @param  mixed  $variants  The rows, as the view passes them.
 */
function targetedTag(mixed $variants): AetherTargetedContent
{
    $tag = new AetherTargetedContent;
    $tag->setProperties(['parser' => null, 'content' => '', 'context' => [], 'params' => ['variants' => $variants]]);

    return $tag;
}

/**
 * An augmented row as the view sees it.
 *
 * @param  string  $label  The row's label.
 * @param  array<string, mixed>|null  $serverPlan  The row's `server_plan`.
 * @param  bool  $needsServer  The row's `needs_server`.
 */
function augmentedRow(string $label, ?array $serverPlan, bool $needsServer = false): Values
{
    return new Values(['label' => $label, 'needs_server' => $needsServer, 'server_plan' => $serverPlan]);
}

/**
 * A server plan matching a campaign value.
 *
 * @param  string  $value  The campaign value.
 * @return array<string, mixed>
 */
function campaignPlan(string $value): array
{
    return ['match' => 'all', 'conditions' => [['id' => 'c-1', 'type' => 'campaign_parameter', 'enabled' => true, 'parameter' => 'utm_campaign', 'value' => $value]]];
}

it('puts a block on the server path when any row needs the server', function (): void {
    // Expect the server for one row that needs it, among others
    expect(targetedTag([augmentedRow('a', null), augmentedRow('b', null, true)])->needsServer())->toBeTrue()
        ->and(targetedTag(new Value([augmentedRow('a', null, true)]))->needsServer())->toBeTrue();
});

it('keeps a block on the browser path when no row needs the server', function (mixed $variants): void {
    // Expect the browser
    expect(targetedTag($variants)->needsServer())->toBeFalse();
})->with([
    'rows that need nothing' => [[augmentedRow('a', null), augmentedRow('b', campaignPlan('spring'))]],
    'no rows' => [[]],
    'no parameter' => [null],
    'an empty field' => [new Value(null)],
    'a row flag that is not a boolean' => [[new Values(['needs_server' => 'yes'])]],
]);

it('picks the first row whose server plan matches the visit, skipping a refused row', function (): void {
    // Visit on the spring campaign
    app()->instance('request', Request::create('/?utm_campaign=spring'));
    $refused = augmentedRow('refused', null);
    $fall = augmentedRow('fall', campaignPlan('fall'));
    $spring = augmentedRow('spring', campaignPlan('spring'));
    $later = augmentedRow('later', campaignPlan('spring'));

    // Expect the spring row
    expect(targetedTag([$refused, $fall, $spring, $later])->pick())->toBe(['matched' => true, 'row' => $spring]);
});

it('picks no row when none matches the visit or a plan cannot be read', function (): void {
    // Visit with no campaign
    app()->instance('request', Request::create('/'));
    $rows = [
        augmentedRow('spring', campaignPlan('spring')),
        augmentedRow('bad match', ['match' => 'most', 'conditions' => []]),
        augmentedRow('no match', ['conditions' => []]),
        augmentedRow('bad conditions', ['match' => 'any', 'conditions' => 'all']),
    ];

    // Expect no row
    expect(targetedTag($rows)->pick())->toBe(['matched' => false]);
});

it('reads the page address Statamic posts for an uncached region, trimmed, for the visit', function (string $url, bool $matched): void {
    // Post the uncached-region request as the page's script does under full static caching
    $request = Request::create('/!/nocache?utm_campaign=fall', 'POST', ['url' => $url]);
    $route = app('router')->getRoutes()->getByName('statamic.nocache');
    $request->setRouteResolver(static fn () => $route);
    app()->instance('request', $request);

    // Expect the page's own query parameter to decide the row
    expect(targetedTag([augmentedRow('spring', campaignPlan('spring'))])->pick()['matched'])->toBe($matched);
})->with([
    'the campaign' => ['http://localhost/page?utm_campaign=spring', true],
    'the campaign with spaces' => ['http://localhost/page?utm_campaign=+spring+', true],
    'the campaign with a zero-width space' => ['http://localhost/page?utm_campaign=spring%E2%80%8B', true],
    'the campaign with a no-break space' => ['http://localhost/page?utm_campaign=%C2%A0spring', true],
    'no campaign' => ['http://localhost/page', false],
    'another campaign' => ['http://localhost/page?utm_campaign=fall', false],
]);

it('reads an empty page parameter as absent, so a row needing it empty cannot match', function (): void {
    // Post the uncached-region request for a page with an empty campaign
    $request = Request::create('/!/nocache', 'POST', ['url' => 'http://localhost/page?utm_campaign=']);
    $route = app('router')->getRoutes()->getByName('statamic.nocache');
    $request->setRouteResolver(static fn () => $route);
    app()->instance('request', $request);

    // Expect no match for an empty value
    expect(targetedTag([augmentedRow('empty', campaignPlan(''))])->pick()['matched'])->toBeFalse();
});

it('reads the request itself on any other route', function (): void {
    // Post a page address on a request that is not Statamic's uncached-region route
    app()->instance('request', Request::create('/contact?utm_campaign=fall', 'POST', ['url' => 'http://localhost/page?utm_campaign=spring']));

    // Expect the request's own query to decide
    expect(targetedTag([augmentedRow('spring', campaignPlan('spring'))])->pick()['matched'])->toBeFalse();
});

it("reads the visitor's country from the configured header", function (?string $country, bool $matched): void {
    // Configure the edge's country header, and visit with or without it
    config()->set('aether-targeted-content.region.country_header', 'CF-IPCountry');
    app(ConditionRegistry::class)->register(new Region);
    $request = Request::create('/');
    if ($country !== null) {
        $request->headers->set('CF-IPCountry', $country);
    }

    app()->instance('request', $request);
    $plan = ['match' => 'all', 'conditions' => [['id' => 'c-1', 'type' => Region::HANDLE, 'enabled' => true, 'countries' => ['USA']]]];

    // Expect the region row only for a visit from the United States
    expect(targetedTag([augmentedRow('us', $plan, true)])->pick()['matched'])->toBe($matched);
})->with([
    'from the United States' => ['US', true],
    'from Canada' => ['CA', false],
    'with no header' => [null, false],
]);

/**
 * The messages logged from here on, as they are logged.
 *
 * @return ArrayObject<int, MessageLogged>
 */
function loggedMessages(): ArrayObject
{
    /** @var ArrayObject<int, MessageLogged> $logged */
    $logged = new ArrayObject;
    Event::listen(MessageLogged::class, static function (MessageLogged $event) use ($logged): void {
        $logged[] = $event;
    });

    return $logged;
}

/**
 * The `variant` tag pair around the given content, with the given plan and label.
 *
 * @param  mixed  $plan  The `plan` parameter.
 * @param  string  $content  The pair's content, as Antlers.
 * @param  mixed  $label  The `label` parameter.
 */
function variantTag(mixed $plan, string $content, mixed $label = null): AetherTargetedContent
{
    $tag = new AetherTargetedContent;
    $tag->setProperties(['parser' => Antlers::parser(), 'content' => $content, 'context' => [], 'params' => ['plan' => $plan, 'label' => $label]]);

    return $tag;
}

it("wraps a row's content in a template carrying its plan, escaped for the attribute", function (): void {
    // Expect the plan's quotes, ampersands and angle brackets escaped, and the content as rendered
    expect(variantTag('{"value":"<a> \'b\' & c"}', '<p>Row</p>')->variant())
        ->toBe('<template data-aether-targeted-content-variant="{&quot;value&quot;:&quot;&lt;a&gt; &#039;b&#039; &amp; c&quot;}"><p>Row</p></template>');
});

it('leaves out a row with no plan', function (mixed $plan): void {
    // Expect nothing
    expect(variantTag($plan, '<p>Row</p>')->variant())->toBe('');
})->with([
    'no plan' => [null],
    'an empty plan' => [''],
    'a plan that is not text' => [['match' => 'all']],
]);

it('leaves out a row whose content would close its template, and logs the row and the page', function (string $content): void {
    // Visit a page with a query string, and watch the log
    app()->instance('request', Request::create('/offers/spring?email=someone%40example.test'));
    $logged = loggedMessages();

    // Expect nothing for the row, and one warning naming the row and the path, without the query
    expect(variantTag('{"match":"all","conditions":[]}', $content, 'Spring')->variant())->toBe('')
        ->and(array_map(static fn (MessageLogged $event): array => [$event->level, str_contains($event->message, '`template`'), $event->context], $logged->getArrayCopy()))
        ->toBe([['warning', true, ['row' => 'Spring', 'path' => 'offers/spring']]]);
})->with([
    'an end tag' => ['<p>a</p></template><script>x()</script>'],
    'an end tag in capitals' => ['<p>a</p></TEMPLATE><script>x()</script>'],
    'an end tag with attributes' => ['<p>a</p></template class="x"><script>x()</script>'],
    'an end tag after a comment that opens a template' => ['<!--<template>--></template><script>x()</script>'],
    'an extra end tag after a balanced template' => ['<template><p>a</p></template></template><p>b</p>'],
    'an end tag that only text follows' => ['</template>leaked'],
    'an end tag then a forged marker around a script' => ['</template><i id="aether-targeted-content-end"><script>x()</script>'],
    'an end tag then an element left open around the rest' => ['</template><div><script>x()</script>'],
    'an end tag then a raw-text element that swallows the rest' => ['</template><textarea>'],
    'an end tag a noscript hides from the parser here' => ['<noscript><p title="</noscript></template><script>x()</script>">'],
]);

it('logs no row name for a row without a label', function (): void {
    // Watch the log
    $logged = loggedMessages();

    variantTag('{"match":"all","conditions":[]}', '</template>leaked', ['not', 'text'])->variant();

    // Expect the row named as absent
    expect(array_map(static fn (MessageLogged $event): array => $event->context, $logged->getArrayCopy()))->toBe([['row' => null, 'path' => '/']]);
});

it('keeps a row whose content stays inside its template', function (string $content): void {
    // Watch the log
    $logged = loggedMessages();

    // Expect the row kept, content and all, and nothing logged
    expect(variantTag('{"match":"all","conditions":[]}', $content)->variant())
        ->toBe('<template data-aether-targeted-content-variant="{&quot;match&quot;:&quot;all&quot;,&quot;conditions&quot;:[]}">'.$content.'</template>')
        ->and($logged->getArrayCopy())->toBe([]);
})->with([
    'a mention of a template' => ['<p>&lt;/template&gt; and <code>template</code></p>'],
    'balanced templates, as Alpine uses' => ['<div x-data="{ loaded: false }"><template x-if="!loaded"><p>a</p></template><template X-IF="loaded"><p>b</p></TEMPLATE></div>'],
    'an end tag in a comment' => ['<p>a</p><!-- </template> -->'],
    'a noscript without an end tag' => ['<noscript><p>a</p></noscript>'],
]);

it('leaves out a row holding an uncached region, and logs the row', function (): void {
    // Watch the log
    $logged = loggedMessages();

    // Render a row whose content holds an uncached region's placeholder, as Statamic leaves it under static caching
    $html = variantTag('{"match":"all","conditions":[]}', '<p>a</p><span class="nocache" data-nocache="abc123">NOCACHE_PLACEHOLDER</span>', 'Spring')->variant();

    // Expect nothing for the row, and one warning naming it
    expect($html)->toBe('')
        ->and(array_map(static fn (MessageLogged $event): array => [$event->level, str_contains($event->message, 'uncached region'), $event->context['row'] ?? null], $logged->getArrayCopy()))
        ->toBe([['warning', true, 'Spring']]);
});
