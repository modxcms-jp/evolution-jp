// ページが表示されたことを CMS へ知らせる（アクセスログ。manager/includes/access_beacon.class.inc.php が受け取る）。
// 送るのは、リソースの ID（見つからなかったページでは無し）・URL のパス・リンク元
(function () {
    'use strict';

    const {url, id} = document.currentScript.dataset;

    // 個人の情報が入りうるので、クエリは送らない。フレンドリー URL を使わないサイトの index.php?id=数字 だけは残す
    function pathOf({pathname, searchParams}) {
        const target = searchParams.get('id');
        return pathname.endsWith('/index.php') && /^\d+$/.test(target) ? `${pathname}?id=${target}` : pathname;
    }

    // サイトの中のページはパスだけ、ほかのサイトはクエリを除いた URL
    function referer() {
        if (!document.referrer) {
            return '';
        }
        const from = new URL(document.referrer);
        return from.origin === location.origin ? pathOf(from) : from.origin + from.pathname;
    }

    function send() {
        const data = {path: pathOf(new URL(location.href)), referer: referer()};
        navigator.sendBeacon(url, new URLSearchParams(id ? {id, ...data} : data));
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
