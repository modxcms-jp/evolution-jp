<?php

/**
 * 予約の公開・公開終了・下書きの予約を、反映の対象にする条件の 1 か所。
 * DocumentParser::updatePublishStatus() と EvoDraftStore が反映に使い、synccache が次に反映する時刻を求めるのに使う。
 * 条件には「時刻が来たか」の比較を含めない（呼び出し側が「列<=今」や「今<列」を足す）。
 *
 * 状態を持たない静的クラス。
 */
final class EvoPublishSchedule
{
    /**
     * 公開の予約。公開終了日が過ぎた文書（予約で公開が終わった文書）は対象にしない
     */
    public static function publishWhere(int $now): string
    {
        return sprintf(
            'published=0 AND pub_date!=0 AND (unpub_date=0 OR (pub_date<=unpub_date AND %d<unpub_date))',
            $now
        );
    }

    /**
     * 公開終了の予約
     */
    public static function unpublishWhere(): string
    {
        return 'published=1 AND unpub_date!=0 AND (pub_date=0 OR pub_date<=unpub_date)';
    }

    /**
     * 下書きの予約
     */
    public static function draftWhere(): string
    {
        return "pub_date!=0 AND status='standby' AND element='resource'";
    }

    /**
     * 手で公開・非公開にするとき、予約の日付のうち 0 にする列（列 => 0）。0 にしないと、次の予約の反映が手の操作を元に戻す。
     * 公開では、未来の公開日（まだ公開日になっていない）と、過ぎた公開終了日（すぐ非公開に戻る）を外す。
     * 非公開では、過ぎた公開日（反映が公開し直す）を外す。ほかは外さない（未来の公開日がある非公開は、予約が残る）。
     * 文書（DocAPI）とチャンクが同じ決まりを使う
     *
     * @return array<string, int>
     */
    public static function manualDates(bool $publish, int $pubDate, int $unpubDate, int $now): array
    {
        $clear = [];
        if ($publish) {
            if ($now < $pubDate) {
                $clear['pub_date'] = 0;
            }
            if ($unpubDate !== 0 && $unpubDate < $now) {
                $clear['unpub_date'] = 0;
            }
        } elseif ($pubDate !== 0 && $pubDate < $now) {
            $clear['pub_date'] = 0;
        }
        return $clear;
    }

    /**
     * 予約の列と、その列を反映の対象にする条件
     * @return array<int, array{0: string, 1: string, 2: string}> [テーブル, 列, 条件]
     */
    public static function columns(int $now): array
    {
        return [
            ['site_content', 'pub_date', self::publishWhere($now)],
            ['site_content', 'unpub_date', self::unpublishWhere()],
            ['site_htmlsnippets', 'pub_date', self::publishWhere($now)],
            ['site_htmlsnippets', 'unpub_date', self::unpublishWhere()],
            ['site_revision', 'pub_date', self::draftWhere()],
        ];
    }
}
