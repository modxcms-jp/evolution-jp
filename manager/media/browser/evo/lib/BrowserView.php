<?php

/**
 * ファイルブラウザの画面(HTML と、JS へ渡す設定)。画面の本体(markup())は共通で、置かれる場所ごとの外側だけを分ける。
 * 範囲の違いは JS の設定の値(apiParams など)と入口の JS(entry)だけで表し、管理モードにだけあるダイアログは外側で足す。
 */
require_once __DIR__ . '/ThumbnailService.php';
require_once __DIR__ . '/BrowserModules.php';

class BrowserView
{
    /**
     * 入口の JS(js/<entry>.js)と、開いたときの既定の状態(view: grid|list、tree: open|closed。tree の無い入口は、画面の中にツリーを置かない)。
     * 利用者が切り替えた状態は js/prefs.js が入口ごとに残し、そちらが優先する
     */
    const ENTRIES = [
        // ピッカー: 画像などを見て選ぶので、サムネイルとツリーを出す
        'picker' => ['view' => 'grid', 'tree' => 'open'],
        // ファイル管理(a=31): 名前・大きさ・日時で見比べるので 1 行ずつ。ツリーはサイドバー(manager/frames/files.php)に出す
        'manage' => ['view' => 'list'],
    ];

    /** JS(js/i18n.js の t())へ渡すキー。JS で使うキーはここだけに列挙する */
    const JS_LANG_KEYS = [
        'fb_loading', 'fb_tree_label', 'preview', 'fb_rename', 'delete',
        'fb_selected_count', 'fb_no_match', 'fb_empty_folder',
        'fb_col_name', 'fb_col_mtime', 'fb_col_type', 'fb_col_size', 'fb_type_folder', 'fb_type_file', 'fb_type_file_noext', 'fb_load_failed', 'fb_no_subfolders',
        'fb_network_error', 'fb_content_format_title',
        'fb_move_partial_failed', 'fb_move_failed', 'fb_rename_failed', 'fb_rename_prompt',
        'fb_confirm_delete_file', 'fb_confirm_delete_folder', 'fb_confirm_delete_files', 'fb_delete_failed', 'fb_delete_partial_failed',
        'fb_mkdir_prompt', 'fb_mkdir_failed',
        'open', 'move', 'fb_pick_this_file', 'fb_new_folder', 'fb_upload', 'fb_context_menu',
        'fb_copy', 'fb_cut', 'fb_paste', 'fb_duplicate', 'fb_copy_partial_failed', 'fb_copy_failed',
        'fb_download', 'fb_download_preparing', 'fb_download_failed',
        'fb_edit', 'fb_edit_overwrite_confirm', 'fb_edit_saving', 'fb_edit_save_failed', 'fb_edit_load_failed', 'fb_edit_open_not_found', 'fb_edit_open_not_editable', 'fb_edit_encode_failed', 'fb_edit_summary', 'fb_edit_resize_hint', 'fb_edit_resize_limit',
        'fb_err_too_large', 'fb_confirm_overwrite', 'fb_discard_confirm',
        // 管理モードだけが使う(js/manage.js・js/textEditor.js)
        'fb_text_loading', 'fb_err_text_link', 'fb_text_readonly_write', 'fb_text_readonly_encoding',
        'fb_text_saving', 'fb_text_saved', 'fb_text_save_failed',
        'fb_new_file', 'fb_new_file_prompt', 'fb_new_file_failed',
        'fb_unzip', 'fb_confirm_unzip', 'fb_unzip_failed', 'fb_unzip_done', 'fb_unzip_entry_failed', 'fb_unzip_renamed', 'fb_unzip_renamed_more',
    ];

    /**
     * JS の設定。画面の data-config に JSON で入れる。apiUrl は呼び出し側で相対パスの基準が違う(モーダル断片は /manager/index.php 上で動く)。
     * apiParams は JS がすべての要求に付ける(ピッカーは ['type' => 種類]、管理モードは ['scope' => 'manage'])。maxUploadSize の null は本体では制限しない
     */
    public static function jsConfig(DocumentParser $modx, BrowserConfig $config, array $options)
    {
        if (!isset(self::ENTRIES[$options['entry']])) {
            throw new InvalidArgumentException('Unknown entry: ' . $options['entry']);
        }

        $messages = [];
        foreach (self::JS_LANG_KEYS as $key) {
            $messages[$key] = lang($key);
        }

        return [
            'entry' => $options['entry'],
            // 開いたときの既定の状態(ENTRIES)。JS は入口を見て分けず、この値を使う
            'defaults' => self::ENTRIES[$options['entry']],
            'apiUrl' => $options['apiUrl'],
            'apiParams' => $options['apiParams'],
            'csrfToken' => function_exists('getCurrentCsrfToken') ? getCurrentCsrfToken() : '',
            'initialFolder' => $options['initialFolder'] ?? '',
            'initialSelect' => $options['initialSelect'] ?? '',
            'initialEdit' => !empty($options['initialEdit']),
            'rootLabel' => $options['rootLabel'],
            // zip を作れない環境では、2 件以上のダウンロードを出さない(1 件はそのまま送れる)
            'zip' => $config->canCreateZip(),
            // 画像の編集: 編集できる拡張子、長い辺の上限(px)、大きさの上限。API も同じ値で確かめる
            'editableExtensions' => BrowserConfig::EDITABLE_EXTENSIONS,
            'editMaxDimension' => BrowserConfig::EDIT_MAX_DIMENSION,
            'editMaxPixels' => BrowserConfig::EDIT_MAX_PIXELS,
            // 最初からエディターで開く拡張子。ほかのファイルも、サーバーが中身をテキストと認めれば開ける
            'textExtensions' => BrowserConfig::TEXT_EXTENSIONS,
            // サムネイルの URL に入れる版(ブラウザーのキャッシュも、作り方を変えたときに切り替わる)
            'thumbVersion' => ThumbnailService::CACHE_VERSION,
            'maxUploadSize' => $options['maxUploadSize'],
            // ファイルを増やす操作(アップロード・コピー・フォルダーの作成・画像の別名保存)をしてよいか。false なら無効にする(API も 403 で断る)
            'canUpload' => (bool) $options['canUpload'],
            // 今あるファイルを変える操作(名前の変更・移動・削除・画像の上書き)をしてよいか。false なら出さない(API も 403 で断る)
            'canModify' => (bool) $options['canModify'],
            'lang' => $messages,
        ];
    }

    /** 画面の本体(範囲によらず同じ)。用途ごとのダイアログなどは $extras で受けて末尾へ入れる。$classes は本体の要素に足す class */
    public static function markup(array $jsConfig, $extras = '', $classes = '')
    {
        $hasTree = isset($jsConfig['defaults']['tree']);
        $markup = '';
        $markup .= '<div class="evo-fb' . ($classes === '' ? '' : ' ' . hsc($classes)) . '" id="evoFileBrowser" data-config="' . htmlspecialchars(json_encode($jsConfig, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), ENT_QUOTES, 'UTF-8') . '">';
        $markup .= '  <div class="evo-fb-toolbar">';
        if ($hasTree) {
            $markup .= '    <button type="button" class="evo-fb-btn evo-fb-icon-toggle" data-action="toggle-tree" aria-expanded="true" title="' . hsc(lang('fb_toggle_tree')) . '" aria-label="' . hsc(lang('fb_toggle_tree')) . '"><svg viewBox="0 0 16 16" width="18" height="18" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.25" stroke-linecap="round" stroke-linejoin="round"><path d="M2 2.75h12v10.5H2zM6 2.75v10.5"/></svg></button>';
        }
        $markup .= '    <div class="evo-fb-path" data-role="path"></div>';
        $markup .= '    <div class="evo-fb-toolbar-actions">';
        $markup .= '      <input type="search" class="evo-fb-search" data-role="search" placeholder="' . hsc(lang('fb_search_placeholder')) . '">';
        $markup .= '      <select class="evo-fb-sort" data-role="sort">';
        $markup .= '        <option value="name">' . hsc(lang('fb_sort_name')) . '</option>';
        $markup .= '        <option value="mtime">' . hsc(lang('fb_sort_mtime')) . '</option>';
        $markup .= '        <option value="size">' . hsc(lang('fb_sort_size')) . '</option>';
        $markup .= '        <option value="type">' . hsc(lang('fb_sort_type')) . '</option>';
        $markup .= '      </select>';
        $markup .= '      <button type="button" class="evo-fb-btn evo-fb-icon-toggle" data-role="view-toggle" title="' . hsc(lang('fb_toggle_view')) . '" aria-label="' . hsc(lang('fb_toggle_view')) . '"><svg viewBox="0 0 16 16" width="18" height="18" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.25" stroke-linecap="round" stroke-linejoin="round"><path d="M2.25 2.25h5v5h-5zM8.75 2.25h5v5h-5zM2.25 8.75h5v5h-5zM8.75 8.75h5v5h-5z"/></svg></button>';
        $markup .= '      <button type="button" class="evo-fb-btn" data-action="mkdir">' . hsc(lang('fb_new_folder')) . '</button>';
        $markup .= '      <button type="button" class="evo-fb-btn" data-action="upload">' . hsc(lang('fb_upload')) . '</button>';
        $markup .= '      <button type="button" class="evo-fb-btn" data-action="paste" hidden>' . hsc(lang('fb_paste')) . '</button>';
        $markup .= '      <input type="file" data-role="file-input" multiple hidden>';
        $markup .= '    </div>';
        $markup .= '  </div>';
        $markup .= '  <div class="evo-fb-notice" role="status" data-role="notice" hidden>' . hsc(lang('fb_not_writable')) . '</div>';
        $markup .= '  <div class="evo-fb-notice" role="status" data-role="upload-notice"' . ($jsConfig['canUpload'] ? ' hidden' : '') . '>' . hsc(lang('fb_upload_forbidden')) . '</div>';
        $markup .= '  <div class="evo-fb-body">';
        if ($hasTree) {
            $markup .= '    <div class="evo-fb-tree" data-role="tree"></div>';
        }
        $markup .= '    <div class="evo-fb-content">';
        $markup .= '      <div class="evo-fb-main" data-role="dropzone" tabindex="-1">';
        $markup .= '        <div class="evo-fb-grid" data-role="grid"><div class="evo-fb-empty" data-role="loading">' . hsc(lang('fb_loading')) . '</div></div>';
        $markup .= '        <div class="evo-fb-dropoverlay" data-role="dropoverlay">' . hsc(lang('fb_drop_to_upload')) . '</div>';
        $markup .= '      </div>';
        $markup .= '      <div class="evo-fb-selectionbar selection-dock is-hidden" data-role="selectionbar">';
        $markup .= '        <span data-role="selection-count" role="status"></span>';
        $markup .= '        <button type="button" class="selection-dock-link" data-action="clear-selection">' . hsc(lang('fb_clear_selection')) . '</button>';
        $markup .= '        <ul class="actionButtons" data-role="selection-actions"></ul>';
        $markup .= '      </div>';
        $markup .= '    </div>';
        $markup .= '  </div>';
        $markup .= '  <div class="evo-fb-uploads" data-role="uploads"></div>';
        $markup .= '  <dialog class="evo-fb-overlay" aria-labelledby="evoFbMoveTitle" data-role="move-overlay">';
        $markup .= '    <div class="evo-fb-overlay-panel" data-role="move-panel">';
        $markup .= self::titleBar('evoFbMoveTitle', hsc(lang('fb_move_dest_title')));
        $markup .= '      <div class="evo-fb-path" data-role="move-path"></div>';
        $markup .= '      <div class="evo-fb-grid evo-fb-grid-folders" data-role="move-grid"></div>';
        $markup .= '      <div class="evo-fb-overlay-footer">';
        $markup .= '        <button type="button" class="evo-fb-btn" data-role="move-cancel">' . hsc(lang('cancel')) . '</button>';
        $markup .= '        <button type="button" class="evo-fb-btn evo-fb-btn-primary" data-role="move-confirm">' . hsc(lang('fb_move_here')) . '</button>';
        $markup .= '      </div>';
        $markup .= '    </div>';
        $markup .= '  </dialog>';
        $markup .= '  <dialog class="evo-fb-overlay" aria-labelledby="evoFbPreviewTitle" data-role="preview-overlay">';
        $markup .= '    <div class="evo-fb-overlay-panel evo-fb-preview-panel" data-role="preview-panel">';
        $markup .= self::titleBar('evoFbPreviewTitle', hsc(lang('preview')));
        $markup .= '      <img class="evo-fb-preview-img" data-role="preview-img" alt="">';
        $markup .= '      <video class="evo-fb-preview-media" data-role="preview-video" controls preload="metadata" hidden></video>';
        $markup .= '      <audio class="evo-fb-preview-audio" data-role="preview-audio" controls preload="metadata" hidden></audio>';
        $markup .= '      <div class="evo-fb-preview-meta" data-role="preview-meta"></div>';
        $markup .= '      <div class="evo-fb-overlay-footer">';
        $markup .= '        <button type="button" class="evo-fb-btn" data-role="preview-close">' . hsc(lang('close')) . '</button>';
        $markup .= '        <button type="button" class="evo-fb-btn" data-role="preview-edit" hidden>' . hsc(lang('fb_edit')) . '</button>';
        $markup .= '        <span class="evo-fb-preview-actions" data-role="preview-actions"></span>';
        $markup .= '      </div>';
        $markup .= '    </div>';
        $markup .= '  </dialog>';
        $markup .= '  <dialog class="evo-fb-overlay" aria-labelledby="evoFbEditTitle" data-role="edit-overlay">';
        $markup .= '    <div class="evo-fb-overlay-panel evo-fb-edit-panel" data-role="edit-panel">';
        $markup .= self::titleBar('evoFbEditTitle', hsc(lang('fb_edit_title')) . ' <span class="evo-fb-edit-name" data-role="edit-name"></span>');
        $markup .= '      <div class="evo-fb-edit-layout">';
        $markup .= self::imageEditorStage();
        $markup .= '      <div class="evo-fb-edit-controls">';
        $markup .= self::imageEditorControls();
        $markup .= '      </div>';
        $markup .= '      <div class="evo-fb-edit-foot">';
        $markup .= '        <div class="evo-fb-edit-note" role="status" data-role="edit-status"></div>';
        $markup .= '        <div class="evo-fb-edit-error" role="alert" data-role="edit-error" hidden></div>';
        $markup .= '        <div class="evo-fb-edit-save-mode" role="radiogroup" aria-labelledby="evoFbEditSaveAs">';
        $markup .= '          <span class="evo-fb-edit-heading" id="evoFbEditSaveAs">' . hsc(lang('fb_edit_save_as')) . '</span>';
        $markup .= '          <label class="evo-fb-edit-check"><input type="radio" name="evoFbEditMode" value="copy" data-role="edit-mode"' . ($jsConfig['canUpload'] ? ' checked' : ' disabled') . '> ' . hsc(lang('fb_edit_save_copy')) . '</label>';
        $markup .= '          <label class="evo-fb-edit-check"><input type="radio" name="evoFbEditMode" value="overwrite" data-role="edit-mode"' . ($jsConfig['canUpload'] ? '' : ' checked') . ($jsConfig['canModify'] ? '' : ' disabled') . '> ' . hsc(lang('fb_edit_save_overwrite')) . '</label>';
        $markup .= '        </div>';
        if (!$jsConfig['canUpload']) {
            $markup .= '        <div class="evo-fb-edit-note">' . hsc(lang('fb_upload_forbidden')) . '</div>';
        }
        if (!$jsConfig['canModify']) {
            $markup .= '        <div class="evo-fb-edit-note">' . hsc(lang('fb_edit_forbidden')) . '</div>';
        }
        $markup .= '        <div class="evo-fb-edit-note">' . hsc(lang('fb_edit_exif_notice')) . '</div>';
        $markup .= '      </div>';
        $markup .= '      <div class="evo-fb-overlay-footer evo-fb-edit-footer">';
        $markup .= '        <button type="button" class="evo-fb-btn" data-role="edit-cancel">' . hsc(lang('cancel')) . '</button>';
        $markup .= '        <button type="button" class="evo-fb-btn evo-fb-btn-primary" data-role="edit-save">' . hsc(lang('save')) . '</button>';
        $markup .= '      </div>';
        $markup .= '      </div>';
        $markup .= '    </div>';
        $markup .= '  </dialog>';
        $markup .= $extras;
        $markup .= '</div>';

        return $markup;
    }

    /**
     * ダイアログの見出しの帯と ×(見た目は evo-dialog.js の .evo-titlebar、× は overlay.js が Esc と同じ処理につなぐ)
     *
     * @param string $id 見出しの id(パネルの aria-labelledby が指す)
     * @param string $titleHtml エスケープ済みの見出し
     */
    private static function titleBar($id, $titleHtml)
    {
        return '<div class="evo-titlebar"><div class="evo-titlebar-title" id="' . $id . '">' . $titleHtml . '</div>'
            . '<button type="button" class="evo-titlebar-close" aria-label="' . hsc(lang('close')) . '">&times;</button></div>';
    }

    /** 画像の編集の、プレビューとトリミングの枠。枠には四隅と各辺の中央のつまみ、操作中だけ出す 3 分割の線を置く */
    private static function imageEditorStage()
    {
        $handles = '';
        foreach (['nw', 'n', 'ne', 'e', 'se', 's', 'sw', 'w'] as $handle) {
            $handles .= '<span class="evo-fb-edit-handle" data-handle="' . $handle . '"></span>';
        }

        return '        <div class="evo-fb-edit-stage" data-role="edit-stage"><div class="evo-fb-edit-wrap" data-role="edit-wrap">'
            . '<canvas data-role="edit-canvas"></canvas>'
            . '<div class="evo-fb-edit-shade" aria-hidden="true"><div class="evo-fb-edit-shade-hole" data-role="edit-shade-hole" hidden></div></div>'
            . '<div class="evo-fb-edit-crop" data-role="edit-crop" hidden><span class="evo-fb-edit-guides"></span>' . $handles . '</div>'
            . '</div></div>';
    }

    /** 画像の編集の操作欄。書き出しの順と同じ 回転 → トリミング → リサイズ の 3 つに分ける */
    private static function imageEditorControls()
    {
        // 縦横比のボタンは、範囲をその比率に合わせるだけで固定しない。選んでいる間にもう一度押すと縦横を入れ替える(表示は JS が 3:4 などに変える)
        $ratios = '<button type="button" class="evo-fb-btn" data-role="edit-ratio" data-ratio="1:1" aria-pressed="false" title="' . hsc(lang('fb_edit_ratio_square')) . '">1:1</button>';
        foreach (['4:3', '3:2', '16:9'] as $ratio) {
            $ratios .= '<button type="button" class="evo-fb-btn" data-role="edit-ratio" data-ratio="' . $ratio . '" aria-pressed="false" title="' . hsc(lang('fb_edit_ratio_toggle')) . '">' . $ratio . '</button>';
        }

        $html = '';
        $html .= '          <div class="evo-fb-edit-group" role="group" aria-labelledby="evoFbEditRotate">';
        $html .= '            <div class="evo-fb-edit-heading" id="evoFbEditRotate">' . hsc(lang('fb_edit_rotate')) . '</div>';
        $html .= '            <div class="evo-fb-edit-buttons">';
        $html .= '              <button type="button" class="evo-fb-btn" data-role="edit-rotate-left">&#8634; ' . hsc(lang('fb_edit_rotate_left')) . '</button>';
        $html .= '              <button type="button" class="evo-fb-btn" data-role="edit-rotate-right">&#8635; ' . hsc(lang('fb_edit_rotate_right')) . '</button>';
        $html .= '            </div>';
        $html .= '          </div>';
        $html .= '          <div class="evo-fb-edit-group" role="group" aria-labelledby="evoFbEditCrop">';
        $html .= '            <div class="evo-fb-edit-heading" id="evoFbEditCrop">' . hsc(lang('fb_edit_crop')) . '</div>';
        $html .= '            <div class="evo-fb-edit-label" id="evoFbEditRatio">' . hsc(lang('fb_edit_ratio')) . '</div>';
        $html .= '            <div class="evo-fb-edit-buttons" role="group" aria-labelledby="evoFbEditRatio">' . $ratios . '</div>';
        $html .= '            <div class="evo-fb-edit-label">' . hsc(lang('fb_edit_crop_area')) . '</div>';
        $html .= '            <div class="evo-fb-edit-fields">';
        $html .= '              <label><span>X</span><input type="number" min="0" step="1" data-role="edit-crop-x"></label>';
        $html .= '              <label><span>Y</span><input type="number" min="0" step="1" data-role="edit-crop-y"></label>';
        $html .= '              <label><span>' . hsc(lang('fb_edit_width')) . '</span><input type="number" min="1" step="1" data-role="edit-crop-w"></label>';
        $html .= '              <label><span>' . hsc(lang('fb_edit_height')) . '</span><input type="number" min="1" step="1" data-role="edit-crop-h"></label>';
        $html .= '            </div>';
        $html .= '            <div class="evo-fb-edit-note">' . hsc(lang('fb_edit_crop_hint')) . '</div>';
        $html .= '          </div>';
        $html .= '          <div class="evo-fb-edit-group" role="group" aria-labelledby="evoFbEditResize">';
        $html .= '            <div class="evo-fb-edit-heading" id="evoFbEditResize">' . hsc(lang('fb_edit_resize')) . '</div>';
        $html .= '            <div class="evo-fb-edit-fields">';
        $html .= '              <label><span>' . hsc(lang('fb_edit_width')) . '</span><input type="number" min="1" step="1" data-role="edit-out-w"></label>';
        $html .= '              <label><span>' . hsc(lang('fb_edit_height')) . '</span><input type="number" min="1" step="1" data-role="edit-out-h"></label>';
        $html .= '            </div>';
        $html .= '            <label class="evo-fb-edit-check"><input type="checkbox" data-role="edit-keep-ratio" checked> ' . hsc(lang('fb_edit_keep_ratio')) . '</label>';
        $html .= '            <div class="evo-fb-edit-summary" data-role="edit-summary"></div>';
        $html .= '            <div class="evo-fb-edit-note" data-role="edit-resize-hint"></div>';
        $html .= '          </div>';

        return $html;
    }

    /** 管理モードにだけあるダイアログ(テキストの表示・編集)。markup() の $extras へ渡す。見た目はテーマの CSS をそのまま使う */
    public static function manageExtras()
    {
        $html = '';
        $html .= '  <dialog class="evo-fb-overlay" aria-labelledby="evoFbTextTitle" data-role="text-overlay">';
        $html .= '    <div class="evo-fb-overlay-panel evo-fb-text-panel" data-role="text-panel">';
        $html .= self::titleBar('evoFbTextTitle', hsc(lang('fb_text_title')));
        $html .= '      <div class="code-editor evo-fb-text-editor">';
        $html .= '        <div class="code-editor-header">';
        $html .= '          <span class="code-editor-title" data-role="text-name"></span>';
        $html .= '          <label class="code-editor-options">' . hsc(lang('fb_text_wrap')) . ' <input type="checkbox" checked data-role="text-wrap"></label>';
        $html .= '        </div>';
        $html .= '        <textarea class="phptextarea evo-fb-text-area" dir="ltr" wrap="soft" spellcheck="false" aria-labelledby="evoFbTextTitle" data-role="text-area"></textarea>';
        $html .= '      </div>';
        $html .= '      <div class="evo-fb-edit-note" role="status" data-role="text-status"></div>';
        $html .= '      <div class="evo-fb-edit-error" role="alert" data-role="text-error" hidden></div>';
        $html .= '      <div class="evo-fb-overlay-footer">';
        $html .= '        <button type="button" class="evo-fb-btn" data-role="text-close">' . hsc(lang('close')) . '</button>';
        $html .= '        <button type="button" class="evo-fb-btn evo-fb-btn-primary" data-role="text-save" disabled>' . hsc(lang('save')) . '</button>';
        $html .= '      </div>';
        $html .= '    </div>';
        $html .= '  </dialog>';

        return $html;
    }

    /** ピッカーの画面の断片。EvoShell のモーダルが /manager/index.php の上へ差し込む */
    public static function modalFragment(array $jsConfig, $title)
    {
        header('Content-Type: text/html; charset=utf-8');
        // シェル(shell.js)がモーダルへ差し込む断片であることを示す
        header('X-Evo-Pane: 1');
        echo '<h1>' . hsc($title) . '</h1>';
        echo '<link rel="stylesheet" href="' . manager_asset('media/browser/evo/filebrowser.css') . '">';
        echo self::markup($jsConfig);
        echo self::entryScripts($jsConfig);
    }

    /** メインの領域(メニューの「ファイル管理」、a=31)に出す断片。/manager/index.php が、fetch でも直に開かれたときでも、そのまま出す */
    public static function managePane(array $jsConfig, $title)
    {
        $html = '<div class="evo-fb-pane">';
        $html .= '<h1>' . hsc($title) . '</h1>';
        $html .= '<link rel="stylesheet" href="' . manager_asset('media/browser/evo/filebrowser.css') . '">';
        $html .= self::markup($jsConfig, self::manageExtras(), 'evo-fb-page');
        $html .= self::entryScripts($jsConfig);
        $html .= '</div>';

        return $html;
    }

    /**
     * 入口の JS(モジュール)と、その入口を呼び直すインラインの script。shell.js の executeScripts は同一 src を再実行しないため、
     * 2 回目以降に断片を差し込んだときはインラインの script が初期化を担う(全体の読み込みでは、モジュールが自分で初期化する)。
     * 入口の先の import の版は、シェルの文書の import map(BrowserModules::importMap())が付ける
     */
    private static function entryScripts(array $jsConfig)
    {
        $entry = js_literal($jsConfig['entry']);

        return '<script type="module" src="' . hsc(BrowserModules::url('js/' . $jsConfig['entry'] . '.js')) . '"></script>'
            . '<script>(function (entries) { if (entries && entries[' . $entry . ']) { entries[' . $entry . '](); } })(window.EvoFileBrowserEntries);</script>';
    }

    /** テーマの CSS を読み込んだ単独の完全な HTML(chromeless フォールバックのポップアップや、単独の確認用) */
    public static function standalonePage(DocumentParser $modx, array $jsConfig, $title, $extras = '')
    {
        $theme = $modx->config('manager_theme');
        // URL はこのファイルからの相対（../../style/…、filebrowser.css）なので、manager_asset() ではなく asset_version() で版だけ付ける
        ?>
<!DOCTYPE html>
<html lang="<?= hsc(lang('lang_attribute', 'en')) ?>">
<head>
    <meta charset="<?= $modx->config('modx_charset') ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <?= BrowserModules::importMap() ?>
    <title><?= hsc($title) ?></title>
    <?= manager_theme_stylesheets() ?>
    <link rel="stylesheet" href="../../style/common/selection-dock.css?<?= asset_version(MODX_MANAGER_PATH . 'media/style/common/selection-dock.css') ?>">
    <link rel="stylesheet" href="filebrowser.css?<?= asset_version(MODX_MANAGER_PATH . 'media/browser/evo/filebrowser.css') ?>">
    <script src="../../script/evo-dialog.js?<?= asset_version(MODX_MANAGER_PATH . 'media/script/evo-dialog.js') ?>"></script>
    <script src="../../script/context-menu.js?<?= asset_version(MODX_MANAGER_PATH . 'media/script/context-menu.js') ?>"></script>
    <script src="../../script/evo-tree.js?<?= asset_version(MODX_MANAGER_PATH . 'media/script/evo-tree.js') ?>"></script>
</head>
<body class="evo-fb-standalone">
<?= self::markup($jsConfig, $extras) ?>
<script type="module" src="<?= hsc(BrowserModules::url('js/' . $jsConfig['entry'] . '.js')) ?>"></script>
</body>
</html>
<?php
    }
}
