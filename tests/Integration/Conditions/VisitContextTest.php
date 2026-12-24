<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Cache\Events\KeyWritten;
use Illuminate\Cache\Events\WritingKey;
use Illuminate\Http\Request;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Statamic\Facades\Role;
use UAMSWeb\Aether\TargetedContent\Conditions\CampaignParameter;
use UAMSWeb\Aether\TargetedContent\Conditions\Combinator;
use UAMSWeb\Aether\TargetedContent\Conditions\ConditionEvaluator;
use UAMSWeb\Aether\TargetedContent\Conditions\ConditionRegistry;
use UAMSWeb\Aether\TargetedContent\Conditions\DateRange;
use UAMSWeb\Aether\TargetedContent\Conditions\VisitContext;

/**
 * The visit context holds what a condition may read, built from a request without writing anything.
 *
 * @command  vendor/bin/pest tests/Integration/Conditions/VisitContextTest.php
 */

/**
 * Counts every write the four stores report while a callback runs.
 *
 * @param  Closure(Request): void  $callback  The work to watch, given a request with a started session.
 * @return array{queries: int, cache: int, session: bool, cookies: int} The queries run, cache writes, whether the session changed, and cookies queued.
 */
function writesDuring(Closure $callback): array
{
    // Give the request a started session holding one value
    $request = Request::create('/page?utm_campaign=spring', 'GET', server: ['HTTP_REFERER' => 'https://example.com/']);
    $session = new Store('probe', new ArraySessionHandler(10));
    $request->setLaravelSession($session);

    $session->start();
    $session->put('seen', 1);

    $before = $session->all();

    // Count queries and cache writes while the callback runs
    $queries = 0;
    $cache = 0;
    DB::listen(function () use (&$queries): void {
        $queries++;
    });
    Event::listen([WritingKey::class, KeyWritten::class], function () use (&$cache): void {
        $cache++;
    });
    $callback($request);

    return ['queries' => $queries, 'cache' => $cache, 'session' => $session->all() !== $before, 'cookies' => \count(Cookie::getQueuedCookies())];
}

it('reads the query, the referrer, the user agent and the moment from the request', function (): void {
    // Build a context from a request carrying all three
    $now = CarbonImmutable::parse('2026-03-10 12:00 UTC');
    $request = Request::create('/page?utm_campaign=spring&tags[]=a', 'GET', server: ['HTTP_REFERER' => 'https://example.com/', 'HTTP_USER_AGENT' => 'Probe/1.0']);
    $context = VisitContext::fromRequest($request, $now);

    // Expect each value, no region without a configured header, and no roles for a guest
    expect($context->query)->toBe(['utm_campaign' => 'spring', 'tags' => ['a']])
        ->and($context->referrer)->toBe('https://example.com/')
        ->and($context->userAgent)->toBe('Probe/1.0')
        ->and($context->region)->toBeNull()
        ->and($context->now)->toBe($now)
        ->and($context->roles)->toBe([]);
});

it('leaves the referrer and user agent empty when the request sends neither', function (): void {
    // Build a context from a request with no such headers
    $request = Request::create('/page');
    $request->headers->remove('User-Agent');

    $context = VisitContext::fromRequest($request, CarbonImmutable::now());

    // Expect both empty
    expect($context->referrer)->toBeNull()
        ->and($context->userAgent)->toBeNull();
});

it('reads the region from the configured header only', function (): void {
    // Send a region header, and read it with the header named, unnamed and named empty
    $request = Request::create('/page', server: ['HTTP_X_VISITOR_REGION' => 'US']);
    $now = CarbonImmutable::now();

    // Expect the value only when the header is named
    expect(VisitContext::fromRequest($request, $now, 'X-Visitor-Region')->region)->toBe('US')
        ->and(VisitContext::fromRequest($request, $now)->region)->toBeNull()
        ->and(VisitContext::fromRequest($request, $now, '')->region)->toBeNull()
        ->and(VisitContext::fromRequest($request, $now, 'X-Region')->region)->toBeNull();
});

it('keeps the handle of each role it is given, once, in order', function (): void {
    // Give three unsaved roles, one handle twice, as a user's direct and group roles can repeat
    $roles = [Role::make('editor'), Role::make('publisher'), Role::make('editor')];

    // Expect each handle once, in the order given
    expect(VisitContext::fromRequest(Request::create('/'), CarbonImmutable::now(), roles: $roles)->roles)->toBe(['editor', 'publisher']);
});

it('reads a query parameter only as a single string', function (): void {
    // Hold a string, a list and nothing
    $context = visitContext(['utm_campaign' => 'spring', 'tags' => ['a']]);

    // Expect the string alone
    expect($context->queryValue('utm_campaign'))->toBe('spring')
        ->and($context->queryValue('tags'))->toBeNull()
        ->and($context->queryValue('missing'))->toBeNull();
});

it('writes to no database, cache, session or cookie when a context is built and evaluated', function (): void {
    // Build a context and evaluate both shipped conditions against it
    $registry = new ConditionRegistry;
    $registry->register(new DateRange);
    $registry->register(new CampaignParameter);

    $writes = writesDuring(function (Request $request) use ($registry): void {
        $context = VisitContext::fromRequest($request, CarbonImmutable::now(), 'X-Region');
        new ConditionEvaluator($registry)->matches($context, Combinator::All, [
            ['type' => 'date_range', 'start' => '2000-01-01 00:00', 'end' => null],
            ['type' => 'campaign_parameter', 'parameter' => 'utm_campaign', 'value' => 'spring'],
        ]);
    });

    // Expect nothing written anywhere
    expect($writes)->toBe(['queries' => 0, 'cache' => 0, 'session' => false, 'cookies' => 0]);
});

it('sees a write to each store when one is made, so its zeros mean something', function (): void {
    // Write once to each store while watching
    $writes = writesDuring(function (Request $request): void {
        DB::select('select 1');
        Cache::put('probe', 1);
        $request->session()->put('probe', 1);
        Cookie::queue('probe', '1');
    });

    // Expect every store to report the write
    expect($writes['queries'])->toBe(1)
        ->and($writes['cache'])->toBeGreaterThan(0)
        ->and($writes['session'])->toBeTrue()
        ->and($writes['cookies'])->toBe(1);
});
