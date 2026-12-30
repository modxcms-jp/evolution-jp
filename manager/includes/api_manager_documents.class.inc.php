<?php

require_once __DIR__ . '/api_documents.class.inc.php';

/**
 * 管理画面のユーザーとしてリソースを返す API（GET /v1/manager/documents・/v1/manager/documents/{id}）。仕様は assets/docs/api.md。
 * 保存されている値を、タグを展開せずに返す。見えるのは、そのユーザーが管理画面で開ける文書だけ。
 * 認証を通った要求（EvoApiToken::authenticate()）から呼ぶ
 */
final class EvoApiManagerDocuments
{
    // 一覧の項目。並びは応答の項目の順
    private const LIST_FIELDS = [
        ...EvoApiDocuments::LIST_FIELDS,
        'link_attributes', 'cacheable', 'richtext', 'donthit', 'content_dispo',
        'published', 'pub_date', 'unpub_date', 'publishedby', 'editedby', 'createdon', 'createdby', 'deleted', 'has_draft',
    ];
    // 表の列でない項目
    private const COMPUTED_FIELDS = ['url', 'has_draft'];

    public static function index(): array
    {
        if (!manager()->can('document.view')) {
            return self::forbidden();
        }
        // 管理画面の一覧と同じく、時刻の来た予約を反映してから読む
        evo()->updatePublishStatus();
        try {
            $params = self::listParams(getv());
        } catch (InvalidArgumentException $e) {
            return EvoApiRouter::error(400, 'invalid_parameter', $e->getMessage());
        }

        $where = [manager()->visibleDocumentsCondition('sc'), 'sc.deleted=0'];
        $values = [];
        if ($params['parent'] !== null) {
            if ($params['depth'] === 1) {
                $where[] = 'sc.parent=?';
                $values[] = $params['parent'];
            } else {
                $ids = EvoApiDocuments::descendantIds($params['parent'], $params['depth']);
                $where[] = $ids ? 'sc.id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')' : '0=1';
                $values = array_merge($values, $ids);
            }
        }
        foreach (['template', 'published'] as $column) {
            if ($params[$column] !== null) {
                $where[] = "sc.{$column}=?";
                $values[] = $params[$column];
            }
        }
        $from = 'FROM [+prefix+]site_content sc WHERE (' . implode(') AND (', $where) . ')';

        $total = (int) db()->run("SELECT COUNT(*) AS n {$from}", $values)[0]['n'];
        $rows = [];
        // 範囲を超えるページは読まない（大きい page で offset の掛け算があふれるのも防ぐ）
        if ($params['page'] <= (int) ceil($total / $params['per_page'])) {
            $columns = 'sc.' . implode(', sc.', array_diff(self::LIST_FIELDS, self::COMPUTED_FIELDS));
            $direction = $params['desc'] ? 'DESC' : 'ASC';
            $offset = ($params['page'] - 1) * $params['per_page'];
            $rows = db()->run(
                "SELECT {$columns} {$from} ORDER BY sc.{$params['sort']} {$direction}, sc.id {$direction}" // security-lint: ignore 列は listParams() が決まった名前に限る
                    . " LIMIT {$params['per_page']} OFFSET {$offset}", // security-lint: ignore 件数は listParams() が整数にする
                $values
            );
        }

        $fields = $params['fields'];
        if (in_array('url', $fields, true)) {
            $rows = EvoApiDocuments::withUrls($rows);
        }
        if (in_array('has_draft', $fields, true)) {
            $rows = self::withDraftFlags($rows);
        }

        $items = [];
        foreach ($rows as $row) {
            $items[] = EvoApiDocuments::present($row, $fields);
        }

        return EvoApiRouter::respond(
            ['items' => $items, 'total' => $total, 'page' => $params['page'], 'per_page' => $params['per_page']]
        );
    }

    public static function show(string $id): array
    {
        if (!manager()->can('document.view')) {
            return self::forbidden();
        }
        evo()->updatePublishStatus();

        $docId = to_intvar($id);
        $denial = manager()->documentEditorDenial($docId);
        if ($denial === 'invalid_id') {
            return self::notFound();
        }
        if ($denial !== '') {
            return self::forbidden();
        }
        $row = db()->table('site_content')->where('id', $docId)->first();
        if (!$row) {
            // 未公開の文書を開けない利用者には、無い ID も、開けない文書と同じ答えにする
            return evo()->hasPermission('view_unpublished') ? self::notFound() : self::forbidden();
        }

        try {
            $fields = EvoApiDocuments::fields(
                getv('fields'),
                array_merge(self::LIST_FIELDS, EvoApiDocuments::SHOW_ONLY_FIELDS)
            );
        } catch (InvalidArgumentException $e) {
            return EvoApiRouter::error(400, 'invalid_parameter', $e->getMessage());
        }

        if (in_array('url', $fields, true)) {
            $row['url'] = evo()->makeUrl($docId, '', '', 'full');
        }
        if (in_array('has_draft', $fields, true)) {
            $row = self::withDraftFlags([$row])[0];
        }
        $row['content'] = (string) $row['content'];
        if (in_array('tvs', $fields, true)) {
            $row['tvs'] = self::tvs($docId, (int) $row['template']);
        }

        return EvoApiRouter::respond(EvoApiDocuments::present($row, $fields));
    }

    /**
     * 一覧の引数。公開の一覧の引数に published（0 か 1）を足したもの
     *
     * @throws InvalidArgumentException 値が読めない
     */
    public static function listParams(array $query): array
    {
        $published = $query['published'] ?? null;
        if ($published !== null && !in_array($published, ['0', '1'], true)) {
            throw new InvalidArgumentException('Invalid value for "published".');
        }
        return EvoApiDocuments::listParams($query, self::LIST_FIELDS) + ['published' => $published];
    }

    private static function withDraftFlags(array $rows): array
    {
        $drafts = array_flip(
            db()->table('site_drafts')->whereIn('docid', array_column($rows, 'id'))->column('docid')
        );
        foreach ($rows as $i => $row) {
            $rows[$i]['has_draft'] = isset($drafts[$row['id']]);
        }
        return $rows;
    }

    /**
     * テンプレートに割り当てた TV のうち、この利用者が変えられるものの、保存されている値。
     * 値を保存していない（既定値のままの）TV は null
     *
     * @return object TV の名前 => 値（複数選べる種類は配列）
     */
    private static function tvs(int $docId, int $template): object
    {
        evo()->loadExtension('DocAPI');
        $stored = array_column(
            db()->table('site_tmplvar_contentvalues')->where('contentid', $docId)->get(['tmplvarid', 'value']),
            'value',
            'tmplvarid'
        );
        $values = [];
        foreach (evo()->doc->templateTmplvars($template) as $tv) {
            $value = (string) ($stored[$tv['id']] ?? '');
            if ($value === '') {
                $values[$tv['name']] = null;
            } elseif (in_array($tv['type'], EvoApiDocuments::MULTIPLE_TV_TYPES, true)) {
                $values[$tv['name']] = explode('||', $value);
            } else {
                $values[$tv['name']] = $value;
            }
        }
        return (object) $values;
    }

    private static function forbidden(): array
    {
        return EvoApiRouter::error(403, 'forbidden', 'You do not have permission to read this.');
    }

    private static function notFound(): array
    {
        return EvoApiRouter::error(404, 'document_not_found', 'No document has this ID.');
    }
}
