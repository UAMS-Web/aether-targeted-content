<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Http;
use UAMSWeb\Aether\TargetedContent\Conditions\CampaignParameter;
use UAMSWeb\Aether\TargetedContent\Conditions\Condition;
use UAMSWeb\Aether\TargetedContent\Conditions\DateRange;
use UAMSWeb\Aether\TargetedContent\Conditions\Device;
use UAMSWeb\Aether\TargetedContent\Conditions\Referrer;
use UAMSWeb\Aether\TargetedContent\Conditions\Region;
use UAMSWeb\Aether\TargetedContent\Conditions\SignedIn;
use UAMSWeb\Aether\TargetedContent\Conditions\VisitContext;
use UAMSWeb\Aether\TargetedContent\Tests\Fixtures\ArchViolation;

/**
 * The add-on's code ships no debugging or process-ending call.
 *
 * `arch()` is static and reads direct references only: a class name built in a
 * string or reached by dynamic dispatch is not seen, and a passing rule says
 * nothing about behavior. A rule to keep `src/` out of the host site's `App\`
 * namespace is not here: the matcher did not report a reference to a class in
 * that namespace in this package, so such a rule could not fail.
 *
 * @command  vendor/bin/pest tests/Unit/ArchitectureTest.php
 */
arch('the add-on ships no debugging or process-ending call')
    ->expect('UAMSWeb\Aether\TargetedContent')
    ->not->toUse(['dd', 'dump', 'var_dump', 'print_r', 'ray', 'die', 'exit', 'eval'])
    ->ignoring('UAMSWeb\Aether\TargetedContent\Tests');

// Control for the call rule: the matcher sees a debugging call where one is made
arch('the call check sees a debugging call where one is made')
    ->expect(ArchViolation::class)
    ->toUse('var_dump');

arch('the visit context is a final, readonly value object')
    ->expect(VisitContext::class)
    ->toBeFinal()
    ->toBeReadonly();

arch('every shipped condition implements the condition contract')
    ->expect([DateRange::class, CampaignParameter::class, Device::class, Referrer::class, SignedIn::class, Region::class])
    ->toImplement(Condition::class);

/**
 * The network and lookup calls no condition may make: a condition reads only its visit context.
 */
const NETWORK_CALLS = [
    Http::class,
    'Illuminate\\Http\\Client',
    'GuzzleHttp',
    'Psr\\Http\\Client',
    'curl_init',
    'curl_exec',
    'file_get_contents',
    'fopen',
    'fsockopen',
    'stream_socket_client',
    'gethostbyname',
    'gethostbynamel',
    'gethostbyaddr',
    'dns_get_record',
    'checkdnsrr',
    'get_headers',
    'socket_connect',
    'geoip_country_code_by_name',
    'geoip_record_by_name',
];

arch('the conditions make no network call and look up no address')
    ->expect('UAMSWeb\\Aether\\TargetedContent\\Conditions')
    ->not->toUse(NETWORK_CALLS);

arch('the browser plans make no network call and look up no address')
    ->expect('UAMSWeb\\Aether\\TargetedContent\\Delivery')
    ->not->toUse(NETWORK_CALLS);

// Control for the network rule: the matcher sees an address lookup where one is made
arch('the network check sees an address lookup where one is made')
    ->expect(ArchViolation::class)
    ->toUse('gethostbyname');
