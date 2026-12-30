// 新しいバージョンの確認（welcome.static.php が、確認の時期に読む）。表示のあとに取りに行き、知らせのカードを置く。
// シェルは画面を開き直すたびにスクリプトを動かし直すので、外に何も残さない。
(function () {
    const card = document.querySelector('[data-dashboard-card="update"]');
    const bar = document.querySelector('.dashboard__bar');

    Evo.post('index.php', {a: '310'}).then(function (response) {
        if (!response.ok) {
            throw new Error('Update check failed: HTTP ' + response.status);
        }
        return response.json();
    }).then(function (result) {
        const template = document.createElement('template');
        template.innerHTML = result.html;
        const next = template.content.firstElementChild;
        // 応答の前にほかの画面へ移ったときは、置く場所が文書から外れている
        if (!next) {
            return;
        }
        if (card && card.isConnected) {
            card.replaceWith(next);
        } else if (bar && bar.isConnected) {
            bar.after(next);
        }
    });
})();
