import { store, toast } from './storage.js';
import { share } from './share.js';

// Uygulama olarak yükleme (PWA): davet çubuğu, tarayıcının yükleme istemi ve /uygulama sayfasının kancaları.
//   [data-install-toast]   davet çubuğu (mobilde 4 sn sonra; kapatılınca bir daha gösterilmez: "td-toast")
//   [data-install-native]  tarayıcı doğrudan yüklemeyi destekliyorsa görünür hale gelir
//   [data-install-button]  yükleme istemini açar (istem yoksa /uygulama sayfasına gider)
//   [data-os-tab="ios|android|desktop"] + [data-os-pane="…"]  kurulum adımları sekmeleri
//   [data-share-site]      site adresini paylaşır
let deferredPrompt = null;
const TOAST_KEY = 'td-toast';

const isStandalone = () => window.matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;

function detectOs() {
    const ua = navigator.userAgent;
    const isIOS = /iPad|iPhone|iPod/.test(ua) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
    if (isIOS) return 'ios';
    return /Android/i.test(ua) ? 'android' : 'desktop';
}

function hideToast(forever) {
    document.querySelectorAll('[data-install-toast]').forEach((el) => {
        el.hidden = true;
    });
    if (forever) store.set(TOAST_KEY, 'x');
}

function install() {
    if (!deferredPrompt) {
        window.location.href = '/uygulama';
        return;
    }
    deferredPrompt.prompt();
    deferredPrompt.userChoice.then((choice) => {
        if (choice.outcome === 'accepted') {
            toast('Uygulama yüklendi');
            hideToast(true);
        }
        deferredPrompt = null;
    });
}

function selectOs(os) {
    document.documentElement.dataset.os = os;
    document.querySelectorAll('[data-os-tab]').forEach((tab) => {
        const on = tab.dataset.osTab === os;
        tab.classList.toggle('on', on);
        tab.setAttribute('aria-selected', on ? 'true' : 'false');
    });
    document.querySelectorAll('[data-os-pane]').forEach((pane) => {
        pane.hidden = pane.dataset.osPane !== os;
    });
}

export function initInstall() {
    window.addEventListener('beforeinstallprompt', (event) => {
        event.preventDefault();
        deferredPrompt = event;
        document.querySelectorAll('[data-install-native]').forEach((el) => {
            el.hidden = false;
        });
        document.querySelectorAll('[data-install-go]').forEach((el) => {
            el.textContent = 'Yükle';
        });
    });
    window.addEventListener('appinstalled', () => hideToast(true));

    document.addEventListener('click', (event) => {
        if (event.target.closest('[data-install-dismiss]')) {
            hideToast(true);
            return;
        }
        const go = event.target.closest('[data-install-go]');
        if (go) {
            hideToast(false);
            if (deferredPrompt) {
                event.preventDefault();
                install();
            }
            return;
        }
        if (event.target.closest('[data-install-button]')) {
            event.preventDefault();
            install();
            return;
        }
        const tab = event.target.closest('[data-os-tab]');
        if (tab) {
            selectOs(tab.dataset.osTab);
            return;
        }
        if (event.target.closest('[data-share-site]')) {
            share(
                'Aykut Tosun',
                'Aykut Tosun sitesini telefonunuza uygulama olarak ekleyin:',
                window.location.origin + '/',
            );
        }
    });

    if (document.querySelector('[data-os-tab]')) selectOs(detectOs());
    if (isStandalone()) {
        document.querySelectorAll('[data-standalone-note]').forEach((el) => {
            el.hidden = false;
        });
    }

    const isMobile = /Android|iPhone|iPad|iPod/i.test(navigator.userAgent);
    if (!isStandalone() && isMobile && !store.get(TOAST_KEY)) {
        setTimeout(() => {
            if (window.location.pathname.indexOf('/uygulama') === 0) return;
            document.querySelectorAll('[data-install-toast]').forEach((el) => {
                el.hidden = false;
            });
        }, 4000);
    }
}
