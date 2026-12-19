<?php

use PHPUnit\Framework\TestCase;

final class PublishScheduleTest extends TestCase
{
    private const NOW = 1000000;

    public function testPublishClearsFuturePubDate(): void
    {
        $this->assertSame(['pub_date' => 0], EvoPublishSchedule::manualDates(true, self::NOW + 1, 0, self::NOW));
    }

    public function testPublishKeepsPubDateAtOrBeforeNow(): void
    {
        $this->assertSame([], EvoPublishSchedule::manualDates(true, self::NOW, 0, self::NOW));
        $this->assertSame([], EvoPublishSchedule::manualDates(true, self::NOW - 1, 0, self::NOW));
        $this->assertSame([], EvoPublishSchedule::manualDates(true, 0, 0, self::NOW));
    }

    public function testPublishClearsPastUnpubDate(): void
    {
        $this->assertSame(['unpub_date' => 0], EvoPublishSchedule::manualDates(true, 0, self::NOW - 1, self::NOW));
    }

    public function testPublishKeepsUnpubDateAtOrAfterNow(): void
    {
        $this->assertSame([], EvoPublishSchedule::manualDates(true, 0, self::NOW, self::NOW));
        $this->assertSame([], EvoPublishSchedule::manualDates(true, 0, self::NOW + 1, self::NOW));
    }

    public function testPublishClearsBothWhenBothApply(): void
    {
        $this->assertSame(
            ['pub_date' => 0, 'unpub_date' => 0],
            EvoPublishSchedule::manualDates(true, self::NOW + 5, self::NOW - 5, self::NOW)
        );
    }

    public function testUnpublishClearsPastPubDate(): void
    {
        $this->assertSame(['pub_date' => 0], EvoPublishSchedule::manualDates(false, self::NOW - 1, 0, self::NOW));
    }

    public function testUnpublishKeepsPubDateAtOrAfterNowAndUnset(): void
    {
        $this->assertSame([], EvoPublishSchedule::manualDates(false, self::NOW, 0, self::NOW));
        $this->assertSame([], EvoPublishSchedule::manualDates(false, self::NOW + 1, 0, self::NOW));
        $this->assertSame([], EvoPublishSchedule::manualDates(false, 0, 0, self::NOW));
    }

    public function testUnpublishNeverTouchesUnpubDate(): void
    {
        $this->assertSame([], EvoPublishSchedule::manualDates(false, 0, self::NOW - 1, self::NOW));
    }
}
