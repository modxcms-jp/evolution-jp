<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../manager/includes/setup.class.inc.php';

/**
 * ゴミ箱にある同梱の要素の扱いのうち、DB に触れない部分
 */
final class SetupTrashedElementTest extends TestCase
{
    public function testTrashedAndDisabledElementsAreNotSelectedByDefault(): void
    {
        foreach (['new' => true, 'update' => true, 'user_disabled' => false, 'user_trashed' => false, 'user_modified' => false] as $status => $expected) {
            $this->assertSame($expected, EvoSetup::selectedByDefault(['status' => $status]), $status);
        }
    }

    public function testReportsTrashedElementsThatAreNotInstalled(): void
    {
        $manifest = EvoElementManifest::fromArray(
            ['schemaVersion' => 1, 'name' => 'local/foo', 'type' => 'snippet', 'elementName' => 'Foo', 'installSet' => ['base']],
            '',
            true
        );
        $plan = [['key' => 'snippet:Foo', 'manifest' => $manifest, 'options' => [], 'status' => 'user_trashed']];

        $event = (new EvoSetup())->installElements(new EvoElementInstaller(__DIR__), $plan, [EvoSetup::class, 'selectedByDefault']);

        $this->assertSame([['type' => 'snippet', 'name' => 'Foo']], $event['data']['trashed']);
        $this->assertSame([], $event['data']['types']);
        $this->assertSame('ok', $event['status']);
    }
}
