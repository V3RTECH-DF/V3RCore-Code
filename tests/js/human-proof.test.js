/**
 * Cliente da verificação contra robô: o resolvedor contra o vetor gerado pela
 * V3RLib (o mesmo que o teste PHP aceita) e o comportamento no formulário, com
 * um DOM mínimo de mentira.
 */
const test = require('node:test');
const assert = require('node:assert');
const fs = require('node:fs');
const path = require('node:path');

const client = require('../../src/Assets/js/human-proof.js');
const vector = JSON.parse(
    fs.readFileSync(path.join(__dirname, '../../src/Assets/data/human-proof-vector.json'), 'utf8')
);

function fakeForm() {
    const listeners = {};
    const on = (type, fn) => { (listeners[type] = listeners[type] || []).push(fn); };
    const fire = (type, event) => (listeners[type] || []).forEach((fn) => fn(event));
    const submit = { disabled: false };
    const alreadyDisabled = { disabled: true };
    const input = { value: '' };
    const status = { textContent: '' };
    const retry = { hidden: true, addEventListener: on };
    const attributes = { 'data-desafio-url': 'https://exemplo.test/?rest_route=/p/v1/prova-humana/desafio', 'data-finalidade': 'vetor-comum' };
    const elementListeners = {};
    const form = { querySelectorAll: () => [submit, alreadyDisabled], addEventListener: (t, fn) => on('form:' + t, fn) };
    const element = {
        getAttribute: (name) => attributes[name],
        setAttribute: (name, value) => { attributes[name] = value; },
        querySelector: (selector) => (selector === 'button' ? retry : selector === '[role="status"]' ? status : input),
        closest: () => form,
        addEventListener: (t, fn) => { elementListeners[t] = fn; },
        dispatchEvent: () => {}
    };
    return { element, attributes, elementListeners, input, status, retry, submit, alreadyDisabled, fire };
}

test('resolve o desafio do vetor da V3RLib com o mesmo número', async () => {
    assert.strictEqual(await client.solve(vector.desafio.desafio, vector.desafio.dificuldade), vector.prova);
});

test('conta bits zerados', () => {
    assert.strictEqual(client.leadingZeroBits(new Uint8Array([0x80])), 0);
    assert.strictEqual(client.leadingZeroBits(new Uint8Array([0x00, 0x1f])), 11);
});

test('interrompido não entrega prova', async () => {
    await assert.rejects(client.solve(vector.desafio.desafio, 24, { aborted: true }), /interrompido/);
});

test('formulário: bloqueia o envio, preenche a prova e libera', async (t) => {
    const requests = [];
    globalThis.fetch = async (url, options) => {
        requests.push({ url, options });
        return { ok: true, json: async () => ({ ...vector.desafio, expiraEm: 0 }) };
    };
    t.after(() => { delete globalThis.fetch; });

    const f = fakeForm();
    const widget = client.attach(f.element);

    assert.strictEqual(f.submit.disabled, true);
    assert.strictEqual(f.status.textContent, 'Verificando que você não é um robô…');
    let prevented = false;
    f.fire('form:submit', { preventDefault: () => { prevented = true; } });
    assert.strictEqual(prevented, true);

    await widget.ready;

    assert.strictEqual(f.input.value, vector.prova);
    assert.strictEqual(f.status.textContent, 'Pronto: verificação concluída.');
    assert.strictEqual(f.submit.disabled, false);
    assert.strictEqual(f.alreadyDisabled.disabled, true, 'não religa o que o plugin desligou');
    assert.strictEqual(requests[0].options.credentials, 'omit');
    const url = new URL(requests[0].url);
    assert.strictEqual(url.searchParams.get('finalidade'), 'vetor-comum');
    assert.strictEqual(url.searchParams.get('rest_route'), '/p/v1/prova-humana/desafio');
    prevented = false;
    f.fire('form:submit', { preventDefault: () => { prevented = true; } });
    assert.strictEqual(prevented, false);
});

test('falha mostra "Tentar de novo", que busca outro desafio', async (t) => {
    let calls = 0;
    globalThis.fetch = async () => {
        calls++;
        return calls === 1 ? { ok: false, status: 503 } : { ok: true, json: async () => ({ ...vector.desafio, expiraEm: 0 }) };
    };
    t.after(() => { delete globalThis.fetch; });

    const f = fakeForm();
    await client.attach(f.element).ready;

    assert.strictEqual(f.retry.hidden, false);
    assert.strictEqual(f.attributes['data-fase'], 'falhou');
    assert.strictEqual(f.input.value, '');
    assert.strictEqual(f.submit.disabled, true);

    f.fire('click');
    await new Promise((resolve) => setTimeout(resolve, 0));
    while (f.attributes['data-fase'] === 'verificando') await new Promise((resolve) => setTimeout(resolve, 5));

    assert.strictEqual(f.input.value, vector.prova);
    assert.strictEqual(f.retry.hidden, true);
});

test('busca novo desafio perto de vencer', async (t) => {
    let calls = 0;
    globalThis.fetch = async () => {
        calls++;
        return { ok: true, json: async () => ({ ...vector.desafio, expiraEm: calls === 1 ? Date.now() + 5000 + 2000 : 0 }) };
    };
    t.after(() => { delete globalThis.fetch; });

    const f = fakeForm();
    const widget = client.attach(f.element);
    t.after(() => widget.stop());
    await widget.ready;
    assert.strictEqual(calls, 1);

    const limit = Date.now() + 10000;
    while (calls < 2 && Date.now() < limit) await new Promise((resolve) => setTimeout(resolve, 20));
    assert.strictEqual(calls, 2);
});
