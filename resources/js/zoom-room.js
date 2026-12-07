/**
 * Site içi gömülü Zoom odası (#66, #75, Epic #41).
 *
 * Ayrı Vite girişi olarak derlenir; ana sitenin paket boyutunu ve Lighthouse puanını etkilemez (TG-APP-24).
 * Sorumlulukları:
 * 1. Erken gelişte canlı geri sayım (GET isteği salt okunurdur).
 * 2. Uygulama içi tarayıcı (WebView) tespiti — "Safari veya Chrome ile Aç" uyarısı + kopyalama.
 * 3. "Toplantıya Katıl" tıklanınca CSRF korumalı POST .../katil/oturum isteği → @zoom/meetingsdk tam çerçeve odak modu.
 * 4. Tam ekran odak modu (site üst menüsü, alt sekme çubuğu ve altbilgi gizli) ile ResizeObserver/MutationObserver
 *    üzerinden Zoom bileşeninin iç üst/alt bar payı ve görünüm en-boy oranına göre kesilmeden dinamik yerleşimi.
 * 5. Mobil cihazlarda sanal klavye açıldığında Sohbet (Chat) penceresinin visualViewport içine sığdırılması (#87).
 */

const WEBVIEW_PATTERNS = [
    /FBAN|FBAV|FB_IAB/i,
    /Instagram/i,
    /WhatsApp/i,
    /Line\//i,
    /MicroMessenger/i,
    /Snapchat/i,
    /TikTok|Bytedance|musical_ly/i,
    /LinkedInApp/i,
    /Twitter/i,
    /GSA\//i,
    /;\s*wv\)/i,
    /WebView/i,
];

function detectInAppBrowser(hintFromServer) {
    if (hintFromServer) {
        return true;
    }

    const ua = navigator.userAgent || '';

    if (WEBVIEW_PATTERNS.some((pattern) => pattern.test(ua))) {
        return true;
    }

    const isIos = /iPhone|iPad|iPod/i.test(ua);
    const hasSafari = /Safari\//i.test(ua) || /CriOS\/|FxiOS\/|EdgiOS\//i.test(ua);

    return isIos && /AppleWebKit/i.test(ua) && !hasSafari;
}

function formatDuration(totalSeconds) {
    const safe = Math.max(0, Math.floor(totalSeconds));
    const hours = Math.floor(safe / 3600);
    const minutes = Math.floor((safe % 3600) / 60);
    const seconds = safe % 60;
    const pad = (n) => String(n).padStart(2, '0');

    if (hours > 0) {
        return `${hours} saat ${pad(minutes)} dk ${pad(seconds)} sn`;
    }

    return `${minutes} dk ${pad(seconds)} sn`;
}

function initCountdown(root) {
    const countdownEl = root.querySelector('[data-zoom-countdown]');

    if (!countdownEl) {
        return;
    }

    const targetIso = countdownEl.getAttribute('data-zoom-countdown');
    const targetMs = targetIso ? Date.parse(targetIso) : Number.NaN;

    if (Number.isNaN(targetMs)) {
        return;
    }

    const render = () => {
        const remaining = Math.ceil((targetMs - Date.now()) / 1000);

        if (remaining <= 0) {
            countdownEl.textContent = 'Toplantı odası açıldı! Sayfa yenileniyor…';
            window.setTimeout(() => window.location.reload(), 1200);

            return true;
        }

        countdownEl.textContent = `Açılışa kalan süre: ${formatDuration(remaining)}`;

        return false;
    };

    if (!render()) {
        const timer = window.setInterval(() => {
            if (render()) {
                window.clearInterval(timer);
            }
        }, 1000);
    }
}

function initCopyLink(root) {
    const copyBtn = root.querySelector('[data-zoom-copy-url]');
    const statusEl = root.querySelector('[data-zoom-copy-status]');

    if (!copyBtn) {
        return;
    }

    copyBtn.addEventListener('click', async () => {
        const url = window.location.href;

        try {
            if (navigator.clipboard && typeof navigator.clipboard.writeText === 'function') {
                await navigator.clipboard.writeText(url);
            } else {
                const input = document.createElement('input');
                input.value = url;
                document.body.appendChild(input);
                input.select();
                document.execCommand('copy');
                input.remove();
            }

            if (statusEl) {
                statusEl.textContent = 'Bağlantı kopyalandı. Safari veya Chrome adres çubuğuna yapıştırabilirsiniz.';
            }
        } catch {
            if (statusEl) {
                statusEl.textContent = 'Bağlantı kopyalanamadı; lütfen adres çubuğundan elle kopyalayın.';
            }
        }
    });
}

function setBanner(el, message) {
    if (!el) {
        return;
    }

    if (!message) {
        el.textContent = '';
        el.classList.add('zoom-gizli');

        return;
    }

    el.textContent = message;
    el.classList.remove('zoom-gizli');
}

function csrfToken() {
    const meta = document.querySelector('meta[name="csrf-token"]');

    return meta ? meta.getAttribute('content') || '' : '';
}

function bindLeaveGuard() {
    let active = false;

    const handler = (event) => {
        if (!active) {
            return;
        }

        event.preventDefault();
        event.returnValue = '';
    };

    window.addEventListener('beforeunload', handler);

    return {
        enable() {
            active = true;
        },
        disable() {
            active = false;
        },
    };
}

const ZOOM_WIDGET_SELECTOR = '[role="region"][aria-label="Zoom Web SDK Widget"]';
const ZOOM_ACTIVE_PANEL_SELECTOR = '[id^="suspension-view-tabpanel-"]:not([hidden])';

// @zoom/meetingsdk Component View taban en-boy oranları (height / width).
// SDK video yüksekliğini Math.max(istenilenYükseklik, genişlik * oran) olarak hesaplar;
// bu yüzden genişliği kullanılabilir dikey alana göre oranla sınırlamak alt buton satırının kesilmesini önler.
const VIEW_ASPECT_RATIOS = {
    gallery: 411 / 720,
    speaker: 400 / 568,
    active: 135 / 250,
    minimized: 411 / 250,
    ribbon: 547 / 250,
};

const DEFAULT_VIEW_TYPE = 'gallery';
const DEFAULT_CHROME_WIDTH = 8;
const DEFAULT_CHROME_HEIGHT = 116;
const CHROME_SAFETY_PX = 4;
const RATIO_MARGIN = 0.002;
const MIN_VIDEO_WIDTH = 280;
const MIN_VIDEO_HEIGHT = 200;

const MOBILE_CHAT_MEDIA_QUERY = '(max-width: 767px)';
const COARSE_POINTER_MEDIA_QUERY = '(pointer: coarse)';
const LANDSCAPE_MOBILE_MAX_HEIGHT = 540;
const KEYBOARD_HEIGHT_DROP_PX = 100;
const KEYBOARD_COMPACT_VIEWPORT_PX = 520;
const CHAT_FOCUS_FALLBACK_DELAY_MS = 250;

function isMobileChatViewport() {
    if (typeof window.matchMedia === 'function') {
        if (window.matchMedia(MOBILE_CHAT_MEDIA_QUERY).matches) {
            return true;
        }

        if (
            window.matchMedia(COARSE_POINTER_MEDIA_QUERY).matches &&
            window.innerHeight <= LANDSCAPE_MOBILE_MAX_HEIGHT
        ) {
            return true;
        }
    }

    return window.innerWidth <= 767;
}

function isTextEntryElement(el) {
    if (!el || typeof el.tagName !== 'string') {
        return false;
    }

    const tag = el.tagName.toUpperCase();

    if (tag === 'TEXTAREA') {
        return true;
    }

    if (tag === 'INPUT') {
        const type = (el.getAttribute('type') || 'text').toLowerCase();

        return !['button', 'checkbox', 'file', 'hidden', 'image', 'radio', 'reset', 'submit'].includes(type);
    }

    return Boolean(el.isContentEditable);
}

function findZoomChatDialog() {
    const dialogs = document.querySelectorAll('[role="dialog"]');

    for (const dialog of dialogs) {
        const textarea = dialog.querySelector('textarea');

        if (!textarea) {
            continue;
        }

        const listEl = dialog.querySelector('.ReactVirtualized__List');
        const privacyEl = dialog.querySelector('[aria-label="chat-privacy-notice"]');

        if (listEl || privacyEl) {
            return { dialog, listEl, privacyEl, textarea };
        }
    }

    return null;
}

function tagZoomChatDialog() {
    const match = findZoomChatDialog();

    if (!match) {
        return null;
    }

    const { dialog, listEl, privacyEl, textarea } = match;
    const paper = dialog.querySelector('.zoom-MuiPaper-root') || textarea.closest('[class*="MuiPaper-root"]');
    const wrap = paper ? paper.firstElementChild : null;

    dialog.setAttribute('data-zoom-chat-dialog', 'true');

    if (paper) {
        paper.setAttribute('data-zoom-chat-paper', 'true');

        let ancestor = paper.parentElement;

        while (ancestor && ancestor !== dialog) {
            ancestor.setAttribute('data-zoom-chat-shell', 'true');
            ancestor = ancestor.parentElement;
        }
    }

    if (wrap) {
        wrap.setAttribute('data-zoom-chat-wrap', 'true');

        for (const child of wrap.children) {
            if (listEl && child.contains(listEl)) {
                child.setAttribute('data-zoom-chat-list', 'true');
            } else if (privacyEl && (child === privacyEl || child.contains(privacyEl))) {
                child.setAttribute('data-zoom-chat-privacy', 'true');
            } else if (child.contains(textarea)) {
                child.setAttribute('data-zoom-chat-input', 'true');
            }
        }
    }

    const inputBase = textarea.closest('.zoom-MuiInputBase-root, [class*="MuiInputBase-root"]');

    if (inputBase) {
        inputBase.setAttribute('data-zoom-chat-input-base', 'true');
    }

    return { dialog, paper, wrap, textarea };
}

function measureStageRect(stageEl, meetingRoot) {
    const rect = (meetingRoot || stageEl)?.getBoundingClientRect();
    const width = rect && rect.width > 0 ? Math.floor(rect.width) : window.innerWidth;
    const height = rect && rect.height > 0 ? Math.floor(rect.height) : window.innerHeight;

    return {
        width: Math.max(320, width),
        height: Math.max(260, height),
    };
}

function detectActiveViewType(meetingRoot) {
    const panel = meetingRoot?.querySelector(ZOOM_ACTIVE_PANEL_SELECTOR);
    const match = panel?.id.match(/^suspension-view-tabpanel-(gallery|speaker|active|ribbon|minimized)-/);

    return match ? match[1] : DEFAULT_VIEW_TYPE;
}

function inspectZoomWidget(meetingRoot) {
    const widget = meetingRoot?.querySelector(ZOOM_WIDGET_SELECTOR);

    if (!widget) {
        return null;
    }

    const widgetRect = widget.getBoundingClientRect();

    if (widgetRect.width <= 0 || widgetRect.height <= 0) {
        return null;
    }

    const panel = widget.querySelector(ZOOM_ACTIVE_PANEL_SELECTOR);
    const panelRect = panel ? panel.getBoundingClientRect() : null;
    const hasPanel = Boolean(panelRect && panelRect.width > 0 && panelRect.height > 0);

    return {
        widget,
        widgetRect,
        panelRect: hasPanel ? panelRect : null,
        viewType: detectActiveViewType(meetingRoot),
        chromeWidth: hasPanel ? Math.max(0, Math.ceil(widgetRect.width - panelRect.width)) : null,
        chromeHeight: hasPanel ? Math.max(0, Math.ceil(widgetRect.height - panelRect.height)) : null,
    };
}

function computeZoomLayout(stageRect, chrome, viewType, measuredRatioFloor) {
    const availWidth = Math.max(MIN_VIDEO_WIDTH, stageRect.width - chrome.width - CHROME_SAFETY_PX);
    const availHeight = Math.max(MIN_VIDEO_HEIGHT, stageRect.height - chrome.height - CHROME_SAFETY_PX);
    const baseRatio = VIEW_ASPECT_RATIOS[viewType] ?? VIEW_ASPECT_RATIOS.gallery;
    const effectiveRatio = Math.max(baseRatio, measuredRatioFloor || 0) + RATIO_MARGIN;

    const maxWidthForHeight = Math.floor(availHeight / effectiveRatio);
    const minWidth = viewType === 'minimized' ? 140 : MIN_VIDEO_WIDTH;
    let defaultWidth = Math.max(Math.min(minWidth, availWidth), Math.min(availWidth, maxWidthForHeight));

    if (viewType === 'minimized') {
        defaultWidth = Math.min(defaultWidth, 480);
    }

    const defaultHeight = availHeight;

    const ribbonMaxWidth = Math.floor(availHeight / (VIEW_ASPECT_RATIOS.ribbon + RATIO_MARGIN));
    const ribbonWidth = Math.max(Math.min(110, availWidth), Math.min(availWidth, 320, ribbonMaxWidth));
    const ribbonHeight = availHeight;

    const activeVideoWidth = viewType === 'ribbon' ? ribbonWidth : defaultWidth;
    const activeVideoHeight = viewType === 'ribbon' ? ribbonHeight : defaultHeight;
    const expectedWidgetWidth = activeVideoWidth + chrome.width;
    const expectedWidgetHeight = activeVideoHeight + chrome.height;

    return {
        viewType,
        viewSizes: {
            default: { width: defaultWidth, height: defaultHeight },
            ribbon: { width: ribbonWidth, height: ribbonHeight },
        },
        anchorPosition: {
            top: Math.max(0, Math.floor((stageRect.height - expectedWidgetHeight) / 2)),
            left: Math.max(0, Math.floor((stageRect.width - expectedWidgetWidth) / 2)),
        },
    };
}

function layoutsMatch(a, b) {
    if (!a || !b) {
        return false;
    }

    return (
        Math.abs(a.viewSizes.default.width - b.viewSizes.default.width) <= 2 &&
        Math.abs(a.viewSizes.default.height - b.viewSizes.default.height) <= 2 &&
        Math.abs(a.viewSizes.ribbon.width - b.viewSizes.ribbon.width) <= 2 &&
        Math.abs(a.viewSizes.ribbon.height - b.viewSizes.ribbon.height) <= 2 &&
        Math.abs(a.anchorPosition.top - b.anchorPosition.top) <= 2 &&
        Math.abs(a.anchorPosition.left - b.anchorPosition.left) <= 2
    );
}

function nextFrame() {
    return new Promise((resolve) => {
        window.requestAnimationFrame(() => resolve());
    });
}

function initZoomRoom() {
    const root = document.querySelector('[data-zoom-room]');

    if (!root) {
        return;
    }

    initCountdown(root);
    initCopyLink(root);

    if (root.getAttribute('data-status') !== 'ready') {
        return;
    }

    const webviewWarning = root.querySelector('[data-zoom-webview-warning]');
    const welcomeCard = root.querySelector('[data-zoom-welcome]');
    const joinBtn = root.querySelector('[data-zoom-join-btn]');
    const errorEl = root.querySelector('[data-zoom-error]');
    const statusEl = root.querySelector('[data-zoom-status]');
    const stageEl = root.querySelector('[data-zoom-stage]');
    const meetingRoot = root.querySelector('#zoom-meeting-root');
    const sessionUrl = root.getAttribute('data-session-url') || '';
    const serverInApp = root.getAttribute('data-in-app-hint') === '1';

    if (detectInAppBrowser(serverInApp)) {
        webviewWarning?.classList.remove('zoom-gizli');
        welcomeCard?.classList.add('zoom-gizli');

        return;
    }

    if (!joinBtn || !meetingRoot || !sessionUrl) {
        return;
    }

    const leaveGuard = bindLeaveGuard();
    const SESSION_REUSE_MS = 25 * 60 * 1000;
    let joining = false;
    let cachedSession = null;
    let sdkClient = null;
    let sdkInitialized = false;
    let lastAppliedLayout = null;
    let currentViewType = DEFAULT_VIEW_TYPE;
    let observedChrome = { width: DEFAULT_CHROME_WIDTH, height: DEFAULT_CHROME_HEIGHT };
    let measuredRatioFloor = 0;
    let resizeTimer = null;
    let widgetMutationObserver = null;
    let widgetResizeObserver = null;
    let observedWidgetEl = null;
    let chatBodyObserver = null;
    let keyboardViewportBaselineHeight = 0;
    let keyboardViewportLastWidth = 0;
    let chatFocusSyncTimer = null;

    const clearPendingResize = () => {
        if (resizeTimer !== null) {
            window.clearTimeout(resizeTimer);
            resizeTimer = null;
        }
    };

    const clearChatFocusTimer = () => {
        if (chatFocusSyncTimer !== null) {
            window.clearTimeout(chatFocusSyncTimer);
            chatFocusSyncTimer = null;
        }
    };

    const resetMobileChatKeyboard = () => {
        clearChatFocusTimer();
        keyboardViewportBaselineHeight = 0;
        keyboardViewportLastWidth = 0;
        document.body.classList.remove('zoom-klavye-acik');
        document.documentElement.style.removeProperty('--zoom-vv-height');
        document.documentElement.style.removeProperty('--zoom-vv-top');
    };

    const stopWidgetObservers = () => {
        clearPendingResize();
        widgetMutationObserver?.disconnect();
        widgetMutationObserver = null;
        widgetResizeObserver?.disconnect();
        widgetResizeObserver = null;
        observedWidgetEl = null;
        chatBodyObserver?.disconnect();
        chatBodyObserver = null;
    };

    const resetLayoutState = () => {
        lastAppliedLayout = null;
        currentViewType = DEFAULT_VIEW_TYPE;
        observedChrome = { width: DEFAULT_CHROME_WIDTH, height: DEFAULT_CHROME_HEIGHT };
        measuredRatioFloor = 0;
    };

    const syncVideoSize = () => {
        if (
            !sdkClient ||
            !sdkInitialized ||
            !document.body.classList.contains('zoom-oda-aktif') ||
            document.body.classList.contains('zoom-klavye-acik')
        ) {
            return;
        }

        attachWidgetResizeObserver();

        const stageRect = measureStageRect(stageEl, meetingRoot);
        const inspection = inspectZoomWidget(meetingRoot);

        if (inspection) {
            if (inspection.viewType !== currentViewType) {
                currentViewType = inspection.viewType;
                measuredRatioFloor = 0;
            }

            if (inspection.chromeHeight !== null && inspection.chromeHeight >= 40 && inspection.chromeHeight <= 220) {
                observedChrome.height = inspection.chromeHeight;
            }

            if (inspection.chromeWidth !== null && inspection.chromeWidth >= 0 && inspection.chromeWidth <= 64) {
                observedChrome.width = inspection.chromeWidth;
            }

            if (
                inspection.widgetRect.height > stageRect.height + 2 &&
                inspection.panelRect &&
                inspection.panelRect.width > 0
            ) {
                const observedRatio = inspection.panelRect.height / inspection.panelRect.width;

                if (observedRatio > measuredRatioFloor && observedRatio <= 2.5) {
                    measuredRatioFloor = observedRatio;
                }
            }
        }

        const nextLayout = computeZoomLayout(stageRect, observedChrome, currentViewType, measuredRatioFloor);

        // Gerçek render edilen kart daha darsa (ör. ekran paylaşımı / ribbon) görünür kartı merkeze hizala.
        if (
            inspection &&
            inspection.widgetRect.width <= stageRect.width &&
            inspection.widgetRect.height <= stageRect.height &&
            lastAppliedLayout &&
            Math.abs(nextLayout.viewSizes.default.width - lastAppliedLayout.viewSizes.default.width) <= 2 &&
            Math.abs(nextLayout.viewSizes.default.height - lastAppliedLayout.viewSizes.default.height) <= 2
        ) {
            nextLayout.anchorPosition = {
                top: Math.max(0, Math.floor((stageRect.height - inspection.widgetRect.height) / 2)),
                left: Math.max(0, Math.floor((stageRect.width - inspection.widgetRect.width) / 2)),
            };
        }

        if (layoutsMatch(nextLayout, lastAppliedLayout)) {
            return;
        }

        lastAppliedLayout = nextLayout;

        if (typeof sdkClient.updateVideoOptions === 'function') {
            sdkClient.updateVideoOptions({
                isResizable: false,
                popper: {
                    disableDraggable: true,
                    anchorPosition: nextLayout.anchorPosition,
                },
                viewSizes: nextLayout.viewSizes,
            });
        }
    };

    const scheduleResize = () => {
        clearPendingResize();

        resizeTimer = window.setTimeout(() => {
            resizeTimer = null;
            syncVideoSize();
        }, 100);
    };

    const syncMobileChatKeyboard = () => {
        if (!document.body.classList.contains('zoom-oda-aktif')) {
            resetMobileChatKeyboard();

            return;
        }

        const vv = window.visualViewport;
        const vvWidth = Math.round(vv ? vv.width : window.innerWidth);
        const vvHeight = Math.max(120, Math.round(vv ? vv.height : window.innerHeight));
        const vvTop = Math.max(0, Math.round(vv ? vv.offsetTop : 0));

        document.documentElement.style.setProperty('--zoom-vv-height', `${vvHeight}px`);
        document.documentElement.style.setProperty('--zoom-vv-top', `${vvTop}px`);

        if (keyboardViewportLastWidth === 0 || Math.abs(vvWidth - keyboardViewportLastWidth) > 40) {
            keyboardViewportLastWidth = vvWidth;
            keyboardViewportBaselineHeight = Math.max(window.innerHeight, vvHeight);
        } else {
            keyboardViewportBaselineHeight = Math.max(keyboardViewportBaselineHeight, window.innerHeight, vvHeight);
        }

        const chat = tagZoomChatDialog();
        const wasKeyboardOpen = document.body.classList.contains('zoom-klavye-acik');

        if (!chat || !isMobileChatViewport()) {
            if (wasKeyboardOpen) {
                document.body.classList.remove('zoom-klavye-acik');
                window.scrollTo(0, 0);
                scheduleResize();
            }

            return;
        }

        const activeEl = document.activeElement;
        const chatInputFocused = Boolean(activeEl && chat.dialog.contains(activeEl) && isTextEntryElement(activeEl));
        const heightDrop = Math.max(window.innerHeight - vvHeight, keyboardViewportBaselineHeight - vvHeight);
        const keyboardOpen =
            ((chatInputFocused || wasKeyboardOpen) && heightDrop >= KEYBOARD_HEIGHT_DROP_PX) ||
            (chatInputFocused && vvHeight <= KEYBOARD_COMPACT_VIEWPORT_PX);

        document.body.classList.toggle('zoom-klavye-acik', keyboardOpen);

        if (keyboardOpen && chatInputFocused && typeof activeEl.scrollIntoView === 'function') {
            window.requestAnimationFrame(() => {
                activeEl.scrollIntoView({ block: 'nearest' });
            });
        }

        if (wasKeyboardOpen && !keyboardOpen) {
            window.scrollTo(0, 0);
            scheduleResize();
        }
    };

    const handleViewportUpdate = () => {
        syncMobileChatKeyboard();

        if (!document.body.classList.contains('zoom-klavye-acik')) {
            scheduleResize();
        }
    };

    const handleChatFocusChange = () => {
        if (!document.body.classList.contains('zoom-oda-aktif')) {
            return;
        }

        syncMobileChatKeyboard();
        clearChatFocusTimer();
        chatFocusSyncTimer = window.setTimeout(() => {
            chatFocusSyncTimer = null;
            syncMobileChatKeyboard();
        }, CHAT_FOCUS_FALLBACK_DELAY_MS);
    };

    function attachWidgetResizeObserver() {
        if (typeof ResizeObserver !== 'function') {
            return;
        }

        const widget = meetingRoot.querySelector(ZOOM_WIDGET_SELECTOR);

        if (!widget || widget === observedWidgetEl) {
            return;
        }

        widgetResizeObserver?.disconnect();
        observedWidgetEl = widget;
        widgetResizeObserver = new ResizeObserver(scheduleResize);
        widgetResizeObserver.observe(widget);
    }

    const startWidgetObservers = () => {
        stopWidgetObservers();
        attachWidgetResizeObserver();

        if (typeof MutationObserver === 'function') {
            widgetMutationObserver = new MutationObserver(() => {
                attachWidgetResizeObserver();
                syncMobileChatKeyboard();
                scheduleResize();
            });
            widgetMutationObserver.observe(meetingRoot, {
                childList: true,
                subtree: true,
                attributes: true,
                attributeFilter: ['id', 'hidden'],
            });

            chatBodyObserver = new MutationObserver(() => {
                syncMobileChatKeyboard();
            });
            chatBodyObserver.observe(document.body, {
                childList: true,
            });
        }
    };

    const enterFocusMode = () => {
        document.body.classList.remove('menu-open');
        document.body.classList.add('zoom-oda-aktif');
        welcomeCard?.classList.add('zoom-gizli');
        stageEl?.classList.remove('zoom-gizli');
        window.scrollTo(0, 0);
        startWidgetObservers();
        syncMobileChatKeyboard();
    };

    const exitFocusMode = () => {
        stopWidgetObservers();
        resetMobileChatKeyboard();
        resetLayoutState();
        document.body.classList.remove('zoom-oda-aktif');
        stageEl?.classList.add('zoom-gizli');
        welcomeCard?.classList.remove('zoom-gizli');
    };

    if (typeof ResizeObserver === 'function' && stageEl) {
        const observer = new ResizeObserver(scheduleResize);
        observer.observe(stageEl);
    }

    window.addEventListener('resize', handleViewportUpdate);
    window.addEventListener('orientationchange', handleViewportUpdate);
    window.visualViewport?.addEventListener('resize', handleViewportUpdate);
    window.visualViewport?.addEventListener('scroll', syncMobileChatKeyboard);
    document.addEventListener('focusin', handleChatFocusChange);
    document.addEventListener('focusout', handleChatFocusChange);

    joinBtn.addEventListener('click', async () => {
        if (joining) {
            return;
        }

        joining = true;
        joinBtn.setAttribute('disabled', 'disabled');
        setBanner(errorEl, '');

        try {
            let payload =
                cachedSession && Date.now() - cachedSession.fetchedAt < SESSION_REUSE_MS ? cachedSession.payload : null;

            if (!payload) {
                setBanner(statusEl, 'Toplantı odası hazırlanıyor…');

                const response = await fetch(sessionUrl, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': csrfToken(),
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: '{}',
                });

                const responsePayload = await response.json().catch(() => ({}));

                if (!response.ok) {
                    const fallbackMessage =
                        response.status === 409
                            ? 'Bu etkinlik için oda erişiminiz iptal edilmiştir.'
                            : response.status === 429
                              ? 'Çok fazla deneme yapıldı. Lütfen kısa bir süre sonra tekrar deneyin.'
                              : 'Toplantı oturumu başlatılamadı. Lütfen tekrar deneyin.';

                    setBanner(statusEl, '');
                    setBanner(
                        errorEl,
                        typeof responsePayload.message === 'string' ? responsePayload.message : fallbackMessage,
                    );

                    if (response.status !== 409) {
                        joining = false;
                        joinBtn.removeAttribute('disabled');
                    }

                    return;
                }

                payload = responsePayload;
                cachedSession = { payload, fetchedAt: Date.now() };
            }

            setBanner(statusEl, 'Zoom istemcisi yükleniyor…');
            enterFocusMode();
            await nextFrame();

            const initialStageRect = measureStageRect(stageEl, meetingRoot);
            const initialLayout = computeZoomLayout(
                initialStageRect,
                observedChrome,
                currentViewType,
                measuredRatioFloor,
            );
            lastAppliedLayout = initialLayout;

            if (!sdkClient || !sdkInitialized) {
                const sdkModule = await import('@zoom/meetingsdk/embedded');
                const ZoomMtgEmbedded = sdkModule.default ?? sdkModule;
                const client = ZoomMtgEmbedded.createClient();

                await client.init({
                    zoomAppRoot: meetingRoot,
                    language: 'tr-TR',
                    patchJsMedia: true,
                    leaveOnPageUnload: true,
                    customize: {
                        video: {
                            defaultViewType: DEFAULT_VIEW_TYPE,
                            isResizable: false,
                            popper: {
                                disableDraggable: true,
                                anchorPosition: initialLayout.anchorPosition,
                            },
                            viewSizes: initialLayout.viewSizes,
                        },
                    },
                });

                if (typeof client.on === 'function') {
                    client.on('connection-change', (state) => {
                        if (state && state.state === 'Closed') {
                            leaveGuard.disable();
                            cachedSession = null;
                            exitFocusMode();
                            joining = false;
                            joinBtn.removeAttribute('disabled');
                            setBanner(
                                statusEl,
                                'Toplantı oturumu sonlandı. Dilediğiniz zaman tekrar katılabilirsiniz.',
                            );
                        }
                    });
                }

                sdkClient = client;
                sdkInitialized = true;
            } else {
                syncVideoSize();
            }

            leaveGuard.enable();
            await sdkClient.join({
                signature: payload.signature,
                sdkKey: payload.sdkKey,
                meetingNumber: String(payload.meetingNumber),
                password: payload.passcode || '',
                userName: payload.userName,
                userEmail: payload.userEmail,
                tk: payload.tk,
            });

            setBanner(statusEl, '');
            syncVideoSize();
            scheduleResize();
        } catch (error) {
            leaveGuard.disable();
            exitFocusMode();

            if (!sdkInitialized) {
                sdkClient = null;
            }

            const reason =
                error && typeof error === 'object' && 'reason' in error && typeof error.reason === 'string'
                    ? error.reason
                    : 'Toplantı odasına bağlanılırken beklenmeyen bir sorun oluştu. Tarayıcı izinlerinizi kontrol edip tekrar deneyin.';
            setBanner(statusEl, '');
            setBanner(errorEl, reason);
            joining = false;
            joinBtn.removeAttribute('disabled');
        }
    });
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initZoomRoom);
} else {
    initZoomRoom();
}
