/**
 * 「変更履歴」のタブ。中身（data-revision-history 属性の URL、a=154）は、タブが初めて見えたときに読む。
 * 行の「比較」と「復元」は、画面を移らずに EvoDialog で開く。復元と削除は a=155 へ送る（ボタンが出るのは編集画面だけ）。
 * ダイアログはフォームの外にあるので、中の欄は保存にも未保存の判定にも入らない。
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

        // 復元と削除。断られたら理由を出し、画面はそのまま残す
        function send(data, done) {
            Evo.post('index.php', Object.assign({ a: 155, id: host.dataset.document }, data)).then(response => response.json()).then(function (result) {
                if (result.ok) {
                    done(result);
                } else {
                    EvoDialog.alert(Evo.escapeHtml(result.message), '');
                }
            }).catch(() => EvoDialog.alert(Evo.escapeHtml(text.failed), ''));
        }

        function confirmDelete(message, rev) {
            EvoDialog.confirm(Evo.escapeHtml(message + '\n' + text.deleteNote), '', function (ok) {
                if (!ok) {
                    return;
                }
                send({ op: 'delete', rev: rev }, function (result) {
                    EvoNotice.show(result.message);
                    document.querySelector('.revision-count').textContent = result.remaining;
                    loadList();
                });
            });
        }

        // withWhat が restore なら、戻す項目を選ぶ復元のダイアログ。ほかは比較のダイアログ
        function open(id, withWhat) {
            const restoring = withWhat === 'restore';
            let shown = null;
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

            const okButton = () => box.closest('dialog').querySelector('.evo-dialog-ok');
            const checked = () => [...box.querySelectorAll('.revision-pick:checked')].map(input => input.value);

            // 項目の見出しを、戻すかどうかのチェックにする
            function addPicks(items) {
                items.forEach(function (item) {
                    const section = box.querySelector('.revision-item[data-key="' + item.key + '"]');
                    if (!item.restorable) {
                        section.querySelector('.revision-item-head').after(el('p', 'revision-item-note', text.notRestorable));
                        return;
                    }
                    const input = el('input', 'revision-pick');
                    input.type = 'checkbox';
                    input.value = item.key;
                    input.checked = true;
                    const label = el('label');
                    label.append(input, ' ' + item.label);
                    section.querySelector('h4').replaceChildren(label);
                });
            }

            function draw(data) {
                shown = data;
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
                head.append(date, source);
                if (restoring) {
                    head.append(el('p', '', text.restoreNote));
                } else {
                    head.append(modes);
                }
                if (window.documentDirty && data.with !== 'previous') {
                    head.append(el('p', 'warning', restoring ? text.restoreUnsaved : text.unsaved));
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
                if (restoring) {
                    addPicks(data.items);
                    okButton().disabled = !checked().length;
                    return;
                }
                okButton().hidden = !data.canRestore || data.isCurrent;
                // 今の内容と同じ最新の記録は消せない
                if (data.canDelete && !(data.isCurrent && !data.newer)) {
                    const remove = el('button', 'evo-link-button', text.delete);
                    remove.type = 'button';
                    remove.addEventListener('click', () => confirmDelete(text.deleteConfirm, data.id));
                    box.append(remove);
                }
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
                        shown = null;
                        okButton()[restoring ? 'disabled' : 'hidden'] = true;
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
            EvoDialog.confirm('', restoring ? text.restoreTitle : text.title, function (ok) {
                if (!ok || !shown) {
                    return;
                }
                if (!restoring) {
                    open(shown.id, 'restore');
                    return;
                }
                send({ op: 'restore', rev: shown.id, hash: shown.hash, fields: checked() }, function (result) {
                    EvoShell.go(result.url, { discard: true });
                });
            }, {
                node: box,
                wide: true,
                okLabel: restoring ? text.restoreSelected : text.restore,
                cancelLabel: restoring ? undefined : text.close
            });
            // 読み終えて、復元できると分かるまでは押せない
            if (restoring) {
                okButton().disabled = true;
                box.addEventListener('change', function () {
                    okButton().disabled = !checked().length;
                });
            } else {
                okButton().hidden = true;
            }
            show(id, withWhat);
        }

        host.addEventListener('click', function (e) {
            const button = e.target.closest('button');
            if (!button) {
                return;
            }
            if (button.dataset.revisionCompare) {
                open(button.dataset.revisionCompare, button.dataset.with);
            } else if (button.dataset.revisionRestore) {
                open(button.dataset.revisionRestore, 'restore');
            } else if ('revisionDeleteAll' in button.dataset) {
                confirmDelete(text.deleteAllConfirm, 0);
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
