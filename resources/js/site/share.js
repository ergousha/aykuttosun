import { toast } from './storage.js';

// Paylaşım (İG 7): telefonda cihazın kendi paylaşım menüsü, yoksa sitenin paylaşım menüsü (WhatsApp, Telegram,
// X, Facebook, E-posta, Kopyala). Sözler "“…” — Aykut Tosun" imzasıyla kopyalanır/paylaşılır.
//
// İşaretleme:
//   <button data-share [data-share-title="…"] [data-share-text="…"] [data-share-url="…"]>
//   <button data-copy-text="…" [data-copy-signed]>          (imzalı kopyalama)
//   <button data-share-quote="…">                           (sözü imzasıyla paylaş)
export const SIGNATURE = 'Aykut Tosun';

export function signed(text) {
    return '“' + text + '” — ' + SIGNATURE;
}

const ICON_PATHS = {
    close: '<path d="M6 6l12 12M18 6 6 18"/>',
    copy: '<rect x="8" y="8" width="12" height="12" rx="2"/><path d="M16 8V5a1 1 0 0 0-1-1H5a1 1 0 0 0-1 1v10a1 1 0 0 0 1 1h3"/>',
};

function icon(name) {
    const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
    svg.setAttribute('viewBox', '0 0 24 24');
    svg.setAttribute('aria-hidden', 'true');
    // Sabit işaretleme (kullanıcı girdisi değil).
    svg.innerHTML = ICON_PATHS[name];
    return svg;
}

export function copy(text) {
    if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(text).then(
            () => toast('Panoya kopyalandı'),
            () => toast('Kopyalanamadı'),
        );
    } else {
        toast('Kopyalama desteklenmiyor');
    }
}

export function buildShareTargets(title, text, url) {
    const message = (text ? text + '\n\n' : '') + url;
    const e = encodeURIComponent;

    return {
        message,
        targets: [
            ['WhatsApp', 'wa', 'whatsapp', 'https://api.whatsapp.com/send?text=' + e(message)],
            ['Telegram', 'tg', 'telegram', 'https://t.me/share/url?url=' + e(url) + '&text=' + e(text || title)],
            ['X (Twitter)', 'x', 'x', 'https://twitter.com/intent/tweet?text=' + e(text || title) + '&url=' + e(url)],
            ['Facebook', 'fb', 'facebook', 'https://www.facebook.com/sharer/sharer.php?u=' + e(url)],
            ['E-posta', 'ml', 'email', 'mailto:?subject=' + e(title) + '&body=' + e(message)],
        ],
    };
}

function shareSheet(title, text, url) {
    const { message, targets } = buildShareTargets(title, text, url);

    const old = document.getElementById('shareSheet');
    if (old) old.remove();

    const backdrop = document.createElement('div');
    backdrop.id = 'shareSheet';
    backdrop.className = 'sheet-bg';
    backdrop.dataset.test = 'share-sheet';

    const sheet = document.createElement('div');
    sheet.className = 'sheet';
    sheet.setAttribute('role', 'dialog');
    sheet.setAttribute('aria-modal', 'true');
    sheet.setAttribute('aria-label', 'Paylaş');

    const head = document.createElement('div');
    head.className = 'sheet-head';
    const heading = document.createElement('b');
    heading.textContent = 'Paylaş';
    const closeButton = document.createElement('button');
    closeButton.type = 'button';
    closeButton.className = 'icon-btn sm';
    closeButton.setAttribute('aria-label', 'Kapat');
    closeButton.dataset.close = '';
    closeButton.dataset.test = 'share-close';
    closeButton.appendChild(icon('close'));
    head.append(heading, closeButton);
    sheet.appendChild(head);

    if (text) {
        const preview = document.createElement('p');
        preview.className = 'sheet-prev';
        preview.textContent = text;
        sheet.appendChild(preview);
    }

    const grid = document.createElement('div');
    grid.className = 'sheet-grid';
    targets.forEach(([label, cls, test, href]) => {
        const link = document.createElement('a');
        link.className = 'sheet-btn';
        link.href = href;
        link.target = '_blank';
        link.rel = 'noopener';
        link.dataset.test = 'share-' + test;
        const badge = document.createElement('span');
        badge.className = 'sh-ic sh-' + cls;
        badge.textContent = label.charAt(0);
        link.append(badge, label);
        grid.appendChild(link);
    });
    const copyButton = document.createElement('button');
    copyButton.type = 'button';
    copyButton.className = 'sheet-btn';
    copyButton.dataset.copy = '';
    copyButton.dataset.test = 'share-copy';
    const copyBadge = document.createElement('span');
    copyBadge.className = 'sh-ic sh-cp';
    copyBadge.appendChild(icon('copy'));
    copyButton.append(copyBadge, 'Kopyala');
    grid.appendChild(copyButton);
    sheet.appendChild(grid);
    backdrop.appendChild(sheet);
    document.body.appendChild(backdrop);

    const previousFocus = document.activeElement;
    const onKey = (event) => {
        if (event.key === 'Escape') close();
    };
    const close = () => {
        backdrop.remove();
        document.removeEventListener('keydown', onKey);
        if (previousFocus && typeof previousFocus.focus === 'function') previousFocus.focus();
    };
    document.addEventListener('keydown', onKey);
    backdrop.addEventListener('click', (event) => {
        if (event.target === backdrop || event.target.closest('[data-close]')) {
            close();
        } else if (event.target.closest('[data-copy]')) {
            copy(message);
            close();
        } else if (event.target.closest('.sheet-btn')) {
            setTimeout(close, 300);
        }
    });
    closeButton.focus();
}

export function canonicalUrl() {
    const link = document.querySelector('link[rel="canonical"]');
    return link && link.href ? link.href : window.location.href;
}

export function share(title, text, url) {
    const target = url || canonicalUrl();
    if (navigator.share) {
        navigator.share({ title, text, url: target }).catch((error) => {
            // Kullanıcı vazgeçtiyse bir şey yapılmaz; başka hata olursa sitenin menüsü açılır.
            if (!error || error.name !== 'AbortError') shareSheet(title, text, target);
        });
    } else {
        shareSheet(title, text, target);
    }
}

export function initShare() {
    document.addEventListener('click', (event) => {
        const shareButton = event.target.closest('[data-share]');
        if (shareButton) {
            share(
                shareButton.dataset.shareTitle || document.title,
                shareButton.dataset.shareText || '',
                shareButton.dataset.shareUrl || '',
            );
            return;
        }
        const quote = event.target.closest('[data-share-quote]');
        if (quote) {
            share(SIGNATURE, signed(quote.dataset.shareQuote), quote.dataset.shareUrl || '');
            return;
        }
        const copyButton = event.target.closest('[data-copy-text]');
        if (copyButton) {
            const text = copyButton.dataset.copyText;
            copy('copySigned' in copyButton.dataset ? signed(text) : text);
        }
    });
}
