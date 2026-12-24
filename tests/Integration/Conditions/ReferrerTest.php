<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;
use UAMSWeb\Aether\TargetedContent\Conditions\Referrer;
use UAMSWeb\Aether\TargetedContent\Conditions\VisitContext;

/**
 * The referrer condition matches the referring host against a list, ignoring the rest of the URL.
 *
 * @command  vendor/bin/pest tests/Integration/Conditions/ReferrerTest.php
 */

/**
 * A visit context carrying only a referrer.
 *
 * @param  ?string  $referrer  The `Referer` header.
 */
function referredFrom(?string $referrer): VisitContext
{
    return new VisitContext([], $referrer, null, null, CarbonImmutable::parse('2026-03-10 12:00', 'UTC'), []);
}

it('matches a referring host on the list, whatever its path and query', function (string $referrer, string $match, bool $expected): void {
    // Expect the host rules to decide, never the path or query
    expect(new Referrer()->matches(referredFrom($referrer), ['hosts' => ['google.com', 'partner.example.org'], 'match' => $match]))->toBe($expected);
})->with([
    'the host, domain' => ['https://google.com/', 'domain', true],
    'the host, exact' => ['https://google.com/', 'exact', true],
    'a subdomain, domain' => ['https://www.google.com/search?q=uams', 'domain', true],
    'a subdomain, exact' => ['https://www.google.com/search?q=uams', 'exact', false],
    'a deeper subdomain, domain' => ['https://news.www.google.com/', 'domain', true],
    'a host that only ends with the name' => ['https://cdn-google.com/', 'domain', false],
    'the second host on the list' => ['http://partner.example.org/path/to/page?ref=a#top', 'exact', true],
    'another host whose path names a listed one' => ['https://bing.com/google.com?u=google.com', 'domain', false],
    'a different case' => ['HTTPS://WWW.Google.COM/', 'domain', true],
    'a port' => ['https://google.com:8443/', 'exact', true],
    'a trailing dot' => ['https://google.com./', 'exact', true],
]);

it('reads an entry typed as a URL or in another case for its host', function (): void {
    // List hosts the way an editor might type them
    $settings = ['hosts' => ['https://Partner.Example.org/landing?x=1', ' google.com ', 'bing.com/search'], 'match' => 'exact'];

    // Expect each entry read as its host
    expect(new Referrer()->matches(referredFrom('https://partner.example.org/'), $settings))->toBeTrue()
        ->and(new Referrer()->matches(referredFrom('https://google.com/'), $settings))->toBeTrue()
        ->and(new Referrer()->matches(referredFrom('https://bing.com/'), $settings))->toBeTrue()
        ->and(new Referrer()->matches(referredFrom('https://yahoo.com/'), $settings))->toBeFalse();
});

it('does not match a visit with no readable referring host', function (?string $referrer): void {
    // Expect no match
    expect(new Referrer()->matches(referredFrom($referrer), ['hosts' => ['google.com'], 'match' => 'domain']))->toBeFalse();
})->with([
    'no referrer' => [null],
    'an empty referrer' => [''],
    'a referrer with no host' => ['https:///path'],
]);

it('reads a host of only a dot as no host, in the referrer and in an entry', function (): void {
    // Expect a dot-only referrer not to match a dot-only entry under either match
    expect(new Referrer()->matches(referredFrom('https://./'), ['hosts' => ['.'], 'match' => 'exact']))->toBeFalse()
        ->and(new Referrer()->matches(referredFrom('https://./'), ['hosts' => ['.'], 'match' => 'domain']))->toBeFalse();
});

it('does not match settings that are missing or unreadable, and skips an unreadable entry', function (array $settings, bool $expected): void {
    // Expect the settings to decide
    expect(new Referrer()->matches(referredFrom('https://www.google.com/'), stringKeyed($settings)))->toBe($expected);
})->with([
    'no settings' => [[], false],
    'hosts not a list' => [['hosts' => 'google.com', 'match' => 'domain'], false],
    'an empty list' => [['hosts' => [], 'match' => 'domain'], false],
    'no match setting' => [['hosts' => ['google.com']], false],
    'an unknown match setting' => [['hosts' => ['google.com'], 'match' => 'suffix'], false],
    'a match setting that only loosely equals one' => [['hosts' => ['www.google.com'], 'match' => true], false],
    'unreadable entries before a readable one' => [['hosts' => [['google.com'], '', '   ', 'google.com'], 'match' => 'domain'], true],
    'only unreadable entries' => [['hosts' => [['google.com'], ''], 'match' => 'domain'], false],
]);

it('offers the hosts as a list and the match as a choice, both required, and is cache safe', function (): void {
    // Read the condition's description
    $condition = new Referrer;

    // Expect the handle, label, fields, rules and cache answer
    expect($condition->handle())->toBe('referrer')
        ->and(Referrer::HANDLE)->toBe('referrer')
        ->and($condition->label())->toBe('Referrer')
        ->and($condition->fields())->toBe([
            'hosts' => ['type' => 'list', 'display' => 'Hosts', 'instructions' => 'The hosts a visit may come from, such as `google.com`. Paths are ignored.'],
            'match' => ['type' => 'button_group', 'display' => 'Match', 'options' => ['domain' => 'The host or a subdomain', 'exact' => 'The host only'], 'default' => 'domain'],
        ])
        ->and($condition->rules())->toBe(['hosts' => ['required', 'array', 'min:1'], 'match' => ['required', 'in:domain,exact']])
        ->and(Validator::make(['hosts' => ['google.com'], 'match' => 'exact'], $condition->rules())->passes())->toBeTrue()
        ->and(Validator::make(['hosts' => [], 'match' => 'exact'], $condition->rules())->passes())->toBeFalse()
        ->and(Validator::make(['hosts' => ['google.com'], 'match' => 'suffix'], $condition->rules())->passes())->toBeFalse()
        ->and($condition->cacheSafe())->toBeTrue();
});
