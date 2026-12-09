<?php

class TopicPath
{
    private $stopIds;
    private $showTopicsAtHome;
    private $showAtLeastOneTopic;
    private $ignoreIDs;
    private $disabledOn;
    private $disabledUnder;
    private $menuItemOnly;
    private $showUnpublished;
    private $limit;
    private $topicGap;
    private $titleField;
    private $descField;
    private $homeId;
    private $homeTopicTitle;
    private $homeTopicDesc;
    private $order;
    private $theme;
    private $tpl;
    private $jsonld;
    private $crumbs = [];

    public function __construct()
    {
        $this->set('showTopicsAtHome');
        $this->set('showAtLeastOneTopic');
        $this->set('jsonld');
        $this->array_set('ignoreIDs');
        $this->array_set('disabledOn');
        $this->set('disabledUnder');
        $this->set('menuItemOnly');
        $this->set('showUnpublished');
        $this->set('limit');
        $this->set('topicGap');
        $this->array_set('titleField');
        $this->array_set('descField');
        $this->homeId = (int)array_get(event()->params, 'homeId', config('site_start'));
        $this->array_set('stopIds');
        if (array_get(event()->params, 'stopIDs') !== null) {
            logDeprecated('TopicPath &stopIDs', 'TopicPath の &stopIDs は非推奨です。&stopIds に書き換えてください');
            if (array_get(event()->params, 'stopIds') === null) {
                $this->stopIds = explode(',', event()->params['stopIDs']);
            }
        }
        $this->set('order');
        $this->set('homeTopicTitle');
        $this->set('homeTopicDesc');

        // テーマ名は大文字・小文字を区別しない（古い版も区別しなかった）。古い版のテーマ名は今の名前に読み替える。
        // string は古い版のスニペットのプロパティの既定値で、アップデーターはプロパティを残すため、
        // 上げたサイトに残っている。書式は今の simple と同じ
        $legacyThemes = ['li' => 'list', 'string' => 'simple'];
        $theme = strtolower(trim((string)array_get(event()->params, 'theme')));
        $this->theme = $legacyThemes[$theme] ?? $theme;

        // 書式の引数の先頭の @CODE（後ろの : や空白も）を外す。区切りの判定（<li で始まるか）より前に外す
        $this->tpl = [];
        foreach (['Outer', 'HomeTopic', 'CurrentTopic', 'OtherTopic', 'ReferenceTopic', 'Separator'] as $name) {
            $value = array_get(event()->params, "tpl{$name}");
            if ($value !== null) {
                $this->tpl[$name] = preg_replace('/^@CODE[:\s]?/', '', $value);
            }
        }
        if (!isset($this->tpl['Separator']) && isset($this->tpl['OtherTopic'])
            && strpos(trim($this->tpl['OtherTopic']), '<li') === 0) {
            $this->tpl['Separator'] = "\n";
        }
    }

    public function getTopicPath()
    {
        // 引数の既定値は manifest.json の default が渡す。渡っていなければ、manifest.json に結びつかない行から読んでいる
        if (!array_key_exists('theme', (array)event()->params)) {
            evo()->logEvent(
                0,
                3,
                '同梱の TopicPath の既定値が渡っていません。manifest_path の無い行から同梱のファイルを読んでいるか、runSnippet() を通さずに呼んでいます。evo()->runSnippet(\'TopicPath\', $params) で呼んでください。',
                'TopicPath'
            );
            return '';
        }
        $this->disabledOn = $this->getDisableDocs();

        if (!$this->showTopicsAtHome && (int)docid() === $this->homeId) return;
        elseif (in_array(docid(), $this->disabledOn)) return;
        $default = include(__DIR__ . '/config/default.php');
        $theme = $this->theme;
        if (!isset($default[$theme])) {
            evo()->logEvent(0, 2, 'TopicPath: 設定にないテーマ名のため simple で表示しました', 'TopicPath', ['theme' => $theme]);
            $theme = 'simple';
        }
        $tpl = array_merge($default[$theme], $this->tpl);

        $docs = $this->getDocs(docid());
        $topics = $this->setTopics($docs, $tpl);

        if ($this->limit < count($topics)) {
            $topics = $this->trimTopics($topics);
        }

        if (1 < count($topics) || (count($topics) == 1 && $this->showAtLeastOneTopic)) {
            if (strpos((string)$this->order, 'r') === 0) {
                $topics = array_reverse($topics);
            }
            // JSON-LD は、画面で段を省略した（topicGap）ときも全段で出す
            return evo()->parseText(
                $tpl['Outer'],
                ['topics' => implode($tpl['Separator'], $topics)]
            ) . $this->jsonLd($theme);
        }

        return '';
    }

    // 既定値は manifest.json の default が渡す。渡っていない引数は null
    private function set($key)
    {
        $this->$key = array_get(event()->params, $key);
    }

    private function array_set($key)
    {
        $this->$key = explode(',', (string)array_get(event()->params, $key));
    }

    // パン屑の HTML と同じ段を BreadcrumbList にする。段は 2 つ以上要る（Google の構造化データの決まり）
    private function jsonLd($theme)
    {
        if (!$this->jsonld || count($this->crumbs) < 2) {
            return '';
        }
        // microdata テーマは HTML に BreadcrumbList を書くので、JSON-LD も出すとパン屑が二重になる
        if ($theme === 'microdata') {
            evo()->logEvent(0, 2, 'TopicPath: microdata テーマと &jsonld=1 を併用したため、二重にならないよう JSON-LD を出しませんでした', 'TopicPath', ['theme' => $theme]);
            return '';
        }
        $items = [];
        foreach ($this->crumbs as $i => $crumb) {
            $item = ['@type' => 'ListItem', 'position' => $i + 1, 'name' => $crumb['name']];
            if ($crumb['item'] !== '') {
                $item['item'] = $crumb['item'];
            }
            $items[] = $item;
        }
        $data = [
            '@context' => 'https://schema.org',
            '@type' => 'BreadcrumbList',
            '@id' => $this->url(['id' => docid()]) . '#breadcrumb',
            'itemListElement' => $items,
        ];
        // 出力はこのあとページのタグの解析を通るので、JSON の文字列の中にタグの書き始めを残さない
        // （\u005B・\u007B は JSON として読むと [ { と同じ。JSON の構造からはこの並びはできない）
        $json = preg_replace(['/\[(?=[\[!*(+~^])/', '/\{(?=\{)/'], ['\\u005B', '\\u007B'], js_value($data));
        return "\n<script type=\"application/ld+json\">{$json}</script>";
    }

    private function trimTopics($topics)
    {
        $last_topic = array_pop($topics);
        array_splice($topics, $this->limit - 1);
        $topics[] = $this->topicGap;
        $topics[] = $last_topic;

        return $topics;
    }

    private function isEnable($doc)
    {
        if (in_array($doc['id'], $this->ignoreIDs)) $rs = false;
        elseif ($this->menuItemOnly && $doc['hidemenu']) $rs = false;
        elseif (!$doc['published'] && !$this->isUnpublishedVisible()) $rs = false;
        else                                            $rs = true;

        return $rs;
    }

    // 非公開の文書を表示できるのは、閲覧中の文書自体が非公開のとき（view_unpublished 権限での閲覧）に限る。
    // 公開中の文書はページキャッシュされて一般の訪問者にも配信されるため、非公開の親を含めない
    private function isUnpublishedVisible()
    {
        return $this->showUnpublished && !evo()->doc('published');
    }

    private function getDocs($docid)
    {
        $docs = [];
        $c = 0;
        while ((int)$docid !== $this->homeId && $c < 1000) {
            $doc = evo()->getPageInfo($docid, 0, '*');
            // false when the visitor cannot see it (web private) or it does not exist
            if (!$doc) {
                break;
            }
            if ($doc['id'] == docid()) {
                $doc['hidemenu'] = false;
            }
            if ($this->isEnable($doc)) {
                $docs[] = $doc;
            }
            $docid = (int)$doc['parent'];
            if (!$docid) {
                $docid = $this->homeId;
            }
            $c++;
        }
        $home = evo()->getPageInfo($this->homeId, 0, '*');
        if ($home) {
            $docs[] = $home;
        }
        return $docs;
    }

    private function setTopics($docs, $tpl)
    {
        $topics = [];
        $docs = array_reverse($docs);
        $i = 0;
        $total = count($docs);
        foreach ($docs as $doc) {
            $ph = $doc;
            if (in_array($doc['id'], $this->stopIds)) {
                break;
            }
            $url = (string)$this->url($doc);
            $title = $this->title($doc);
            // 階層の位置（トップが 1）。段を省略しても、&order=r でも変わらない
            $ph['position'] = $i + 1;
            $ph['url'] = hsc($url, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401, null, false);
            $ph['href'] = $ph['url'];
            $ph['title'] = hsc($title);
            if ($this->jsonld) {
                // 画面のパン屑と同じ文字にする。題名のタグ（[(site_name)] など）は、画面ではページの解析で展開されるので、ここで展開しておく
                $name = (strpos($title, '[') !== false || strpos($title, '{') !== false)
                    ? evo()->parseDocumentSource($title)
                    : $title;
                $this->crumbs[] = ['name' => $name, 'item' => str_replace('&amp;', '&', $url)];
            }
            $ph['desc'] = hsc($this->desc($doc));

            if ($i === $total - 1 && $doc['id'] == docid()) {
                $topics[$i] = evo()->parseText($tpl['CurrentTopic'], $ph);
            } elseif ($i === 0) {
                $topics[$i] = evo()->parseText($tpl['HomeTopic'], $ph);
            } elseif ($this->isReferenceTopic($doc, $tpl)) {
                $topics[$i] = evo()->parseText($tpl['ReferenceTopic'], $ph);
            } else {
                $topics[$i] = evo()->parseText($tpl['OtherTopic'], $ph);
            }

            $i++;
        }
        return $topics;
    }

    private function url($doc)
    {
        if ((int)$doc['id'] === (int)config('site_start')) {
            return MODX_SITE_URL;
        }
        return evo()->makeUrl($doc['id'], '', '', 'full');
    }
    private function title($doc)
    {
        if ($this->homeTopicTitle !== null && (int)$doc['id'] === $this->homeId) {
            return $this->homeTopicTitle;
        }

        foreach ($this->titleField as $f) {
            if (($doc[trim($f)] ?? '') !== '') {
                $f = trim($f);
                return $doc[$f];
            }
        }

        return $doc['pagetitle'];
    }

    private function desc($doc)
    {
        if ($this->homeTopicDesc !== null && (int)$doc['id'] === $this->homeId) {
            return $this->homeTopicDesc;
        }

        foreach ($this->descField as $f) {
            if (($doc[trim($f)] ?? '') !== '') {
                $f = trim($f);
                return $doc[$f];
            }
        }

        return $doc['pagetitle'];
    }

    private function isReferenceTopic($doc, $tpl)
    {
        return isset($tpl['ReferenceTopic']) && $doc['type'] === "reference";
    }

    private function getDisableDocs()
    {
        $tbl_site_content = evo()->getFullTableName('site_content');

        $parents = array_filter(array_map('intval', explode(',', (string)$this->disabledUnder)));
        if (!$parents) return $this->disabledOn;

        $hidden = [];
        $rs = db()->select('id', $tbl_site_content, sprintf('parent IN (%s)', implode(',', $parents)));
        while ($id = db()->getValue($rs)) {
            $hidden[] = $id;
        }
        return array_merge($this->disabledOn, $hidden);
    }
}
