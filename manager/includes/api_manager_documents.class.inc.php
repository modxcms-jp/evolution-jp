<?php

require_once __DIR__ . '/api_documents.class.inc.php';

/**
 * 管理画面のユーザーとしてリソースを扱う API（/v1/manager/documents 以下）。仕様は assets/docs/api.md。
 * 読むルートは、保存されている値をタグを展開せずに返す。見えるのは、そのユーザーが管理画面で開ける文書だけ。
 * 状態を変えるルート（公開・非公開・ゴミ箱・復元）は、管理画面の操作（a=61・62・6・63）と同じ権限と範囲を確かめて、DocAPI を呼ぶ。
 * 作成・更新は、入力と権限を確かめて、編集画面の保存（a=5）と同じ EvoDocumentSave を呼ぶ。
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
    // 作成・更新で書ける項目と、JSON の型
    private const WRITE_FIELDS = [
        'pagetitle' => 'string', 'longtitle' => 'string', 'menutitle' => 'string', 'description' => 'string',
        'introtext' => 'string', 'alias' => 'string', 'link_attributes' => 'string', 'contentType' => 'string',
        'content' => 'string', 'type' => 'type', 'parent' => 'uint', 'template' => 'uint', 'menuindex' => 'uint',
        'published' => 'bool', 'isfolder' => 'bool', 'hidemenu' => 'bool', 'searchable' => 'bool', 'cacheable' => 'bool',
        'richtext' => 'bool', 'donthit' => 'bool', 'content_dispo' => 'flag', 'pub_date' => 'date',
        'unpub_date' => 'date', 'tvs' => 'tvs',
    ];
    // 変えるのに公開の権限が要る項目
    private const PUBLISH_FIELDS = ['published', 'pub_date', 'unpub_date'];
    // int の列に入る最大の値
    private const INT_MAX = 2147483647;
    // FIELD_LENGTH_LIMITS に無い列の上限（create_tables.sql の定義）。文字数か、バイト数
    private const CONTENT_TYPE_MAX_CHARS = 50;
    private const TEXT_MAX_BYTES = 65535;
    private const MEDIUMTEXT_MAX_BYTES = 16777215;
    // EvoDocumentSave の code と、応答のステータス・code。ここに無いものは 500
    private const SAVE_ERRORS = [
        'forbidden' => [403, 'forbidden'],
        'access_denied' => [403, 'forbidden'],
        'parent_denied' => [403, 'forbidden'],
        'document_groups' => [403, 'forbidden'],
        'document_not_found' => [404, 'document_not_found'],
        'current_not_found' => [404, 'document_not_found'],
        'invalid_date' => [400, 'invalid_parameter'],
        'invalid_parent' => [422, 'invalid_parent'],
        'too_long' => [422, 'too_long'],
        'duplicate_alias' => [409, 'duplicate_alias'],
        'protected_page' => [409, 'protected_page'],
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

    public static function create(): array
    {
        if (!manager()->can('document.create')) {
            return self::forbidden();
        }
        $request = self::request(file_get_contents('php://input'));
        if (isset($request['status'])) {
            return $request;
        }
        ['fields' => $fields, 'tvs' => $tvs] = $request;
        $parent = (int) ($fields['parent'] ?? 0);
        if (!manager()->canCreateDocumentUnder($parent)) {
            return self::forbidden();
        }

        evo()->loadExtension('DocAPI');
        // 省いた項目は新規作成の画面の初めの値。公開は非公開にし、エイリアスは保存の処理に決めさせる
        $form = $fields
            + ['id' => '0', 'published' => '0', 'alias' => '']
            + evo()->doc->newDocumentDefaults($parent, $fields['type'] ?? 'document');
        $error = self::templateError($fields)
            ?: self::addTmplvars($form, (int) $form['template'], $tvs, [])
            ?: self::valueError($fields, $tvs)
            ?: self::publishConflict($fields, $form);
        if ($error) {
            return $error;
        }

        $groupIds = manager()->currentDocumentGroupIds($parent);
        $result = self::save('0', $form, static function (array $form) use ($groupIds): array {
            return EvoDocumentSave::create($form, $groupIds);
        });
        if ($result['reason']) {
            return self::saveError($result);
        }
        self::writeLog(5, self::row($result['id']));
        return ['status' => 201] + self::written($result['id']);
    }

    public static function update(string $id): array
    {
        if (!manager()->can('document.rename')) {
            return self::forbidden();
        }
        $docId = to_intvar($id);
        if (!$docId) {
            return self::notFound();
        }
        if (manager()->documentEditorDenial($docId) !== '' || !manager()->canChangeDocumentContent($docId)) {
            return self::forbidden();
        }
        $row = self::row($docId);
        if (!$row) {
            return evo()->hasPermission('view_unpublished') ? self::notFound() : self::forbidden();
        }
        if ($row['deleted']) {
            return self::deleted($docId);
        }
        // 編集画面の印は、古いものを消してから見る（名前の変更 a=147 と同じ）
        manager()->remove_locks(27);
        $lockedBy = manager()->editLockedBy(27, $docId);
        if ($lockedBy !== '') {
            return EvoApiRouter::error(409, 'document_locked', sprintf(lang('lock_msg'), $lockedBy, lang('resource')));
        }

        $request = self::request(file_get_contents('php://input'));
        if (isset($request['status'])) {
            return $request;
        }
        ['fields' => $fields, 'tvs' => $tvs] = $request;
        $parent = (int) ($fields['parent'] ?? $row['parent']);
        if (
            $parent !== (int) $row['parent']
            && !($parent ? manager()->isDocumentInScope($parent) : manager()->canUseRootAsParent())
        ) {
            return self::forbidden();
        }

        evo()->loadExtension('DocAPI');
        // プラグインには編集画面の保存と同じく全項目を渡すので、今の行に送られた値を重ねる
        $form = $fields + array_filter($row, static function ($value): bool {
            return $value !== null;
        });
        $stored = array_column(
            db()->table('site_tmplvar_contentvalues')->where('contentid', $docId)->get(['tmplvarid', 'value']),
            'value',
            'tmplvarid'
        );
        $sent = array_keys($fields);
        $error = self::templateError($fields)
            ?: self::addTmplvars($form, (int) $form['template'], $tvs, $stored, $sent)
            ?: self::valueError($fields, $tvs)
            ?: self::publishConflict($fields, $form);
        if ($error) {
            return $error;
        }

        $groupIds = manager()->currentDocumentGroupIds($docId);
        $result = self::save((string) $docId, $form, static function (array $form) use ($docId, $groupIds, $sent): array {
            return EvoDocumentSave::update($docId, $form, $groupIds, true, $sent);
        });
        if ($result['reason']) {
            return self::saveError($result);
        }
        if ($result['warning'] !== '') {
            evo()->logEvent(0, 2, $result['warning'], 'API', ['id' => $docId]);
        }
        self::writeLog(5, self::row($docId));
        return self::written($docId);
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

    /**
     * 作成・更新の本文を読む。JSON のオブジェクトで、同じ名前の項目が重なっていないもの
     *
     * @throws InvalidArgumentException 読めない
     */
    public static function parseBody(string $body): array
    {
        $data = json_decode($body, false, 8);
        if (!$data instanceof stdClass || self::hasDuplicateKey($body)) {
            throw new InvalidArgumentException('The request body must be a JSON object without duplicate names.');
        }
        return get_object_vars($data);
    }

    /**
     * 項目の名前と型を確かめ、項目は編集画面と同じ名前の値にする。TV は名前 => 値のまま返す（名前は addTmplvars() が確かめる）
     *
     * @return array ['fields' => [名前 => 値], 'tvs' => [TV の名前 => 文字列・文字列の配列・null]]
     * @throws InvalidArgumentException 知らない項目・読むだけの項目・型の違い
     */
    public static function formValues(array $input): array
    {
        $fields = [];
        $tvs = [];
        foreach ($input as $name => $value) {
            $name = (string) $name;
            $type = self::WRITE_FIELDS[$name] ?? null;
            if ($type === null) {
                throw new InvalidArgumentException(
                    in_array($name, self::LIST_FIELDS, true)
                        ? "\"{$name}\" is read-only."
                        : "Unknown field \"{$name}\"."
                );
            }
            if ($type === 'tvs') {
                $tvs = self::tvValues($value);
                continue;
            }
            $fields[$name] = self::formValue($name, $type, $value);
        }
        return ['fields' => $fields, 'tvs' => $tvs];
    }

    // 本文を読んで、formValues() の形にする。断るときはエラーの応答を返す
    private static function request(string $body): array
    {
        try {
            $input = self::parseBody($body);
        } catch (InvalidArgumentException $e) {
            return EvoApiRouter::error(400, 'invalid_json', $e->getMessage());
        }
        // 公開の権限は、値の確かめより先に見る
        if (!evo()->hasPermission('publish_document') && array_intersect_key($input, array_flip(self::PUBLISH_FIELDS))) {
            return self::forbidden();
        }
        try {
            return self::formValues($input);
        } catch (InvalidArgumentException $e) {
            return EvoApiRouter::error(400, 'invalid_parameter', $e->getMessage());
        }
    }

    private static function formValue(string $name, string $type, $value)
    {
        if ($type === 'string' && is_string($value)) {
            return $value;
        }
        if ($type === 'type' && ($value === 'document' || $value === 'reference')) {
            return $value;
        }
        if ($type === 'uint' && is_int($value) && $value >= 0 && $value <= self::INT_MAX) {
            return (string) $value;
        }
        if ($type === 'bool' && is_bool($value)) {
            return $value ? '1' : '0';
        }
        if ($type === 'flag' && ($value === 0 || $value === 1)) {
            return (string) $value;
        }
        if ($type === 'date') {
            if ($value === null) {
                return '';
            }
            $timestamp = self::timestamp($value);
            if ($timestamp !== null) {
                return (string) $timestamp;
            }
        }
        throw new InvalidArgumentException("Invalid value for \"{$name}\".");
    }

    // 時差つきの ISO 8601 の日時。読めない値と、列に入らない値は null
    private static function timestamp($value): ?int
    {
        $pattern = '/\A(\d{4})-(\d\d)-(\d\d)T([01]\d|2[0-3]):[0-5]\d(:[0-5]\d(\.\d+)?)?(Z|[+-](0\d|1[0-4]):?[0-5]\d)\z/';
        if (!is_string($value) || !preg_match($pattern, $value, $m) || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return null;
        }
        $timestamp = (new DateTimeImmutable($value))->getTimestamp();
        // 0 は「指定なし」なので、日時としては受けない
        return $timestamp > 0 && $timestamp <= self::INT_MAX ? $timestamp : null;
    }

    private static function tvValues($value): array
    {
        if (!$value instanceof stdClass) {
            throw new InvalidArgumentException('Invalid value for "tvs".');
        }
        $tvs = get_object_vars($value);
        foreach ($tvs as $name => $tv) {
            $strings = is_array($tv) ? $tv : [$tv ?? ''];
            if ($strings !== array_filter($strings, 'is_string')) {
                throw new InvalidArgumentException("Invalid value for \"tvs.{$name}\".");
            }
        }
        return $tvs;
    }

    // 同じオブジェクトの中で同じ名前が 2 度現れるか（json_decode() は後の値を黙って使う）。$json は読める JSON
    private static function hasDuplicateKey(string $json): bool
    {
        $names = [];
        $offset = 0;
        while (preg_match('/[{}]|"[^"\\\\]*+(?:\\\\.[^"\\\\]*+)*+"(\s*+:)?/s', $json, $m, PREG_OFFSET_CAPTURE, $offset)) {
            $token = $m[0][0];
            $offset = $m[0][1] + strlen($token);
            if ($token === '{') {
                $names[] = [];
            } elseif ($token === '}') {
                array_pop($names);
            } elseif (isset($m[1])) {
                $name = json_decode(substr($token, 0, -strlen($m[1][0])));
                $depth = count($names) - 1;
                if (isset($names[$depth][$name])) {
                    return true;
                }
                $names[$depth][$name] = true;
            }
        }
        return false;
    }

    private static function templateError(array $fields): ?array
    {
        $template = (int) ($fields['template'] ?? 0);
        if (!$template || db()->table('site_templates')->where('id', $template)->exists()) {
            return null;
        }
        return EvoApiRouter::error(400, 'invalid_parameter', 'No template has the ID in "template".');
    }

    /**
     * $form に、テンプレートの TV のうち変えられるものの値（tv<ID>）を足す。送られていない TV は今の値（$stored）
     *
     * @param array $tvs 送られた TV の名前 => 値
     * @param string[] $sent 送られた項目の名前。送られた TV の tv<ID> を足す
     * @return array|null エラーの応答
     */
    private static function addTmplvars(array &$form, int $template, array $tvs, array $stored, array &$sent = []): ?array
    {
        $tmplvars = evo()->doc->templateTmplvars($template);
        $byName = array_column($tmplvars, null, 'name');
        foreach ($tvs as $name => $value) {
            // 無い TV・割り当てていない TV・変える権限の無い TV は、区別せずに断る
            if (!isset($byName[$name])) {
                return EvoApiRouter::error(400, 'invalid_parameter', "Unknown field \"tvs.{$name}\".");
            }
            $multiple = in_array($byName[$name]['type'], EvoApiDocuments::MULTIPLE_TV_TYPES, true);
            if ($value !== null && is_array($value) !== $multiple) {
                return EvoApiRouter::error(400, 'invalid_parameter', "Invalid value for \"tvs.{$name}\".");
            }
        }
        foreach ($tmplvars as $tv) {
            $key = 'tv' . $tv['id'];
            if (array_key_exists($tv['name'], $tvs)) {
                $form[$key] = $tvs[$tv['name']] ?? '';
                $sent[] = $key;
            } else {
                // 値を持たない TV は空で渡す（保存の処理は、空と既定値を同じに扱う）
                $form[$key] = (string) ($stored[$tv['id']] ?? '');
            }
        }
        return null;
    }

    // 列に入らない値を、DB のエラーになる前に断る。FIELD_LENGTH_LIMITS の列は保存の処理が確かめる
    private static function valueError(array $fields, array $tvs): ?array
    {
        $tooLong = static function (string $name): array {
            return EvoApiRouter::error(422, 'too_long', "\"{$name}\" is too long.");
        };
        if (mb_strlen($fields['contentType'] ?? '', 'UTF-8') > self::CONTENT_TYPE_MAX_CHARS) {
            return $tooLong('contentType');
        }
        foreach (['introtext' => self::TEXT_MAX_BYTES, 'content' => self::MEDIUMTEXT_MAX_BYTES] as $name => $max) {
            if (strlen($fields[$name] ?? '') > $max) {
                return $tooLong($name);
            }
        }
        $strings = $fields;
        foreach ($tvs as $name => $value) {
            $value = implode('||', (array) $value);
            if (strlen($value) > self::MEDIUMTEXT_MAX_BYTES) {
                return $tooLong("tvs.{$name}");
            }
            $strings["tvs.{$name}"] = $value;
        }
        $fourBytes = preg_grep('/[\x{10000}-\x{10FFFF}]/u', $strings);
        if (!$fourBytes) {
            return null;
        }
        // utf8mb4 にしていないサイトの列には、4 バイトの文字（絵文字など）が入らない
        $column = db()->getRow(db()->query(
            sprintf("SHOW FULL COLUMNS FROM %s LIKE 'pagetitle'", evo()->getFullTableName('site_content'))
        ));
        if (strpos($column['Collation'], 'utf8mb4') === 0) {
            return null;
        }
        return EvoApiRouter::error(400, 'invalid_parameter', sprintf(
            '"%s" contains a character that the database of this site cannot store.',
            array_key_first($fourBytes)
        ));
    }

    // 送られた published が、公開日・公開終了日から決まる値と違えば、黙って逆の状態にせず断る
    private static function publishConflict(array $fields, array $form): ?array
    {
        if (!isset($fields['published'])) {
            return null;
        }
        $decided = evo()->doc->setPubStatus([
            'published' => (int) $fields['published'],
            'pub_date' => (int) ($form['pub_date'] ?? 0),
            'unpub_date' => (int) ($form['unpub_date'] ?? 0),
        ]);
        if ($decided['published'] === (int) $fields['published']) {
            return null;
        }
        return EvoApiRouter::error(
            422,
            'publish_date_conflict',
            '"published" does not agree with "pub_date" or "unpub_date".'
        );
    }

    // 編集画面の保存（a=5）と同じ状態で、EvoDocumentSave を呼ぶ
    private static function save(string $id, array $form, callable $save): array
    {
        require_once MODX_CORE_PATH . 'document_save.class.inc.php';
        // 保存のイベントのプラグインから、編集画面の関数を呼べるようにする
        require_once MODX_BASE_PATH . 'manager/actions/document/mutate_content/functions.php';
        // docid() が OnDocFormSave のあいだ返すグローバル変数
        $GLOBALS['id'] = $id;
        $form = evo()->doc->initValue(evo()->doc->fixTvNest($form));
        return self::keepingUserSettings(static function () use ($save, $form): array {
            return $save($form);
        });
    }

    // 保存を止めた理由を応答にする。500 の理由（SQL の文を含むことがある）は、応答に出さずシステムログに残す
    private static function saveError(array $result): array
    {
        ['code' => $code, 'message' => $message] = $result['reason'];
        [$status, $errorCode] = self::SAVE_ERRORS[$code] ?? [500, 'internal_error'];
        if ($status === 403) {
            return self::forbidden();
        }
        if ($status === 404) {
            return self::notFound();
        }
        if ($status === 500) {
            evo()->logEvent(0, 3, 'The API could not save the document.', 'API', [
                'id' => $result['id'],
                'code' => $code,
                'reason' => $message,
            ]);
            $message = 'The server encountered an error. Details were written to the system log.';
        }
        return EvoApiRouter::error($status, $errorCode, $message);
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

    // 書き込みはキャッシュを消し、そのとき設定がサイトの値で上書きされる。
    // このあとの権限の確かめがユーザーの設定（許可するリソースなど）を見るように、戻す
    private static function keepingUserSettings(callable $change)
    {
        $config = evo()->config;
        evo()->loadExtension('DocAPI');
        $result = $change();
        evo()->config = $config;
        return $result;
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
