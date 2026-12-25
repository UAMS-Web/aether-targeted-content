<?php

declare(strict_types=1);

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Testing\TestResponse;
use Statamic\Auth\File\User as FileUser;
use Statamic\Contracts\Auth\Role as RoleContract;
use Statamic\Facades\Fieldset;
use Statamic\Facades\Role;
use Statamic\Facades\User;
use Statamic\Fields\Field;
use Symfony\Component\HttpFoundation\Response;
use UAMSWeb\Aether\TargetedContent\Conditions\CampaignParameter;
use UAMSWeb\Aether\TargetedContent\Conditions\ConditionRegistry;
use UAMSWeb\Aether\TargetedContent\Conditions\DateRange;
use UAMSWeb\Aether\TargetedContent\Conditions\Device;
use UAMSWeb\Aether\TargetedContent\Conditions\DeviceClass;
use UAMSWeb\Aether\TargetedContent\Conditions\Referrer;
use UAMSWeb\Aether\TargetedContent\Conditions\Region;
use UAMSWeb\Aether\TargetedContent\Conditions\SignedIn;
use UAMSWeb\Aether\TargetedContent\Fieldtypes\Preview;
use UAMSWeb\Aether\TargetedContent\Preview\RowExplainer;
use UAMSWeb\Aether\TargetedContent\Preview\SimulatedVisit;
use UAMSWeb\Aether\TargetedContent\ServiceProvider;

/**
 * The Control Panel preview of a block as a chosen visitor: which row the visit gets, and why,
 * with nothing stored.
 *
 * @command  vendor/bin/pest tests/Integration/Preview/PreviewEndpointTest.php
 */

/**
 * An unsaved super user, signed in to the Control Panel.
 */
function previewEditor(): Authenticatable
{
    $user = User::make();
    if (! $user instanceof FileUser) {
        throw new LogicException('The test application does not store users in files.');
    }

    $user->id('editor-1');
    $user->email('editor@example.test');
    $user->makeSuper();

    return $user;
}

/**
 * A stored condition entry.
 *
 * @param  string  $type  The condition's handle.
 * @param  array<string, mixed>  $settings  The condition's settings.
 * @param  bool  $enabled  Whether the editor left it on.
 * @return array<string, mixed>
 */
function previewCondition(string $type, array $settings = [], bool $enabled = true): array
{
    return ['id' => 'c-'.$type.'-'.md5(serialize($settings)), 'type' => $type, 'enabled' => $enabled, ...$settings];
}

/**
 * A stored variant row.
 *
 * @param  string  $label  The row's label.
 * @param  list<array<string, mixed>>  $conditions  The row's condition entries.
 * @param  string  $match  `all` or `any`.
 * @param  bool  $enabled  Whether the editor left it on.
 * @return array<string, mixed>
 */
function previewRow(string $label, array $conditions, string $match = 'all', bool $enabled = true): array
{
    return ['id' => 'v-'.$label, 'type' => 'variant', 'enabled' => $enabled, 'label' => $label, 'match' => $match, 'conditions' => $conditions];
}

/**
 * Stored rows as the Control Panel form holds them: preprocessed by the block's variants field.
 *
 * @param  array<array-key, array<string, mixed>>  $rows  The stored rows.
 * @return array<array-key, mixed>
 */
function asTheFormHoldsThem(array $rows): array
{
    $field = Fieldset::find('aether-targeted-content::'.ServiceProvider::BLOCK)?->fields()->get('variants');
    if (! $field instanceof Field) {
        throw new LogicException('The block fieldset has no variants field.');
    }

    $field->setValue($rows);
    $preprocessed = $field->preProcess();
    $held = $preprocessed instanceof Field ? $preprocessed->value() : null;
    if (! is_array($held)) {
        throw new LogicException('The variants field did not preprocess to a list.');
    }

    return $held;
}

/**
 * Ask the preview endpoint as a signed-in editor.
 *
 * @param  array<array-key, array<string, mixed>>  $rows  The stored rows, sent as the form holds them.
 * @param  array<array-key, mixed>  $visit  The simulated visit, over a 2027-03-15 09:00 visit with nothing else.
 * @return TestResponse<Response>
 */
function askPreview(array $rows, array $visit = []): TestResponse
{
    return test()->actingAs(previewEditor())->postJson(route('statamic.cp.aether-targeted-content.preview'), [
        'rows' => asTheFormHoldsThem($rows),
        'visit' => ['at' => '2027-03-15T09:00', ...$visit],
    ]);
}

/**
 * One key of each explained row.
 *
 * @param  TestResponse<Response>  $response  The preview's answer.
 * @param  string  $key  The key.
 * @return list<mixed>
 */
function explained(TestResponse $response, string $key): array
{
    $rows = $response->json('rows');

    return array_values(array_map(static fn (mixed $row): mixed => is_array($row) ? ($row[$key] ?? null) : null, is_array($rows) ? $rows : []));
}

/**
 * A March row and a June row, each with a date range.
 *
 * @return list<array<string, mixed>>
 */
function seasonRows(): array
{
    return [
        previewRow('March', [previewCondition(DateRange::HANDLE, ['start' => '2027-03-01 00:00', 'end' => '2027-03-31 23:59'])]),
        previewRow('June', [previewCondition(DateRange::HANDLE, ['start' => '2027-06-01 00:00', 'end' => '2027-06-30 23:59'])]),
    ];
}

it('shows the row whose date range holds the chosen date as the match', function (string $at, ?int $shown, array $statuses): void {
    $response = askPreview(seasonRows(), ['at' => $at])->assertOk();

    // Expect the row in range shown and the other not matching
    expect($response->json('shown'))->toBe($shown)
        ->and($response->json('path'))->toBe('browser')
        ->and(explained($response, 'label'))->toBe(['March', 'June'])
        ->and(explained($response, 'status'))->toBe($statuses);
})->with([
    'in March' => ['2027-03-15T09:00', 0, ['shown', 'no_match']],
    'in June' => ['2027-06-15T09:00', 1, ['no_match', 'shown']],
    'the last minute of March' => ['2027-03-31T23:59', 0, ['shown', 'no_match']],
]);

it('shows the default content when no row matches, naming the date range as what failed', function (): void {
    $response = askPreview(seasonRows(), ['at' => '2027-05-01T12:00'])->assertOk();

    // Expect no row shown, and each row's first failing condition named
    expect($response->json('shown'))->toBeNull()
        ->and(explained($response, 'status'))->toBe(['no_match', 'no_match'])
        ->and(explained($response, 'first_failing'))->toBe(['Date range', 'Date range']);
});

it('names the first condition that fails in a row that does not match, under either combinator', function (string $match, array $results, string $failing): void {
    // A campaign that matches, then a device and a referrer that do not
    $row = previewRow('Spring', [
        previewCondition(CampaignParameter::HANDLE, ['parameter' => 'utm_campaign', 'value' => $results[0] ? 'spring' : 'autumn']),
        previewCondition(Device::HANDLE, ['devices' => ['tablet']]),
        previewCondition(SignedIn::HANDLE, ['state' => 'signed_in']),
    ], $match);

    $response = askPreview([$row], ['campaign_parameter' => 'utm_campaign', 'campaign_value' => 'spring', 'device' => 'phone']);

    // Expect each condition's result in order, and the first that failed named
    expect(explained($response, 'status'))->toBe(['no_match'])
        ->and($response->json('rows.0.match'))->toBe($match)
        ->and(array_column((array) $response->json('rows.0.conditions'), 'matched'))->toBe($results)
        ->and(array_column((array) $response->json('rows.0.conditions'), 'label'))->toBe(['Campaign parameter', 'Device', 'Signed-in state'])
        ->and($response->json('rows.0.first_failing'))->toBe($failing);
})->with([
    'all, after one that matches' => ['all', [true, false, false], 'Device'],
    'any, none matching' => ['any', [false, false, false], 'Campaign parameter'],
]);

it('names no failing condition in a row that matches, or one shown below an earlier match', function (): void {
    $rows = [
        previewRow('First', [previewCondition(Device::HANDLE, ['devices' => ['phone']])]),
        previewRow('Second', [previewCondition(Device::HANDLE, ['devices' => ['phone', 'tablet']])], 'any'),
        previewRow('Everyone', []),
    ];

    $response = askPreview($rows, ['device' => 'phone']);

    // Expect the first shown, the later matches not reached, and nothing failing in any of them
    expect(explained($response, 'status'))->toBe(['shown', 'not_reached', 'not_reached'])
        ->and(explained($response, 'first_failing'))->toBe([null, null, null])
        ->and($response->json('rows.2.conditions'))->toBe([]);
});

it('decides a block with a row that needs the server on the server path, reading the simulated sign-in and roles', function (array $visit, array $statuses): void {
    $rows = [
        previewRow('Editors', [previewCondition(SignedIn::HANDLE, ['state' => SignedIn::ROLES, 'roles' => ['editor']])]),
        previewRow('Members', [previewCondition(SignedIn::HANDLE, ['state' => SignedIn::SIGNED_IN])]),
        previewRow('Guests', [previewCondition(SignedIn::HANDLE, ['state' => SignedIn::SIGNED_OUT])]),
    ];

    $response = askPreview($rows, $visit);

    // Expect the server path, and the row the visit's sign-in selects
    expect($response->json('path'))->toBe('server')
        ->and(explained($response, 'status'))->toBe($statuses);
})->with([
    'a guest' => [[], ['no_match', 'no_match', 'shown']],
    'a guest given roles' => [['roles' => ['editor']], ['no_match', 'no_match', 'shown']],
    'signed in' => [['signed_in' => true], ['no_match', 'shown', 'no_match']],
    'signed in as an editor' => [['signed_in' => true, 'roles' => ['editor']], ['shown', 'not_reached', 'no_match']],
]);

it('leaves out a row its path refuses, as the page does', function (): void {
    // A referrer row the browser has no code for, on a block with no server row
    $rows = [
        previewRow('From Google', [previewCondition(Referrer::HANDLE, ['hosts' => ['google.com'], 'match' => Referrer::DOMAIN])]),
        previewRow('Everyone', []),
    ];

    $response = askPreview($rows, ['referrer' => 'www.google.com']);

    // Expect the referrer row left out although its condition matches, and the next one shown
    expect(explained($response, 'status'))->toBe(['left_out', 'shown'])
        ->and($response->json('rows.0.conditions.0.matched'))->toBeTrue()
        ->and($response->json('rows.0.first_failing'))->toBeNull();
});

it('reads a referrer host, or a full address, as where the visit came from', function (string $referrer, bool $matched): void {
    // Put the block on the server path, which decides the referrer
    $rows = [previewRow('From Google', [
        previewCondition(Referrer::HANDLE, ['hosts' => ['google.com'], 'match' => Referrer::DOMAIN]),
        previewCondition(SignedIn::HANDLE, ['state' => SignedIn::SIGNED_OUT]),
    ])];

    $response = askPreview($rows, ['referrer' => $referrer]);

    // Expect the referrer read as the visit's
    expect($response->json('rows.0.conditions.0.matched'))->toBe($matched);
})->with([
    'a host' => ['news.google.com', true],
    'a full address' => ['https://www.google.com/search?q=x', true],
    'another host' => ['bing.com', false],
    'none' => ['', false],
]);

it('notes a condition that is not registered or is turned off, which never matches', function (): void {
    config(['aether-targeted-content.conditions.disabled' => [Device::HANDLE]]);
    $rows = [previewRow('Phones', [previewCondition(Device::HANDLE, ['devices' => ['phone']])])];

    $response = askPreview($rows, ['device' => 'phone']);

    // Expect the turned-off condition named by its handle, not matching, with a note
    expect($response->json('rows.0.conditions.0'))->toBe([
        'label' => Device::HANDLE,
        'matched' => false,
        'note' => 'This condition is not registered or is turned off, so it never matches.',
    ]);
});

it('skips rows and conditions the editor turned off', function (): void {
    $rows = [
        previewRow('Off', [], 'all', false),
        previewRow('Phones', [
            previewCondition(Device::HANDLE, ['devices' => ['phone']]),
            previewCondition(Device::HANDLE, ['devices' => ['desktop']], false),
        ]),
    ];

    $response = askPreview($rows, ['device' => 'phone']);

    // Expect the turned-off row absent and the turned-off condition not listed
    expect(explained($response, 'label'))->toBe(['Phones'])
        ->and(explained($response, 'status'))->toBe(['shown'])
        ->and((array) $response->json('rows.0.conditions'))->toHaveCount(1);
});

it('reads a chosen country and subdivision for the region condition', function (array $visit, bool $matched): void {
    config(['aether-targeted-content.region.country_header' => 'CF-IPCountry']);
    ServiceProvider::registerConditions(app(ConditionRegistry::class));
    $rows = [previewRow('Arkansas', [previewCondition(Region::HANDLE, ['countries' => ['USA'], 'subdivisions' => ['US-AR']])])];

    $response = askPreview($rows, $visit);

    // Expect the region read from the chosen codes
    expect($response->json('rows.0.conditions.0.matched'))->toBe($matched);
})->with([
    'Arkansas' => [['country' => 'US', 'subdivision' => 'AR'], true],
    'Texas' => [['country' => 'US', 'subdivision' => 'TX'], false],
    'no country' => [[], false],
]);

it('labels an unlabelled row by its position in the form, turned-off rows counted', function (): void {
    $rows = [previewRow('', []), previewRow('Off', [], 'all', false), previewRow('', [])];

    $response = askPreview($rows);

    expect(explained($response, 'label'))->toBe(['Variant 1', 'Variant 3'])
        ->and(explained($response, 'index'))->toBe([0, 2])
        ->and(explained($response, 'status'))->toBe(['shown', 'not_reached'])
        ->and($response->json('shown'))->toBe(0);
});

it('reads a signed-in value the boolean rule accepts as signed in', function (mixed $signedIn, string $status): void {
    $rows = [previewRow('Members', [previewCondition(SignedIn::HANDLE, ['state' => SignedIn::SIGNED_IN])])];

    expect(askPreview($rows, ['signed_in' => $signedIn])->json('rows.0.status'))->toBe($status);
})->with([
    'true' => [true, 'shown'],
    'one' => [1, 'shown'],
    'the text one' => ['1', 'shown'],
    'false' => [false, 'no_match'],
    'zero' => [0, 'no_match'],
    'the text zero' => ['0', 'no_match'],
]);

it('stores nothing: no session value, no cookie and no saved data carries the chosen visit', function (): void {
    test()->actingAs(previewEditor());

    $response = test()->postJson(route('statamic.cp.aether-targeted-content.preview'), [
        'rows' => asTheFormHoldsThem([previewRow('Phones', [previewCondition(Device::HANDLE, ['devices' => ['phone']])])]),
        'visit' => ['at' => '2027-03-15T09:00', 'device' => 'phone', 'referrer' => 'marker-referrer.example', 'campaign_parameter' => 'marker_parameter', 'campaign_value' => 'marker-value'],
    ])->assertOk();

    // Expect no session value to carry any of the chosen values; the Control Panel's own
    // middleware writes keys of its own on every request, such as the last activity
    $serialized = serialize(session()->all());
    expect($serialized)->not->toContain('marker')
        ->and($serialized)->not->toContain('2027-03-15');

    // Expect no cookie but Laravel's session and request-forgery cookies, and, decrypted, none of the chosen values in them
    $cookies = $response->headers->getCookies();
    expect($cookies)->not->toBeEmpty();
    foreach ($cookies as $cookie) {
        $decrypted = Crypt::decrypt((string) $cookie->getValue(), false);
        expect($cookie->getName())->toBeIn([config('session.cookie'), 'XSRF-TOKEN'])
            ->and(is_string($decrypted) ? $decrypted : '')->not->toBe('')
            ->and($decrypted)->not->toContain('marker');
    }

    // Expect the answer itself to be the one place the visit shows
    expect($response->json('rows.0.status'))->toBe('shown');
});

it('refuses a visit it cannot read, naming the field', function (array $visit, string $field): void {
    test()->actingAs(previewEditor())
        ->postJson(route('statamic.cp.aether-targeted-content.preview'), ['rows' => [], 'visit' => $visit])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(["visit.{$field}"]);
})->with([
    'no date' => [['device' => 'phone'], 'at'],
    'a date it cannot read' => [['at' => 'not a date'], 'at'],
    'an unknown device' => [['at' => '2027-03-15T09:00', 'device' => 'watch'], 'device'],
    'roles that are not a list' => [['at' => '2027-03-15T09:00', 'roles' => 'editor'], 'roles'],
    'a role that is not text' => [['at' => '2027-03-15T09:00', 'roles' => [['editor']]], 'roles.0'],
    'a signed-in value that is not a yes or no' => [['at' => '2027-03-15T09:00', 'signed_in' => 'maybe'], 'signed_in'],
    'a referrer that is not text' => [['at' => '2027-03-15T09:00', 'referrer' => ['a.example']], 'referrer'],
    'a referrer too long' => [['at' => '2027-03-15T09:00', 'referrer' => str_repeat('a', 256)], 'referrer'],
    'a campaign parameter that is not text' => [['at' => '2027-03-15T09:00', 'campaign_parameter' => ['utm']], 'campaign_parameter'],
    'a campaign parameter too long' => [['at' => '2027-03-15T09:00', 'campaign_parameter' => str_repeat('a', 256)], 'campaign_parameter'],
    'a campaign value that is not text' => [['at' => '2027-03-15T09:00', 'campaign_value' => ['spring']], 'campaign_value'],
    'a campaign value too long' => [['at' => '2027-03-15T09:00', 'campaign_value' => str_repeat('a', 256)], 'campaign_value'],
    'a country that is not text' => [['at' => '2027-03-15T09:00', 'country' => ['US']], 'country'],
    'a country longer than two letters' => [['at' => '2027-03-15T09:00', 'country' => 'USA'], 'country'],
    'a subdivision that is not text' => [['at' => '2027-03-15T09:00', 'subdivision' => ['US-AR']], 'subdivision'],
    'a subdivision longer than six characters' => [['at' => '2027-03-15T09:00', 'subdivision' => 'US-'.str_repeat('A', 4)], 'subdivision'],
]);

it('refuses a request with no visit, or a visit that is not a set of values, naming it', function (array $body): void {
    test()->actingAs(previewEditor())
        ->postJson(route('statamic.cp.aether-targeted-content.preview'), ['rows' => [], ...$body])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['visit']);
})->with([
    'no visit' => [[]],
    'a visit that is text' => [['visit' => 'tomorrow']],
]);

it('accepts every optional value left empty, and a value at its longest', function (): void {
    $visit = ['at' => '2027-03-15T09:00', 'device' => null, 'referrer' => null, 'campaign_parameter' => null, 'campaign_value' => null, 'country' => null, 'subdivision' => null];

    test()->actingAs(previewEditor())
        ->postJson(route('statamic.cp.aether-targeted-content.preview'), ['rows' => [], 'visit' => $visit])
        ->assertOk();
    test()->actingAs(previewEditor())
        ->postJson(route('statamic.cp.aether-targeted-content.preview'), ['rows' => [], 'visit' => ['at' => '2027-03-15T09:00', 'referrer' => str_repeat('a', 255), 'campaign_parameter' => str_repeat('a', 255), 'campaign_value' => str_repeat('a', 255), 'country' => 'US', 'subdivision' => 'US-ARK']])
        ->assertOk();
});

it('refuses rows it cannot read, naming them', function (array $body, string $field): void {
    test()->actingAs(previewEditor())
        ->postJson(route('statamic.cp.aether-targeted-content.preview'), ['visit' => ['at' => '2027-03-15T09:00'], ...$body])
        ->assertUnprocessable()
        ->assertJsonValidationErrors([$field]);
})->with([
    'no rows' => [[], 'rows'],
    'rows that are text' => [['rows' => 'all of them'], 'rows'],
    'a row that is text' => [['rows' => ['a row']], 'rows.0'],
    'a row type that is not text' => [['rows' => [['type' => ['variant']]]], 'rows.0.type'],
]);

it('explains raw rows: a row and a condition with no enabled key count as on, and a broken entry is skipped, not the rest', function (): void {
    $phone = ['type' => Device::HANDLE, 'devices' => ['phone']];
    $rows = [
        ['label' => '', 'match' => 'all', 'conditions' => [['type' => Device::HANDLE, 'enabled' => false, 'devices' => ['desktop']], 'not an entry', ['devices' => ['phone']], $phone]],
        ['label' => 'Later', 'match' => 'all', 'conditions' => [$phone]],
    ];

    $answer = app(RowExplainer::class)->explain($rows, SimulatedVisit::context(['at' => '2027-03-15T09:00', 'device' => 'phone']));

    expect($answer)->toBe([
        'path' => 'browser',
        'shown' => null,
        'rows' => [
            [
                'index' => 0,
                'label' => 'Variant 1',
                'status' => 'left_out',
                'match' => 'all',
                'conditions' => [
                    ['label' => 'Unknown condition', 'matched' => false, 'note' => 'This condition is not registered or is turned off, so it never matches.'],
                    ['label' => 'Device', 'matched' => true, 'note' => null],
                ],
                'first_failing' => null,
            ],
            [
                'index' => 1,
                'label' => 'Later',
                'status' => 'shown',
                'match' => 'all',
                'conditions' => [['label' => 'Device', 'matched' => true, 'note' => null]],
                'first_failing' => null,
            ],
        ],
    ]);
});

it('refuses a row with no set type, naming it', function (): void {
    test()->actingAs(previewEditor())
        ->postJson(route('statamic.cp.aether-targeted-content.preview'), ['rows' => [['label' => 'No type']], 'visit' => ['at' => '2027-03-15T09:00']])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['rows.0.type']);
});

it('answers an empty list of rows with no row shown', function (): void {
    $response = askPreview([]);

    expect($response->json())->toBe(['path' => 'browser', 'shown' => null, 'rows' => []]);
});

it('refuses a visitor who is not signed in to the Control Panel', function (): void {
    test()->postJson(route('statamic.cp.aether-targeted-content.preview'), ['rows' => [], 'visit' => ['at' => '2027-03-15T09:00']])
        ->assertUnauthorized();
});

it('reads a time in the site time zone, as a date condition does', function (): void {
    config(['app.timezone' => 'America/Chicago']);
    $context = SimulatedVisit::context(['at' => '2027-03-15T09:00']);

    expect($context->now->toIso8601String())->toBe('2027-03-15T09:00:00-05:00');
});

it('gives each device class a user agent read as that class, and no user agent when none is chosen', function (): void {
    expect(array_map(DeviceClass::fromUserAgent(...), SimulatedVisit::USER_AGENTS))
        ->toBe(['phone' => DeviceClass::Phone, 'tablet' => DeviceClass::Tablet, 'desktop' => DeviceClass::Desktop])
        ->and(SimulatedVisit::context(['at' => '2027-03-15T09:00'])->userAgent)->toBeNull()
        ->and(SimulatedVisit::context(['at' => '2027-03-15T09:00', 'device' => 'tablet'])->userAgent)->toBe(SimulatedVisit::USER_AGENTS['tablet']);
});

it('builds the visit from the chosen values, and only those', function (): void {
    $context = SimulatedVisit::context([
        'at' => '2027-03-15T09:00',
        'referrer' => ' google.com ',
        'signed_in' => true,
        'roles' => ['editor', 'editor', 7, 'author'],
        'campaign_parameter' => 'utm_campaign',
        'campaign_value' => ' spring ',
        'country' => 'US',
        'subdivision' => 'AR',
    ]);

    expect($context->query)->toBe(['utm_campaign' => 'spring'])
        ->and($context->referrer)->toBe('https://google.com/')
        ->and($context->signedIn)->toBeTrue()
        ->and($context->roles)->toBe(['editor', 'author'])
        ->and($context->country)->toBe('US')
        ->and($context->subdivision)->toBe('AR');
});

it('reads a guest, a campaign value with no parameter and empty values as absent', function (): void {
    $context = SimulatedVisit::context(['at' => '2027-03-15T09:00', 'signed_in' => false, 'roles' => ['editor'], 'campaign_value' => 'spring', 'country' => ' ', 'referrer' => '']);

    expect($context->query)->toBe([])
        ->and($context->signedIn)->toBeFalse()
        ->and($context->roles)->toBe([])
        ->and($context->country)->toBeNull()
        ->and($context->referrer)->toBeNull();
});

it('reads a campaign parameter with no value as an empty value', function (): void {
    expect(SimulatedVisit::context(['at' => '2027-03-15T09:00', 'campaign_parameter' => 'ref'])->query)->toBe(['ref' => '']);
});

it('preloads the endpoint, the roles, whether the region condition is on, and the time in the site time zone', function (bool $region): void {
    Carbon::setTestNow('2027-03-15 15:04:00 UTC');
    config(['app.timezone' => 'America/Chicago']);
    if ($region) {
        config(['aether-targeted-content.region.country_header' => 'CF-IPCountry']);
        ServiceProvider::registerConditions(app(ConditionRegistry::class));
    }

    // The roles, without writing the shared roles file: titled, titled by default, untitled, and not a role
    $untitled = Mockery::mock(RoleContract::class);
    $untitled->allows('handle')->andReturn('untitled');
    $untitled->allows('title')->andReturn(null);
    $roles = collect([Role::make('editor')->title('Editor'), Role::make('ghost'), $untitled, 'not a role']);
    Role::shouldReceive('all')->andReturn($roles);
    $fieldtype = new Field('preview', ['type' => 'aether_targeted_content_preview'])->fieldtype();
    if (! $fieldtype instanceof Preview) {
        throw new LogicException('The preview field did not resolve its fieldtype.');
    }

    expect($fieldtype->preload())->toBe([
        'url' => route('statamic.cp.aether-targeted-content.preview'),
        'roles' => [['value' => 'editor', 'label' => 'Editor'], ['value' => 'ghost', 'label' => 'Ghost'], ['value' => 'untitled', 'label' => 'untitled']],
        'region' => $region,
        'timezone' => 'America/Chicago',
        'now' => '2027-03-15T10:04',
    ]);
})->with(['region on' => [true], 'region off' => [false]]);
