<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Cache\Events\KeyWritten;
use Illuminate\Cache\Events\WritingKey;
use Illuminate\Http\Request;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Statamic\Contracts\Auth\User;
use Statamic\Facades\Role;
use UAMSWeb\Aether\TargetedContent\Conditions\CampaignParameter;
use UAMSWeb\Aether\TargetedContent\Conditions\Combinator;
use UAMSWeb\Aether\TargetedContent\Conditions\ConditionEvaluator;
use UAMSWeb\Aether\TargetedContent\Conditions\ConditionRegistry;
use UAMSWeb\Aether\TargetedContent\Conditions\DateRange;
use UAMSWeb\Aether\TargetedContent\Conditions\Device;
use UAMSWeb\Aether\TargetedContent\Conditions\Referrer;
use UAMSWeb\Aether\TargetedContent\Conditions\Region;
use UAMSWeb\Aether\TargetedContent\Conditions\SignedIn;
use UAMSWeb\Aether\TargetedContent\Conditions\VisitContext;

/**
 * The visit context holds what a condition may read, built from a request without writing anything.
 *
 * @command  vendor/bin/pest tests/Integration/Conditions/VisitContextTest.php
 */

/**
 * Counts every write the four stores and the log report while a callback runs.
 *
 * @param  Closure(Request): void  $callback  The work to watch, given a request with a started session.
 * @return array{queries: int, cache: int, session: bool, cookies: int, logs: int} The queries run, cache writes, whether the session changed, cookies queued, and log lines written.
 */
function writesDuring(Closure $callback): array
{
    // Give the request a started session holding one value
    $request = Request::create('/page?utm_campaign=spring', 'GET', server: [
        'HTTP_REFERER' => 'https://www.example.com/search?q=visitor',
        'HTTP_USER_AGENT' => 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.5 Mobile/15E148 Safari/604.1',
        'HTTP_X_VISITOR_COUNTRY' => 'US',
        'HTTP_X_VISITOR_SUBDIVISION' => 'AR',
    ]);
    $session = app('session.store');
    $request->setLaravelSession($session);
    app()->instance('request', $request);

    $session->start();
    $session->put('seen', 1);

    $before = $session->all();

    // Count queries, cache writes and log lines while the callback runs
    $queries = 0;
    $cache = 0;
    $logs = 0;
    DB::listen(function () use (&$queries): void {
        $queries++;
    });
    Event::listen([WritingKey::class, KeyWritten::class], function () use (&$cache): void {
        $cache++;
    });
    Event::listen(MessageLogged::class, function () use (&$logs): void {
        $logs++;
    });
    $callback($request);

    return ['queries' => $queries, 'cache' => $cache, 'session' => $session->all() !== $before, 'cookies' => \count(Cookie::getQueuedCookies()), 'logs' => $logs];
}

it('reads the query, the referrer, the user agent and the moment from the request', function (): void {
    // Build a context from a request carrying all three
    $now = CarbonImmutable::parse('2026-03-10 12:00 UTC');
    $request = Request::create('/page?utm_campaign=spring&tags[]=a', 'GET', server: ['HTTP_REFERER' => 'https://example.com/', 'HTTP_USER_AGENT' => 'Probe/1.0']);
    $context = VisitContext::fromRequest($request, $now);

    // Expect each value, no location without a configured header, and no roles for a guest
    expect($context->query)->toBe(['utm_campaign' => 'spring', 'tags' => ['a']])
        ->and($context->referrer)->toBe('https://example.com/')
        ->and($context->userAgent)->toBe('Probe/1.0')
        ->and($context->country)->toBeNull()
        ->and($context->subdivision)->toBeNull()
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

it('reads the country and subdivision from the configured headers only', function (): void {
    // Send both headers, and read them with the headers named, unnamed, named empty and misnamed
    $request = Request::create('/page', server: ['HTTP_X_VISITOR_COUNTRY' => 'US', 'HTTP_X_VISITOR_SUBDIVISION' => 'AR']);
    $now = CarbonImmutable::now();
    $named = VisitContext::fromRequest($request, $now, null, 'X-Visitor-Country', 'X-Visitor-Subdivision');

    // Expect each value only when its header is named
    expect($named->country)->toBe('US')
        ->and($named->subdivision)->toBe('AR')
        ->and(VisitContext::fromRequest($request, $now)->country)->toBeNull()
        ->and(VisitContext::fromRequest($request, $now)->subdivision)->toBeNull()
        ->and(VisitContext::fromRequest($request, $now, null, '', '')->country)->toBeNull()
        ->and(VisitContext::fromRequest($request, $now, null, '', '')->subdivision)->toBeNull()
        ->and(VisitContext::fromRequest($request, $now, null, 'X-Country', 'X-Subdivision')->country)->toBeNull()
        ->and(VisitContext::fromRequest($request, $now, null, 'X-Country', 'X-Subdivision')->subdivision)->toBeNull()
        ->and(VisitContext::fromRequest($request, $now, null, ' X-Visitor-Country ', ' X-Visitor-Subdivision ')->country)->toBe('US')
        ->and(VisitContext::fromRequest($request, $now, null, ' X-Visitor-Country ', ' X-Visitor-Subdivision ')->subdivision)->toBe('AR');
});

/**
 * A signed-in user holding these roles.
 *
 * @param  list<string>  $handles  The handles of the user's roles.
 */
function userWithRoles(array $handles): User
{
    $user = Mockery::mock(User::class);
    $user->shouldReceive('roles')->andReturn(collect(array_map(Role::make(...), $handles)));
    if (! $user instanceof User) {
        throw new LogicException('Mockery did not mock the user contract.');
    }

    return $user;
}

it('keeps the handle of each role a signed-in user holds, once, in order', function (): void {
    // Give a user three unsaved roles, the first handle twice
    $context = VisitContext::fromRequest(Request::create('/'), CarbonImmutable::now(), userWithRoles(['editor', 'editor', 'publisher']));

    // Expect the user signed in, and each handle once, in the order given
    expect($context->signedIn)->toBeTrue()
        ->and($context->roles)->toBe(['editor', 'publisher']);
});

it('reads a guest as signed out with no roles', function (): void {
    // Build a context with no user
    $context = VisitContext::fromRequest(Request::create('/'), CarbonImmutable::now());

    // Expect a guest
    expect($context->signedIn)->toBeFalse()
        ->and($context->roles)->toBe([])
        ->and(visitContext()->signedIn)->toBeFalse();
});

it('reads a query parameter only as a single string', function (): void {
    // Hold a string, a list and nothing
    $context = visitContext(['utm_campaign' => 'spring', 'tags' => ['a']]);

    // Expect the string alone
    expect($context->queryValue('utm_campaign'))->toBe('spring')
        ->and($context->queryValue('tags'))->toBeNull()
        ->and($context->queryValue('missing'))->toBeNull();
});

it('writes to no database, cache, session, cookie or log, and sends no request, when a context is built and evaluated', function (): void {
    // Refuse any outgoing request through the HTTP client, so one made would throw and fail the test
    Http::preventStrayRequests();

    // Build a context for a signed-in user and evaluate every shipped condition against it
    $registry = new ConditionRegistry;
    $registry->register(new DateRange);
    $registry->register(new CampaignParameter);
    $registry->register(new Device);
    $registry->register(new Referrer);
    $registry->register(new SignedIn);
    $registry->register(new Region);

    $matched = null;
    $writes = writesDuring(function (Request $request) use ($registry, &$matched): void {
        $context = VisitContext::fromRequest($request, CarbonImmutable::now(), userWithRoles(['editor']), 'X-Visitor-Country', 'X-Visitor-Subdivision');
        $matched = new ConditionEvaluator($registry)->matches($context, Combinator::All, [
            ['type' => 'date_range', 'start' => '2000-01-01 00:00', 'end' => null],
            ['type' => 'campaign_parameter', 'parameter' => 'utm_campaign', 'value' => 'spring'],
            ['type' => 'device', 'devices' => ['phone']],
            ['type' => 'referrer', 'hosts' => ['example.com'], 'match' => 'domain'],
            ['type' => 'signed_in', 'state' => 'roles', 'roles' => ['editor']],
            ['type' => 'region', 'countries' => ['USA'], 'subdivisions' => ['US-AR']],
        ]);
    });

    // Expect every condition to have matched, and nothing written anywhere
    expect($matched)->toBeTrue()
        ->and($writes)->toBe(['queries' => 0, 'cache' => 0, 'session' => false, 'cookies' => 0, 'logs' => 0]);
});

it('sees a write to each store when one is made, so its zeros mean something', function (): void {
    // Write once to each store while watching
    $writes = writesDuring(function (Request $request): void {
        DB::select('select 1');
        Cache::put('probe', 1);
        session()->put('probe', 1);
        Cookie::queue('probe', '1');
        Log::info('probe');
    });

    // Expect every store to report the write
    expect($writes['queries'])->toBe(1)
        ->and($writes['cache'])->toBeGreaterThan(0)
        ->and($writes['session'])->toBeTrue()
        ->and($writes['cookies'])->toBe(1)
        ->and($writes['logs'])->toBe(1);
});
