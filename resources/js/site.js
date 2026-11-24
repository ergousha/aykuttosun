// Ziyaretçi sitesi betiği: eski assets/app.js davranışlarının (legacy dalı) modüler karşılığı.
// Sayfalar sunucuda çizilir; burada yalnızca etkileşimler bağlanır. Satır içi olay işleyicisi yoktur (katı CSP).
// Alpine'in CSP uyumlu derlemesi kullanılır: bileşenler Alpine.data(...) ile kaydedilir, şablonda ifade yazılmaz.
import Alpine from '@alpinejs/csp';
import { initTheme } from './site/theme.js';
import { initMenu } from './site/menu.js';
import { initReading } from './site/reading.js';
import { initShare } from './site/share.js';
import { initInstall } from './site/install.js';
import { initVideo } from './site/video.js';
import { registerServiceWorker } from './site/service-worker.js';

initTheme();
initMenu();
initReading();
initShare();
initInstall();
initVideo();
registerServiceWorker();

window.Alpine = Alpine;
Alpine.start();
