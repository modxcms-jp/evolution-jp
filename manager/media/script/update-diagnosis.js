// アップデート診断の画面（a=311）。a=312 は、取得から結果までを 1 回の要求で返す。
// シェルは画面を開き直すたびにスクリプトを動かし直すので、外に何も残さない。
(function () {
    const root = document.querySelector('[data-update-diagnosis]');
    const button = root.querySelector('[data-diagnosis-run]');
    const running = root.querySelector('[data-diagnosis-running]');
    const lost = root.querySelector('[data-diagnosis-lost]');
    const result = root.querySelector('[data-diagnosis-result]');

    button.addEventListener('click', function () {
        // disabled にするとフォーカスが外れるので、aria-disabled で二重の実行を止める
        if (button.getAttribute('aria-disabled') === 'true') {
            return;
        }
        button.setAttribute('aria-disabled', 'true');
        running.hidden = false;
        lost.hidden = true;
        result.innerHTML = '';

        Evo.post('index.php', {a: '312'}).then(function (response) {
            if (!response.ok) {
                throw new Error('Update diagnosis failed: HTTP ' + response.status);
            }
            return response.json();
        }).then(function (data) {
            result.innerHTML = data.html;
        }).catch(function (error) {
            // 時間切れや切断では、JSON が返らない
            console.error(error);
            lost.hidden = false;
        }).finally(function () {
            button.removeAttribute('aria-disabled');
            running.hidden = true;
        });
    });
})();
