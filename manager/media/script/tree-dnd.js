/**
 * ツリーの行をドラッグして、別の行の上に落とす動き。jQuery には依存しない。
 * 持つのは動きだけ（行をつかむ・落とす先の印・待って開く・端での縦の送り）。どの行を動かせるか・どこに落とせるか・
 * 落としたら何をするかは、使う側が rules の関数で渡す（リソースツリーは tree.js の resourceTreeDragRules）。
 *
 * EvoTreeDnd.bind(rules)
 * - rules.pane: 縦にスクロールする箱のセレクター。この外には落とせない
 * - rules.bar: 箱の上端に貼り付いたボタンの帯のセレクター（端の判定から除く。帯の上には落とせない）
 * - rules.row: 行のセレクター
 * - rules.type: dataTransfer に入れる独自の種類。text/plain は入れない（本文の入力欄に落としたときに文字が入るため）
 * - rules.value(row): dataTransfer に入れる値
 * - rules.canDrag(row): つかんでよい行か
 * - rules.target(dragged, row, ratio): 落とす先。{row: 印を付ける行, place: 'into', ほか自由} を返し、落とせなければ null。
 *   row は乗っている行（行の無い、ツリーの下の空いた場所では null）、ratio は行の中の縦の位置（上端 0 〜 下端 1）。
 *   place は印のクラス（is-drop-<place>）になる
 * - rules.canOpen(row)・rules.open(row): 閉じたフォルダーの上で待ったときに開く
 * - rules.drop(dragged, target): 落としたとき。target は rules.target() が返したもの
 *
 * リスナーは document に 1 回だけ登録し、行には押した瞬間に draggable を付けて、離したら外す。
 * 行の HTML を描き直しても、プラグインが行の HTML を替えても、登録し直さなくてよい
 */
(function () {
    'use strict';

    if (window.EvoTreeDnd) {
        return;
    }

    // 閉じたフォルダーの上でとどまってから、開くまでの時間
    const OPEN_DELAY = 700;
    // 縦に送り始める、端からの距離（px）と、送る速さ（px/秒。端に近いほど速い）
    const EDGE = 32;
    const SPEED_MIN = 60;
    const SPEED_MAX = 720;

    function bind(rules) {
        // 押している行（draggable を付けた行）と、押した画像（行ではなく画像のドラッグが始まらないようにした画像）
        let armed = null;
        let armedImage = null;
        // ドラッグしている行
        let dragged = null;
        let marked = null;
        let openTimer = null;
        let openRow = null;
        let frame = 0;
        let frameTime = 0;
        // 送り残した 1px 未満の量（scrollTop は、端数を切り捨てるブラウザーがある）
        let rest = 0;
        // 前のフレームで送り終えた位置
        let lastTop = 0;
        let pointerY = 0;

        function element(node) {
            return node instanceof Element ? node : (node && node.parentElement) || null;
        }

        function paneOf(node) {
            const el = element(node);
            return el ? el.closest(rules.pane) : null;
        }

        function inBar(node) {
            const el = element(node);
            return !!el && !!el.closest(rules.bar);
        }

        // 乗っている行。字下げの余白の上では、同じ高さにある行を返す
        function rowAt(event, pane) {
            const direct = element(event.target).closest(rules.row);
            if (direct) {
                return direct;
            }
            const rect = pane.getBoundingClientRect();
            const rtl = getComputedStyle(pane).direction === 'rtl';
            const x = rtl ? rect.right - pane.clientWidth + 16 : rect.left + pane.clientWidth - 16;
            const beside = document.elementFromPoint(x, event.clientY);
            const row = beside ? beside.closest(rules.row) : null;
            return row && pane.contains(row) ? row : null;
        }

        function targetAt(event) {
            const pane = paneOf(event.target);
            if (!pane || inBar(event.target)) {
                return { row: null, target: null };
            }
            const row = rowAt(event, pane);
            let ratio = 0;
            if (row) {
                const rect = row.getBoundingClientRect();
                ratio = rect.height ? Math.min(Math.max((event.clientY - rect.top) / rect.height, 0), 1) : 0;
            }
            return { row: row, target: rules.target(dragged, row, ratio) };
        }

        function clearMark() {
            if (marked) {
                marked.row.classList.remove('is-drop-' + marked.place);
                marked = null;
            }
        }

        function mark(target) {
            if (marked && target && marked.row === target.row && marked.place === target.place) {
                return;
            }
            clearMark();
            if (target) {
                target.row.classList.add('is-drop-' + target.place);
                marked = target;
            }
        }

        function waitToOpen(row) {
            if (row === openRow) {
                return;
            }
            window.clearTimeout(openTimer);
            openRow = row;
            if (!row || !rules.canOpen(row)) {
                return;
            }
            openTimer = window.setTimeout(function () {
                if (dragged && openRow === row && row.isConnected && rules.canOpen(row)) {
                    rules.open(row);
                }
            }, OPEN_DELAY);
        }

        // 1 秒に送る量。上へは負、端から離れていれば 0
        function scrollSpeed(pane) {
            const rect = pane.getBoundingClientRect();
            const bar = pane.querySelector(rules.bar);
            const fromTop = pointerY - (rect.top + (bar ? bar.offsetHeight : 0));
            const fromBottom = rect.bottom - pointerY;
            const near = Math.min(fromTop, fromBottom);
            if (near >= EDGE) {
                return 0;
            }
            const speed = SPEED_MIN + (SPEED_MAX - SPEED_MIN) * (1 - Math.max(near, 0) / EDGE);
            return fromTop < fromBottom ? -speed : speed;
        }

        function step(now) {
            const pane = document.querySelector(rules.pane);
            const speed = pane && dragged ? scrollSpeed(pane) : 0;
            if (!speed) {
                frame = 0;
                return;
            }
            // Chromium はドラッグのあいだ、端の近くで自分でも縦に送る。その分を引き、二重に送らない
            const direction = speed < 0 ? -1 : 1;
            rest += Math.abs(speed) * Math.min(Math.max(now - frameTime, 0), 100) / 1000;
            rest = Math.max(rest - Math.max((pane.scrollTop - lastTop) * direction, 0), 0);
            const px = Math.trunc(rest);
            pane.scrollTop += px * direction;
            rest -= px;
            lastTop = pane.scrollTop;
            frameTime = now;
            frame = window.requestAnimationFrame(step);
        }

        function stopScroll() {
            window.cancelAnimationFrame(frame);
            frame = 0;
        }

        function leave() {
            clearMark();
            waitToOpen(null);
            stopScroll();
        }

        function disarm() {
            if (armed) {
                armed.removeAttribute('draggable');
                armed = null;
            }
            if (armedImage) {
                armedImage.removeAttribute('draggable');
                armedImage = null;
            }
        }

        function finish() {
            leave();
            if (dragged) {
                dragged.classList.remove('is-dragging');
                dragged = null;
            }
            disarm();
        }

        document.addEventListener('mousedown', function (event) {
            // ドラッグしていた行が描き直しで消えると dragend が届かないので、次に押したときにも片付ける
            finish();
            const target = element(event.target);
            const row = event.button === 0 && paneOf(target) ? target.closest(rules.row) : null;
            if (!row || !rules.canDrag(row)) {
                return;
            }
            armed = row;
            row.draggable = true;
            if (target.tagName === 'IMG') {
                armedImage = target;
                target.draggable = false;
            }
        });
        document.addEventListener('mouseup', disarm);

        document.addEventListener('dragstart', function (event) {
            const el = element(event.target);
            const row = el ? el.closest(rules.row) : null;
            if (!row || row !== armed) {
                return;
            }
            dragged = row;
            const data = event.dataTransfer;
            data.clearData();
            data.setData(rules.type, String(rules.value(row)));
            data.effectAllowed = 'move';
            const rect = row.getBoundingClientRect();
            data.setDragImage(row, event.clientX - rect.left, event.clientY - rect.top);
            row.classList.add('is-dragging');
        });

        document.addEventListener('dragover', function (event) {
            if (!dragged) {
                return;
            }
            if (!dragged.isConnected) {
                finish();
                return;
            }
            if (!paneOf(event.target)) {
                leave();
                return;
            }
            const at = targetAt(event);
            if (at.target) {
                event.preventDefault();
                event.dataTransfer.dropEffect = 'move';
            }
            mark(at.target);
            waitToOpen(at.row);
            pointerY = event.clientY;
            if (!frame) {
                frameTime = performance.now();
                rest = 0;
                lastTop = document.querySelector(rules.pane).scrollTop;
                frame = window.requestAnimationFrame(step);
            }
        });

        // 箱の外へ出たとき。窓の外と、本文のエディターの iframe の中では、この文書に dragover が届かない
        document.addEventListener('dragleave', function (event) {
            if (dragged && !paneOf(event.relatedTarget)) {
                leave();
            }
        });

        document.addEventListener('drop', function (event) {
            if (!dragged || !paneOf(event.target)) {
                return;
            }
            const at = targetAt(event);
            const row = dragged;
            finish();
            if (at.target) {
                event.preventDefault();
                rules.drop(row, at.target);
            }
        });

        document.addEventListener('dragend', finish);
    }

    window.EvoTreeDnd = { bind: bind };
})();
