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
            box.append(el('p', 'revision-item-note', text.tooDifferent), side('del', text.before, before, text), side('ins', text.after, after, text));
            return;
        }
        parts.forEach(function (part, i) {
            box.append(part.added || part.removed
                ? el(part.added ? 'ins' : 'del', '', part.value)
                : unchanged(part.value, i === 0, i === parts.length - 1, text));
        });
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
            if (toggle.checked) {
                drawDiff(box, before, after, text);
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
