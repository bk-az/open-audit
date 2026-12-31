<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Picks a device's type, os_family and os_version from its last DHCP request
 * (the sniffer's fingerprints.data for its MAC, type DHCP).
 *   1. Option 60 "android-dhcp-<version>": an Android device with that exact version.
 *   2. Else every Satori fingerprint gets the weights of its tests that match the row; the highest total wins.
 *   3. A tie keeps only what the tied fingerprints agree on.
 *   4. Only Android gets a version from Satori. Its iOS and Windows names are old, so Windows is just "Windows".
 * Satori's data is other/fingerprints/satori_dhcp.xml, read once per process.
 */
final class DhcpEvaluator
{
    private const SATORI_DHCP_FILE = ROOTPATH . 'other/fingerprints/satori_dhcp.xml';

    // Satori test attribute => the sniffer's key it is compared with
    private const SATORI_TEST_FIELDS = ['dhcpvendorcode' => 'vendor', 'dhcpoption55' => 'param_req_list', 'dhcpoptions' => 'options'];

    // Satori device_type => open-audit's type word
    private const SATORI_TYPES = [
        'Printer'               => 'printer',
        'Scanner'               => 'scanner',
        'IP Network Camera'     => 'security camera',
        'VoIP Phone'            => 'voip phone',
        'Video Phone'           => 'voip phone',
        'VoIP Gateway'          => 'voip gateway',
        'Video Conferencing'    => 'video conference',
        'Wireless Access Point' => 'wap',
        'Wireless Router'       => 'wireless router',
        'Router'                => 'router',
        'Switch'                => 'switch',
        'Smartphone'            => 'smart phone',
        'eBook Reader'          => 'tablet',
        'Game Console'          => 'game console',
        'NAS'                   => 'nas',
        'Smart TV'              => 'media device',
        'Multimedia Device'     => 'media device',
        'IPTV'                  => 'media device',
        'Digital Signage'       => 'media device',
        'Thin Client'           => 'computer',
        'Workstation'           => 'computer',
        'Tablet'                => 'tablet',
        'tablet'                => 'tablet',
        'SmartTV'               => 'media device',
        'Digital Media Player'  => 'media device',
        'PDA'                   => 'pda',
    ];

    private const SATORI_OS_FAMILIES = ['Mac OS' => 'MacOS', 'iOS' => 'Apple IOS', 'IOS' => 'Cisco IOS'];   // the scanner's own words

    private const SATORI_BOOT_LOADERS = ['Network Boot Loader', 'Network Bootloader'];   // what a machine sends while it PXE boots, not its OS

    /**
     * Returns only the fields it found, or an empty array.
     *
     * @param array $data the row's data; the lab's Galaxy-A71:
     *                    ['message_type' => 'Request', 'vendor' => 'android-dhcp-13', 'param_req_list' => '1,3,6,15,26,28,51,58,59,43,114,108', ...]
     *                    gives ['type' => 'android', 'os_family' => 'Android', 'os_version' => '13']
     */
    public function verdict(array $data): array
    {
        // Android sends "android-dhcp-<Build.VERSION.RELEASE>" (AOSP NetworkStack, DhcpPacket.getVendorId).
        // Satori stops at Android 14. Codename builds ("android-dhcp-Baklava") go on to Satori.
        // \z, not $: PCRE's $ also matches before a final newline.
        if (preg_match('/^android-dhcp-(\d+(\.\d+)*)\z/', (string) ($data['vendor'] ?? ''), $match) === 1) {
            return ['type' => 'android', 'os_family' => 'Android', 'os_version' => $match[1]];
        }

        $best      = [];
        $bestScore = 0;
        foreach ($this->satoriFingerprints() as $fingerprint) {
            $score = $this->score($fingerprint['tests'], $data);
            if ($score === 0 or $score < $bestScore) {
                continue;
            }
            $result = $this->satoriResult($fingerprint);
            // A tie keeps only what the tied fingerprints agree on
            $best      = $score > $bestScore ? $result : array_intersect_assoc($best, $result);
            $bestScore = $score;
        }

        return $best;
    }

    /**
     * Satori's DHCP fingerprints, read once per process. TTL tests are skipped (DEV decision: no TTL).
     * e.g. [['os_name' => 'Windows 10', 'os_class' => 'Windows', 'device_type' => '', 'tests' => [...]], ...]
     */
    private function satoriFingerprints(): array
    {
        static $cache = null;
        if ($cache !== null) {
            return $cache;
        }
        $fingerprints = [];
        $xml = simplexml_load_file(self::SATORI_DHCP_FILE, 'SimpleXMLElement', LIBXML_NONET);
        if ($xml === false) {
            throw new \RuntimeException('Cannot read ' . self::SATORI_DHCP_FILE);
        }
        foreach ($xml->fingerprints->fingerprint as $fingerprint) {
            $tests = [];
            foreach ($fingerprint->dhcp_tests->test as $test) {
                foreach (self::SATORI_TEST_FIELDS as $attribute => $field) {
                    if (!isset($test[$attribute])) {
                        continue;
                    }
                    // The sniffer leaves out the end mark (255) and padding (0), so Satori's are cut too.
                    // trim: two values have a stray space ("Cisco 7841 IP Phone", "Lexmark MFP Printer")
                    $value = preg_replace('/(,(0|255))+$/', '', trim((string) $test[$attribute]));
                    // Keyed by the cut value: Satori often writes one option order with and without 255, and both must count once
                    $tests[$field . '|' . $test['dhcptype'] . '|' . $value] = [
                        'field'     => $field,
                        'value'     => $value,
                        'matchtype' => (string) $test['matchtype'],
                        'dhcptype'  => (string) $test['dhcptype'],
                        'weight'    => (int) $test['weight'],
                    ];
                }
            }
            $class = (string) $fingerprint['os_class'];
            // One entry is "Wireless Access Point           "
            $deviceType = trim((string) $fingerprint['device_type']);
            // Satori calls BusyBox's udhcp client a Unix "IP Network Camera", but udhcp runs on many small Linux
            // devices: routers, access points, NAS, printers
            if ((string) $fingerprint['name'] === 'BusyBox Client') {
                $class      = 'Linux';
                $deviceType = '';
            }
            $fingerprints[] = [
                'os_name'     => (string) $fingerprint['os_name'],
                // A boot loader still wins the score, but gives no OS
                'os_class'    => in_array($class, self::SATORI_BOOT_LOADERS, true) ? '' : $class,
                'device_type' => $deviceType,
                'tests'       => $tests,
            ];
        }
        // Cached only after a full read: a failed read must fail again for the next device, not give an empty list
        $cache = $fingerprints;

        return $cache;
    }

    /**
     * Sum of the weights of the tests that match the row.
     * e.g. Satori's "Android 9.x" test ['field' => 'options', 'value' => '53,61,57,60,55', 'matchtype' => 'exact', 'dhcptype' => 'Request', 'weight' => 5]
     * gives 5 for a Request with options "53,61,57,60,55"
     */
    private function score(array $tests, array $data): int
    {
        $score = 0;
        foreach ($tests as $test) {
            // A test for one message type ("Request") does not count for another
            if ($test['dhcptype'] !== 'Any' and $test['dhcptype'] !== ($data['message_type'] ?? '')) {
                continue;
            }
            $value = (string) ($data[$test['field']] ?? '');
            if ($value === '') {
                continue;
            }
            // partial = contains, as Satori's own lookup does (satoriDHCP.py, value.find(key))
            $matches = $test['matchtype'] === 'partial' ? str_contains($value, $test['value']) : $value === $test['value'];
            if ($matches) {
                $score += $test['weight'];
            }
        }

        return $score;
    }

    /**
     * type, os_family and os_version for one Satori fingerprint.
     * e.g. ['os_name' => 'Windows 10', 'os_class' => 'Windows', 'device_type' => '']
     * gives ['type' => 'computer', 'os_family' => 'Windows']
     */
    private function satoriResult(array $fingerprint): array
    {
        $class  = $fingerprint['os_class'];
        $name   = $fingerprint['os_name'];
        $type   = self::SATORI_TYPES[$fingerprint['device_type']] ?? null;
        $result = [];
        // Satori's Android phones are "Smartphone"; Chromecast is Android too but a "Digital Media Player"
        if ($class === 'Android' and ($type === null or $type === 'smart phone')) {
            $result['type'] = 'android';   // the type open-audit rule 23 ("Android devices") sets
        } elseif ($class !== 'iOS' and $type !== null) {
            // iOS is left out: Satori types iPhones and iPads as "Multimedia Device"
            $result['type'] = $type;
        } elseif (($class === 'Windows' or $class === 'Mac OS') and preg_match('/CE|Phone/', $name) !== 1) {
            $result['type'] = 'computer';
        }
        if ($class !== '') {
            $result['os_family'] = self::SATORI_OS_FAMILIES[$class] ?? $class;
        }
        // Linux names carry the kernel version; Satori's iOS and Windows names are old
        if ($class === 'Android' and preg_match('/\d+(\.\d+)*/', $name, $match) === 1) {
            $result['os_version'] = $match[0];
        }

        return $result;
    }
}
