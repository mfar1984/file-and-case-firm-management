import './bootstrap';
import './ui';

import Alpine from 'alpinejs';

window.Alpine = Alpine;

// Tabs on one page, one per section. The open tab is kept in the URL hash (#email), so a
// reload, a link or a redirect to page#section opens that tab. Used with partials/tab-nav.
Alpine.data('hashTabs', (ids) => ({
    ids,
    tab: ids[0],
    init() {
        this.fromHash();
        window.addEventListener('hashchange', () => this.fromHash());
    },
    fromHash() {
        const id = window.location.hash.slice(1);
        if (this.ids.includes(id)) this.tab = id;
    },
    go(id) {
        this.tab = id;
        history.replaceState(null, '', '#' + id);
    },
}));

Alpine.start();
