import { parseAuthenticationResults } from '@lacspace/mail-auth';
import PostalMime, { addressParser } from 'postal-mime';

const utf8 = new TextEncoder();
const rejection = 'Could not add this reply. Please reply from your support dashboard.';

function automatic(headers) {
    return headers.some(({ key, value }) =>
        (key === 'auto-submitted' && !/^no\b/i.test(value)) ||
        (key === 'precedence' && /^(bulk|list|junk|auto_reply)\b/i.test(value)) ||
        (key === 'content-type' && /^multipart\/report\b/i.test(value)) ||
        ['x-autoreply', 'x-autorespond', 'list-id'].includes(key));
}

function verifiedFrom(headers) {
    // Only the first field, in the original order, is supplied by Cloudflare's receiving MX.
    // The Headers API folds duplicate fields, including any supplied by the sender.
    const results = headers.find(h => h.key === 'authentication-results');
    if (!results) return;
    const auth = parseAuthenticationResults(results.value);
    if (auth.authservId !== 'mx.cloudflare.net' || auth.dmarc !== 'pass') return;

    const fields = headers.filter(h => h.key === 'from');
    if (fields.length !== 1) return;
    const addresses = addressParser(fields[0].value);
    if (addresses.length === 1) return addresses[0].address;
}

async function deliver(env, body) {
    const url = new URL(env.ANSLET_WEBHOOK_URL);
    if (url.protocol !== 'https:' || !env.ANSLET_WEBHOOK_SECRET || env.ANSLET_WEBHOOK_SECRET.length < 32) return false;

    const timestamp = String(Math.floor(Date.now() / 1000));
    const key = await crypto.subtle.importKey('raw', utf8.encode(env.ANSLET_WEBHOOK_SECRET),
        { name: 'HMAC', hash: 'SHA-256' }, false, ['sign']);
    const digest = await crypto.subtle.sign('HMAC', key, utf8.encode(timestamp + '.' + body));
    const signature = Array.from(new Uint8Array(digest), byte => byte.toString(16).padStart(2, '0')).join('');
    const headers = {
        'Content-Type': 'application/json',
        'X-Anslet-Timestamp': timestamp,
        'X-Anslet-Signature': signature,
    };

    for (let attempt = 0; attempt < 2; attempt++) {
        const response = await fetch(url, {
            method: 'POST', body, headers, redirect: 'error', signal: AbortSignal.timeout(10000),
        }).catch(() => null);
        if (response?.status === 204) return true;
        if (response && response.status < 500 && response.status !== 429) return false;
    }
    return false;
}

export default {
    async email(message, env) {
        if (message.rawSize > 5 * 1024 * 1024) return message.setReject('Reply exceeds 5 MiB.');
        try {
            const mail = await PostalMime.parse(message.raw, {
                forceRfc822Attachments: true, maxHeadersSize: 131072, maxNestingDepth: 20, maxPartCount: 100,
            });
            if (!message.from || message.from === '<>' || automatic(mail.headers)) return;

            const from = verifiedFrom(mail.headers);
            if (!from || !mail.messageId || !message.to.includes('+')) return message.setReject(rejection);
            const body = JSON.stringify({
                message_id: mail.messageId,
                from,
                to: message.to,
                sender_verified: true,
                automated: false,
                subject: mail.subject,
                text: mail.text,
                html: mail.text?.trim() ? undefined : mail.html,
            });

            if (utf8.encode(body).length <= 262144 && await deliver(env, body)) return;
        } catch {
            // Never log raw messages, private reply addresses or webhook credentials.
        }
        message.setReject(rejection);
    },
};
