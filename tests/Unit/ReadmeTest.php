<?php

declare(strict_types=1);

/**
 * The README's stated requirements and license must follow `composer.json`,
 * which is what a Packagist or Marketplace visitor and Composer itself read.
 *
 * The add-on's README replaces the template's, and this test is what tells the
 * author what that README has to state.
 *
 * @command  vendor/bin/pest tests/Unit/ReadmeTest.php
 */

/**
 * The parsed `composer.json`.
 *
 * @return array{name: string, license?: string, require: array<string, string>} The manifest's name, license and requirements.
 */
function readmeComposerManifest(): array
{
    /** @var array{name: string, license?: string, require: array<string, string>} */
    return json_decode((string) file_get_contents(dirname(__DIR__, 2).'/composer.json'), true, flags: JSON_THROW_ON_ERROR);
}

/**
 * The README's text.
 *
 * @return string The full contents of `README.md`.
 */
function readmeText(): string
{
    return (string) file_get_contents(dirname(__DIR__, 2).'/README.md');
}

it('states the PHP floor that composer.json requires', function (): void {
    // Strip the constraint operators from the required PHP version
    $floor = ltrim(readmeComposerManifest()['require']['php'], '^>=~ ');

    // Expect the README to state that floor
    expect(readmeText())->toContain('PHP '.$floor.' or later');
});

it('states the statamic/cms floor that composer.json requires', function (): void {
    // Strip the constraint operators from the required Statamic version
    $floor = ltrim(readmeComposerManifest()['require']['statamic/cms'], '^>=~ ');

    // Expect the README to state that floor
    expect(readmeText())->toContain('Statamic '.$floor.' or later');
});

it('names the license that composer.json declares and links LICENSE', function (): void {
    // Read the declared license
    $license = readmeComposerManifest()['license'] ?? null;

    // Expect a declared license, and the README's License section to name it and point at the file
    expect($license)->toBeString()
        ->and(str_replace("\r\n", "\n", readmeText()))->toContain("## License\n\n".$license.'. See [`LICENSE`](LICENSE).');
});

it('requires the package by the name composer.json gives it', function (): void {
    expect(readmeText())->toContain('composer require '.readmeComposerManifest()['name']);
});

it('names every uams-web package composer.json requires', function (): void {
    // Read the uams-web packages the add-on requires
    $packages = array_values(array_filter(array_keys(readmeComposerManifest()['require']), static fn (string $name): bool => str_starts_with($name, 'uams-web/')));

    // Expect at least the page builder, and each one named in the README
    expect($packages)->toContain('uams-web/aether-page-builder');
    foreach ($packages as $package) {
        expect(readmeText())->toContain('`'.$package.'`');
    }
});

it('names the namespace composer.json maps to src/ in the development guide', function (): void {
    // Read the single prefix composer.json maps to src/
    /** @var array{autoload: array{psr-4: array<string, string>}} $manifest */
    $manifest = json_decode((string) file_get_contents(dirname(__DIR__, 2).'/composer.json'), true, flags: JSON_THROW_ON_ERROR);
    $prefix = (string) array_search('src/', $manifest['autoload']['psr-4'], true);

    // Expect the prefix to sit under the Aether level, and the guide to name it
    expect($prefix)->toStartWith('UAMSWeb\\Aether\\')
        ->and((string) file_get_contents(dirname(__DIR__, 2).'/docs/DEVELOPMENT.md'))
        ->toContain('this one maps `'.$prefix.'` to `src/`');
});

it('carries none of the three checks as a job of its own in ci.yml', function (): void {
    // Read the template's own workflow
    $workflow = (string) file_get_contents(dirname(__DIR__, 2).'/.github/workflows/ci.yml');

    // Expect no job under the delivered names, and no step running the delivered scripts
    expect($workflow)->not->toContain('Synced files (')
        ->and($workflow)->not->toContain('Mutation instrument (')
        ->and($workflow)->not->toContain('Registered patches (')
        ->and($workflow)->not->toContain('check-registered-patches.mjs')
        ->and($workflow)->not->toContain('check-synced-files.mjs')
        ->and($workflow)->not->toContain('check-mutation-instrument.php');
});

it('passes mutate: false and mutate-ignore: true in the ci.yml call until the add-on has code a mutator changes', function (): void {
    // Read the workflow, so a change to the call there fails here
    $workflow = (string) file_get_contents(dirname(__DIR__, 2).'/.github/workflows/ci.yml');

    // Expect the call to turn the mutation pass off and keep the annotation audit on
    expect($workflow)->toContain('mutate: false')
        ->and($workflow)->toContain('mutate-ignore: true');
});

it('links the files it points readers to, and they exist', function (): void {
    // Check each file the README points readers to
    foreach (['docs/DEVELOPMENT.md', 'docs/SUBMISSION.md'] as $path) {
        // Expect a link to the file, and the file on disk
        expect(readmeText())->toContain('('.$path.')')
            ->and(dirname(__DIR__, 2).'/'.$path)->toBeFile();
    }
});

it('links the wiki pages on the conditions, privacy and editing', function (string $page): void {
    // Expect a link to the page in the repository's wiki folder, and the page to exist
    expect(readmeText())->toContain('](docs/wiki/'.$page.')')
        ->and(dirname(__DIR__, 2).'/docs/wiki/'.$page)->toBeFile();
})->with(['Conditions.md', 'Privacy.md', 'Editing-targeted-content.md']);
