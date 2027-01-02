/**
 * 管理画面の知らせ（トースト）。操作が済んだことを、操作を止めずに短く出す。jQuery には依存しない。
 * 決まり・置き場所・サーバー側から出す方法・ダイアログとの使い分けは assets/docs/manager-notice.md を正本とする。
 *
 * EvoNotice.show(message, options)
 * - message: 文字列。文字として出す（HTML にしない）
 * - 3 秒で消える。× で閉じられる。乗せている間・中にフォーカスがある間は消さない
 * - options.action: 知らせの中に表示するボタン 1 つ（「元に戻す」など）。{label, post} か {label, onPress}
 *   - label: ボタンの文字。文字として表示する
 *   - post: 押したときに POST する URL（EvoCsrf.post()。CSRF トークンが付く。本文の画面は応答の画面へ移る）
 *   - onPress: 押したときに呼ぶ関数（本文の画面を移さない処理）。true・false か、それで解決する Promise を返す
 *   押すとボタンを押せなくし（二度押しで 2 回送らない）、済んだら知らせを閉じる。
 *   post が未保存の確認でキャンセルされて送らなかったときと、onPress が false を返した（失敗した）ときは、
 *   知らせを残してボタンを押せる状態に戻す
 *   ボタンを持つ知らせは 10 秒で消える。F8 でボタンへフォーカスを移せる（フォーカスがある間は消えない）。
 *   フォーカスが中にあるときの Esc は、知らせを閉じてフォーカスを元の場所へ戻す
 */
(function () {
    'use strict';

    const DURATION = 3000;
    // ボタンを持つ知らせ（読んで、押すまでの時間が必要）
    const ACTION_DURATION = 10000;
    const ACTION_KEY = 'F8';
    // 画面の下に出る操作のボタン: 一覧で行を選ぶと出る帯と、シェルのモーダルのボタンの列
    const BOTTOM_BARS = '#mainPane .selection-dock:not(.is-empty):not(.is-hidden), #evoShellModalFooter';
    // そのボタンとの間
    const GAP = 8;
    // 画面の下端との間（notice.css の既定の --space-4）
    const EDGE = 16;

    let region = null;
    let observer = null;
    // 領域を作った直後のフレームの間は true（読み上げに空の領域を先に見せるため、中身はこの間を避けて入れる）
    let settling = false;
    // F8 でボタンへ移る前にフォーカスがあった要素（Esc で戻す）
    let returnFocus = null;

    // 知らせのいつもの場所（右下）に操作のボタンが掛かるときは、その上に出す
    function measureBottom() {
        const area = region.getBoundingClientRect();
        const areaBottom = window.innerHeight - EDGE;
        let top = null;
        document.querySelectorAll(BOTTOM_BARS).forEach(function (bar) {
            const rect = bar.getBoundingClientRect();
            if (rect.height > 0
                && rect.left < area.right && rect.right > area.left
                && rect.top < areaBottom && rect.bottom > areaBottom - area.height) {
                top = top === null ? rect.top : Math.min(top, rect.top);
            }
        });
        return top === null ? null : window.innerHeight - top + GAP;
    }

    function place() {
        if (!region) {
            return;
        }
        const bottom = measureBottom();
        if (bottom === null) {
            region.style.removeProperty('--evo-notice-bottom');
        } else {
            region.style.setProperty('--evo-notice-bottom', Math.round(bottom) + 'px');
        }
    }

    function getRegion() {
        if (region && region.isConnected) {
            place();
            return region;
        }
        region = document.createElement('div');
        region.id = 'evoNotice';
        region.setAttribute('role', 'status');
        document.body.appendChild(region);
        settling = true;
        window.requestAnimationFrame(function () {
            settling = false;
        });
        place();
        if (!observer) {
            observer = new MutationObserver(function () {
                if (region.childElementCount) {
                    place();
                }
            });
            // 帯とモーダルは、中身かクラスが変わって出る
            observer.observe(document.body, {childList: true, subtree: true, attributes: true, attributeFilter: ['class']});
        }
        window.addEventListener('resize', place);
        document.addEventListener('scroll', function () {
            if (region.childElementCount) {
                place();
            }
        }, {capture: true, passive: true});
        return region;
    }

    function close(item) {
        if (!item.isConnected) {
            return;
        }
        item.classList.add('is-leaving');
        // 消える動きを止めている環境（prefers-reduced-motion）でも消えるよう、animationend を待ちすぎない
        const remove = function () {
            item.remove();
        };
        item.addEventListener('animationend', remove, {once: true});
        window.setTimeout(remove, 400);
    }

    function append(item, duration) {
        getRegion().appendChild(item);
        place();
        let timer = null;
        let hovered = false;
        let focused = false;
        // 乗っている・中にフォーカスがある、のどちらかの間は止め、両方が外れたら数え直す
        const update = function () {
            window.clearTimeout(timer);
            if (hovered || focused) {
                return;
            }
            timer = window.setTimeout(function () {
                close(item);
            }, duration);
        };
        item.addEventListener('mouseenter', function () {
            hovered = true;
            update();
        });
        item.addEventListener('mouseleave', function () {
            hovered = false;
            update();
        });
        item.addEventListener('focusin', function () {
            focused = true;
            update();
        });
        item.addEventListener('focusout', function (event) {
            focused = item.contains(event.relatedTarget);
            update();
        });
        update();
    }

    function actionButton(item, action) {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'evo-notice-action';
        button.textContent = String(action.label);
        button.setAttribute('aria-keyshortcuts', ACTION_KEY);
        button.title = String(action.label) + ' (' + ACTION_KEY + ')';
        button.addEventListener('click', function () {
            if (button.disabled) {
                return;
            }
            button.disabled = true;
            const settle = function (done) {
                if (done === false) {
                    button.disabled = false;
                    return;
                }
                close(item);
            };
            if (typeof action.onPress !== 'function') {
                settle(window.EvoCsrf.post(action.post));
                return;
            }
            Promise.resolve(action.onPress()).then(settle, function (error) {
                console.error(error);
                settle(false);
            });
        });
        return button;
    }

    function show(message, options) {
        const action = options && options.action;
        const item = document.createElement('div');
        item.className = 'evo-notice';

        const text = document.createElement('p');
        text.className = 'evo-notice-message';
        text.textContent = String(message);
        item.appendChild(text);

        if (action) {
            item.appendChild(actionButton(item, action));
        }

        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'evo-notice-close';
        button.setAttribute('aria-label', EvoNotice.closeLabel);
        button.title = EvoNotice.closeLabel;
        button.textContent = '×';
        button.addEventListener('click', function () {
            close(item);
        });
        item.appendChild(button);

        const duration = action ? ACTION_DURATION : DURATION;
        getRegion();
        if (settling) {
            window.requestAnimationFrame(function () {
                append(item, duration);
            });
        } else {
            append(item, duration);
        }
        return item;
    }

    // F8: いちばん新しい知らせのボタンへフォーカスを移す。Esc: フォーカスのある知らせを閉じ、フォーカスを元の場所へ戻す
    document.addEventListener('keydown', function (event) {
        if (!region || event.altKey || event.ctrlKey || event.metaKey || event.shiftKey) {
            return;
        }
        if (event.key === ACTION_KEY) {
            const buttons = region.querySelectorAll('.evo-notice:not(.is-leaving) .evo-notice-action');
            if (!buttons.length) {
                return;
            }
            event.preventDefault();
            if (!region.contains(document.activeElement)) {
                returnFocus = document.activeElement;
            }
            buttons[buttons.length - 1].focus();
            return;
        }
        if (event.key !== 'Escape' || !region.contains(document.activeElement)) {
            return;
        }
        event.preventDefault();
        close(document.activeElement.closest('.evo-notice'));
        if (returnFocus && returnFocus.isConnected) {
            returnFocus.focus();
        }
        returnFocus = null;
    });

    const EvoNotice = {
        // header.inc.php が言語に合わせて上書きする
        closeLabel: 'Close',
        show: show,
    };

    // 読み上げ（role="status"）は、空の領域が先にあるほうが中身の追加を拾う
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', getRegion);
    } else {
        getRegion();
    }

    window.EvoNotice = EvoNotice;
})();
