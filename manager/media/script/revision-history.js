/**
 * 「変更履歴」のタブ。中身（data-revision-history 属性の URL、a=153）は、タブが初めて見えたときに読む。
 * 行の「比較」は、画面を移らずに EvoDialog で開く。ダイアログはフォームの外にあるので、中の欄は保存にも未保存の判定にも入らない。
 */
(function () {
    'use strict';

    let library = null;

    // jsdiff は、初めて比べるときに読む
    function loadLibrary(url) {
        if (window.Diff) {
            return Promise.resolve();
        }
        library = library || new Promise(function (resolve, reject) {
            const script = document.createElement('script');
            script.src = url;
            script.onload = resolve;
            script.onerror = function () {
                library = null;
                script.remove();
                reject(new Error(url));
            };
            document.head.append(script);
        });
        return library;
    }

    function el(name, className, text) {
        const node = document.createElement(name);
        if (className) {
            node.className = className;
        }
        if (text !== undefined) {
            node.textContent = text;
        }
        return node;
    }

    function init(host) {
        const url = host.dataset.revisionHistory;
        const text = JSON.parse(host.dataset.messages);

        // 断った理由は、応答の本文（HTML エスケープ済みの 1 文）に入っている
        function request(query) {
            return Evo.fetch(url + query).then(function (response) {
                return response.ok ? response : response.text().then(function (reason) {
                    throw new Error(new DOMParser().parseFromString(reason, 'text/html').body.textContent);
                });
            });
        }

        function loadList() {
            host.replaceChildren(el('p', '', text.loading));
            request('').then(response => response.text()).then(function (html) {
                host.innerHTML = html;
            }).catch(function (e) {
                host.replaceChildren(el('p', 'warning', e.message || text.failed));
            });
        }

        function compare(id, withWhat) {
            const box = el('div', 'revision-compare');
            box.tabIndex = -1;
            let latest = 0;

            function button(label, id, withWhat, current) {
                const node = el('button', 'button', label);
                node.type = 'button';
                node.disabled = !id;
                if (current) {
                    node.setAttribute('aria-current', 'true');
                }
                node.addEventListener('click', () => show(id, withWhat));
                return node;
            }

            function draw(data) {
                const head = el('div', 'revision-head');
                const date = el('h3', '', data.date);
                if (data.isCurrent) {
                    date.append(' ', el('span', 'revision-current', text.current));
                }
                const modes = el('p', 'revision-modes');
                if (!data.isCurrent) {
                    modes.append(button(text.withCurrent, data.id, 'current', data.with === 'current'));
                }
                if (data.older) {
                    modes.append(button(text.withPrevious, data.id, 'previous', data.with === 'previous'));
                }
                const nav = el('span', 'revision-nav');
                nav.append(button(text.older, data.older, data.with), button(text.newer, data.newer, data.with));
                modes.append(nav);
                const source = el('p', '', data.source + ' / ' + text.user + ': ');
                source.append(el('strong', '', data.user));
                head.append(date, source, modes);
                if (window.documentDirty && data.with === 'current') {
                    head.append(el('p', 'warning', text.unsaved));
                }
                box.replaceChildren(head);
                if (data.items.length) {
                    ['del', 'ins'].forEach(function (name, i) {
                        const legend = el('p', 'revision-legend');
                        legend.append(el(name, '', data.sides[i]), el('span', '', data.details[i].date), el('strong', '', data.details[i].user));
                        box.append(legend);
                    });
                } else {
                    box.append(el('p', '', text.noDifference));
                }
                if (data.hasDeletedTmplvar) {
                    box.append(el('p', '', text.deletedTmplvar));
                }
                EvoRevisionDiff.render(box, data.items, Object.assign({}, text, { before: data.sides[0], after: data.sides[1] }));
            }

            function show(id, withWhat) {
                const turn = ++latest;
                box.setAttribute('aria-busy', 'true');
                Promise.all([
                    request('&rev=' + id + '&with=' + withWhat).then(response => response.json()),
                    loadLibrary(host.dataset.diffLibrary)
                ]).then(function (results) {
                    if (turn === latest) {
                        draw(results[0]);
                    }
                }).catch(function (e) {
                    if (turn === latest) {
                        box.replaceChildren(el('p', 'warning', e.message || text.failed));
                    }
                }).finally(function () {
                    if (turn === latest && box.isConnected) {
                        box.removeAttribute('aria-busy');
                        box.parentElement.scrollTop = 0;
                        // 押したボタンは描き直しで消えるので、キーボードの操作が続くように中身へ移す
                        box.focus({ preventScroll: true });
                    }
                });
            }

            box.append(el('p', '', text.loading));
            EvoDialog.alert('', text.title, null, { node: box, wide: true, okLabel: text.close });
            show(id, withWhat);
        }

        host.addEventListener('click', function (e) {
            const button = e.target.closest('[data-revision-compare]');
            if (button) {
                compare(button.dataset.revisionCompare, button.dataset.with);
            }
        });

        // タブの切り替えは、押す・覚えたタブを開く・プラグインが開くの 3 通りあるので、見えたことで判断する
        const observer = new IntersectionObserver(function (entries) {
            if (entries.some(entry => entry.isIntersecting)) {
                observer.disconnect();
                loadList();
            }
        });
        observer.observe(host.parentElement);
    }

    // シェルの画面遷移のたびに読み直されるので、まだ動いていないタブだけを始める
    document.querySelectorAll('[data-revision-history]:not([data-bound])').forEach(function (host) {
        host.dataset.bound = '1';
        init(host);
    });
})();
