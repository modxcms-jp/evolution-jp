<?php

/**
 * ダッシュボード（a=2）のカード。カードを登録し、必要なものだけを作って HTML にする。
 * 標準のカードは ManagerDashboardCards::register() が登録する。テンプレートへの差し込みは mergeInto()。
 *
 * カードの項目:
 * - title: 見出し（エスケープ前）
 * - place: 置く場所。同じ場所の中は、登録した順に並べる
 *   - bar: いちばん上の、操作のボタンの行。枠も見出しも付けない。右端に「表示設定」が並ぶ
 *   - top: その下の全幅
 *   - main: 3 列のカード（既定） / info: その下の、補足のカード
 *   - bottom: いちばん下の全幅
 * - icon: 見出しの前の、1 色の画像（SVG）の URL。形だけを使い、テーマの色で塗る（省略可）
 * - body: 中身の HTML を返す処理。空を返すと、枠ごと出さない
 * - allowed: 今の利用者に出してよいか（既定は true）
 * - link: 見出しの右のリンク ['url' => URL, 'label' => 文言]（エスケープ前。省略可）
 * - hideable: 利用者が「表示設定」で隠せるか（既定は、title があれば true）
 * - closable: 見出しに、隠すための × を付けるか（既定は false）
 *
 * 資料は assets/docs/dashboard.md
 */
final class ManagerDashboard
{
    /** 利用者が隠したカードの名前（, 区切り）を持つ、個人の設定（user_settings）の名前 */
    public const HIDDEN_SETTING = 'dashboard_hidden';

    private const PLACES = ['bar', 'top', 'main', 'info', 'bottom'];

    private const NAME = '/\A[a-z][a-z0-9_-]*\z/';

    /** テンプレートの中の [+dashboard+]（まだ置いていない全部）と [+dashboard.<名前>+]（1 枚） */
    private const PLACEHOLDER = '@\[\+dashboard(?:\.([a-z][a-z0-9_-]*))?\+\]@';

    /** カードの選択と、知らせの × を送る先（HTML の属性に書く形） */
    public const SAVE_URL = 'index.php?a=1&amp;f=dashboard';

    /** @var array<string, array> */
    private $cards = [];

    /** @var string[] 利用者が隠したカードの名前。[+dashboard+] に出さない */
    private $hidden;

    /** @param string $hidden HIDDEN_SETTING の値 */
    public function __construct(string $hidden = '')
    {
        $this->hidden = self::parseNames($hidden);
    }

    /** @return string[] , 区切りの名前の並びから、カードの名前として正しいものだけを重複なく取り出す */
    public static function parseNames(string $names): array
    {
        return array_values(array_unique(preg_grep(self::NAME, explode(',', $names))));
    }

    /**
     * カードを足す。同じ名前のカードは置き換える
     *
     * @param string $name 英小文字で始まる、英小文字・数字・_・- の名前
     * @throws InvalidArgumentException 名前か置く場所が正しくないとき
     */
    public function add(string $name, array $card): void
    {
        $card += ['title' => '', 'place' => 'main', 'icon' => '', 'allowed' => true, 'link' => null, 'closable' => false];
        $card += ['hideable' => $card['title'] !== ''];
        if (!preg_match(self::NAME, $name)) {
            throw new InvalidArgumentException("Invalid dashboard card name: {$name}");
        }
        if (!in_array($card['place'], self::PLACES, true) || !is_callable($card['body'] ?? null)) {
            throw new InvalidArgumentException("Invalid dashboard card: {$name}");
        }
        $this->cards[$name] = $card;
    }

    /**
     * タグの解析を終えたテンプレートの [+dashboard+]・[+dashboard.<名前>+] を、カードの HTML に置き換える。
     * カードの中の題名などをタグとして解析させないため、解析の後に呼ぶ。1 枚で置いたカードは [+dashboard+] に含めず、
     * 利用者が隠すこともできない（置くかどうかは、テンプレートを作った人が決める）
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

    /** 並べたカードの HTML。$except の名前のカードは除く */
    private function all(array $except): string
    {
        $places = array_fill_keys(self::PLACES, '');
        $cards = array_filter(array_diff_key($this->cards, array_flip($except)), static function (array $card): bool {
            return (bool)$card['allowed'];
        });
        $options = $this->options($cards);
        foreach ($cards as $name => $card) {
            if ($card['hideable'] && in_array($name, $this->hidden, true)) {
                continue;
            }
            $places[$card['place']] .= $this->card($name, (bool)$card['closable']);
        }
        $bar = $places['bar'] . $options;
        $html = ($bar === '' ? '' : "<div class=\"dashboard__bar\">{$bar}</div>") . $places['top'];
        foreach (['main', 'info'] as $place) {
            $html .= $places[$place] === '' ? '' : "<div class=\"dashboard__cards\">{$places[$place]}</div>";
        }
        $html .= $places['bottom'];
        return $html === '' ? '' : "<div class=\"dashboard\">{$html}</div>";
    }

    /** 1 色の画像（SVG）を、文字の色で塗る印にする */
    public static function icon(string $url): string
    {
        $mask = 'mask-image:url(&quot;' . hsc($url) . '&quot;)';
        return "<span class=\"dashboard-icon\" style=\"-webkit-{$mask};{$mask}\" aria-hidden=\"true\"></span>";
    }

    /**
     * 出すカードを選ぶ「表示設定」。今は中身が無くて出ていないカードも、選べるように並べる
     *
     * @param array<string, array> $cards
     */
    private function options(array $cards): string
    {
        $items = '';
        foreach ($cards as $name => $card) {
            if (!$card['hideable']) {
                continue;
            }
            $items .= sprintf(
                '<li><input type="hidden" name="cards[]" value="%1$s"><label><input type="checkbox" name="shown[]" value="%1$s"%2$s>%3$s</label></li>',
                $name,
                in_array($name, $this->hidden, true) ? '' : ' checked',
                hsc($card['title'])
            );
        }
        return $items === '' ? '' : sprintf(
            '<details class="dashboard-options"><summary class="button">%s%s</summary><form method="post" action="%s" data-refetch-ok><ul>%s</ul><button type="submit" class="button primary">%s</button></form></details>',
            '<span class="dashboard-icon dashboard-icon--gear" aria-hidden="true"></span>',
            hsc(lang('dashboard_options')),
            self::SAVE_URL,
            $items,
            hsc(lang('save'))
        );
    }

    /** カードを隠す × */
    private static function closeButton(string $name, string $title): string
    {
        return sprintf(
            '<form class="dashboard-card__close" method="post" action="%s" data-refetch-ok><input type="hidden" name="cards[]" value="%s">'
            . '<button type="submit" aria-label="%3$s" title="%3$s">×</button></form>',
            self::SAVE_URL,
            $name,
            hsc(sprintf(lang('dashboard_hide_card'), $title))
        );
    }

    /** 1 枚の HTML。登録されていない・出してよくない・中身が無いカードは空 */
    private function card(string $name, bool $withClose = false): string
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
        if ($withClose) {
            $link .= self::closeButton($name, $card['title']);
        }
        if ($card['place'] === 'bar') {
            return "<div class=\"dashboard-bar\" data-dashboard-card=\"{$name}\">{$body}</div>";
        }
        $title = $card['title'] === ''
            ? ''
            : sprintf('<div class="sectionHeader"><h2 class="dashboard-card__title">%s%s</h2>%s</div>', $card['icon'] === '' ? '' : self::icon($card['icon']), hsc($card['title']), $link);
        return sprintf(
            '<section class="section dashboard-card" data-dashboard-card="%s">%s<div class="sectionBody">%s</div></section>',
            $name,
            $title,
            $body
        );
    }
}
