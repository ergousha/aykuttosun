// Makale ve deneme (C2): ziyaretçi davranışları.
// site.js bu işlevi bir kez çağırır. Olay delegasyonu kullanın; katı CSP: satır içi işleyici yok, stil yalnızca CSSOM ile.
// Bkz. docs/kararlar.md K-C0-05.
import { initListSort } from '../site/list-sort.js';

export function initYazilar() {
    document.querySelectorAll('[data-yazilar]').forEach(initListSort);
}
