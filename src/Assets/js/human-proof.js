/**
 * v3r-core — verificação contra robô em formulário público renderizado em PHP,
 * sem script de terceiro e sem imagem. Porte de
 * `packages/ui/src/VerificacaoHumana.tsx` da V3RLib (issue 153), sem React.
 *
 * Liga-se a todo `[data-v3r-prova-humana]` (ver
 * `V3R\Core\Rest\HumanProofRestRouter::formField()`): busca o desafio, faz a
 * prova de trabalho com Web Crypto em lotes (cedendo a vez à tela), preenche o
 * campo oculto `provaHumana` e anuncia o estado. O envio do formulário fica
 * desabilitado enquanto não há prova.
 *
 * Depois de um envio por AJAX a prova já foi gasta: peça outra disparando
 * `v3r-prova-humana:renovar` no elemento.
 *
 * Exige contexto seguro (HTTPS ou localhost), por causa do Web Crypto.
 */
(function (root, factory) {
    if (typeof module === 'object' && module.exports) {
        module.exports = factory(root);
    } else {
        root.V3RCoreHumanProof = factory(root);
        root.V3RCoreHumanProof.start(root.document);
    }
})(typeof self !== 'undefined' ? self : this, function (root) {
    'use strict';

    var BATCH = 256;
    var SELECTOR = '[data-v3r-prova-humana]';
    var SUBMITS = 'button:not([type]), button[type="submit"], input[type="submit"], input[type="image"]';

    var TEXTS = {
        verificando: 'Verificando que você não é um robô…',
        pronto: 'Pronto: verificação concluída.',
        falhou: 'Não foi possível verificar. Confira a conexão e tente de novo.'
    };

    function leadingZeroBits(hash) {
        var bits = 0;
        for (var i = 0; i < hash.length; i++) {
            var byte = hash[i];
            if (byte === 0) {
                bits += 8;
                continue;
            }
            return bits + Math.clz32(byte) - 24;
        }
        return bits;
    }

    function yieldToScreen() {
        return new Promise(function (resolve) { setTimeout(resolve, 0); });
    }

    /**
     * Acha o número que fecha o desafio e devolve a prova pronta
     * ("<desafio>:<numero>"). `signal.aborted` interrompe.
     */
    async function solve(challenge, difficulty, signal) {
        var subtle = globalThis.crypto && globalThis.crypto.subtle;
        if (!subtle) throw new Error('Este navegador não oferece o Web Crypto.');
        var encoder = new TextEncoder();

        for (var base = 0; base < 4294967296; base += BATCH) {
            if (signal && signal.aborted) throw new Error('interrompido');

            var pending = [];
            for (var i = 0; i < BATCH; i++) {
                pending.push(subtle.digest('SHA-256', encoder.encode(challenge + ':' + (base + i))));
            }
            var hashes = await Promise.all(pending);

            for (var j = 0; j < BATCH; j++) {
                if (leadingZeroBits(new Uint8Array(hashes[j])) >= difficulty) return challenge + ':' + (base + j);
            }
            await yieldToScreen();
        }
        throw new Error('desafio sem solução');
    }

    async function fetchChallenge(element) {
        var here = root.location ? root.location.href : undefined;
        // URL e não concatenação: sem link permanente a rota já vem com "?rest_route=".
        var url = new URL(element.getAttribute('data-desafio-url'), here);
        url.searchParams.set('finalidade', element.getAttribute('data-finalidade'));

        var response = await fetch(url.toString(), { credentials: 'omit', cache: 'no-store' });
        if (!response.ok) throw new Error('desafio indisponível (' + response.status + ')');
        return response.json();
    }

    function attach(element) {
        if (element.v3rProvaHumana) return element.v3rProvaHumana;

        var input = element.querySelector('input[type="hidden"]');
        var status = element.querySelector('[role="status"]');
        var retry = element.querySelector('button');
        var form = element.closest('form');
        var disabled = [];
        var current = null;
        var expiry = null;

        function show(phase, proof) {
            element.setAttribute('data-fase', phase);
            if (status) status.textContent = TEXTS[phase];
            if (retry) retry.hidden = phase !== 'falhou';
            if (input) input.value = proof || '';

            if (form) {
                if (proof) {
                    disabled.forEach(function (button) { button.disabled = false; });
                    disabled = [];
                } else {
                    Array.prototype.forEach.call(form.querySelectorAll(SUBMITS), function (button) {
                        if (!button.disabled) {
                            button.disabled = true;
                            disabled.push(button);
                        }
                    });
                }
            }

            if (root.CustomEvent) {
                element.dispatchEvent(new root.CustomEvent('v3r-prova-humana', { bubbles: true, detail: { prova: proof || null } }));
            }
        }

        function stop() {
            if (current) current.aborted = true;
            if (expiry) clearTimeout(expiry);
            expiry = null;
        }

        async function renew() {
            stop();
            var signal = { aborted: false };
            current = signal;
            show('verificando', null);

            try {
                var challenge = await fetchChallenge(element);
                if (!challenge || typeof challenge.desafio !== 'string' || typeof challenge.dificuldade !== 'number') {
                    throw new Error('desafio inválido');
                }
                var proof = await solve(challenge.desafio, challenge.dificuldade, signal);
                if (signal.aborted) return;
                show('pronto', proof);

                // Perto de vencer, busca outro desafio (a prova vencida o servidor recusa).
                var left = typeof challenge.expiraEm === 'number' ? challenge.expiraEm - Date.now() - 5000 : 0;
                if (left > 0) expiry = setTimeout(renew, left);
            } catch (failure) {
                if (signal.aborted) return;
                show('falhou', null);
            }
        }

        if (retry) retry.addEventListener('click', renew);
        element.addEventListener('v3r-prova-humana:renovar', renew);
        if (form) {
            form.addEventListener('submit', function (event) {
                if (input && !input.value) event.preventDefault();
            });
        }
        // Voltar do navegador restaura a página com a prova já gasta.
        if (root.addEventListener) {
            root.addEventListener('pageshow', function (event) {
                if (event.persisted) renew();
            });
        }

        element.v3rProvaHumana = { renew: renew, stop: stop, ready: renew() };
        return element.v3rProvaHumana;
    }

    /** Liga todos os formulários marcados dentro de `scope` (para marcação inserida depois). */
    function attachAll(scope) {
        Array.prototype.forEach.call(scope.querySelectorAll(SELECTOR), attach);
    }

    function start(document) {
        if (!document) return;
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', function () { attachAll(document); });
        } else {
            attachAll(document);
        }
    }

    return {
        leadingZeroBits: leadingZeroBits,
        solve: solve,
        attach: attach,
        attachAll: attachAll,
        start: start
    };
});
