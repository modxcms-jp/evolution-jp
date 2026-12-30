<?php

require_once __DIR__ . '/api_documents.class.inc.php';

/**
 * 管理画面のユーザーとしてリソースを扱う API（/v1/manager/documents 以下）。仕様は assets/docs/api.md。
 * 読むルートは、保存されている値をタグを展開せずに返す。見えるのは、そのユーザーが管理画面で開ける文書だけ。
 * 状態を変えるルート（公開・非公開・ゴミ箱・復元）は、管理画面の操作（a=61・62・6・63）と同じ権限と範囲を確かめて、DocAPI を呼ぶ。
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
    // trashCheck()・restoreCheck() の code と、応答の code
    private const CHECK_ERRORS = [
        'not_found' => 'document_not_found',
        'already_deleted' => 'document_deleted',
        'protected' => 'protected_page',
        'linked' => 'linked_document',
        'not_deleted' => 'document_not_deleted',
    ];

    public static function index(): array
    {
        if (!manager()->can('document.view')) {
            return self::forbidden();
        }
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

        return self::document($row, $fields);
    }

    public static function publish(string $id): array
    {
        if (!manager()->can('document.publish')) {
            return self::forbidden();
        }
        $docId = to_intvar($id);
        if (!$docId) {
            return self::notFound();
        }
        if (!manager()->isDocumentInScope($docId) || !manager()->canPublishDocument($docId)) {
            return self::forbidden();
        }
        $row = self::row($docId);
        if (!$row) {
            return self::notFound();
        }
        if ($row['deleted']) {
            return self::deleted($docId);
        }

        if (!$row['published']) {
            self::keepingUserSettings(static function () use ($docId): void {
                evo()->doc->publish([$docId]);
            });
        }
        self::writeLog(61, $row);
        return self::written($docId);
    }

    public static function unpublish(string $id): array
    {
        if (!manager()->can('document.publish')) {
            return self::forbidden();
        }
        $docId = to_intvar($id);
        if (!$docId) {
            return self::notFound();
        }
        if (!manager()->isDocumentInScope($docId)) {
            return self::forbidden();
        }
        $row = self::row($docId);
        if (!$row) {
            return self::notFound();
        }
        if ($row['deleted']) {
            return self::deleted($docId);
        }
        evo()->loadExtension('DocAPI');
        $reason = evo()->doc->unpublishCheck($docId);
        if ($reason !== '') {
            return EvoApiRouter::error(409, 'protected_page', $reason);
        }

        if ($row['published']) {
            self::keepingUserSettings(static function () use ($docId): void {
                evo()->doc->unpublish([$docId]);
            });
        }
        self::writeLog(62, $row);
        return self::written($docId);
    }

    public static function trash(string $id): array
    {
        if (!manager()->can('document.delete')) {
            return self::forbidden();
        }
        $docId = to_intvar($id);
        if (!$docId) {
            return self::notFound();
        }
        if (!manager()->isDocumentInScope($docId)) {
            return self::forbidden();
        }
        $row = self::row($docId);
        if (!$row) {
            return self::notFound();
        }
        evo()->loadExtension('DocAPI');
        $check = evo()->doc->trashCheck($docId);
        if ($check['code'] !== '') {
            return EvoApiRouter::error(409, self::CHECK_ERRORS[$check['code']], $check['warning']);
        }
        if (manager()->movedDocumentsDenial($check) !== '') {
            return self::forbidden();
        }
        // 子の有無は、子孫がすべて操作できる範囲の中のときだけ答える
        $withChildren = getv('with_children', '0');
        if (!in_array($withChildren, ['0', '1'], true)) {
            return EvoApiRouter::error(400, 'invalid_parameter', 'Invalid value for "with_children".');
        }
        if ($check['children'] && $withChildren !== '1') {
            return EvoApiRouter::error(
                409,
                'has_children',
                'The document has child documents. Add with_children=1 to move them to the trash too.'
            );
        }

        $warning = evo()->doc->trash($docId, $check['children']);
        if ($warning !== '') {
            return EvoApiRouter::error(422, 'rejected', $warning);
        }
        self::clearCache();
        self::writeLog(6, $row);
        return EvoApiRouter::respond(['id' => $docId, 'trashed' => array_merge([$docId], $check['children'])]);
    }

    public static function restore(string $id): array
    {
        if (!manager()->can('document.delete')) {
            return self::forbidden();
        }
        $docId = to_intvar($id);
        if (!$docId) {
            return self::notFound();
        }
        if (!manager()->isDocumentInScope($docId)) {
            return self::forbidden();
        }
        $row = self::row($docId);
        if (!$row) {
            return self::notFound();
        }
        evo()->loadExtension('DocAPI');
        $check = evo()->doc->restoreCheck($docId);
        if ($check['code'] !== '') {
            return EvoApiRouter::error(409, self::CHECK_ERRORS[$check['code']], $check['warning']);
        }
        if (manager()->movedDocumentsDenial($check) !== '') {
            return self::forbidden();
        }

        $warning = evo()->doc->restore($docId, $check['children'], $check['ancestors']);
        if ($warning !== '') {
            return EvoApiRouter::error(422, 'rejected', $warning);
        }
        self::clearCache();
        self::writeLog(63, $row);
        return EvoApiRouter::respond([
            'id' => $docId,
            'restored' => array_merge([$docId], $check['ancestors'], $check['children']),
        ]);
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

    // 1 件の行を応答にする。開けるかは呼ぶ側が確かめる
    private static function document(array $row, array $fields): array
    {
        if (in_array('url', $fields, true)) {
            $row = EvoApiDocuments::withUrls([$row])[0];
        }
        if (in_array('has_draft', $fields, true)) {
            $row = self::withDraftFlags([$row])[0];
        }
        $row['content'] = (string) $row['content'];
        if (in_array('tvs', $fields, true)) {
            $row['tvs'] = self::tvs((int) $row['id'], (int) $row['template']);
        }

        return EvoApiRouter::respond(EvoApiDocuments::present($row, $fields));
    }

    // 書き込んだあとの応答。そのユーザーが開けない文書（view_document が無いときや、非公開のままのほかの人の文書）は ID だけを返す
    private static function written(int $docId): array
    {
        if (manager()->documentEditorDenial($docId) !== '') {
            return EvoApiRouter::respond(['id' => $docId]);
        }
        return self::document(
            self::row($docId),
            array_merge(self::LIST_FIELDS, EvoApiDocuments::SHOW_ONLY_FIELDS)
        );
    }

    private static function row(int $docId): ?array
    {
        return db()->table('site_content')->where('id', $docId)->first() ?: null;
    }

    // DocAPI の publish()・unpublish() はキャッシュを消し、そのとき設定がサイトの値で上書きされる。
    // このあとの権限の確かめがユーザーの設定（許可するリソースなど）を見るように、戻す
    private static function keepingUserSettings(callable $change): void
    {
        $config = evo()->config;
        evo()->loadExtension('DocAPI');
        $change();
        evo()->config = $config;
    }

    private static function clearCache(): void
    {
        if (!evo()->clearCache()) {
            throw new RuntimeException('Failed to clear the cache.');
        }
    }

    // 管理操作ログ。番号は管理画面の同じ操作のもの
    private static function writeLog(int $action, array $row): void
    {
        require_once MODX_CORE_PATH . 'log.class.inc.php';
        require_once MODX_CORE_PATH . 'actionlist.inc.php';
        (new logHandler())->initAndWriteLog(
            getAction($action) . ' (API)',
            '',
            '',
            $action,
            (string) $row['id'],
            $row['pagetitle']
        );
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
        return EvoApiRouter::error(403, 'forbidden', 'You do not have permission for this request.');
    }

    private static function deleted(int $docId): array
    {
        return EvoApiRouter::error(409, 'document_deleted', sprintf('ID: %d %s', $docId, lang('already_deleted')));
    }

    private static function notFound(): array
    {
        return EvoApiRouter::error(404, 'document_not_found', 'No document has this ID.');
    }
}
