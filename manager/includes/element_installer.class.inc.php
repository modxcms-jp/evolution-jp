<?php

require_once __DIR__ . '/element_manifest.class.inc.php';
require_once __DIR__ . '/element_body.class.inc.php';
require_once __DIR__ . '/element_legacy_docblock.class.inc.php';
require_once __DIR__ . '/element_properties.class.inc.php';
require_once __DIR__ . '/element_trash.class.inc.php';
require_once __DIR__ . '/element_types.class.inc.php';

/**
 * 要素を DB に登録できなかったこと。reason() で、本体のファイルの問題（その要素だけ飛ばせる）か、DB の書き込みの失敗かを見分ける
 */
final class EvoElementInstallException extends RuntimeException
{
    /** 本体のファイルが無い・読めない。DB には何も書いていない */
    public const BODY = 'body';
    /** DB の読み書きに失敗した。途中まで書いていることがある */
    public const DATABASE = 'database';

    /** @var string */
    private $reason;
    /** @var string */
    private $path;

    public function __construct(string $reason, string $message, string $path = '')
    {
        parent::__construct($message);
        $this->reason = $reason;
        $this->path = $path;
    }

    /** self::BODY か self::DATABASE */
    public function reason(): string
    {
        return $this->reason;
    }

    /** 本体のファイルのパス（reason() が BODY のとき） */
    public function path(): string
    {
        return $this->path;
    }
}

/**
 * 同梱の要素（assets/ の manifest.json と、外から入れた旧い雛形 *.install_base.tpl）を集めて DB に登録・更新する。
 * 画面に何も出さず、セッションも読まないので、Web のインストーラー・CLI・マイグレーションから同じように呼べる
 * （assets/docs/element-manifest.md の「インストーラー」）。
 *
 *     $installer = new EvoElementInstaller();
 *     foreach ($installer->plan($installer->catalog(), $isUpgrade) as $item) {
 *         // same（版が同じ）・user_disabled（利用者が無効にしたプラグイン）・user_trashed（ゴミ箱にある）・
 *         // user_modified（本体がサイトで手直しされている）は入れない
 *         if (!in_array($item['status'], ['new', 'update'], true)) {
 *             continue;
 *         }
 *         // 新規インストールでは installSet で絞る（base は必ず、sample は $withSample のときだけ）
 *         if (!$isUpgrade && !EvoElementInstaller::isSelected($item['manifest'], [], false, $withSample)) {
 *             continue;
 *         }
 *         // 新しく入れる要素の初期データは、親より先に入れる
 *         foreach ($item['status'] === 'new' ? $item['initial'] : [] as $initial) {
 *             $installer->installInitial($initial);
 *         }
 *         $installer->install($item['manifest'], $item['options']);
 *     }
 */
final class EvoElementInstaller
{
    /** notices() の kind: 外した要素 */
    public const SKIPPED = 'skipped';
    /** notices() の kind: 注記（要素は入る） */
    public const NOTE = 'note';

    /** 登録の順。TV はテンプレートのあと（テンプレートの紐付けで、テンプレートを名前で引く） */
    public const TYPES = ['template', 'tmplvar', 'chunk', 'module', 'plugin', 'snippet'];

    /** 初期データ（要素のフォルダーの install/）に置ける種類。DB だけで動き、ファイルを読むのは登録のときだけの種類 */
    private const INITIAL_TYPES = ['template', 'tmplvar', 'chunk'];

    /** @var string 末尾に / の付いたサイトのルート */
    private $basePath;
    /** @var array<int, array{kind: string, type: string, message: string, context: array}> */
    private $notices = [];

    /**
     * @param string|null $basePath サイトのルート。省くと MODX_BASE_PATH（テストのための引数）
     */
    public function __construct(?string $basePath = null)
    {
        $this->basePath = rtrim($basePath ?? MODX_BASE_PATH, '/') . '/';
    }

    /**
     * 入れられる要素を、登録の順（self::TYPES。種類の中は manifest.json、旧い雛形の順で、それぞれパスの順）に集める。
     *
     * - assets/<種類のディレクトリ>/<名前>/manifest.json を読む。type が置き場所の種類と違うもの、読めないもの、
     *   本体のある種類で file の無いものは外す
     * - 旧い雛形は、同じ種類・同じ elementName の manifest.json があるとき、manifest.json のあるディレクトリにあるときは使わない
     *   （上書きで上げたサイトには、古い雛形と新しい manifest.json の両方が見える）
     * - ほかのプラグインが旧名（legacyNames）として持つプラグインは外す。古いファイルが残っていると、
     *   後継が止めるはずの旧プラグインを入れ直してしまう
     *
     * initial は、要素のフォルダーの install/<名前>/manifest.json（初期データ）。親の要素を新しく入れるときに
     * installInitial() で入れる。単独の要素としては返さない。
     *
     * 外した要素と旧い雛形の読み替えは notices() に入る。
     * options は install() の第 2 引数にそのまま渡すもの（旧い雛形だけが持つ）
     *
     * @return array<int, array{key: string, manifest: EvoElementManifest, options: array, initial: array<int, EvoElementManifest>}>
     */
    public function catalog(): array
    {
        $this->notices = [];
        $catalog = [];
        $superseded = [];
        foreach (self::TYPES as $type) {
            foreach ($this->collect($type) as $entry) {
                $catalog[] = $entry;
                foreach ($entry['manifest']->legacyNames() as $legacyName) {
                    $superseded[$legacyName] = true;
                }
            }
        }
        return array_values(array_filter($catalog, static function (array $entry) use ($superseded): bool {
            $manifest = $entry['manifest'];
            return $manifest->type() !== 'plugin' || !isset($superseded[$manifest->elementName()]);
        }));
    }

    /**
     * 直前の catalog() の知らせ。kind が SKIPPED のものは、読めない・本体が無いために外した要素（入らないので、呼ぶ側が利用者に知らせる）。
     * NOTE のものは、旧い雛形の読み替えの注記（要素は入る）。type は要素の種類、context の path はサイトのルートからの相対パス、
     * errors は読めなかった理由（場所と文の配列。SKIPPED で、あるときだけ）
     *
     * @return array<int, array{kind: string, type: string, message: string, context: array}>
     */
    public function notices(): array
    {
        return $this->notices;
    }

    /**
     * 要素ごとに、入れるかどうかの見立てを付ける。
     *
     * - 新規インストール（$isUpgrade が偽）: DB を見ずに、すべて new
     * - アップデート: upgrade が偽の要素は返さない。DB に行が無ければ new（同じ種類・名前がゴミ箱にあれば
     *   user_trashed。ゴミ箱から戻すのは呼ぶ側）、登録したときの版（version の列）と
     *   今の版の文字列が同じなら same、違う・どちらかが空なら update。版の大小では比べない
     *   （保守ブランチで上げた版と main の版の大小が逆になっても、入れ直しが起きるようにするため）
     * - update になる同梱の要素（EvoElementBody::isBundled()）で、行の本体が同梱のどのバージョンとも違えば user_modified
     *   （利用者の手直し。上書きしない）。下の、プラグインを整理するための update も同じ
     * - プラグインは、有効な行だけを比べる。同名の有効な行が 2 つ以上ある・旧名の有効な行がある、なら版が同じでも update
     *   （install() が整理する）。有効な行が無く無効な同名の行だけがあれば user_disabled（利用者が無効にしたもの。
     *   入れ直した控えは有効な行と並ぶので、これに当たらない）
     * - プラグインは、有効な行が無く、有効なまま削除したものがゴミ箱にあれば user_trashed（無効な同名の控えがあっても）。
     *   ゴミ箱のものが無効にして削除した行だけで、無効な同名の行が残っていれば user_disabled
     *
     * @param array<int, array{key: string, manifest: EvoElementManifest, options: array, initial: array}> $catalog
     * @return array<int, array{key: string, manifest: EvoElementManifest, options: array, initial: array, status: string}>
     */
    public function plan(array $catalog, bool $isUpgrade): array
    {
        $plan = [];
        foreach ($catalog as $entry) {
            $manifest = $entry['manifest'];
            if (!$isUpgrade) {
                $plan[] = $entry + ['status' => 'new'];
                continue;
            }
            if (!$manifest->upgrade()) {
                continue;
            }
            $plan[] = $entry + ['status' => $this->compare($manifest, self::version($manifest, $entry['options']))];
        }
        return $plan;
    }

    /**
     * インストーラーの選択から、この要素を入れるかを決める。
     * 名前で選ばれたもの、サンプルを入れるときの sample の要素、新規インストールの base の要素（必ず入れる）。
     * アップデートでは、選ばれたものだけ
     *
     * @param array<int, string> $selectedNames その種類で選ばれた elementName
     */
    public static function isSelected(EvoElementManifest $manifest, array $selectedNames, bool $isUpgrade, bool $withSample): bool
    {
        if (in_array($manifest->elementName(), $selectedNames, true)) {
            return true;
        }
        $installSet = $manifest->installSet();
        if ($withSample && in_array('sample', $installSet, true)) {
            return true;
        }
        return !$isUpgrade && in_array('base', $installSet, true);
    }

    /**
     * 画面と DB の version の列に使う版。manifest.json の version、無ければ旧い雛形の SemVer に直せなかった元の文字列
     */
    public static function version(EvoElementManifest $manifest, array $options = []): string
    {
        return $manifest->version() !== '' ? $manifest->version() : (string) ($options['version'] ?? '');
    }

    /**
     * 要素を 1 つ DB に登録・更新する。同じ名前の行があるかは、ここで DB を見て決める（plan() の見立ては使わない）。
     *
     * - 同梱の要素（EvoElementBody::isBundled()）の、ある行の更新は、本体の列を書かない（列に残した手直しを消さない）
     * - スニペット・モジュール: 同名の行があれば説明・版（同梱でない要素は本体も）を書き換え、設定値は残す。
     *   カテゴリーは新規のときだけ書く。モジュールの guid も新規のときだけ
     * - プラグイン: 旧名のプラグインを無効にする。同梱の要素は、同名の有効な最新の行（無ければ戻した行、それも無ければ
     *   無効な最新の行）を同じ ID のまま更新して有効にし、ほかの同名の有効な行は無効にする。無効な行には触れない。
     *   同梱でない要素は、同名の有効な行をすべて無効にして控えとして残し、新しい行を入れる（設定値・カテゴリーは
     *   前の行から引き継ぐ）。イベントの紐付けは、同じ行の更新では残して増えたイベントだけを足し、新しい行では
     *   manifest.json のものにそろえる。どちらも実行順を引き継ぐ。
     *   書き込みは 1 つのトランザクションで行い、失敗したら元のまま残る
     * - テンプレート: 同名の行があれば本体・説明を書き換える（カテゴリーは新規のときだけ書く）
     * - TV: 同名の行があれば書き換え（カテゴリーとテンプレートの紐付け templateAssignments は新規のときだけ書く）
     * - チャンク: 同名の行があれば、upgrade が真なら書き換え（カテゴリーは新規のときだけ書く）、偽なら元の行に触れずに「名前-版」の名前で別の行を元の行と同じカテゴリーで入れる
     *
     * $options（旧い雛形だけが使う。catalog() が作る）:
     * - body_file: 雛形のファイルの絶対パス
     * - version: SemVer に直せなかった版の文字列
     * - disabled: プラグインを無効で入れるか
     *
     * @param int $restoredId ゴミ箱から戻した行の id（戻していなければ 0）。プラグインの有効な行が無いとき、この行から引き継ぐ
     * @return array{status: string, id: int} status は installed（新しい行）か upgraded（ある行の更新・入れ直し）
     * @throws EvoElementInstallException
     */
    public function install(EvoElementManifest $manifest, array $options = [], int $restoredId = 0): array
    {
        switch ($manifest->type()) {
            case 'template':
                return $this->installTemplate($manifest, $options);
            case 'tmplvar':
                return $this->installTmplvar($manifest, $options);
            case 'chunk':
                return $this->installChunk($manifest, $options);
            case 'module':
                return $this->installModule($manifest, $options);
            case 'plugin':
                return $this->installPlugin($manifest, $options, $restoredId);
            default:
                return $this->installSnippet($manifest, $options);
        }
    }

    /**
     * 初期データを 1 つ入れる。親の要素を新しく入れる前に呼ぶ。入れたあとはサイトのものなので、
     * 同じ名前の行が DB かゴミ箱にあれば何もしない
     *
     * @return array{status: string, id: int}|null 何もしなかったときは null
     * @throws EvoElementInstallException
     */
    public function installInitial(EvoElementManifest $manifest): ?array
    {
        $type = $manifest->type();
        $definition = EvoElementTypes::get($type);
        if ($this->find($definition['table'], $definition['name_field'], $manifest->elementName())
            || EvoElementTrash::find($type, $manifest->elementName())) {
            return null;
        }
        return $this->install($manifest);
    }

    /**
     * 旧い雛形の中身から、DB に入れる本体を取り出す。スニペットは最後の <?php より後ろ（DocBlock ごと）、
     * プラグイン・モジュールは最初の <?php より後ろから最初の DocBlock を外したもの、ほかは最初の DocBlock を外したもの
     */
    public static function legacyBody(string $type, string $source): string
    {
        if ($type === 'snippet') {
            $parts = preg_split("@(//)?\s*<\?php@", $source);
            return (string) end($parts);
        }
        if ($type === 'plugin' || $type === 'module') {
            $parts = preg_split("@(//)?\s*<\?php@", $source, 2);
            $source = (string) end($parts);
        }
        return (string) preg_replace("@^.*?/\*\*.*?\*/\s+@s", '', $source, 1);
    }

    /**
     * @return array<int, array{key: string, manifest: EvoElementManifest, options: array, initial: array}>
     */
    private function collect(string $type): array
    {
        $definition = EvoElementTypes::manifest($type);
        $base = $this->basePath . 'assets/' . $definition['dir'] . '/';
        $entries = [];
        $names = [];
        $manifestDirs = [];

        $files = glob($base . '*/manifest.json') ?: [];
        natcasesort($files);
        foreach ($files as $file) {
            $relative = substr($file, strlen($this->basePath));
            $manifestDirs[dirname($file)] = true;
            try {
                $manifest = EvoElementManifest::fromFile($relative, $this->basePath);
                if ($manifest->type() !== $type) {
                    throw new EvoElementManifestException(
                        [['path' => '/type', 'message' => "置き場所の種類 {$type} と違います: " . $manifest->type()]],
                        $relative
                    );
                }
            } catch (EvoElementManifestException $e) {
                $this->notices[] = [
                    'kind' => self::SKIPPED,
                    'type' => $type,
                    'message' => 'manifest.json を読めないので、この要素は入れません',
                    'context' => ['path' => $relative, 'errors' => $e->errors()],
                ];
                continue;
            }
            $names[$manifest->elementName()] = true;
            if ($definition['body_field'] !== null && $manifest->file() === '') {
                $this->notices[] = [
                    'kind' => self::SKIPPED,
                    'type' => $type,
                    'message' => 'manifest.json に file が無いので、この要素は入れません',
                    'context' => ['path' => $relative],
                ];
                continue;
            }
            $entries[] = [
                'key' => $type . ':' . $manifest->elementName(),
                'manifest' => $manifest,
                'options' => [],
                'initial' => $this->collectInitial(dirname($relative)),
            ];
        }

        $templates = array_merge(
            glob($base . '*/*.install_base.tpl') ?: [],
            glob($base . '*.install_base.tpl') ?: []
        );
        natcasesort($templates);
        foreach ($templates as $file) {
            if ($type === 'plugin' && strpos($file, '/mgr_custom/') !== false) {
                continue;
            }
            if (isset($manifestDirs[dirname($file)])) {
                continue;
            }
            $relative = substr($file, strlen($this->basePath));
            $notes = [];
            try {
                $data = EvoLegacyDocblock::parseFile($file, $type, $notes);
                if (!$data) {
                    continue;
                }
                $manifest = EvoElementManifest::fromArray($data, '', true);
            } catch (EvoElementManifestException $e) {
                $this->notices[] = [
                    'kind' => self::SKIPPED,
                    'type' => $type,
                    'message' => '旧い雛形を読めないので、この要素は入れません',
                    'context' => ['path' => $relative, 'errors' => $e->errors()],
                ];
                continue;
            }
            if (isset($names[$manifest->elementName()])) {
                continue;
            }
            $options = ['body_file' => $file, 'version' => '', 'disabled' => false];
            foreach ($notes as $note) {
                if ($note['kind'] === 'legacy_version') {
                    $options['version'] = (string) $note['value'];
                } elseif ($note['kind'] === 'legacy_disabled') {
                    $options['disabled'] = (bool) (int) $note['value'];
                }
            }
            if ($notes) {
                $this->notices[] = [
                    'kind' => self::NOTE,
                    'type' => $type,
                    'message' => '旧い雛形を読み替えました',
                    'context' => ['path' => $relative, 'notes' => $notes],
                ];
            }
            $entries[] = [
                'key' => $type . ':' . $manifest->elementName(),
                'manifest' => $manifest,
                'options' => $options,
                'initial' => [],
            ];
        }
        return $entries;
    }

    /**
     * 要素のフォルダー（サイトのルートからの相対パス）の install/ にある初期データ。読めないもの・置けないものは notices() に入れて外す
     *
     * @return array<int, EvoElementManifest>
     */
    private function collectInitial(string $directory): array
    {
        $files = glob("{$this->basePath}{$directory}/install/*/manifest.json") ?: [];
        natcasesort($files);
        $manifests = [];
        foreach ($files as $file) {
            $relative = substr($file, strlen($this->basePath));
            try {
                $manifest = EvoElementManifest::fromFile($relative, $this->basePath);
                $error = self::initialError($manifest);
                if ($error !== '') {
                    throw new EvoElementManifestException([['path' => '', 'message' => $error]], $relative);
                }
            } catch (EvoElementManifestException $e) {
                $this->notices[] = [
                    'kind' => self::SKIPPED,
                    'type' => 'chunk',
                    'message' => '初期データの manifest.json を読めないので、入れません',
                    'context' => ['path' => $relative, 'errors' => $e->errors()],
                ];
                continue;
            }
            $manifests[] = $manifest;
        }
        return $manifests;
    }

    /** 初期データとして install/ に置けない理由。置けるなら空文字 */
    public static function initialError(EvoElementManifest $manifest): string
    {
        if (!in_array($manifest->type(), self::INITIAL_TYPES, true)) {
            return 'install/ に置けるのはチャンク・テンプレート・TV だけです: ' . $manifest->type();
        }
        if ($manifest->upgrade()) {
            return 'install/ の要素はサイトのものになるので、upgrade を true にできません';
        }
        if ($manifest->type() !== 'tmplvar' && $manifest->file() === '') {
            return 'file がありません';
        }
        return '';
    }

    /** DB の今の状態を読んで、status() で見立てる */
    private function compare(EvoElementManifest $manifest, string $version): string
    {
        $type = $manifest->type();
        $definition = EvoElementTypes::get($type);
        $table = '[+prefix+]' . $definition['table'];
        if (!db()->tableExists($table)) {
            return 'new';
        }

        $name = $manifest->elementName();
        $where = sprintf("`%s`='%s'", $definition['name_field'], db()->escape($name));
        if ($type === 'plugin') {
            $where .= " AND `disabled`='0'";
        }
        // 重複した有効なプラグインは、最新の行を見る（実行されるのも、install() が残すのもこの行）
        $rs = db()->select('*', $table, $where, 'id DESC');
        if (!$rs) {
            return 'new';
        }

        $found = ['enabled' => 0, 'disabled' => 0, 'legacy' => 0, 'trashed' => null];
        if ($type === 'plugin') {
            $found['enabled'] = (int) db()->count($rs);
            $legacyNames = $manifest->legacyNames();
            if ($legacyNames) {
                $found['legacy'] = (int) db()->getValue(
                    'COUNT(id)',
                    $table,
                    sprintf("`name` IN ('%s') AND `disabled`='0'", implode("','", db()->escape($legacyNames)))
                );
            }
        }
        $found['row'] = db()->getRow($rs) ?: null;
        if (!$found['row']) {
            if ($type === 'plugin') {
                $found['disabled'] = (int) db()->getValue(
                    'COUNT(id)',
                    $table,
                    sprintf("`name`='%s' AND `disabled`='1'", db()->escape($name))
                );
            }
            $found['trashed'] = EvoElementTrash::find($type, $name);
        }
        return self::status($manifest, $version, $found);
    }

    /**
     * 見立て（plan() の status）を決める
     *
     * @param array{row: ?array, enabled: int, disabled: int, legacy: int, trashed: ?array} $found
     *     row は同じ名前の行（プラグインは有効な行）。enabled・disabled・legacy はプラグインの、同名の有効な行・
     *     無効な行・旧名の有効な行の数（disabled は row が無いときだけ）。trashed は row が無いときのゴミ箱の行
     */
    private static function status(EvoElementManifest $manifest, string $version, array $found): string
    {
        ['row' => $row, 'trashed' => $trashed] = $found;
        $update = $row && self::isModified($manifest, $row) ? 'user_modified' : 'update';
        if ($manifest->type() === 'plugin') {
            if ($found['enabled'] > 1) {
                return $update;
            }
            if (!$row && $trashed && (!$trashed['disabled'] || !$found['disabled'])) {
                return 'user_trashed';
            }
            if ($found['legacy']) {
                return $update;
            }
            if (!$row && $found['disabled']) {
                return 'user_disabled';
            }
        }
        if (!$row) {
            return $manifest->type() !== 'plugin' && $trashed ? 'user_trashed' : 'new';
        }
        if ($version !== '' && $version === self::installedVersion($row)) {
            return 'same';
        }
        return $update;
    }

    /** DB の行の本体が、サイトで手直しされた同梱の要素か */
    private static function isModified(EvoElementManifest $manifest, array $row): bool
    {
        // 'file' の行は本体の列を実行しない（列に残した手直しは、アップデートで見ない・書かない）
        if (!EvoElementBody::isBundled($manifest) || EvoElementBody::isFileRow($row)) {
            return false;
        }
        $field = EvoElementTypes::manifest($manifest->type())['body_field'];
        try {
            return !EvoElementBody::isBundledBody($manifest, (string) ($row[$field] ?? ''));
        } catch (EvoElementManifestException $e) {
            // 同梱の本体を読めない。install() が body_missing として知らせ、DB の本体は書き換えない
            return false;
        }
    }

    /**
     * DB の行に登録されている定義の版。アップデーターはマイグレーションより先に比べるので、version の列が無い・空の行は、
     * 説明文の先頭の <strong>版</strong>（マイグレーションが version の列へ移す前の書き方）から読む
     */
    private static function installedVersion(array $row): string
    {
        $version = (string) ($row['version'] ?? '');
        if ($version !== '') {
            return $version;
        }
        return EvoElementManifest::splitDescriptionVersion((string) ($row['description'] ?? ''))['version'];
    }

    private function installTemplate(EvoElementManifest $manifest, array $options): array
    {
        $name = $manifest->elementName();
        $fields = [
            'content' => $this->body($manifest, $options),
            'description' => $manifest->description(),
        ] + self::meta($manifest, $options);

        $row = $this->find('site_templates', 'templatename', $name);
        if (!$row) {
            return self::result('installed', $this->insertElement('template', $fields + $this->newRowCategory($manifest) + ['templatename' => $name]));
        }
        $this->update($fields, 'site_templates', sprintf("templatename='%s'", db()->escape($name)));
        return self::result('upgraded', $row['id']);
    }

    private function installTmplvar(EvoElementManifest $manifest, array $options): array
    {
        $name = $manifest->elementName();
        $tv = $manifest->tv();
        $fields = [
            'type' => $tv['inputType'],
            'caption' => $tv['caption'],
            'description' => $manifest->description(),
            'elements' => $tv['inputOptions'],
            'default_text' => $tv['default'],
            'display' => $tv['outputWidget'],
            'display_params' => $tv['outputWidgetParams'],
        ] + self::meta($manifest, $options);

        $row = $this->find('site_tmplvars', 'name', $name);
        if ($row) {
            $this->update($fields, 'site_tmplvars', sprintf('id=%d', $row['id']));
            return self::result('upgraded', $row['id']);
        }

        $result = self::result('installed', $this->insertElement('tmplvar', $fields + $this->newRowCategory($manifest) + ['name' => $name]));
        foreach ($tv['templateAssignments'] as $templateName) {
            $template = $this->find('site_templates', 'templatename', $templateName);
            if (!$template) {
                continue;
            }
            db()->insert(
                ['tmplvarid' => $result['id'], 'templateid' => (int) $template['id']],
                '[+prefix+]site_tmplvar_templates'
            );
            // この表には AUTO_INCREMENT の列が無く、成功しても insert() は 0 を返すので、エラー番号だけで確かめる
            if (db()->getLastErrorNo()) {
                throw self::databaseFailure();
            }
        }
        return $result;
    }

    private function installChunk(EvoElementManifest $manifest, array $options): array
    {
        $name = $manifest->elementName();
        $fields = [
            'name' => $name,
            'description' => $manifest->description(),
            'snippet' => $this->body($manifest, $options),
        ] + self::meta($manifest, $options);

        $row = $this->find('site_htmlsnippets', 'name', $name);
        if (!$row) {
            return self::result('installed', $this->insertElement('chunk', $fields + $this->newRowCategory($manifest)));
        }
        if ($manifest->upgrade()) {
            $this->update($fields, 'site_htmlsnippets', sprintf("name='%s'", db()->escape($name)));
            return self::result('upgraded', $row['id']);
        }

        // 上書きしないチャンクは、利用者の行に触れず、今の本体の版を名前に付けた別の行として入れる
        $swapName = $name . '-' . str_replace('.', '_', (string) evo()->getVersionData('version'));
        for ($i = 0; $i < 100; $i++) {
            $fields['name'] = $i ? sprintf('%s(%s)', $swapName, $i) : $swapName;
            if (!$this->find('site_htmlsnippets', 'name', $fields['name'])) {
                break;
            }
        }
        return self::result('upgraded', $this->insertElement('chunk', $fields + ['category' => (int) $row['category']]));
    }

    private function installModule(EvoElementManifest $manifest, array $options): array
    {
        $name = $manifest->elementName();
        $body = $this->body($manifest, $options);
        $fields = [
            'description' => $manifest->description(),
            'enable_sharedparams' => (int) $manifest->sharedParams(),
        ] + self::meta($manifest, $options);

        $row = $this->find('site_modules', 'name', $name);
        if (!$row) {
            return self::result('installed', $this->insertElement('module', $fields + self::bodyFields('modulecode', $body, $manifest, null) + [
                'name' => $name,
                'guid' => $manifest->guid(),
                'properties' => self::propertiesJson($manifest, null),
            ] + $this->newRowCategory($manifest)));
        }
        $fields['properties'] = self::propertiesJson($manifest, $row['properties']);
        $fields += self::bodyFields('modulecode', $body, $manifest, $row);
        $this->update($fields, 'site_modules', sprintf("name='%s'", db()->escape($name)));
        return self::result('upgraded', $row['id']);
    }

    private function installSnippet(EvoElementManifest $manifest, array $options): array
    {
        $name = $manifest->elementName();
        $body = $this->body($manifest, $options);
        $fields = [
            'description' => $manifest->description(),
        ] + self::meta($manifest, $options);

        $row = $this->find('site_snippets', 'name', $name);
        if (!$row) {
            return self::result('installed', $this->insertElement('snippet', $fields + self::bodyFields('snippet', $body, $manifest, null) + [
                'name' => $name,
                'properties' => self::propertiesJson($manifest, null),
            ] + $this->newRowCategory($manifest)));
        }
        $fields['properties'] = self::propertiesJson($manifest, $row['properties']);
        $fields += self::bodyFields('snippet', $body, $manifest, $row);
        $this->update($fields, 'site_snippets', sprintf("name='%s'", db()->escape($name)));
        return self::result('upgraded', $row['id']);
    }

    private function installPlugin(EvoElementManifest $manifest, array $options, int $restoredId): array
    {
        $body = $this->body($manifest, $options);
        return $this->transaction(function () use ($manifest, $options, $restoredId, $body): array {
            return $this->writePlugin($manifest, $options, $restoredId, $body);
        });
    }

    private function writePlugin(EvoElementManifest $manifest, array $options, int $restoredId, string $body): array
    {
        $name = $manifest->elementName();

        $legacyNames = $manifest->legacyNames();
        if ($legacyNames) {
            $this->update(
                ['disabled' => 1],
                'site_plugins',
                sprintf("`name` IN ('%s')", implode("','", db()->escape($legacyNames)))
            );
        }

        // 同名の有効な行（重複していればすべて）。新しいものから並べ、設定値は先頭の行から引き継ぐ
        $enabledWhere = sprintf("name='%s' AND disabled='0'", db()->escape($name));
        $previous = [];
        $rs = db()->select('*', '[+prefix+]site_plugins', $enabledWhere, 'id DESC');
        while ($row = db()->getRow($rs)) {
            $previous[] = $row;
        }
        if (!$previous && $restoredId) {
            $row = db()->getRow(db()->select('*', '[+prefix+]site_plugins', where('id', '=', $restoredId)));
            if ($row) {
                $previous[] = $row;
            }
        }
        $latest = $previous[0] ?? null;
        $isBundled = EvoElementBody::isBundled($manifest);
        // 有効な行の無い同梱の要素（利用者が無効にしたもの）は、無効な最新の行を使う
        if (!$latest && $isBundled) {
            $latest = db()->table('site_plugins')->where('name', $name)->orderBy('id', 'desc')->first();
            if ($latest) {
                $previous[] = $latest;
            }
        }

        $fields = [
            'description' => $manifest->description(),
            'properties' => self::propertiesJson($manifest, $latest ? $latest['properties'] : null),
            'disabled' => (int) !empty($options['disabled']),
        ] + self::meta($manifest, $options);

        if ($latest && $isBundled) {
            // 同じ行を更新する。カテゴリー・エラー出力・共有設定のモジュール・作成日時などは、書かずに残す
            $pluginId = (int) $latest['id'];
            db()->table('site_plugins')
                ->where('id', $pluginId)
                ->update($fields + self::bodyFields('plugincode', $body, $manifest, $latest));
            db()->table('site_plugins')
                ->where('name', $name)
                ->where('disabled', 0)
                ->where('id', '!=', $pluginId)
                ->update(['disabled' => 1]);
        } else {
            if ($latest) {
                // 版が同じでも、利用者の手直しを控えとして残すため、同名の有効な行をすべて無効にして入れ直す
                $this->update(['disabled' => 1], 'site_plugins', $enabledWhere);
            }
            $pluginId = $this->insertElement('plugin', $fields + [
                'name' => $name,
                'moduleguid' => $manifest->guid(),
                'category' => $latest ? (int) $latest['category'] : $this->categoryId($manifest->category()),
            ] + self::bodyFields('plugincode', $body, $manifest, null));
        }

        $this->bindEvents($pluginId, $manifest, $previous);
        return self::result($latest ? 'upgraded' : 'installed', $pluginId);
    }

    /**
     * プラグインのイベントの紐付けを書く。新しい行は manifest.json の events にそろえる。同じ行を更新したとき（同梱の要素）は、
     * 今の紐付けを残し、その行のバージョンより後に増えたイベント（eventsSince）だけを足す。
     * 実行順は入れ替える前の行（同じ行を含む）から引き継ぐ。重複していた場合は、利用者が設定した値（既定の 0 より大きい値）を残す
     *
     * @param array<int, array> $previous 入れ替える前の行（更新する前の列の値を持つ）
     */
    private function bindEvents(int $pluginId, EvoElementManifest $manifest, array $previous): void
    {
        $versions = array_column($previous, 'version', 'id');
        $isUpdate = isset($versions[$pluginId]);
        $events = $isUpdate ? $manifest->eventsAddedAfter((string) $versions[$pluginId]) : $manifest->events();
        $eventIds = $events ? db()->table('system_eventnames')->whereIn('name', $events)->column('id') : [];
        if ($isUpdate) {
            $current = db()->table('site_plugin_events')->where('pluginid', $pluginId)->column('evtid');
            $eventIds = array_unique(array_map('intval', array_merge($current, $eventIds)));
        }

        // 同じ行を更新するときは、紐付けを消す前に実行順を読み終える
        $priorities = [];
        $rows = db()->table('site_plugin_events')->whereIn('pluginid', array_column($previous, 'id'))->get(['evtid', 'priority']);
        foreach ($rows as $row) {
            $eventId = (int) $row['evtid'];
            $priority = (int) $row['priority'];
            $priorities[$eventId] = max($priorities[$eventId] ?? $priority, $priority);
        }

        db()->table('site_plugin_events')->where('pluginid', $pluginId)->delete();
        foreach ($eventIds as $eventId) {
            db()->table('site_plugin_events')->insert([
                'pluginid' => $pluginId,
                'evtid' => (int) $eventId,
                'priority' => $priorities[(int) $eventId] ?? 0,
            ]);
        }
    }

    /**
     * $work を 1 つのトランザクションで行う。失敗したら書き込みを取り消して例外を投げる
     *
     * @throws EvoElementInstallException
     */
    private function transaction(callable $work): array
    {
        $this->check(db()->query('START TRANSACTION', false));
        try {
            $result = $work();
            $this->check(db()->query('COMMIT', false));
        } catch (Throwable $e) {
            db()->query('ROLLBACK', false);
            if ($e instanceof EvoDbException) {
                throw new EvoElementInstallException(EvoElementInstallException::DATABASE, $e->getMessage());
            }
            throw $e;
        }
        return $result;
    }

    /**
     * 行に書く本体の列と body_source。同梱の要素は同梱のファイルを実行し（'file'）、ほかは本体の列を実行する（'db'）。
     * 同梱の要素の本体の列は、新しい行にだけ書く（ある行の列に残る手直しを消さない）
     *
     * @param array|null $row 書き換える行。新しい行は null
     * @return array<string, string>
     */
    private static function bodyFields(string $field, string $body, EvoElementManifest $manifest, ?array $row): array
    {
        if (!EvoElementBody::isBundled($manifest)) {
            return [$field => $body, 'body_source' => EvoElementBody::SOURCE_DB];
        }
        $fields = ['body_source' => EvoElementBody::SOURCE_FILE];
        if ($row === null) {
            $fields[$field] = $body;
        }
        return $fields;
    }

    /**
     * DB に入れる本体。manifest.json の file は先頭の <?php の行を外したもの、旧い雛形は legacyBody()
     *
     * @throws EvoElementInstallException 本体のファイルが無い・読めない
     */
    private function body(EvoElementManifest $manifest, array $options): string
    {
        if ($manifest->relativePath() === '') {
            $path = (string) ($options['body_file'] ?? '');
            $source = $path !== '' && is_file($path) ? file_get_contents($path) : false;
            if ($source === false) {
                throw new EvoElementInstallException(EvoElementInstallException::BODY, "本体のファイルがありません: {$path}", $path);
            }
            return self::legacyBody($manifest->type(), $source);
        }

        $path = $this->basePath . $manifest->directoryPath() . '/' . $manifest->file();
        if ($manifest->file() === '' || !is_file($path)) {
            throw new EvoElementInstallException(EvoElementInstallException::BODY, "本体のファイルがありません: {$path}", $path);
        }
        try {
            $body = $manifest->body();
        } catch (EvoElementManifestException $e) {
            throw new EvoElementInstallException(EvoElementInstallException::BODY, $e->getMessage(), $path);
        }
        if ($body === null) {
            throw new EvoElementInstallException(EvoElementInstallException::BODY, "本体のファイルを読めません: {$path}", $path);
        }
        return $body;
    }

    /**
     * 要素の行に書く manifest_path と version。
     * manifest_path はサイトのルートからの相対パス。旧い雛形は manifest.json が無いので NULL。アップデートで入れ直さない
     * チャンク・テンプレート・TV も、入れたあとはサイトのもので、ファイルとのつながりが無いので NULL
     *
     * @return array{manifest_path: ?string, version: string}
     */
    private static function meta(EvoElementManifest $manifest, array $options): array
    {
        $isSiteOwned = in_array($manifest->type(), self::INITIAL_TYPES, true) && !$manifest->upgrade();
        return [
            'manifest_path' => $manifest->relativePath() !== '' && !$isSiteOwned ? $manifest->relativePath() : null,
            'version' => self::version($manifest, $options),
        ];
    }

    /**
     * DB に書く properties 列の JSON（形は EvoElementProperties）。
     * サイトの利用者が選んだ設定値は、DB の今の値を残す（残し方は EvoElementProperties::carryOverValues()）。
     * 定義は manifest.json にあるので書かない。旧い雛形から入れる要素だけが、定義を持つ
     *
     * @param string|null $stored 今の行の properties 列（新規なら null）
     */
    private static function propertiesJson(EvoElementManifest $manifest, ?string $stored): string
    {
        $definitions = $manifest->properties();
        $values = EvoElementProperties::carryOverValues((string) $stored, $definitions);
        return EvoElementProperties::encode($values, $manifest->relativePath() !== '' ? null : ($definitions ?: null));
    }

    /** 新しい行に書くカテゴリー。既存の行を上書きするときは書かない（利用者が変えた名前や移した先を戻さない） */
    private function newRowCategory(EvoElementManifest $manifest): array
    {
        return ['category' => $this->categoryId($manifest->category())];
    }

    /** カテゴリーの ID（無ければ作る）。名前が空なら 0 */
    private function categoryId(string $category): int
    {
        if ($category === '') {
            return 0;
        }
        $row = $this->find('categories', 'category', $category);
        return $row ? (int) $row['id'] : $this->insert(['category' => $category], 'categories');
    }

    /** $field が $value の最初の行。無ければ null */
    private function find(string $table, string $field, string $value): ?array
    {
        $rs = db()->select('*', '[+prefix+]' . $table, sprintf("`%s`='%s'", $field, db()->escape($value)), '', 1);
        if (!$rs) {
            throw self::databaseFailure();
        }
        return db()->getRow($rs) ?: null;
    }

    private function insert(array $fields, string $table): int
    {
        $id = db()->insert(db()->escape($fields), '[+prefix+]' . $table);
        $this->check($id);
        return (int) $id;
    }

    /** 新しい行を入れる。作成日時だけを記録する（アップデーターとインストーラーは利用者の編集ではないので、更新日時は 0 のまま） */
    private function insertElement(string $type, array $fields): int
    {
        return $this->insert(
            $fields + EvoElementTypes::stampFields($type, true, false),
            EvoElementTypes::get($type)['table']
        );
    }

    private function update(array $fields, string $table, string $where): void
    {
        $this->check(db()->update(db()->escape($fields), '[+prefix+]' . $table, $where));
    }

    /** 書き込みの成否を、戻り値と直前のエラー番号の両方で確かめる */
    private function check($result): void
    {
        if (!$result || db()->getLastErrorNo()) {
            throw self::databaseFailure();
        }
    }

    private static function databaseFailure(): EvoElementInstallException
    {
        return new EvoElementInstallException(EvoElementInstallException::DATABASE, (string) db()->getLastError());
    }

    /**
     * @return array{status: string, id: int}
     */
    private static function result(string $status, $id): array
    {
        return ['status' => $status, 'id' => (int) $id];
    }
}
