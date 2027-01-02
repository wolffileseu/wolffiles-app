// Alle Bilder: Seite, Schritte davor, Markierungen (in der Reihenfolge der Nummern im Text) und Ausschnitt.
// marks: el = Auswahl (siehe marks.js), side = woher der Pfeil kommt, at = Stelle an dieser Kante (0 bis 1), len = Länge
const act = name => `[wire\\:click^="mountAction('${name}'"]`;
const bulk = name => `.fi-ta-header-toolbar [wire\\:target^="mountAction('${name}'"]`;
const row = slug => `a[href$="/files/${slug}/edit"] ^ tr`;
const field = name => `[id="form.${name}"] ^ .fi-fo-field`;
const edit = slug => `/admin/files/${slug}/edit`;
const pending = '/admin/files?filters[status][value]=pending';
const modal = '.fi-modal-window', tab = n => `.fi-tabs-item >> ${n}`;
const inModal = act => ({ click: act, wait: `js:[...document.querySelectorAll('${modal}')].some(m => m.getBoundingClientRect().height > 50)`, ms: 900 });
const wideForm = { width: 1340, margin: true }; // rechts Platz für die Nummern
const openTab = n => ({ click: tab(n), ms: 400 });
const wide = { width: 1700, scale: 1.2 };
const check = slug => inModal(`${row(slug)} => ${act('check')}`);
const scrollTo = sel => ({ run: `hb.find(${JSON.stringify(sel)}).scrollIntoView({ block: 'center' })` });

export const shots = {
    // ---- Anmelden und Weg zu den wartenden Dateien
    'login': { as: 'guest', url: '/login', marks: [{ el: 'input[name=email]' }, { el: 'input[name=password]' }, { el: 'form:has(input[name=password]) button[type=submit]' }], clip: 'form:has(input[name=password])', pad: 30 },
    'site-menu': { url: '/', steps: [{ run: `[...document.querySelectorAll('form[action$="/logout"]')].map(f => f.closest('.relative')).filter(Boolean)[0].querySelector('button').click()` }], marks: [{ el: 'form[action$="/logout"] ^ .relative => button', side: 'left' }, { el: 'form[action$="/logout"] ^ .absolute => a[href$="/admin"]', side: 'left' }], clip: 'form[action$="/logout"] ^ .absolute', pad: 30 },
    'menu': { url: '/admin', height: 1400, marks: [{ el: '.fi-sidebar a[href$="/admin/files"]' , len: 60 }, { el: '.fi-sidebar a[href$="/admin/handbook"]', len: 60 }, { el: '.fi-topbar a[href*="admin_lang=en"] ^ div', side: 'left' }], clip: ['.fi-sidebar a[href$="/admin/lua-scripts"]', '.fi-topbar'], pad: 10 },
    'dashboard': { url: '/admin', marks: [{ el: '.fi-main a[href*="/admin/files?filters"] >> 1', side: 'top', len: 27, at: .93 }, { el: '.fi-main a[href*="/admin/lua-scripts"]', side: 'top', len: 27, at: .93 }, { el: '.fi-main a[href*="/admin/reports"]', side: 'top', len: 27, at: .93 }], clip: '.fi-main a[href*="/admin/files?filters"] >> 1 ^ .fi-section' },
    'list': { url: pending, ...wide, marks: [{ el: '.fi-ta-header-toolbar .fi-ac-icon-btn-action', side: 'left' }, { el: `${row('station-44-mappack')} => ${act('check')}`, side: 'top', len: 30 }, { el: `${row('station-44-mappack')} => ${act('approve')}`, side: 'top', len: 30 }, { el: `${row('station-44-mappack')} => ${act('reject')}`, side: 'top', len: 30 }], clip: '.fi-ta-ctn' },
    'list-filter': { url: pending, steps: [{ click: '.fi-ta-header-toolbar .fi-ac-icon-btn-action', ms: 700 }], marks: [{ el: '.fi-ta-header-toolbar .fi-ac-icon-btn-action', side: 'left' }, { el: '[id="tableFiltersForm.status.value"] ^ .fi-fo-field', side: 'left' }, { el: '[data-table-filter-action=apply]', side: 'left' }], clip: '[data-table-filter-action=apply] ^ .fi-dropdown-panel' },

    // ---- Prüfen
    'check-open': { url: pending, steps: [check('frostwerk')], marks: [{ el: `${modal} => [data-virus-state]`, side: 'left' }, { el: '[data-review=facts]', side: 'left' }, { el: '[data-review=download]', side: 'right' }, { el: '[data-review=similar]', side: 'left' }], clip: [`${modal} => .fi-modal-header`, '[data-review=similar]'], pad: 26 },
    'check-contents': { url: pending, height: 1700, steps: [check('frostwerk')], marks: [{ el: '[data-review=contents]', side: 'left' }, { el: '[data-review=readme]', side: 'left' }, { el: `${modal} => a[href*="/readme"]`, side: 'right' }, { el: '[data-review=pictures]', side: 'left' }], pad: 26 },
    'check-pack': { url: pending, height: 1700, steps: [check('station-44-mappack')], marks: [{ el: '[data-review=contents] => div[style*="font-weight:700"]', side: 'left', len: 60, pad: 0 }], clip: '[data-review=contents]', pad: 26 },
    'check-programs': { url: pending, steps: [check('config-helper')], marks: [{ el: '[data-review=contents] ^ div:not([data-review]) => [style*="border-left"] >> -1', side: 'left' }], clip: '[data-review=contents]', pad: 30 },
    'virus-clean': { url: pending, steps: [check('frostwerk')], marks: [{ el: `${modal} => [data-virus-state]`, side: 'left' }], pad: 26 },
    'virus-open': { url: pending, steps: [check('station-44-mappack')], marks: [{ el: `${modal} => [data-virus-state]`, side: 'left' }], pad: 26 },
    'virus-error': { url: pending, steps: [check('wadi-map-new')], marks: [{ el: `${modal} => [data-virus-state]`, side: 'left' }], pad: 26 },
    'virus-found': { url: pending, steps: [check('config-helper')], marks: [{ el: `${modal} => [data-virus-state]`, side: 'left' }], pad: 26 },
    'version-suggestion': { url: edit('harbour-raid-b3'), ...wide, width: 1900, marks: [{ el: act('accept_version'), side: 'bottom' }, { el: act('dismiss_version'), side: 'bottom' }], clip: '.fi-header', pad: 20 },
    'version-accept': { url: edit('harbour-raid-b3'), steps: [inModal(act('accept_version'))], marks: [{ el: `${modal} => .fi-fo-field`, side: 'right', len: 34 }, { el: `${modal} => .fi-modal-footer button[type=submit], .fi-modal-footer .fi-color-info, .fi-modal-footer .fi-color-primary`, side: 'bottom' }], clip: modal, pad: 24 },
    'version-join': { url: '/admin/files', ...wide, steps: [{ click: `${row('harbour-raid-b2')} => input[type=checkbox]` }, { click: `${row('harbour-raid-b3')} => input[type=checkbox]`, ms: 900 }], marks: [{ el: `${row('harbour-raid-b3')} => input[type=checkbox]`, side: 'left', len: 34 }, { el: `${row('harbour-raid-b2')} => input[type=checkbox]`, side: 'left', len: 34 }, { el: bulk('join_versions'), side: 'top' }], clip: [bulk('bulk_tag'), `${row('harbour-raid-b2')} => .fi-ta-cell >> 4`, bulk('join_versions')], pad: 20 },
    'version-join-dialog': { url: '/admin/files', steps: [{ click: `${row('harbour-raid-b2')} => input[type=checkbox]` }, { click: `${row('harbour-raid-b3')} => input[type=checkbox]`, ms: 900 }, inModal(bulk('join_versions'))], marks: [{ el: `${modal} => .fi-fo-field`, side: 'right', len: 34 }, { el: `${modal} => .fi-modal-footer button[type=submit]`, side: 'bottom' }], clip: modal, pad: 24 },

    // ---- Freigeben und ablehnen
    'approve-button': { url: edit('frostwerk'), width: 1480, marks: [{ el: act('check'), side: 'bottom', len: 26 }, { el: act('approve'), side: 'bottom', len: 26 }, { el: act('reject'), side: 'bottom', len: 26 }], clip: '.fi-header', pad: 20 },
    'approve-dialog': { url: edit('frostwerk'), steps: [inModal(act('approve'))], marks: [{ el: `${modal} => [data-virus-state]`, side: 'left' }, { el: `${modal} => .fi-modal-footer button[type=submit]`, side: 'bottom' }], clip: modal, pad: 24 },
    'bulk-approve': { url: pending, ...wide, steps: [{ click: `${row('frostwerk')} => input[type=checkbox]` }, { click: `${row('harbour-raid-b3')} => input[type=checkbox]`, ms: 900 }], marks: [{ el: `${row('frostwerk')} => input[type=checkbox]`, side: 'left', len: 34 }, { el: bulk('bulk_approve'), side: 'top' }, { el: bulk('bulk_reject'), side: 'top' }, { el: bulk('bulk_tag'), side: 'top' }], clip: [bulk('bulk_tag'), bulk('join_versions'), `${row('harbour-raid-b3')} => .fi-ta-cell >> 4`], pad: 20 },
    'reject-dialog': { url: l => edit({ de: 'harbour-raid-b3', fr: 'station-44-mappack', en: 'wadi-map-new' }[l]), steps: [inModal(act('reject')), { run: `const s = document.querySelector('${modal} select'); s.value = 'broken'; s.dispatchEvent(new Event('input')); s.dispatchEvent(new Event('change', { bubbles: true }))`, ms: 2000 }], marks: [{ el: `${modal} => .fi-fo-field >> 0`, side: 'right' }, { el: `${modal} => .fi-fo-field >> 1`, side: 'right' }, { el: `${modal} => .fi-modal-footer button[type=submit]`, side: 'bottom' }], clip: modal, pad: 24 },
    'uploader-view': { as: 'uploader', url: '/my/uploads', marks: [{ el: '[data-rejection] ^ td => span', side: 'left' }, { el: '[data-rejection]', side: 'bottom' }], clip: '[data-rejection] ^ table', pad: 20 },

    // ---- Bearbeiten
    'edit-tabs': { url: edit('frostwerk'), width: 1480, marks: [0, 1, 2, 3, 4, 5].map(n => ({ el: tab(n), side: 'top', pad: 0, len: 26 })), clip: ['.fi-header', '.fi-tabs'], pad: 14 },
    'edit-content': { url: edit('frostwerk'), ...wideForm, marks: [{ el: field('title'), side: 'left' }, { el: field('slug'), side: 'right' }, { el: field('category_id'), side: 'left' }, { el: field('user_id'), side: 'right' }, { el: field('description'), side: 'left' }, { el: field('description_html'), side: 'right' }, { el: '.fi-form-actions button, form .fi-ac button[type=submit]', side: 'left' }], pad: 16 },
    'edit-notice': { url: edit('frostwerk'), steps: [openTab(1)], ...wideForm, marks: [{ el: field('notice_translations.de'), side: 'left' }, { el: field('notice_translations.en'), side: 'right' }], clip: '.fi-sc-tabs', pad: 24 },
    'edit-fileinfo': { url: edit('frostwerk'), ...wideForm, steps: [openTab(2)], marks: [['file_name', 'left'], ['map_name', 'right'], ['version', 'left'], ['original_author', 'right'], ['released', 'left'], ['map_type', 'right'], ['youtube_id', 'left'], ['released_approx', 'right'], ['game', 'left']].map(([f, side]) => ({ el: field(f), side })), clip: '.fi-sc-tabs', pad: 24 },
    'edit-tags': { url: edit('frostwerk'), steps: [openTab(3)], ...wideForm, marks: [{ el: field('tags'), side: 'left' }], clip: '.fi-sc-tabs', pad: 24 },
    'edit-pictures': { url: edit('frostwerk'), steps: [openTab(4)], ...wideForm, marks: [{ el: '.fi-sc-tabs => img', side: 'left' }, { el: field('new_screenshots'), side: 'left' }, { el: field('delete_screenshot_ids'), side: 'left' }], clip: '.fi-sc-tabs', pad: 24 },
    'edit-status': { url: edit('frostwerk'), ...wideForm, steps: [openTab(5)], marks: [{ el: '.fi-sc-tabs => [data-virus-state]', side: 'left' }, { el: field('status'), side: 'left' }, { el: field('rejection_reason'), side: 'right' }, { el: field('is_featured'), side: 'left' }, { el: field('virus_clean'), side: 'left' }], clip: '.fi-sc-tabs', pad: 24 },
    'edit-tools': { url: edit('old-mill'), width: 1480, marks: [{ el: '.fi-header a[href*="/replace"]', side: 'bottom', len: 26 }, { el: act('scanAgain'), side: 'bottom', len: 26 }], clip: '.fi-header', pad: 20 },
    'replace-file': { url: '/admin-tools/files/1/replace', marks: [{ el: '#replace-form [class*=border-dashed]', side: 'right' }, { el: '#version', side: 'right' }, { el: '#changelog', side: 'left' }, { el: 'input[type=checkbox][name=keep_old]', side: 'left' }, { el: 'input[type=checkbox][name=with_images]', side: 'left' }, { el: '#replace-submit', side: 'right' }], clip: '#replace-form ^ .max-w-3xl', pad: 10 },
    'linked-bots': { url: edit('old-mill'), marks: [{ el: '.fi-resource-relation-manager => .fi-ac-btn-action', side: 'left' }, { el: `.fi-resource-relation-manager => .fi-ta-row => ${act('promote')}`, side: 'top' }, { el: `.fi-resource-relation-manager => .fi-ta-row => ${act('detach')}`, side: 'top' }], clip: '.fi-resource-relation-manager', pad: 20, ...wide, height: 2000 },
    'linked-bots-add': { url: edit('old-mill'), height: 2000, steps: [inModal('.fi-resource-relation-manager => .fi-ac-btn-action')], marks: [{ el: `${modal} => .fi-fo-field`, side: 'right', len: 34 }, { el: `${modal} => .fi-modal-footer button[type=submit]`, side: 'bottom' }], clip: modal, pad: 24 },
    'public-page': { url: '/files/old-mill', marks: [{ el: 'h1', side: 'right' }, { el: 'a[href$="/files/old-mill/edit"]', side: 'left' }], clip: ['main', 'h1'], pad: 0, height: 1300 },

    // ---- Andere Bereiche
    'lua-list': { url: '/admin/lua-scripts', marks: [{ el: '.fi-ta-row => .fi-ta-cell', side: 'bottom', at: .3 }, { el: '.fi-ta-row => .fi-badge', side: 'right', len: 34 }], clip: '.fi-ta-ctn' },
    'lua-edit': { url: '/admin/lua-scripts/welcome-message/edit', height: 2200, steps: [{ run: `const s = document.getElementById('form.status'); s.value = 'rejected'; s.dispatchEvent(new Event('input')); s.dispatchEvent(new Event('change', { bubbles: true }))`, ms: 1800 }], marks: [{ el: field('status'), side: 'left' }, { el: field('rejection_reason'), side: 'left' }, { el: 'form .fi-ac button[type=submit]', side: 'left' }], clip: '#form', pad: 20 },
    'claims': { url: '/admin/tracker-claims', ...wide, marks: [{ el: '.fi-ta-row => .fi-ta-actions a', side: 'top' }, { el: `.fi-ta-row => ${act('approve')}`, side: 'bottom' }, { el: `.fi-ta-row => ${act('reject')}`, side: 'bottom' }], clip: '.fi-ta-ctn' },
    'claim-reject': { url: '/admin/tracker-claims', steps: [inModal(`.fi-ta-row => ${act('reject')}`)], marks: [{ el: `${modal} => textarea`, side: 'right', len: 34 }, { el: `${modal} => .fi-modal-footer button[type=submit]`, side: 'bottom' }], clip: modal, pad: 24 },
    'reports': { url: '/admin/reports', ...wide, marks: [{ el: '.fi-ta-row => .fi-ta-actions a', side: 'top' }, { el: `.fi-ta-row => .fi-ta-actions button >> 0`, side: 'bottom' }, { el: `.fi-ta-row => .fi-ta-actions button >> 1`, side: 'bottom' }], clip: '.fi-ta-ctn' },
    'message-report': { url: '/admin/pm-message-reports/1/edit', marks: [{ el: '#form .fi-section >> 0 => .fi-sc-component >> 4', side: 'left' }, { el: field('status'), side: 'left' }, { el: field('resolution_note'), side: 'left' }, { el: 'form .fi-ac button[type=submit]', side: 'left' }], clip: '#form', pad: 20 },
    'comment-delete': { url: '/files/signal-beach', height: 2600, steps: [], marks: [{ el: 'form[action*="/comments/"] => button[onclick]', side: 'right' }], clip: 'form[action*="/comments/"] => button[onclick] ^ div.flex', pad: 24 },
    'forum': { url: '/forum/mapping/how-do-i-light-a-tunnel', steps: [{ click: '[x-data*="modOpen"] => button', ms: 500 }], marks: [{ el: '[x-data*="modOpen"] => button', side: 'left' }, { el: 'form[action*="pin"] => button', side: 'left' }, { el: 'form[action*="lock"] => button', side: 'left' }], pad: 20, clip: ['h1', 'form[action*="lock"] ^ .absolute'] },
    'posts': { url: '/admin/posts/create', marks: [{ el: field('title'), side: 'left' }, { el: `[id="form.is_published"] ^ .fi-section`, side: 'right' }, { el: 'form .fi-ac button[type=submit]', side: 'bottom' }], clip: '.fi-main', pad: 0 },

    // ---- Nachrichten auf Discord
    'discord': { url: '/my/settings', height: 3600, steps: [scrollTo('#section-staff-dm')], marks: [{ el: '#staffDmForm label', side: 'left' }, { el: '#staffDmForm button >> 0', side: 'left' }, { el: '#staffDmForm button >> 1', side: 'right' }, { el: '#section-staff-dm button[form=staffDmForm]', side: 'left' }, { el: '#section-staff-dm button[form=staffDmTest]', side: 'right' }], clip: '#section-staff-dm', pad: 20 },

    // ---- Das Handbuch selbst
    'handbook': { url: l => `/admin/handbook?chapter=quick-start&lang=${l}`, marks: [{ el: '[data-hb=search]', side: 'left', len: 34 }, { el: '[data-hb=langs]', side: 'top' }, { el: '[data-hb=print]', side: 'top' }, { el: '[data-hb=edit]', side: 'left', len: 34 }, { el: '[data-hb=history]', side: 'right' }], clip: ['.fi-main'], pad: 0, height: 1000 },
};
