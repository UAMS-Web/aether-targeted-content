<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\TargetedContent\Fieldtypes;

use Statamic\Contracts\Auth\Role as RoleContract;
use Statamic\Facades\Role;
use Statamic\Fields\Fieldtype;
use UAMSWeb\Aether\TargetedContent\Conditions\ConditionRegistry;
use UAMSWeb\Aether\TargetedContent\Conditions\Region;

/**
 * The preview control of a Targeted Content block: choose a visit and see which row it gets.
 *
 * It holds no value. Its component reads the block's rows from the form, sends them with the
 * chosen visit to the preview endpoint and shows the answer; it never updates the field, and
 * the field processes to `null`, which a replicator leaves out of what it saves, so the chosen
 * values are never stored in the entry.
 */
class Preview extends Fieldtype
{
    /**
     * The fieldtype handle the block's fieldset references.
     *
     * @var string
     */
    protected static $handle = 'aether_targeted_content_preview';

    /**
     * The name shown in the blueprint builder's fieldtype list.
     *
     * @var string
     */
    protected static $title = 'Targeted Content Preview';

    /**
     * Keep the fieldtype out of the blueprint builder: it belongs to the block's own fieldset.
     *
     * @var bool
     */
    // A property default holds no executable line, so coverage reports it uncovered although
    // tests/Integration/BlockFieldsetTest.php pins the value.
    // @pest-mutate-ignore: FalseToTrue
    protected $selectable = false;

    /**
     * Nothing to show in the form: the control holds no value.
     *
     * @param  mixed  $data  The stored value, which is always absent.
     */
    #[\Override]
    public function preProcess($data): mixed
    {
        return null;
    }

    /**
     * Nothing to save: the chosen visit is never stored.
     *
     * @param  mixed  $data  What the form holds for the field.
     */
    #[\Override]
    public function process($data): mixed
    {
        return null;
    }

    /**
     * Nothing for a template: the control exists only in the Control Panel.
     *
     * @param  mixed  $value  The stored value.
     */
    #[\Override]
    public function augment($value): mixed
    {
        return null;
    }

    /**
     * What the control needs: the endpoint, the roles a visitor can have, whether the region
     * condition is on, the site's time zone and the current time in it.
     *
     * @return array{url: string, roles: list<array{value: string, label: string}>, region: bool, timezone: string, now: string}
     */
    #[\Override]
    public function preload(): array
    {
        // The roles, by handle and title
        $roles = [];
        foreach (Role::all() as $role) {
            $handle = $role instanceof RoleContract ? $role->handle() : null;
            if (\is_string($handle)) {
                $title = $role->title();
                $roles[] = ['value' => $handle, 'label' => \is_string($title) ? $title : $handle];
            }
        }

        $timezone = config()->string('app.timezone');

        return [
            'url' => route('statamic.cp.aether-targeted-content.preview'),
            'roles' => $roles,
            'region' => app(ConditionRegistry::class)->find(Region::HANDLE) !== null,
            'timezone' => $timezone,
            'now' => now($timezone)->format('Y-m-d\TH:i'),
        ];
    }
}
