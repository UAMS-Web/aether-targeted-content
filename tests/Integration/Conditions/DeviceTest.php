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

it('classifies a user agent as a phone, a tablet, a desktop or nothing', function (?string $userAgent, ?DeviceClass $expected): void {
    // Expect the class the agent describes
    expect(DeviceClass::fromUserAgent($userAgent))->toBe($expected);
})->with([
    'iPhone Safari' => ['Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.5 Mobile/15E148 Safari/604.1', DeviceClass::Phone],
    'iPod touch' => ['Mozilla/5.0 (iPod touch; CPU iPhone OS 15_8 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/15.6 Mobile/15E148 Safari/604.1', DeviceClass::Phone],
    'Android Chrome phone' => ['Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Mobile Safari/537.36', DeviceClass::Phone],
    'Android Samsung phone' => ['Mozilla/5.0 (Linux; Android 13; SAMSUNG SM-S911B) AppleWebKit/537.36 (KHTML, like Gecko) SamsungBrowser/24.0 Chrome/117.0.0.0 Mobile Safari/537.36', DeviceClass::Phone],
    'Firefox on an Android phone' => ['Mozilla/5.0 (Android 14; Mobile; rv:127.0) Gecko/127.0 Firefox/127.0', DeviceClass::Phone],
    'Windows Phone' => ['Mozilla/5.0 (Windows Phone 10.0; Android 6.0.1; Microsoft; Lumia 950) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/52.0.2743.116 Mobile Safari/537.36 Edge/15.15063', DeviceClass::Phone],
    'Opera Mini' => ['Opera/9.80 (J2ME/MIDP; Opera Mini/9.80 (S60; SymbOS; Opera Mobi/23.348; U; en) Presto/2.5.25 Version/10.54', DeviceClass::Phone],
    'iPad, older iPadOS' => ['Mozilla/5.0 (iPad; CPU OS 12_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/12.1 Mobile/15E148 Safari/604.1', DeviceClass::Tablet],
    'Android tablet Chrome' => ['Mozilla/5.0 (Linux; Android 14; SM-X710) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Safari/537.36', DeviceClass::Tablet],
    'Firefox on an Android tablet' => ['Mozilla/5.0 (Android 14; Tablet; rv:127.0) Gecko/127.0 Firefox/127.0', DeviceClass::Tablet],
    'Kindle Fire Silk' => ['Mozilla/5.0 (Linux; Android 9; KFTRWI) AppleWebKit/537.36 (KHTML, like Gecko) Silk/126.2.1 like Chrome/126.0.6478.71 Safari/537.36', DeviceClass::Tablet],
    'Windows Chrome' => ['Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Safari/537.36', DeviceClass::Desktop],
    'Windows Edge' => ['Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Safari/537.36 Edg/126.0.2592.68', DeviceClass::Desktop],
    'Mac Safari' => ['Mozilla/5.0 (Macintosh; Intel Mac OS X 14_5) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.5 Safari/605.1.15', DeviceClass::Desktop],
    'iPad asking for desktop sites' => ['Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.5 Safari/605.1.15', DeviceClass::Desktop],
    'Linux Firefox' => ['Mozilla/5.0 (X11; Linux x86_64; rv:127.0) Gecko/20100101 Firefox/127.0', DeviceClass::Desktop],
    'ChromeOS' => ['Mozilla/5.0 (X11; CrOS x86_64 14541.0.0) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Safari/537.36', DeviceClass::Desktop],
    'no agent' => [null, null],
    'an empty agent' => ['', null],
    'a blank agent' => ['   ', null],
    'a command-line client' => ['curl/8.7.1', null],
    'a crawler that names no device' => ['Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)', null],
    'a crawler sending a phone agent' => ['Mozilla/5.0 (Linux; Android 6.0.1; Nexus 5X Build/MMB29P) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.6478.126 Mobile Safari/537.36 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)', DeviceClass::Phone],
    'Android TV' => ['Mozilla/5.0 (Linux; Android 9; SHIELD Android TV Build/PPR1.180610.011) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Safari/537.36', null],
    'Fire TV' => ['Mozilla/5.0 (Linux; Android 9; AFTKA Build/PS7633) AppleWebKit/537.36 (KHTML, like Gecko) Silk/126.3.1 like Chrome/126.0.0.0 Safari/537.36', null],
    'a Tizen smart TV' => ['Mozilla/5.0 (SMART-TV; LINUX; Tizen 6.0) AppleWebKit/537.36 (KHTML, like Gecko) 85.0.4183.93/6.0 TV Safari/537.36', null],
    'an LG webOS TV' => ['Mozilla/5.0 (Web0S; Linux/SmartTV) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/94.0.4606.128 Safari/537.36 WebAppManager', null],
    'a Chromecast' => ['Mozilla/5.0 (X11; Linux armv7l) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/114.0.0.0 Safari/537.36 CrKey/1.56.500000', null],
]);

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
