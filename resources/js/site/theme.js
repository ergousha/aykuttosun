import { store } from './storage.js';

// Tema: açık / koyu / cihaz ayarı. Başlangıç değeri <head>'deki satır içi betikte (FOUC olmadan) uygulanır.
// Düğme görünen temayı tersine çevirir. Seçilen tema varsayılanla (site ayarı ya da cihaz ayarı) aynıysa kayıt
// silinir ve site yeniden varsayılanı izler; farklıysa "td-theme" anahtarında saklanır (eski siteyle aynı anahtar).
const KEY = 'td-theme';
const root = document.documentElement;
const darkQuery = window.matchMedia('(prefers-color-scheme: dark)');

function siteDefault() {
    const meta = document.querySelector('meta[name="td-theme-default"]');
    const value = meta ? meta.content : 'system';
    return value === 'light' || value === 'dark' ? value : 'system';
}

function baseTheme() {
    const def = siteDefault();
    if (def !== 'system') return def;
    return darkQuery.matches ? 'dark' : 'light';
}

export function currentTheme() {
    return root.dataset.theme === 'light' || root.dataset.theme === 'dark' ? root.dataset.theme : baseTheme();
}

function apply(theme) {
    if (theme === null) {
        const def = siteDefault();
        if (def === 'system') delete root.dataset.theme;
        else root.dataset.theme = def;
    } else {
        root.dataset.theme = theme;
    }
    document.querySelectorAll('[data-theme-toggle]').forEach((button) => {
        button.setAttribute('aria-pressed', currentTheme() === 'dark' ? 'true' : 'false');
    });
}

export function toggleTheme() {
    const next = currentTheme() === 'dark' ? 'light' : 'dark';
    if (next === baseTheme()) {
        store.remove(KEY);
        apply(null);
    } else {
        store.set(KEY, next);
        apply(next);
    }
    return next;
}

export function initTheme() {
    document.addEventListener('click', (event) => {
        if (event.target.closest('[data-theme-toggle]')) toggleTheme();
    });
    // Başka sekmede değişen tema bu sekmeye de yansısın.
    window.addEventListener('storage', (event) => {
        if (event.key !== KEY) return;
        apply(event.newValue === 'light' || event.newValue === 'dark' ? event.newValue : null);
    });
    apply(root.dataset.theme === 'light' || root.dataset.theme === 'dark' ? root.dataset.theme : null);
}
