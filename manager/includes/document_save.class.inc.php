<?php

require_once __DIR__ . '/document_revision.class.inc.php';
require_once __DIR__ . '/datauri_save.inc.php';

/**
 * 編集画面の保存（a=5）の手順。整形と確かめ、OnBeforeDocFormSave、書き込み、キャッシュ、OnDocFormSave、変更履歴の記録を
 * この順で行う。状態を持たない静的クラス。呼ぶ前に evo()->loadExtension('DocAPI') を通す。
 *
 * $form は編集画面と同じ名前の値（DocAPI::initValue() を通したもの。TV は tv<ID>）。$groupIds は選んだ文書グループで、
 * null なら送られた値（ManagerAPI::postedChangeableDocumentGroupIds()）。$clearCache が偽なら、予約の時刻だけを更新する。
 *
 * update() の $sent は、一部の項目だけを変える呼び出し側（API）が渡す、送られた項目の名前（$form と同じ名前）。
 * $form には今の値に送られた値を重ねたものを渡す。書くのは、送られた項目、それと一緒に変わる項目（CHANGED_WITH）、
 * OnBeforeDocFormSave のプラグインが変えた項目だけで、エイリアスの重複は、alias を送ったか、
 * 今のエイリアスがある文書の parent を送ったときだけ確かめる。
 * null なら全項目（画面）
 *
 * 返り値は ['id' => 文書の ID（作る前に止めたら 0）, 'values' => 保存に使った値（プラグインが変えた親・エイリアスを含む）,
 * 'reason' => [] か ['code' => …, 'message' => …]]。知らせ方と戻り先は呼び出し側が code で決める。
 *
 * code は次のどれか（message は空のことがある）。
 * forbidden・document_not_found・access_denied・parent_denied・invalid_parent・document_groups・protected_page・
 * duplicate_alias・invalid_date・too_long・save_failed・current_not_found・internal_error
 *
 * OnBeforeDocFormSave より前の確かめで止めたときは何も書かない。イベントのあとに親の変更で止めるとき（duplicate_alias。
 * create() は document_groups も）は文書を書かないが、update() は変更履歴の変更前の記録を残していることがある。
 * save_failed・internal_error は途中の失敗で、書き込みの途中なら一部を書いていることがある
 */
final class EvoDocumentSave
{
    private const COLUMNS = [
        'content', 'pagetitle', 'longtitle', 'type', 'description', 'alias', 'link_attributes', 'isfolder', 'richtext',
        'published', 'pub_date', 'unpub_date', 'parent', 'template', 'menuindex', 'searchable', 'cacheable', 'editedby',
        'editedon', 'publishedon', 'publishedby', 'contentType', 'content_dispo', 'donthit', 'menutitle', 'hidemenu',
        'introtext', 'createdby', 'createdon',
    ];
    private const PUBLISH_FIELDS = ['published', 'pub_date', 'unpub_date', 'publishedon', 'publishedby'];
    // $sent のある更新で、左の項目を変えると一緒に変わる項目
    private const CHANGED_WITH = [
        'alias' => ['contentType', 'isfolder'],
        'contentType' => ['richtext'],
        'type' => ['content', 'richtext'],
        'published' => self::PUBLISH_FIELDS,
        'pub_date' => self::PUBLISH_FIELDS,
        'unpub_date' => self::PUBLISH_FIELDS,
    ];

    public static function create(array $form, ?array $groupIds = null, bool $clearCache = true): array
    {
        // 別名が空のまま送られた場合は、プラグインが親を変えたときに連番を振り直す
        $aliasOmitted = trim((string)($form['alias'] ?? '')) === '';
        [$values, $reason] = evo()->doc->normalizeForSave($form, 'new');
        $reason = $reason
            ?: self::createDenial($values['parent'])
            ?: self::parentReason([], $values['parent'])
            ?: self::allowedParentReason($values['parent'])
            ?: self::documentGroupReason(manager()->newDocumentGroupIds($values['parent'], null, $groupIds));
        if ($reason) {
            return self::result(0, $values, $reason);
        }

        $param = [
            'mode' => 'new',
            'doc_vars' => self::documentFields($values, evo()->doc->getNewDocID()),
            'tv_vars' => $values['template'] ? self::tmplvars($values) : []
        ];
        evo()->invokeEvent('OnBeforeDocFormSave', $param);
        $param['doc_vars'] = self::refreshNewDocId($param['doc_vars']);
        $parentBeforeEvent = (int)$values['parent'];
        $reason = self::syncParentAfterEvent($param, $values, $aliasOmitted);
        if (!$reason && (int)$values['parent'] !== $parentBeforeEvent) {
            // イベントで親が変わった（ddAutoFolders など）。保存される親で付くグループをもう一度確かめる
            $reason = self::documentGroupReason(manager()->newDocumentGroupIds($values['parent'], null, $groupIds));
        }
        if ($reason) {
            return self::result(0, $values, $reason);
        }

        $newId = db()->insert(db()->escape($param['doc_vars']), '[+prefix+]site_content');
        if (!$newId) {
            return self::result(0, $values, self::reason(
                'save_failed',
                'An error occured while attempting to save the new document: ' . db()->getLastError()
            ));
        }
        self::convertDataUriAfterInsert($param['doc_vars'], $newId);
        if (!empty($param['tv_vars'])) {
            evo()->doc->saveTmplvars($newId, $param['tv_vars']);
        }
        manager()->setNewDocumentGroups($newId, (int)$values['parent'], null, $groupIds);
        if (!evo()->doc->markAsFolder($values['parent'])) {
            return self::result($newId, $values, self::folderFailure());
        }
        if (evo()->config('use_udperms')) {
            manager()->setWebDocsAsPrivate($newId);
            manager()->setMgrDocsAsPrivate($newId);
        }
        if ($clearCache) {
            evo()->clearCache();
        } else {
            self::registerSchedule();
        }

        $values['id'] = $newId;
        evo()->event->vars = ['mode' => 'new', 'id' => $newId];
        evo()->invokeEvent('OnDocFormSave', evo()->event->vars);
        if (!EvoDocumentRevision::after((int)$newId, 'create', (int)evo()->getLoginUserID())) {
            manager()->notice(lang('revision_record_failed'));
        }
        return self::result($newId, $values);
    }

    /**
     * 返り値の warning は、前の親のフォルダーの印を外せなかった理由の文（保存は続ける）
     */
    public static function update(
        int $id,
        array $form,
        ?array $groupIds = null,
        bool $clearCache = true,
        ?array $sent = null
    ): array {
        $form['id'] = (string)$id;
        $aliasOmitted = trim((string)($form['alias'] ?? '')) === ''
            && ($sent === null || in_array('alias', $sent, true));
        // alias を送らず、移動もしないか今のエイリアスが空なら、エイリアスは決めない
        [$values, $reason] = $sent !== null
            && !in_array('alias', $sent, true)
            && (!in_array('parent', $sent, true) || (string)($form['alias'] ?? '') === '')
            ? self::normalizeWithoutAlias($form)
            : evo()->doc->normalizeForSave($form, 'edit');
        $changeable = $sent === null ? null : self::changeableFields($sent);
        $reason = $reason
            ?: self::updateDenial($id, $values)
            ?: self::parentReason([$id], $values['parent'])
            ?: self::allowedParentChangeReason($id, $values['parent'])
            ?: self::documentGroupReason(manager()->updatedDocumentGroupIds($id, null, null, $groupIds))
            ?: ($changeable === null || in_array('published', $changeable, true)
                ? self::protectedPageReason($id, $values)
                : []);
        if ($reason) {
            return self::result($id, $values, $reason);
        }

        $isfolder = evo()->doc->isfolderForSave($id, $values['isfolder']);
        if ($isfolder === false) {
            return self::result($id, $values, self::reason(
                'internal_error',
                "An error occured while attempting to find the document's children."
            ));
        }
        $values['isfolder'] = $isfolder;
        $existing = db()->getRow(db()->select('*', '[+prefix+]site_content', sprintf("id='%s'", $id)));
        if (!$existing) {
            return self::result($id, $values, self::reason(
                'current_not_found',
                "An error occured while attempting to find the document's current parent."
            ));
        }
        $publishFields = evo()->doc->publishFieldsForUpdate($values, $existing);
        foreach (['published', 'unpub_date', 'publishedon', 'publishedby', 'pub_date'] as $key) {
            $values[$key] = $publishFields[$key];
        }
        $values['alias'] = evo()->doc->stripFriendlyUrlSuffix($values['alias']);
        if ($changeable !== null) {
            foreach (array_diff(self::COLUMNS, $changeable) as $column) {
                $values[$column] = $existing[$column] ?? '';
            }
        }
        $recorded = EvoDocumentRevision::before($id);

        $docVars = self::documentFields($values, $values['id']);
        // 本文に貼り付けた画像（img の src の Data URI）をファイルに書き出す。新規の文書は ID が決まる INSERT のあとに行う
        if (
            ($changeable === null || in_array('content', $changeable, true))
            && evo()->doc->shouldConvertDataUri($docVars)
        ) {
            $docVars['content'] = convertDataUriToFiles($docVars['content'], $values['id']);
        }
        unset($docVars['createdby'], $docVars['createdon']);
        $param = [
            'mode' => 'upd',
            'id' => $values['id'],
            'doc_vars' => $docVars,
            'tv_vars' => $values['template'] ? self::tmplvars($values) : []
        ];
        $passed = $param;
        evo()->invokeEvent('OnBeforeDocFormSave', $param);
        $reason = self::syncParentAfterEvent($param, $values, $aliasOmitted);
        if (!$reason) {
            if ($changeable !== null) {
                $param = self::withoutUntouched($param, $passed, $changeable);
            }
            $reason = self::write($id, $param, $values, $groupIds);
        }
        if ($reason) {
            return self::result($id, $values, $reason);
        }

        $warning = $existing['parent'] != 0 ? evo()->doc->unmarkEmptyFolder($existing['parent']) : '';
        if (evo()->config('use_udperms') == 1) {
            manager()->setWebDocsAsPrivate($values['id']);
            manager()->setMgrDocsAsPrivate($values['id']);
        }
        if ($clearCache) {
            self::clearCacheForUpdate($values, $existing);
        } else {
            self::registerSchedule();
        }

        evo()->event->vars = ['mode' => 'upd', 'id' => $values['id']];
        evo()->invokeEvent('OnDocFormSave', evo()->event->vars);
        $recorded = EvoDocumentRevision::after($id, 'edit', (int)evo()->getLoginUserID()) && $recorded;
        if (!$recorded) {
            manager()->notice(lang('revision_record_failed'));
        }
        return self::result($id, $values) + ['warning' => $warning];
    }

    // 送られた項目と、それと一緒に変わる項目
    private static function changeableFields(array $sent): array
    {
        $fields = array_merge($sent, ['editedby', 'editedon']);
        for ($i = 0; $i < count($fields); $i++) {
            foreach (self::CHANGED_WITH[$fields[$i]] ?? [] as $field) {
                if (!in_array($field, $fields, true)) {
                    $fields[] = $field;
                }
            }
        }
        return $fields;
    }

    /**
     * エイリアスを決めない整形。空のエイリアスを渡して重複の確かめを飛ばす。自動の付与は、題名から作った
     * エイリアスの長さで止まらないように、その間だけ切る。返る alias は使わない（呼ぶ側が今の値に戻す）
     */
    private static function normalizeWithoutAlias(array $form): array
    {
        $form['alias'] = '';
        $config = evo()->config;
        evo()->config['automatic_alias'] = 0;
        $result = evo()->doc->normalizeForSave($form, 'edit');
        evo()->config = $config;
        return $result;
    }

    // イベントに渡した値のうち、変えてよい項目でなく、プラグインも変えなかったものは書かない
    private static function withoutUntouched(array $param, array $passed, array $changeable): array
    {
        foreach (['doc_vars' => '', 'tv_vars' => 'tv'] as $group => $prefix) {
            foreach ($param[$group] as $key => $value) {
                if (
                    !in_array($prefix . $key, $changeable, true)
                    && array_key_exists($key, $passed[$group])
                    && $passed[$group][$key] === $value
                ) {
                    unset($param[$group][$key]);
                }
            }
        }
        return $param;
    }

    // 更新する行・TV・文書グループと、新しい親のフォルダーの印を書く。失敗したら理由を返す
    private static function write(int $id, array $param, array $values, ?array $groupIds): array
    {
        $updated = db()->update(
            db()->escape($param['doc_vars']),
            '[+prefix+]site_content',
            sprintf("id='%s'", $id)
        );
        finishDataUriFiles((bool)$updated);
        if (!$updated) {
            return self::reason('save_failed', sprintf(
                'An error occured while attempting to save the edited document. The generated SQL is: <i> %s </i>.',
                db()->lastQuery()
            ));
        }
        if ($param['tv_vars']) {
            evo()->doc->saveTmplvars($id, $param['tv_vars']);
        }
        if (!self::saveDocumentGroups($id, $groupIds)) {
            return self::reason('internal_error', 'An error occured while saving document groups.');
        }
        if (!evo()->doc->markAsFolder($values['parent'])) {
            return self::folderFailure();
        }
        return [];
    }

    private static function createDenial($parent): array
    {
        if (
            ($parent == 0 && !manager()->canPlaceAtRoot())
            || !evo()->hasPermission('new_document')
            // 作成先の親にアクセスできるか
            || ($parent != 0 && !evo()->checkPermissions($parent))
        ) {
            return self::reason('forbidden', '');
        }
        return [];
    }

    private static function updateDenial(int $id, array $values): array
    {
        $existing = db()->getRow(
            db()->select('parent, published, editedby', '[+prefix+]site_content', "id='{$id}'")
        );
        if (!$existing) {
            return self::reason('document_not_found', '');
        }
        // 保存しようとしている文書そのものにアクセスできるか
        if (
            !evo()->checkPermissions($id)
            || !manager()->canOpenUnpublished($existing['published'], $existing['editedby'])
        ) {
            return self::reason('access_denied', lang('access_permission_denied'));
        }
        // 親が変わらないなら、置き場所の確認は要らない。ルートへは、use_udperms に関係なく、ルートに置いてよいかで決める
        if ($existing['parent'] == $values['parent']) {
            return [];
        }
        $allowed = $values['parent'] == 0 ? manager()->canPlaceAtRoot() : evo()->checkPermissions($values['parent']);
        if ($allowed) {
            return [];
        }
        return self::reason('parent_denied', sprintf(lang('access_permission_parent_denied'), $id, $values['alias']));
    }

    // 自分自身・子孫・存在しないリソースを親にしていないか
    private static function parentReason(array $ids, $parent): array
    {
        $message = manager()->invalidParentMessage($ids, $parent);
        return $message === '' ? [] : self::reason('invalid_parent', $message);
    }

    // 「許可するリソース」の範囲の外の親への作成を止める
    private static function allowedParentReason($parent): array
    {
        if (manager()->isInAllowedParents($parent)) {
            return [];
        }
        return self::reason('forbidden', lang('access_permission_parent_denied'));
    }

    // 「許可するリソース」の範囲の外の文書の更新と、範囲の外の親への移動を止める
    private static function allowedParentChangeReason(int $id, $parent): array
    {
        if (!manager()->isInAllowedParents($id)) {
            return self::reason('access_denied', lang('access_permission_denied'));
        }
        $currentParent = (int)db()->getValue(
            db()->select('parent', '[+prefix+]site_content', sprintf('id=%d', $id))
        );
        if ($currentParent === (int)$parent || manager()->isInAllowedParents($parent)) {
            return [];
        }
        return self::reason('parent_denied', lang('access_permission_parent_denied'));
    }

    // 保存後の文書グループで、自分が管理画面からその文書を開けなくなるときは止める
    private static function documentGroupReason(array $groupIds): array
    {
        if (manager()->canOpenWithDocumentGroups($groupIds)) {
            return [];
        }
        return self::reason('document_groups', lang('resource_permissions_error'));
    }

    // サイトの設定で使っているページ（トップページなど）は、非公開にも公開日・公開終了日の設定にもできない
    private static function protectedPageReason(int $id, array $values): array
    {
        $message = evo()->doc->protectedPubError($id, $values['published'], $values['pub_date'], $values['unpub_date']);
        return $message === '' ? [] : self::reason('protected_page', $message);
    }

    // site_content に書く値。$values に無い列は空文字で足す
    private static function documentFields(array &$values, $id): array
    {
        $fields = [];
        if ($id) {
            $fields['id'] = $id;
        }
        foreach (self::COLUMNS as $key) {
            $values[$key] = $values[$key] ?? '';
            $fields[$key] = $values[$key];
        }
        $fields['editedby'] = evo()->getLoginUserID();
        return $fields;
    }

    // [TV の ID => 保存する値]。今の利用者が変えられる TV だけ
    private static function tmplvars(array $values): array
    {
        $tmplvars = [];
        foreach (evo()->doc->templateTmplvars($values['template']) as $row) {
            $name = 'tv' . $row['id'];
            $value = $values[$name] ?? null;

            if ($value === null && !in_array($row['type'], DocAPI::MULTI_VALUE_TV_TYPES, true)) {
                continue;
            }
            if ($row['type'] === 'url') {
                $value = normalize_url_tv_value($value, $values[$name . '_prefix'] ?? '--');
            }
            // 既定値と同じか空なら false（保存せず、あれば行を消す）
            $tmplvars[$row['id']] = evo()->doc->tmplvarValueForSave($row, $value);
        }
        return $tmplvars;
    }

    // OnBeforeDocFormSave のプラグインが同じ保存の中で文書を作ると、事前に決めた ID がぶつかる
    private static function refreshNewDocId(array $docVars): array
    {
        if (empty($docVars['id'])) {
            return $docVars;
        }
        $rs = db()->select('id', '[+prefix+]site_content', sprintf('id=%d', (int)$docVars['id']), '', 1);
        if (!db()->count($rs)) {
            return $docVars;
        }
        $docVars['id'] = evo()->doc->getNewDocID();
        return $docVars;
    }

    // OnBeforeDocFormSave のプラグインが変えた親を、保存後の処理にも反映する。変えた親に置けなければ理由を返す
    private static function syncParentAfterEvent(array &$param, array &$values, bool $aliasOmitted): array
    {
        if (!isset($param['doc_vars']['parent'])) {
            return [];
        }
        $parent = (int)$param['doc_vars']['parent'];
        if ($parent === (int)$values['parent']) {
            return [];
        }
        $aliasBeforeEvent = (string)($values['alias'] ?? '');
        $values['parent'] = $parent;
        $alias = (string)array_get($param['doc_vars'], 'alias', '');
        // 別名が空で、フォルダ内の連番（automatic_alias=2）で振られていた場合は、新しい親で振り直す。
        // プラグインが別名を変えていたら、その別名を連番で上書きしない
        if (
            $aliasOmitted
            && $alias === $aliasBeforeEvent
            && evo()->config('friendly_urls')
            && (int)evo()->config('automatic_alias') === 2
        ) {
            $param['doc_vars']['alias'] = manager()->get_alias_num_in_folder(
                array_get($param['doc_vars'], 'id'),
                $parent
            );
            $values['alias'] = $param['doc_vars']['alias'];
            return [];
        }
        // 親が変わったあとの別名の重複を確かめ直す（DocAPI::aliasForSave() の重複確認と同じ条件）。
        // use_alias_path が無効なら重複の確認は親に依らないので、確かめ直さない
        if (
            $alias === ''
            || !evo()->config('friendly_urls')
            || !evo()->config('use_alias_path')
            || evo()->config('allow_duplicate_alias')
        ) {
            return [];
        }
        $duplicateId = evo()->doc->findDuplicateAlias((int)$values['id'], $alias, (string)$parent);
        if (!$duplicateId) {
            return [];
        }
        return self::reason('duplicate_alias', evo()->doc->duplicateAliasMessage($duplicateId, $alias));
    }

    // 新規の文書は、INSERT で ID が決まってから本文の Data URI をファイルにして、本文を書き直す
    private static function convertDataUriAfterInsert(array $docVars, $newId): void
    {
        if (!evo()->doc->shouldConvertDataUri($docVars)) {
            return;
        }
        $converted = convertDataUriToFiles($docVars['content'], $newId);
        if ($converted === $docVars['content']) {
            finishDataUriFiles(false);
            return;
        }
        $updated = db()->update(
            db()->escape(['content' => $converted]),
            '[+prefix+]site_content',
            sprintf('id=%d', (int)$newId)
        );
        finishDataUriFiles((bool)$updated);
    }

    // 更新後のグループとの差で足す・外す（変えてよくないグループは残る）。書けなければ false
    private static function saveDocumentGroups(int $id, ?array $groupIds): bool
    {
        if (evo()->config('use_udperms') != 1) {
            return true;
        }
        $current = manager()->currentDocumentGroupIds($id);
        $updated = manager()->updatedDocumentGroupIds($id, null, $current, $groupIds);
        $insertions = [];
        foreach (array_diff($updated, $current) as $groupId) {
            $insertions[] = sprintf('(%d,%d)', $groupId, $id);
        }
        $removals = array_diff($current, $updated);
        $saved = true;
        if ($insertions) {
            $saved = (bool)db()->query(sprintf(
                'INSERT INTO %s (document_group, document) VALUES %s',
                evo()->getFullTableName('document_groups'),
                implode(',', $insertions)
            ));
        }
        if ($removals) {
            $deleted = db()->delete(
                '[+prefix+]document_groups',
                sprintf('document=%d AND document_group IN (%s)', $id, implode(',', $removals))
            );
            $saved = $deleted && $saved;
        }
        return $saved;
    }

    private static function clearCacheForUpdate(array $values, array $existing): void
    {
        $structureChanged = $values['published'] != $existing['published']
            || $values['alias'] != $existing['alias']
            || $values['parent'] != $existing['parent'];
        evo()->clearCache(['target' => $structureChanged ? 'sitecache' : 'pagecache']);
    }

    /**
     * キャッシュを更新せずに保存したときも、保存した予約が時刻どおりに反映されるようにする。
     * 予約になるかの判定は synccache（作り直しのときと同じ条件）に任せる
     */
    private static function registerSchedule(): void
    {
        include_once MODX_CORE_PATH . 'cache_sync.class.php';
        $cache = new synccache();
        $cache->publishSoonerRefreshTime();
    }

    private static function folderFailure(): array
    {
        return self::reason('internal_error', "An error occured while attempting to change the document's parent to a folder.");
    }

    private static function reason(string $code, string $message): array
    {
        return ['code' => $code, 'message' => $message];
    }

    private static function result($id, array $values, array $reason = []): array
    {
        return ['id' => (int)$id, 'values' => $values, 'reason' => $reason];
    }
}
