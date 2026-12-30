<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../manager/includes/api_manager_documents.class.inc.php';

/** 作成・更新の本文の確かめ（DB と $modx を使わない部分） */
final class ApiManagerDocumentsTest extends TestCase
{
    private static function read(string $body): array
    {
        return EvoApiManagerDocuments::formValues(EvoApiManagerDocuments::parseBody($body));
    }

    public function testValuesBecomeFormValues(): void
    {
        $values = self::read(
            '{"pagetitle":" a ","alias":"","parent":0,"template":3,"published":false,"searchable":true,"content_dispo":1,'
            . '"type":"reference","pub_date":"2030-01-01T09:00:00+09:00","unpub_date":null}'
        );

        $this->assertSame([
            'pagetitle' => ' a ',
            'alias' => '',
            'parent' => '0',
            'template' => '3',
            'published' => '0',
            'searchable' => '1',
            'content_dispo' => '1',
            'type' => 'reference',
            'pub_date' => '1893456000',
            'unpub_date' => '',
        ], $values['fields']);
        $this->assertSame([], $values['tvs']);
    }

    public function testTvValuesAreKept(): void
    {
        $values = self::read('{"tvs":{"text":"x","list":["a","b"],"none":[],"reset":null}}');

        $this->assertSame([], $values['fields']);
        $this->assertSame(['text' => 'x', 'list' => ['a', 'b'], 'none' => [], 'reset' => null], $values['tvs']);
    }

    public function testEmptyObjectIsAccepted(): void
    {
        $this->assertSame(['fields' => [], 'tvs' => []], self::read('{}'));
    }

    public function testSameNameInDifferentObjectsIsAccepted(): void
    {
        $values = self::read('{"content":"{\"content\":1,\"content\":2}","tvs":{"content":"}{"}}');

        $this->assertSame('{"content":1,"content":2}', $values['fields']['content']);
        $this->assertSame(['content' => '}{'], $values['tvs']);
    }

    /** @dataProvider unreadableBodies */
    public function testBodyThatIsNotOneObjectIsRefused(string $body): void
    {
        $this->expectException(InvalidArgumentException::class);

        EvoApiManagerDocuments::parseBody($body);
    }

    public function unreadableBodies(): array
    {
        return [
            'empty' => [''],
            'broken' => ['{'],
            'array' => ['[]'],
            'string' => ['"x"'],
            'null' => ['null'],
            'duplicate name' => ['{"alias":"a","alias":"b"}'],
            'duplicate name written with an escape' => ['{"alias":"a","\u0061lias":"b"}'],
            'duplicate name in tvs' => ['{"tvs":{"a":"1","a":"2"}}'],
            'too deep' => ['{"tvs":{"a":[[[[[[[[1]]]]]]]]}}'],
            'not UTF-8' => ["{\"alias\":\"\xff\"}"],
            'lone surrogate' => ['{"alias":"\ud800"}'],
        ];
    }

    /** @dataProvider refusedValues */
    public function testUnknownReadOnlyAndWrongTypeAreRefused(string $body, string $message): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        self::read($body);
    }

    public function refusedValues(): array
    {
        $cases = [
            'unknown' => ['{"pagetitel":"x"}', 'Unknown field "pagetitel".'],
            'numeric name' => ['{"1":"x"}', 'Unknown field "1".'],
        ];
        foreach (['id', 'url', 'publishedon', 'publishedby', 'editedon', 'editedby', 'createdon', 'createdby', 'deleted', 'has_draft'] as $name) {
            $cases["read-only {$name}"] = ["{\"{$name}\":1}", "\"{$name}\" is read-only."];
        }
        foreach ([
            'pagetitle' => ['1', 'null', '["a"]', '{}'],
            'content' => ['null'],
            'type' => ['"weblink"', 'null'],
            'parent' => ['"1"', '-1', '1.0', '2147483648', '99999999999999999999', 'null'],
            'published' => ['1', '"true"', 'null'],
            'content_dispo' => ['2', 'true', '"0"'],
            'pub_date' => [
                '0', '""', '"2030-01-01"', '"2030-01-01T09:00:00"', '"2030-02-30T09:00:00+09:00"',
                '"2030-01-01T24:00:00+09:00"', '"1970-01-01T00:00:00Z"', '"2039-01-01T00:00:00Z"',
            ],
            'tvs' => ['[]', 'null', '"x"'],
        ] as $name => $values) {
            foreach ($values as $value) {
                $cases["{$name} {$value}"] = ["{\"{$name}\":{$value}}", "Invalid value for \"{$name}\"."];
            }
        }
        foreach (['1', 'true', '[1]', '[null]', '{}', '[["a"]]'] as $value) {
            $cases["tvs value {$value}"] = ["{\"tvs\":{\"a\":{$value}}}", 'Invalid value for "tvs.a".'];
        }
        return $cases;
    }

    public function testDateWithZoneIsReadAsTimestamp(): void
    {
        foreach (['"2030-01-01T00:00:00Z"', '"2030-01-01T09:00+0900"', '"2029-12-31T19:00:00.5-05:00"'] as $date) {
            $this->assertSame('1893456000', self::read("{\"pub_date\":{$date}}")['fields']['pub_date'], $date);
        }
    }
}
