// WhatsApp Business Cloud API taklidi (yerel geliştirme ve senaryo testleri; TG-TST-06, TG-CFG-10; K-D2-10).
// Bağımlılığı yoktur; yalnızca Node'un yerleşik modüllerini kullanır. Gerçek Meta'ya hiçbir zaman bağlanmaz.
//
//   POST   /{sürüm}/{telefon-kimliği}/messages  şablon mesajı: Graph biçiminde wamid döner, ardından imzalı durum
//                                              webhook'larını (sent → delivered → read) uygulamaya gönderir
//   GET    /{sürüm}/{telefon-kimliği}           numara bilgisi ("Bağlantıyı sına")
//   GET    /_mock/messages                      alınan mesajlar (en yenisi sonda)
//   DELETE /_mock/messages                      mesajları, webhook kaydını ve deneme sayaçlarını temizler
//   GET    /_mock/webhooks                      gönderilen webhook'lar ve uygulamanın yanıt kodu
//   POST   /_mock/ayarlar                       {"webhook_url": "...", "app_secret": "...", "gecikme_ms": 300}
//   GET    /health                              sağlık kontrolü
//
// Hata benzetimi alıcı numarasının SON RAKAMINA göredir (test numaraları +90 555 000 00 0X):
//   …7  ilk denemede HTTP 400, kod 131056 (aynı kişiye çok sık mesaj); sonraki denemeler başarılı
//   …8  ilk denemede HTTP 429, kod 130429 (verim sınırı); sonraki denemeler başarılı
//   …9  mesaj kabul edilir, ardından "failed" webhook'u, kod 131026 (numara WhatsApp kullanmıyor)
//   diğerleri: kabul + sent, delivered, read webhook'ları
//
// Ortam değişkenleri: PORT (8090), WEBHOOK_URL (boşsa webhook gönderilmez), APP_SECRET (X-Hub-Signature-256 için;
// uygulamadaki whatsapp.app_secret ile aynı olmalı), WEBHOOK_DELAY_MS (durumlar arası bekleme, 300).
import { createServer } from 'node:http';
import { createHmac, randomBytes } from 'node:crypto';

const MAX_DELAY_MS = 10_000;
const DEFAULT_DELAY_MS = 300;
const MAX_BODY_BYTES = 64 * 1024;

const parseDelayMs = (value) => {
    if (typeof value !== 'number' || !Number.isFinite(value) || value < 0 || value > MAX_DELAY_MS) {
        return null;
    }

    return Math.trunc(value);
};

const initialDelayMs = (() => {
    const raw = process.env.WEBHOOK_DELAY_MS;
    if (raw === undefined || raw === '') {
        return DEFAULT_DELAY_MS;
    }

    return parseDelayMs(Number(raw)) ?? DEFAULT_DELAY_MS;
})();

const port = Number(process.env.PORT ?? 8090);
const config = {
    webhookUrl: process.env.WEBHOOK_URL ?? '',
    appSecret: process.env.APP_SECRET ?? '',
    delayMs: initialDelayMs,
};
const received = [];
const webhooks = [];
const attempts = new Map();

const send = (res, status, body) => {
    res.writeHead(status, { 'Content-Type': 'application/json' });
    res.end(JSON.stringify(body));
};

const readBody = (req) =>
    new Promise((resolve, reject) => {
        let data = '';
        let bytes = 0;
        let overflow = false;
        req.on('data', (chunk) => {
            bytes += Buffer.byteLength(chunk);
            if (bytes > MAX_BODY_BYTES) {
                overflow = true;
                req.destroy();
                reject(new Error('Payload too large'));
                return;
            }
            data += chunk;
        });
        req.on('end', () => {
            if (!overflow) {
                resolve(data);
            }
        });
        req.on('error', reject);
    });

const graphError = (res, status, message, code, details) =>
    send(res, status, {
        error: {
            message,
            type: 'OAuthException',
            code,
            error_data: { messaging_product: 'whatsapp', details: details ?? message },
            fbtrace_id: randomBytes(8).toString('hex'),
        },
    });

const sleep = (ms) => {
    const safeMs =
        typeof ms === 'number' && Number.isFinite(ms)
            ? Math.min(Math.max(0, Math.trunc(ms)), MAX_DELAY_MS)
            : DEFAULT_DELAY_MS;

    return new Promise((resolve) => setTimeout(resolve, safeMs));
};

const statusPayload = (phoneNumberId, status) => ({
    object: 'whatsapp_business_account',
    entry: [
        {
            id: '100000000000002',
            changes: [
                {
                    field: 'messages',
                    value: {
                        messaging_product: 'whatsapp',
                        metadata: { display_phone_number: '905550000000', phone_number_id: phoneNumberId },
                        statuses: [status],
                    },
                },
            ],
        },
    ],
});

async function postWebhook(phoneNumberId, status) {
    if (config.webhookUrl === '') {
        return;
    }
    const body = JSON.stringify(statusPayload(phoneNumberId, status));
    const signature = 'sha256=' + createHmac('sha256', config.appSecret).update(body).digest('hex');
    let code;
    try {
        const response = await fetch(config.webhookUrl, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-Hub-Signature-256': signature },
            body,
        });
        code = response.status;
    } catch (error) {
        code = -1;
        console.error(`webhook gönderilemedi: ${error.message}`);
    }
    webhooks.push({ wamid: status.id, status: status.status, code, at: new Date().toISOString() });
}

async function deliverStatuses(phoneNumberId, wamid, to, callbackData, fails) {
    const base = { id: wamid, recipient_id: to };
    if (callbackData) {
        base.biz_opaque_callback_data = callbackData;
    }
    const steps = fails
        ? [
              { status: 'sent' },
              {
                  status: 'failed',
                  errors: [
                      {
                          code: 131026,
                          title: 'Message undeliverable',
                          message: 'Message undeliverable',
                          error_data: { details: 'Alıcı WhatsApp kullanmıyor veya mesaj iletilemiyor.' },
                      },
                  ],
              },
          ]
        : [{ status: 'sent' }, { status: 'delivered' }, { status: 'read' }];

    for (const step of steps) {
        await sleep(config.delayMs);
        await postWebhook(phoneNumberId, { ...base, ...step, timestamp: String(Math.floor(Date.now() / 1000)) });
    }
}

const server = createServer(async (req, res) => {
    const url = new URL(req.url ?? '/', 'http://localhost');
    const path = url.pathname;

    if (req.method === 'GET' && path === '/health') {
        return send(res, 200, { status: 'ok' });
    }

    if (path === '/_mock/messages') {
        if (req.method === 'GET') {
            return send(res, 200, { data: received });
        }
        if (req.method === 'DELETE') {
            received.length = 0;
            webhooks.length = 0;
            attempts.clear();
            return send(res, 200, { success: true });
        }
    }

    if (req.method === 'GET' && path === '/_mock/webhooks') {
        return send(res, 200, { data: webhooks });
    }

    if (req.method === 'POST' && path === '/_mock/ayarlar') {
        let body;
        try {
            body = JSON.parse((await readBody(req)) || '{}');
        } catch {
            return graphError(res, 400, 'Invalid JSON payload.', 100);
        }
        if (body === null || typeof body !== 'object' || Array.isArray(body)) {
            return graphError(res, 400, 'Invalid JSON payload.', 100);
        }
        if (body.gecikme_ms !== undefined) {
            const parsedDelay = parseDelayMs(body.gecikme_ms);
            if (parsedDelay === null) {
                return graphError(res, 400, `gecikme_ms must be a finite number between 0 and ${MAX_DELAY_MS}.`, 100);
            }
            config.delayMs = parsedDelay;
        }
        if (typeof body.webhook_url === 'string') config.webhookUrl = body.webhook_url;
        if (typeof body.app_secret === 'string') config.appSecret = body.app_secret;
        return send(res, 200, { webhook_url: config.webhookUrl, gecikme_ms: config.delayMs });
    }

    const info = path.match(/^\/(v\d+\.\d+)\/(\d+)$/);
    if (req.method === 'GET' && info) {
        if (!(req.headers.authorization ?? '').startsWith('Bearer ')) {
            return graphError(res, 401, 'Invalid OAuth access token.', 190);
        }
        return send(res, 200, {
            id: info[2],
            display_phone_number: '+90 555 000 00 00',
            verified_name: 'WhatsApp Taklidi',
            quality_rating: 'GREEN',
        });
    }

    const match = path.match(/^\/(v\d+\.\d+)\/([^/]+)\/messages$/);
    if (req.method === 'POST' && match) {
        const [, version, phoneNumberId] = match;
        if (!(req.headers.authorization ?? '').startsWith('Bearer ')) {
            return graphError(res, 401, 'Invalid OAuth access token.', 190);
        }
        let payload;
        try {
            payload = JSON.parse(await readBody(req));
        } catch {
            return graphError(res, 400, 'Invalid JSON payload.', 100);
        }
        const to = String(payload?.to ?? '').replace(/\D/g, '');
        if (to === '') {
            return graphError(res, 400, '(#100) The parameter to is required.', 100);
        }
        if (payload?.type === 'template' && typeof payload?.template?.name !== 'string') {
            return graphError(res, 400, '(#132001) Template name does not exist in the translation', 132001);
        }

        const attempt = (attempts.get(to) ?? 0) + 1;
        attempts.set(to, attempt);
        const last = to.slice(-1);

        if (last === '7' && attempt === 1) {
            return graphError(res, 400, '(#131056) (Business Account, Consumer Account) pair rate limit hit', 131056);
        }
        if (last === '8' && attempt === 1) {
            res.setHeader('Retry-After', '60');
            return graphError(res, 429, '(#130429) Rate limit hit', 130429);
        }

        const wamid = `wamid.${Buffer.from(`${phoneNumberId}:${to}:${randomBytes(12).toString('hex')}`).toString('base64')}`;
        received.push({
            id: wamid,
            version,
            phone_number_id: phoneNumberId,
            payload,
            received_at: new Date().toISOString(),
        });
        send(res, 200, {
            messaging_product: 'whatsapp',
            contacts: [{ input: to, wa_id: to }],
            messages: [{ id: wamid, message_status: 'accepted' }],
        });

        deliverStatuses(phoneNumberId, wamid, to, payload?.biz_opaque_callback_data, last === '9').catch((error) =>
            console.error(error),
        );
        return undefined;
    }

    return graphError(res, 404, 'Unknown path components.', 2500);
});

server.listen(port, '0.0.0.0', () => {
    console.log(`whatsapp-mock ${port} portunda dinliyor`);
});
