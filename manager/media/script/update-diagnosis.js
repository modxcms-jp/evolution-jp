// アップデート診断の画面（a=311）。診断（a=312）と画面からのアップデート（a=313）は、それぞれ 1 回の要求で終わる。
// シェルは画面を開き直すたびにスクリプトを動かし直すので、外に何も残さない。
(function () {
    const root = document.querySelector('[data-update-diagnosis]');
    const result = root.querySelector('[data-diagnosis-result]');

    // disabled にするとフォーカスが外れるので、aria-disabled で二重の実行を止める
    function setBusy(busy) {
        root.querySelectorAll('button').forEach(function (button) {
            button.setAttribute('aria-disabled', String(busy));
        });
    }

    // running は実行中の文、lost は応答を受け取れなかったとき（時間切れ・切断・500）の文の要素
    function send(data, running, lost) {
        setBusy(true);
        running.hidden = false;
        lost.hidden = true;
        Evo.post('index.php', data).then(function (response) {
            if (!response.ok) {
                throw new Error('Update request failed: HTTP ' + response.status);
            }
            return response.json();
        }).then(function (answer) {
            if (answer.url) {
                // 差し替えが済んだ。移るまで、実行中の表示のままにする
                window.location.href = answer.url;
                return;
            }
            running.hidden = true;
            setBusy(false);
            result.innerHTML = answer.html;
        }).catch(function (error) {
            console.error(error);
            running.hidden = true;
            setBusy(false);
            lost.hidden = false;
        });
    }

    root.addEventListener('click', function (event) {
        const button = event.target.closest('button');
        if (!button || button.getAttribute('aria-disabled') === 'true') {
            return;
        }
        if (button.hasAttribute('data-diagnosis-run')) {
            result.innerHTML = '';
            send({a: '312'}, root.querySelector('[data-diagnosis-running]'), root.querySelector('[data-diagnosis-lost]'));
        } else if (button.hasAttribute('data-update-apply')) {
            send(
                {a: '313', version: button.dataset.updateApply},
                root.querySelector('[data-update-running]'),
                root.querySelector('[data-update-lost]')
            );
        }
    });
})();
