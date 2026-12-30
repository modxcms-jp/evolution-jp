<?php

/**
 * 公開中のリソースを返す API（GET /v1/documents・/v1/documents/{id}）。仕様は assets/docs/api.md。
 * 返すのは visible() の条件を満たす文書だけで、一覧・件数・1 件のすべてがこれを通る
 */
final class EvoApiDocuments
{
    // 一覧の項目。並びは応答の項目の順
    public const LIST_FIELDS = [
        'id', 'type', 'contentType', 'pagetitle', 'longtitle', 'menutitle', 'description', 'introtext', 'alias', 'url',
        'parent', 'template', 'menuindex', 'isfolder', 'hidemenu', 'searchable', 'publishedon', 'editedon',
    ];
    public const SHOW_ONLY_FIELDS = ['content', 'tvs'];
    // タグを書ける短い項目
    private const SHORT_FIELDS = ['pagetitle', 'longtitle', 'menutitle', 'description', 'introtext', 'alias'];
    // 型の表は、管理画面のユーザー向け（EvoApiManagerDocuments）の項目も持つ
    private const INT_FIELDS = [
        'id', 'parent', 'template', 'menuindex', 'content_dispo', 'publishedby', 'editedby', 'createdby',
    ];
    private const BOOL_FIELDS = [
        'isfolder', 'hidemenu', 'searchable', 'published', 'cacheable', 'richtext', 'donthit', 'deleted', 'has_draft',
    ];
    private const DATE_FIELDS = ['publishedon', 'editedon', 'pub_date', 'unpub_date', 'createdon'];
    // 値を「||」でつないで持つ、複数選べる TV の種類
    public const MULTIPLE_TV_TYPES = ['checkbox', 'listbox-multiple'];
    private const SORTS = ['id', 'pagetitle', 'menuindex', 'publishedon', 'editedon'];
    private const MAX_DEPTH = 10;
    private const MAX_PER_PAGE = 100;
    private const CORS_HEADERS = ['Access-Control-Allow-Origin' => '*'];
    private const CACHE_HEADERS = ['Cache-Control' => 'public, max-age=60'];

    public static function index(): array
    {
        evo()->preparePublicRead();
        try {
            $params = self::listParams(getv());
        } catch (InvalidArgumentException $e) {
            return self::error(400, 'invalid_parameter', $e->getMessage());
        }

        $query = self::visible();
        if ($params['parent'] !== null) {
            if ($params['depth'] === 1) {
                $query->where('parent', $params['parent']);
            } else {
                $query->whereIn('id', self::descendantIds($params['parent'], $params['depth']));
            }
        }
        if ($params['template'] !== null) {
            $query->where('template', $params['template']);
        }

        $total = $query->count();
        $rows = [];
        // 範囲を超えるページは読まない（大きい page で offset の掛け算があふれるのも防ぐ）
        if ($params['page'] <= (int) ceil($total / $params['per_page'])) {
            $direction = $params['desc'] ? 'desc' : 'asc';
            $rows = $query
                ->orderBy($params['sort'], $direction)
                ->orderBy('id', $direction)
                ->limit($params['per_page'])
                ->offset(($params['page'] - 1) * $params['per_page'])
                ->get(array_values(array_diff(self::LIST_FIELDS, ['url'])));
        }

        $fields = $params['fields'];
        if (in_array('url', $fields, true)) {
            $rows = self::withUrls($rows);
        }

        $items = [];
        $cacheable = true;
        foreach ($rows as $row) {
            if (self::shortFieldsToRender($row, $fields)) {
                $document = evo()->getDocumentObject('id', (int) $row['id']);
                if (!$document) {
                    continue;
                }
                $cacheable = self::renderShortFields($row, $document, $fields) && $cacheable;
            }
            $items[] = self::present($row, $fields);
        }

        return self::ok(
            ['items' => $items, 'total' => $total, 'page' => $params['page'], 'per_page' => $params['per_page']],
            $cacheable
        );
    }

    public static function show(string $id): array
    {
        evo()->preparePublicRead();
        try {
            $fields = self::fields(getv('fields'), array_merge(self::LIST_FIELDS, self::SHOW_ONLY_FIELDS));
        } catch (InvalidArgumentException $e) {
            return self::error(400, 'invalid_parameter', $e->getMessage());
        }

        $docId = to_intvar($id);
        $document = $docId && self::visible()->where('id', $docId)->exists()
            ? evo()->getDocumentObject('id', $docId)
            : false;
        if (!$document) {
            return self::error(404, 'document_not_found', 'No public document has this ID.');
        }

        $row = $document;
        $cacheable = (int) $document['cacheable'] === 1;
        if (in_array('url', $fields, true)) {
            $row['url'] = evo()->makeUrl($docId, '', '', 'full');
        }
        $cacheable = self::renderShortFields($row, $document, $fields) && $cacheable;
        if (in_array('content', $fields, true)) {
            if ($document['type'] === 'reference') {
                $row['content'] = null;
            } else {
                [$row['content'], $contentCacheable] = evo()->renderDocumentField($document, 'content');
                $cacheable = $contentCacheable && $cacheable;
            }
        }

        if (in_array('tvs', $fields, true)) {
            [$row['tvs'], $tvsCacheable] = self::tvs($document);
            $cacheable = $tvsCacheable && $cacheable;
        }

        return self::ok(self::present($row, $fields), $cacheable);
    }

    /**
     * 行（id・alias・isfolder・parent を持つ）に url を足す
     */
    public static function withUrls(array $rows): array
    {
        // 読んだ行で別名の一覧を埋めてから URL を作る（makeUrl() が同じ親の文書すべてを読まないように）
        foreach ($rows as $row) {
            evo()->addAliasListing($row);
        }
        foreach ($rows as $i => $row) {
            $rows[$i]['url'] = evo()->makeUrl($row['id'], '', '', 'full');
        }
        return $rows;
    }

    /**
     * 一覧の引数を読んで確かめる。知らない名前の引数は無視する
     *
     * @param string[] $allowedFields fields に指定できる項目
     * @return array parent・depth・template・sort・desc・page・per_page・fields
     * @throws InvalidArgumentException 値が読めない
     */
    public static function listParams(array $query, array $allowedFields = self::LIST_FIELDS): array
    {
        $parent = self::uintParam($query, 'parent');
        if (isset($query['depth']) && $parent === null) {
            throw self::invalid('depth');
        }

        $sort = $query['sort'] ?? '-publishedon';
        $desc = is_string($sort) && strpos($sort, '-') === 0;
        $column = $desc ? substr($sort, 1) : $sort;
        if (!in_array($column, self::SORTS, true)) {
            throw self::invalid('sort');
        }

        return [
            'parent' => $parent,
            'depth' => self::positiveInt($query, 'depth', 1, self::MAX_DEPTH),
            'template' => self::uintParam($query, 'template'),
            'sort' => $column,
            'desc' => $desc,
            'page' => self::positiveInt($query, 'page', 1, PHP_INT_MAX),
            'per_page' => self::positiveInt($query, 'per_page', 20, self::MAX_PER_PAGE),
            'fields' => self::fields($query['fields'] ?? null, $allowedFields),
        ];
    }

    /**
     * 展開が要る値か。タグの記号、@ で始まるバインディング、<@ の条件分岐を含む
     */
    public static function needsRendering(string $value): bool
    {
        return strpos($value, '[') !== false
            || strpos($value, '{') !== false
            || strpos($value, '@') === 0
            || strpos($value, '<@') !== false
            || strpos($value, '<!--@') !== false;
    }

    /**
     * 行から、指定の項目だけを JSON の型にして返す。url と展開した値は、先に行に入れておく
     */
    public static function present(array $row, array $fields): array
    {
        $item = [];
        foreach ($fields as $field) {
            $value = $row[$field] ?? null;
            if (in_array($field, self::INT_FIELDS, true)) {
                $item[$field] = (int) $value;
            } elseif (in_array($field, self::BOOL_FIELDS, true)) {
                $item[$field] = (bool) (int) $value;
            } elseif (in_array($field, self::DATE_FIELDS, true)) {
                $item[$field] = (int) $value ? date(DATE_ATOM, (int) $value) : null;
            } elseif ($field === 'url') {
                $item[$field] = is_string($value) && $value !== '' ? $value : null;
            } elseif ($field === 'content' || $field === 'tvs') {
                $item[$field] = $value;
            } else {
                $item[$field] = (string) $value;
            }
        }
        return $item;
    }

    // 読めるかの条件（ログインしていない人が公開側のページを開けること）は、ここだけに書く
    private static function visible(): EvoQuery
    {
        return db()->table('site_content')
            ->where('published', 1)
            ->where('deleted', 0)
            ->where('privateweb', 0);
    }

    // $parentId の下の $depth 段までの文書の ID。getChildIds() は「パス/別名」がキーで、別名が重なる文書が落ちる。
    // 親の公開の状態は見ない（返すかは呼ぶ側の条件で決める）
    public static function descendantIds(int $parentId, int $depth): array
    {
        $found = [];
        $level = [$parentId];
        while ($depth-- > 0 && $level) {
            $next = [];
            foreach (db()->table('site_content')->whereIn('parent', $level)->column('id') as $id) {
                // 親子が循環していても、同じ文書は 1 度だけたどる
                if (!isset($found[$id])) {
                    $found[$id] = true;
                    $next[] = (int) $id;
                }
            }
            $level = $next;
        }
        return array_keys($found);
    }

    /**
     * 設定（api_public_tvs）で選んだ TV の値。ページと同じ展開をし、出力ウィジェットは通さない
     *
     * @return array [TV の名前 => 値（複数選べる種類は配列）のオブジェクト, キャッシュしてよいか]
     */
    private static function tvs(array $documentObject): array
    {
        $publicIds = explode(',', (string) evo()->config('api_public_tvs'));
        $values = [];
        $cacheable = true;
        foreach ($documentObject as $name => $tv) {
            if (!is_array($tv) || !isset($tv['tvid']) || !in_array((string) $tv['tvid'], $publicIds, true)) {
                continue;
            }
            // 名前に「:」や「|」があってもタグとして読めるように、決まった名前の項目に置いて展開する
            $documentObject['api_tv'] = ['display' => '', 'sep' => '||'] + $tv;
            [$value, $valueCacheable] = evo()->renderDocumentField($documentObject, 'api_tv');
            $cacheable = $valueCacheable && $cacheable;
            if (in_array($tv['type'], self::MULTIPLE_TV_TYPES, true)) {
                $value = $value === '' ? [] : explode('||', $value);
            }
            $values[$name] = $value;
        }
        return [(object) $values, $cacheable];
    }

    /**
     * fields の引数を読む。返す並びは $allowed の順
     *
     * @throws InvalidArgumentException 値が読めない
     */
    public static function fields($value, array $allowed): array
    {
        if ($value === null) {
            return $allowed;
        }
        $names = is_string($value) ? explode(',', $value) : [];
        if (!$names || array_diff($names, $allowed)) {
            throw self::invalid('fields');
        }
        return array_values(array_intersect($allowed, $names));
    }

    // 0 以上の整数の引数。無ければ null
    private static function uintParam(array $query, string $name): ?int
    {
        if (!isset($query[$name])) {
            return null;
        }
        $value = to_uintvar($query[$name]);
        if ($value === null) {
            throw self::invalid($name);
        }
        return $value;
    }

    private static function positiveInt(array $query, string $name, ?int $default, int $max): ?int
    {
        if (!isset($query[$name])) {
            return $default;
        }
        $value = to_intvar($query[$name]);
        if (!$value || $value > $max) {
            throw self::invalid($name);
        }
        return $value;
    }

    private static function invalid(string $name): InvalidArgumentException
    {
        return new InvalidArgumentException("Invalid value for \"{$name}\".");
    }

    private static function shortFieldsToRender(array $row, array $fields): array
    {
        return array_values(array_filter(
            array_intersect(self::SHORT_FIELDS, $fields),
            static function (string $field) use ($row): bool {
                return self::needsRendering((string) $row[$field]);
            }
        ));
    }

    /**
     * 展開が要る短い項目を、展開した値に置き換える
     *
     * @return bool どの値もキャッシュしてよいか
     */
    private static function renderShortFields(array &$row, array $document, array $fields): bool
    {
        $cacheable = true;
        foreach (self::shortFieldsToRender($row, $fields) as $field) {
            [$row[$field], $fieldCacheable] = evo()->renderDocumentField($document, $field);
            $cacheable = $fieldCacheable && $cacheable;
        }
        return $cacheable;
    }

    private static function ok(array $body, bool $cacheable): array
    {
        return EvoApiRouter::respond($body, 200, self::CORS_HEADERS + ($cacheable ? self::CACHE_HEADERS : []));
    }

    private static function error(int $status, string $code, string $message): array
    {
        return EvoApiRouter::error($status, $code, $message, self::CORS_HEADERS);
    }
}
