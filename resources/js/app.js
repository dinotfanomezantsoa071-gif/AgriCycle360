import { addCollection } from 'iconify-icon';
import localIcons from './icons.json';
import Alpine from 'alpinejs';

addCollection({ ...localIcons, width: 24, height: 24 });

window.Alpine = Alpine;

// Thème clair / sombre (mémorisé dans le navigateur)
Alpine.store('theme', {
    dark: document.documentElement.classList.contains('dark'),
    toggle() {
        this.dark = !this.dark;
        document.documentElement.classList.toggle('dark', this.dark);
        try { localStorage.setItem('agricycle-theme', this.dark ? 'dark' : 'light'); } catch (e) {}
    },
});

// Menu latéral : compact (icônes) ou élargi (icônes + libellés)
Alpine.store('rail', {
    wide: document.documentElement.classList.contains('rail-wide'),
    toggle() {
        this.wide = !this.wide;
        document.documentElement.classList.toggle('rail-wide', this.wide);
        try { localStorage.setItem('agricycle-rail', this.wide ? 'wide' : 'compact'); } catch (e) {}
    },
});

// Compteur animé : x-data="counter(1250)"
Alpine.data('counter', (target = 0, duration = 1100) => ({
    value: 0,
    init() {
        if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            this.value = target;
            return;
        }
        const start = performance.now();
        const tick = (now) => {
            const p = Math.min((now - start) / duration, 1);
            this.value = Math.round(target * (1 - Math.pow(1 - p, 3)));
            if (p < 1) requestAnimationFrame(tick);
        };
        requestAnimationFrame(tick);
    },
    get display() {
        return this.value.toLocaleString('fr-FR');
    },
}));

// Calendrier de l'exploitation : x-data="farmCalendar({ url: '...' })"
Alpine.data('farmCalendar', (config = {}) => ({
    url: config.url,
    cursor: null,
    today: '',
    selected: '',
    events: [],
    cache: {},
    loading: false,
    error: false,

    init() {
        const now = new Date();
        this.today = this.fmt(now);
        this.selected = this.today;
        this.cursor = new Date(now.getFullYear(), now.getMonth(), 1);
    },

    // Appelé à l'ouverture du modal
    open() {
        this.load();
    },

    fmt(d) {
        return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
    },

    parse(s) {
        const p = s.split('-');
        return new Date(Number(p[0]), Number(p[1]) - 1, Number(p[2]));
    },

    get monthKey() {
        return this.fmt(this.cursor).slice(0, 7);
    },

    get monthLabel() {
        const s = this.cursor.toLocaleDateString('fr-FR', { month: 'long', year: 'numeric' });
        return s.charAt(0).toUpperCase() + s.slice(1);
    },

    // 5 ou 6 semaines selon le mois, lundi en premier
    get days() {
        const y = this.cursor.getFullYear();
        const m = this.cursor.getMonth();
        const offset = (new Date(y, m, 1).getDay() + 6) % 7;
        const inMonth = new Date(y, m + 1, 0).getDate();
        const count = Math.ceil((offset + inMonth) / 7) * 7;
        const list = [];
        for (let i = 0; i < count; i++) {
            const d = new Date(y, m, 1 - offset + i);
            const date = this.fmt(d);
            list.push({ date: date, day: d.getDate(), inMonth: d.getMonth() === m, isToday: date === this.today });
        }
        return list;
    },

    get selectedLabel() {
        if (!this.selected) return '';
        const s = this.parse(this.selected).toLocaleDateString('fr-FR', { weekday: 'long', day: 'numeric', month: 'long' });
        return s.charAt(0).toUpperCase() + s.slice(1);
    },

    // La requête renvoie les 5 ou 6 semaines affichées : les jours "hors mois" sont aussi remplis
    async load() {
        const key = this.monthKey;
        if (this.cache[key]) {
            this.events = this.cache[key];
            return;
        }
        this.loading = true;
        this.error = false;
        try {
            const r = await fetch(this.url + '?month=' + key, {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
            });
            if (!r.ok) throw new Error('http ' + r.status);
            const data = await r.json();
            this.cache[key] = data.events;
            if (key === this.monthKey) this.events = data.events;
        } catch (e) {
            this.error = true;
            this.events = [];
        }
        this.loading = false;
    },

    go(delta) {
        this.cursor = new Date(this.cursor.getFullYear(), this.cursor.getMonth() + delta, 1);
        this.load();
    },

    goToday() {
        const now = new Date();
        this.cursor = new Date(now.getFullYear(), now.getMonth(), 1);
        this.selected = this.today;
        this.load();
    },

    pick(date) {
        this.selected = date;
        const d = this.parse(date);
        if (d.getMonth() !== this.cursor.getMonth() || d.getFullYear() !== this.cursor.getFullYear()) {
            this.cursor = new Date(d.getFullYear(), d.getMonth(), 1);
            this.load();
        }
    },

    // Campagnes actives ce jour-là
    activeOn(date) {
        return this.events.filter(function (e) { return e.type === 'campaign' && e.start <= date && date <= e.end; });
    },

    // Pastilles de la case : début et fin de campagne, maturation de lot
    chips(date) {
        const list = [];
        this.events.forEach(function (e) {
            if (e.type === 'campaign' && e.start === date) list.push({ key: 's' + e.id, icon: 'lucide:play', text: e.title, tone: e.tone });
            if (e.type === 'campaign' && e.end === date) list.push({ key: 'e' + e.id, icon: 'lucide:flag', text: e.title, tone: e.tone });
            if (e.type === 'maturity' && e.date === date) list.push({ key: 'm' + e.id, icon: 'lucide:recycle', text: e.title, tone: e.tone });
        });
        return list;
    },

    // Agenda du jour sélectionné
    agenda() {
        const date = this.selected;
        const items = [];
        this.events.forEach(function (e) {
            if (e.type === 'campaign' && e.start <= date && date <= e.end) {
                const prefix = e.start === date ? 'Début · ' : (e.end === date ? 'Fin prévue · ' : '');
                items.push({ key: 'c' + e.id, icon: e.icon, tone: e.tone, title: e.title, note: prefix + e.subtitle, badge: e.status_label, url: e.url });
            }
            if (e.type === 'maturity' && e.date === date) {
                items.push({ key: 'm' + e.id, icon: e.icon, tone: e.tone, title: e.title, note: e.subtitle, badge: e.status_label, url: e.url });
            }
        });
        return items;
    },
}));

Alpine.start();
