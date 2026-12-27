<?php

/**
 * ダッシュボード（a=2）のカード。カードを登録し、必要なものだけを作って HTML にする。
 * 標準のカードは ManagerDashboardCards::register() が登録する。テンプレートへの差し込みは mergeInto()。
 *
 * カードの項目:
 * - title: 見出し（エスケープ前）
 * - column: 置く場所。top（全幅。上）・main（広い列）・side（狭い列）・bottom（全幅。下）
 * - body: 中身の HTML を返す処理。空を返すと、枠ごと出さない
 * - allowed: 今の利用者に出してよいか（既定は true）
 * - link: 見出しの右のリンク ['url' => URL, 'label' => 文言]（エスケープ前。省略可）
 *
 * 資料は assets/docs/dashboard.md
 */
final class ManagerDashboard
{
    private const COLUMNS = ['top', 'main', 'side', 'bottom'];

    /** テンプレートの中の [+dashboard+]（まだ置いていない全部）と [+dashboard.<名前>+]（1 枚） */
    private const PLACEHOLDER = '@\[\+dashboard(?:\.([a-z][a-z0-9_-]*))?\+\]@';

    /** @var array<string, array> */
    private $cards = [];

    /**
     * カードを足す。同じ名前のカードは置き換える
     *
     * @param string $name 英小文字で始まる、英小文字・数字・_・- の名前
     * @throws InvalidArgumentException 名前か置く場所が正しくないとき
     */
    public function add(string $name, array $card): void
    {
        $card += ['title' => '', 'column' => 'main', 'allowed' => true, 'link' => null];
        if (!preg_match('/\A[a-z][a-z0-9_-]*\z/', $name)) {
            throw new InvalidArgumentException("Invalid dashboard card name: {$name}");
        }
        if (!in_array($card['column'], self::COLUMNS, true) || !is_callable($card['body'] ?? null)) {
            throw new InvalidArgumentException("Invalid dashboard card: {$name}");
        }
        $this->cards[$name] = $card;
    }

    /**
     * タグの解析を終えたテンプレートの [+dashboard+]・[+dashboard.<名前>+] を、カードの HTML に置き換える。
     * カードの中の題名などをタグとして解析させないため、解析の後に呼ぶ。1 枚で置いたカードは [+dashboard+] に含めない
     */
    public function mergeInto(string $html): string
    {
        if (!preg_match_all(self::PLACEHOLDER, $html, $matches)) {
            return $html;
        }
        $placed = array_filter($matches[1], 'strlen');
        return preg_replace_callback(self::PLACEHOLDER, function (array $match) use ($placed): string {
            return isset($match[1]) ? $this->card($match[1]) : $this->all($placed);
        }, $html);
    }

    /** 列に並べたカードの HTML。$except の名前のカードは除く */
    private function all(array $except): string
    {
        $columns = array_fill_keys(self::COLUMNS, '');
        foreach (array_diff_key($this->cards, array_flip($except)) as $name => $card) {
            $columns[$card['column']] .= $this->card($name);
        }
        $html = '';
        foreach ($columns as $column => $cards) {
            if ($cards !== '') {
                $html .= "<div class=\"dashboard__{$column}\">{$cards}</div>";
            }
        }
        return $html === '' ? '' : "<div class=\"dashboard\"><div class=\"dashboard__grid\">{$html}</div></div>";
    }

    /** 1 枚の HTML。登録されていない・出してよくない・中身が無いカードは空 */
    private function card(string $name): string
    {
        $card = $this->cards[$name] ?? null;
        if (!$card || !$card['allowed']) {
            return '';
        }
        // PHP の警告は、本体のエラーの処理に渡すと画面全体が止まるので、カードの中では例外にする
        set_error_handler(static function (int $level, string $message, string $file, int $line): bool {
            if (!(error_reporting() & $level)) {
                return true;
            }
            throw new ErrorException($message, 0, $level, $file, $line);
        }, E_WARNING | E_USER_WARNING | E_USER_ERROR);
        try {
            $body = (string)$card['body']();
        } catch (Throwable $e) {
            // 1 枚の失敗で、ほかのカードまで見られなくしない
            evo()->logEvent(0, 3, $e->getMessage(), 'Dashboard', [
                'card' => $name,
                'exception' => get_class($e),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);
            $body = '<p class="fail">' . hsc(lang('dashboard_card_failed')) . '</p>';
        } finally {
            restore_error_handler();
        }
        if (trim($body) === '') {
            return '';
        }
        $link = $card['link']
            ? sprintf('<a class="dashboard-card__more" href="%s">%s</a>', hsc($card['link']['url']), hsc($card['link']['label']))
            : '';
        $title = $card['title'] === ''
            ? ''
            : sprintf('<div class="sectionHeader"><h2 class="dashboard-card__title">%s</h2>%s</div>', hsc($card['title']), $link);
        return sprintf(
            '<section class="section dashboard-card" data-dashboard-card="%s">%s<div class="sectionBody">%s</div></section>',
            $name,
            $title,
            $body
        );
    }
}
