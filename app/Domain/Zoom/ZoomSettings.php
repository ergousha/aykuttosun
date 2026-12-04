<?php

declare(strict_types=1);

namespace App\Domain\Zoom;

/**
 * `settings` tablosundaki Zoom ayar anahtarları ve varsayılanları (#66, TG-CFG-09).
 */
final readonly class ZoomSettings
{
    public const string ENABLED = 'zoom.enabled';

    public const string ACCOUNT_ID = 'zoom.account_id';

    public const string CLIENT_ID = 'zoom.client_id';

    public const string CLIENT_SECRET = 'zoom.client_secret';

    public const string HOST_USER_ID = 'zoom.host_user_id';

    public const string SDK_CLIENT_ID = 'zoom.sdk_client_id';

    public const string SDK_CLIENT_SECRET = 'zoom.sdk_client_secret';

    public const string WEBHOOK_SECRET_TOKEN = 'zoom.webhook_secret_token';

    public const string JOIN_WINDOW_MINUTES = 'zoom.join_window_minutes';

    /** Veritabanında mutlaka şifreli (is_encrypted = true) saklanan gizli anahtarlar (TG-CFG-09). */
    public const array ENCRYPTED_KEYS = [
        self::ACCOUNT_ID,
        self::CLIENT_ID,
        self::CLIENT_SECRET,
        self::SDK_CLIENT_ID,
        self::SDK_CLIENT_SECRET,
        self::WEBHOOK_SECRET_TOKEN,
    ];

    /** @var array<string, bool|int|string> */
    public const array DEFAULTS = [
        self::ENABLED => false,
        self::HOST_USER_ID => 'me',
        self::JOIN_WINDOW_MINUTES => ZoomJoinWindow::DEFAULT_MINUTES,
    ];
}
