// WhatsApp Business Cloud API taklidi (yerel geliştirme ve testler; TG-TST-06, TG-CFG-10).
// Bağımlılığı yoktur; yalnızca Node'un yerleşik http modülünü kullanır.
//
//   POST /{version}/{phone_number_id}/messages   Graph API biçiminde başarılı yanıt + wamid döner
//   GET  /_mock/messages                         alınan mesajların listesi (en yenisi sonda)
//   DELETE /_mock/messages                       listeyi temizler
//   GET  /health                                 sağlık kontrolü
//
// Sonraki dalgada (D2) hata senaryoları ve webhook geri çağrıları eklenecektir.
import { createServer } from 'node:http';
import { randomBytes } from 'node:crypto';

const port = Number(process.env.PORT ?? 8090);
const received = [];

const send = (res, status, body) => {
    res.writeHead(status, { 'Content-Type': 'application/json' });
    res.end(JSON.stringify(body));
};

const readBody = (req) =>
    new Promise((resolve) => {
        let data = '';
        req.on('data', (chunk) => {
            data += chunk;
        });
        req.on('end', () => resolve(data));
    });

const graphError = (res, status, message, code) =>
    send(res, status, {
        error: { message, type: 'OAuthException', code, fbtrace_id: randomBytes(8).toString('hex') },
    });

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
            return send(res, 200, { success: true });
        }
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
        const to = String(payload?.to ?? '');
        if (to === '') {
            return graphError(res, 400, '(#100) The parameter to is required.', 100);
        }
        const wamid = `wamid.${Buffer.from(`${phoneNumberId}:${to}:${randomBytes(12).toString('hex')}`).toString('base64')}`;
        received.push({
            id: wamid,
            version,
            phone_number_id: phoneNumberId,
            payload,
            received_at: new Date().toISOString(),
        });
        return send(res, 200, {
            messaging_product: 'whatsapp',
            contacts: [{ input: to, wa_id: to.replace(/\D/g, '') }],
            messages: [{ id: wamid, message_status: 'accepted' }],
        });
    }

    return graphError(res, 404, 'Unknown path components.', 2500);
});

server.listen(port, '0.0.0.0', () => {
    console.log(`whatsapp-mock ${port} portunda dinliyor`);
});
