<?php

use PHPUnit\Framework\TestCase;

/** リソースのアイコンの種類と、重ねる印の決まり（#2335） */
final class ResourceIconTest extends TestCase
{
    private const NOW = 1000;
    private const SPECIAL = ['tree_page_home' => '1', 'tree_page_404' => '1', 'tree_page_unavailable' => '7', 'tree_page_unauthorized' => null];

    private static function row(array $values = []): array
    {
        return $values + [
            'id' => '12', 'type' => 'document', 'isfolder' => '0', 'contentType' => 'text/html', 'published' => '1', 'deleted' => '0',
            'pub_date' => '0', 'privateweb' => '0', 'privatemgr' => '0', 'status' => null, 'adopt_failed' => '0',
        ];
    }

    /** @dataProvider kinds */
    public function testKind(array $values, string $expected): void
    {
        $this->assertSame($expected, ResourceIcon::kind(self::row($values), self::SPECIAL));
    }

    public static function kinds(): array
    {
        return [
            'ページ' => [[], 'tree_page'],
            '知らないコンテントタイプ' => [['contentType' => 'text/plain'], 'tree_page'],
            'CSS' => [['contentType' => 'text/css'], 'tree_page_css'],
            '画像' => [['contentType' => 'image/png'], 'tree_page_image'],
            'フォルダー' => [['isfolder' => '1', 'contentType' => 'text/css'], 'tree_folder'],
            'ウェブリンク' => [['type' => 'reference', 'isfolder' => '1'], 'tree_weblink'],
            '2 つの設定に使うページは、トップを優先' => [['id' => '1', 'isfolder' => '1'], 'tree_page_home'],
            'メンテナンス中のページ' => [['id' => '7'], 'tree_page_unavailable'],
        ];
    }

    /** @dataProvider badges */
    public function testBadges(array $values, array $expected, bool $draftEnabled = true): void
    {
        $this->assertSame($expected, ResourceIcon::badges(self::row($values), $draftEnabled, self::NOW));
    }

    public static function badges(): array
    {
        $private = 'tree_badge_private';
        $scheduled = 'tree_badge_scheduled';
        return [
            'なし' => [[], []],
            '限定公開（公開側）' => [['privateweb' => '1'], [$private]],
            '限定公開（管理画面）' => [['privatemgr' => '1'], [$private]],
            '下書き' => [['status' => 'draft'], ['tree_badge_draft']],
            '採用の予約待ち' => [['status' => 'standby'], [$scheduled]],
            '採用に失敗した下書きは、別のアイコンで出す' => [['status' => 'draft', 'adopt_failed' => '1'], []],
            '下書きを使わない設定' => [['status' => 'draft'], [], false],
            '公開の予約待ち' => [['published' => '0', 'pub_date' => '1001'], [$scheduled]],
            '公開の予約待ちは、下書きの設定によらない' => [['published' => '0', 'pub_date' => '1001'], [$scheduled], false],
            '公開日が過ぎた非公開' => [['published' => '0', 'pub_date' => '999'], []],
            '公開中の公開日' => [['pub_date' => '1001'], []],
            'ゴミ箱の予約' => [['published' => '0', 'deleted' => '1', 'pub_date' => '1001'], []],
            '限定公開の下書き' => [['privateweb' => '1', 'status' => 'draft'], [$private, 'tree_badge_draft']],
            '下書きと公開の予約待ちでは、予約待ちを出す' => [['published' => '0', 'pub_date' => '1001', 'status' => 'draft'], [$scheduled]],
        ];
    }

    public function testRowWithoutDraftColumns(): void
    {
        $row = self::row(['privatemgr' => '1']);
        unset($row['status'], $row['adopt_failed']);
        $this->assertSame(['tree_badge_private'], ResourceIcon::badges($row, true, self::NOW));
    }
}
