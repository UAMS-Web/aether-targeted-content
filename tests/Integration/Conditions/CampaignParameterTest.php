<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Validator;
use UAMSWeb\Aether\TargetedContent\Conditions\CampaignParameter;

/**
 * The campaign parameter condition matches one query parameter's value exactly.
 *
 * @command  vendor/bin/pest tests/Integration/Conditions/CampaignParameterTest.php
 */
it('matches the named parameter with the given value', function (): void {
    // Expect a match among other parameters
    expect(new CampaignParameter()->matches(visitContext(['utm_source' => 'mail', 'utm_campaign' => 'spring']), ['parameter' => 'utm_campaign', 'value' => 'spring']))->toBeTrue();
});

it('does not match a missing, different, differently cased or repeated parameter', function (array $query): void {
    // Expect no match
    expect(new CampaignParameter()->matches(visitContext($query), ['parameter' => 'utm_campaign', 'value' => 'spring']))->toBeFalse();
})->with([
    'missing' => [['utm_source' => 'spring']],
    'different value' => [['utm_campaign' => 'fall']],
    'different case' => [['utm_campaign' => 'Spring']],
    'a list' => [['utm_campaign' => ['spring']]],
]);

it('does not match settings that are missing, empty or not text', function (array $settings): void {
    // Give the query a parameter under the empty name, so an empty parameter setting could match
    $context = visitContext(['' => 'spring', 'utm_campaign' => 'spring']);

    // Expect no match
    expect(new CampaignParameter()->matches($context, stringKeyed($settings)))->toBeFalse();
})->with([
    'no settings' => [[]],
    'empty parameter' => [['parameter' => '', 'value' => 'spring']],
    'parameter not text' => [['parameter' => ['utm_campaign'], 'value' => 'spring']],
    'missing value' => [['parameter' => 'utm_campaign']],
    'missing value and missing parameter' => [['parameter' => 'utm_medium']],
    'value not text' => [['parameter' => 'utm_campaign', 'value' => ['spring']]],
]);

it('matches an empty value only when the parameter is present and empty', function (): void {
    // Evaluate an empty value against a present-but-empty parameter and a missing one
    $condition = new CampaignParameter;

    // Expect the present one to match and the missing one not to
    expect($condition->matches(visitContext(['utm_campaign' => '']), ['parameter' => 'utm_campaign', 'value' => '']))->toBeTrue()
        ->and($condition->matches(visitContext(), ['parameter' => 'utm_campaign', 'value' => '']))->toBeFalse();
});

it('offers the parameter and value as text, both required', function (): void {
    // Read the condition's description
    $condition = new CampaignParameter;

    // Expect the handle, label, both fields, and both settings required
    expect($condition->handle())->toBe('campaign_parameter')
        ->and(CampaignParameter::HANDLE)->toBe('campaign_parameter')
        ->and($condition->label())->toBe('Campaign parameter')
        ->and($condition->fields())->toBe([
            'parameter' => ['type' => 'text', 'display' => 'Parameter', 'instructions' => 'The query parameter to read, such as `utm_campaign`.'],
            'value' => ['type' => 'text', 'display' => 'Value', 'instructions' => 'The value it must have, exactly.'],
        ])
        ->and($condition->rules())->toBe(['parameter' => ['required', 'string'], 'value' => ['required', 'string']])
        ->and(Validator::make(['parameter' => 'utm_campaign', 'value' => 'spring'], $condition->rules())->passes())->toBeTrue()
        ->and(Validator::make(['parameter' => 'utm_campaign'], $condition->rules())->passes())->toBeFalse()
        ->and($condition->cacheSafe())->toBeTrue();
});

it('gives the browser the parameter and the value', function (): void {
    // Expect both, and nothing else
    expect(new CampaignParameter()->browserSettings(['parameter' => 'utm_campaign', 'value' => 'spring', 'other' => 'x']))
        ->toBe(['parameter' => 'utm_campaign', 'value' => 'spring']);
});

it('gives the browser no settings when either is not filled in', function (array $settings): void {
    // Expect null, which the browser reads as never matching
    expect(new CampaignParameter()->browserSettings(stringKeyed($settings)))->toBeNull();
})->with([
    'no settings' => [[]],
    'an empty parameter' => [['parameter' => '', 'value' => 'spring']],
    'a value that is not text' => [['parameter' => 'utm_campaign', 'value' => ['spring']]],
]);
