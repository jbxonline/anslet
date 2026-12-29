import assert from 'node:assert/strict';
import { createHmac } from 'node:crypto';
import test from 'node:test';
import worker from './worker.js';

const env = {
    ANSLET_WEBHOOK_URL: 'https://support.example.org/anslet/api/tickets/inbound',
    ANSLET_WEBHOOK_SECRET: 'a'.repeat(64),
};
const trusted = 'Authentication-Results: mx.cloudflare.net; spf=pass;\r\n dmarc=pass header.from=example.org';

async function receive(t, { auth = trusted, extra = '', statuses = [204], body = 'Hello', from = 'bounce@example.org' } = {}) {
    const calls = [];
    const rejected = [];
    t.mock.method(globalThis, 'fetch', async (url, init) => {
        calls.push({ url, ...init });
        return new Response(null, { status: statuses.shift() });
    });
    const raw = [
        auth, 'From: Customer <customer@example.org>', 'To: hidden@example.org', 'Message-ID: <reply@example.org>',
        'Subject: Re: My ticket', extra, 'MIME-Version: 1.0', 'Content-Type: multipart/mixed; boundary=parts',
    ].filter(Boolean).join('\r\n') + '\r\n\r\n--parts\r\nContent-Type: text/plain; charset=utf-8\r\n\r\n' +
        body + '\r\n--parts\r\nContent-Type: text/plain\r\nContent-Disposition: attachment; filename=a.txt\r\n\r\nsecret\r\n--parts--\r\n';
    await worker.email({
        from, to: 'support+token@example.org', rawSize: raw.length,
        raw: new Response(raw).body, setReject: reason => rejected.push(reason),
    }, env);
    return { calls, rejected };
}

test('signs exact UTF-8 bytes, preserves the envelope token and discards attachments', async t => {
    const { calls, rejected } = await receive(t, { body: 'Héllo', extra: 'Authentication-Results: fake; dmarc=fail' });
    assert.equal(rejected.length, 0);
    assert.equal(calls.length, 1);
    const { url, headers, body, redirect } = calls[0];
    assert.equal(url.href, env.ANSLET_WEBHOOK_URL);
    assert.equal(redirect, 'error');
    assert.equal(headers['X-Anslet-Signature'], createHmac('sha256', env.ANSLET_WEBHOOK_SECRET)
        .update(headers['X-Anslet-Timestamp'] + '.' + body).digest('hex'));
    const data = JSON.parse(body);
    assert.equal(data.sender_verified, true);
    assert.equal(data.automated, false);
    assert.equal(data.from, 'customer@example.org');
    assert.equal(data.to, 'support+token@example.org');
    assert.equal(data.text.trim(), 'Héllo');
    assert.equal(data.message_id, '<reply@example.org>');
    assert.ok(!body.includes('secret'));
});

for (const auth of ['', 'Authentication-Results: fake.mx.cloudflare.net; dmarc=pass',
    'Authentication-Results: mx.cloudflare.net; dkim=pass; dmarc=fail\r\n' + trusted]) {
    test('rejects untrusted sender results ' + auth, async t => {
        const { calls, rejected } = await receive(t, { auth });
        assert.equal(calls.length, 0);
        assert.equal(rejected.length, 1);
    });
}

test('discards automatic replies', async t => {
    assert.deepEqual(await receive(t, { extra: 'Auto-Submitted: auto-replied' }), { calls: [], rejected: [] });
});

test('rejects ambiguous senders', async t => {
    const { calls, rejected } = await receive(t, { extra: 'From: Other <other@example.org>' });
    assert.equal(calls.length, 0);
    assert.equal(rejected.length, 1);
});

test('retries temporary webhook failures with the same message ID', async t => {
    const { calls, rejected } = await receive(t, { statuses: [503, 204] });
    assert.equal(calls.length, 2);
    assert.equal(calls[0].body, calls[1].body);
    assert.equal(rejected.length, 0);
});

test('rejects undeliverable mail without exposing the endpoint response', async t => {
    const { calls, rejected } = await receive(t, { statuses: [422] });
    assert.equal(calls.length, 1);
    assert.equal(rejected.length, 1);
});
