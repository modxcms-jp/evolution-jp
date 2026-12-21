<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../manager/includes/offset_timezone.class.inc.php';

/**
 * 時差から site_timezone を決められないときの文（EvoOffsetTimezone::failureMessage()）。
 * 選べる直し方が choices() の順に、php evo.php migrate の --offset-timezone の値で並ぶこと
 */
final class OffsetTimezoneTest extends TestCase
{
    public function testFailureMessageWithZeroOffsetListsTokyoAndPhp(): void
    {
        $pending = ['offset' => 0, 'timezone' => 'UTC'];
        $this->assertSame(['tokyo', 'php'], EvoOffsetTimezone::choices($pending));
        $this->assertSame(
            "Cannot decide site_timezone: the time offset is 0 and the PHP timezone is UTC, "
            . "which may only be the PHP default (date.timezone is not set).\n"
            . "Run php evo.php migrate again with one of these options (in the updater, choose it on the options screen):\n"
            . "  --offset-timezone=tokyo  use Asia/Tokyo as site_timezone\n"
            . "  --offset-timezone=php    use UTC as site_timezone",
            EvoOffsetTimezone::failureMessage(0, 'UTC')
        );
    }

    public function testFailureMessageWithOffsetListsKeepAndShift(): void
    {
        $pending = ['offset' => 32400, 'timezone' => 'Asia/Tokyo'];
        $this->assertSame(['keep', 'shift'], EvoOffsetTimezone::choices($pending));
        $this->assertSame(
            "Cannot decide site_timezone: the time offset +9 hours added to the PHP timezone Asia/Tokyo (UTC+9) "
            . "gives UTC+18, which is not a timezone.\n"
            . "Run php evo.php migrate again with one of these options (in the updater, choose it on the options screen):\n"
            . "  --offset-timezone=keep   keep the schedule dates as they are and set the time offset to 0 (site_timezone: Asia/Tokyo)\n"
            . "  --offset-timezone=shift  subtract the offset from the schedule dates (site_timezone: Asia/Tokyo)",
            EvoOffsetTimezone::failureMessage(32400, 'Asia/Tokyo')
        );
    }

    public function testFailureMessageHasNoDbQuery(): void
    {
        $this->assertStringNotContainsString('db:query', EvoOffsetTimezone::failureMessage(0, 'UTC'));
        $this->assertStringNotContainsString('db:query', EvoOffsetTimezone::failureMessage(32400, 'Asia/Tokyo'));
    }

    public function testAllChoicesAreTheChoicesOfBothCases(): void
    {
        $this->assertSame(
            EvoOffsetTimezone::ALL_CHOICES,
            array_merge(
                EvoOffsetTimezone::choices(['offset' => 32400, 'timezone' => 'Asia/Tokyo']),
                EvoOffsetTimezone::choices(['offset' => 0, 'timezone' => 'UTC'])
            )
        );
    }

    public function testSiteTimezoneForTheChoice(): void
    {
        $zero = ['offset' => 0, 'timezone' => 'UTC'];
        $this->assertSame('Asia/Tokyo', EvoOffsetTimezone::siteTimezoneFor($zero, 'tokyo'));
        $this->assertSame('UTC', EvoOffsetTimezone::siteTimezoneFor($zero, 'php'));
        $this->assertNull(EvoOffsetTimezone::siteTimezoneFor($zero, 'keep'));
        $offset = ['offset' => 32400, 'timezone' => 'Asia/Tokyo'];
        $this->assertSame('Asia/Tokyo', EvoOffsetTimezone::siteTimezoneFor($offset, 'shift'));
        $this->assertNull(EvoOffsetTimezone::siteTimezoneFor($offset, 'php'));
    }

    public function testScheduleHintIsEmptyWithZeroOffset(): void
    {
        $this->assertSame('', EvoOffsetTimezone::scheduleHint(['offset' => 0, 'timezone' => 'UTC']));
    }
}
