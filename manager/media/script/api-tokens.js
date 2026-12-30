/**
 * API トークンの画面（a=151）の発行。
 * form[data-api-token-issue] の送信を Evo.post() に置き換え、応答 {ok, message, token} を扱う。
 * 発行した値はダイアログに 1 度だけ出し、閉じたら画面を開き直す。
 * 文言は form の data-messages 属性（JSON）から読む
 */
(function () {
    'use strict';

    var form = document.querySelector('form[data-api-token-issue]');
    if (!form || form.dataset.bound) {
        return;
    }
    form.dataset.bound = '1';

    var text = JSON.parse(form.getAttribute('data-messages'));
    var sending = false;

    function warn(message) {
        EvoDialog.alert(message, '', null, { icon: 'warning' });
    }

    function showToken(token) {
        var node = document.createElement('div');
        var message = document.createElement('p');
        message.textContent = text.issuedMessage;
        var input = document.createElement('input');
        input.type = 'text';
        input.readOnly = true;
        input.style.boxSizing = 'border-box';
        input.style.width = '100%';
        input.value = token;
        input.setAttribute('aria-label', text.issuedTitle);
        var button = document.createElement('button');
        button.type = 'button';
        button.className = 'button';
        button.textContent = text.copy;
        var line = document.createElement('p');
        line.append(button);
        node.append(message, input, line);

        function copied() {
            button.textContent = text.copied;
        }

        // navigator.clipboard は http のサイトでは使えない
        function copyBySelection() {
            input.focus();
            input.select();
            if (document.execCommand('copy')) {
                copied();
            }
        }

        button.addEventListener('click', function () {
            if (navigator.clipboard) {
                navigator.clipboard.writeText(token).then(copied, copyBySelection);
            } else {
                copyBySelection();
            }
        });

        EvoDialog.alert('', text.issuedTitle, function () {
            EvoShell.go('index.php?a=151', { discard: true });
        }, { node: node, wide: true });
        // 値を選んでおく。OK にフォーカスがあると、続けて押した Enter で閉じて値を失う
        input.focus();
        input.select();
    }

    form.addEventListener('submit', function (e) {
        e.preventDefault();
        if (sending) {
            return;
        }
        sending = true;
        Evo.post(form.getAttribute('action'), new FormData(form))
            .then(function (response) {
                return response.json();
            })
            .then(function (result) {
                if (result.ok) {
                    showToken(result.token);
                } else {
                    warn(result.message);
                }
            })
            .catch(function () {
                warn(text.failed);
            })
            .finally(function () {
                sending = false;
            });
    });
})();
