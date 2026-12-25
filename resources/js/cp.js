// Control Panel entry point. Components and fieldtypes register inside the booting callback,
// so they run once Statamic has initialized.
import PreviewFieldtype from './components/fieldtypes/PreviewFieldtype.vue';

Statamic.booting(() => {
    // The block's preview as a chosen visitor; Statamic looks a fieldtype's component up as `<handle>-fieldtype`
    Statamic.$components.register('aether_targeted_content_preview-fieldtype', PreviewFieldtype);
});
