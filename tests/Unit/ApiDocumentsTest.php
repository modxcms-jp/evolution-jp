<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../manager/includes/api_documents.class.inc.php';

/** 公開中のリソースの API（EvoApiDocuments）の、DB と $modx を使わない部分 */
final class ApiDocumentsTest extends TestCase
{
    public function testListParamsDefaults(): void
    {
        $params = EvoApiDocuments::listParams(['utm_source' => 'x']);

        $this->assertNull($params['parent']);
        $this->assertNull($params['template']);
        $this->assertSame(1, $params['depth']);
        $this->assertSame('publishedon', $params['sort']);
        $this->assertTrue($params['desc']);
        $this->assertSame(1, $params['page']);
        $this->assertSame(20, $params['per_page']);
        $this->assertContains('pagetitle', $params['fields']);
        $this->assertNotContains('content', $params['fields']);
    }

    public function testListParamsReadsValues(): void
    {
        $params = EvoApiDocuments::listParams([
            'parent' => '0', 'depth' => '10', 'template' => '3', 'sort' => 'menuindex',
            'page' => '999999999', 'per_page' => '100', 'fields' => 'url,id',
        ]);

        $this->assertSame(0, $params['parent']);
        $this->assertSame(10, $params['depth']);
        $this->assertSame(3, $params['template']);
        $this->assertSame('menuindex', $params['sort']);
        $this->assertFalse($params['desc']);
        $this->assertSame(999999999, $params['page']);
        $this->assertSame(100, $params['per_page']);
        $this->assertSame(['id', 'url'], $params['fields']);
    }

    public function testListParamsAcceptsTemplateZero(): void
    {
        // 0 はテンプレートなし
        $this->assertSame(0, EvoApiDocuments::listParams(['template' => '0'])['template']);
    }

    /** @dataProvider invalidQueries */
    public function testListParamsRejectsInvalidValues(array $query, string $name): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage("Invalid value for \"{$name}\".");
        EvoApiDocuments::listParams($query);
    }

    public static function invalidQueries(): array
    {
        return [
            'per_page が 0' => [['per_page' => '0'], 'per_page'],
            'per_page が上限より大きい' => [['per_page' => '101'], 'per_page'],
            'per_page が数でない' => [['per_page' => 'abc'], 'per_page'],
            'page が 0' => [['page' => '0'], 'page'],
            'parent が負' => [['parent' => '-1'], 'parent'],
            'parent が空' => [['parent' => ''], 'parent'],
            'parent の無い depth' => [['depth' => '2'], 'depth'],
            'depth が上限より大きい' => [['parent' => '1', 'depth' => '11'], 'depth'],
            'template が負' => [['template' => '-1'], 'template'],
            'template が空' => [['template' => ''], 'template'],
            'template が配列' => [['template' => ['3']], 'template'],
            '並べられない列' => [['sort' => 'createdby'], 'sort'],
            'sort が配列' => [['sort' => ['id']], 'sort'],
            '知らない項目' => [['fields' => 'createdby'], 'fields'],
            '一覧に無い content' => [['fields' => 'content'], 'fields'],
            'fields が配列' => [['fields' => ['id']], 'fields'],
            'fields が空' => [['fields' => ''], 'fields'],
        ];
    }

    /** @dataProvider valuesToRender */
    public function testNeedsRendering(string $value, bool $expected): void
    {
        $this->assertSame($expected, EvoApiDocuments::needsRendering($value));
    }

    public static function valuesToRender(): array
    {
        return [
            'ふつうの文' => ['お知らせ info@example.com', false],
            '空' => ['', false],
            'スニペット' => ['a [[s? &to=a@example.com]]', true],
            'チャンク' => ['{{chunk}}', true],
            'バインディング' => ['@EVAL return 1;', true],
            '条件分岐' => ['a<@IF:1>b<@ENDIF>', true],
            'コメント形式の条件分岐' => ['<!--@IF:1-->b<!--@ENDIF-->', true],
        ];
    }

    public function testPresentReturnsOnlyRequestedFieldsAsJsonTypes(): void
    {
        $row = [
            'id' => '31', 'pagetitle' => 'お知らせ', 'isfolder' => '0', 'searchable' => '1', 'url' => false,
            'publishedon' => '1700000000', 'editedon' => '0', 'content' => null, 'createdby' => '1',
        ];

        $item = EvoApiDocuments::present(
            $row,
            ['id', 'pagetitle', 'url', 'isfolder', 'searchable', 'publishedon', 'editedon', 'content']
        );

        $this->assertSame(
            [
                'id' => 31, 'pagetitle' => 'お知らせ', 'url' => null, 'isfolder' => false, 'searchable' => true,
                'publishedon' => date(DATE_ATOM, 1700000000), 'editedon' => null, 'content' => null,
            ],
            $item
        );
    }
}
