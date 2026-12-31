<?php

require_once __DIR__ . '/api_router.class.inc.php';
require_once __DIR__ . '/manager_url.inc.php';

/**
 * リソースの URL が、サイトの実在のファイル・フォルダーとぶつかるかを調べる 1 か所。
 * 公開側の sample.htaccess の動きに合わせる。
 * - manager/ と assets/ で始まる URL は、無条件にページへ回さない
 * - 拡張子が jpg・jpeg・png・gif・ico の URL は、ページへ回さない
 * - 実在のファイル、または index.php・index.html を持つフォルダーは、ページへ回さない
 * - 管理画面の URL の名前を変えているとき、その名前の URL（<名前>・<名前>/・入口の PHP）は、index.php が管理画面に回す
 * - /api/v1/… の形の URL は、API が有効なら index.php が API として扱う（assets/docs/api.md）
 * ぶつかると、そのリソースのページは開けない。
 *
 * 状態を持たない静的クラス。保存のあとだけでなく、移動・複製のあとからも呼べる。
 */
final class EvoUrlPathConflict
{
    /**
     * @param string $url サイトのルートからの相対 URL（makeUrl($id, '', '', 'rel') の値）
     * @param string $basePath サイトのルートのパス（末尾は /）
     * @param string|null $managerName 管理画面の URL の名前（省くと今の名前）
     * @return array|null ぶつかるなら ['kind' => 'prefix'|'ext'|'manager'|'path'|'api', 'target' => 相対のパス・接頭辞・拡張子]、ぶつからなければ null
     */
    public static function detect(string $url, string $basePath = MODX_BASE_PATH, ?string $managerName = null): ?array
    {
        $path = ltrim(rawurldecode($url), '/');
        if (preg_match('@^(manager|assets)/@', $path, $m)) {
            return ['kind' => 'prefix', 'target' => $m[1] . '/'];
        }

        // sample.htaccess の `RewriteRule \.(jpg|jpeg|png|gif|ico)$ - [L]` に対応する。変えたら両方を直す
        if (preg_match('/\.(jpg|jpeg|png|gif|ico)$/', $path, $m)) {
            return ['kind' => 'ext', 'target' => '.' . $m[1]];
        }

        $managerName = $managerName ?? init::manager_url_name();
        $match = EvoManagerUrl::match("/{$path}", '/');
        if ($managerName !== EvoManagerUrl::DEFAULT_NAME && $match !== null && $match[0] === $managerName) {
            return ['kind' => 'manager', 'target' => $managerName . '/'];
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
        if (evo()->config('api_enabled') && EvoApiRouter::isApiUrl('/' . $path, '/')) {
            return ['kind' => 'api', 'target' => 'api/'];
        }
        return null;
    }

    /**
     * 保存したあとのリソースの URL について調べる。
     * フレンドリー URL が無効なとき、サイトの開始ページ、ウェブリンク（URL がリンク先そのもの）、
     * URL が作れないときは null
     *
     * @param string|null $managerName detect() と同じ
     * @return array|null detect() の値に 'url'（調べた URL。デコード済み）・'pagetitle' を足したもの
     */
    public static function detectForDocument(int $id, ?string $managerName = null): ?array
    {
        if (!evo()->config('friendly_urls')) {
            return null;
        }
        if ($id === (int)evo()->config('site_start')) {
            return null;
        }
        $row = db()->getRow(db()->select('type, pagetitle', '[+prefix+]site_content', where('id', '=', $id)));
        if (!$row || $row['type'] === 'reference') {
            return null;
        }
        // 保存の前に読んだ別名の一覧（親の path を含む）を引き継がず、保存した値で組み立てる
        evo()->aliasListing = [];
        $url = evo()->makeUrl($id, '', '', 'rel');
        if (!is_string($url) || $url === '') {
            return null;
        }
        $conflict = self::detect($url, MODX_BASE_PATH, $managerName);
        return $conflict
            ? $conflict + ['url' => rawurldecode($url), 'pagetitle' => $row['pagetitle']]
            : null;
    }

    /**
     * 保存・移動・複製のあとに、ぶつかるリソースがあれば、次の画面で警告のダイアログを 1 つ出す（処理は通す）。
     *
     * @param int[] $ids 調べるリソースの ID（子孫は調べない）
     */
    public static function noticeForDocuments(array $ids): void
    {
        manager()->noticeDialog(self::messagesForDocuments($ids), lang('notice_url_conflict_title'));
    }

    /**
     * ぶつかるリソースの警告の文（HTML。見出しは notice_url_conflict_title）。ぶつからなければ空文字。
     * 複数のリソースがぶつかるときは、リソースごとの文言を並べる
     *
     * @param int[] $ids 調べるリソースの ID（子孫は調べない）
     */
    public static function messagesForDocuments(array $ids): string
    {
        $messages = [];
        foreach ($ids as $id) {
            $conflict = self::detectForDocument((int)$id);
            if (!$conflict) {
                continue;
            }
            $args = [hsc($conflict['pagetitle']), (int)$id, hsc($conflict['url'])];
            if ($conflict['kind'] === 'path') {
                $args[] = hsc($conflict['target']);
            }
            $messages[] = sprintf(lang('notice_url_conflict_' . $conflict['kind']), ...$args);
        }
        return implode('<br><br>', $messages);
    }
}
