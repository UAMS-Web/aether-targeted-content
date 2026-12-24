<?php

declare(strict_types=1);

use Illuminate\Translation\ArrayLoader;
use Illuminate\Translation\PotentiallyTranslatedString;
use Illuminate\Translation\Translator;
use UAMSWeb\Aether\TargetedContent\Rules\NoNestedTargetedContent;
use UAMSWeb\Aether\TargetedContent\ServiceProvider;

it('finds a Targeted Content set at any depth', function (mixed $value, bool $expected): void {
    expect(NoNestedTargetedContent::contains($value))->toBe($expected);
})->with([
    'not an array' => ['uamsweb_block_targeted_content', false],
    'an empty list' => [[], false],
    'another block' => [[['type' => 'uamsweb_block_content', 'body' => 'x']], false],
    'the block at the top' => [[['type' => ServiceProvider::BLOCK]], true],
    'the block after another' => [[['type' => 'uamsweb_block_content'], ['type' => ServiceProvider::BLOCK]], true],
    "the block inside another block's replicator" => [[['type' => 'uamsweb_block_stacked', 'items' => [['type' => 'column', 'blocks' => [['type' => ServiceProvider::BLOCK]]]]]], true],
    'the handle as a value that is not a type' => [[['type' => 'uamsweb_block_content', 'body' => ServiceProvider::BLOCK]], false],
]);

it('fails with a message naming the problem, and passes a value without the block', function (): void {
    $messages = [];
    $fail = function (string $message) use (&$messages): PotentiallyTranslatedString {
        $messages[] = $message;

        return new PotentiallyTranslatedString($message, new Translator(new ArrayLoader, 'en'));
    };

    (new NoNestedTargetedContent)->validate('content', [['type' => 'uamsweb_block_content']], $fail);
    $passed = $messages;
    (new NoNestedTargetedContent)->validate('content', [['type' => ServiceProvider::BLOCK]], $fail);

    expect($passed)->toBe([])
        ->and($messages)->toBe(['A Targeted Content block cannot be placed inside another Targeted Content block. Remove it from this content.']);
});
