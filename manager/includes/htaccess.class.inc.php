<?php

/**
 * フレンドリー URL 用の .htaccess を置く（インストーラーと設定の保存の共通処理）。
 * 言語の文言は返さない。結果の定数を呼び出し側が文言やログに変える。
 *
 * 本体が書くのは、sample.htaccess の目印（# BEGIN MODX 〜 # END MODX）で囲んだ部分だけ。
 * 既存の .htaccess に書き換えの規則が無いときは、その部分を末尾に足す。
 * 前の版が配ったままの部分は、新しい規則に差し替える。サイトが中を書き換えていれば差し替えない。
 * 目印の前にある、「.」で始まるファイルを止める規則は、新しく置くときだけ入り、既存の .htaccess には追加しない（設定チェックが知らせる）。
 * 目印の無い場所に利用者が書いた規則（自分で書いた RewriteEngine など）には触らない。
 */
class EvoHtaccess
{
    const SKIPPED = 'skipped';            // IIS のため何もしない
    const EXISTS = 'exists';              // 既にある（RewriteBase の書き換えが済んだ場合を含む）
    const MISSING = 'missing';            // .htaccess が無い（state() だけが返す）
    const PLACED = 'placed';              // sample.htaccess から置いた
    const ADDED = 'added';                // 既存の .htaccess に、目印で囲んだ書き換えの規則を足した
    const UPDATED = 'updated';            // 目印で囲んだ部分を、新しい規則に差し替えた
    const OUTDATED = 'outdated';          // 書き換えの規則はあるが古く、差し替えられない（目印が無い・中が書き換えられている・書き込めない）
    const NO_SAMPLE = 'no_sample';        // .htaccess も sample.htaccess も無い
    const NO_REWRITE = 'no_rewrite';      // 既存の .htaccess に書き換えの規則が無い（ensure() では、足せなかった）
    const FAILED_PLACE = 'failed_place';  // sample.htaccess を .htaccess にできなかった
    const FAILED_WRITE = 'failed_write';  // RewriteBase を書き込めなかった

    const MARKER_BEGIN = '# BEGIN MODX';
    const MARKER_END = '# END MODX';

    /**
     * これまでの版が配った、目印で囲んだ部分（comparable() の形）。sample.htaccess の目印の中を変えるときは、前の形をここに足す。
     * ここに無い形は、サイトが書き換えたものとみなす
     */
    private const RELEASED_BLOCKS = [
        // 1.2 系〜1.3 系。1.0 系の形には目印が無いので、差し替えずに知らせる（OUTDATED）
        <<<'BLOCK'
# BEGIN MODX
RewriteEngine On
RewriteRule ^(manager|assets)/.*$ - [L]
RewriteRule \.(jpg|jpeg|png|gif|ico)$ - [L]
RewriteCond %{REQUEST_FILENAME} !-f
RewriteCond %{REQUEST_FILENAME}/index.html !-f
RewriteCond %{REQUEST_FILENAME}/index.php !-f
RewriteRule . index.php [L]
# END MODX
BLOCK
        ,
    ];

    /** 「.」で始まるファイルとフォルダー（.env など。.well-known は除く）を外から開けないようにする規則。sample.htaccess と同じ行 */
    const DOTFILE_RULE = 'RewriteRule (^|/)\.(?!well-known(/|$)) - [F]';

    /** 版の番号がある /api/ の URL を api.php へ渡す規則。sample.htaccess と同じ行 */
    const API_RULE = 'RewriteRule ' . self::API_URL_PATTERN . ' api.php [E=HTTP_AUTHORIZATION:%{HTTP:Authorization},L]';
    const API_URL_PATTERN = '^api/([a-z][a-z0-9-]*/)?v[0-9]+(/.*)?$';

    /**
     * .htaccess の今の状態を、書き換えずに返す
     *
     * @param string $base_path .htaccess を置くディレクトリ（MODX_BASE_PATH）
     * @return string MISSING（無い）・NO_REWRITE（あるが、書き換えの規則 RewriteEngine が無い）・EXISTS（規則がある）
     */
    public static function state($base_path)
    {
        $htaccess = $base_path . '.htaccess';
        if (!is_file($htaccess)) {
            return self::MISSING;
        }
        return strpos((string) file_get_contents($htaccess), 'RewriteEngine') === false ? self::NO_REWRITE : self::EXISTS;
    }

    /**
     * 「.」で始まるファイルを止める規則（DOTFILE_RULE）が .htaccess で効いていて、サーバーが .htaccess を読む種類か。
     * RewriteEngine On の行がない .htaccess では、規則の行があっても効かない。
     * サーバーの設定で止めているかどうかは分からない
     *
     * @param string $base_path .htaccess があるディレクトリ（MODX_BASE_PATH）
     * @param string $server_software serverv('SERVER_SOFTWARE')
     */
    public static function blocksDotFiles($base_path, $server_software)
    {
        $htaccess = $base_path . '.htaccess';
        if (!preg_match('/Apache|LiteSpeed/i', (string) $server_software) || !is_file($htaccess)) {
            return false;
        }
        $content = (string) file_get_contents($htaccess);
        return preg_match('/^[ \t]*RewriteEngine[ \t]+on[ \t]*\r?$/mi', $content) === 1
            && preg_match('@^[ \t]*' . preg_quote(self::DOTFILE_RULE, '@') . '[ \t]*\r?$@m', $content) === 1;
    }

    /**
     * その URL を .htaccess の規則（API_RULE）が api.php へ渡すか。規則の無い .htaccess（既存のサイト）では渡さない
     *
     * @param string $base_path .htaccess があるディレクトリ（MODX_BASE_PATH）
     * @param string $path      サイトのルートからの相対パス
     */
    public static function routesToApi(string $base_path, string $path): bool
    {
        return preg_match('@' . self::API_URL_PATTERN . '@', $path) === 1
            && is_file($base_path . '.htaccess')
            && strpos((string) file_get_contents($base_path . '.htaccess'), self::API_RULE) !== false;
    }

    /**
     * @param string $base_path       .htaccess を置くディレクトリ（MODX_BASE_PATH）
     * @param string $base_url        サイトのベース URL
     * @param bool   $rewrite_base    既にある .htaccess の RewriteBase を base_url に合わせるか
     * @param string $server_software serverv('SERVER_SOFTWARE')
     */
    public static function ensure($base_path, $base_url, $rewrite_base, $server_software = '')
    {
        if (self::isIis($server_software)) {
            return self::SKIPPED;
        }

        $htaccess = $base_path . '.htaccess';
        $sample = $base_path . 'sample.htaccess';
        $dir = '/' . trim($base_url, '/');

        $state = self::state($base_path);
        if ($state !== self::MISSING) {
            $body = file_get_contents($htaccess);
            if ($state === self::NO_REWRITE) {
                return self::addRules($htaccess, $body, $sample, $dir);
            }
            $new = is_file($sample) ? self::refreshBlock($body, file_get_contents($sample)) : $body;
            $result = $new === $body ? self::EXISTS : self::UPDATED;
            if ($rewrite_base) {
                $new = self::replaceRewriteBase($new, $dir);
            }
            if ($new !== $body && is_writable($htaccess)) {
                if (!file_put_contents($htaccess, $new)) {
                    return self::FAILED_WRITE;
                }
                $body = $new;
            } else {
                $result = self::EXISTS;
            }
            return strpos($body, self::API_RULE) === false ? self::OUTDATED : $result;
        }
        if (!is_file($sample)) {
            return self::NO_SAMPLE;
        }
        if (!@rename($sample, $htaccess)) {
            return self::FAILED_PLACE;
        }
        if ($base_url !== '/') {
            $body = self::replaceRewriteBase(file_get_contents($htaccess), $dir);
            if (!@file_put_contents($htaccess, $body)) {
                return self::FAILED_WRITE;
            }
        }
        return self::PLACED;
    }

    /**
     * 書き換えの規則が無い既存の .htaccess の末尾に、sample.htaccess の目印で囲んだ部分を足す
     */
    private static function addRules($htaccess, $body, $sample, $dir)
    {
        $block = is_file($sample) ? self::markedBlock(file_get_contents($sample)) : '';
        if ($block === '' || !is_writable($htaccess)) {
            return self::NO_REWRITE;
        }
        $block = preg_replace('@RewriteBase[^\r\n]+@', 'RewriteBase ' . $dir, $block);
        $separator = $body === '' || substr($body, -1) === "\n" ? '' : "\n";
        if (!file_put_contents($htaccess, $body . $separator . "\n" . $block . "\n")) {
            return self::NO_REWRITE;
        }
        return self::ADDED;
    }

    /**
     * 目印で囲んだ部分がこれまでの版が配ったままなら、今の sample.htaccess の部分に差し替える。
     * RewriteBase の行、設定チェックの案内で足した DOTFILE_RULE の行、改行の種類は、今のものを残す
     */
    private static function refreshBlock(string $body, string $sample): string
    {
        $current = self::markedBlock($body);
        $new = self::markedBlock($sample);
        if ($new === '' || !in_array(self::comparable($current), self::RELEASED_BLOCKS, true)) {
            return $body;
        }
        if (preg_match('@^[ \t]*RewriteBase[^\r\n]*@m', $current, $m)) {
            $new = preg_replace_callback('@^RewriteBase[^\r\n]*@m', static function () use ($m) {
                return $m[0];
            }, $new);
        }
        if (strpos($current, self::DOTFILE_RULE) !== false) {
            $new = str_replace("RewriteEngine On\n", "RewriteEngine On\n" . self::DOTFILE_RULE . "\n", $new);
        }
        if (strpos($current, "\r\n") !== false) {
            $new = str_replace("\n", "\r\n", $new);
        }
        return str_replace(rtrim($current, "\r"), $new, $body);
    }

    /**
     * 目印で囲んだ部分を比べる形にする。空行・行の前後の空白・RewriteBase・DOTFILE_RULE の行を除く
     */
    private static function comparable(string $block): string
    {
        $lines = array_filter(array_map('trim', explode("\n", $block)), static function (string $line): bool {
            return $line !== '' && $line !== self::DOTFILE_RULE && stripos($line, 'RewriteBase') !== 0;
        });
        return implode("\n", $lines);
    }

    /**
     * RewriteBase を合わせる。目印があれば、その中だけを書き換える
     */
    private static function replaceRewriteBase($body, $dir)
    {
        $block = self::markedBlock($body);
        if ($block === '') {
            return preg_replace('@RewriteBase[^\r\n]+@', 'RewriteBase ' . $dir, $body);
        }
        return str_replace($block, preg_replace('@RewriteBase[^\r\n]+@', 'RewriteBase ' . $dir, $block), $body);
    }

    /**
     * 目印（# BEGIN MODX 〜 # END MODX）で囲んだ部分。目印を含む。無ければ空文字
     */
    private static function markedBlock($body)
    {
        $pattern = '@^' . preg_quote(self::MARKER_BEGIN, '@') . '\r?$.*?^' . preg_quote(self::MARKER_END, '@') . '\r?$@ms';
        return preg_match($pattern, $body, $m) ? $m[0] : '';
    }

    /**
     * IIS か（IIS は .htaccess を使わない）
     *
     * @param string $server_software serverv('SERVER_SOFTWARE')
     */
    private static function isIis($server_software)
    {
        return strpos((string) $server_software, 'IIS') !== false;
    }
}
