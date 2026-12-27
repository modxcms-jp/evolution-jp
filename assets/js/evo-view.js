// ページが表示されたことを CMS へ知らせる（アクセス集計。manager/includes/page_views.class.inc.php が受け取る）。
// 送るのはリソースの ID だけ。cookie も端末の情報も扱わない
(function () {
    'use strict';

    const {url, id} = document.currentScript.dataset;

    function send() {
        navigator.sendBeacon(url, new URLSearchParams({id}));
    }

    // 先読みで作られただけのページは、実際に表示されるまで待つ
    if (document.prerendering) {
        document.addEventListener('prerenderingchange', send, {once: true});
    } else {
        send();
    }
    // ブラウザーの「戻る」「進む」で、このスクリプトが動き直さずに再び表示されたとき
    window.addEventListener('pageshow', event => event.persisted && send());
})();
