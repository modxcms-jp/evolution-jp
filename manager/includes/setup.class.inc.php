<?php

require_once __DIR__ . '/config_file.class.inc.php';
require_once __DIR__ . '/db_tables.class.inc.php';
require_once __DIR__ . '/element_installer.class.inc.php';
require_once __DIR__ . '/filesystem.class.inc.php';
require_once __DIR__ . '/htaccess.class.inc.php';
require_once __DIR__ . '/innodb_converter.class.inc.php';
require_once __DIR__ . '/migrator.class.inc.php';
require_once __DIR__ . '/offset_timezone.class.inc.php';
require_once __DIR__ . '/revostyle_switch.class.inc.php';
require_once __DIR__ . '/sql_parser.class.inc.php';
require_once __DIR__ . '/utf8mb4_converter.class.inc.php';

/**
 * インストールとアップデートの手順（assets/docs/migrations.md）。
 *
 * - 手順のメソッドは画面に何も出さず、セッションも読まない。それぞれ出来事を 1 つ返す:
 *   `['step' => 手順の名前, 'status' => 'ok'|'failed'|'skipped'|'warning', 'data' => [...]]`。
 *   文言は呼ぶ側が決める
 * - ログは、コンストラクターに渡した関数（`function (string $message, array $context, string $level): void`）に書く。
 *   $level は info か error（失敗の記録）
 * - アップデートの手順の並びは upgrade() の 1 か所だけに書く。呼ぶ側ごとの違いは upgrade() のオプションで受ける
 * - 新規インストールの手順の並びは install() の 1 か所だけに書く。呼ぶ側ごとの違いは install() のオプションで受ける
 * - 表の定義・イベント名・初期データは manager/includes/setup/、config.inc.php の雛形は EvoConfigFile::templatePath()
 */
final class EvoSetup
{
    /** @var callable|null */
    private $log;

    public function __construct(?callable $log = null)
    {
        $this->log = $log;
    }

    // ---- 何も変えない確かめ ----

    /**
     * site_content.content の照合順序。読めなければ null
     */
    public static function currentCollation(): ?string
    {
        $rs = db()->query(
            sprintf(
                'SHOW FULL COLUMNS FROM `%s`',
                str_replace('[+prefix+]', db()->table_prefix, '[+prefix+]site_content')
            )
        );
        while ($row = db()->getRow($rs)) {
            if ($row['Field'] != 'content' || !isset($row['Collation'])) {
                continue;
            }
            return $row['Collation'];
        }
        return null;
    }

    /**
     * InnoDB でない本体の表の名前。残っているうちは upgrade() が何も変えずに中断する
     *
     * @return string[]
     */
    public static function nonInnodbTables(string $prefix): array
    {
        return array_column(EvoMigrator::nonInnodbCoreTables($prefix) ?: [], 'name');
    }

    /**
     * 照合順序から文字セットを決める（utf8mb4_general_ci → utf8mb4）
     */
    public static function charsetOf(string $collation): string
    {
        $underscorePos = strpos($collation, '_');
        return $underscorePos !== false ? substr($collation, 0, $underscorePos) : $collation;
    }

    /**
     * utf8mb4 への変換の見立て（EvoMigrator::utf8mb4Plan()）。convert があるときだけ変換を選ばせる。一覧を読めなければ null
     *
     * @return array|null ['convert' => 文字セットが utf8mb4 でない表, 'align' => 変換で照合順序だけをそろえる表]
     */
    public static function utf8mb4Plan(string $prefix): ?array
    {
        return EvoMigrator::utf8mb4CorePlan($prefix);
    }

    /**
     * writeConfig() が config.inc.php を書けるか（書いたあとは 0404 になっているので、0666 にできるかを試す）。
     * 確かめたあと、権限は元に戻す
     */
    public static function configWritable(): bool
    {
        $path = EvoConfigFile::path();
        $mode = @fileperms($path);
        @chmod($path, 0666);
        $writable = is_writable($path);
        if ($mode !== false) {
            @chmod($path, $mode & 0777);
        }
        return $writable;
    }

    /**
     * オプション画面の初めのチェックと、選択を渡さないときの upgrade() が入れる要素か。
     * 利用者が無効にしたプラグイン（user_disabled）と、ゴミ箱にある要素（user_trashed）と、本体がサイトで手直し
     * された要素（user_modified）は入れない
     */
    public static function selectedByDefault(array $item): bool
    {
        return !in_array($item['status'], ['user_disabled', 'user_trashed', 'user_modified'], true);
    }

    /**
     * 入れる要素の見立て。版が同じ要素（same）は除く。読めずに外した要素などの知らせ（notices()）はログに書く。
     * アップデートでは、マイグレーションより前の DB で作る（版の列が空の古い行は、説明文の先頭から版を読むため）
     *
     * @return array<int, array{key: string, manifest: EvoElementManifest, options: array, initial: array, status: string}>
     */
    public function elementPlan(EvoElementInstaller $installer, bool $isUpgrade): array
    {
        $catalog = $installer->catalog();
        foreach ($installer->notices() as $notice) {
            $this->log($notice['message'], ['type' => $notice['type']] + $notice['context']);
        }
        return array_values(array_filter(
            $installer->plan($catalog, $isUpgrade),
            static function (array $item): bool {
                return $item['status'] !== 'same';
            }
        ));
    }

    /**
     * create_tables.sql などを流す EvoSqlParser。接頭辞は今の接続のもの、表の文字セットと照合順序は引数のもの
     */
    public static function sqlParser(string $charset, string $collation): EvoSqlParser
    {
        $parser = new EvoSqlParser();
        $parser->prefix = db()->table_prefix;
        $parser->adminname = '';
        $parser->connection_charset = $charset;
        $parser->connection_collation = $collation;
        return $parser;
    }

    /**
     * アップデートで config.inc.php に書く値。.env・extra.config.php を通した値に、ファイルに書かれていた値を重ねる
     * （.env・extra.config.php の値を固めない。#2249）。文字セットは DB の照合順序から決めた引数の値を使う
     * （変換後の値を書く必要があるので、設定ファイルの値は使わない）
     */
    public static function upgradeConfigValues(string $charset): array
    {
        $config = EvoConfigFile::load() ?: [];
        $values = [
            'database_type' => 'pdo_mysql',
            'database_server' => $config['database_server'] ?? null,
            'database_user' => $config['database_user'] ?? null,
            'database_password' => $config['database_password'] ?? null,
            'database_connection_charset' => $charset,
            'dbase' => trim((string) ($config['dbase'] ?? ''), '`'),
            'table_prefix' => $config['table_prefix'] ?? null,
        ];
        $envNames = array_diff_key(
            EvoConfigFile::templateEnvNames(EvoConfigFile::templatePath()),
            ['database_connection_charset' => true]
        );
        return array_merge($values, EvoConfigFile::defaults(EvoConfigFile::path(), $envNames));
    }

    // ---- 手順（新規インストールと共有） ----

    public function createTables(EvoSqlParser $parser): array
    {
        $this->log('Creating database tables');
        return self::event('create_tables', ...self::intoDb($parser, 'create_tables.sql'));
    }

    public function syncEventNames(EvoSqlParser $parser): array
    {
        $result = self::intoDb($parser, 'system_eventnames.sql');
        $this->log('Synchronized system event names');
        return self::event('event_names', ...$result);
    }

    /**
     * ここまでに $parser で流した SQL の結果。1 つでも失敗していれば failed（data の errors に、エラーと SQL の組）
     */
    public function databaseResult(EvoSqlParser $parser): array
    {
        if ($parser->installFailed) {
            $this->log('Database installation failed', ['errors' => $parser->mysqlErrors], 'error');
            return self::event('database', 'failed', ['errors' => (array) $parser->mysqlErrors]);
        }
        $this->log('Database installation completed successfully');
        return self::event('database', 'ok');
    }

    /**
     * DB の既定の文字セットを utf8mb4 にする（既存の表は変わらない）。変更できなくても止めず、failed の出来事で知らせる
     */
    public function changeDatabaseDefault(string $collation): array
    {
        $data = ['database' => db()->dbase, 'collation' => $collation];
        if ((new EvoUtf8mb4Converter())->convertDb($collation)) {
            return self::event('database_default', 'ok', $data);
        }
        $data['error'] = db()->getLastError();
        $this->log('Failed to change the database default charset to utf8mb4', [
            'collation' => $collation,
            'error' => $data['error'],
        ], 'error');
        return self::event('database_default', 'failed', $data);
    }

    /**
     * utf8mb4 への変換。文字セットが utf8mb4 でない本体の表があるときだけ、それと、照合順序が utf8mb4_general_ci でない
     * 本体の表を utf8mb4_general_ci にし（utf8mb4Plan()）、DB の既定もそろえる。変える表が無ければ何も変えない。
     *
     * data:
     * - reason: 変換しなかった理由（skipped のとき。utf8mb4_unavailable・no_default_charset）
     * - database_default: 既定を変えようとしたときの changeDatabaseDefault() の出来事（表を変え、既定が utf8mb4_general_ci でないときだけ）
     * - database_converted: DB の既定を変えようとして失敗していないか（変える必要が無かったときも真）
     * - tables: 変換した表の名前
     * - charset・collation: 変換のあとの値（config.inc.php に書く）
     */
    public function convertToUtf8mb4(): array
    {
        $this->log('Converting database to utf8mb4');
        $convert = new EvoUtf8mb4Converter();

        if (!$convert->isAvailable()) {
            return self::event('convert_utf8mb4', 'skipped', ['reason' => 'utf8mb4_unavailable']);
        }
        if (!$convert->getDefaultCharset()) {
            return self::event('convert_utf8mb4', 'skipped', ['reason' => 'no_default_charset']);
        }

        $data = ['database_default' => null, 'database_converted' => true];
        $data['tables'] = $convert->convertTablesWithPrefix((string) db()->table_prefix);
        // 表を変えたサイトは、本体の表が utf8mb4_general_ci にそろうので、これから作る表の既定もそろえる
        if ($data['tables'] && $convert->getDefaultCollation() !== 'utf8mb4_general_ci') {
            $data['database_default'] = $this->changeDatabaseDefault('utf8mb4_general_ci');
            $data['database_converted'] = $data['database_default']['status'] === 'ok';
        }
        $data['charset'] = 'utf8mb4';
        $data['collation'] = 'utf8mb4_general_ci';

        // このあとの SQL の失敗で終えても、接続の文字セットが変換後の表と合うようにしておく（成功すれば writeConfig() が書き直す）
        $convert->updateConfigIncPhp();

        return self::event('convert_utf8mb4', 'ok', $data);
    }

    /**
     * config.inc.php を、テンプレート（EvoConfigFile::templatePath()）から書く。lastInstallTime は書いた時刻にする。
     * 書く前に 0666 に戻し、書いたあと 0404 にする。
     * 書けなかったときは、data の content に書くはずだった中身を入れる（DB のパスワードを含む。ログには書かない）
     *
     * @param array $values EvoConfigFile::KEYS の値（lastInstallTime を除く）
     */
    public function writeConfig(array $values): array
    {
        $values['lastInstallTime'] = time();
        $content = EvoConfigFile::build(file_get_contents(EvoConfigFile::templatePath()), $values);
        $path = EvoConfigFile::path();
        @chmod($path, 0666);
        $saved = @file_put_contents($path, $content);
        // try to chmod the config file go-rwx (for suexeced php)
        @chmod($path, 0404);

        $this->log('Writing configuration file', ['path' => $path]);
        if ($saved === false) {
            $this->log('Failed to write configuration file', ['path' => $path], 'error');
            return self::event('write_config', 'failed', ['path' => $path, 'content' => $content]);
        }
        $this->log('Configuration file written successfully', ['path' => $path]);
        return self::event('write_config', 'ok', ['path' => $path]);
    }

    /**
     * 見立て（elementPlan()）のうち $isSelected が真を返した要素を、種類の順に入れる。
     *
     * data:
     * - types: 種類 => ['skipped' => [...], 'items' => [...]]（入れる要素も外した要素も無い種類は含めない）
     *   - skipped: manifest.json・旧い雛形を読めない、本体が無い、で外した要素（path・message・reasons）。エラーには数えない
     *   - items: 要素ごとの結果（name・version・status・message）。status は installed・upgraded、
     *     body_missing（本体のファイルが無いので、その要素だけ飛ばした）、failed（DB の書き込みの失敗。その種類の残りは入れない）、
     *     not_restored（ゴミ箱から戻せないので入れなかった。message は理由の文。エラーには数えない）
     *     restored はゴミ箱から戻したか、notes は戻したときに戻らなかったものの文（どちらもエスケープ前）
     * - trashed: ゴミ箱にあり、選ばれなかったので入れなかった要素（type・name）
     * - modified: 本体がサイトで手直しされていて、選ばれなかったので入れなかった要素（type・name）
     * - failures: DB の書き込みに失敗した種類の数（1 つでもあれば、出来事の status は failed）
     *
     * @param array $plan elementPlan() の戻り値
     * @param callable $isSelected function (array $item): bool
     */
    public function installElements(EvoElementInstaller $installer, array $plan, callable $isSelected): array
    {
        $types = [];
        foreach ($installer->notices() as $notice) {
            if ($notice['kind'] !== EvoElementInstaller::SKIPPED) {
                continue;
            }
            $types[$notice['type']]['skipped'][] = [
                'path' => $notice['context']['path'],
                'message' => $notice['message'],
                'reasons' => array_column($notice['context']['errors'] ?? [], 'message'),
            ];
        }
        $selected = [];
        $trashed = [];
        $modified = [];
        foreach ($plan as $item) {
            if ($isSelected($item)) {
                $selected[$item['manifest']->type()][] = $item;
            } elseif ($item['status'] === 'user_trashed') {
                $trashed[] = ['type' => $item['manifest']->type(), 'name' => $item['manifest']->elementName()];
            } elseif ($item['status'] === 'user_modified') {
                $modified[] = ['type' => $item['manifest']->type(), 'name' => $item['manifest']->elementName()];
            }
        }
        if ($trashed) {
            $this->log('Elements in the trash were not installed', ['elements' => $trashed]);
        }
        if ($modified) {
            $this->log('Elements modified on this site were not overwritten', ['elements' => $modified]);
        }

        $failures = 0;
        $initialItems = [];
        $data = ['types' => [], 'trashed' => $trashed, 'modified' => $modified];
        foreach (EvoElementInstaller::TYPES as $type) {
            if (empty($selected[$type]) && empty($types[$type]['skipped'])) {
                continue;
            }
            $items = [];
            foreach ($selected[$type] ?? [] as $item) {
                $manifest = $item['manifest'];
                $entry = [
                    'name' => $manifest->elementName(),
                    'version' => EvoElementInstaller::version($manifest, $item['options']),
                    'restored' => false,
                    'notes' => [],
                ];
                // 途中で止まったときに、更新しない要素までゴミ箱から出さないよう、入れる直前に 1 件ずつ戻す
                $restore = $item['status'] === 'user_trashed' ? $this->restoreTrashed($item) : null;
                if ($restore !== null) {
                    if (!$restore['ok']) {
                        $items[] = $entry + ['status' => 'not_restored', 'message' => $restore['error']];
                        continue;
                    }
                    $entry['restored'] = true;
                    if ($restore['detached']) {
                        $entry['notes'][] = sprintf(lang('element_trash_detached'), $restore['name']);
                    }
                    if ($restore['skipped']) {
                        $entry['notes'][] = sprintf(lang('element_trash_skipped'), $restore['name'], $restore['skipped']);
                    }
                }
                // 親より先に入れる。初期データで失敗したら親も入れないので、流し直せば親は new のままで、両方が入る
                foreach ($item['status'] === 'new' ? $item['initial'] : [] as $initial) {
                    $initialItem = $this->installInitial($installer, $initial);
                    if ($initialItem === null) {
                        continue;
                    }
                    $initialItems[$initial->type()][] = $initialItem;
                    if ($initialItem['status'] === 'failed') {
                        $failures += 1;
                        break 2;
                    }
                }
                $result = $this->installOne($item['key'], $entry, static function () use ($installer, $item, $restore): array {
                    return $installer->install($item['manifest'], $item['options'], $restore['id'] ?? 0);
                });
                $items[] = $result;
                if ($result['status'] === 'failed') {
                    $failures += 1;
                    break;
                }
            }
            $data['types'][$type] = ['skipped' => $types[$type]['skipped'] ?? [], 'items' => $items];
        }
        foreach ($initialItems as $type => $items) {
            $data['types'][$type]['skipped'] = $data['types'][$type]['skipped'] ?? [];
            $data['types'][$type]['items'] = array_merge($data['types'][$type]['items'] ?? [], $items);
        }
        $data['failures'] = $failures;
        $this->log('Core components installed');
        return self::event('elements', $failures > 0 ? 'failed' : 'ok', $data);
    }

    /**
     * 新しく入れる要素の初期データを 1 つ入れて、結果の項目を返す。同じ名前の要素がサイトにあって何もしなかったときは null
     */
    private function installInitial(EvoElementInstaller $installer, EvoElementManifest $manifest): ?array
    {
        $key = $manifest->type() . ':' . $manifest->elementName();
        $entry = [
            'name' => $manifest->elementName(),
            'version' => $manifest->version(),
            'restored' => false,
            'notes' => [],
        ];
        $item = $this->installOne($key, $entry, static function () use ($installer, $manifest): ?array {
            return $installer->installInitial($manifest);
        });
        if ($item === null) {
            $this->log('Kept the existing element of this site instead of the initial data', ['element' => $key]);
        }
        return $item;
    }

    /**
     * $install を呼んで、結果の項目（$entry に status と message を足したもの）を返す。失敗はログに書く。
     * $install が null を返したら null
     *
     * @param callable $install EvoElementInstaller の install()・installInitial() の戻り値を返す
     */
    private function installOne(string $key, array $entry, callable $install): ?array
    {
        try {
            $result = $install();
            return $result === null ? null : $entry + ['status' => $result['status'], 'message' => ''];
        } catch (EvoElementInstallException $e) {
            $this->log('Failed to install an element', [
                'element' => $key,
                'reason' => $e->reason(),
                'error' => $e->getMessage(),
                'path' => $e->path(),
            ], 'error');
            return $entry + [
                'status' => $e->reason() === EvoElementInstallException::BODY ? 'body_missing' : 'failed',
                'message' => $e->getMessage(),
            ];
        }
    }

    /**
     * 選ばれた user_trashed の要素を、ゴミ箱の新しい 1 件から戻す
     *
     * @return array|null EvoElementTrash::restore() の戻り値。ゴミ箱に無くなっていれば null（そのまま入れる）
     */
    private function restoreTrashed(array $item): ?array
    {
        $entry = EvoElementTrash::find($item['manifest']->type(), $item['manifest']->elementName());
        if (!$entry) {
            return null;
        }
        $result = EvoElementTrash::restore((int) $entry['id']);
        $this->log(
            $result['ok'] ? 'Restored an element from the trash' : 'Could not restore an element from the trash',
            ['element' => $item['key'], 'id' => $result['id'], 'error' => $result['error']],
            $result['ok'] ? 'info' : 'error'
        );
        return $result;
    }

    /**
     * 全文書の非公開の印（privateweb・privatemgr）を計算し直す。
     * マイグレーションの記録より前に行う。記録が済むと公開側の停止が解けるので、そのあとに全件を 0 にして付け直すと、
     * 途中で止まったときや計算中に、非公開の文書が公開側に出る。前なら、失敗しても未記録のまま残り、流し直しで直る
     */
    public function recalcPrivateFlags(): array
    {
        manager()->setWebDocsAsPrivate();
        manager()->setMgrDocsAsPrivate();
        $this->log('Recalculated document private flags');
        return self::event('private_flags', 'ok');
    }

    /**
     * メールの文面やメンテナンス中メッセージなどは、言語ごとに違うので default.config.php に置けない。system_settings に行が無いときだけ、
     * そのサイトの管理画面の言語ファイルの文面を入れる（利用者が書き換えた文面・空にした文面は触らない）。
     * 失敗しても、呼ぶ側は処理を止めない
     *
     * @param string $fallbackLanguage system_settings に manager_language が無いときに使う言語
     */
    public function seedLanguageTexts(string $fallbackLanguage): array
    {
        try {
            require_once __DIR__ . '/settings_form.class.inc.php';
            $language = db()->getValue(
                db()->select('setting_value', '[+prefix+]system_settings', "setting_name='manager_language'")
            ) ?: $fallbackLanguage;
            $messages = evo()->getLexicon($language ?: 'en');
            if (!is_array($messages)) {
                return self::event('language_texts', 'skipped', ['language' => $language]);
            }
            $added = [];
            foreach (EvoSettingsForm::LANGUAGE_TEXT_KEYS as $name => $langKey) {
                if (!isset($messages[$langKey])) {
                    continue;
                }
                $exists = db()->getValue(
                    db()->select('setting_name', '[+prefix+]system_settings', "setting_name='" . db()->escape($name) . "'")
                );
                if ($exists !== false && $exists !== null) {
                    continue;
                }
                db()->insert(
                    db()->escape(['setting_name' => $name, 'setting_value' => $messages[$langKey]]),
                    '[+prefix+]system_settings'
                );
                $added[] = $name;
            }
            if ($added) {
                $this->log('Added language-dependent text settings', ['settings' => $added, 'language' => $language]);
            }
            return self::event('language_texts', 'ok', ['settings' => $added, 'language' => $language]);
        } catch (Throwable $e) {
            $this->log('Failed to add language-dependent text settings', ['error' => $e->getMessage()], 'error');
            return self::event('language_texts', 'failed', ['error' => $e->getMessage()]);
        }
    }

    /**
     * settings_version（設定を保存したバージョン、またはアップデートしたバージョン）を本体のバージョンにする
     * （アップデート待ちの判定が比べる EvoMigrator::codeVersion() と同じ値）。
     * マイグレーションの記録の前に書くので、失敗したときは未適用のまま残り、再実行できる
     */
    public function updateSettingsVersion(): array
    {
        try {
            $version = EvoMigrator::codeVersion();
            db()->replace(
                ['setting_name' => 'settings_version', 'setting_value' => db()->escape($version)],
                '[+prefix+]system_settings'
            );
        } catch (Throwable $e) {
            $this->log('Failed to update settings_version', ['error' => $e->getMessage()], 'error');
            return self::event('settings_version', 'failed', ['error' => $e->getMessage()]);
        }
        $this->log('Updated settings_version', ['version' => $version]);
        return self::event('settings_version', 'ok', ['version' => $version]);
    }

    /**
     * run(false) で流したマイグレーションを、適用済みとして記録する。
     * 記録が済むとアップデート待ちが解けるので、必須の処理がすべて成功したあとに呼ぶ
     *
     * @param string[] $ids
     */
    public function recordMigrations(EvoMigrator $migrator, array $ids): array
    {
        try {
            $migrator->recordApplied($ids);
        } catch (Throwable $e) {
            $this->log('Failed to record migrations', ['error' => $e->getMessage()], 'error');
            return self::event('record_migrations', 'failed', ['error' => $e->getMessage()]);
        }
        $this->log('Recorded applied migrations', ['migrations' => $ids]);
        return self::event('record_migrations', 'ok', ['migrations' => $ids]);
    }

    /**
     * フレンドリー URL は標準。.htaccess が無ければ sample.htaccess から置き、既存の .htaccess に書き換えの規則が無ければ
     * 目印で囲んで末尾に足す（EvoHtaccess::ensure()）。data の result は EvoHtaccess の結果の定数、base_url は渡した設置場所。
     * 置けない・足せないとき（リンクが 404 になる）は warning
     *
     * @param string $baseUrl サイトの設置場所（Web は MODX_BASE_URL、CLI は --base-url の値）
     * @param string $serverSoftware serverv('SERVER_SOFTWARE')
     */
    public function ensureHtaccess(string $baseUrl, string $serverSoftware): array
    {
        $result = EvoHtaccess::ensure(MODX_BASE_PATH, $baseUrl, false, $serverSoftware);
        $this->log('Checked .htaccess', ['result' => $result, 'base_url' => $baseUrl]);
        $fine = [EvoHtaccess::PLACED, EvoHtaccess::EXISTS, EvoHtaccess::SKIPPED, EvoHtaccess::ADDED];
        return self::event('htaccess', in_array($result, $fine, true) ? 'ok' : 'warning', ['result' => $result, 'base_url' => $baseUrl]);
    }

    /**
     * .htaccess を書き換えずに、今の状態だけを返す（サイトの設置場所が分からない呼び出し元のため）。
     * data の result は EvoHtaccess::state() の値。無い・書き換えの規則が無いときは warning
     */
    public function htaccessState(): array
    {
        $result = EvoHtaccess::state(MODX_BASE_PATH);
        $this->log('Checked .htaccess', ['result' => $result, 'written' => false]);
        return self::event('htaccess', $result === EvoHtaccess::EXISTS ? 'ok' : 'warning', ['result' => $result]);
    }

    /**
     * キャッシュの後片付け。インストール・アップデートのあとは必ず行う
     */
    public function cleanupCaches(): array
    {
        foreach (glob(MODX_CACHE_PATH . '*.idx.php') ?: [] as $file) {
            @unlink($file);
        }

        // try to chmod the cache go-rwx (for suexeced php)
        @chmod(MODX_CACHE_PATH . 'siteCache.idx.php', 0644);
        @chmod(MODX_CACHE_PATH . 'basicConfig.php', 0644);

        // 予約の日時や時刻の比べ方が変わっていることがあるので、時刻を過ぎた予約は、アップデートのあと最初のアクセスで反映させる
        evo()->clearCache(['reflectDueSchedules' => true]);
        $this->log('Cache cleared');

        // remove any locks on the manager functions so initial manager login is not blocked
        db()->truncate('[+prefix+]active_users');

        // andrazk 20070416 - release manager access
        if (is_file(MODX_CACHE_PATH . 'installProc.inc.php')) {
            @chmod(MODX_CACHE_PATH . 'installProc.inc.php', 0755);
            unlink(MODX_CACHE_PATH . 'installProc.inc.php');
        }

        // assets/cache ディレクトリが存在する場合は、サブディレクトリも含めて全て削除
        $data = [];
        if (is_dir(MODX_BASE_PATH . 'assets/cache')) {
            $cacheFailures = [];
            if (!Filesystem::deleteTree(MODX_BASE_PATH . 'assets/cache', $cacheFailures)) {
                $data['left'] = array_keys($cacheFailures);
                $this->log('Failed to remove the cache directory', [
                    'count' => count($cacheFailures),
                    'paths' => array_slice(array_keys($cacheFailures), 0, 20),
                ], 'error');
            }
        }
        return self::event('cleanup', 'ok', $data);
    }

    // ---- 手順（新規インストールだけ） ----

    /**
     * 表を作る前に呼ぶ。選んだ文字セットが utf8mb4 で、DB の既定がそうでないとき、既定を utf8mb4 にする
     * （既定が latin1 などのままだと、接続の character_set_connection がそれになり、日本語が ? で保存される）
     *
     * @return array|null 既定を変えようとしたときの changeDatabaseDefault() の出来事。変える必要が無ければ null
     */
    public function prepareDatabaseDefault(string $charset, string $collation): ?array
    {
        if ($charset !== 'utf8mb4') {
            return null;
        }
        $convert = new EvoUtf8mb4Converter();
        if ($convert->getDefaultCharset() === 'utf8mb4') {
            return null;
        }
        $before = [$convert->getDefaultCharset(), $convert->getDefaultCollation()];
        $event = $this->changeDatabaseDefault($collation);
        if ($event['status'] === 'failed') {
            return $event;
        }
        // SET CHARACTER SET は character_set_connection を DB の既定にするので、変えたあとの既定でやり直す
        db()->applyConnectionCharset();
        $this->log('Changed the database default charset to utf8mb4', [
            'from' => $before,
            'to' => ['utf8mb4', $collation],
        ]);
        return $event;
    }

    /**
     * システム設定・管理者・ロールなどの初期値（default_settings.sql と、あれば default_settings_custom.sql）。
     * data の files は流したファイル、errors はこの手順で増えたエラー（databaseResult() と同じ形）
     */
    public function installDefaultSettings(EvoSqlParser $parser): array
    {
        $this->log('Installing default settings');
        $results = [self::intoDb($parser, 'default_settings.sql')[1]];
        if (is_file(__DIR__ . '/setup/default_settings_custom.sql')) {
            $this->log('Installing custom default settings');
            $results[] = self::intoDb($parser, 'default_settings_custom.sql')[1];
        }
        $data = [
            'files' => array_column($results, 'file'),
            'errors' => array_merge([], ...array_column($results, 'errors')),
        ];
        return self::event('default_settings', $data['errors'] ? 'failed' : 'ok', $data);
    }

    /**
     * サイトを見分ける値（site_id）を作る
     */
    public function recordSiteId(): array
    {
        $this->log('Creating site_id for fresh installation');
        db()->replace(
            ['setting_name' => 'site_id', 'setting_value' => uniqid('')],
            '[+prefix+]system_settings'
        );
        return self::event('site_id', 'ok');
    }

    /**
     * サイトの URL（fixed_site_url）を書く。空なら書かない（skipped）。
     * 値は呼ぶ側が決める（Web はインストールしたときの URL。.env で SITE_URL を決めているときは空を渡す）
     */
    public function recordSiteUrl(string $url): array
    {
        if ($url === '') {
            return self::event('site_url', 'skipped');
        }
        $this->log('Setting fixed_site_url for fresh installation', ['url' => $url]);
        db()->replace(
            ['setting_name' => 'fixed_site_url', 'setting_value' => db()->escape($url)],
            '[+prefix+]system_settings'
        );
        return self::event('site_url', 'ok', ['url' => $url]);
    }

    /**
     * サンプルサイトの文書とテンプレート（sample_data.sql）。data の errors はこの手順で増えたエラー（databaseResult() と同じ形）
     */
    public function installSampleData(EvoSqlParser $parser): array
    {
        $this->log('Installing demo site data');
        [$status, $data] = self::intoDb($parser, 'sample_data.sql');
        if ($status === 'failed') {
            $this->log('Demo site installation failed', ['errors' => $parser->mysqlErrors], 'error');
        } else {
            $this->log('Demo site installation completed successfully');
        }
        return self::event('sample_data', $status, $data);
    }

    /**
     * SQL に失敗したとき、この実行で作った表だけを消す（前からあった表には触れない）。
     * 作った表が残ると、やり直しの接続のテストで接頭辞の重複になるため。
     *
     * data: left（消せなかった表）・skipped（表の一覧を読めず、前からあった表と見分けられないので何も消さなかったか）
     *
     * @param string[]|null $before 表を作る前の EvoDbTables::listNames()
     */
    public function removeCreatedTables(?array $before): array
    {
        $after = EvoDbTables::listNames();
        if ($before === null || $after === null) {
            $this->log('Skipped removing tables: could not list tables');
            return self::event('cleanup_tables', 'skipped', ['left' => [], 'skipped' => true]);
        }
        $left = [];
        foreach (array_diff($after, $before) as $table) {
            if (!db()->query(sprintf('DROP TABLE IF EXISTS `%s`', str_replace('`', '``', $table)), false)) {
                $left[] = $table;
            }
        }
        $this->log('Removed tables created by the failed installation', ['left' => $left]);
        return self::event('cleanup_tables', $left ? 'warning' : 'ok', ['left' => $left, 'skipped' => false]);
    }

    /**
     * 本体のマイグレーションをすべて適用済みとして記録する（新規インストールの DB は最初から最終形なので、流さない）。
     * 記録が済むとアップデート待ちが解けるので、必須の処理がすべて成功したあとに呼ぶ
     */
    public function recordAllMigrations(): array
    {
        try {
            (new EvoMigrator())->markAllApplied();
        } catch (Throwable $e) {
            $this->log('Failed to record migrations', ['error' => $e->getMessage()], 'error');
            return self::event('record_migrations', 'failed', ['error' => $e->getMessage()]);
        }
        $this->log('Recorded migrations as applied for fresh installation');
        return self::event('record_migrations', 'ok');
    }

    // ---- 新規インストールの並べ方 ----

    /**
     * 空の DB（か、接頭辞の表がどれも空の DB）に、表・初期データ・config.inc.php・同梱の要素を作る。
     * Web のインストーラーの実行の段が呼ぶ。
     *
     * 並び: 同梱の要素の見立て → DB の既定の文字セット → create_tables.sql → 初期設定（default_settings.sql と
     * default_settings_custom.sql）→ イベント名の同期（ここまでに失敗が無いときだけ）→ ここまでの SQL の確かめ →
     * config.inc.php → site_id → fixed_site_url → 同梱の要素 → サンプルサイト → 非公開の印の計算し直し →
     * 言語ごとに違う文面の補い・マイグレーションの記録 → .htaccess → 後片付け。
     * settings_version は '0'（未保存）のまま残す。
     *
     * 途中で終えるのは次のとき（後片付けもしない。errors に数える）:
     * - SQL の失敗（この実行で作った表だけを消す。removeCreatedTables()。config.inc.php は書かない）
     * - サンプルサイトの失敗、マイグレーションの記録の失敗（マイグレーションは記録されずアップデート待ちのまま残る。
     *   config.inc.php は、書けていれば残る）
     *
     * config.inc.php を書けない・要素の DB の書き込みの失敗は、errors に数えて先へ進む（マイグレーションは記録しない）。
     *
     * @param array $options
     *   - charset (string)・collation (string): 表の文字セットと照合順序
     *   - admin (array): 管理者の username・email・password_hash（EvoPasswordPolicy::hash() の値）
     *   - manager_language (string): 管理画面の言語（初期設定と言語ごとの文面に使う）
     *   - config (array): config.inc.php に書く DB の値（database_server・database_user・database_password・dbase・
     *     table_prefix）。database_type と database_connection_charset はここで足す
     *   - sample_data (bool): サンプルサイトを入れるか
     *   - elements (?array): 入れる要素。種類 => 名前の配列（sample_data なら installSet に sample を持つ要素、
     *     どちらでも base を持つ要素も入る）。null か省くと selectedByDefault() に従う
     *   - site_url (?string): fixed_site_url に書く値。null か空なら書かない
     *   - htaccess (?array): upgrade() と同じ。null か省くと .htaccess を書き換えず、状態だけを出来事にする
     * @return array{finished: bool, errors: int, events: array}
     *   finished は、最後の後片付けまで進んだか（errors があっても真になりうる）
     */
    public function install(array $options): array
    {
        $result = ['finished' => false, 'errors' => 0, 'events' => []];
        $charset = (string) ($options['charset'] ?? '');
        $collation = (string) ($options['collation'] ?? '');
        $language = (string) ($options['manager_language'] ?? '');
        $withSample = !empty($options['sample_data']);

        $installer = new EvoElementInstaller();
        $plan = $this->elementPlan($installer, false);

        $parser = self::sqlParser($charset, $collation);
        $admin = $options['admin'] ?? [];
        $parser->adminname = (string) ($admin['username'] ?? '');
        $parser->adminpassHash = (string) ($admin['password_hash'] ?? '');
        $parser->adminemail = (string) ($admin['email'] ?? '');
        $parser->managerlanguage = $language;

        $event = $this->prepareDatabaseDefault($charset, $collation);
        if ($event !== null) {
            $result['events'][] = $event;
        }

        // 失敗したときに、この実行で作った表だけを片付けられるよう、前からある表を控える
        $tablesBefore = EvoDbTables::listNames();

        $result['events'][] = $this->createTables($parser);
        $result['events'][] = $this->installDefaultSettings($parser);
        // 失敗したときは、イベント名の同期に進まない（欠けた表への書き込みで、エラーが重なるため）
        if (!$parser->installFailed) {
            $result['events'][] = $this->syncEventNames($parser);
        }
        $result['events'][] = $event = $this->databaseResult($parser);
        if ($event['status'] === 'failed') {
            $result['errors'] += 1;
            $result['events'][] = $this->removeCreatedTables($tablesBefore);
            return $result;
        }

        $result['events'][] = $event = $this->writeConfig(($options['config'] ?? []) + [
            'database_type' => 'pdo_mysql',
            'database_connection_charset' => $charset,
        ]);
        if ($event['status'] === 'failed') {
            $result['errors'] += 1;
        }

        $result['events'][] = $this->recordSiteId();
        $result['events'][] = $this->recordSiteUrl((string) ($options['site_url'] ?? ''));

        $names = $options['elements'] ?? null;
        $result['events'][] = $event = $this->installElements(
            $installer,
            $plan,
            static function (array $item) use ($names, $withSample): bool {
                if (!is_array($names)) {
                    return self::selectedByDefault($item);
                }
                $selected = $names[$item['manifest']->type()] ?? [];
                return EvoElementInstaller::isSelected($item['manifest'], is_array($selected) ? $selected : [], false, $withSample);
            }
        );
        $result['errors'] += $event['data']['failures'];

        if ($withSample) {
            $result['events'][] = $event = $this->installSampleData($parser);
            if ($event['status'] === 'failed') {
                $result['errors'] += 1;
                $this->log('Installation halted after demo data failure', [], 'error');
                return $result;
            }
        }

        $result['events'][] = $this->recalcPrivateFlags();

        if ($result['errors'] === 0) {
            $result['events'][] = $this->seedLanguageTexts($language);
            $result['events'][] = $event = $this->recordAllMigrations();
            if ($event['status'] === 'failed') {
                $result['errors'] += 1;
                return $result;
            }
        } else {
            $this->log('Migrations were not recorded because the installation had errors', ['errors' => $result['errors']], 'error');
            $result['events'][] = self::event('record_migrations', 'skipped', ['errors' => $result['errors']]);
        }

        if ($result['errors'] === 0) {
            $result['events'][] = $this->htaccessEvent($options['htaccess'] ?? null);
        }

        $result['events'][] = $this->cleanupCaches();
        $result['finished'] = true;
        return $result;
    }

    // ---- アップデートの並べ方 ----

    /**
     * 既存のサイトを今のコードに合わせる。Web のアップデーターと CLI が同じこの並びを呼ぶ。
     *
     * 並び: InnoDB でない本体の表の確かめ → 時差の直し方の適用 → マイグレーション（記録しない）→ create_tables.sql →
     * イベント名の同期 → utf8mb4 への変換 → ここまでの SQL の確かめ → config.inc.php の書き直し → 同梱の要素の入れ直し →
     * 非公開の印の計算し直し → 言語ごとに違う文面の補い・管理画面のテーマの切り替え・settings_version の更新・マイグレーションの記録 →
     * .htaccess → 後片付け。
     *
     * 途中で終えるのは次のとき（後片付けもしない。マイグレーションは記録されず、アップデート待ちのまま残る）:
     * - InnoDB でない本体の表が残る（何も変えていない。aborted が真）
     * - マイグレーションの失敗、SQL の失敗、settings_version の更新かマイグレーションの記録の失敗（errors に数える）
     *
     * config.inc.php を書けない・要素の DB の書き込みの失敗は、errors に数えて先へ進む（マイグレーションは記録しない）。
     *
     * @param array $options
     *   - convert_utf8mb4 (bool): 本体の表を utf8mb4 に変換するか。省くと変換しない
     *   - offset_timezone_choice (?string): 時差の直し方（EvoOffsetTimezone::choices() のどれか。選べない値は既定の直し方）。
     *     Web はオプションの画面の選択、CLI は --offset-timezone の値を渡す（CLI は選べない値を、呼ぶ前の確かめで止める）。
     *     null か省くと直し方を当てない（時差から時間帯を決められないサイトでは、移し替えのマイグレーションが
     *     直し方を含む文で止まる。利用者が選んでいないのに、既定を黙って当てないため）
     *   - elements (?array): 入れ直す要素。種類 => 名前の配列。null か省くと selectedByDefault() に従う
     *   - manager_language (?string): system_settings に manager_language が無いときに、言語ごとの文面に使う言語
     *   - switch_revostyle (bool): 管理画面のテーマが RevoStyle のサイトを AuroraFlow に切り替えるか
     *     （対象かどうかは EvoRevoStyleSwitch::pending()）。省くと切り替えない
     *   - htaccess (?array): ['base_url' => サイトの設置場所, 'server_software' => serverv('SERVER_SOFTWARE')]。
     *     CLI の migrate は --base-url を渡したときだけ、その値と空の server_software を渡す（CLI は IIS を見分けられないが、
     *     IIS は .htaccess を読まないので害が無い）。null か省くと .htaccess を書き換えず、状態だけを出来事にする
     * @return array{aborted: bool, finished: bool, errors: int, events: array}
     *   finished は、最後の後片付けまで進んだか（errors があっても真になりうる）
     * @throws RuntimeException 照合順序を読めないとき
     */
    public function upgrade(array $options): array
    {
        $result = ['aborted' => false, 'finished' => false, 'errors' => 0, 'events' => []];
        $prefix = (string) db()->table_prefix;

        $installer = new EvoElementInstaller();
        $plan = $this->elementPlan($installer, true);
        $this->log('Upgrade path selected');

        // 大きなサイトでは表の作り直しに数分かかるので、要求が切られても、時間切れにならずに最後まで進める
        ignore_user_abort(true);
        set_time_limit(0);

        // InnoDB でない本体の表が残っているうちは、マイグレーションを流さない
        // （マイグレーションがトランザクションを使えるのは、本体の表が InnoDB になってから）
        $result['events'][] = $event = $this->checkInnodb($prefix);
        if ($event['status'] === 'failed') {
            $result['aborted'] = true;
            return $result;
        }

        $collation = self::currentCollation();
        if (!$collation) {
            throw new RuntimeException('Failed to get collation');
        }
        $charset = self::charsetOf($collation);
        // 設定ファイルに書かれた値は、utf8mb4 への変換が設定ファイルを書き換える前に読む
        $configValues = self::upgradeConfigValues($charset);

        if (isset($options['offset_timezone_choice'])) {
            $result['events'][] = $this->applyOffsetChoice((string) $options['offset_timezone_choice']);
        }

        // マイグレーションは create_tables.sql より前に流す。古い形の表を baseline が直してから、
        // create_tables.sql が今の形で足りない表を作る（列を縮める処理も、utf8mb4 への変換より前に済ませる）
        $result['events'][] = $migration = $this->runMigrations();
        if ($migration['status'] === 'failed') {
            $result['errors'] += 1;
            return $result;
        }

        $parser = self::sqlParser($charset, $collation);
        $result['events'][] = $this->createTables($parser);
        $result['events'][] = $this->syncEventNames($parser);
        if (!empty($options['convert_utf8mb4'])) {
            $result['events'][] = $event = $this->convertToUtf8mb4();
            $configValues['database_connection_charset'] = $event['data']['charset'] ?? $charset;
        }
        $result['events'][] = $event = $this->databaseResult($parser);
        if ($event['status'] === 'failed') {
            $result['errors'] += 1;
            return $result;
        }

        $result['events'][] = $event = $this->writeConfig($configValues);
        if ($event['status'] === 'failed') {
            $result['errors'] += 1;
        }

        $names = $options['elements'] ?? null;
        $result['events'][] = $event = $this->installElements(
            $installer,
            $plan,
            static function (array $item) use ($names): bool {
                if (!is_array($names)) {
                    return self::selectedByDefault($item);
                }
                $selected = $names[$item['manifest']->type()] ?? [];
                return EvoElementInstaller::isSelected($item['manifest'], is_array($selected) ? $selected : [], true, false);
            }
        );
        $result['errors'] += $event['data']['failures'];

        $result['events'][] = $this->recalcPrivateFlags();

        if ($result['errors'] === 0) {
            $result['events'][] = $this->seedLanguageTexts((string) ($options['manager_language'] ?? ''));
            // settings_version を上げる前に判定する（上げたあとは対象でなくなる）
            $result['events'][] = $this->switchRevoStyle(!empty($options['switch_revostyle']));
            $result['events'][] = $event = $this->updateSettingsVersion();
            if ($event['status'] !== 'failed') {
                $result['events'][] = $event = $this->recordMigrations(new EvoMigrator(), $migration['data']['applied']);
            }
            if ($event['status'] === 'failed') {
                $result['errors'] += 1;
                return $result;
            }
        } else {
            $this->log('Migrations were not recorded because the installation had errors', ['errors' => $result['errors']], 'error');
            $result['events'][] = self::event('record_migrations', 'skipped', ['errors' => $result['errors']]);
        }

        if ($result['errors'] === 0) {
            $result['events'][] = $this->htaccessEvent($options['htaccess'] ?? null);
        }

        $result['events'][] = $this->cleanupCaches();
        $result['finished'] = true;
        return $result;
    }

    /**
     * install()・upgrade() の htaccess のオプションに従い、.htaccess を確かめる（null なら書き換えずに状態だけ）
     */
    private function htaccessEvent(?array $htaccess): array
    {
        return is_array($htaccess)
            ? $this->ensureHtaccess((string) ($htaccess['base_url'] ?? '/'), (string) ($htaccess['server_software'] ?? ''))
            : $this->htaccessState();
    }

    private function checkInnodb(string $prefix): array
    {
        $tables = self::nonInnodbTables($prefix);
        if (!$tables) {
            return self::event('innodb', 'ok');
        }
        $this->log('Upgrade aborted: core tables that are not InnoDB remain', ['tables' => $tables], 'error');
        return self::event('innodb', 'failed', ['tables' => $tables]);
    }

    /**
     * 時差と PHP の時間帯から時間帯を決められないサイトは、選んだ直し方を、移し替えのマイグレーションの前に当てる（#2025・#2048）
     */
    private function applyOffsetChoice(string $choice): array
    {
        $pending = EvoOffsetTimezone::pendingChoice();
        if ($pending === null) {
            return self::event('offset_timezone', 'skipped');
        }
        $chosen = EvoOffsetTimezone::chosen($pending, $choice);
        $data = [
            'offset' => $pending['offset'],
            'timezone' => $pending['timezone'],
            'choice' => $chosen,
            'site_timezone' => EvoOffsetTimezone::siteTimezoneFor($pending, $chosen),
        ];
        if (!EvoOffsetTimezone::applyChoice($chosen, $pending)) {
            return self::event('offset_timezone', 'skipped', $data);
        }
        $this->log('Applied the chosen fix for server_offset_time', $data);
        return self::event('offset_timezone', 'ok', $data);
    }

    /**
     * 管理画面のテーマが RevoStyle のサイトを AuroraFlow に切り替える（#2358）。システム設定とユーザーごとの設定の両方を替える。
     * 対象でなければ skipped で、ログにも書かない。
     * data の result: switched（切り替えた。system はシステム設定を替えたか、users は替えたユーザーの数）・
     * declined（利用者が切り替えないことを選んだ）・missing（切り替え先のフォルダーが無い）・failed（読み書きの失敗。error 付き）。
     * missing と failed は warning で、アップデートは止めない
     */
    private function switchRevoStyle(bool $switch): array
    {
        $data = ['from' => EvoRevoStyleSwitch::FROM, 'to' => EvoRevoStyleSwitch::TO];
        try {
            if (!EvoRevoStyleSwitch::pending()) {
                return self::event('manager_theme', 'skipped');
            }
            if (!$switch) {
                $this->log('Kept the manager theme as chosen', $data);
                return self::event('manager_theme', 'ok', $data + ['result' => 'declined']);
            }
            if (!EvoRevoStyleSwitch::targetAvailable()) {
                $this->log('Did not switch the manager theme: the theme folder is missing', $data, 'error');
                return self::event('manager_theme', 'warning', $data + ['result' => 'missing']);
            }
            $data += EvoRevoStyleSwitch::apply();
        } catch (Throwable $e) {
            $this->log('Failed to switch the manager theme', $data + ['error' => $e->getMessage()], 'error');
            return self::event('manager_theme', 'warning', $data + ['result' => 'failed', 'error' => $e->getMessage()]);
        }
        $this->log('Switched the manager theme', $data);
        return self::event('manager_theme', 'ok', $data + ['result' => 'switched']);
    }

    /**
     * 未適用のマイグレーションを流す。記録は、あとの必須の処理がすべて済んでから recordMigrations() でまとめて行う
     * （途中で失敗したら、次の実行で流し直す）。
     *
     * data: applied（流した ID）・failed（失敗した ID。ロックを取れないなど、ID が無い失敗では null）・error・
     * offset_retry（時差の移し替えが、直し方を選んでいないために止まったか）
     */
    private function runMigrations(): array
    {
        $this->log('Running migrations');
        $migration = (new EvoMigrator())->run(false);
        if ($migration['applied']) {
            $this->log('Migrations applied', ['migrations' => $migration['applied']]);
        }
        if ($migration['error'] === null) {
            return self::event('migrations', 'ok', ['applied' => $migration['applied']]);
        }
        $this->log('Migration failed', [
            'migration' => $migration['failed'],
            'error' => $migration['error'],
        ], 'error');
        return self::event('migrations', 'failed', $migration + [
            'offset_retry' => $migration['failed'] === EvoOffsetTimezone::MIGRATION_ID
                && EvoOffsetTimezone::pendingChoice() !== null,
        ]);
    }

    // ---- 内部 ----

    /**
     * SQL のファイルを流し、[status, data] を返す。このファイルで増えたエラーだけを data の errors に入れる
     */
    private static function intoDb(EvoSqlParser $parser, string $file): array
    {
        $before = count((array) $parser->mysqlErrors);
        $parser->intoDB(__DIR__ . '/setup/' . $file);
        $errors = array_slice((array) $parser->mysqlErrors, $before);
        return [$errors ? 'failed' : 'ok', ['file' => "manager/includes/setup/{$file}", 'errors' => $errors]];
    }

    private static function event(string $step, string $status, array $data = []): array
    {
        return ['step' => $step, 'status' => $status, 'data' => $data];
    }

    private function log(string $message, array $context = [], string $level = 'info'): void
    {
        if ($this->log !== null) {
            ($this->log)($message, $context, $level);
        }
    }
}
