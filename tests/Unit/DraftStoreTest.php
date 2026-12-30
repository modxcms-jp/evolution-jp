<?php

use PHPUnit\Framework\TestCase;

final class DraftStoreTest extends TestCase
{
    public function testDecodeKeepsOnlyDraftFieldsAndTmplvars(): void
    {
        $content = serialize(['pagetitle' => 'a', 'tv12' => 'b', 'parent' => 5, 'tv12_prefix' => 'http://', 'tvname' => 'c', 'status' => 'draft']);
        $this->assertSame(['pagetitle' => 'a', 'tv12' => 'b'], EvoDraftStore::decode(['content' => $content]));
    }

    public function testDecodeTellsEmptyFromUnreadable(): void
    {
        $this->assertSame([], EvoDraftStore::decode(['content' => null]));
        $this->assertSame([], EvoDraftStore::decode(['content' => '']));
        $this->assertSame([], EvoDraftStore::decode(['content' => serialize([])]));
        $this->assertFalse(EvoDraftStore::decode(['content' => 'broken']));
        $this->assertFalse(EvoDraftStore::decode(['content' => serialize('text')]));
    }

    /**
     * @dataProvider rows
     */
    public function testToRow(string $status, string $description, array $expected): void
    {
        $row = EvoDraftStore::toRow(['elmid' => '5', 'status' => $status, 'description' => $description, 'pagetitle' => 'kept']);
        $this->assertSame($expected, [$row['status'], $row['failure_code'], $row['failure_field']]);
        $this->assertSame(['5', 'kept'], [$row['docid'], $row['pagetitle']]);
        $this->assertArrayNotHasKey('elmid', $row);
    }

    public function rows(): array
    {
        return [
            'ふつうの下書き' => ['draft', '', ['draft', '', '']],
            '予約中' => ['standby', '', ['scheduled', '', '']],
            '失敗' => ['draft', 'adopt_failed:deleted', ['failed', 'deleted', '']],
            '失敗（項目名つき）' => ['draft', 'adopt_failed:too_long:pagetitle', ['failed', 'too_long', 'pagetitle']],
            '失敗でない説明' => ['draft', 'memo', ['draft', '', '']],
        ];
    }

    public function testJoinTmplvarValues(): void
    {
        $this->assertSame(
            ['pagetitle' => 'a', 'tv1' => 'x||y', 'tv2' => 'https://example.com', 'tv3' => '', 'tv4' => 'z'],
            EvoDraftAdoption::joinTmplvarValues([
                'pagetitle' => 'a',
                'tv1' => ['x', 'y'],
                'tv2_prefix' => 'https://', 'tv2' => 'example.com',
                'tv3_prefix' => 'https://', 'tv3' => '',
                'tv4' => 'z',
            ])
        );
    }
}
