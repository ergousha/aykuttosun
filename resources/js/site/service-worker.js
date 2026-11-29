// Service worker kaydı (TG-APP-23). updateViaCache: 'none' → tarayıcı /sw.js'i HTTP önbelleğinden almaz.
export function registerServiceWorker() {
    if (!('serviceWorker' in navigator) || window.location.protocol === 'file:') return;
    window.addEventListener('load', () => {
        navigator.serviceWorker
            .register('/sw.js', { scope: '/', updateViaCache: 'none' })
            .then((registration) => {
                document.documentElement.dataset.sw = 'registered';
                document.addEventListener('visibilitychange', () => {
                    if (document.visibilityState === 'visible') registration.update().catch(() => {});
                });
            })
            .catch(() => {
                document.documentElement.dataset.sw = 'failed';
            });
    });
}
