<?php

require_once __DIR__ . '/../resource_search_query.class.inc.php';

/**
 * 管理画面の検索。リクエストの条件で、今の利用者が見てよいリソースを探す。
 * 条件の読み取りと SQL の条件は ResourceSearchQuery、入力欄の HTML は ResourceSearchForm が持つ。
 *
 * - fromRequest(): URL のクエリ（q・also_content と、FILTERS の絞り込み）から作る
 * - total()・rows(): 件数と、1 ページ分の行
 * - snippet()・excerpt()・highlight(): 結果に添える抜粋と、探した語を太字にした HTML
 */
final class ResourceSearch
{
    /** 絞り込みの名前 */
    public const FILTERS = ['status', 'parent', 'template', 'edited_from', 'edited_to'];

    /** 抜粋の長さ（文字） */
    private const SNIPPET_LENGTH = 140;

    /** @var array<string, string> 空でない条件。画面の URL のクエリと同じ名前 */
    private $params;
    /** @var ResourceSearchQuery */
    private $query;
    /** @var string[]|null */
    private $where = null;
    /** @var string ID・URL から引けなかった理由（言語のキー） */
    private $error = '';

    /** @param array<string, string> $params q・also_content・FILTERS */
    public function __construct(array $params)
    {
        $this->params = array_filter($params, 'strlen');
        $filters = array_intersect_key($this->params, array_flip(self::FILTERS));
        $this->query = new ResourceSearchQuery($this->param('q'), $this->param('also_content') !== '', $filters);
    }

    public static function fromRequest(): self
    {
        // 不正な UTF-8 は取り除く
        $text = static function (string $name): string {
            return trim(mb_scrub(get_strvar($name)));
        };
        $date = static function (string $name) use ($text): string {
            return ResourceSearchQuery::isDate($text($name)) ? $text($name) : '';
        };
        return new self([
            'q' => $text('q'),
            'also_content' => get_boolvar('also_content') ? '1' : '',
            'status' => get_choicevar('status', ResourceSearchQuery::STATUSES, ''),
            // 0 は「親がトップ」「テンプレートなし」として使う。未指定・範囲外は null
            'parent' => (string) get_uintvar('parent'),
            'template' => (string) get_uintvar('template'),
            'edited_from' => $date('edited_from'),
            'edited_to' => $date('edited_to'),
        ]);
    }

    /** 空でない条件。同じ条件の検索へのリンクに使う */
    public function params(): array
    {
        return $this->params;
    }

    public function param(string $name): string
    {
        return $this->params[$name] ?? '';
    }

    /** @return string[] 読み取った条件の文言（エスケープ前） */
    public function describe(): array
    {
        return $this->query->describe();
    }

    /** ID・URL から引けなかったときの案内の HTML。引けたときは空文字 */
    public function errorHtml(): string
    {
        $this->where();
        return $this->error === '' ? '' : sprintf(hsc(lang($this->error)), '<code>' . hsc($this->query->target()) . '</code>');
    }

    public function total(): int
    {
        return (int) db()->getValue(db()->select('COUNT(id)', '[+prefix+]site_content', implode(' AND ', $this->where())));
    }

    /**
     * 数字だけで探したとき（ID で出す）に、その数字を文字として含むものを探し直す条件と件数。無ければ null
     *
     * @return array{number: string, count: int, params: array<string, string>}|null
     */
    public function asText(): ?array
    {
        $number = $this->query->bareNumber();
        if ($number === '') {
            return null;
        }
        $search = new self(['q' => '"' . $number . '"', 'also_content' => $this->param('also_content')]);
        $count = $search->total();
        return $count ? ['number' => $number, 'count' => $count, 'params' => $search->params()] : null;
    }

    /**
     * @param string $orderby ORDER BY の式。リクエストの値を渡さない。空なら、題名に語を含むものを先に、題名の順
     * @param int $limit 0 ならすべて
     * @return array[] site_content の行。content_head は本文の先頭（抜粋に使う）
     */
    public function rows(string $orderby = '', int $limit = 0, int $offset = 0): array
    {
        if ($orderby === '') {
            $titleMatch = $this->query->titleMatch();
            $orderby = ($titleMatch === '' ? '' : "({$titleMatch}) DESC, ") . 'pagetitle ASC, id ASC';
        }
        return db()->makeArray(db()->select(
            'id, contentType, pagetitle, longtitle, description, SUBSTRING(content, 1, 5000) AS content_head, deleted, published, pub_date, isfolder, type, privateweb, privatemgr',
            '[+prefix+]site_content',
            implode(' AND ', $this->where()),
            $orderby,
            $limit > 0 ? sprintf('%d, %d', $offset, $limit) : ''
        ));
    }

    /** 結果を押したときに開く画面。編集の権限が無ければ、リソースの情報の画面 */
    public static function screenUrl(array $row): string
    {
        return sprintf('index.php?a=%d&id=%d', manager()->can('document.edit') ? 27 : 3, $row['id']);
    }

    /** 公開していない・削除済みを文字の色で示す class（削除済みを優先）。どちらでもなければ空文字 */
    public static function stateClass(array $row): string
    {
        if ($row['deleted'] == 1) {
            return 'deletedNode';
        }
        return $row['published'] == 0 ? 'unpublishedNode' : '';
    }

    /** 抜粋（エスケープ前）。説明があれば説明、無ければ本文から、探した語の前後を切り出す */
    public function snippet(array $row): string
    {
        $description = trim((string) $row['description']);
        if ($description !== '') {
            $limit = (int) (self::SNIPPET_LENGTH * 1.5);
            return mb_strlen($description) > $limit ? mb_substr($description, 0, $limit) . '…' : $description;
        }
        $text = self::plainText((string) $row['content_head']);
        // 語の 40 文字前から切り出す。本文の終わりに近いときは、終わりで止めて前に広げる
        $start = max(0, min((int) $this->findTerm($text) - 40, mb_strlen($text) - self::SNIPPET_LENGTH));
        return self::cut($text, $start, self::SNIPPET_LENGTH);
    }

    /**
     * 狭い所に 1 行で添える、探した語の前後（エスケープ前）。タイトル・説明・本文の順に探し、どれにも無ければ空文字
     */
    public function excerpt(array $row): string
    {
        foreach (['longtitle', 'description', 'content_head'] as $name) {
            $text = self::plainText((string) $row[$name]);
            $at = $this->findTerm($text);
            if ($at !== null && $text !== $row['pagetitle']) {
                return self::cut($text, max(0, $at - 8), 80);
            }
        }
        return '';
    }

    /** 探した語を <b> で包んだ HTML */
    public function highlight(string $text): string
    {
        $terms = $this->query->terms();
        if (!$terms) {
            return hsc($text);
        }
        $pattern = '/(' . implode('|', array_map(static function (string $term): string {
            return preg_quote($term, '/');
        }, $terms)) . ')/iu';
        $pieces = preg_split($pattern, $text, -1, PREG_SPLIT_DELIM_CAPTURE);
        if ($pieces === false) {
            return hsc($text);
        }
        // 語で分けてからエスケープする。エスケープした後に当てると、&amp; などの中に当たって壊す
        $html = '';
        foreach ($pieces as $i => $piece) {
            $html .= $i % 2 === 1 ? '<b>' . hsc($piece) . '</b>' : hsc($piece);
        }
        return $html;
    }

    /** 探した語のどれかが最初に出てくる位置。長い語から探す */
    private function findTerm(string $text): ?int
    {
        foreach ($this->query->terms() as $term) {
            $at = mb_stripos($text, $term);
            if ($at !== false) {
                return $at;
            }
        }
        return null;
    }

    private static function cut(string $text, int $start, int $length): string
    {
        return ($start > 0 ? '…' : '') . mb_substr($text, $start, $length) . ($start + $length < mb_strlen($text) ? '…' : '');
    }

    /** 本文から、HTML と MODX のタグを外す */
    private static function plainText(string $content): string
    {
        // 正規表現が失敗したら（バックトラックの上限など）、抜粋なしにする
        $text = preg_replace('/\[\[.*?\]\]|\[\*.*?\*\]|\[\+.*?\+\]|\[~.*?~\]|\[\(.*?\)\]|\{\{.*?\}\}|\[!.*?!\]/su', ' ', mb_scrub($content)) ?? '';
        $text = strip_tags(preg_replace('/<(script|style)\b.*?<\/\1>/si', ' ', $text) ?? '');
        return trim(preg_replace('/\s+/u', ' ', html_entity_decode($text, ENT_QUOTES, 'UTF-8')) ?? '');
    }

    /**
     * SQL の条件。文書グループと許可するリソースの範囲で、必ず絞る。
     * 開けない文書の題名や、本文に語を含むことを明かさないよう、表示だけの設定（tree_show_protected）は見ない
     *
     * @return string[]
     */
    private function where(): array
    {
        if ($this->where === null) {
            ['where' => $where, 'error' => $this->error] = $this->query->toWhere();
            $where[] = manager()->documentScopeCondition('');
            $this->where = array_filter($where, 'strlen');
        }
        return $this->where;
    }
}
