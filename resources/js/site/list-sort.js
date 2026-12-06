// Ziyaretçi listeleri için istemci tarafı anlık sıralama (tam sayfa önbelleği ve çevrimdışı uyumlu, katı CSP).
import { store } from './storage.js';

function readMeta(el) {
    return {
        varsayilan: Number(el.dataset.siraVarsayilan || 0),
        gun: Number(el.dataset.siraGun || 0),
        tarih: Number(el.dataset.siraTarih || 0),
        sira: Number(el.dataset.siraSira || 0),
        id: Number(el.dataset.siraId || 0),
    };
}

export function compareSortItems(a, b, mode) {
    if (mode === 'varsayilan') {
        return a.varsayilan - b.varsayilan;
    }

    if (mode === 'eski') {
        return a.gun - b.gun || a.tarih - b.tarih || a.sira - b.sira || a.id - b.id;
    }

    return b.gun - a.gun || b.tarih - a.tarih || b.sira - a.sira || b.id - a.id;
}

function hasOption(select, value) {
    return Array.from(select.options).some((opt) => opt.value === value);
}

export function initListSort(root) {
    if (!root || root.dataset.siraHazir === '1') return;

    const select = root.querySelector('[data-liste-sira]');
    if (!select) return;

    root.dataset.siraHazir = '1';
    const status = root.querySelector('[data-sira-durum]');

    const applySort = (mode) => {
        root.querySelectorAll('[data-sira-liste]').forEach((list) => {
            const items = Array.from(list.children).filter((el) => el.matches('[data-sira-oge]'));
            if (items.length === 0) return;

            items.sort((a, b) => compareSortItems(readMeta(a), readMeta(b), mode));

            const frag = document.createDocumentFragment();
            items.forEach((item) => frag.appendChild(item));
            list.appendChild(frag);

            if (list.hasAttribute('data-sira-numarali')) {
                items.forEach((item, index) => {
                    const num = item.querySelector('.num');
                    if (num) num.textContent = String(index + 1);
                });
            }
        });
    };

    const storageKey = select.dataset.siraAnahtar || '';
    const defaultMode = select.dataset.siraVarsayilanMod || 'yeni';
    const scopedKey = storageKey ? `${storageKey}:${defaultMode}` : '';

    const saved = scopedKey ? store.get(scopedKey) : null;
    const initialMode = saved && hasOption(select, saved) ? saved : defaultMode;

    if (scopedKey && saved && !hasOption(select, saved)) {
        store.remove(scopedKey);
    }

    select.value = initialMode;
    if (initialMode !== defaultMode) {
        applySort(initialMode);
    }

    window.addEventListener('pageshow', (event) => {
        if (event.persisted && select.value) {
            applySort(select.value);
        }
    });

    root.addEventListener('change', (event) => {
        const target = event.target.closest('[data-liste-sira]');
        if (!target || !root.contains(target)) return;

        const mode = target.value;

        if (scopedKey) {
            if (mode === defaultMode) {
                store.remove(scopedKey);
            } else {
                store.set(scopedKey, mode);
            }
        }

        applySort(mode);

        if (status) {
            const selectedLabel = target.options[target.selectedIndex]?.textContent?.trim() || '';
            status.textContent = selectedLabel ? `Liste ${selectedLabel.toLocaleLowerCase('tr')} sıralandı.` : '';
        }
    });
}
