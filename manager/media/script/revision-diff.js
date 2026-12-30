/**
 * 2 つの内容の、項目ごとの差分の表示。EvoRevisionDiff.render(root, items, text)
 * - items: [{key, label, before: {text, note}, after: {text, note}}]（EvoDocumentRevisionView の differences()）
 * - text: before・after（前後の内容の呼び方）・markup・markupOnly・tooDifferent・expand・empty
 * 値は textContent で入れ、HTML として扱わない。差分の計算は jsdiff（media/script/jsdiff/）で、呼ぶ側が先に読み込む。
 */
(function () {
    'use strict';

    if (window.EvoRevisionDiff) {
        return;
    }

    // これより長く計算が続くときは、差分をあきらめて前後の全文を並べる（ミリ秒）
    var TIMEOUT = 1500;
    // 変わっていない部分がこれより長いときは、前後だけを残して畳む（文字）
    var FOLD_OVER = 400;
    var FOLD_EDGE = 120;
    // 行ごとの差分で、変わった行の前後に残す、変わっていない行の数
    var CONTEXT_LINES = 3;
    var BLOCKS = 'address,article,aside,blockquote,br,dd,div,dl,dt,figcaption,figure,footer,h1,h2,h3,h4,h5,h6,header,hr,li,main,nav,ol,p,pre,section,table,tr,ul';

    function el(name, className, content) {
        var node = document.createElement(name);
        if (className) {
            node.className = className;
        }
        if (content !== undefined) {
            node.textContent = content;
        }
        return node;
    }

    function hasMarkup(value) {
        return /<[a-z!\/][^>]*>/i.test(value);
    }

    // タグを除いた文章。段落や改行の位置は残す。DOMParser の文書では、スクリプトも画像の読み込みも動かない
    function plainText(value) {
        if (!hasMarkup(value)) {
            return value;
        }
        var doc = new DOMParser().parseFromString(value, 'text/html');
        doc.querySelectorAll('script,style').forEach(function (node) {
            node.remove();
        });
        doc.querySelectorAll(BLOCKS).forEach(function (node) {
            node.after('\n');
        });
        return doc.body.textContent.replace(/[ \t]*\r?\n\s*/g, '\n').trim();
    }

    function unchanged(value, isFirst, isLast, text) {
        if (value.length <= FOLD_OVER) {
            return document.createTextNode(value);
        }
        var head = isFirst ? 0 : FOLD_EDGE;
        var tail = isLast ? 0 : FOLD_EDGE;
        var node = el('span');
        var button = el('button', 'evo-link-button revision-fold', text.expand);
        button.type = 'button';
        button.addEventListener('click', function () {
            button.replaceWith(value.slice(head, value.length - tail));
        });
        node.append(value.slice(0, head), button, value.slice(value.length - tail));
        return node;
    }

    function side(name, label, value, text) {
        var node = el('div', 'revision-side');
        var body = el(name, '', value === '' ? text.empty : value);
        node.append(el('strong', '', label), body);
        return node;
    }

    function drawBoth(box, before, after, text) {
        box.append(el('p', 'revision-item-note', text.tooDifferent), side('del', text.before, before, text), side('ins', text.after, after, text));
    }

    function drawDiff(box, before, after, text) {
        box.replaceChildren();
        if (before === '' || after === '') {
            if (before !== '') {
                box.append(el('del', '', before));
            }
            if (after !== '') {
                box.append(el('ins', '', after));
            }
            return;
        }
        var parts = Diff.diffWordsWithSpace(before, after, { timeout: TIMEOUT });
        if (!parts) {
            drawBoth(box, before, after, text);
            return;
        }
        parts.forEach(function (part, i) {
            box.append(part.added || part.removed
                ? el(part.added ? 'ins' : 'del', '', part.value)
                : unchanged(part.value, i === 0, i === parts.length - 1, text));
        });
    }

    // 行末をそろえる。最後の行に改行が無いだけの違いを、変わった行にしない
    function toLines(value) {
        value = value.replace(/\r\n?/g, '\n');
        return value === '' || value.endsWith('\n') ? value : value + '\n';
    }

    // name は del・ins・div（変わっていない行）。chunks は [{value, changed}] で、changed の部分に印を付ける
    function appendLines(box, name, chunks) {
        var line = el(name, 'revision-line');
        chunks.forEach(function (chunk) {
            chunk.value.split('\n').forEach(function (value, i) {
                if (i > 0) {
                    box.append(line);
                    line = el(name, 'revision-line');
                }
                if (value !== '') {
                    line.append(chunk.changed ? el('mark', '', value) : value);
                }
            });
        });
        if (line.hasChildNodes()) {
            box.append(line);
        }
    }

    // 書き換わった行の、変わった語。計算の時間が残っていないか、同じ部分が少なくて印が細切れになるなら null
    function changedWords(removed, added, timeLeft) {
        var parts = timeLeft > 0 ? Diff.diffWordsWithSpace(removed, added, { timeout: timeLeft }) : null;
        if (!parts) {
            return null;
        }
        var common = parts.reduce(function (sum, part) {
            return sum + (part.added || part.removed ? 0 : part.value.trim().length);
        }, 0);
        return common * 3 < Math.min(removed.length, added.length) ? null : parts;
    }

    function drawUnchangedLines(box, value, isFirst, isLast, text) {
        var lines = value.split('\n').slice(0, -1);
        var head = isFirst ? 0 : CONTEXT_LINES;
        var tail = isLast ? 0 : CONTEXT_LINES;
        function append(target, from, to) {
            if (to > from) {
                appendLines(target, 'div', [{ value: lines.slice(from, to).join('\n') + '\n' }]);
            }
        }
        // 1 行だけなら、畳んでも場所は減らない
        if (lines.length <= head + tail + 1) {
            append(box, 0, lines.length);
            return;
        }
        append(box, 0, head);
        var button = el('button', 'evo-link-button revision-fold-lines', text.expand);
        button.type = 'button';
        button.addEventListener('click', function () {
            var hidden = document.createDocumentFragment();
            append(hidden, head, lines.length - tail);
            button.replaceWith(hidden);
        });
        box.append(button);
        append(box, lines.length - tail, lines.length);
    }

    // HTML の差分。変わった行に地を敷き、その中の変わった語に印を付ける
    function drawLineDiff(box, before, after, text) {
        box.replaceChildren();
        var deadline = Date.now() + TIMEOUT;
        var parts = Diff.diffLines(toLines(before), toLines(after), { timeout: TIMEOUT });
        if (!parts) {
            drawBoth(box, before, after, text);
            return;
        }
        for (var i = 0; i < parts.length; i++) {
            var part = parts[i];
            var next = parts[i + 1];
            if (!part.added && !part.removed) {
                drawUnchangedLines(box, part.value, i === 0, i === parts.length - 1, text);
            } else if (part.removed && next && next.added) {
                var words = changedWords(part.value, next.value, deadline - Date.now());
                appendLines(box, 'del', words ? words.filter(word => !word.added).map(word => ({ value: word.value, changed: word.removed })) : [part]);
                appendLines(box, 'ins', words ? words.filter(word => !word.removed).map(word => ({ value: word.value, changed: word.added })) : [next]);
                i++;
            } else {
                appendLines(box, part.added ? 'ins' : 'del', [part]);
            }
        }
    }

    function draw(root, item, text) {
        var section = el('section', 'revision-item');
        section.dataset.key = item.key;
        var head = el('div', 'revision-item-head');
        head.append(el('h4', '', item.label));
        section.append(head);
        [['before', text.before], ['after', text.after]].forEach(function (pair) {
            if (item[pair[0]].note) {
                section.append(el('p', 'revision-item-note', pair[1] + ': ' + item[pair[0]].note));
            }
        });
        var before = item.before.text;
        var after = item.after.text;
        var box = el('div', 'revision-text');
        section.append(box);
        root.append(section);
        if (before === after) {
            // 既定値と同じ文字を明示した TV など。値は同じで、上の補足だけが違う
            box.append(before === '' ? text.empty : before);
            return;
        }
        if (!hasMarkup(before) && !hasMarkup(after)) {
            drawDiff(box, before, after, text);
            return;
        }

        var note = el('p', 'revision-item-note', text.markupOnly);
        box.before(note);
        var label = el('label', 'revision-markup');
        var toggle = el('input');
        toggle.type = 'checkbox';
        label.append(toggle, ' ' + text.markup);
        head.append(label);
        var plainBefore = plainText(before);
        var plainAfter = plainText(after);
        var onlyMarkup = plainBefore === plainAfter;
        function update() {
            note.hidden = !onlyMarkup;
            box.hidden = onlyMarkup && !toggle.checked;
            box.classList.toggle('is-lines', toggle.checked);
            if (toggle.checked) {
                drawLineDiff(box, before, after, text);
            } else if (!onlyMarkup) {
                drawDiff(box, plainBefore, plainAfter, text);
            }
        }
        toggle.addEventListener('change', update);
        update();
    }

    window.EvoRevisionDiff = {
        render: function (root, items, text) {
            items.forEach(function (item) {
                draw(root, item, text);
            });
        }
    };
})();
