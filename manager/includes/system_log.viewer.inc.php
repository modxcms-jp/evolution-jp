<?php

require_once __DIR__ . '/filesystem.class.inc.php';
require_once __DIR__ . '/logger.class.php';
require_once __DIR__ . '/log_file.class.inc.php';

class SystemLogViewer
{
    private const TYPE = 'system';
    private const MIN_LEVEL_PREFIX = 'min:';

    public static function levels(): array
    {
        return EvoLogger::LEVELS;
    }

    /**
     * 重さの絞り込みで受け付ける値。'' は絞り込まない、'error' はその重さだけ、'min:error' はその重さ以上。
     */
    public static function levelFilters(): array
    {
        $filters = [''];
        foreach (EvoLogger::LEVELS as $level) {
            $filters[] = $level;
            $filters[] = self::minLevelFilter($level);
        }
        return $filters;
    }

    public static function minLevelFilter(string $level): string
    {
        return self::MIN_LEVEL_PREFIX . $level;
    }

    /**
     * 記録の重さが絞り込みに合うか。重さの名前が決まった値でない記録(raw など)は、絞り込むと出さない。
     */
    public static function matchesLevel(string $filter, string $entryLevel): bool
    {
        if ($filter === '') {
            return true;
        }
        if (strpos($filter, self::MIN_LEVEL_PREFIX) !== 0) {
            return $entryLevel === $filter;
        }

        $minRank = array_search(substr($filter, strlen(self::MIN_LEVEL_PREFIX)), EvoLogger::LEVELS, true);
        $rank = array_search($entryLevel, EvoLogger::LEVELS, true);
        return $minRank !== false && $rank !== false && $rank <= $minRank;
    }

    /**
     * ログファイルの一覧。読めないフォルダがあっても止まらず、読めるところを返す。
     *
     * @param string[]|null $unreadable 読めずに飛ばしたフォルダのパスが入る(省略可)
     */
    public static function files(string $root, ?array &$unreadable = null): array
    {
        $unreadable = [];
        if (!is_dir($root)) {
            return [];
        }

        $rootPath = realpath($root);
        if ($rootPath === false) {
            return [];
        }
        $rootPath = str_replace('\\', '/', $rootPath);
        $items = [];

        foreach (self::walk($rootPath, $unreadable) as $file) {
            if (!$file->isFile()) {
                continue;
            }
            $parsed = self::parseName($file->getFilename());
            if (!$parsed) {
                continue;
            }

            $path = str_replace('\\', '/', $file->getPathname());
            $relative = ltrim(substr($path, strlen($rootPath)), '/');
            $year = '';
            $month = '';
            if (preg_match('@^([0-9]{4})/([0-9]{2})/@', $relative, $matches)) {
                $year = $matches[1];
                $month = $matches[2];
            }
            $dateTimestamp = strtotime($parsed['date'] . ' 00:00:00');
            if ($dateTimestamp === false) {
                $dateTimestamp = $file->getMTime();
            }
            $items[] = [
                'name' => EvoLogFile::displayName($file->getFilename()),
                'date' => $parsed['date'],
                'generation' => $parsed['generation'],
                'relative' => $relative,
                'year' => $year,
                'month' => $month,
                'size' => self::formatBytes($file->getSize()),
                'lines' => null,
                'path' => $path,
                'date_ts' => $dateTimestamp,
                'mtime' => $file->getMTime(),
                'modified' => date('Y-m-d H:i:s', $file->getMTime()),
            ];
        }

        // 新しい順。同じ日は、書き込み中のファイル（世代 0）、回したファイルの世代の小さい順。
        // 同じ日・同じ世代が 2 つ在るとき（以前の形と今の形など）は、更新の新しいほうを先にする
        usort($items, function ($a, $b) {
            return strcmp($b['date'], $a['date'])
                ?: ($a['generation'] <=> $b['generation'])
                ?: ($b['mtime'] <=> $a['mtime'])
                ?: strcmp((string)$b['relative'], (string)$a['relative']);
        });

        return $items;
    }

    /**
     * システムログのファイルの名前（今の形・以前の形）を分ける（EvoLogFile::parse()）。そうでなければ空の配列
     */
    private static function parseName(string $name): array
    {
        $parsed = EvoLogFile::parse($name);
        return $parsed && $parsed['type'] === self::TYPE ? $parsed : [];
    }

    /**
     * フォルダを再帰して SplFileInfo を返す。シンボリックリンクのフォルダには入らない。
     * 読めないフォルダは $unreadable に入れて飛ばす。
     *
     * @param string[] $unreadable
     * @return Generator<SplFileInfo>
     */
    private static function walk(string $dir, array &$unreadable): Generator
    {
        try {
            $children = new FilesystemIterator($dir, FilesystemIterator::SKIP_DOTS);
            // 読めないフォルダは、例外でなく警告のみ出して空になる環境もあるため先頭の取得で確かめる
            $children->rewind();
        } catch (UnexpectedValueException $e) {
            $unreadable[] = str_replace('\\', '/', $dir);
            return;
        }
        foreach ($children as $child) {
            if ($child->isDir() && !$child->isLink()) {
                yield from self::walk($child->getPathname(), $unreadable);
                continue;
            }
            yield $child;
        }
    }

    /**
     * YYYY-MM-DD の形で、実在する日付か。
     */
    public static function isValidDate(string $date): bool
    {
        if (!preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/', $date, $m)) {
            return false;
        }
        return checkdate((int)$m[2], (int)$m[3], (int)$m[1]);
    }

    /**
     * ログファイルの削除の芯。ファイル名がログのパターンに合うものだけを消し、最後まで進める。
     * 消したあとに空になった YYYY/MM・YYYY のフォルダを消す($root は残す)。
     *
     * @param string[] $paths 消すファイルのパス
     * @return array{deleted:int, failed:array<string,string>} failed は パス => 理由
     */
    public static function deleteFiles(array $paths, string $root): array
    {
        $deleted = 0;
        $failed = [];
        $rootPath = realpath($root);
        $rootPath = $rootPath === false ? '' : rtrim(str_replace('\\', '/', $rootPath), '/') . '/';
        foreach ($paths as $path) {
            $path = (string)$path;
            if (!self::parseName(basename($path))) {
                $failed[$path] = '';
                continue;
            }
            // リンク自体を消せるよう、パスそのものではなく親フォルダの実体で $root の中かを確かめる
            $dirPath = realpath(dirname($path));
            $dirPath = $dirPath === false ? '' : rtrim(str_replace('\\', '/', $dirPath), '/') . '/';
            if ($rootPath === '' || $dirPath === '/' || strpos($dirPath, $rootPath) !== 0) {
                $failed[$path] = 'outside of log directory';
                continue;
            }
            $ok = Filesystem::attempt(function () use ($path) {
                return unlink($path);
            }, $reason);
            if ($ok) {
                $deleted++;
            } else {
                $failed[$path] = (string)$reason;
            }
        }
        Filesystem::pruneEmptyDirs($root);

        return ['deleted' => $deleted, 'failed' => $failed];
    }

    /**
     * 今日から $days 日より前を消すときの境目の日付(YYYY-MM-DD)。この日より前の日付のファイルが対象。
     */
    public static function beforeForKeepDays(int $days): string
    {
        return date('Y-m-d', strtotime('-' . max(0, $days) . ' days'));
    }

    /**
     * ログをすべて消す。$before(YYYY-MM-DD)があれば、ファイル名の日付がその日より前のものだけ。
     * 消したもの・消せなかったものがあれば、終わったあとシステムログに 1 件記録する(画面・CLI・自動の片付け共通。
     * 呼び出し側では書かない)。$auto は自動の片付け(EvoLogger)からの呼び出しで、記録の文言と context で区別する。
     *
     * @return array{deleted:int, failed:array<string,string>}
     */
    public static function clear(string $root, string $before = '', bool $auto = false): array
    {
        $paths = [];
        foreach (self::files($root, $unreadable) as $file) {
            if ($before !== '' && $file['date'] >= $before) {
                continue;
            }
            $paths[] = $file['path'];
        }
        $result = self::deleteFiles($paths, $root);
        foreach ($unreadable as $dir) {
            $result['failed'][$dir] = 'unreadable directory';
        }

        if ($result['deleted'] === 0 && !$result['failed']) {
            return $result;
        }

        $context = [
            'deleted' => $result['deleted'],
            'failed' => count($result['failed']),
        ];
        if ($auto) {
            $context['auto'] = true;
        }
        if ($before !== '') {
            $context['before'] = $before;
        }
        if ($result['failed']) {
            $rootPath = rtrim(str_replace('\\', '/', (string)(realpath($root) ?: $root)), '/') . '/';
            $context['failed_paths'] = array_map(function ($path) use ($rootPath) {
                $path = str_replace('\\', '/', (string)$path);
                return strpos($path, $rootPath) === 0 ? substr($path, strlen($rootPath)) : $path;
            }, array_slice(array_keys($result['failed']), 0, 20));
        }
        evo()->logEvent(
            0,
            count($result['failed']) ? 2 : 1,
            $auto ? 'Automatically cleared old system logs' : 'Cleared system logs',
            'SystemLogViewer',
            $context
        );

        return $result;
    }

    /**
     * $since より後の、$level 以上の記録の数。新しいファイルの終わりから $maxBytes までだけを読む
     * （1 日のファイルが大きいサイトでも、画面を待たせない）。
     *
     * @return array{count:int, more:bool} more は、読まなかった古い部分が残っていて、実際はもっと多いかもしれないとき true
     */
    public static function countSince(string $root, string $level, int $since, int $maxBytes = 2097152): array
    {
        $count = 0;
        $filter = self::minLevelFilter($level);
        foreach (self::files($root) as $file) {
            if ($file['mtime'] <= $since) {
                continue;
            }
            if ($maxBytes <= 0) {
                return ['count' => $count, 'more' => true];
            }
            $handle = @fopen($file['path'], 'rb');
            if ($handle === false) {
                continue;
            }
            $size = (int)fstat($handle)['size'];
            $truncated = $size > $maxBytes;
            if ($truncated) {
                fseek($handle, -$maxBytes, SEEK_END);
                // 途中から読み始めた行は捨てる
                fgets($handle);
            }
            $maxBytes -= min($size, $maxBytes);
            $reachedOld = false;
            while (($line = fgets($handle)) !== false) {
                $entry = $line[0] === '{' ? json_decode($line, true) : null;
                if (!is_array($entry)) {
                    continue;
                }
                if ((int)strtotime((string)($entry['timestamp'] ?? '')) <= $since) {
                    $reachedOld = true;
                } elseif (self::matchesLevel($filter, (string)($entry['level'] ?? ''))) {
                    $count++;
                }
            }
            fclose($handle);
            if ($truncated && !$reachedOld) {
                return ['count' => $count, 'more' => true];
            }
        }
        return ['count' => $count, 'more' => false];
    }

    public static function latestFiles(array $files, int $limit = 100): array
    {
        return array_slice($files, 0, max(1, $limit));
    }

    public static function withLineCounts(array $files): array
    {
        foreach ($files as $index => $file) {
            if (isset($file['lines']) && $file['lines'] !== null) {
                continue;
            }
            $path = (string)array_get($file, 'path', '');
            $files[$index]['lines'] = $path !== '' ? self::countLines($path) : 0;
        }

        return $files;
    }

    public static function period(string $period): string
    {
        if (in_array($period, ['latest', 'recent30'], true)) {
            return $period;
        }

        if (preg_match('/^year:[0-9]{4}$/', $period)) {
            return $period;
        }

        return 'latest';
    }

    public static function filterFiles(array $files, string $period, string $month = ''): array
    {
        if (strpos($period, 'year:') === 0) {
            $year = substr($period, 5);
            return array_values(array_filter($files, function ($file) use ($year, $month) {
                return (string)array_get($file, 'year', '') === $year
                    && ($month === '' || (string)array_get($file, 'month', '') === $month);
            }));
        }

        if ($period === 'latest') {
            return $files;
        }

        $days = 30;
        $today = strtotime(date('Y-m-d') . ' 00:00:00');
        if ($today === false) {
            return $files;
        }
        $threshold = strtotime('-' . ($days - 1) . ' days', $today);
        if ($threshold === false) {
            return $files;
        }

        $filtered = array_values(array_filter($files, function ($file) use ($threshold) {
            return (int)array_get($file, 'date_ts', 0) >= $threshold;
        }));

        return $filtered ?: $files;
    }

    public static function months(array $files, string $period): array
    {
        if (strpos($period, 'year:') !== 0) {
            return [];
        }

        $year = substr($period, 5);
        $months = [];
        foreach ($files as $file) {
            if ((string)array_get($file, 'year', '') !== $year) {
                continue;
            }
            $month = (string)array_get($file, 'month', '');
            if ($month !== '') {
                $months[$month] = $month;
            }
        }

        krsort($months);

        return array_values($months);
    }

    public static function selectedMonth(string $month, array $months): string
    {
        if (in_array($month, $months, true)) {
            return $month;
        }

        return $months[0] ?? '';
    }

    public static function years(array $files): array
    {
        $years = [];
        foreach ($files as $file) {
            $year = (string)array_get($file, 'year', '');
            if ($year !== '') {
                $years[$year] = $year;
            }
        }

        krsort($years);

        return array_values($years);
    }

    public static function findFile(array $files, string $relative): array
    {
        foreach ($files as $file) {
            if ($file['relative'] === $relative) {
                return $file;
            }
        }

        return [];
    }

    public static function fileList(array $files): array
    {
        return array_map(function ($file) {
            return [
                'relative' => $file['relative'],
                'label' => self::fileLabel($file),
            ];
        }, $files);
    }

    public static function fileLabel(array $file): string
    {
        return sprintf(
            '%s (%s / %s lines)',
            $file['name'],
            $file['size'],
            $file['lines']
        );
    }

    public static function resolveFile(string $root, string $relative): string
    {
        if ($relative === '' || strpos($relative, "\0") !== false) {
            return '';
        }

        $rootPath = realpath($root);
        $path = realpath($root . $relative);
        if ($rootPath === false || $path === false || !is_file($path)) {
            return '';
        }

        $rootPath = rtrim(str_replace('\\', '/', $rootPath), '/') . '/';
        $path = str_replace('\\', '/', $path);
        if (strpos($path, $rootPath) !== 0) {
            return '';
        }
        if (!self::parseName(basename($path))) {
            return '';
        }

        return $path;
    }

    public static function readLatestEntries(
        string $root,
        array $files,
        string $level = '',
        string $source = '',
        string $query = '',
        string $olderCursorFile = '',
        int $olderBeforeLine = 0,
        int $limit = 20
    ): array {
        if (!$files) {
            return ['entries' => [], 'has_more' => false, 'before_line' => 0, 'cursor_file' => ''];
        }

        $startIndex = 0;
        if ($olderCursorFile !== '') {
            $startIndex = self::fileIndex($files, $olderCursorFile);
            if ($startIndex < 0) {
                return ['entries' => [], 'has_more' => false, 'before_line' => 0, 'cursor_file' => ''];
            }
        }

        $chunks = [];
        $remaining = max(1, $limit);
        $nextCursorFile = '';
        $nextBeforeLine = 0;
        $hasMore = false;
        $lastIndex = $startIndex - 1;

        for ($i = $startIndex, $count = count($files); $i < $count && $remaining > 0; $i++) {
            $lastIndex = $i;
            $fileInfo = $files[$i];
            $path = self::resolveFile($root, $fileInfo['relative']);
            if ($path === '') {
                continue;
            }

            $lineCursor = $i === $startIndex ? $olderBeforeLine : 0;
            $result = self::readEntries($path, $level, $source, $query, $lineCursor, $remaining);
            if ($result['entries']) {
                $chunks[] = array_map(function ($entry) use ($fileInfo) {
                    $entry['file'] = $fileInfo['relative'];
                    return $entry;
                }, $result['entries']);
                $remaining -= count($result['entries']);
            }

            if ($result['has_more']) {
                $hasMore = true;
                $nextCursorFile = $fileInfo['relative'];
                $nextBeforeLine = (int)$result['before_line'];
                break;
            }
        }

        if (!$hasMore && $remaining <= 0 && isset($files[$lastIndex + 1])) {
            $hasMore = true;
            $nextCursorFile = $files[$lastIndex + 1]['relative'];
            $nextBeforeLine = 0;
        }

        $entries = [];
        foreach (array_reverse($chunks) as $chunk) {
            $entries = array_merge($entries, $chunk);
        }

        return [
            'entries' => $entries,
            'has_more' => $hasMore,
            'before_line' => $nextBeforeLine,
            'cursor_file' => $nextCursorFile,
        ];
    }

    public static function readEntries(
        string $path,
        string $level = '',
        string $source = '',
        string $query = '',
        int $olderBeforeLine = 0,
        int $limit = 20
    ): array
    {
        $entries = [];
        $lineNumber = 0;
        $firstLine = 0;
        $hasMore = false;

        $file = new SplFileObject($path, 'r');
        while (!$file->eof()) {
            $line = trim((string)$file->fgets());
            $lineNumber++;
            if ($line === '' || ($lineNumber === 1 && EvoGuardedFile::isGuardLine($line))) {
                continue;
            }
            if ($olderBeforeLine > 0 && $lineNumber >= $olderBeforeLine) {
                continue;
            }

            $data = json_decode($line, true);
            if (!is_array($data)) {
                $data = [
                    'timestamp' => '',
                    'level' => 'raw',
                    'message' => $line,
                    'context' => [],
                ];
            }

            $entryLevel = strtolower((string)array_get($data, 'level', ''));
            $entrySource = (string)array_get(array_get($data, 'context', []), 'source', '');
            $encoded = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
            if ($encoded === false) {
                $encoded = $line;
            }
            if (!self::matchesLevel($level, $entryLevel)) {
                continue;
            }
            if ($source !== '' && $entrySource !== $source) {
                continue;
            }
            if ($query !== '' && stripos($encoded, $query) === false) {
                continue;
            }

            $entries[] = self::normalizeEntry($data, $lineNumber);
            if (count($entries) > $limit) {
                array_shift($entries);
                $hasMore = true;
            }
        }

        if ($entries) {
            $firstLine = (int)$entries[0]['line'];
        }

        return [
            'entries' => $entries,
            'has_more' => $hasMore,
            'before_line' => $firstLine,
        ];
    }

    public static function jsonEncode(array $payload): string
    {
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        if ($json !== false) {
            return $json;
        }

        $fallback = self::utf8Normalize($payload);
        $json = json_encode($fallback, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json !== false) {
            return $json;
        }

        return json_encode([
            'entries' => [],
            'has_more' => false,
            'before_line' => 0,
            'cursor_file' => '',
            'error' => 'Failed to encode log response: ' . json_last_error_msg(),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    private static function fileIndex(array $files, string $relative): int
    {
        foreach ($files as $index => $file) {
            if ($file['relative'] === $relative) {
                return $index;
            }
        }

        return -1;
    }

    private static function normalizeEntry(array $data, int $lineNumber): array
    {
        $context = array_get($data, 'context', []);
        if (!is_array($context)) {
            $context = [];
        }

        return [
            'line' => $lineNumber,
            'timestamp' => (string)array_get($data, 'timestamp', ''),
            'timestamp_label' => self::formatTimestamp((string)array_get($data, 'timestamp', '')),
            'level' => strtolower((string)array_get($data, 'level', 'unknown')) ?: 'unknown',
            'message' => self::plainText((string)array_get($data, 'message', '')),
            'source' => (string)array_get($context, 'source', ''),
            'caller' => is_array(array_get($context, 'caller')) ? array_get($context, 'caller') : [],
            'context' => $context,
            'raw' => $data,
        ];
    }

    private static function formatTimestamp(string $timestamp): string
    {
        if ($timestamp === '') {
            return '';
        }

        $parsed = strtotime($timestamp);
        if ($parsed === false) {
            return $timestamp;
        }

        return date('Y-m-d H:i:s', $parsed);
    }

    private static function utf8Normalize($value)
    {
        if (is_array($value)) {
            foreach ($value as $key => $item) {
                $value[$key] = self::utf8Normalize($item);
            }
            return $value;
        }

        if (is_string($value)) {
            return mb_convert_encoding($value, 'UTF-8', 'UTF-8');
        }

        return $value;
    }

    private static function plainText(string $message): string
    {
        if ($message === '' || strpos($message, '<') === false) {
            return $message;
        }

        $message = preg_replace('@<(br|/p|/div|/tr|/table|/h[1-6])\b[^>]*>@i', "\n", $message);
        $message = strip_tags($message);
        $message = html_entity_decode($message, ENT_QUOTES | ENT_HTML5, config('modx_charset', 'utf-8'));
        $lines = array_map('trim', preg_split('/\R+/u', $message) ?: []);
        $lines = array_filter($lines, function ($line) {
            return $line !== '';
        });

        return implode("\n", $lines);
    }

    private static function countLines(string $path): int
    {
        $lines = 0;
        $file = new SplFileObject($path, 'r');
        // 先頭の行（EvoGuardedFile::GUARD）は記録ではないので数えない
        if (!$file->eof() && !EvoGuardedFile::isGuardLine($file->fgets())) {
            $lines++;
        }
        while (!$file->eof()) {
            $file->fgets();
            $lines++;
        }

        return max(0, $lines - 1);
    }

    private static function formatBytes(int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB'];
        $value = $bytes;
        foreach ($units as $unit) {
            if ($value < 1024 || $unit === 'GB') {
                return sprintf('%s %s', round($value, 1), $unit);
            }
            $value = $value / 1024;
        }

        return $bytes . ' B';
    }
}
