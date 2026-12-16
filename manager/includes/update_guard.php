<?php
if (!function_exists('evo_update_pending_lexicon')) {
    /**
     * アップデート待ちの 2 つの画面（公開側の 503 と、管理画面のアップデート待ちの表示）の文言を返す
     *
     * 言語ファイルを新しい名前（ja・en）で置いたあと、マイグレーションが設定値を移し終わるまでの間は、
     * manager_language が旧い名前（japanese-utf8・japanese-euc・english）のまま残っている。
     * この間も日本語の表示を保つため、この 2 つの画面の中だけで旧い名前を読み替える。マイグレーションのあとは使われない。
     * ほかの画面には広げない（旧い名前は言語のコードとして扱われない）
     *
     * @return array 言語の配列（英語で補った形）
     */
    function evo_update_pending_lexicon()
    {
        $code = (string) evo()->config('manager_language', 'en');
        $legacy = ['japanese-utf8' => 'ja', 'japanese-euc' => 'ja', 'english' => 'en'];
        return evo()->getLexicon($legacy[strtolower($code)] ?? $code);
    }
}

if (!function_exists('evo_render_update_pending_page')) {
    function evo_render_update_pending_page()
    {
        $protocol = serverv('SERVER_PROTOCOL', 'HTTP/1.1');
        header($protocol . ' 503 Service Unavailable', true, 503);
        header('Content-Type: text/html; charset=utf-8');
        header('Retry-After: 600');

        // 文言と言語は、管理画面のアップデート待ちの表示（manager/index.php）と同じく、
        // 管理画面の言語の設定（manager_language）の言語ファイルから引く。
        // 設定を読めないとき（アップデート待ちの DB で読み込みが失敗したときなど）も表示は出すため、英語の言語ファイルを使う。
        // 旧い名前の読み替えは evo_update_pending_lexicon()
        try {
            $lexicon = evo_update_pending_lexicon();
        } catch (Throwable $e) {
            $lexicon = evo()->getLexicon('en');
        }
        $title = hsc(array_get($lexicon, 'update_in_progress_title', ''));
        $message = hsc(array_get($lexicon, 'update_in_progress_site_message', ''));
        $langAttribute = hsc(array_get($lexicon, 'lang_attribute', 'en'));

        echo '<!DOCTYPE html>'
            . '<html lang="' . $langAttribute . '">'
            . '<head>'
            . '<meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<title>' . $title . '</title>'
            . '<style>'
            . 'body{margin:0;font-family:-apple-system,BlinkMacSystemFont,\"Segoe UI\",sans-serif;background:#ffffff;color:#1f1f1f;'
            . 'display:flex;align-items:center;justify-content:center;min-height:100vh;padding:2rem;box-sizing:border-box;}'
            . 'main{max-width:32rem;text-align:center;}'
            . 'h1{margin:0 0 1.25rem;font-size:2rem;font-weight:600;}'
            . 'p{margin:0;font-size:1.0625rem;line-height:1.65;}'
            . '</style>'
            . '</head>'
            . '<body>'
            . '<main>'
            . '<h1>' . $title . '</h1>'
            . '<p>' . $message . '</p>'
            . '</main>'
            . '</body>'
            . '</html>';
        exit;
    }
}

if (!function_exists('evo_has_pending_migrations')) {
    /**
     * アップデート待ちかどうか。判定は EvoMigrator::updatePending() の 1 つだけ
     * （未適用のマイグレーションがある、または DB の settings_version が本体のバージョンと違う）。
     * リクエストごとに走るので、ファイルの一覧（glob 1 回）、記録の表の SELECT 1 回、
     * 未適用が無いときの system_settings の SELECT 1 回以上は足さない。例外は外に出さない
     */
    function evo_has_pending_migrations($modx)
    {
        if (!$modx || !isset($modx->db)) {
            return false;
        }

        try {
            require_once MODX_CORE_PATH . 'migrator.class.inc.php';
            return (new EvoMigrator())->updatePending();
        } catch (Throwable $e) {
            // ガード自身の失敗で公開側を壊さないよう、ここでは通す（updatePending() は読めなければ true に倒す）
            return false;
        }
    }
}

if (!function_exists('evo_guard_update_pending')) {
    function evo_guard_update_pending($modx)
    {
        if (!evo_has_pending_migrations($modx)) {
            return;
        }

        evo_render_update_pending_page();
    }
}
