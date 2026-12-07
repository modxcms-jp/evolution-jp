<?php

/**
 * JSON Schema（draft 2020-12 の一部）の最小の検証。外部のライブラリは入れない（配布 zip の大きさを保つため）。
 *
 * 読むキーワード: type・required・properties・additionalProperties・propertyNames・enum・pattern・
 * minLength・maxLength・items・minItems・uniqueItems・$ref（同じファイルの #/$defs/名前 だけ）・$defs・
 * description・title。メモとして $schema・$comment も許す。
 * スキーマに知らないキーワードがあれば、黙って飛ばさず InvalidArgumentException にする
 * （スキーマを直したのに検証が効かない、を防ぐ）。
 *
 * データは json_decode() の結果（stdClass か配列）でも、配列だけでもよい。空の配列は object と array の両方に合う。
 * 項目どうしの決まり（list には options が要る、など）はここでは確かめない（EvoElementManifest が持つ）。
 */
final class EvoJsonSchemaLite
{
    private const KEYWORDS = [
        'type', 'required', 'properties', 'additionalProperties', 'propertyNames', 'enum', 'pattern',
        'minLength', 'maxLength', 'items', 'minItems', 'uniqueItems', '$ref', '$defs', 'description', 'title',
        '$schema', '$comment',
    ];

    /**
     * 検証してエラーの配列を返す。通れば空の配列
     *
     * @param mixed $data
     * @return array<int, array{path: string, message: string}> path は /properties/limit/default のような場所（根は空文字）
     * @throws InvalidArgumentException スキーマに知らないキーワードがあるとき
     */
    public static function validate($data, array $schema, string $path = ''): array
    {
        $errors = [];
        self::check($data, $schema, $schema, $path, $errors);
        return $errors;
    }

    /**
     * スキーマの全体を歩いて、知らないキーワードがないかを確かめる（validate は通った場所だけを確かめる）
     *
     * @throws InvalidArgumentException
     */
    public static function assertSupported(array $schema, string $path = ''): void
    {
        self::assertKeywords($schema, $path);
        foreach (['properties', '$defs'] as $key) {
            foreach ($schema[$key] ?? [] as $name => $sub) {
                if (is_array($sub)) {
                    self::assertSupported($sub, "{$path}/{$key}/" . self::escape((string) $name));
                }
            }
        }
        foreach (['items', 'additionalProperties', 'propertyNames'] as $key) {
            if (isset($schema[$key]) && is_array($schema[$key])) {
                self::assertSupported($schema[$key], "{$path}/{$key}");
            }
        }
    }

    private static function assertKeywords(array $schema, string $path): void
    {
        $unknown = array_diff(array_keys($schema), self::KEYWORDS);
        if ($unknown) {
            throw new InvalidArgumentException(
                'スキーマの ' . ($path === '' ? '根' : $path) . ' に未対応のキーワードがあります: ' . implode(', ', $unknown)
            );
        }
    }

    private static function check($data, array $schema, array $root, string $path, array &$errors): void
    {
        self::assertKeywords($schema, $path);

        if (isset($schema['$ref'])) {
            $name = self::refName($schema['$ref']);
            if (!isset($root['$defs'][$name]) || !is_array($root['$defs'][$name])) {
                throw new InvalidArgumentException("参照先がありません: {$schema['$ref']}");
            }
            self::check($data, $root['$defs'][$name], $root, $path, $errors);
        }

        if (isset($schema['type']) && !self::typeMatches($data, (array) $schema['type'])) {
            $errors[] = self::error($path, '型は ' . implode(' か ', (array) $schema['type']) . ' にしてください');
            return;
        }

        if (isset($schema['enum']) && !self::inEnum($data, $schema['enum'])) {
            $errors[] = self::error($path, '次のどれかにしてください: ' . implode(', ', array_map([self::class, 'show'], $schema['enum'])));
        }

        if (is_string($data)) {
            self::checkString($data, $schema, $path, $errors);
        } elseif (self::isObject($data)) {
            self::checkObject(self::toArray($data), $schema, $root, $path, $errors);
        } elseif ($data === [] && in_array('object', (array) ($schema['type'] ?? []), true)) {
            // 空の配列（{} を配列として読んだもの）は、スキーマが object を求めるときは空の object として見る
            self::checkObject([], $schema, $root, $path, $errors);
        } elseif (is_array($data)) {
            self::checkArray($data, $schema, $root, $path, $errors);
        }
    }

    private static function checkString(string $data, array $schema, string $path, array &$errors): void
    {
        $length = self::length($data);
        if (isset($schema['minLength']) && $length < $schema['minLength']) {
            $errors[] = self::error($path, "{$schema['minLength']} 文字以上にしてください");
        }
        if (isset($schema['maxLength']) && $length > $schema['maxLength']) {
            $errors[] = self::error($path, "{$schema['maxLength']} 文字以内にしてください");
        }
        if (isset($schema['pattern'])) {
            $regex = '~' . str_replace('~', '\~', $schema['pattern']) . '~uD';
            $matched = @preg_match($regex, $data);
            if ($matched === false) {
                throw new InvalidArgumentException("pattern を読めません: {$schema['pattern']}");
            }
            if ($matched === 0) {
                $errors[] = self::error($path, "形が合いません（{$schema['pattern']}）");
            }
        }
    }

    private static function checkObject(array $data, array $schema, array $root, string $path, array &$errors): void
    {
        foreach ($schema['required'] ?? [] as $key) {
            if (!array_key_exists($key, $data)) {
                $errors[] = self::error($path, "{$key} が必要です");
            }
        }

        $properties = $schema['properties'] ?? [];
        foreach ($data as $key => $value) {
            $key = (string) $key;
            $child = $path . '/' . self::escape($key);

            if (isset($schema['propertyNames'])) {
                $nameErrors = [];
                self::check($key, $schema['propertyNames'], $root, $child, $nameErrors);
                foreach ($nameErrors as $error) {
                    $errors[] = self::error($path, "名前 {$key}: {$error['message']}");
                }
            }

            if (isset($properties[$key])) {
                self::check($value, $properties[$key], $root, $child, $errors);
            } elseif (array_key_exists('additionalProperties', $schema)) {
                $additional = $schema['additionalProperties'];
                if ($additional === false) {
                    $errors[] = self::error($child, '使えない項目です');
                } elseif (is_array($additional)) {
                    self::check($value, $additional, $root, $child, $errors);
                }
            }
        }
    }

    private static function checkArray(array $data, array $schema, array $root, string $path, array &$errors): void
    {
        $count = count($data);
        if (isset($schema['minItems']) && $count < $schema['minItems']) {
            $errors[] = self::error($path, "{$schema['minItems']} 個以上にしてください");
        }
        if (!empty($schema['uniqueItems'])) {
            $seen = [];
            foreach ($data as $item) {
                $key = json_encode(self::toArray($item));
                if (isset($seen[$key])) {
                    $errors[] = self::error($path, '同じ値を重ねないでください');
                    break;
                }
                $seen[$key] = true;
            }
        }
        if (isset($schema['items']) && is_array($schema['items'])) {
            foreach (array_values($data) as $index => $item) {
                self::check($item, $schema['items'], $root, "{$path}/{$index}", $errors);
            }
        }
    }

    private static function refName($ref): string
    {
        if (!is_string($ref) || strpos($ref, '#/$defs/') !== 0 || strlen($ref) === 8) {
            throw new InvalidArgumentException('$ref は #/$defs/名前 の形だけ読めます');
        }
        return substr($ref, 8);
    }

    private static function typeMatches($data, array $types): bool
    {
        foreach ($types as $type) {
            switch ($type) {
                case 'object':
                    $ok = self::isObject($data) || $data === [];
                    break;
                case 'array':
                    $ok = is_array($data) && ($data === [] || array_keys($data) === range(0, count($data) - 1));
                    break;
                case 'string':
                    $ok = is_string($data);
                    break;
                case 'integer':
                    $ok = is_int($data) || (is_float($data) && floor($data) === $data && abs($data) < 1e15);
                    break;
                case 'number':
                    $ok = is_int($data) || is_float($data);
                    break;
                case 'boolean':
                    $ok = is_bool($data);
                    break;
                case 'null':
                    $ok = $data === null;
                    break;
                default:
                    throw new InvalidArgumentException("未対応の type です: {$type}");
            }
            if ($ok) {
                return true;
            }
        }
        return false;
    }

    private static function isObject($data): bool
    {
        if (is_object($data)) {
            return true;
        }
        return is_array($data) && $data !== [] && array_keys($data) !== range(0, count($data) - 1);
    }

    private static function inEnum($data, array $enum): bool
    {
        if (is_float($data) && floor($data) === $data) {
            $data = (int) $data;
        }
        return in_array($data, $enum, true);
    }

    /** stdClass を配列に直す（入れ子はそのまま。キーの比べ方だけ配列にそろえる） */
    private static function toArray($data)
    {
        return is_object($data) ? (array) $data : $data;
    }

    private static function length(string $value): int
    {
        if (function_exists('mb_strlen')) {
            return mb_strlen($value, 'UTF-8');
        }
        return (int) preg_match_all('/./su', $value);
    }

    private static function escape(string $segment): string
    {
        return str_replace(['~', '/'], ['~0', '~1'], $segment);
    }

    private static function show($value): string
    {
        return is_string($value) ? $value : (string) json_encode($value);
    }

    private static function error(string $path, string $message): array
    {
        return ['path' => $path, 'message' => $message];
    }
}
