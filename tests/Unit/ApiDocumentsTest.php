<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../manager/includes/api_manager_documents.class.inc.php';

/** リソースの API（EvoApiDocuments・EvoApiManagerDocuments）の、DB と $modx を使わない部分 */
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

    public function testPublicFieldsDoNotIncludeManagerFields(): void
    {
        $this->assertSame(
            [
                'id', 'type', 'contentType', 'pagetitle', 'longtitle', 'menutitle', 'description', 'introtext', 'alias',
                'url', 'parent', 'template', 'menuindex', 'isfolder', 'hidemenu', 'searchable', 'publishedon', 'editedon',
            ],
            EvoApiDocuments::listParams(['published' => '0'])['fields']
        );
        $this->expectException(InvalidArgumentException::class);
        EvoApiDocuments::listParams(['fields' => 'published']);
    }

    public function testManagerListParams(): void
    {
        $params = EvoApiManagerDocuments::listParams([]);
        $this->assertNull($params['published']);
        $this->assertContains('published', $params['fields']);
        $this->assertContains('has_draft', $params['fields']);
        $this->assertNotContains('content', $params['fields']);
        $this->assertNotContains('tvs', $params['fields']);

        $params = EvoApiManagerDocuments::listParams(['published' => '0', 'fields' => 'deleted,id']);
        $this->assertSame('0', $params['published']);
        $this->assertSame(['id', 'deleted'], $params['fields']);
    }

    /** @dataProvider invalidPublished */
    public function testManagerListParamsRejectsInvalidPublished($value): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid value for "published".');
        EvoApiManagerDocuments::listParams(['published' => $value]);
    }

    public static function invalidPublished(): array
    {
        return ['2' => ['2'], '空' => [''], '語' => ['true'], '配列' => [['1']]];
    }

    public function testPresentReturnsManagerFieldsAsJsonTypes(): void
    {
        $row = [
            'link_attributes' => null, 'cacheable' => '1', 'richtext' => '0', 'donthit' => '0', 'content_dispo' => '1',
            'published' => '0', 'pub_date' => '1700000000', 'unpub_date' => '0', 'publishedby' => '0',
            'editedby' => '2', 'createdon' => '1700000000', 'createdby' => '1', 'deleted' => '1', 'has_draft' => false,
        ];

        $this->assertSame(
            [
                'link_attributes' => '', 'cacheable' => true, 'richtext' => false, 'donthit' => false, 'content_dispo' => 1,
                'published' => false, 'pub_date' => date(DATE_ATOM, 1700000000), 'unpub_date' => null, 'publishedby' => 0,
                'editedby' => 2, 'createdon' => date(DATE_ATOM, 1700000000), 'createdby' => 1, 'deleted' => true,
                'has_draft' => false,
            ],
            EvoApiDocuments::present($row, array_keys($row))
        );
    }
}
