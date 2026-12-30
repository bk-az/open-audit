<?php

namespace OpenAuditTest\Unit\App\Services;

use App\Services\MdnsEvaluator;
use CodeIgniter\Test\CIUnitTestCase;

final class MdnsEvaluatorTest extends CIUnitTestCase
{
    /**
     * @dataProvider rowsProvider
     */
    public function testVerdict(array $row, array $expected): void
    {
        $this->assertSame($expected, (new MdnsEvaluator())->verdict($row));
    }

    public static function rowsProvider(): array
    {
        return [
            'Mac, capture (ahmeds-macbook-air)' => [
                ['services' => ['_device-info._tcp' => ['model' => 'MacBookAir10,1', 'osxvers' => '25'], '_airplay._tcp' => ['model' => 'MacBookAir10,1'], '_raop._tcp' => ['am' => 'MacBookAir10,1'], '_companion-link._tcp' => [], '_asquic._udp' => []]],
                ['type' => 'computer', 'os_family' => 'MacOS', 'os_version' => '26'],
            ],
            'Mac osxvers 24, capture (haads-macbook-pro)' => [
                ['services' => ['_device-info._tcp' => ['model' => 'Mac15,6', 'osxvers' => '24'], '_companion-link._tcp' => []]],
                ['type' => 'computer', 'os_family' => 'MacOS', 'os_version' => '15'],
            ],
            'Mac with an osxvers not in the table' => [
                ['services' => ['_device-info._tcp' => ['model' => 'Mac15,6', 'osxvers' => '27']]],
                ['type' => 'computer', 'os_family' => 'MacOS'],
            ],
            'Mac with AirPlay only' => [
                ['services' => ['_airplay._tcp' => ['model' => 'Mac15,6'], '_raop._tcp' => ['am' => 'Mac15,6']]],
                ['type' => 'computer', 'os_family' => 'MacOS'],
            ],
            'iPhone with only _asquic, capture (danishs-iphone)' => [
                ['services' => ['_asquic._udp' => []]],
                [],
            ],
            'row with a proven host name and no services yet' => [
                ['memory' => [], 'services' => []],
                [],
            ],
            'iPhone id' => [
                ['services' => ['_device-info._tcp' => ['model' => 'iPhone15,2', 'osxvers' => '24']]],
                ['type' => 'iphone', 'os_family' => 'Apple IOS'],
            ],
            'iPad id' => [
                ['services' => ['_device-info._tcp' => ['model' => 'iPad13,4']]],
                ['type' => 'ipad', 'os_family' => 'iPadOS'],
            ],
            'Apple TV, osvers as sent' => [
                ['services' => ['_airplay._tcp' => ['model' => 'AppleTV11,1', 'osvers' => '27.0 (23L773)']]],
                ['type' => 'media device', 'os_family' => 'tvOS', 'os_version' => '27.0 (23L773)'],
            ],
            'HomePod' => [
                ['services' => ['_airplay._tcp' => ['model' => 'AudioAccessory5,1', 'osvers' => '26.6']]],
                ['type' => 'media device', 'os_family' => 'HomePod Software', 'os_version' => '26.6'],
            ],
            'Windows' => [
                ['services' => ['_dosvc._tcp' => []]],
                ['type' => 'computer', 'os_family' => 'Windows'],
            ],
            'Windows PC faking an Apple TV over AirPlay' => [
                ['services' => ['_dosvc._tcp' => [], '_airplay._tcp' => ['model' => 'AppleTV3,2', 'osvers' => '1.0']]],
                ['type' => 'computer', 'os_family' => 'Windows'],
            ],
            'Samba NAS model MacSamba' => [
                ['services' => ['_device-info._tcp' => ['model' => 'MacSamba'], '_smb._tcp' => []]],
                [],
            ],
            'printer' => [
                ['services' => ['_ipp._tcp' => ['ty' => 'HP LaserJet', 'rp' => 'ipp/print']]],
                ['type' => 'printer'],
            ],
            'printer shared by a computer over CUPS' => [
                ['services' => ['_ipp._tcp' => ['rp' => 'printers/HP_LaserJet']]],
                [],
            ],
            'CUPS share with the _printer._tcp placeholder' => [
                ['services' => ['_ipp._tcp' => ['rp' => 'printers/HP'], '_ipps._tcp' => ['rp' => 'printers/HP'], '_printer._tcp' => []]],
                [],
            ],
            'Mac sharing a printer' => [
                ['services' => ['_device-info._tcp' => ['model' => 'Mac15,6', 'osxvers' => '25'], '_ipp._tcp' => ['rp' => 'printers/HP']]],
                ['type' => 'computer', 'os_family' => 'MacOS', 'os_version' => '26'],
            ],
            'Google Cast' => [
                ['services' => ['_googlecast._tcp' => ['md' => 'Chromecast']]],
                ['type' => 'media device'],
            ],
            'Cast device with an Apple _device-info model skips the Apple check' => [
                ['services' => ['_googlecast._tcp' => [], '_device-info._tcp' => ['model' => 'Mac15,6', 'osxvers' => '25']]],
                ['type' => 'media device'],
            ],
            'Quick Share without a decodable n' => [
                ['services' => ['_fc9f5ed42c8a._tcp' => []]],
                [],
            ],
            'shared MAC' => [
                ['shared' => true, 'services' => ['_device-info._tcp' => ['model' => 'Mac15,6', 'osxvers' => '25']]],
                [],
            ],
            'model id with an unknown family' => [
                ['services' => ['_device-info._tcp' => ['model' => 'NotAModel1,1']]],
                [],
            ],
            'Mac model id Apple has not released yet' => [
                ['services' => ['_device-info._tcp' => ['model' => 'Mac99,1', 'osxvers' => '25']]],
                ['type' => 'computer', 'os_family' => 'MacOS', 'os_version' => '26'],
            ],
            'old Mac id without major,minor' => [
                ['services' => ['_device-info._tcp' => ['model' => 'iMac,1']]],
                ['type' => 'computer', 'os_family' => 'MacOS'],
            ],
            'macOS virtual machine' => [
                ['services' => ['_device-info._tcp' => ['model' => 'VirtualMac2,1', 'osxvers' => '25']]],
                ['type' => 'computer', 'os_family' => 'MacOS', 'os_version' => '26'],
            ],
            'TrueNAS model with an icon colour suffix' => [
                ['services' => ['_device-info._tcp' => ['model' => 'MacPro7,1@ECOLOR=226,226,224']]],
                [],
            ],
            'model id with a trailing newline' => [
                ['services' => ['_device-info._tcp' => ['model' => "Mac15,6\n"]]],
                [],
            ],
            'HomePod mini, single family name' => [
                ['services' => ['_airplay._tcp' => ['model' => 'AudioAccessorySingle5,1', 'osvers' => '26.6']]],
                ['type' => 'media device', 'os_family' => 'HomePod Software', 'os_version' => '26.6'],
            ],
            'Vision Pro without an OS version' => [
                ['services' => ['_airplay._tcp' => ['model' => 'RealityDevice14,1']]],
                ['type' => 'media device', 'os_family' => 'visionOS'],
            ],
            'Apple Watch' => [
                ['services' => ['_device-info._tcp' => ['model' => 'Watch6,1']]],
                ['type' => 'media device', 'os_family' => 'watchOS'],
            ],
            'Apple HomeView, music-assistant issue 7113' => [
                ['services' => ['_airplay._tcp' => ['model' => 'HomeAccessory17,1', 'osvers' => '27.2']]],
                ['type' => 'media device', 'os_family' => 'tvOS', 'os_version' => '27.2'],
            ],
            'Apple HomeView without an OS version' => [
                ['services' => ['_airplay._tcp' => ['model' => 'HomeAccessory17,1']]],
                [],
            ],
            'AirPort Express over _raop, Raspberry Pi forum capture' => [
                ['services' => ['_raop._tcp' => ['am' => 'AirPort10,115']]],
                ['type' => 'wap', 'os_family' => 'AirPort Firmware'],
            ],
            'Time Capsule, issue 337 and DETAIL.md' => [
                ['services' => ['_device-info._tcp' => ['model' => 'TimeCapsule6,116'], '_airport._tcp' => ['syvs' => '7.8.1'], '_adisk._tcp' => [], '_smb._tcp' => []]],
                ['type' => 'wap', 'os_family' => 'AirPort Firmware', 'os_version' => '7.8.1'],
            ],
            'AirPort Extreme, TimeCapsuleSMB issue 337' => [
                ['services' => ['_airport._tcp' => ['syvs' => '7.9.1']]],
                ['type' => 'wap', 'os_family' => 'AirPort Firmware', 'os_version' => '7.9.1'],
            ],
            'Time Capsule _device-info alone, TimeCapsuleSMB DETAIL.md' => [
                ['services' => ['_device-info._tcp' => ['model' => 'TimeCapsule6,116']]],
                ['type' => 'wap', 'os_family' => 'AirPort Firmware'],
            ],
            'AirPods id is left out' => [
                ['services' => ['_device-info._tcp' => ['model' => 'AirPods2,2']]],
                [],
            ],
            'Private Cloud Compute id is left out' => [
                ['services' => ['_device-info._tcp' => ['model' => 'ComputeModule14,1']]],
                [],
            ],
            'UxPlay on Linux faking an Apple TV, no OS version' => [
                ['services' => ['_airplay._tcp' => ['model' => 'AppleTV3,2'], '_raop._tcp' => ['am' => 'AppleTV3,2']]],
                [],
            ],
            'Apple TV 3 with _raop ov only' => [
                ['services' => ['_raop._tcp' => ['am' => 'AppleTV3,2', 'ov' => '8.4.4']]],
                ['type' => 'media device', 'os_family' => 'tvOS'],
            ],
            'printer class shared by a computer over CUPS' => [
                ['services' => ['_ipp._tcp' => ['rp' => 'classes/Office']]],
                [],
            ],
            'PaperCut Mobility Print server' => [
                ['services' => ['_ipps._tcp' => ['rp' => 'ipp/print'], '_banksia._tcp' => []]],
                [],
            ],
            'Android TV, capture (Board Room)' => [
                ['services' => ['_androidtvremote2._tcp' => []]],
                ['type' => 'media device', 'os_family' => 'Android'],
            ],
            'Android TV, _androidtvremote service' => [
                ['services' => ['_androidtvremote._tcp' => []]],
                ['type' => 'media device', 'os_family' => 'Android'],
            ],
            'Sonos' => [
                ['services' => ['_sonos._tcp' => []]],
                ['type' => 'media device'],
            ],
            'Axis camera' => [
                ['services' => ['_axis-video._tcp' => []]],
                ['type' => 'security camera'],
            ],
            'Quick Share phone, capture' => [
                ['services' => ['_fc9f5ed42c8a._tcp' => ['device_type' => '1']]],
                ['type' => 'android', 'os_family' => 'Android'],
            ],
            'Quick Share tablet' => [
                ['services' => ['_fc9f5ed42c8a._tcp' => ['device_type' => '2']]],
                ['type' => 'tablet', 'os_family' => 'Android'],
            ],
            'Quick Share laptop (Chromebook)' => [
                ['services' => ['_fc9f5ed42c8a._tcp' => ['device_type' => '3']]],
                ['type' => 'computer'],
            ],
            'Quick Share unknown device type' => [
                ['services' => ['_fc9f5ed42c8a._tcp' => ['device_type' => '0']]],
                [],
            ],
            'Android TV with an AirPlay receiver app faking an Apple TV' => [
                ['services' => ['_androidtvremote2._tcp' => [], '_airplay._tcp' => ['model' => 'AppleTV3,2', 'osvers' => '1.0']]],
                ['type' => 'media device', 'os_family' => 'Android'],
            ],
            'Android TV (_androidtvremote) with an AirPlay receiver app faking an Apple TV' => [
                ['services' => ['_androidtvremote._tcp' => [], '_airplay._tcp' => ['model' => 'AppleTV3,2', 'osvers' => '1.0']]],
                ['type' => 'media device', 'os_family' => 'Android'],
            ],
            'Windows PC with Quick Share' => [
                ['services' => ['_dosvc._tcp' => [], '_fc9f5ed42c8a._tcp' => ['device_type' => '3']]],
                ['type' => 'computer', 'os_family' => 'Windows'],
            ],
        ];
    }
}
