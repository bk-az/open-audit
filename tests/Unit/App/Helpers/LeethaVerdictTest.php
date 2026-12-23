<?php

namespace OpenAuditTest\Unit\App\Helpers;

use CodeIgniter\Test\CIUnitTestCase;

final class LeethaVerdictTest extends CIUnitTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        helper('network');
    }

    private function leethaDb(array $rows): string
    {
        $path = tempnam(sys_get_temp_dir(), 'leetha');
        $db = new \SQLite3($path);
        $db->exec('CREATE TABLE verdicts (hw_addr TEXT PRIMARY KEY, category TEXT, platform TEXT, platform_version TEXT, certainty INTEGER)');
        $insert = $db->prepare('INSERT INTO verdicts VALUES (?, ?, ?, ?, ?)');
        foreach ($rows as $row) {
            foreach (array_values($row) as $i => $value) {
                $insert->bindValue($i + 1, $value);
            }
            $insert->execute();
            $insert->reset();
        }
        $db->close();
        return $path;
    }

    public function testLeethaVerdictMapsTypeAndOs(): void
    {
        $path = $this->leethaDb([['aa:bb:cc:dd:ee:01', 'Laptop', 'macOS', '14.5', 80]]);
        $this->assertSame(
            ['type' => 'computer', 'os_family' => 'MacOS', 'os_version' => '14.5'],
            leetha_verdict('aa:bb:cc:dd:ee:01', $path)
        );
        unlink($path);
    }

    public function testLeethaVerdictBelowCertainty(): void
    {
        $path = $this->leethaDb([['aa:bb:cc:dd:ee:01', 'phone', 'iOS', '17', 69]]);
        $this->assertSame([], leetha_verdict('aa:bb:cc:dd:ee:01', $path));
        unlink($path);
    }

    public function testLeethaVerdictUnknownMac(): void
    {
        $path = $this->leethaDb([['aa:bb:cc:dd:ee:01', 'phone', 'iOS', '17', 90]]);
        $this->assertSame([], leetha_verdict('aa:bb:cc:dd:ee:02', $path));
        unlink($path);
    }

    public function testLeethaVerdictFeedLabelAndSameWordCategory(): void
    {
        $path = $this->leethaDb([
            ['aa:bb:cc:dd:ee:01', 'Wireless Access Point', null, null, 90],
            ['aa:bb:cc:dd:ee:02', 'bridge', null, null, 90],
        ]);
        $this->assertSame(['type' => 'wap'], leetha_verdict('aa:bb:cc:dd:ee:01', $path));
        $this->assertSame(['type' => 'home hub'], leetha_verdict('aa:bb:cc:dd:ee:02', $path));
        unlink($path);
    }

    public function testLeethaVerdictOsFamilyMap(): void
    {
        $path = $this->leethaDb([
            ['aa:bb:cc:dd:ee:01', 'phone', 'iOS', null, 90],
            ['aa:bb:cc:dd:ee:02', 'router', 'IOS', null, 90],
            ['aa:bb:cc:dd:ee:03', 'workstation', 'Windows 10/11', null, 90],
        ]);
        $this->assertSame(['type' => 'smart phone', 'os_family' => 'Apple IOS'], leetha_verdict('aa:bb:cc:dd:ee:01', $path));
        $this->assertSame(['type' => 'router', 'os_family' => 'Cisco IOS'], leetha_verdict('aa:bb:cc:dd:ee:02', $path));
        $this->assertSame(['type' => 'computer', 'os_family' => 'Windows 10/11'], leetha_verdict('aa:bb:cc:dd:ee:03', $path));
        unlink($path);
    }

    public function testLeethaVerdictUnmappedCategoryAndCleanup(): void
    {
        $path = $this->leethaDb([['aa:bb:cc:dd:ee:01', 'Smart_Lock', '<b>watchOS</b>', null, 90]]);
        $this->assertSame(
            ['type' => 'smart lock', 'os_family' => 'watchOS'],
            leetha_verdict('aa:bb:cc:dd:ee:01', $path)
        );
        unlink($path);
    }
}
