<?php

/**
 * リソースの URL が、サイトの実在のファイル・フォルダーとぶつかるかを調べる 1 か所。
 * 公開側の sample.htaccess の動きに合わせる。
 * - manager/ と assets/ で始まる URL は、無条件にページへ回さない
 * - 実在のファイル、または index.php・index.html を持つフォルダーは、ページへ回さない
 * ぶつかると、そのリソースのページは開けない。
 *
 * 状態を持たない静的クラス。保存のあとだけでなく、移動・複製のあとからも呼べる。
 */
final class EvoUrlPathConflict
{
    /**
     * @param string $url サイトのルートからの相対 URL（makeUrl($id, '', '', 'rel') の値）
     * @param string $basePath サイトのルートのパス（末尾は /）
     * @return array|null ぶつかるなら ['kind' => 'prefix'|'path', 'target' => 相対のパス]、ぶつからなければ null
     */
    public static function detect(string $url, string $basePath = MODX_BASE_PATH): ?array
    {
        $path = ltrim(rawurldecode($url), '/');
        if (preg_match('@^(manager|assets)/@', $path, $m)) {
            return ['kind' => 'prefix', 'target' => $m[1] . '/'];
        }

        $path = rtrim($path, '/');
        if ($path === '' || strpos($path, "\0") !== false) {
            return null;
        }
        if (array_intersect(explode('/', $path), ['.', '..', ''])) {
            return null;
        }

        $full = $basePath . $path;
        if (is_file($full)) {
            return ['kind' => 'path', 'target' => $path];
        }
        if (is_dir($full) && (is_file("{$full}/index.php") || is_file("{$full}/index.html"))) {
            return ['kind' => 'path', 'target' => $path . '/'];
        }
        return null;
    }

    /**
     * 保存したあとのリソースの URL について調べる。
     * フレンドリー URL が無効なとき、サイトの開始ページ（URL が空）、URL が作れないときは null
     *
     * @return array|null detect() の値に 'url'（調べた URL）を足したもの
     */
    public static function detectForDocument(int $id): ?array
    {
        if (!evo()->config('friendly_urls')) {
            return null;
        }
        // 保存の前に読んだ別名の一覧（親の path を含む）を引き継がず、保存した値で組み立てる
        evo()->aliasListing = [];
        $url = evo()->makeUrl($id, '', '', 'rel');
        if (!is_string($url) || $url === '') {
            return null;
        }
        $conflict = self::detect($url);
        return $conflict ? $conflict + ['url' => $url] : null;
    }
}
