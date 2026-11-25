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
// İçerik modülleri (Dalga C, K-C0-05): her modül yalnızca kendi dosyasını düzenler.
import { initSesliDinle } from './moduller/sesli-dinle.js';
import { initGunlukHikmet } from './moduller/gunluk-hikmet.js';
import { initYazilar } from './moduller/yazilar.js';
import { initSiir } from './moduller/siir.js';
import { initSozler } from './moduller/sozler.js';
import { initKulliyat } from './moduller/kulliyat.js';
import { initSohbet } from './moduller/sohbet.js';
import { initSayfalar } from './moduller/sayfalar.js';
import { initEtkinlik } from './moduller/etkinlik.js';

initTheme();
initMenu();
initReading();
initShare();
initInstall();
initVideo();
registerServiceWorker();
initSesliDinle();
initGunlukHikmet();
initYazilar();
initSiir();
initSozler();
initKulliyat();
initSohbet();
initSayfalar();
initEtkinlik();

window.Alpine = Alpine;
Alpine.start();
