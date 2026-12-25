// cspell:ignore vitest describedby
// Pins the block's preview control: every control is a labelled native form control, the request
// carries the block's rows as the form holds them (content left out) and the chosen visit, the
// answer is announced and listed, and the control never updates its field.
import { mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { nextTick, ref } from 'vue';
import { stubUi } from '../../testing/statamic-harness.js';

/** The form's values, as the publish container holds them. */
const values = ref({});
stubUi('injectPublishContext', () => ({ values }));
const { default: PreviewFieldtype } = await import('./PreviewFieldtype.vue');

/** A translator that fills `:placeholders`, as Statamic's does. */
function translate(text, replacements = {}) {
    return Object.entries(replacements).reduce((out, [key, value]) => out.replaceAll(`:${key}`, value), text);
}

const META = {
    url: '/cp/aether-targeted-content/preview',
    roles: [{ value: 'editor', label: 'Editor' }, { value: 'author', label: 'Author' }],
    region: true,
    timezone: 'America/Chicago',
    now: '2027-03-15T09:00',
};

const ANSWER = {
    path: 'browser',
    shown: 1,
    rows: [
        { index: 0, label: 'Spring', status: 'no_match', match: 'all', first_failing: 'Device', conditions: [{ label: 'Campaign parameter', matched: true, note: null }, { label: 'Device', matched: false, note: null }] },
        { index: 1, label: 'Everyone', status: 'shown', match: 'all', first_failing: null, conditions: [] },
        { index: 2, label: 'Partners', status: 'left_out', match: 'any', first_failing: null, conditions: [{ label: 'weekday', matched: false, note: 'This condition is not registered or is turned off, so it never matches.' }] },
        { index: 3, label: 'Phones', status: 'not_reached', match: 'all', first_failing: null, conditions: [{ label: 'Device', matched: true, note: null }] },
    ],
};

let wrapper;
let post;

beforeEach(() => {
    values.value = {
        page_builder: [
            { _id: 'block-1', type: 'uamsweb_block_targeted_content', variants: [{ _id: 'v-1', type: 'variant', label: 'Spring', match: 'all', conditions: [], content: [{ heading: 'Hidden' }] }] },
        ],
    };
    post = vi.fn(async () => ({ data: ANSWER }));
});

afterEach(() => {
    wrapper?.unmount();
    wrapper = null;
});

/** Mount the control as the second block field of a page builder set. */
function mountPreview(options = {}) {
    wrapper = mount(PreviewFieldtype, {
        attachTo: document.body,
        props: { handle: 'preview', value: null, meta: options.meta ?? META, config: {}, fieldPathPrefix: options.prefix ?? 'page_builder.0' },
        global: { config: { globalProperties: { __: translate, $axios: { post } } } },
    });

    return wrapper;
}

/** The control a visible label names. */
function labelled(text) {
    const label = wrapper.findAll('label').find((candidate) => candidate.text() === text);
    if (!label) {
        throw new Error(`No label "${text}"`);
    }

    return wrapper.get(`#${label.attributes('for')}`);
}

/** Press the preview button and let the answer render. */
async function ask() {
    await wrapper.get('[data-action="preview"]').trigger('click');
    await nextTick();
    await nextTick();
}

describe('the visit', () => {
    it('labels every control, each with a native element a keyboard reaches', () => {
        mountPreview();

        // Every input and select has exactly one label pointing at it: the date, device, referrer,
        // signed-in box, campaign parameter and value, and the two region codes
        const controls = wrapper.findAll('input, select');
        expect(controls.length).toBe(8);
        for (const control of controls) {
            expect(wrapper.findAll(`label[for="${control.attributes('id')}"]`)).toHaveLength(1);
        }

        // The button is a real button, named by its text, and the answer region is announced
        const button = wrapper.get('[data-action="preview"]');
        expect(button.element.tagName).toBe('BUTTON');
        expect(button.attributes('type')).toBe('button');
        expect(button.text()).toBe('Show which variant this visit gets');
        expect(wrapper.get('[role="status"]').attributes('aria-live')).toBe('polite');
        expect(wrapper.get('legend').text()).toBe('The visit');
    });

    it('starts at the current time in the site time zone, and says which zone', () => {
        mountPreview();

        expect(labelled('Date and time').element.value).toBe('2027-03-15T09:00');
        expect(wrapper.text()).toContain("In the site's time zone, America/Chicago.");
    });

    it('offers roles only once the visit is signed in, and the region only when the condition is on', async () => {
        mountPreview();
        expect(wrapper.findAll('label').map((label) => label.text())).not.toContain('Editor');

        await labelled('Signed in').setValue(true);
        expect(labelled('Editor').attributes('type')).toBe('checkbox');
        expect(labelled('Author').attributes('type')).toBe('checkbox');
        expect(labelled('Country code').exists()).toBe(true);

        wrapper.unmount();
        mountPreview({ meta: { ...META, region: false } });
        expect(wrapper.findAll('label').map((label) => label.text())).not.toContain('Country code');
    });
});

describe('the request', () => {
    it('sends the rows beside the field, without their content, and the chosen visit', async () => {
        mountPreview();
        await labelled('Device').setValue('phone');
        await labelled('Came from (referrer host)').setValue('google.com');
        await labelled('Campaign parameter').setValue('utm_campaign');
        await labelled('Campaign value').setValue('spring');
        await labelled('Country code').setValue('US');
        await labelled('Subdivision code').setValue('AR');
        await ask();

        expect(post).toHaveBeenCalledTimes(1);
        expect(post).toHaveBeenCalledWith('/cp/aether-targeted-content/preview', {
            rows: [{ _id: 'v-1', type: 'variant', label: 'Spring', match: 'all', conditions: [] }],
            visit: {
                at: '2027-03-15T09:00',
                device: 'phone',
                referrer: 'google.com',
                signed_in: false,
                roles: [],
                campaign_parameter: 'utm_campaign',
                campaign_value: 'spring',
                country: 'US',
                subdivision: 'AR',
            },
        });
    });

    it('sends the roles of a signed-in visit, and drops them when the visit signs out', async () => {
        mountPreview();
        await labelled('Signed in').setValue(true);
        await labelled('Editor').setValue(true);
        await ask();
        expect(post.mock.calls[0][1].visit).toMatchObject({ signed_in: true, roles: ['editor'] });

        await labelled('Signed in').setValue(false);
        await ask();
        expect(post.mock.calls[1][1].visit).toMatchObject({ signed_in: false, roles: [] });
    });

    it('reads the rows at the top level when the field has no path prefix, and sends none when there are none', async () => {
        values.value = { variants: [{ _id: 'v-9', label: 'Top', content: [] }] };
        mountPreview({ prefix: '' });
        await ask();
        expect(post.mock.calls[0][1].rows).toEqual([{ _id: 'v-9', label: 'Top' }]);

        values.value = {};
        await ask();
        expect(post.mock.calls[1][1].rows).toEqual([]);
    });

    it('never updates its field, so nothing chosen is saved', async () => {
        mountPreview();
        await labelled('Device').setValue('tablet');
        await labelled('Signed in').setValue(true);
        await ask();

        expect(wrapper.emitted('update:value')).toBeUndefined();
        expect(wrapper.emitted('update:meta')).toBeUndefined();
        expect(document.cookie).toBe('');
        expect(window.localStorage.length).toBe(0);
        expect(window.sessionStorage.length).toBe(0);
    });
});

describe('the answer', () => {
    it('announces the variant shown and lists each variant with its conditions', async () => {
        mountPreview();
        await ask();

        expect(wrapper.get('[role="status"]').text()).toBe('This visit gets the variant “Everyone”.');
        const rows = wrapper.findAll('.aether-tc-preview__row');
        expect(rows.map((row) => row.attributes('data-status'))).toEqual(['no_match', 'shown', 'left_out', 'not_reached']);
        expect(rows[0].get('.aether-tc-preview__row-title').text()).toBe('Spring: does not match; the first condition that fails is Device');
        expect(rows[0].findAll('li').map((item) => [item.text(), item.attributes('data-matched')])).toEqual([
            ['Campaign parameter: matches', 'yes'],
            ['Device: does not match', 'no'],
        ]);
        expect(rows[1].get('.aether-tc-preview__row-title').text()).toBe('Everyone: shown, the first variant that matches');
        expect(rows[1].findAll('li')).toHaveLength(0);
        expect(rows[1].get('p.aether-tc-preview__help').text()).toBe('No conditions, so it always matches.');
        expect(rows[2].get('.aether-tc-preview__row-title').text()).toBe("Partners: left out of the page, because a condition in it cannot be delivered on this block's path");
        expect(rows[2].get('li').text()).toBe('weekday: does not match (This condition is not registered or is turned off, so it never matches.)');
        expect(rows[3].get('.aether-tc-preview__row-title').text()).toBe('Phones: matches, but a variant above it is shown');
    });

    it('announces the default content when no variant matches', async () => {
        post = vi.fn(async () => ({ data: { path: 'browser', shown: null, rows: [{ ...ANSWER.rows[0] }, { ...ANSWER.rows[0], index: 1, label: 'Bare', first_failing: null }] } }));
        mountPreview();
        await ask();

        expect(wrapper.get('[role="status"]').text()).toBe('No variant matches this visit, so it gets the default content.');
        expect(wrapper.findAll('.aether-tc-preview__row-title')[1].text()).toBe('Bare: does not match');
    });

    it('announces why a preview failed, and clears the last answer', async () => {
        mountPreview();
        await ask();
        post.mockRejectedValueOnce({ response: { data: { message: 'The visit.at field is required.' } } });
        await ask();
        await nextTick();

        expect(wrapper.get('[role="status"]').text()).toBe('The visit.at field is required.');
        expect(wrapper.findAll('.aether-tc-preview__row')).toHaveLength(0);

        post.mockRejectedValueOnce(new Error('offline'));
        await ask();
        await nextTick();
        expect(wrapper.get('[role="status"]').text()).toBe('The preview could not be loaded.');
    });

    it('disables the button while it waits', async () => {
        let resolve;
        post = vi.fn(() => new Promise((done) => { resolve = done; }));
        mountPreview();
        await wrapper.get('[data-action="preview"]').trigger('click');

        expect(wrapper.get('[data-action="preview"]').attributes('disabled')).toBeDefined();
        expect(wrapper.get('[data-action="preview"]').text()).toBe('Checking…');

        resolve({ data: ANSWER });
        await nextTick();
        await nextTick();
        expect(wrapper.get('[data-action="preview"]').attributes('disabled')).toBeUndefined();
    });
});
