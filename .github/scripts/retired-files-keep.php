<?php
/**
 * retired-files-lint.php の「残す」の一覧。過去の版が配布して今は無い同梱の要素のファイルのうち、サイトから消さないもの。
 * 理由 => ファイル。ここに無く、EvoRetiredFiles の一覧にも無いファイルは、Lint の違反になる。
 */
return [
    '利用者が自分のルールを書くファイルと同じ名前' => [
        'assets/plugins/managermanager/mm_rules.inc.php',
    ],
    '利用者の mm_rules や自作の widget が使っていそうなクラス' => [
        'assets/plugins/managermanager/widgets/ddautofolders/modx.ddtools.class.php',
    ],
    '利用者が決まりを書き足せるサーバーの設定' => [
        'assets/plugins/qm/.htaccess',
    ],
    '1.0.8J までの同梱の Ditto の本体（DB に残る）が、phx（初めから有効）と debug で読む' => [
        'assets/snippets/ditto/classes/debug.class.inc.php',
        'assets/snippets/ditto/classes/phx.parser.class.inc.php',
        'assets/snippets/ditto/classes/phx.pre.class.inc.php',
        'assets/snippets/ditto/debug/bug.png',
        'assets/snippets/ditto/debug/debug.template.css',
        'assets/snippets/ditto/debug/debug.templates.php',
        'assets/snippets/ditto/debug/main.template.css',
        'assets/snippets/ditto/debug/modxDebugConsole.class.php',
    ],
    'Ditto の &config で呼べる設定と、サイトが直した default.config.php' => [
        'assets/snippets/ditto/configs/compatibility.config.php',
        'assets/snippets/ditto/configs/default.config.php',
    ],
    'Ditto の &extenders で呼べる拡張' => [
        'assets/snippets/ditto/extenders/example.extender.inc.php',
        'assets/snippets/ditto/extenders/example1.extender.inc.php',
        'assets/snippets/ditto/extenders/example2.extender.inc.php',
        'assets/snippets/ditto/extenders/example3.extender.inc.php',
    ],
    'Wayfinder の &config で呼べる設定と、サイトが直した default.config.php' => [
        'assets/snippets/wayfinder/configs/bootstrap-navbar.config.php',
        'assets/snippets/wayfinder/configs/cssplay-basicdropdown.config.php',
        'assets/snippets/wayfinder/configs/cssplay-dropdown.config.php',
        'assets/snippets/wayfinder/configs/cssplay-dropline.config.php',
        'assets/snippets/wayfinder/configs/cssplay-flyout.config.php',
        'assets/snippets/wayfinder/configs/cssplay-flyoutrev.config.php',
        'assets/snippets/wayfinder/configs/cssplay-upmenu.config.php',
        'assets/snippets/wayfinder/configs/default.config.php',
        'assets/snippets/wayfinder/configs/mollio.config.php',
        'assets/snippets/wayfinder/configs/slidingdoors.config.php',
    ],
    'Wayfinder の上の設定か、サイトのテンプレートが URL で読む CSS と画像' => [
        'assets/snippets/wayfinder/examples/cssplay/basic_dd.css',
        'assets/snippets/wayfinder/examples/cssplay/basic_dd_ie.css',
        'assets/snippets/wayfinder/examples/cssplay/drop.gif',
        'assets/snippets/wayfinder/examples/cssplay/drop2.gif',
        'assets/snippets/wayfinder/examples/cssplay/dropdown.css',
        'assets/snippets/wayfinder/examples/cssplay/dropdown_ie.css',
        'assets/snippets/wayfinder/examples/cssplay/dropline.css',
        'assets/snippets/wayfinder/examples/cssplay/dropline_ie.css',
        'assets/snippets/wayfinder/examples/cssplay/flyout.css',
        'assets/snippets/wayfinder/examples/cssplay/flyout_ie.css',
        'assets/snippets/wayfinder/examples/cssplay/flyout_revisited.css',
        'assets/snippets/wayfinder/examples/cssplay/ultimate_drop.css',
        'assets/snippets/wayfinder/examples/cssplay/upmenu.css',
        'assets/snippets/wayfinder/examples/cssplay/upmenu_ie.css',
        'assets/snippets/wayfinder/examples/mollio/images/featurebox2_bg.gif',
        'assets/snippets/wayfinder/examples/mollio/images/featurebox2_bg.png',
        'assets/snippets/wayfinder/examples/mollio/images/featurebox_bg.gif',
        'assets/snippets/wayfinder/examples/mollio/images/featurebox_bg.png',
        'assets/snippets/wayfinder/examples/mollio/images/sprites.gif',
        'assets/snippets/wayfinder/examples/mollio/images/sprites.png',
        'assets/snippets/wayfinder/examples/mollio/mollio-menu.css',
        'assets/snippets/wayfinder/examples/slidingdoors/images/bg.gif',
        'assets/snippets/wayfinder/examples/slidingdoors/images/left_both.gif',
        'assets/snippets/wayfinder/examples/slidingdoors/images/right_both.gif',
        'assets/snippets/wayfinder/examples/slidingdoors/slidingdoors.css',
    ],
    '1.2 系までの同梱の WebLogin の本体（DB に残る）が読む' => [
        'assets/snippets/weblogin/crypt.class.inc.php',
    ],
    '1.0.5J-r2 までの同梱の WebChangePwd・WebSignup の本体（DB に残る）が読む' => [
        'assets/snippets/weblogin/webchangepwd.inc.php',
        'assets/snippets/weblogin/websignup.inc.php',
    ],
];
