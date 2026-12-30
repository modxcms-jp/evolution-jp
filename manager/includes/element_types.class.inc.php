<?php

/**
 * エレメント（スニペット・チャンク・プラグイン・モジュール・テンプレート・テンプレート変数）の種類の定義
 */
final class EvoElementTypes
{
    /** 名前の列の長さ（文字数。どの種類も同じ） */
    public const NAME_MAX_LENGTH = 50;

    /**
     * 種類 => 定義
     *
     * - table: 本体のテーブル（接頭辞なし）
     * - name_field: 名前の列
     * - label: エラーメッセージに出す名前
     * - title: 種類の名前の言語キー（一覧の見出し・カテゴリー別の一覧の「(種類)」）
     * - inactive: 使われていない状態（プラグインの無効・チャンクの非公開だけ）。field の値が value（文字列で比べる）のとき、
     *   一覧の行に class を付けて薄く出し、label（状態の文言の言語キー）を状態の列に出す。
     *   operations は一覧からまとめて切り替える操作（名前 => label（ボタンの言語キー）・confirm（確認の文の言語キー）・
     *   notice（済んだ知らせの言語キー）・confirm_one（行のメニューの 1 件の確認の文。%s に名前）・icon（行のメニューの画像の $_style のキー）・title（確認の画面の見出し）・continue（混ざったときの続けるボタン）の言語キー・value（field に書く値）・refresh（済んだあと管理画面ごと読み直すか））、
     *   scheduled は公開日・公開終了日（pub_date・unpub_date）を持ち、切り替えで矛盾する日付を外すか
     * - timestamps: 作成日時・更新日時（createdon・editedon）を行に記録する種類か（モジュールは持たない）。記録する経路と時刻は stampFields()
     * - list: 種類ごとの一覧（EvoElementList）の違い（モジュールには無い。listTypes() が返す種類）。
     *   order は並びの名前の前に足す列と、その列の見出しの言語キー（field・label。無ければ null）、
     *   confirm_delete は一覧からの削除の確認の文の言語キー（%s に名前が入る）、
     *   confirm_delete_batch は一覧でまとめて削除するときの確認の文の言語キー（operations() が使う）、
     *   title は一覧の画面の名前（見出し・メニュー・ダッシュボード）の言語キー、intro は画面の説明の言語キー、
     *   new_label は新規作成のボタンの言語キー、icon はダッシュボードの画像の名前
     *   （$_style のキー icons_<名前>_large と、共通の画像 icons/large/<名前>.svg）、
     *   extra_actions はその種類だけのボタン（label は言語キー、action は画面の番号、permission は要る権限、
     *   modal はモーダルで開くか）。一覧の画面の番号は EvoFormFlow の close
     * - search_fields: 検索が内容として探す列（テンプレート変数だけ。ほかは manifest.body_field。読むのは contentFields()）
     * - permissions: new（新規の画面）・edit（編集の画面）・delete（削除）・duplicate（複製）に要る権限
     * - events: before_delete・after_delete のイベント名
     * - actions: delete・duplicate のアクション番号
     * - refresh: 保存・削除・複製のあとに読み直すもの（EvoFormFlow の refresh の値。モジュールとプラグインだけ）。
     *   移動先の画面の番号は EvoFormFlow が持つ（種類のキーは同じ）
     * - copy_fields: 複製で写す列（名前の列を含む）
     * - name_tags: 名前で呼び出すタグの形（名前の位置を %s にした書式）。名前を変えたときに、リソース・テンプレート・チャンクなどの
     *   本文を書き換える（ManagerAPI::renameElementTags()。チャンクとテンプレート変数だけ）
     * - guid_field: 複製のたびに作り直す GUID の列（モジュールだけ）
     * - parent_field: 同じ種類の親の id の列（テンプレートだけ）。ゴミ箱から戻すとき（EvoElementTrash）は、親がある状態でしか親を指さない
     * - relations: 関連テーブル。削除ではこの順に全部消す。
     *   key は本体の id を持つ列、copy は複製で写す列（写さないテーブルは null）。
     *   target はもう一方の相手で、ゴミ箱から戻すとき（EvoElementTrash）に相手があるかを確かめる。
     *   column は相手の id の列、of は相手のエレメントの種類か表の名前（接頭辞なし）、
     *   restricts は利用を絞る行（1 件も無いと全員に開く）。確かめずに戻すテーブルは null
     *   （site_module_depobj は相手の表が type の値で変わり、相手の無い行が残ってよい）
     * - manifest: manifest.json（assets/docs/element-manifest.md）の種類ごとの違い。
     *   dir は assets/ の下の種類のディレクトリ名、upgrade_default は upgrade を省いたときの既定、
     *   body_field は本体を入れる列（無ければ null）、
     *   body_php は本体の先頭の <?php の行を DB に入れるときに外すか、keys はその種類だけが書けるキー
     */
    public static function all()
    {
        return [
            'snippet' => [
                'table' => 'site_snippets',
                'timestamps' => true,
                'name_field' => 'name',
                'label' => 'snippet',
                'title' => 'manage_snippets',
                'list' => [
                    'order' => null,
                    'title' => 'snippet_list', 'intro' => 'snippet_management_msg',
                    'new_label' => 'new_snippet', 'icon' => 'snippet',
                    'confirm_delete' => 'element_list_confirm_delete',
                    'confirm_delete_batch' => 'element_op_confirm_delete',
                ],
                'permissions' => [
                    'new' => 'new_snippet', 'edit' => 'edit_snippet',
                    'delete' => 'delete_snippet', 'duplicate' => 'new_snippet',
                ],
                'events' => [
                    'before_delete' => 'OnBeforeSnipFormDelete',
                    'after_delete' => 'OnSnipFormDelete',
                ],
                'actions' => ['delete' => 25, 'duplicate' => 98],
                'manifest' => [
                    'dir' => 'snippets', 'upgrade_default' => true,
                    'body_field' => 'snippet', 'body_php' => true,
                    'keys' => ['properties', 'requires'],
                ],
                'copy_fields' => ['name', 'description', 'snippet', 'properties', 'category', 'manifest_path', 'body_source', 'version'],
                'relations' => [],
            ],
            'chunk' => [
                'table' => 'site_htmlsnippets',
                'timestamps' => true,
                'name_field' => 'name',
                'label' => 'chunk',
                'title' => 'manage_htmlsnippets',
                'name_tags' => ['{{%s}}', '{{%s:', '{{%s?'],
                'inactive' => [
                    'field' => 'published', 'value' => '0', 'class' => 'unpublished', 'label' => 'page_data_unpublished',
                    'operations' => [
                        'publish' => [
                            'label' => 'element_op_publish', 'confirm' => 'element_op_confirm_publish',
                            'notice' => 'notice_element_published', 'value' => 1,
                            'icon' => 'icons_publish_document', 'confirm_one' => 'element_op_confirm_one_publish',
                            'title' => 'element_op_title_publish', 'continue' => 'element_op_continue_publish',
                        ],
                        'unpublish' => [
                            'label' => 'element_op_unpublish', 'confirm' => 'element_op_confirm_unpublish',
                            'notice' => 'notice_element_unpublished', 'value' => 0,
                            'icon' => 'icons_unpublish_resource', 'confirm_one' => 'element_op_confirm_one_unpublish',
                            'title' => 'element_op_title_unpublish', 'continue' => 'element_op_continue_unpublish',
                        ],
                    ],
                    'scheduled' => true,
                ],
                'list' => [
                    'order' => null,
                    'title' => 'chunk_list', 'intro' => 'htmlsnippet_management_msg',
                    'new_label' => 'new_chunk', 'icon' => 'chunk',
                    'confirm_delete' => 'element_list_confirm_delete',
                    'confirm_delete_batch' => 'element_op_confirm_delete',
                ],
                'permissions' => [
                    'new' => 'new_chunk', 'edit' => 'edit_chunk',
                    'delete' => 'delete_chunk', 'duplicate' => 'new_chunk',
                ],
                'events' => [
                    'before_delete' => 'OnBeforeChunkFormDelete',
                    'after_delete' => 'OnChunkFormDelete',
                ],
                'actions' => ['delete' => 80, 'duplicate' => 97],
                'manifest' => [
                    'dir' => 'chunks', 'upgrade_default' => false,
                    'body_field' => 'snippet', 'body_php' => false,
                    'keys' => [],
                ],
                'copy_fields' => ['name', 'description', 'snippet', 'category', 'editor_type', 'manifest_path', 'version'],
                'relations' => [],
            ],
            'plugin' => [
                'table' => 'site_plugins',
                'timestamps' => true,
                'name_field' => 'name',
                'label' => 'plugin',
                'title' => 'manage_plugins',
                'inactive' => [
                    'field' => 'disabled', 'value' => '1', 'class' => 'disabledPlugin', 'label' => 'disabled',
                    'operations' => [
                        'enable' => [
                            'label' => 'element_op_enable', 'confirm' => 'element_op_confirm_enable',
                            'notice' => 'notice_element_enabled', 'value' => 0, 'refresh' => true,
                            'icon' => 'icons_publish_document', 'confirm_one' => 'element_op_confirm_one_enable',
                            'title' => 'element_op_title_enable', 'continue' => 'element_op_continue_enable',
                        ],
                        'disable' => [
                            'label' => 'element_op_disable', 'confirm' => 'element_op_confirm_disable',
                            'notice' => 'notice_element_disabled', 'value' => 1, 'refresh' => true,
                            'icon' => 'icons_unpublish_resource', 'confirm_one' => 'element_op_confirm_one_disable',
                            'title' => 'element_op_title_disable', 'continue' => 'element_op_continue_disable',
                        ],
                    ],
                ],
                'list' => [
                    'order' => null,
                    'title' => 'plugin_list', 'intro' => 'plugin_management_msg',
                    'new_label' => 'new_plugin', 'icon' => 'plugin',
                    'confirm_delete' => 'element_list_confirm_delete',
                    'confirm_delete_batch' => 'element_op_confirm_delete',
                    'extra_actions' => [
                        ['label' => 'plugin_priority', 'action' => 100, 'permission' => 'save_plugin', 'modal' => true],
                    ],
                ],
                'permissions' => [
                    'new' => 'new_plugin', 'edit' => 'edit_plugin',
                    'delete' => 'delete_plugin', 'duplicate' => 'new_plugin',
                ],
                'events' => [
                    'before_delete' => 'OnBeforePluginFormDelete',
                    'after_delete' => 'OnPluginFormDelete',
                ],
                'actions' => ['delete' => 104, 'duplicate' => 105],
                'manifest' => [
                    'dir' => 'plugins', 'upgrade_default' => true,
                    'body_field' => 'plugincode', 'body_php' => true,
                    'keys' => ['properties', 'requires', 'events', 'legacyNames'],
                ],
                // プラグインは管理画面の <head> にも出力する（OnManagerMainFrameHeaderHTMLBlock）。シェルの断片の移動では作り直されないので、管理画面ごと読み直す
                'refresh' => 'reload',
                'copy_fields' => [
                    'name', 'description', 'disabled', 'moduleguid', 'plugincode', 'properties', 'category',
                    'manifest_path', 'body_source', 'version',
                ],
                'relations' => [
                    [
                        'table' => 'site_plugin_events', 'key' => 'pluginid', 'copy' => ['evtid', 'priority'],
                        'target' => ['column' => 'evtid', 'of' => 'system_eventnames'],
                    ],
                ],
            ],
            'module' => [
                'table' => 'site_modules',
                'name_field' => 'name',
                'label' => 'module',
                'title' => 'modules',
                'permissions' => [
                    'new' => 'new_module', 'edit' => 'edit_module',
                    'delete' => 'delete_module', 'duplicate' => 'new_module',
                ],
                'events' => [
                    'before_delete' => 'OnBeforeModFormDelete',
                    'after_delete' => 'OnModFormDelete',
                ],
                'actions' => ['delete' => 110, 'duplicate' => 111],
                'manifest' => [
                    'dir' => 'modules', 'upgrade_default' => true,
                    'body_field' => 'modulecode', 'body_php' => true,
                    'keys' => ['properties', 'requires', 'guid', 'sharedParams'],
                ],
                'refresh' => 'menu',
                'copy_fields' => [
                    'name', 'description', 'disabled', 'category', 'wrap', 'icon', 'enable_resource',
                    'resourcefile', 'createdon', 'editedon', 'enable_sharedparams', 'properties', 'modulecode',
                    'manifest_path', 'body_source', 'version',
                ],
                'guid_field' => 'guid',
                'relations' => [
                    ['table' => 'site_module_depobj', 'key' => 'module', 'copy' => ['resource', 'type'], 'target' => null],
                    [
                        'table' => 'site_module_access', 'key' => 'module', 'copy' => ['usergroup'],
                        'target' => ['column' => 'usergroup', 'of' => 'membergroup_names', 'restricts' => true],
                    ],
                ],
            ],
            'template' => [
                'table' => 'site_templates',
                'timestamps' => true,
                'name_field' => 'templatename',
                'parent_field' => 'parent',
                'label' => 'template',
                'title' => 'manage_templates',
                'list' => [
                    'order' => null,
                    'title' => 'template_list', 'intro' => 'template_management_msg',
                    'new_label' => 'new_template', 'icon' => 'template',
                    'confirm_delete' => 'element_list_confirm_delete',
                    'confirm_delete_batch' => 'element_op_confirm_delete',
                ],
                'permissions' => [
                    'new' => 'new_template', 'edit' => 'edit_template',
                    'delete' => 'delete_template', 'duplicate' => 'new_template',
                ],
                'events' => [
                    'before_delete' => 'OnBeforeTempFormDelete',
                    'after_delete' => 'OnTempFormDelete',
                ],
                'actions' => ['delete' => 21, 'duplicate' => 96],
                'manifest' => [
                    'dir' => 'templates', 'upgrade_default' => false,
                    'body_field' => 'content', 'body_php' => false,
                    'keys' => [],
                ],
                'copy_fields' => ['templatename', 'description', 'content', 'category', 'parent', 'manifest_path', 'version'],
                'relations' => [
                    [
                        'table' => 'site_tmplvar_templates', 'key' => 'templateid', 'copy' => ['tmplvarid', 'rank'],
                        'target' => ['column' => 'tmplvarid', 'of' => 'tmplvar'],
                    ],
                ],
            ],
            'tmplvar' => [
                'table' => 'site_tmplvars',
                'timestamps' => true,
                'name_field' => 'name',
                'label' => 'template variable',
                'title' => 'tmplvars',
                'name_tags' => ['[*%s*]', '[*%s:'],
                // 一覧の検索が内容として探す列（見出し・既定値・入力時のオプション値）。本文の列を持つ種類は書かない（contentFields()）
                'search_fields' => ['caption', 'default_text', 'elements'],
                'list' => [
                    'order' => ['field' => 'rank', 'label' => 'tmplvars_rank'],
                    'title' => 'template_variable_list', 'intro' => 'tmplvars_management_msg',
                    'new_label' => 'new_template_variable', 'icon' => 'tmplvar',
                    'confirm_delete' => 'element_list_confirm_delete_tmplvar',
                    'confirm_delete_batch' => 'element_op_confirm_delete_tmplvar',
                ],
                'permissions' => [
                    'new' => 'new_template', 'edit' => 'edit_template',
                    'delete' => 'delete_template', 'duplicate' => 'edit_template',
                ],
                'events' => [
                    'before_delete' => 'OnBeforeTVFormDelete',
                    'after_delete' => 'OnTVFormDelete',
                ],
                'actions' => ['delete' => 303, 'duplicate' => 304],
                'manifest' => [
                    'dir' => 'tvs', 'upgrade_default' => false,
                    'body_field' => null, 'body_php' => false,
                    'keys' => ['caption', 'inputType', 'inputOptions', 'default', 'outputWidget', 'outputWidgetParams', 'templateAssignments'],
                ],
                'copy_fields' => [
                    'type', 'name', 'caption', 'description', 'default_text', 'elements', 'rank',
                    'display', 'display_params', 'category', 'manifest_path', 'version',
                ],
                'relations' => [
                    [
                        'table' => 'site_tmplvar_contentvalues', 'key' => 'tmplvarid', 'copy' => null,
                        'target' => ['column' => 'contentid', 'of' => 'site_content'],
                    ],
                    [
                        'table' => 'site_tmplvar_templates', 'key' => 'tmplvarid', 'copy' => ['templateid'],
                        'target' => ['column' => 'templateid', 'of' => 'template'],
                    ],
                    [
                        'table' => 'site_tmplvar_access', 'key' => 'tmplvarid', 'copy' => ['documentgroup'],
                        'target' => ['column' => 'documentgroup', 'of' => 'documentgroup_names', 'restricts' => true],
                    ],
                ],
            ],
        ];
    }

    /**
     * 種類ごとの一覧（list の定義）を持つ種類のキー（モジュールを含まない）
     *
     * @return string[]
     */
    public static function listTypes()
    {
        $types = [];
        foreach (self::all() as $type => $definition) {
            if (isset($definition['list'])) {
                $types[] = $type;
            }
        }
        return $types;
    }

    /**
     * 一覧からまとめて行える操作（名前 => 定義）。ボタンの並び順（カテゴリー・状態の切り替え・削除）。
     * 一覧の定義が無い種類（モジュール）は空の配列。
     * 定義のキー: label・confirm・confirm_one・notice・title・continue（言語キー）、icon（$_style のキー）、value（状態の切り替えで field に書く値）、
     * cache（済んだあと evo()->clearCache() するか）、refresh（済んだあと、その種類の refresh を戻り先に付けるか）、
     * danger（警告色にして右端へ寄せるか）、continue_all（混ざっていない確認の画面の続けるボタン。削除だけ）
     *
     * @return array<string, array>
     */
    public static function operations(string $type): array
    {
        $definition = self::get($type);
        if (!isset($definition['list'])) {
            return [];
        }
        $operations = [
            'category' => [
                'label' => 'element_op_category', 'confirm' => 'element_op_confirm_category',
                'notice' => 'notice_element_category', 'cache' => false, 'refresh' => false, 'icon' => 'tree_folder',
                'title' => 'element_op_title_category', 'continue' => 'element_op_continue_category',
            ],
        ];
        foreach ($definition['inactive']['operations'] ?? [] as $name => $operation) {
            $operations[$name] = $operation + ['cache' => true, 'refresh' => false];
        }
        $operations['delete'] = [
            'label' => 'delete', 'confirm' => $definition['list']['confirm_delete_batch'],
            'notice' => 'notice_element_deleted', 'cache' => true, 'refresh' => true, 'danger' => true,
            'icon' => 'icons_delete', 'confirm_one' => $definition['list']['confirm_delete'],
            'title' => 'element_op_title_delete', 'continue' => 'element_op_continue_delete',
            'continue_all' => 'element_op_continue_all_delete',
        ];
        return $operations;
    }

    /** 操作のあとに管理画面ごと読み直すか（operations() の refresh が真で、その種類の読み直すものが画面全体） */
    public static function reloadsManager(string $type, string $op): bool
    {
        return !empty(self::operations($type)[$op]['refresh']) && (self::get($type)['refresh'] ?? null) === 'reload';
    }

    /**
     * 一覧の画面の番号（EvoFormFlow の close）から種類を引く。一覧を持つ種類の番号でなければ null
     */
    public static function typeByListAction(int $action): ?string
    {
        foreach (self::listTypes() as $type) {
            if (EvoFormFlow::screen($type, 'close') === $action) {
                return $type;
            }
        }
        return null;
    }

    /** 作成日時・更新日時（createdon・editedon）を行に記録する種類か（定義の timestamps） */
    public static function hasTimestamps(string $type): bool
    {
        return !empty(self::get($type)['timestamps']);
    }

    /**
     * 行に書く作成日時・更新日時（createdon・editedon）。記録する種類（timestamps）でなければ空の配列。
     * 値は request_time()（同じ要求の中では同じ値）。書き込みの経路は、この配列を行の配列へ足すだけにする。
     * 記録するのは、行を新しく入れるとき（$created）と、利用者が行を保存・複製・状態の切り替え・名前の変更・manifest.json の生成をするとき（$edited）。
     * 予約の反映・カテゴリーの削除・名前の変更に伴う呼び出しのタグの書き換え・アップデーターの上書きと無効化は足さない
     *
     * @return array<string, int>
     */
    public static function stampFields(string $type, bool $created, bool $edited = true): array
    {
        if (!self::hasTimestamps($type)) {
            return [];
        }
        $now = (int) request_time();
        $fields = [];
        if ($created) {
            $fields['createdon'] = $now;
        }
        if ($edited) {
            $fields['editedon'] = $now;
        }
        return $fields;
    }

    /**
     * 種類の定義。無い種類は null
     */
    public static function get($type)
    {
        return self::all()[$type] ?? null;
    }

    /**
     * 検索が「内容」として探す列。定義に search_fields があればそれ（テンプレート変数）、無ければ本文の列
     * （manifest.body_field）の 1 つ。モジュールも返す。エレメントの内容を探す処理は、列をここから取る
     *
     * @return string[]
     */
    public static function contentFields(string $type): array
    {
        $definition = self::get($type);
        if ($definition === null) {
            return [];
        }
        if (isset($definition['search_fields'])) {
            return $definition['search_fields'];
        }
        $body = $definition['manifest']['body_field'] ?? null;
        return $body === null ? [] : [$body];
    }

    /**
     * manifest.json の種類ごとの定義。無い種類は null
     */
    public static function manifest($type)
    {
        return self::all()[$type]['manifest'] ?? null;
    }

    /**
     * 複製のあとの移動先（複製してできたエレメントの編集の画面）。エスケープ前の文字列
     */
    public static function duplicatedUrl($type, $newId)
    {
        return EvoFormFlow::url(
            ['a' => EvoFormFlow::screen($type, 'edit'), 'id' => (int) $newId] + self::refreshQuery($type)
        );
    }

    /**
     * 保存・削除・複製のあとの URL に足す refresh の引数。読み直すものが無い種類は空の配列
     */
    public static function refreshQuery($type)
    {
        $refresh = self::get($type)['refresh'] ?? null;
        return $refresh === null ? [] : ['refresh' => $refresh];
    }

    /**
     * アクション番号から種類を引く。$operation は 'delete' か 'duplicate'。無ければ null
     */
    public static function typeByAction($operation, $action)
    {
        foreach (self::all() as $type => $def) {
            if ($def['actions'][$operation] === (int) $action) {
                return $type;
            }
        }
        return null;
    }
}
