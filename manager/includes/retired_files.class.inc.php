<?php

/**
 * 配布から外したファイルの一覧と、その削除。マイグレーションの削除と、設定の確認の画面の「残っている」の判定が、同じ一覧を使う。
 *
 * 一覧に入れるのは、過去の版が配布していたファイルだけ（利用者が足したファイルは入れない）。パスは MODX_BASE_PATH からの相対で、
 * 固定の文字列だけを書く。消すのは一覧のファイルと、空になったフォルダーだけ。利用者が足したファイルがあるフォルダーは残す。
 * グループは足せるが、配布していた一覧は変えない（マイグレーションが同じ結果になるように）。
 */
class EvoRetiredFiles
{
    /**
     * @return array<string, array{dir: string, files: string[]}> グループ名 => フォルダーと、その下の配布していたファイル
     */
    public static function groups(): array
    {
        return [
            // 旧ファイルブラウザ。1.0.0J〜1.2.6J の全リリースが配布したファイル（全タグの和集合の 179 件。後継は manager/media/browser/evo/）
            'mcpuk' => [
                'dir' => 'manager/media/browser/mcpuk/',
                'files' => [
                    'browse.php',
                    'browser.css',
                    'browser.html',
                    'browser.html.inc',
                    'browser.php',
                    'connectors/Commands/Base.php',
                    'connectors/Commands/CreateFolder.php',
                    'connectors/Commands/DeleteFile.php',
                    'connectors/Commands/DeleteFolder.php',
                    'connectors/Commands/FileUpload.php',
                    'connectors/Commands/GetFolders.php',
                    'connectors/Commands/GetFoldersAndFiles.php',
                    'connectors/Commands/GetUploadProgress.php',
                    'connectors/Commands/RenameFile.php',
                    'connectors/Commands/RenameFolder.php',
                    'connectors/Commands/Thumbnail.php',
                    'connectors/Commands/helpers/ConnectorXmlBuilder.php',
                    'connectors/Commands/helpers/iconlookup.php',
                    'connectors/ConnectorConfigBuilder.php',
                    'connectors/ConnectorKernel.php',
                    'connectors/ConnectorRequest.php',
                    'connectors/Docs/license.txt',
                    'connectors/config.php',
                    'connectors/connector.php',
                    'connectors/ht.access',
                    'connectors/images/binary.png',
                    'connectors/images/doc.png',
                    'connectors/images/empty.png',
                    'connectors/images/flash.png',
                    'connectors/images/html.png',
                    'connectors/images/image.png',
                    'connectors/images/info.png',
                    'connectors/images/pdf.png',
                    'connectors/images/postscript.png',
                    'connectors/images/sound.png',
                    'connectors/images/spreadsheet.png',
                    'connectors/images/tar.png',
                    'connectors/images/video.png',
                    'connectors/php/Auth/Default.php',
                    'connectors/php/Commands/CreateFolder.php',
                    'connectors/php/Commands/DeleteFile.php',
                    'connectors/php/Commands/DeleteFolder.php',
                    'connectors/php/Commands/FileUpload.php',
                    'connectors/php/Commands/GetFolders.php',
                    'connectors/php/Commands/GetFoldersAndFiles.php',
                    'connectors/php/Commands/GetUploadProgress.php',
                    'connectors/php/Commands/RenameFile.php',
                    'connectors/php/Commands/RenameFolder.php',
                    'connectors/php/Commands/Thumbnail.php',
                    'connectors/php/Commands/helpers/iconlookup.php',
                    'connectors/php/Docs/AuthenticationHandlers.txt',
                    'connectors/php/Docs/license.txt',
                    'connectors/php/Docs/readme.txt',
                    'connectors/php/config.php',
                    'connectors/php/connector.php',
                    'connectors/php/dtd/iso-lat1.ent',
                    'connectors/php/ht.access',
                    'connectors/php/images/ascii.jpg',
                    'connectors/php/images/binary.jpg',
                    'connectors/php/images/binary.png',
                    'connectors/php/images/doc.png',
                    'connectors/php/images/document2.jpg',
                    'connectors/php/images/document2.png',
                    'connectors/php/images/email.jpg',
                    'connectors/php/images/email.png',
                    'connectors/php/images/empty.jpg',
                    'connectors/php/images/empty.png',
                    'connectors/php/images/flash.png',
                    'connectors/php/images/html.jpg',
                    'connectors/php/images/html.png',
                    'connectors/php/images/image.jpg',
                    'connectors/php/images/image.png',
                    'connectors/php/images/info.jpg',
                    'connectors/php/images/info.png',
                    'connectors/php/images/kmplot.jpg',
                    'connectors/php/images/kmplot.png',
                    'connectors/php/images/kmultiple.jpg',
                    'connectors/php/images/kmultiple.png',
                    'connectors/php/images/pdf.jpg',
                    'connectors/php/images/pdf.png',
                    'connectors/php/images/php.jpg',
                    'connectors/php/images/postscript.jpg',
                    'connectors/php/images/postscript.png',
                    'connectors/php/images/real_doc.jpg',
                    'connectors/php/images/real_doc.png',
                    'connectors/php/images/sound.jpg',
                    'connectors/php/images/sound.png',
                    'connectors/php/images/spreadsheet.jpg',
                    'connectors/php/images/spreadsheet.png',
                    'connectors/php/images/tar.jpg',
                    'connectors/php/images/tar.png',
                    'connectors/php/images/video.jpg',
                    'connectors/php/images/video.png',
                    'frmactualfolder.html',
                    'frmcreatefolder.html',
                    'frmfolders.html',
                    'frmimageeditor.html',
                    'frmresourceslist.html',
                    'frmresourcetype.html',
                    'frmupload.html',
                    'images/2x2.gif',
                    'images/2x2_w.gif',
                    'images/ButtonArrow.gif',
                    'images/Folder.gif',
                    'images/Folder32.gif',
                    'images/Folder96.jpg',
                    'images/FolderOpened.gif',
                    'images/FolderOpened32.gif',
                    'images/FolderUp.gif',
                    'images/close.gif',
                    'images/delete.gif',
                    'images/edit.gif',
                    'images/editImage.gif',
                    'images/folder64.png',
                    'images/icons/32/ai.gif',
                    'images/icons/32/avi.gif',
                    'images/icons/32/bmp.gif',
                    'images/icons/32/cs.gif',
                    'images/icons/32/default.icon.gif',
                    'images/icons/32/dll.gif',
                    'images/icons/32/doc.gif',
                    'images/icons/32/exe.gif',
                    'images/icons/32/fla.gif',
                    'images/icons/32/gif.gif',
                    'images/icons/32/htm.gif',
                    'images/icons/32/html.gif',
                    'images/icons/32/jpg.gif',
                    'images/icons/32/js.gif',
                    'images/icons/32/mdb.gif',
                    'images/icons/32/mp3.gif',
                    'images/icons/32/pdf.gif',
                    'images/icons/32/ppt.gif',
                    'images/icons/32/rdp.gif',
                    'images/icons/32/swf.gif',
                    'images/icons/32/swt.gif',
                    'images/icons/32/txt.gif',
                    'images/icons/32/vsd.gif',
                    'images/icons/32/xls.gif',
                    'images/icons/32/xml.gif',
                    'images/icons/32/zip.gif',
                    'images/icons/ai.gif',
                    'images/icons/avi.gif',
                    'images/icons/bmp.gif',
                    'images/icons/cs.gif',
                    'images/icons/default.icon.gif',
                    'images/icons/dll.gif',
                    'images/icons/doc.gif',
                    'images/icons/exe.gif',
                    'images/icons/fla.gif',
                    'images/icons/gif.gif',
                    'images/icons/htm.gif',
                    'images/icons/html.gif',
                    'images/icons/jpg.gif',
                    'images/icons/js.gif',
                    'images/icons/mdb.gif',
                    'images/icons/mp3.gif',
                    'images/icons/pdf.gif',
                    'images/icons/ppt.gif',
                    'images/icons/rdp.gif',
                    'images/icons/swf.gif',
                    'images/icons/swt.gif',
                    'images/icons/txt.gif',
                    'images/icons/vsd.gif',
                    'images/icons/xls.gif',
                    'images/icons/xml.gif',
                    'images/icons/zip.gif',
                    'images/spacer.gif',
                    'images/toolbar/close.gif',
                    'images/toolbar/crop.gif',
                    'images/toolbar/flip.gif',
                    'images/toolbar/resize.gif',
                    'images/toolbar/rotate.gif',
                    'images/toolbar/save.gif',
                    'js/EditorContent.js',
                    'js/common.js',
                    'js/fckxml.js',
                    'js/wz_jsgraphics.js',
                    'seturl.js',
                    'seturl_js_tinymce.inc',
                ],
            ],
            // Doc Manager の TV の入力欄を返していた、モジュールの実行（a=112）を通らない入口。1.0.0J〜1.3.0J が配布した。
            // 後継はモジュールの実行の中の読み込み（assets/modules/docmanager/bootstrap.php の dmAction=templatevars）
            'docmanager_tv_ajax' => [
                'dir' => 'assets/modules/docmanager/',
                'files' => [
                    'tv.ajax.php',
                ],
            ],
            // CLI の db:backup。1.2.1J〜1.3.x が配布した。後継は db:snapshot（db-snapshot.php）。
            // 残ると、上書きで更新したサイトで db:backup が動き続け、改名に気づけない
            'cli_db_backup' => [
                'dir' => 'manager/includes/cli/commands/',
                'files' => [
                    'db-backup.php',
                ],
            ],
            // エレメントの編集画面の、ロックの JS。1.3.0J〜1.3.x が配布した。エレメントのロックをやめ、element-readonly.js に変えた（#1743）
            'element_lock_js' => [
                'dir' => 'manager/media/script/',
                'files' => [
                    'element-lock.js',
                ],
            ],
            // 管理画面のテーマの、使わなくなった画像。1.2.0J〜1.3.x が配布した。配布 zip を小さくするために外した（#1675）。
            // headers.jpg は common/images/misc/ の同じ画像を使う。ajax-loader.gif は CSS の輪（shell.css の .evo-loading-spinner）にした
            'manager_style_unused_images' => [
                'dir' => 'manager/media/style/',
                'files' => [
                    'RevoStyle/headers.jpg',
                    'common/images/icons/delete.gif',
                    'common/images/icons/logging.gif',
                    'common/images/misc/ajax-loader.gif',
                ],
            ],
            // リソースツリーの開閉の＋－の画像（style() の tree_plusnode・tree_minusnode・tree_blanknode）。1.2.0J〜1.3.x が配布した。
            // 開閉の印を tree.css が描く山形にした（#2356）
            'tree_sign_images' => [
                'dir' => 'manager/media/style/common/images/tree/',
                'files' => [
                    'empty.png',
                    'minusnode.png',
                    'plusnode.png',
                ],
            ],
            // リソースのアイコンの PNG。1.2.0J〜1.3.x が配布した。同じフォルダーの SVG にした（#2335）
            'tree_png_icons' => [
                'dir' => 'manager/media/style/common/images/tree/',
                'files' => [
                    'application.png',
                    'application_double.png',
                    'application_html.png',
                    'page-html.png',
                    'application_404.png',
                    'application_css.png',
                    'application_css_secure.png',
                    'application_double_key.png',
                    'application_excel.png',
                    'application_excel_secure.png',
                    'application_home.png',
                    'application_hourglass.png',
                    'application_html_secure.png',
                    'application_info.png',
                    'application_js.png',
                    'application_js_secure.png',
                    'application_key.png',
                    'application_pdf.png',
                    'application_pdf_secure.png',
                    'application_rss.png',
                    'application_rss_secure.png',
                    'application_word.png',
                    'application_word_secure.png',
                    'application_xml.png',
                    'application_xml_secure.png',
                    'deletedfolder.png',
                    'deletedpage.png',
                    'folder.png',
                    'folderopen.png',
                    'globe.png',
                    'link_go.png',
                    'page.png',
                    'pencil.png',
                    'picture.png',
                    'sitemap.png',
                ],
            ],
            // ツリー以外のアイコンと、使わなくなった misc/ などの画像。1.2.0J〜1.3.x が配布した。アイコンは common/images/icons/ の SVG にした（#2357）
            'manager_icon_images' => [
                'dir' => 'manager/media/style/common/images/',
                'files' => [
                    'icons/32x/backup.png',
                    'icons/32x/chunk.png',
                    'icons/32x/elements.png',
                    'icons/32x/files.png',
                    'icons/32x/help.png',
                    'icons/32x/info.png',
                    'icons/32x/log.png',
                    'icons/32x/mail.png',
                    'icons/32x/mail_new.png',
                    'icons/32x/modules.gif',
                    'icons/32x/newdoc.png',
                    'icons/32x/plugin.png',
                    'icons/32x/resources.png',
                    'icons/32x/search.png',
                    'icons/32x/settings.png',
                    'icons/32x/snippet.png',
                    'icons/32x/template.png',
                    'icons/32x/tmplvar.png',
                    'icons/32x/users.png',
                    'icons/add.png',
                    'icons/application_side_contract.png',
                    'icons/application_side_expand.png',
                    'icons/arrow_down.png',
                    'icons/arrow_up.png',
                    'icons/b02.gif',
                    'icons/b02_trans.gif',
                    'icons/b06.gif',
                    'icons/b092.gif',
                    'icons/bkmanager.gif',
                    'icons/cal.gif',
                    'icons/cal_nodate.gif',
                    'icons/cancel.png',
                    'icons/clock_play.png',
                    'icons/clock_stop.png',
                    'icons/comment.gif',
                    'icons/context_view.gif',
                    'icons/copy.gif',
                    'icons/date.gif',
                    'icons/delete.png',
                    'icons/deletedfolder.gif',
                    'icons/down.gif',
                    'icons/ed_save.gif',
                    'icons/email.png',
                    'icons/error.png',
                    'icons/event1.png',
                    'icons/event2.png',
                    'icons/event3.png',
                    'icons/exclamation.png',
                    'icons/folder.gif',
                    'icons/folder_add.png',
                    'icons/folder_page_add.png',
                    'icons/folderopen.gif',
                    'icons/forward.gif',
                    'icons/globe.gif',
                    'icons/home.gif',
                    'icons/information.png',
                    'icons/link_add.png',
                    'icons/module.gif',
                    'icons/new1-09.gif',
                    'icons/newdoc.gif',
                    'icons/next.gif',
                    'icons/page_add.png',
                    'icons/page_white_add.png',
                    'icons/page_white_copy.png',
                    'icons/page_white_delete.png',
                    'icons/page_white_go.png',
                    'icons/page_white_magnify.png',
                    'icons/prev.gif',
                    'icons/preview.png',
                    'icons/refresh.png',
                    'icons/reply.gif',
                    'icons/save.png',
                    'icons/secured.gif',
                    'icons/sort.png',
                    'icons/stick.gif',
                    'icons/stop.png',
                    'icons/table.gif',
                    'icons/trash.png',
                    'icons/trash_full.png',
                    'icons/undo.svg',
                    'icons/unzip.gif',
                    'icons/vcard.png',
                    'icons/world_link.png',
                    'icons/write.png',
                    'misc/date-icon-focus.png',
                    'misc/date-icon.png',
                    'misc/datefocus.gif',
                    'misc/datenofocus.gif',
                    'misc/ed_save.gif',
                    'misc/lock.gif',
                    'misc/locked.gif',
                    'misc/mainbg.gif',
                    'misc/minus.gif',
                    'misc/plus.gif',
                    '_session.gif',
                ],
            ],
            // 同梱の要素の旧い雛形（先頭の DocBlock に定義を書いたもの）。1.0.0J〜1.3.x が配布した。定義は各要素のディレクトリの
            // manifest.json に移した（#2075）。残ると、アップデーターが旧い雛形を外から入れた要素として二重に読む
            'element_install_base' => [
                'dir' => 'assets/',
                'files' => [
                    'chunks/mm_rules.install_base.tpl',
                    'modules/docmanager/docmanager.install_base.tpl',
                    'plugins/fmp/fmp.install_base.tpl',
                    'plugins/managermanager/mm.install_base.tpl',
                    'plugins/qm/qm.install_base.tpl',
                    'plugins/tinymce7/tinymce.install_base.tpl',
                    'snippets/ditto/ditto.install_base.tpl',
                    'snippets/eform/eform.install_base.tpl',
                    'snippets/topicpath/topicpath.install_base.tpl',
                    'snippets/wayfinder/wayfinder.install_base.tpl',
                    'snippets/weblogin/weblogin.install_base.tpl',
                    'templates/bootstrap/bootstrap.install_base.tpl',
                    'tvs/documentTags.install_base.tpl',
                ],
            ],
            // ManagerManager の初期データに移したチャンク（1.4 の開発版だけが配布した。#2608）
            'mm_rules_chunk' => [
                'dir' => 'assets/chunks/mm_rules/',
                'files' => ['chunk.html', 'manifest.json'],
            ],
            // Wayfinder の configs/ の、配布から外したファイル（1.3.1J までが配布した）。default.config.php.blank は、
            // 読まなくなった configs/default.config.php の雛形。breadcrumb.class.inc.php（WFBC）は、パンくずの
            // 置き換えを Wayfinder 本体に移したため要らない（#2151）。サイトが作った default.config.php は消さない
            'wayfinder_2151' => [
                'dir' => 'assets/snippets/wayfinder/configs/',
                'files' => [
                    'breadcrumb.class.inc.php',
                    'default.config.php.blank',
                ],
            ],
            // Ditto の configs/ の、配布から外した default.config.php.blank（1.3.1J までが配布した）。
            // configs/default.config.php は読まなくなったため要らない（#2151）。サイトが作った default.config.php は消さない
            'ditto_2151' => [
                'dir' => 'assets/snippets/ditto/configs/',
                'files' => [
                    'default.config.php.blank',
                ],
            ],
            // 言語ファイルの旧い名前。1.0.0J〜1.3.x が配布し、言語のコード（ja・en）への改名（#2144）で使わなくなった。
            // japanese-euc は 1.0.0J〜1.0.x が配布した日本語（EUC-JP）のファイル。外から入れた言語ファイル（german.inc.php など）は消さない
            'lang_names_2144_manager' => [
                'dir' => 'manager/includes/lang/',
                'files' => [
                    'english.inc.php',
                    'japanese-utf8.inc.php',
                    'japanese-euc.inc.php',
                    'country/english_country.inc.php',
                    'country/japanese-utf8_country.inc.php',
                    'country/japanese-euc_country.inc.php',
                    'locale/japanese-utf8.inc.php',
                ],
            ],
            'lang_names_2144_install' => [
                'dir' => 'install/langs/',
                'files' => [
                    'english.inc.php',
                    'japanese-utf8.inc.php',
                ],
            ],
            'lang_names_2144_docmanager' => [
                'dir' => 'assets/modules/docmanager/lang/',
                'files' => [
                    'english.inc.php',
                    'japanese-utf8.inc.php',
                ],
            ],
            'lang_names_2144_ditto' => [
                'dir' => 'assets/snippets/ditto/lang/',
                'files' => [
                    'english.inc.php',
                    'japanese-utf8.inc.php',
                ],
            ],
            'lang_names_2144_eform' => [
                'dir' => 'assets/snippets/eform/lang/',
                'files' => [
                    'english.inc.php',
                    'japanese-utf8.inc.php',
                ],
            ],
            'lang_names_2144_tinymce7' => [
                'dir' => 'assets/plugins/tinymce7/src/TinyMCE7/lang/',
                'files' => [
                    'english.inc.php',
                    'japanese-utf8.inc.php',
                ],
            ],
            // #2352 で manager/includes/ へ移した、1.0.0J〜1.3.x が配布した定義とクラス
            'setup_files_2352_install' => [
                'dir' => 'install/',
                'files' => [
                    'sqlParser.class.php',
                    'convert2utf8mb4.php',
                    'sql/create_tables.sql',
                    'sql/system_eventnames.sql',
                    'tpl/config.inc.tpl',
                ],
            ],
            // #485 で manager/includes/setup/ へ移した、新規インストールだけが読む初期データの SQL。1.0.17J〜1.3.x が配布した
            'install_sql_485' => [
                'dir' => 'install/',
                'files' => [
                    'sql/default_settings.sql',
                    'sql/default_settings_custom.sql',
                    'sql/sample_data.sql',
                ],
            ],
            // #2059 で責務ごとのトレイトに分けた、パーサーの古いトレイト。1.2.0J〜1.3.x が配布した
            'parser_subparser_trait_2059' => [
                'dir' => 'manager/includes/traits/',
                'files' => [
                    'document.parser.subparser.trait.php',
                ],
            ],
            // 同梱の要素の、配布から外した古いファイル（主に 1.0 系・1.2 系が配布した説明書・画像と、読まなくなった PHP・JS・CSS）。
            // 利用者が名前で呼べる設定・拡張や、過去の同梱の本体が読むファイルは入れない（.github/scripts/retired-files-keep.php）
            'bundled_element_old_files' => [
                'dir' => 'assets/',
                'files' => [
                    'modules/docmanager/module.docmanager.tpl',
                    'plugins/fmp/sendmail.tpl',
                    'plugins/managermanager/config/mm_rules.inc.php.example',
                    'plugins/managermanager/docs/changelog.htm',
                    'plugins/managermanager/docs/css/mm.css',
                    'plugins/managermanager/docs/field-names.htm',
                    'plugins/managermanager/docs/fields.htm',
                    'plugins/managermanager/docs/getting-started.htm',
                    'plugins/managermanager/docs/images/banner.png',
                    'plugins/managermanager/docs/images/color-picker.jpg',
                    'plugins/managermanager/docs/images/image-preview.jpg',
                    'plugins/managermanager/docs/images/tags.jpg',
                    'plugins/managermanager/docs/index.htm',
                    'plugins/managermanager/docs/install.htm',
                    'plugins/managermanager/docs/sections.htm',
                    'plugins/managermanager/docs/tabs.htm',
                    'plugins/managermanager/docs/widgets.htm',
                    'plugins/managermanager/example.mm_rules.inc.php',
                    'plugins/managermanager/functions/fields.inc.php',
                    'plugins/managermanager/functions/fieldvalues.inc.php',
                    'plugins/managermanager/functions/index.html',
                    'plugins/managermanager/functions/sections.inc.php',
                    'plugins/managermanager/functions/tabs.inc.php',
                    'plugins/managermanager/functions/templates.inc.php',
                    'plugins/managermanager/functions/utilities.inc.php',
                    'plugins/managermanager/libs/OnBeforeDocFormSave.inc.php',
                    'plugins/managermanager/widgets/accessdenied/accessdenied.css',
                    'plugins/managermanager/widgets/accessdenied/alert.png',
                    'plugins/managermanager/widgets/colors/LICENSE.txt',
                    'plugins/managermanager/widgets/colors/README.html',
                    'plugins/managermanager/widgets/colors/farbtastic.css',
                    'plugins/managermanager/widgets/colors/farbtastic.js',
                    'plugins/managermanager/widgets/colors/marker.png',
                    'plugins/managermanager/widgets/colors/mask.png',
                    'plugins/managermanager/widgets/colors/wheel.png',
                    'plugins/managermanager/widgets/ddgmap/ddgmap.php',
                    'plugins/managermanager/widgets/ddgmap/index.html',
                    'plugins/managermanager/widgets/ddmaxlength/jquery.ddmaxlength-1.0.min.js',
                    'plugins/managermanager/widgets/ddmultiplefields/jquery-ui.custom.min.js',
                    'plugins/managermanager/widgets/googlemap/googlemap-howto.txt',
                    'plugins/managermanager/widgets/mm_renamefield/fields.inc.php',
                    'plugins/qm/close.php',
                    'plugins/qm/css/colorbox.css',
                    'plugins/qm/css/ie.css',
                    'plugins/qm/css/ie7.css',
                    'plugins/qm/css/images/Thumbs.db',
                    'plugins/qm/css/images/ajax-loader.gif',
                    'plugins/qm/css/images/border.png',
                    'plugins/qm/css/images/controls.png',
                    'plugins/qm/css/images/input-bg.gif',
                    'plugins/qm/css/images/internet_explorer/Thumbs.db',
                    'plugins/qm/css/images/internet_explorer/borderBottomCenter.png',
                    'plugins/qm/css/images/internet_explorer/borderBottomLeft.png',
                    'plugins/qm/css/images/internet_explorer/borderBottomRight.png',
                    'plugins/qm/css/images/internet_explorer/borderMiddleLeft.png',
                    'plugins/qm/css/images/internet_explorer/borderMiddleRight.png',
                    'plugins/qm/css/images/internet_explorer/borderTopCenter.png',
                    'plugins/qm/css/images/internet_explorer/borderTopLeft.png',
                    'plugins/qm/css/images/internet_explorer/borderTopRight.png',
                    'plugins/qm/css/images/loading.gif',
                    'plugins/qm/css/images/loading_background.png',
                    'plugins/qm/css/images/overlay.png',
                    'plugins/qm/css/images/stop.png',
                    'plugins/qm/edit_tv.inc',
                    'plugins/qm/images/button-gradient.png',
                    'plugins/qm/images/tinylogo.png',
                    'plugins/qm/js/jquery.colorbox-min.js',
                    'plugins/qm/qm.plugin.txt',
                    'plugins/qm/readme.html',
                    'plugins/qm/readme.txt',
                    'plugins/qm/res/add.png',
                    'plugins/qm/res/button-gradient.png',
                    'plugins/qm/res/delete.png',
                    'plugins/qm/res/edit.png',
                    'plugins/qm/res/exit.png',
                    'plugins/qm/res/fixed.htc',
                    'plugins/qm/res/style.css',
                    'plugins/qm/res/tinylogo.png',
                    'plugins/tinymce7/LICENSE',
                    'plugins/tinymce7/docs/images/resource-editor.jpg',
                    'plugins/tinymce7/js/tinymce-cropper.js',
                    'plugins/tinymce7/tinymce/CHANGELOG.md',
                    'snippets/ditto/changelog.txt',
                    'snippets/ditto/notes.txt',
                    'snippets/eform/docs/eform.htm',
                    'snippets/eform/docs/eform_example_events.htm',
                    'snippets/eform/docs/eform_example_multiple_forms.htm',
                    'snippets/eform/docs/eform_examples.htm',
                    'snippets/eform/docs/eform_history.htm',
                    'snippets/eform/docs/example_2_form_1.gif',
                    'snippets/eform/docs/example_2_form_1.png',
                    'snippets/eform/docs/example_2_form_2.gif',
                    'snippets/eform/docs/example_2_form_2.png',
                    'snippets/eform/docs/form1.gif',
                    'snippets/eform/docs/form1.png',
                    'snippets/eform/docs/logo.png',
                    'snippets/eform/docs/style.css',
                    'snippets/wayfinder/examples/cssplay/chunks.txt',
                    'snippets/wayfinder/examples/cssplay/template.html',
                    'snippets/wayfinder/examples/cssplay/template_revisited.html',
                    'snippets/wayfinder/examples/mollio/howto.txt',
                    'snippets/wayfinder/wayfinder.documentation.html',
                    'snippets/weblogin/chunk.weblogin.tpl',
                ],
            ],
        ];
    }

    /**
     * グループのファイルを消す。2 回目は、消すものが無いので何もしない
     *
     * @return array{removed: string[], failed: string[], kept: bool} removed・failed は MODX_BASE_PATH からの相対のパス。
     *         kept は、消せなかったファイルや利用者が足したファイルなどで、フォルダーが残ったか
     */
    public static function remove(string $group): array
    {
        $def = self::groups()[$group];
        $result = ['removed' => [], 'failed' => [], 'kept' => false];
        foreach (self::existing($def) as $file) {
            $path = $def['dir'] . $file;
            if (@unlink(MODX_BASE_PATH . $path)) {
                $result['removed'][] = $path;
            } else {
                $result['failed'][] = $path;
            }
        }
        if ($result['failed']) {
            $result['kept'] = true;
            return $result;
        }
        // 深いフォルダーから、空のものだけ消す（rmdir は空でなければ失敗する）。リンクのフォルダーには触らない
        $dirs = [];
        foreach ($def['files'] as $file) {
            for ($d = dirname($file); $d !== '.'; $d = dirname($d)) {
                $dirs[$d] = true;
            }
        }
        $dirs = array_keys($dirs);
        usort($dirs, static function ($a, $b) {
            return substr_count($b, '/') <=> substr_count($a, '/');
        });
        $dirs[] = '';
        clearstatcache();
        foreach ($dirs as $d) {
            $path = MODX_BASE_PATH . $def['dir'] . $d;
            if (!is_dir($path) || self::viaLink($def, $d)) {
                continue;
            }
            if (!@rmdir($path)) {
                $result['kept'] = true;
            }
        }
        return $result;
    }

    /**
     * 配布していたファイルのうち、今も残っているもの（MODX_BASE_PATH からの相対のパス）の一覧。
     * フォルダーでなくファイルを返す。グループのフォルダーには、今の版が使うファイルもある（manager/media/style/ など）ため
     *
     * @return string[]
     */
    public static function remainingFiles(): array
    {
        $files = [];
        foreach (self::groups() as $def) {
            foreach (self::existing($def) as $file) {
                $files[] = $def['dir'] . $file;
            }
        }
        return $files;
    }

    /**
     * グループのうち、今あるファイル（グループのフォルダーの下の相対パス）。remove() と remainingFiles() が同じ対象を数える。
     * フォルダーやファイルがシンボリックリンクのものは含めない（リンク先は利用者が選んだ置き場所なので、触らない）
     *
     * @return string[]
     */
    private static function existing(array $def): array
    {
        clearstatcache();
        $root = MODX_BASE_PATH . $def['dir'];
        if (!is_dir($root)) {
            return [];
        }
        $found = [];
        foreach ($def['files'] as $file) {
            $dir = dirname($file);
            if (self::viaLink($def, $dir === '.' ? '' : $dir)) {
                continue;
            }
            if (is_file($root . $file) && !is_link($root . $file)) {
                $found[] = $file;
            }
        }
        return $found;
    }

    /**
     * グループのフォルダーの下の相対のフォルダー（空なら、グループのフォルダー自身）が、シンボリックリンクか、
     * リンクの下にあるか。サイトのルートの直下から順に見る（要素のフォルダーごと、ほかのサイトと共有する場所への
     * リンクにしていても、リンク先のファイルを消さない）。ファイルの対象と空フォルダーの削除が、この 1 つの判定を使う
     */
    private static function viaLink(array $def, string $relDir): bool
    {
        $path = rtrim(MODX_BASE_PATH, '/');
        foreach (explode('/', trim($def['dir'] . $relDir, '/')) as $part) {
            $path .= '/' . $part;
            if (is_link($path)) {
                return true;
            }
        }
        return false;
    }
}
