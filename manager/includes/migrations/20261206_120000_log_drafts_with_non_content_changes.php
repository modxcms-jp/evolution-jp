<?php

/**
 * 1.3 以前に保存した下書き（site_revision の element='resource'・version=0）のうち、中身以外の項目が今の文書と違うものを、
 * システムログに 1 回だけ知らせる。1.4 の下書きは中身（題名・本文・TV など）だけを持ち、採用しても中身の項目しか反映しない。
 * 1.3 では、下書きに入れたエイリアス・親・テンプレートなども採用で文書へ書いていたので、予約していたエイリアスの変更などが
 * 反映されなくなる。ログには文書の ID と、違っていた項目名だけを残す（値は入れない）。
 * 下書きも文書も書き換えない。読めない行・文書の無い行は数えない。表が無ければ何もしない。
 * `published` は比べない（1.3 の下書きの画面が出さない値で、比べると違いばかりが出るため）。
 * 行は文書の ID の順に 200 行ずつ読む（下書きの中身は大きいので、全行を一度にメモリへ載せない）。
 */
return static function (EvoMigrationHelper $m) {
    if (!$m->tableExists('site_revision')) {
        return;
    }
    $revision = $m->table('site_revision');
    $content = $m->table('site_content');
    // 1.4 の下書きが持たなくなった項目。値の型は文書の列に合わせて比べる（整数の列は整数、ほかは文字列）
    $integerFields = [
        'parent', 'template', 'menuindex', 'pub_date', 'unpub_date', 'content_dispo',
        'isfolder', 'richtext', 'searchable', 'cacheable', 'hidemenu',
    ];
    $stringFields = ['alias', 'type', 'contentType'];
    $columns = array_map(static function ($field) {
        return 'c.`' . $field . '`';
    }, array_merge($integerFields, $stringFields));
    $found = [];
    $last = 0;
    do {
        $rows = $m->rows(
            'SELECT r.elmid, r.status, r.content, ' . implode(', ', $columns)
            . " FROM {$revision} r INNER JOIN {$content} c ON c.id = r.elmid"
            . " WHERE r.element = 'resource' AND r.version = 0 AND r.elmid > " . (int)$last
            . ' ORDER BY r.elmid LIMIT 200'
        );
        foreach ($rows as $row) {
            $last = (int)$row['elmid'];
            $draft = @unserialize((string)$row['content'], ['allowed_classes' => false]);
            if (!is_array($draft)) {
                continue;
            }
            $changed = [];
            foreach ($integerFields as $field) {
                if (array_key_exists($field, $draft) && (int)$draft[$field] !== (int)$row[$field]) {
                    $changed[] = $field;
                }
            }
            foreach ($stringFields as $field) {
                if (array_key_exists($field, $draft) && (string)$draft[$field] !== (string)$row[$field]) {
                    $changed[] = $field;
                }
            }
            if ($changed) {
                $found[$last] = ['status' => $row['status'], 'fields' => $changed];
            }
        }
    } while (count($rows) === 200);
    if (!$found) {
        return;
    }
    $m->log(
        'Drafts with changes outside the content will not apply those fields when adopted',
        ['table' => 'site_revision', 'count' => count($found), 'documents' => array_slice($found, 0, 50, true)],
        2
    );
};
