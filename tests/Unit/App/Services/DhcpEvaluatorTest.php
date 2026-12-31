<?php

namespace OpenAuditTest\Unit\App\Services;

use App\Services\DhcpEvaluator;
use CodeIgniter\Test\CIUnitTestCase;

final class DhcpEvaluatorTest extends CIUnitTestCase
{
    /**
     * @dataProvider rowsProvider
     */
    public function testVerdict(array $row, array $expected): void
    {
        $this->assertSame($expected, (new DhcpEvaluator())->verdict($row));
    }

    public static function rowsProvider(): array
    {
        return [
            'Windows 10 row: tied Windows names keep the class' => [
                ['message_type' => 'Request', 'vendor' => 'MSFT 5.0', 'param_req_list' => '1,3,6,15,31,33,43,44,46,47,121,249,252', 'options' => '53,61,12,81,60,55'],
                ['type' => 'computer', 'os_family' => 'Windows'],
            ],
            'MSFT 5.0 only, Discover' => [
                ['message_type' => 'Discover', 'vendor' => 'MSFT 5.0'],
                ['type' => 'computer', 'os_family' => 'Windows'],
            ],
            'single Satori Windows 10 entry gives Windows, no version' => [
                ['message_type' => 'Inform', 'param_req_list' => '1,3,6,15,31,33,43,44,46,47,121,249,252'],
                ['type' => 'computer', 'os_family' => 'Windows'],
            ],
            'lab PC DESKTOP-330B676' => [
                ['message_type' => 'Request', 'vendor' => 'MSFT 5.0', 'param_req_list' => '1,3,6,15,31,33,43,44,46,47,119,121,249,252', 'options' => '53,61,50,54,12,81,60,55'],
                ['type' => 'computer', 'os_family' => 'Windows'],
            ],
            'lab Galaxy-A71, android-dhcp-13' => [
                ['message_type' => 'Request', 'vendor' => 'android-dhcp-13', 'param_req_list' => '1,3,6,15,26,28,51,58,59,43,114,108', 'options' => '53,61,50,57,60,12,55'],
                ['type' => 'android', 'os_family' => 'Android', 'os_version' => '13'],
            ],
            'android-dhcp-17' => [
                ['message_type' => 'Request', 'vendor' => 'android-dhcp-17'],
                ['type' => 'android', 'os_family' => 'Android', 'os_version' => '17'],
            ],
            'android-dhcp-8.1.0' => [
                ['message_type' => 'Request', 'vendor' => 'android-dhcp-8.1.0'],
                ['type' => 'android', 'os_family' => 'Android', 'os_version' => '8.1.0'],
            ],
            'iOS fingerprint gives no type' => [
                ['message_type' => 'Discover', 'param_req_list' => '1,3,6,15,119,252', 'options' => '53,55,57,61,51'],
                ['os_family' => 'Apple IOS'],
            ],
            'Satori iPad 12.1 gives no iOS version' => [
                ['message_type' => 'Request', 'param_req_list' => '1,121,3,6,15,119,252', 'options' => '53,55,57,61,50,51,12'],
                ['os_family' => 'Apple IOS'],
            ],
            'tie of Android 11-14 keeps Android, no version' => [
                ['message_type' => 'Request', 'param_req_list' => '1,3,6,15,26,28,51,58,59,43,114,108', 'options' => '53,61,50,57,60,12,55'],
                ['type' => 'android', 'os_family' => 'Android'],
            ],
            'Brother Printer 2 option order' => [
                ['message_type' => 'Request', 'options' => '53,61,50,12,81,55'],
                ['type' => 'printer'],
            ],
            'Satori option order ending in 0s and 255 matches (Android 9.x)' => [
                ['message_type' => 'Request', 'options' => '53,61,57,60,55'],
                ['type' => 'android', 'os_family' => 'Android', 'os_version' => '9'],
            ],
            // Proves tests equal after the cut count once: counted twice, Android 10.x wins alone with 15
            'order shared by Android 9/10/11 and a Chromebook gives nothing' => [
                ['message_type' => 'Request', 'options' => '53,61,50,54,57,60,55'],
                [],
            ],
            'tie of different classes gives nothing' => [
                ['message_type' => 'Discover', 'options' => '53,57,60,12,55'],
                [],
            ],
            'Discover-only test does not match a Request' => [
                ['message_type' => 'Request', 'options' => '53,61,12,55,50,60,43'],
                [],
            ],
            'Discover-only test matches a Discover' => [
                ['message_type' => 'Discover', 'options' => '53,61,12,55,50,60,43'],
                ['type' => 'voip phone'],
            ],
            'lab Apple row ties Mac OS X and iOS' => [
                ['message_type' => 'Request', 'param_req_list' => '1,121,3,6,15,108,114,119,162,252,95,44,46', 'options' => '53,55,57,61,50,51,12'],
                [],
            ],
            'Cisco Catalyst 35xx gets the scanner word Cisco IOS' => [
                ['message_type' => 'Request', 'param_req_list' => '1,6,15,44,3,33'],
                ['type' => 'switch', 'os_family' => 'Cisco IOS'],
            ],
            'PXE boot gives no OS family' => [
                ['message_type' => 'Discover', 'vendor' => 'PXEClient:Arch:00000:UNDI:002001', 'options' => '53,55,57,97,93,94,60'],
                [],
            ],
            'Mac OS X gives computer and MacOS' => [
                ['message_type' => 'Request', 'param_req_list' => '1,3,6,15,112,113,78,79,95,252,44,47'],
                ['type' => 'computer', 'os_family' => 'MacOS'],
            ],
            'plain Windows CE gets no type' => [
                ['message_type' => 'Discover', 'options' => '53,61,55,60'],
                ['os_family' => 'Windows'],
            ],
            'HP iPAQ is a pda' => [
                ['message_type' => 'Request', 'vendor' => 'Microsoft Windows CE'],
                ['type' => 'pda', 'os_family' => 'Windows'],
            ],
            'Windows Phone 7.5 is a smart phone, not a computer' => [
                ['message_type' => 'Discover', 'options' => '53,61,55', 'param_req_list' => '1,3,6,15,44,46,47'],
                ['type' => 'smart phone', 'os_family' => 'Windows'],
            ],
            'Chromecast is a media device, not android' => [
                ['message_type' => 'Discover', 'param_req_list' => '1,33,3,6,15,28,51,58,59', 'vendor' => 'dhcpcd-5.2.10:Linux-3.8.13:armv7l:MV88DE3108'],
                ['type' => 'media device', 'os_family' => 'Android'],
            ],
            'device_type with trailing spaces still maps (Trapeze MP-422 ties other access points)' => [
                ['message_type' => 'Discover', 'options' => '53,61,60,55', 'param_req_list' => '1,15,3,6,43'],
                ['type' => 'wap'],
            ],
            'BusyBox udhcp in an old row gives only Linux' => [
                ['vendor' => 'udhcp 1.21.1'],
                ['os_family' => 'Linux'],
            ],
            'BusyBox udhcp in a Request gives only Linux' => [
                ['message_type' => 'Request', 'vendor' => 'udhcp 1.21.1'],
                ['os_family' => 'Linux'],
            ],
            'android-dhcp-17 with a final newline is not the option 60 rule' => [
                ['message_type' => 'Request', 'vendor' => "android-dhcp-17\n"],
                ['type' => 'android', 'os_family' => 'Android'],
            ],
            'empty row' => [[], []],
        ];
    }

    public function testAndroidCodenameFallsBackToSatori(): void
    {
        $row = ['message_type' => 'Request', 'param_req_list' => '1,3,6,15,26,28,51,58,59,43,114,108', 'vendor' => 'android-dhcp-Baklava'];

        $this->assertSame(['type' => 'android', 'os_family' => 'Android'], (new DhcpEvaluator())->verdict($row));
    }

    public function testAndroidVendorWithExtraTextIsNotTrusted(): void
    {
        $this->assertArrayNotHasKey('os_version', (new DhcpEvaluator())->verdict(['message_type' => 'Request', 'vendor' => 'android-dhcp-17 evil']));
    }
}
