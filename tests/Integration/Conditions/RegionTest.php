<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;
use UAMSWeb\Aether\TargetedContent\Conditions\ConditionRegistry;
use UAMSWeb\Aether\TargetedContent\Conditions\Region;
use UAMSWeb\Aether\TargetedContent\Conditions\VisitContext;
use UAMSWeb\Aether\TargetedContent\Fieldtypes\Conditions;
use UAMSWeb\Aether\TargetedContent\ServiceProvider;

/**
 * The region condition matches the country and subdivision the site's edge sends in configured headers.
 *
 * @command  vendor/bin/pest tests/Integration/Conditions/RegionTest.php
 */

/**
 * A visit context carrying only a country and a subdivision, as their headers sent them.
 *
 * @param  ?string  $country  The country header's value.
 * @param  ?string  $subdivision  The subdivision header's value.
 */
function visitFromRegion(?string $country, ?string $subdivision = null): VisitContext
{
    return new VisitContext([], null, null, $country, CarbonImmutable::parse('2026-03-10 12:00', 'UTC'), [], false, $subdivision);
}

/**
 * The condition handles a fresh registry holds once the provider registers its conditions.
 *
 * @return list<string>
 */
function registeredConditions(): array
{
    $registry = new ConditionRegistry;
    ServiceProvider::registerConditions($registry);

    return $registry->handles();
}

it('matches a visit from a chosen country', function (?string $country, bool $expected): void {
    // Choose the United States and Canada
    $settings = ['countries' => ['USA', 'CAN']];

    // Expect a recognized code from either to match, and anything else not to
    expect(new Region()->matches(visitFromRegion($country), $settings))->toBe($expected);
})->with([
    'the first country' => ['US', true],
    'the second country' => ['CA', true],
    'another case and surrounding space' => [' us ', true],
    'a different country' => ['MX', false],
    'an empty code' => ['', false],
    'no header' => [null, false],
    'a code the dictionary does not know' => ['XX', false],
    "an edge's code for an anonymizing network" => ['T1', false],
    'an alpha-3 code' => ['USA', false],
    'a name' => ['United States', false],
]);

it("matches a chosen subdivision, given whole or without its country, only in the visit's country", function (?string $subdivision, bool $expected): void {
    // Choose Arkansas and Texas in the United States
    $settings = ['countries' => ['USA'], 'subdivisions' => ['US-AR', ' us-tx ']];

    // Expect each subdivision header value's answer for a visit from the United States
    expect(new Region()->matches(visitFromRegion('US', $subdivision), $settings))->toBe($expected);
})->with([
    'a whole code' => ['US-AR', true],
    'a code without its country' => ['AR', true],
    'an entry typed in another case' => ['TX', true],
    'a lower-case header' => ['us-ar', true],
    'a code with surrounding space' => [' ar ', true],
    'a different subdivision' => ['OK', false],
    'the same code in another country' => ['CA-AR', false],
    'an empty code' => ['', false],
    'no header' => [null, false],
    'not a code' => ['Arkansas', false],
]);

it('treats a country with no subdivisions chosen in it as the whole country', function (mixed $subdivisions): void {
    // Expect any subdivision, or none, in a chosen country to match
    expect(new Region()->matches(visitFromRegion('US', 'OK'), ['countries' => ['USA'], 'subdivisions' => $subdivisions]))->toBeTrue()
        ->and(new Region()->matches(visitFromRegion('US'), ['countries' => ['USA'], 'subdivisions' => $subdivisions]))->toBeTrue();
})->with([
    'none set' => [null],
    'an empty list' => [[]],
    "only another country's" => [['CA-ON']],
    'only entries that are not whole codes' => [['OK-', '  ', 'AR', 'USX', 3]],
]);

it('narrows only the country a subdivision is chosen in', function (string $country, ?string $subdivision, bool $expected): void {
    // Choose the whole of Canada, and Arkansas in the United States
    $settings = ['countries' => ['USA', 'CAN'], 'subdivisions' => ['US-AR']];

    // Expect any of Canada, and only Arkansas in the United States
    expect(new Region()->matches(visitFromRegion($country, $subdivision), $settings))->toBe($expected);
})->with([
    'Canada, any province' => ['CA', 'ON', true],
    'Canada, no province' => ['CA', null, true],
    'Arkansas' => ['US', 'AR', true],
    'another state' => ['US', 'OK', false],
    'no state' => ['US', null, false],
]);

it('does not match settings that are missing or unreadable', function (array $settings): void {
    // Expect no match for a visit from Arkansas
    expect(new Region()->matches(visitFromRegion('US', 'AR'), stringKeyed($settings)))->toBeFalse();
})->with([
    'no settings' => [[]],
    'countries not a list' => [['countries' => 'USA']],
    'an empty country list' => [['countries' => []]],
    'an alpha-2 country' => [['countries' => ['US']]],
    'a country that only loosely equals one' => [['countries' => [true]]],
    'subdivisions not a list' => [['countries' => ['USA'], 'subdivisions' => 'US-AR']],
]);

it('offers countries from the dictionary and optional subdivisions, and is not cache safe', function (): void {
    // Read the condition's description
    $condition = new Region;

    // Expect the handle, label, fields, rules and cache answer
    expect($condition->handle())->toBe('region')
        ->and(Region::HANDLE)->toBe('region')
        ->and($condition->label())->toBe('Region')
        ->and($condition->fields())->toBe([
            'countries' => ['type' => 'dictionary', 'display' => 'Countries', 'instructions' => 'Match a visit from any of these countries.', 'dictionary' => ['type' => 'countries', 'emojis' => false]],
            'subdivisions' => ['type' => 'list', 'display' => 'Subdivisions', 'instructions' => 'Optional. Match only these states or provinces, as ISO 3166-2 codes such as `US-AR`. A chosen country with none listed here matches as a whole.'],
        ])
        ->and($condition->rules())->toBe(['countries' => ['required', 'array', 'min:1'], 'subdivisions' => ['nullable', 'array']])
        ->and(Validator::make(['countries' => ['USA']], $condition->rules())->passes())->toBeTrue()
        ->and(Validator::make(['countries' => []], $condition->rules())->passes())->toBeFalse()
        ->and($condition->cacheSafe())->toBeFalse();
});

it('is registered and offered to editors only while a country header is configured', function (mixed $header, bool $expected): void {
    // Configure the country header
    config()->set('aether-targeted-content.region.country_header', $header);
    $registry = new ConditionRegistry;
    ServiceProvider::registerConditions($registry);

    // Expect the condition registered, and offered as a set, only with a header named
    expect(in_array(Region::HANDLE, registeredConditions(), true))->toBe($expected)
        ->and(array_key_exists(Region::HANDLE, (array) data_get(Conditions::sets($registry), 'conditions.sets')))->toBe($expected);
})->with([
    'none, the default' => [null, false],
    'an empty name' => ['', false],
    'a blank name' => ['   ', false],
    'a name that is not text' => [['CF-IPCountry'], false],
    'a header name' => ['CF-IPCountry', true],
]);

it('leaves both headers empty by default', function (): void {
    // Expect the shipped config to name no header
    expect(config('aether-targeted-content.region'))->toBe(['country_header' => null, 'subdivision_header' => null])
        ->and(registeredConditions())->not->toContain(Region::HANDLE);
});
