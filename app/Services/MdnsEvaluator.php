<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Picks a device's type, os_family and os_version from the mDNS services it owns
 * (the sniffer's fingerprints.data for its MAC, type MDNS).
 * Checked in this order; the first match wins:
 *   1. A MAC shared by two devices gives nothing.
 *   2. _dosvc (Windows Delivery Optimization): a Windows computer.
 *   3. _airport: an AirPort base station, with its firmware version.
 *   4. An Apple model id (Mac15,6, AppleTV11,1), unless the device owns an Android TV or Google Cast service.
 *      An Apple TV, HomePod or HomeView must also send its OS version.
 *   5. A printer service, unless it is a computer's CUPS share or a PaperCut print server.
 *   6. Android TV: a media device running Android.
 *   7. Google Cast or Sonos: a media device.
 *   8. Axis video: a security camera.
 *   9. Quick Share device type: an Android phone or tablet, or a computer.
 * type and os_family are always fixed values in this class; os_version can be text the device sent, cleaned first.
 */
final class MdnsEvaluator
{
    // Apple model id family => [type, os_family]; "Mac15,6" has the family "Mac".
    // Accessories with no IP address (AirPods, Beats, AirTag, displays, remotes) are left out.
    private const APPLE_FAMILIES = [
        'Mac'                  => ['computer', 'MacOS'],
        'MacBook'              => ['computer', 'MacOS'],
        'MacBookAir'           => ['computer', 'MacOS'],
        'MacBookPro'           => ['computer', 'MacOS'],
        'Macmini'              => ['computer', 'MacOS'],
        'MacPro'               => ['computer', 'MacOS'],
        'iMac'                 => ['computer', 'MacOS'],
        'iMacPro'              => ['computer', 'MacOS'],
        'PowerMac'             => ['computer', 'MacOS'],
        'PowerBook'            => ['computer', 'MacOS'],
        'RackMac'              => ['computer', 'MacOS'],
        'Xserve'               => ['computer', 'MacOS'],
        'ADP'                  => ['computer', 'MacOS'],   // Developer Transition Kit
        'VirtualMac'           => ['computer', 'MacOS'],
        'iPhone'               => ['iphone', 'Apple IOS'],
        'iPod'                 => ['ipod', 'Apple IOS'],
        'iPad'                 => ['ipad', 'iPadOS'],
        'AppleTV'              => ['media device', 'tvOS'],
        'AudioAccessory'       => ['media device', 'HomePod Software'],
        'AudioAccessorySingle' => ['media device', 'HomePod Software'],
        'RealityDevice'        => ['media device', 'visionOS'],   // Vision Pro
        'Watch'                => ['media device', 'watchOS'],
        'HomeAccessory'        => ['media device', 'tvOS'],       // Apple HomeView
        'AirPort'              => ['wap', 'AirPort Firmware'],
        'TimeCapsule'          => ['wap', 'AirPort Firmware'],
    ];

    private const OLD_MAC_MODELS = ['312', '313', '314', '406', '510', 'iMac,1'];   // Old Mac model ids with no "<major>,<minor>"

    // osxvers (the Darwin major version) => macOS major; after macOS 15 (Darwin 24) Apple jumped to 26 (Darwin 25)
    private const MACOS_VERSIONS = ['20' => '11', '21' => '12', '22' => '13', '23' => '14', '24' => '15', '25' => '26', '26' => '27'];

    private const PRINTER_SERVICES = ['_ipp._tcp', '_ipps._tcp', '_printer._tcp', '_pdl-datastream._tcp'];   // IPP, IPPS, LPD, raw socket (usually port 9100)

    /**
     * Returns only the fields it found, or an empty array.
     *
     * @param array $data the row's data; a Mac from the capture (section 1.4), trimmed to its _device-info:
     *                    ['services' => ['_device-info._tcp' => ['model' => 'MacBookAir10,1', 'osxvers' => '25']]]
     *                    gives ['type' => 'computer', 'os_family' => 'MacOS', 'os_version' => '26']
     */
    public function verdict(array $data): array
    {
        // Two devices share this MAC (a repeater), so the row is not one device's
        if (!empty($data['shared'])) {
            return [];
        }
        $services = $data['services'] ?? [];
        // The sniffer saves a row once it proves the device's host name, before the device owns any service
        if ($services === []) return [];

        // Checked before Apple: AirPlay receiver apps on Windows fake an Apple TV model
        if (isset($services['_dosvc._tcp'])) {
            return ['type' => 'computer', 'os_family' => 'Windows'];
        }
        if (isset($services['_airport._tcp'])) {
            return $this->airportVerdict($services['_airport._tcp']['syvs'] ?? '');
        }
        // AirPlay receiver apps fake an Apple TV model, so an Android TV or a Google Cast device skips the Apple check
        $androidTv = isset($services['_androidtvremote2._tcp']) || isset($services['_androidtvremote._tcp']);
        $googleCast = isset($services['_googlecast._tcp']);
        if (!$androidTv and !$googleCast) {
            $apple = $this->appleVerdict($services);
            if (!empty($apple)) {
                return $apple;
            }
        }
        if ($this->isPrinter($services)) {
            return ['type' => 'printer'];
        }
        if ($androidTv) {
            return ['type' => 'media device', 'os_family' => 'Android'];
        }
        if ($googleCast or isset($services['_sonos._tcp'])) {
            return ['type' => 'media device'];
        }
        if (isset($services['_axis-video._tcp'])) {
            return ['type' => 'security camera'];
        }

        // _fc9f5ed42c8a is the first 6 bytes of SHA-256("NearbySharing"), Quick Share's service id
        // Quick Share device type: 1 phone, 2 tablet, 3 laptop (every Windows PC and Chromebook), 5 foldable phone
        $quickShareType = $services['_fc9f5ed42c8a._tcp']['device_type'] ?? '';
        return match ($quickShareType) {
            '1', '5' => ['type' => 'android', 'os_family' => 'Android'],
            '2'      => ['type' => 'tablet', 'os_family' => 'Android'],
            '3'      => ['type' => 'computer'],
            default  => [],
        };
    }

    /**
     * An AirPort base station (Express, Extreme, Time Capsule), with its firmware version when it sent one.
     * e.g. syVs '7.8.1' (TimeCapsuleSMB issue 337) gives ['type' => 'wap', 'os_family' => 'AirPort Firmware', 'os_version' => '7.8.1']
     */
    private function airportVerdict(string $firmware): array
    {
        $verdict = ['type' => 'wap', 'os_family' => 'AirPort Firmware'];
        $firmware = $this->cleanText($firmware);
        if ($firmware !== '') {
            $verdict['os_version'] = $firmware;
        }

        return $verdict;
    }

    /**
     * Type, os_family and os_version of an Apple device, from its model id. Empty when not an Apple device.
     * e.g. ['_airplay._tcp' => ['model' => 'AudioAccessory5,1', 'osvers' => '26.6']]
     * gives ['type' => 'media device', 'os_family' => 'HomePod Software', 'os_version' => '26.6']
     */
    private function appleVerdict(array $services): array
    {
        // The _device-info model is read first; _airplay model and _raop am only when it gave no match
        $typeAndOs = $this->appleTypeAndOs($services['_device-info._tcp']['model'] ?? '');
        if ($typeAndOs === null) {
            $airplayModel = $services['_airplay._tcp']['model'] ?? '';
            $raopModel    = $services['_raop._tcp']['am'] ?? '';
            // ?: and not ??, so an empty (or "0") model= falls back to am
            $typeAndOs = $this->appleTypeAndOs($airplayModel ?: $raopModel);
        }
        if ($typeAndOs === null) {
            return [];
        }
        [$type, $osFamily] = $typeAndOs;

        $osVersion = '';
        if ($type === 'computer') {
            $osVersion = self::MACOS_VERSIONS[$services['_device-info._tcp']['osxvers'] ?? ''] ?? '';
        }
        if ($osFamily === 'tvOS' or $osFamily === 'HomePod Software') {
            $osVersion = $this->cleanText($services['_airplay._tcp']['osvers'] ?? '');
            // _raop ov only proves the device sent an OS version; it is never saved, so it is not cleaned
            $raopOsVersion = $services['_raop._tcp']['ov'] ?? '';
            // AirPlay receivers on Linux (UxPlay, RPiPlay) fake an Apple TV model but send no OS version,
            // so an Apple TV, HomePod or HomeView without one is not trusted
            if ($osVersion === '' and $raopOsVersion === '') {
                return [];
            }
        }

        $verdict = ['type' => $type, 'os_family' => $osFamily];
        if ($osVersion !== '') {
            $verdict['os_version'] = $osVersion;
        }

        return $verdict;
    }

    /**
     * [type, os_family] for an Apple model id, or null when it is not one.
     * e.g. 'Mac15,6' gives ['computer', 'MacOS']; 'MacSamba' (Samba's default model) gives null.
     */
    private function appleTypeAndOs(string $model): ?array
    {
        if (in_array($model, self::OLD_MAC_MODELS, true)) {
            return ['computer', 'MacOS'];
        }
        // A model id is a family name, then "<major>,<minor>": Mac15,6, iPad13,4, AudioAccessory5,1.
        // \z, not $: PCRE's $ also matches before a final newline.
        if (preg_match('/^([A-Za-z]+)\d+,\d+\z/', $model, $match) !== 1) {
            return null;
        }
        $family = $match[1];

        return self::APPLE_FAMILIES[$family] ?? null;
    }

    /**
     * True when the device owns a printer service and is not a computer or print server announcing other printers.
     */
    private function isPrinter(array $services): bool
    {
        $printerServices = array_intersect_key($services, array_flip(self::PRINTER_SERVICES));
        if (empty($printerServices)) {
            return false;
        }
        // PaperCut Mobility Print servers announce other printers
        if (isset($services['_banksia._tcp']) or isset($services['_banksias._tcp'])) {
            return false;
        }
        // A computer sharing a printer over CUPS sends rp=printers/<queue> or classes/<name>,
        // plus a _printer._tcp placeholder without rp
        foreach ($printerServices as $txt) {
            $rp = $txt['rp'] ?? '';
            if (str_starts_with($rp, 'printers/') or str_starts_with($rp, 'classes/')) {
                return false;
            }
        }

        return true;
    }

    /**
     * Text a device sent over the LAN, with tags and whitespace removed, like sanitize_hostname (without its 30-character cut).
     */
    private function cleanText(string $text): string
    {
        return trim(strip_tags($text));
    }
}
