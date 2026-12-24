<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;
use UAMSWeb\Aether\TargetedContent\Conditions\Device;
use UAMSWeb\Aether\TargetedContent\Conditions\DeviceClass;
use UAMSWeb\Aether\TargetedContent\Conditions\VisitContext;

/**
 * The device condition matches the coarse class of device a user agent describes.
 *
 * @command  vendor/bin/pest tests/Integration/Conditions/DeviceTest.php
 */

/**
 * A visit context carrying only a user agent.
 *
 * @param  ?string  $userAgent  The `User-Agent` header.
 */
function visitFrom(?string $userAgent): VisitContext
{
    return new VisitContext([], null, $userAgent, null, CarbonImmutable::parse('2026-03-10 12:00', 'UTC'), []);
}

it('classifies a user agent as a phone, a tablet, a desktop or nothing', function (?string $userAgent, ?string $expected): void {
    // Expect the class the agent describes
    expect(DeviceClass::fromUserAgent($userAgent)?->value)->toBe($expected);
})->with(function (): array {
    // The cases the browser script is tested against too (tests/Js/targeted-content.test.mjs)
    $cases = json_decode((string) file_get_contents(__DIR__.'/../../Fixtures/user-agents.json'), true, flags: JSON_THROW_ON_ERROR);

    $dataset = [];
    foreach (is_array($cases) ? $cases : [] as $case) {
        $name = data_get($case, 'name');
        if (is_string($name)) {
            $dataset[$name] = [data_get($case, 'userAgent'), data_get($case, 'class')];
        }
    }

    return $dataset;
});

it('matches a visit from any of the chosen devices', function (): void {
    // Choose phones and tablets
    $condition = new Device;
    $settings = ['devices' => ['phone', 'tablet']];

    // Expect a phone and a tablet to match, and a desktop and an unknown agent not to
    expect($condition->matches(visitFrom('Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) Mobile/15E148'), $settings))->toBeTrue()
        ->and($condition->matches(visitFrom('Mozilla/5.0 (iPad; CPU OS 12_5 like Mac OS X) Mobile/15E148'), $settings))->toBeTrue()
        ->and($condition->matches(visitFrom('Mozilla/5.0 (Windows NT 10.0; Win64; x64)'), $settings))->toBeFalse()
        ->and($condition->matches(visitFrom('curl/8.7.1'), $settings))->toBeFalse()
        ->and($condition->matches(visitFrom(null), ['devices' => ['phone', 'tablet', 'desktop']]))->toBeFalse();
});

it('does not match settings that are missing or not a list', function (array $settings): void {
    // Expect no match, even for a desktop agent
    expect(new Device()->matches(visitFrom('Mozilla/5.0 (Windows NT 10.0; Win64; x64)'), stringKeyed($settings)))->toBeFalse();
})->with([
    'no settings' => [[]],
    'an empty list' => [['devices' => []]],
    'a string' => [['devices' => 'desktop']],
    'a value no class has' => [['devices' => ['Desktop', 'laptop']]],
    'a value that only loosely equals a class' => [['devices' => [true]]],
]);

it('offers the three devices as checkboxes, at least one required, and is cache safe', function (): void {
    // Read the condition's description
    $condition = new Device;

    // Expect the handle, label, field, rules and cache answer
    expect($condition->handle())->toBe('device')
        ->and(Device::HANDLE)->toBe('device')
        ->and($condition->label())->toBe('Device')
        ->and($condition->fields())->toBe(['devices' => [
            'type' => 'checkboxes',
            'display' => 'Devices',
            'instructions' => 'Match a visit from any of these. A visit whose device cannot be told matches none.',
            'inline' => true,
            'options' => ['phone' => 'Phone', 'tablet' => 'Tablet', 'desktop' => 'Desktop'],
        ]])
        ->and($condition->rules())->toBe(['devices' => ['required', 'array', 'min:1']])
        ->and(Validator::make(['devices' => ['phone']], $condition->rules())->passes())->toBeTrue()
        ->and(Validator::make(['devices' => []], $condition->rules())->passes())->toBeFalse()
        ->and($condition->cacheSafe())->toBeTrue();
});

it('gives the browser the chosen classes it can name, in class order', function (): void {
    // Expect only the known classes, each once
    expect(new Device()->browserSettings(['devices' => ['desktop', 'watch', 3, 'phone', 'phone']]))
        ->toBe(['devices' => ['phone', 'desktop']]);
});

it('gives the browser no class for a chosen value that only loosely equals one', function (): void {
    // Expect a stored `true`, which loosely equals every class name, to name none
    expect(new Device()->browserSettings(['devices' => [true]]))->toBe(['devices' => []]);
});

it('gives the browser no settings when the setting is not a list', function (array $settings): void {
    // Expect null, which the browser reads as never matching
    expect(new Device()->browserSettings(stringKeyed($settings)))->toBeNull();
})->with([
    'no settings' => [[]],
    'a string' => [['devices' => 'desktop']],
]);
