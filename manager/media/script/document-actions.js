// 文書の操作（編集・移動・複製・削除・公開・非公開・削除の取り消し・完全に削除）の確認と、右クリックメニューの状態での出し分けと、項目を押したあとの処理。
// メニューの開閉・位置・キーボードは context-menu.js（EvoContextMenu）。
// header.inc.php が全画面で読み込む。ツリーの右クリックメニュー・投稿画面・リソースの画面・一覧の行メニュー・一覧の一括操作が、
// 確認とトップページなどの警告を operations の表から引く（入口ごとに確認の文言や if を持たない）。
// シェルは画面を開き直すたびにスクリプトを動かし直すので、登録は 1 回だけにする。
if (!window.EvoDocumentActions) {
    window.EvoDocumentActions = {};
    (function () {
        // header.inc.php が ex_docapi.php の actionConfig() の値を入れる。
        // ids: 設定名（トップページ・エラーページなど、止めるページ。順に当てる）=> その設定のリソースの ID / lang: 言語キー => 文言
        // menu: 右クリックメニューの状態での出し分け（document_menu.class.php の DocumentMenu::stateConfig()）
        window.EvoDocumentActions.config = {ids: {}, lang: {}, menu: {hide: {}, canPublish: false}};

        // 操作ごとの定義の表。
        //   confirm: 1 件の確認の文言のキー
        //   batch: 一括の確認の文言のキー（%s に選んだ件数を入れる。無い操作は一括に使わない）
        //   children: 子があるときに確認へ足す行のキー
        //   guard: 警告の文言のキーの前半（後ろに設定名を付ける）。サイトの設定で使っているページ（config.ids のキー）が
        //     対象に含まれるときは、確認の前に警告で止める
        const operations = {
            delete: {
                confirm: 'confirm_delete_resource',
                batch: 'confirm_batch_delete',
                children: 'confirm_delete_resource_children',
                guard: 'cannot_delete_'
            },
            publish: {confirm: 'confirm_publish', batch: 'confirm_batch_publish'},
            unpublish: {
                confirm: 'confirm_unpublish',
                batch: 'confirm_batch_unpublish',
                guard: 'cannot_unpublish_'
            },
            duplicate: {confirm: 'confirm_resource_duplicate'},
            undelete: {confirm: 'confirm_undelete'},
            // ゴミ箱のリソース 1 件を、子孫ごと完全に削除する（ツリーの右クリックメニューと一覧の行メニュー）
            purge: {confirm: 'confirm_purge_resource', children: 'confirm_purge_resource_children'}
        };

        // 項目を出すかを決める条件の値。リソースの状態 state（published・deleted・draft（下書きがある）・hasChildren の真偽値）に、
        // 利用者の権限（canPublish）を足す。決まりは DocumentMenu の表の hide 列にあり、当てはめるのは
        // EvoContextMenu.applyState()（context-menu.js）
        function menuFacts(state) {
            return Object.assign({canPublish: window.EvoDocumentActions.config.menu.canPublish}, state);
        }

        // メニューの要素 menu の項目を、リソースの状態 state で出し分ける（出し分けの規則は EvoContextMenu.applyState()）。
        // ツリー（resource-tree.js の openTreeMenu()）が開く直前に呼ぶ。一覧の行メニューは bindRows() が同じ規則で当てる
        window.EvoDocumentActions.applyMenuState = function (menu, state) {
            window.EvoContextMenu.applyState(menu, window.EvoDocumentActions.config.menu.hide, menuFacts(state));
        };

        // 行の data 属性（ツリーの行と、一覧の tr で同じ名前）から、perform() に渡すリソース（doc）と、項目の出し分けに使う状態（state）を作る
        window.EvoDocumentActions.fromRow = function (id, data) {
            return {
                doc: {id: id, title: data.title, previewUrl: data.previewUrl, hasChildren: data.hasChildren === '1'},
                state: {
                    published: data.published === '1',
                    deleted: data.deleted === '1',
                    draft: data.draft === '1',
                    // 子の有無を持たない行（プラグインが替えた行）では、子があるとみなして項目を隠さない
                    hasChildren: data.hasChildren !== '0'
                }
            };
        };

        // 一覧の行メニューの設定（resources_list.static.php が initChildMenu() で渡す）
        let menuConfig = null;
        // 行メニューを開いた行（id・title・previewUrl・hasChildren）
        let selected = {id: 0};

        function documentUrl(a, id, suffix) {
            return 'index.php?a=' + a + '&id=' + id + (suffix || '');
        }

        function text(key) {
            // 言語ファイルの文言は「\n\n」で始まるものがあるので、先頭の改行は落とす
            return String(window.EvoDocumentActions.config.lang[key] || '').replace(/^\n+/, '');
        }

        // 操作 name を対象の ids（配列）へ行う前の確認。警告に当たれば警告で止め、確認で OK のときだけ run を呼ぶ。
        // opts: batch（一括の文言を使う）・hasChildren（対象に子のあるリソースがあるか。children の行を足す）・
        //   title（1 件のときの、確認の先頭に出すリソース名。利用者のデータなのでここでエスケープする）
        window.EvoDocumentActions.run = function (name, ids, run, opts) {
            const op = operations[name];
            const settingIds = window.EvoDocumentActions.config.ids;
            const batch = !!(opts && opts.batch);
            const hasChildren = !!(opts && opts.hasChildren);
            const title = opts && opts.title;
            for (let i = 0; i < ids.length; i++) {
                const setting = op.guard && Object.keys(settingIds).find(function (key) {
                    return settingIds[key] && settingIds[key] === ids[i];
                });
                if (setting) {
                    // 一括のときは、どのリソースが当たったか分かるように ID を添える
                    EvoDialog.alert((batch ? 'ID: ' + ids[i] + '\n' : '') + text(op.guard + setting), '', null, {icon: 'warning'});
                    return;
                }
            }
            let message = batch ? text(op.batch).replace('%s', ids.length) : text(op.confirm);
            if (hasChildren && op.children) {
                message += '\n' + text(op.children);
            }
            if (title) {
                message = "'" + Evo.escapeHtml(title) + "'\n\n" + message;
            }
            EvoDialog.confirm(message, '', function (ok) {
                if (ok) {
                    run();
                }
            });
        };

        // 一覧が子を持つと渡した ID か（一覧の外では子なしとして扱う）
        function withChildren(id) {
            return !!menuConfig && menuConfig.withChildren.indexOf(id) !== -1;
        }

        // 画面の上の操作ボタン（data-doc-action="edit|move|duplicate|delete"）。
        // 確認が要るもの（duplicate・delete）は operations の表を引く。delete は data-has-children で子の有無を受ける
        const buttonActions = {
            edit: function (id) {
                EvoShell.go(documentUrl(27, id));
            },
            move: function (id) {
                EvoShell.go(documentUrl(51, id));
            },
            duplicate: function (id) {
                window.EvoDocumentActions.run('duplicate', [id], function () {
                    EvoCsrf.post(documentUrl(94, id));
                });
            },
            delete: function (id, data) {
                window.EvoDocumentActions.run('delete', [id], function () {
                    EvoCsrf.post(documentUrl(6, id));
                }, {hasChildren: data.hasChildren === '1'});
            }
        };

        // 右クリックメニューの項目のうち、確かめてから POST する操作。キーは action の番号、値は operations の名前
        const postMenuActions = {
            94: 'duplicate',
            61: 'publish',
            62: 'unpublish',
            6: 'delete',
            63: 'undelete',
            64: 'purge'
        };

        // 右クリックメニューの項目を押したあとの処理（ツリーと一覧で同じ）。
        // key: DocumentMenu のキー / doc: 対象のリソース（id・title・previewUrl・hasChildren）/
        // returnQuery: 操作のあとの戻り先に足すクエリ（一覧の今のページ・並べ替え・検索語）/
        // before: 移る・送る・窓を開く直前に呼ぶ（確認で取りやめたら呼ばない）
        window.EvoDocumentActions.perform = function (key, doc, returnQuery, before) {
            const a = String(key);
            const id = Number(doc.id);
            const start = before || function () {};
            if (postMenuActions[a]) {
                window.EvoDocumentActions.run(postMenuActions[a], [id], function () {
                    start();
                    EvoCsrf.post(documentUrl(a, id, returnQuery));
                }, {hasChildren: doc.hasChildren, title: doc.title});
                return;
            }
            start();
            if (a === 'pv') { // preview（同じ窓を使い回す）
                window.open(doc.previewUrl, 'previeWin');
            } else if (a === '4' || a === '72') { // new document・new weblink
                EvoShell.go('index.php?a=' + a + '&pid=' + id);
            } else { // edit・view・children list・move・下書き
                EvoShell.go(documentUrl({createDraft: 132, editDraft: 131}[a] || a, id, a === '51' ? returnQuery : ''));
            }
        };

        // 一覧の行メニューの項目（resources_list.static.php の getContextMenu() が onclick から呼ぶ）
        window.EvoDocumentActions.menu = function (key) {
            if (menuConfig) {
                window.EvoDocumentActions.perform(key, selected, menuConfig.returnQuery);
            }
        };

        // 表は画面の差し替えで消えるので、画面ごとに呼ばれて新しい表に登録する。
        // 行（tr）の data-published・data-deleted・data-draft・data-title・data-preview-url・data-has-children に行の状態を持つ
        window.EvoDocumentActions.initChildMenu = function (config) {
            menuConfig = config;
            Evo.ready(function () {
                window.EvoContextMenu.bindRows({
                    root: document.querySelector('[data-table="children"]'),
                    menuId: config.menuId,
                    rtl: config.rtl,
                    hide: window.EvoDocumentActions.config.menu.hide,
                    onOpen: function (id, row) {
                        const target = window.EvoDocumentActions.fromRow(id, row.dataset);
                        selected = target.doc;
                        return menuFacts(target.state);
                    }
                });
            });
        };

        // 一覧の一括操作のボタン（button[data-batch-op="<operations の名前>"]）。確かめてから、同じボタンで送信し直す。
        // 選んだ ID は、チェックした行と、ほかのページの分の hidden（data-table.js）の batch[]
        document.addEventListener('click', function (e) {
            const button = window.Evo.closest(e, 'button[data-batch-op]');
            if (!button || !button.form) {
                return;
            }
            e.preventDefault();
            const ids = Array.from(button.form.querySelectorAll('input[name="batch[]"]'))
                .filter(function (el) {
                    return el.type !== 'checkbox' || el.checked;
                })
                .map(function (el) {
                    return Number(el.value);
                });
            window.EvoDocumentActions.run(
                button.dataset.batchOp,
                ids,
                function () {
                    button.form.requestSubmit(button);
                },
                {
                    batch: true,
                    hasChildren: ids.some(function (id) {
                        return withChildren(id);
                    })
                }
            );
        });

        document.addEventListener('click', function (e) {
            const el = window.Evo.closest(e, '[data-doc-action]');
            if (el && buttonActions[el.dataset.docAction]) {
                e.preventDefault();
                buttonActions[el.dataset.docAction](Number(el.dataset.docId), el.dataset);
            }
        });
    })();
}
