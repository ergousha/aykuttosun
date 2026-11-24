// localStorage gizli pencerede veya kapalıyken hata fırlatabilir; site yine çalışmalı.
export const store = {
    get(key) {
        try {
            return window.localStorage.getItem(key);
        } catch {
            return null;
        }
    },
    set(key, value) {
        try {
            window.localStorage.setItem(key, value);
        } catch {
            // yok sayılır
        }
    },
    remove(key) {
        try {
            window.localStorage.removeItem(key);
        } catch {
            // yok sayılır
        }
    },
};

export function toast(message) {
    const el = document.createElement('div');
    el.className = 'toast-msg';
    el.setAttribute('role', 'status');
    el.dataset.test = 'toast';
    el.textContent = message;
    document.body.appendChild(el);
    setTimeout(() => el.remove(), 2200);
}
