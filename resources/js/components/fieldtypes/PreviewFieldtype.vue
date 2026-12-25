<!--
 * The Targeted Content block's preview: choose a visit and see which variant it gets, and why.
 *
 * The visit is chosen with plain form controls, each labelled, and sent with the block's variants
 * as they are in the form (unsaved changes included, content left out) to the preview endpoint.
 * The answer lists each variant: shown, matching but below the one shown, not matching (naming the
 * first condition that failed) or left out of the page, with each condition's result. The chosen
 * values live only in this component: it never calls `update()`, so nothing is saved with the entry,
 * and it writes no cookie or storage. The result is announced through a polite live region.
 -->
<template>
    <div class="aether-tc-preview">
        <fieldset class="aether-tc-preview__visit">
            <legend class="aether-tc-preview__legend">{{ __('The visit') }}</legend>

            <div class="aether-tc-preview__field">
                <label :for="elementId('at')">{{ __('Date and time') }}</label>
                <input :id="elementId('at')" v-model="visit.at" type="datetime-local" :aria-describedby="elementId('at-help')" />
                <p :id="elementId('at-help')" class="aether-tc-preview__help">{{ __('In the site\'s time zone, :zone.', { zone: meta.timezone }) }}</p>
            </div>

            <div class="aether-tc-preview__field">
                <label :for="elementId('device')">{{ __('Device') }}</label>
                <select :id="elementId('device')" v-model="visit.device">
                    <option value="">{{ __('Cannot be told') }}</option>
                    <option value="phone">{{ __('Phone') }}</option>
                    <option value="tablet">{{ __('Tablet') }}</option>
                    <option value="desktop">{{ __('Desktop') }}</option>
                </select>
            </div>

            <div class="aether-tc-preview__field">
                <label :for="elementId('referrer')">{{ __('Came from (referrer host)') }}</label>
                <input :id="elementId('referrer')" v-model="visit.referrer" type="text" :placeholder="__('google.com')" :aria-describedby="elementId('referrer-help')" />
                <p :id="elementId('referrer-help')" class="aether-tc-preview__help">{{ __('Leave empty for a visit with no referrer.') }}</p>
            </div>

            <div class="aether-tc-preview__field">
                <input :id="elementId('signed-in')" v-model="visit.signed_in" type="checkbox" />
                <label :for="elementId('signed-in')">{{ __('Signed in') }}</label>
            </div>

            <fieldset v-if="visit.signed_in && roles.length" class="aether-tc-preview__roles">
                <legend>{{ __('Roles') }}</legend>
                <div v-for="role in roles" :key="role.value" class="aether-tc-preview__field">
                    <input :id="elementId(`role-${role.value}`)" v-model="visit.roles" type="checkbox" :value="role.value" />
                    <label :for="elementId(`role-${role.value}`)">{{ role.label }}</label>
                </div>
            </fieldset>

            <div class="aether-tc-preview__field">
                <label :for="elementId('campaign-parameter')">{{ __('Campaign parameter') }}</label>
                <input :id="elementId('campaign-parameter')" v-model="visit.campaign_parameter" type="text" :placeholder="__('utm_campaign')" :aria-describedby="elementId('campaign-help')" />
            </div>

            <div class="aether-tc-preview__field">
                <label :for="elementId('campaign-value')">{{ __('Campaign value') }}</label>
                <input :id="elementId('campaign-value')" v-model="visit.campaign_value" type="text" :aria-describedby="elementId('campaign-help')" />
                <p :id="elementId('campaign-help')" class="aether-tc-preview__help">{{ __('The query parameter in the address of the visit, and its value.') }}</p>
            </div>

            <template v-if="meta.region">
                <div class="aether-tc-preview__field">
                    <label :for="elementId('country')">{{ __('Country code') }}</label>
                    <input :id="elementId('country')" v-model="visit.country" type="text" maxlength="2" :placeholder="__('US')" :aria-describedby="elementId('region-help')" />
                </div>

                <div class="aether-tc-preview__field">
                    <label :for="elementId('subdivision')">{{ __('Subdivision code') }}</label>
                    <input :id="elementId('subdivision')" v-model="visit.subdivision" type="text" maxlength="6" :placeholder="__('AR')" :aria-describedby="elementId('region-help')" />
                    <p :id="elementId('region-help')" class="aether-tc-preview__help">{{ __('Two-letter ISO country code, and the state or province code, as the site\'s country headers send them.') }}</p>
                </div>
            </template>
        </fieldset>

        <button type="button" class="aether-tc-preview__button" data-action="preview" :disabled="loading" @click="preview">
            {{ loading ? __('Checking…') : __('Show which variant this visit gets') }}
        </button>

        <div class="aether-tc-preview__result" role="status" aria-live="polite">
            <p v-if="error" class="aether-tc-preview__error">{{ error }}</p>
            <p v-else-if="result" class="aether-tc-preview__summary">{{ summary }}</p>
        </div>

        <ol v-if="result && !error" class="aether-tc-preview__rows">
            <li v-for="row in result.rows" :key="row.index" class="aether-tc-preview__row" :data-status="row.status">
                <p class="aether-tc-preview__row-title">
                    <strong>{{ row.label }}</strong>: {{ statusText(row) }}
                </p>
                <ul v-if="row.conditions.length" class="aether-tc-preview__conditions">
                    <li v-for="(condition, index) in row.conditions" :key="index" :data-matched="condition.matched ? 'yes' : 'no'">
                        {{ condition.label }}: {{ condition.matched ? __('matches') : __('does not match') }}<template v-if="condition.note"> ({{ condition.note }})</template>
                    </li>
                </ul>
                <p v-else class="aether-tc-preview__help">{{ __('No conditions, so it always matches.') }}</p>
            </li>
        </ol>
    </div>
</template>

<script>
import { FieldtypeMixin as Fieldtype } from '@statamic/cms';
import { injectPublishContext } from '@statamic/cms/ui';

let instances = 0;

export default {
    mixins: [Fieldtype],

    setup() {
        return { publish: injectPublishContext() };
    },

    data() {
        instances += 1;

        return {
            uid: `aether-tc-preview-${instances}`,
            visit: {
                at: this.meta?.now ?? '',
                device: '',
                referrer: '',
                signed_in: false,
                roles: [],
                campaign_parameter: '',
                campaign_value: '',
                country: '',
                subdivision: '',
            },
            loading: false,
            result: null,
            error: null,
        };
    },

    computed: {
        roles() {
            return Array.isArray(this.meta?.roles) ? this.meta.roles : [];
        },

        /** The block's variants as they are in the form, read beside this field. */
        rows() {
            const path = this.fieldPathPrefix ? `${this.fieldPathPrefix}.variants` : 'variants';
            const rows = path.split('.').reduce((value, key) => (value == null ? undefined : value[key]), this.publish?.values?.value);

            return Array.isArray(rows) ? rows.map(({ content, ...row }) => row) : [];
        },

        summary() {
            const shown = this.result.rows.find((row) => row.status === 'shown');

            return shown
                ? this.__('This visit gets the variant “:label”.', { label: shown.label })
                : this.__('No variant matches this visit, so it gets the default content.');
        },
    },

    methods: {
        elementId(name) {
            return `${this.uid}-${name}`;
        },

        statusText(row) {
            switch (row.status) {
                case 'shown':
                    return this.__('shown, the first variant that matches');
                case 'not_reached':
                    return this.__('matches, but a variant above it is shown');
                case 'left_out':
                    return this.__('left out of the page, because a condition in it cannot be delivered on this block\'s path');
                default:
                    return row.first_failing
                        ? this.__('does not match; the first condition that fails is :condition', { condition: row.first_failing })
                        : this.__('does not match');
            }
        },

        async preview() {
            this.loading = true;
            this.error = null;

            try {
                const response = await this.$axios.post(this.meta.url, { rows: this.rows, visit: { ...this.visit, roles: this.visit.signed_in ? this.visit.roles : [] } });
                this.result = response.data;
            } catch (failure) {
                this.result = null;
                this.error = failure?.response?.data?.message ?? this.__('The preview could not be loaded.');
            } finally {
                this.loading = false;
            }
        },
    },
};
</script>
