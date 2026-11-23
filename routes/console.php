<?php

declare(strict_types=1);

/*
| Zamanlanmış işler (TG-ENV-10): sunucuda tek bir cron her dakika `php artisan schedule:run` çalıştırır.
| İşler yalnızca Schedule::call / Schedule::job ile tanımlanır; harici süreç başlatan
| Schedule::command/exec kullanılmaz (TG-ARC-01, TG-ARC-02).
*/
