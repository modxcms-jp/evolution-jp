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
        $this->assertSame([], EvoDraftStore::decode(['content' => '']));
        $this->assertSame([], EvoDraftStore::decode(['content' => serialize([])]));
        $this->assertFalse(EvoDraftStore::decode(['content' => 'broken']));
        $this->assertFalse(EvoDraftStore::decode(['content' => serialize('text')]));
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
