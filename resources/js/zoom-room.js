/**
 * Site içi gömülü Zoom odası (#66, #75, Epic #41).
 *
 * Ayrı Vite girişi olarak derlenir; ana sitenin paket boyutunu ve Lighthouse puanını etkilemez (TG-APP-24).
 * Sorumlulukları:
 * 1. Erken gelişte canlı geri sayım (GET isteği salt okunurdur).
 * 2. Uygulama içi tarayıcı (WebView) tespiti — "Safari veya Chrome ile Aç" uyarısı + kopyalama.
 * 3. "Toplantıya Katıl" tıklanınca CSRF korumalı POST .../katil/oturum isteği → @zoom/meetingsdk tam çerçeve odak modu.
 * 4. ResizeObserver ile pencere/ekran boyutu değiştikçe Zoom bileşenini dinamik yeniden boyutlandırma ve
 *    oturum kapandığında sayfayı yenilemeden tekrar katılabilme.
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

function measureStageSize(stageEl, meetingRoot) {
    const rect = (meetingRoot || stageEl)?.getBoundingClientRect();
    const rawWidth = rect && rect.width > 0 ? rect.width : window.innerWidth;
    const rawHeight = rect && rect.height > 0 ? rect.height : Math.max(460, window.innerHeight - 60);

    return {
        width: Math.max(320, Math.floor(rawWidth)),
        height: Math.max(360, Math.floor(rawHeight)),
    };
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
    let lastAppliedSize = { width: 0, height: 0 };
    let resizeTimer = null;

    const enterFocusMode = () => {
        document.body.classList.add('zoom-oda-aktif');
        welcomeCard?.classList.add('zoom-gizli');
        stageEl?.classList.remove('zoom-gizli');
    };

    const exitFocusMode = () => {
        document.body.classList.remove('zoom-oda-aktif');
        stageEl?.classList.add('zoom-gizli');
        welcomeCard?.classList.remove('zoom-gizli');
    };

    const syncVideoSize = () => {
        if (!sdkClient || !sdkInitialized || !document.body.classList.contains('zoom-oda-aktif')) {
            return;
        }

        const size = measureStageSize(stageEl, meetingRoot);

        if (Math.abs(size.width - lastAppliedSize.width) <= 2 && Math.abs(size.height - lastAppliedSize.height) <= 2) {
            return;
        }

        lastAppliedSize = size;

        if (typeof sdkClient.updateVideoOptions === 'function') {
            sdkClient.updateVideoOptions({
                isResizable: false,
                popper: {
                    disableDraggable: true,
                    anchorPosition: { top: 0, left: 0 },
                },
                viewSizes: {
                    default: size,
                },
            });
        }
    };

    const scheduleResize = () => {
        if (resizeTimer !== null) {
            window.clearTimeout(resizeTimer);
        }

        resizeTimer = window.setTimeout(() => {
            resizeTimer = null;
            syncVideoSize();
        }, 150);
    };

    if (typeof ResizeObserver === 'function' && stageEl) {
        const observer = new ResizeObserver(scheduleResize);
        observer.observe(stageEl);
    }

    window.addEventListener('resize', scheduleResize);
    window.addEventListener('orientationchange', scheduleResize);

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

            const initialSize = measureStageSize(stageEl, meetingRoot);
            lastAppliedSize = initialSize;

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
                            isResizable: false,
                            popper: {
                                disableDraggable: true,
                                anchorPosition: { top: 0, left: 0 },
                            },
                            viewSizes: {
                                default: initialSize,
                            },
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
