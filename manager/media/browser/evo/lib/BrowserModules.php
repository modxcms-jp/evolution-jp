<?php

/**
 * ファイルブラウザの ES モジュール（filebrowser.js と js/*.js）の URL と版。
 * モジュールの中の import（'./js/grid.js' など）には版を書けないので、import map で版つきの URL に置き換える。
 * 入口の <script type="module"> の src も同じ URL にして、1 つのモジュールを 2 つの URL で読まないようにする。
 * URL はパスだけ（ホストを含めない）なので、どのホストから管理画面を開いても import map のキーに合う。
 * import map は、どのモジュールよりも前に置く（シェルの文書は manager/actions/header.inc.php、単独のページは BrowserView::standalonePage()）。
 */
final class BrowserModules
{
    // manager/ からの相対
    private const DIR = 'media/browser/evo/';

    /** 版つきの URL（パスだけ）。$file は media/browser/evo/ からの相対（例: js/picker.js） */
    public static function url($file)
    {
        return self::managerPath() . manager_asset(self::DIR . ltrim((string)$file, '/'));
    }

    /** モジュールを版つきの URL に置き換える import map の <script> */
    public static function importMap()
    {
        $imports = [];
        foreach (self::files() as $file) {
            $imports[self::managerPath() . self::DIR . $file] = self::url($file);
        }
        return '<script type="importmap">' . js_value(['imports' => $imports]) . '</script>';
    }

    /** モジュールのファイル（media/browser/evo/ からの相対）。js/ に足したファイルも一覧を直さずに入る */
    private static function files()
    {
        $files = ['filebrowser.js'];
        foreach (glob(MODX_MANAGER_PATH . self::DIR . 'js/*.js') ?: [] as $path) {
            $files[] = 'js/' . basename($path);
        }
        return $files;
    }

    /** 管理画面の URL のパスの部分（例: /manager/） */
    private static function managerPath()
    {
        return rtrim((string)parse_url(MODX_MANAGER_URL, PHP_URL_PATH), '/') . '/';
    }
}
