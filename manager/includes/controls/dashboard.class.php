<?php

/**
 * ダッシュボード（a=2）のカード。カードを登録し、必要なものだけを作って HTML にする。
 * 標準のカードは ManagerDashboardCards::register() が登録する。テンプレートへの差し込みは mergeInto()。
 *
 * カードの項目:
 * - title: 見出し（エスケープ前）
 * - place: 置く場所。同じ場所の中は、登録した順に並べる
 *   - top: いちばん上の全幅
 *   - left・right: 左の広い列・右の列。画面を開いたときに見えてほしいもの
 *   - auto: 左右の列のうち、短いほうの続き（既定）
 *   - bottom: 列の下の全幅 / info: 補足。小さい字の 1 枚の枠に、まとめて並べる
 * - body: 中身の HTML を返す処理。空を返すと、枠ごと出さない
 * - allowed: 今の利用者に出してよいか（既定は true）
 * - link: 見出しの右のリンク ['url' => URL, 'label' => 文言]（エスケープ前。省略可）
 * - hideable: 利用者が「表示する項目」で隠せるか（既定は、title があれば true）
 * - closable: 見出しに、隠すための × を付けるか（既定は false）
 *
 * 資料は assets/docs/dashboard.md
 */
final class ManagerDashboard
{
    /** 利用者が隠したカードの名前（, 区切り）を持つ、個人の設定（user_settings）の名前 */
    public const HIDDEN_SETTING = 'dashboard_hidden';

    private const PLACES = ['top', 'left', 'right', 'auto', 'bottom', 'info'];

    private const NAME = '/\A[a-z][a-z0-9_-]*\z/';

    /** テンプレートの中の [+dashboard+]（まだ置いていない全部）と [+dashboard.<名前>+]（1 枚） */
    private const PLACEHOLDER = '@\[\+dashboard(?:\.([a-z][a-z0-9_-]*))?\+\]@';

    private const SAVE_URL = 'index.php?a=1&amp;f=dashboard';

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
        $card += ['title' => '', 'place' => 'auto', 'allowed' => true, 'link' => null, 'closable' => false];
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
        $heights = ['left' => 0, 'right' => 0];
        $rest = [];
        $cards = array_filter(array_diff_key($this->cards, array_flip($except)), static function (array $card): bool {
            return (bool)$card['allowed'];
        });
        $options = $this->options($cards);
        foreach ($cards as $name => $card) {
            if ($card['hideable'] && in_array($name, $this->hidden, true)) {
                continue;
            }
            $body = $this->card($name, (bool)$card['closable']);
            if ($card['place'] === 'auto') {
                $rest[] = $body;
                continue;
            }
            $places[$card['place']] .= $body;
            if (isset($heights[$card['place']])) {
                $heights[$card['place']] += self::height($body);
            }
        }
        // 左右の下端が近づくよう、短いほうの列へ順に足す
        foreach ($rest as $body) {
            $shorter = $heights['left'] <= $heights['right'] ? 'left' : 'right';
            $places[$shorter] .= $body;
            $heights[$shorter] += self::height($body);
        }
        $zone = static function (string $class, string $content): string {
            return $content === '' ? '' : "<div class=\"{$class}\">{$content}</div>";
        };
        $columns = $zone('dashboard__column', $places['left']) . $zone('dashboard__column', $places['right']);
        return $zone(
            'dashboard',
            $options
            . $places['top']
            . $zone('dashboard__body', $zone('dashboard__columns', $columns) . $zone('dashboard__info', $places['info']))
            . $places['bottom']
        );
    }

    /** カードのおおよその高さ（px）。どちらの列が短いかを比べるためだけに使う */
    private static function height(string $html): int
    {
        if ($html === '') {
            return 0;
        }
        // 切り替えて片方だけを見せる一覧があるので、いちばん長い一覧の行だけを数える
        $rows = array_map(static function (string $list): int {
            return preg_match_all('@<li\b@', $list) * 27 + substr_count($list, 'dashboard-list__share') * 5;
        }, explode('</ul>', $html));
        // 見出し・余白・次のカードとの間
        $height = 70 + max($rows);
        if (strpos($html, 'class="chart-donut"') !== false) {
            $height += 25;
        }
        if (preg_match('@<svg height="(\d+)"@', $html, $match)) {
            $height += $match[1] + 90;
        }
        return $height;
    }

    /**
     * 出すカードを選ぶ「表示する項目」。今は中身が無くて出ていないカードも、選べるように並べる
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
            '<details class="dashboard-options"><summary>%s</summary><form method="post" action="%s"><ul>%s</ul><button type="submit" class="button primary">%s</button></form></details>',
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
            '<form class="dashboard-card__close" method="post" action="%s"><input type="hidden" name="cards[]" value="%s">'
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
        $title = $card['title'] === ''
            ? ''
            : sprintf('<div class="sectionHeader"><h2 class="dashboard-card__title">%s</h2>%s</div>', hsc($card['title']), $link);
        return sprintf(
            '<section class="section dashboard-card%s" data-dashboard-card="%s">%s<div class="sectionBody">%s</div></section>',
            $card['place'] === 'info' ? ' dashboard-card--info' : '',
            $name,
            $title,
            $body
        );
    }
}
