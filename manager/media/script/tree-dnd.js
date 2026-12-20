/**
 * ツリーの行をドラッグして、別の行の上や行の間に落とす動き。jQuery には依存しない。
 * 持つのは動きだけ（行をつかむ・落とす先の印・行を避けさせる・待って開く・端での縦の送り）。どの行を動かせるか・どこに落とせるか・
 * 落としたら何をするかは、使う側が rules の関数で渡す（リソースツリーは resource-tree.js の resourceTreeDragRules）。
 *
 * EvoTreeDnd.bind(rules)
 * - rules.pane: 縦にスクロールする箱のセレクター。この外には落とせない
 * - rules.bar: 箱の上端に貼り付いたボタンの帯のセレクター（端の判定から除く。帯の上には落とせない）
 * - rules.row: 行のセレクター
 * - rules.type: dataTransfer に入れる独自の種類。text/plain は入れない（本文の入力欄に落としたときに文字が入るため）
 * - rules.value(row): dataTransfer に入れる値
 * - rules.canDrag(row): つかんでよい行か
 * - rules.target(dragged, row, ratio): 落とす先。{row: 印を付ける行, place, ほか自由} を返し、落とせなければ null。
 *   row は乗っている行（行の無い、ツリーの下の空いた場所では null）、ratio は行の中の縦の位置（上端 0 〜 下端 1）。
 *   place は印のクラス（is-drop-<place>）になる: into は行の上、before・after は行の前・後ろの線。
 *   before・after のときは、線の上下の数行を避けさせて隙間を開ける。避ける量は --drop-shift（下向きが正。線に近い行ほど 1 に近い）で
 *   行に渡し、長さと動きは CSS の is-drop-shift が決める。行の位置の判定は、避ける前の位置で行う
 *   （避けた位置で判定すると、境目で前後に揺れ続ける）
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
    // 行の間に落とすときに避ける行の数（線の上と下にそれぞれ）。線から離れるほど小さく避け、外側の行に重ならないようにする
    const SHIFT_ROWS = 3;

    function bind(rules) {
        // 押している行（draggable を付けた行）と、押した画像（行ではなく画像のドラッグが始まらないようにした画像）
        let armed = null;
        let armedImage = null;
        // ドラッグしている行
        let dragged = null;
        // 印を付けている落とす先と、避けさせている行（行 => 避ける量）
        let marked = null;
        let shifted = new Map();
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

        // 行の、避ける前（CSS の transform が掛かる前）の縦の範囲。動いている途中でも、今ずれている量を引いて求める
        function restingRect(row) {
            const rect = row.getBoundingClientRect();
            const transform = getComputedStyle(row).transform;
            const shift = transform === 'none' ? 0 : new DOMMatrixReadOnly(transform).m42;
            return { top: rect.top - shift, bottom: rect.bottom - shift, height: rect.height };
        }

        // 見えている行（閉じたフォルダーの中の行を除く）を、上から順に
        function visibleRows(pane) {
            return Array.prototype.filter.call(pane.querySelectorAll(rules.row), function (row) {
                return row.offsetHeight > 0;
            });
        }

        // その高さにある行と、行の中の縦の位置。字下げの余白や、避けて開いた隙間の上でも、同じ高さの行を返す。
        // 行と行の間の細い余白では、すぐ下の行の上端とみなす。どの行とも決められない高さ（プラグインが別の HTML に替えた行の上など）は null
        function rowAt(event, pane) {
            const y = event.clientY;
            const direct = element(event.target).closest(rules.row);
            if (direct) {
                const rect = restingRect(direct);
                if (rect.height && y >= rect.top && y < rect.bottom) {
                    return { row: direct, ratio: (y - rect.top) / rect.height };
                }
            }
            const rows = visibleRows(pane);
            // 見た目の位置で、下端が y より下にある最初の行を探す。避けている量は行の高さより小さいので、答えはその前後 1 行の中にある
            let low = 0;
            let high = rows.length;
            while (low < high) {
                const middle = (low + high) >> 1;
                if (rows[middle].getBoundingClientRect().bottom > y) {
                    high = middle;
                } else {
                    low = middle + 1;
                }
            }
            for (let i = Math.max(low - 1, 0); i <= low + 1 && i < rows.length; i++) {
                const rect = restingRect(rows[i]);
                if (y >= rect.bottom) {
                    continue;
                }
                if (y >= rect.top) {
                    return { row: rows[i], ratio: (y - rect.top) / rect.height };
                }
                if (i === 0) {
                    break;
                }
                return rect.top - y < rect.height / 2 ? { row: rows[i], ratio: 0 } : null;
            }
            return { row: null, ratio: 0 };
        }

        function targetAt(event) {
            const pane = paneOf(event.target);
            const at = !pane || inBar(event.target) ? null : rowAt(event, pane);
            return at ? { row: at.row, target: rules.target(dragged, at.row, at.ratio) } : { row: null, target: null };
        }

        // 線の上下の行を避けさせる。rows は [行, 避ける量] の並び（空ならすべて元に戻す）
        function shiftRows(rows) {
            const next = new Map(rows);
            shifted.forEach(function (amount, row) {
                if (!next.has(row)) {
                    row.classList.remove('is-drop-shift');
                    row.style.removeProperty('--drop-shift');
                }
            });
            next.forEach(function (amount, row) {
                row.classList.add('is-drop-shift');
                row.style.setProperty('--drop-shift', amount);
            });
            shifted = next;
        }

        function rowsAround(target) {
            const rows = visibleRows(target.row.closest(rules.pane));
            const below = rows.indexOf(target.row) + (target.place === 'after' ? 1 : 0);
            const around = [];
            for (let i = 0; i < SHIFT_ROWS; i++) {
                const amount = Number((1 - i / SHIFT_ROWS).toFixed(2));
                [[rows[below - 1 - i], -amount], [rows[below + i], amount]].forEach(function (item) {
                    if (item[0]) {
                        around.push(item);
                    }
                });
            }
            return around;
        }

        // 落とす先の印を付け替える。同じ場所を指しているあいだは何もしない（動きをやり直さない）
        function mark(target) {
            if (marked && target && marked.row === target.row && marked.place === target.place) {
                return;
            }
            if (marked) {
                marked.row.classList.remove('is-drop-' + marked.place);
            }
            marked = null;
            shiftRows(target && target.place !== 'into' ? rowsAround(target) : []);
            if (target) {
                target.row.classList.add('is-drop-' + target.place);
                // 付け終えてから覚える。途中で例外になっても、次に印を外すところでまた落ちないように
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
            mark(null);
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

        function hover(event) {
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
            // 行の間を指しているあいだに開くと、指している場所が動いてしまう
            waitToOpen(at.target && at.target.place !== 'into' ? null : at.row);
            pointerY = event.clientY;
            if (!frame) {
                frameTime = performance.now();
                rest = 0;
                lastTop = document.querySelector(rules.pane).scrollTop;
                frame = window.requestAnimationFrame(step);
            }
        }

        // Chromium は、下の要素が変わったとき dragover でなく dragenter だけを出し、それが受け入れられていないと、離しても drop にならない。
        // 行が避けて下の要素が入れ替わった直後に離しても落とせるよう、どちらでも同じに受ける
        document.addEventListener('dragenter', hover);
        document.addEventListener('dragover', hover);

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
