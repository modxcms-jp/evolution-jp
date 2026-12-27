// ページが表示されたことを CMS へ知らせる（アクセス集計。manager/includes/page_views.class.inc.php が受け取る）。
// 送るのはリソースの ID だけ。見つからなかったページ（404）では、開こうとした URL とサイト内のリンク元を送る。
// cookie も端末の情報も扱わない
(function () {
    'use strict';

    const {url, id, missing} = document.currentScript.dataset;

    // 個人の情報が入りうるので、クエリは送らない。フレンドリー URL を使わないサイトの index.php?id=数字 だけは残す
    function pathOf({pathname, searchParams}) {
        const target = searchParams.get('id');
        return pathname.endsWith('/index.php') && /^\d+$/.test(target) ? `${pathname}?id=${target}` : pathname;
    }

    function data() {
        if (missing === undefined) {
            return {id};
        }
        const from = document.referrer ? new URL(document.referrer) : null;
        return {
            path: pathOf(new URL(location.href)),
            source: from && from.origin === location.origin ? pathOf(from) : ''
        };
    }

    function send() {
        navigator.sendBeacon(url, new URLSearchParams(data()));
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
