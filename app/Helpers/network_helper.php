<?php

# Copyright © 2023 FirstWave. All Rights Reserved.
# SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

if (! function_exists('is_ssl')) {
    function is_ssl()
    {
        if (!empty($_SERVER['HTTPS']) and strtolower($_SERVER['HTTPS']) == 'on') {
            return true;
        }
        if (!empty($_SERVER['HTTPS']) and $_SERVER['HTTPS'] == '1') {
            return true;
        }
        if (!empty($_SERVER['SERVER_PORT']) and ($_SERVER['SERVER_PORT'] == '443')) {
            return true;
        }
        if (!empty($_SERVER['X-Forwarded-Proto']) and strtolower($_SERVER['X-Forwarded-Proto']) == 'https') {
            return true;
        }
        if (!empty($_SERVER['Front-End-Https']) and strtolower($_SERVER['Front-End-Https']) == 'on') {
            return true;
        }
        return false;
    }
}

/**
 * Check if an IP address is within a private IPv4 range.
 *
 * This function determines whether the given IP address falls within
 * one of the standard private IP ranges:
 * - 10.0.0.0 to 10.255.255.255
 * - 172.16.0.0 to 172.31.255.255
 * - 192.168.0.0 to 192.168.255.255
 *
 * @param string $ip The IP address to check.
 * @return bool True if the IP is private, false otherwise.
 */
if (! function_exists('is_private_ip')) {
    function is_private_ip($ip)
    {
        $ip = ip_address_to_db($ip);
        $private = false;
        if (
            ($ip >= '010.000.000.000' and $ip <= '010.255.255.255') ||
            ($ip >= '172.016.000.000' and $ip <= '172.031.255.255') ||
            ($ip >= '192.168.000.000' and $ip <= '192.168.255.255')
        ) {
            $private = true;
        }
        return $private;
    }
}

if (! function_exists('server_ip')) {
    # return a comman string of system ip addresses
    function server_ip()
    {
        $ip_address_array = array();

        # MacOS
        if (php_uname('s') == 'Darwin') {
            $command = "ifconfig | grep inet | grep -v inet6 | grep -v '127.0.0.1' | awk '{print $2}' | cut -f1  -d'/'";
            exec($command, $output, $return_var);
            if ($return_var == 0) {
                foreach ($output as $line) {
                    $ip_address_array[] = trim((string)$line);
                }
            }
        }

        # linux
        if (php_uname('s') == 'Linux') {
            $command = "ip addr | grep inet | grep -v inet6 | grep -v '127.0.0.1' | awk '{print $2}' | cut -f1  -d'/'";
            exec($command, $output, $return_var);
            if ($return_var == 0) {
                foreach ($output as $line) {
                    $ip_address_array[] = trim((string)$line);
                }
            }
        }

        # windows
        if (php_uname('s') == 'Windows NT') {
            $command = 'powershell -c "Get-WmiObject -Class Win32_NetworkAdapterConfiguration -filter \'IPEnabled = True AND MACAddress is not NULL\' | Select-Object -ExpandProperty IPAddress"';
            exec($command, $output, $return_var);
            if (!empty($output) and is_array($output)) {
                foreach ($output as $line) {
                    if (!empty(trim((string)$line))) {
                        $ip_address_array[] = trim((string)$line);
                    }
                }
            }
        }
        return implode(',', $ip_address_array);
    }
}

if (! function_exists('network_details')) {
    # accept $ip as either '192.168.0.12/24' or '192.168.0.12 255.255.255.0'

    /**
     * Return the network details derived from the supplied network
     *
     * @param string $network    Format as either '192.168.0.12/24' or '192.168.0.12 255.255.255.0'
     * @return object        The details of the network
     */
    function network_details($network)
    {
        $my_net_info = rtrim((string)$network);
        $details = new \StdClass();

        if (! preg_match('/^([0-9]{1,3}\.){3}[0-9]{1,3}(( ([0-9]{1,3}\.){3}[0-9]{1,3})|(\/[0-9]{1,2}))$/', $my_net_info)) {
            $details->error = "Error - invalid input";
            return($details);
        }

        if (preg_match('/\//', $my_net_info)) {
            //if cidr type mask
            $dq_host = strtok("$my_net_info", "/");
            $cdr_nmask = strtok("/");
            if (!($cdr_nmask >= 0 && $cdr_nmask <= 32)) {
                $details->error = "Invalid CIDR value. Try an integer 0 - 32.";
                return($details);
            }
            $bin_nmask = cdrtobin($cdr_nmask);
            $bin_wmask = binnmtowm($bin_nmask);
        } else {
            //Dotted quad mask?
            $dqs = explode(" ", $my_net_info);
            $dq_host = $dqs[0];
            $bin_nmask = dqtobin($dqs[1]);
            $bin_wmask = binnmtowm($bin_nmask);
            if (preg_match('/0/', rtrim((string)$bin_nmask, "0"))) {
                //Wildcard mask then? hmm?
                $bin_wmask = dqtobin($dqs[1]);
                $bin_nmask = binwmtonm($bin_wmask);
                if (preg_match('/0/', rtrim((string)$bin_nmask, "0"))) {
                    //If it's not wcard, whussup?
                    $details->error = "Invalid Netmask.";
                    return($details);
                }
            }
            $cdr_nmask = bintocdr($bin_nmask);
        }
        //Check for valid $dq_host
        if (! preg_match('/^0./', $dq_host)) {
            foreach (explode(".", $dq_host) as $octet) {
                if ($octet > 255) {
                    $details->error = "Invalid IP Address.";

                    return($details);
                }
            }
        }

        $bin_host = dqtobin($dq_host);
        $bin_bcast = str_pad(mb_substr($bin_host, 0, intval($cdr_nmask)), 32, '1');
        $bin_net = str_pad(mb_substr($bin_host, 0, intval($cdr_nmask)), 32, '0');
        $bin_first = str_pad(mb_substr($bin_net, 0, 31), 32, '1');
        $bin_last = str_pad(mb_substr($bin_bcast, 0, 31), 32, '0');
        $host_total = bindec(str_pad("", (32 - $cdr_nmask), '1')) - 1;
        if ($host_total <= 0) {
            //Takes care of 31 and 32 bit masks.
            $bin_first = "N/A";
            $bin_last = "N/A";
            $host_total = "N/A";
            if ($bin_net === $bin_bcast) {
                $bin_bcast = "N/A";
            }
        }

        //Determine Class
        if (preg_match('/^0/', $bin_net)) {
            $class = "A";
            $dotbin_net = "0" . mb_substr(dotbin($bin_net, $cdr_nmask), 1);
        } elseif (preg_match('/^10/', $bin_net)) {
            $class = "B";
            $dotbin_net = "10" . mb_substr(dotbin($bin_net, $cdr_nmask), 2);
        } elseif (preg_match('/^110/', $bin_net)) {
            $class = "C";
            $dotbin_net = "110" . mb_substr(dotbin($bin_net, $cdr_nmask), 3);
        } elseif (preg_match('/^1110/', $bin_net)) {
            $class = "D";
            $dotbin_net = "1110" . mb_substr(dotbin($bin_net, $cdr_nmask), 4);
            $special = "Class D = Multicast Address Space.";
        } else {
            $class = "E";
            $dotbin_net = "1111" . mb_substr(dotbin($bin_net, $cdr_nmask), 4);
            $special = "Class E = Experimental Address Space.";
        }

        if (preg_match('/^(00001010)|(101011000001)|(1100000010101000)/', $bin_net)) {
            $special = '<a href="https://www.ietf.org/rfc/rfc1918.txt">( RFC-1918 Private Internet Address. )</a>';
        }

        // Print Results
        #tr("Address: ".$dq_host."<br />");
        #tr("Netmask: ".bintodq($bin_nmask)." = $cdr_nmask<br />");
        #tr("Wildcard: " .bintodq($bin_wmask)."<br />");
        #tr("Network: "  .bintodq($bin_net)." (Class $class)<br/>");
        #tr("Broadcast: ".bintodq($bin_bcast)."<br />");
        #tr("HostMin: "  .bintodq($bin_first)."<br />");
        #tr("HostMax: "  .bintodq($bin_last)."<br />");
        #tr("Hosts/Net: ".$host_total." $special"."<br />");

        $details = new \StdClass();
        $details->error = '';
        $details->address = $dq_host;
        $details->netmask = bintodq($bin_nmask);
        $details->network_class = $class;
        $details->wildcard = bintodq($bin_wmask);
        $details->network = bintodq($bin_net);
        $details->broadcast = bintodq($bin_bcast);
        $details->host_min = bintodq($bin_first);
        $details->host_max = bintodq($bin_last);
        $details->hosts_total = $host_total;
        $details->network_slash = $cdr_nmask;

        return($details);
    }
}

if (! function_exists('binnmtowm')) {
    function binnmtowm($binin)
    {
        $binin = rtrim((string)$binin, "0");
        if (!preg_match('/0/', $binin)) {
            return str_pad(str_replace("1", "0", $binin), 32, "1");
        } else {
            return "1010101010101010101010101010101010101010";
        }
    }
}

if (! function_exists('bintocdr')) {
    function bintocdr($binin)
    {
        return mb_strlen(rtrim((string)$binin, "0"));
    }
}

if (! function_exists('bintodq')) {
    function bintodq($binin)
    {
        if ($binin == "N/A") {
            return $binin;
        }
        $binin = explode(".", chunk_split($binin, 8, "."));
        for ($i = 0; $i < 4; $i++) {
            $dq[$i] = bindec($binin[$i]);
        }
        return implode(".", $dq);
    }
}

if (! function_exists('bintoint')) {
    function bintoint($binin)
    {
        return bindec($binin);
    }
}

if (! function_exists('binwmtonm')) {
    function binwmtonm($binin)
    {
        $binin = rtrim((string)$binin, "1");
        if (!preg_match('/1/', $binin)) {
            return str_pad(str_replace("0", "1", $binin), 32, "0");
        } else {
            return "1010101010101010101010101010101010101010";
        }
    }
}

if (! function_exists('cdrtobin')) {
    function cdrtobin($cdrin)
    {
        return str_pad(str_pad("", intval($cdrin), "1"), 32, "0");
    }
}

if (! function_exists('dotbin')) {
    function dotbin($binin, $cdr_nmask)
    {
        // splits 32 bit bin into dotted bin octets
        if ($binin == "N/A") {
            return $binin;
        }
        $oct = rtrim(chunk_split($binin, 8, "."), ".");
        if ($cdr_nmask > 0) {
            $offset = (int) ($cdr_nmask / 8);

            return mb_substr($oct, 0, $offset) . "&nbsp;&nbsp;&nbsp;" . mb_substr($oct, $offset);
        } else {
            return $oct;
        }
    }
}

if (! function_exists('dqtobin')) {
    function dqtobin($dqin)
    {
        if (!empty($dqin)) {
            $dq = explode(".", $dqin);
            for ($i = 0; $i < 4; $i++) {
                $bin[$i] = str_pad(decbin(intval($dq[$i])), 8, "0", STR_PAD_LEFT);
            }
            return implode("", $bin);
        }
        return '';
    }
}

if (! function_exists('inttobin')) {
    function inttobin($intin)
    {
        return str_pad(decbin($intin), 32, "0", STR_PAD_LEFT);
    }
}

if (!function_exists('ip_address_from_db')) {
    function ip_address_from_db(string $ip = '')
    {
        if (!is_string($ip)) {
            return '';
        }
        if (!empty($ip)) {
            if (stripos($ip, '.') !== false and substr_count($ip, '.') === 3) {
                // this is an ip v4 address
                $myip = explode(".", $ip);
                $ip = intval($myip[0]) . '.' . intval($myip[1]) . '.' . intval($myip[2]) . '.' . intval($myip[3]);
            }
            if (stripos($ip, ':') !== false) {
                // this is an ip v6 address
            }
        }
        return (string)$ip;
    }
}

function search_ip_to_db($ip = '')
{
    $return_ip = '';
    if (str_contains($ip, '.')) {
        $ip = explode('.', $ip);
        foreach ($ip as $value) {
            $return_ip .= ' ' . mb_substr("000" . $value, -3);
        }
        $return_ip = trim($return_ip);
        $return_ip = str_replace(' ', '.', $return_ip);
    }
    return $return_ip;
}

if (!function_exists('ip_address_to_db')) {
    function ip_address_to_db($ip = '')
    {
        if ($ip != "") {
            if (stripos($ip, '.') !== false) {
                // A cautionary thing. Something is sending a padded IP to be padded.
                $ip = ip_address_from_db($ip);
                if (filter_var($ip, FILTER_VALIDATE_IP)) {
                    // this is an ip v4 address
                    $myip = explode(".", $ip);
                    $myip[0] = mb_substr("000" . $myip[0], -3);
                    $myip[1] = mb_substr("000" . $myip[1], -3);
                    $myip[2] = mb_substr("000" . $myip[2], -3);
                    $myip[3] = mb_substr("000" . $myip[3], -3);
                    $ip = $myip[0] . '.' . $myip[1] . '.' . $myip[2] . '.' . $myip[3];
                } else {
                    $ip = '';
                }
            }
            if (stripos($ip, ':') !== false) {
                // this is an ip v6 address
            }
        }
        return (string)$ip;
    }
}

if (! function_exists('subnet_validate')) {
    # pass this function the $subnet string and it will check it is valid
    function subnet_validate($subnet)
    {
        $error = new \stdClass();
        $error->level = 'error';
        $error->message = '';

        if (!preg_match('/^[\d,\.,\/,-]*$/', $subnet)) {
            $error->message = 'Invalid Subnet. Received (' . $subnet . ').';
            log_message('error', $error->message);
            log_message('error', json_encode($error));
            $GLOBALS['stash'] = $error;
            return '';
        }

        if (str_contains($subnet, '/') and str_contains($subnet, '-')) {
            // We cannot have both a range AND a slash
            $error->message = 'A subnet cannot contain / and -. Received (' . $subnet . ').';
            log_message('error', $error->message);
            $GLOBALS['stash'] = $error;
            return '';
        }

        if (substr_count($subnet, '.') !== 3) {
            // We MUST have four octets (3x .)
            $error->message = 'Subnet must contain four octets. Received (' . $subnet . ').';
            log_message('error', $error->message);
            $GLOBALS['stash'] = $error;
            return '';
        }

        $net = explode('/', $subnet);
        if (!empty($net[1])) {
            // Validate the subnet mask
            if ($net[1] < 1 or $net[1] > 32) {
                $error->message = 'Subnet mask must be between 1 and 32. Received (' . $subnet . ').';
                log_message('error', $error->message);
                $GLOBALS['stash'] = $error;
                return '';
            }
        }

        $temp = explode('.', $net[0]);
        for ($i = 0; $i < count($temp); $i++) {
            if (str_contains($temp[$i], '-')) {
                $temp2 = explode('-', $temp[$i]);
                if ($temp2[0] < 0 or $temp2[0] > 255) {
                    $error->message = "Subnet octet " . ($i + 1) . " has a value of " . $temp[$i] . ' and is out of bounds. Received (' . $subnet . ').';
                    log_message('error', $error->message);
                    $GLOBALS['stash'] = $error;
                    return '';
                }
                if ($temp2[1] < 0 or $temp2[1] > 255) {
                    $error->message = "Subnet octet " . ($i + 1) . " has a value of " . $temp[$i] . ' and is out of bounds. Received (' . $subnet . ').';
                    log_message('error', $error->message);
                    $GLOBALS['stash'] = $error;
                    return '';
                }
            }
            if (!str_contains($temp[$i], '-')) {
                if ($temp[$i] < 0 or $temp[$i] > 255) {
                    $error->message = "Subnet octet " . ($i + 1) . " has a value of " . $temp[$i] . ' and is out of bounds. Received (' . $subnet . ').';
                    log_message('error', $error->message);
                    $GLOBALS['stash'] = $error;
                    return '';
                }
            }
        }
        return $subnet;
    }
}

if (! function_exists('ad_server_validate')) {
    /**
     * An AD server is a host name or an IP, with no scheme or port: discover_ad adds ldaps://.
     */
    function ad_server_validate(string $ad_server): bool
    {
        return filter_var($ad_server, FILTER_VALIDATE_IP) !== false
            || filter_var($ad_server, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) !== false;
    }
}

if (! function_exists('dns_validate')) {
    # pass this function the $details object and it will check hostname, domain and fqdn
    # we need an ip or a hostname and a working DNS to get all details
    function dns_validate($details)
    {
        if (!isset($details)) {
            log_message('error', 'No object passed to network_helper::dns_validate.');
            return;
        }
        if (empty($details->ip)) {
            log_message('error', 'No IP passed to network_helper::dns_validate.');
            return $details;
        }
        if (!filter_var($details->ip, FILTER_VALIDATE_IP)) {
            log_message('error', 'Invalid IP passed to network_helper::dns_validate.');
            return $details;
        }
        $discoveryLogModel = new \App\Models\DiscoveryLogModel();
        $log = new \StdClass();
        $log->ip = $details->ip;
        $log->severity = 7;
        $log->command_status = 'notice';
        if (!empty($details->discovery_id)) {
            $log->discovery_id = $details->discovery_id;
        }
        $details->dns_hostname = strtolower(gethostbyaddr($details->ip));
        if (str_contains($details->dns_hostname, ".")) {
            if (!filter_var($details->dns_hostname, FILTER_VALIDATE_IP)) {
                # we got a FQDN back from DNS - split it up
                $details->dns_fqdn = strtolower($details->dns_hostname);
                $log->message = 'Set DNS FQDN for ' . $details->ip . ' in network_helper::dns_validate';
                $log->command_output = $details->dns_fqdn;
                $discoveryLogModel->create($log);

                $temp = explode(".", $details->dns_hostname);
                $details->dns_hostname = $temp[0];
                unset($temp[0]);
                $log->message = 'Set DNS hostname for ' . $details->ip . ' in network_helper::dns_validate';
                $log->command_output = $details->dns_hostname;
                $discoveryLogModel->create($log);

                $details->dns_domain = implode(".", $temp);
                unset($temp);
                $log->message = 'Set DNS domain for ' . $details->ip . ' in network_helper::dns_validate';
                $log->command_output = $details->dns_domain;
                $discoveryLogModel->create($log);
            } else {
                # we got an ip address back from DNS, remove it
                $details->dns_hostname = '';
                $log->message = 'Received IP, not hostname for ' . $details->ip . ' in network_helper::dns_validate';
                $log->command_output = $details->hostname;
                $discoveryLogModel->create($log);
            }
        } else {
            $log->message = 'DNS returned a hostname only for ' . $details->ip . ' in network_helper::dns_validate';
            $log->command_output = $details->dns_hostname;
            $discoveryLogModel->create($log);
        }
        return $details;
    }
}

if (! function_exists('sanitize_hostname')) {
    /**
     * Strip tags, trim, and keep first 30 chars for safe hostname use.
     */
    function sanitize_hostname(string $value): string
    {
        return substr(trim(strip_tags($value)), 0, 30);
    }
}

if (! function_exists('execute_fingerprint_scanner')) {
    /**
     * Prefer hostname from fingerprints cache (DHCP sniffer) when credentials
     * did not provide one. Cache key is MAC (leases change IPs; MAC is stable).
     */
    function execute_fingerprint_scanner($device)
    {
        if (empty($device) or empty($device->mac_address)) {
            return $device;
        }
        if (!empty($device->hostname)) {
            return $device;
        }

        $discoveryLogModel = new \App\Models\DiscoveryLogModel();
        $log = new \StdClass();
        $log->ip = !empty($device->ip) ? $device->ip : '';
        $log->severity = 7;
        $log->command_status = 'notice';
        $log->discovery_id = $device->discovery_id;
        // Where does this id comes from.
        if (!empty($device->id)) {
            $log->device_id = $device->id;
        }

        $db = db_connect();
        // Match Ruby storage: type DHCP + lowercase colon MAC
        $mac = strtolower(trim((string) $device->mac_address));
        $log->message = 'Checking DHCP fingerprint for ' . $mac;
        $fingerprint_sql = "SELECT data FROM fingerprints WHERE type = 'DHCP' AND host_identifier = ? LIMIT 1";
        $log->command = $fingerprint_sql;
        $command_start = microtime(true);
        try {
            $row = $db->query($fingerprint_sql, [$mac])->getRow();
        } catch (Throwable $e) {
            $log->command_output = $e->getMessage();
            $log->message = 'DHCP fingerprint lookup failed for ' . $mac;
            $log->command_time_to_execute = microtime(true) - $command_start;
            $discoveryLogModel->create($log);
            return $device;
        }
        $log->command_time_to_execute = microtime(true) - $command_start;

        if (empty($row)) {
            $log->message = 'No DHCP fingerprint for ' . $mac;
            $discoveryLogModel->create($log);
            return $device;
        }
        log_message('debug', 'DHCP fingerprint raw for ' . $mac . ': ' . json_encode($row->data));

        $data = json_decode($row->data);
        if (!is_string($data->name ?? null)) {
            $log->message = 'DHCP fingerprint for ' . $mac . ' had no usable name';
            $discoveryLogModel->create($log);
            return $device;
        }
        $hostname = sanitize_hostname($data->name);
        $log->command_output = $hostname;
        // Reject empty or IP-looking "names" (not a useful hostname)
        if ($hostname === '' or filter_var($hostname, FILTER_VALIDATE_IP)) {
            $log->message = 'DHCP fingerprint for ' . $mac . ' had no usable name';
            $discoveryLogModel->create($log);
            return $device;
        }

        $device->hostname = $hostname;
        $log->message = 'Set hostname from DHCP fingerprint for ' . $log->ip;
        $discoveryLogModel->create($log);

        return $device;
    }
}

if (! function_exists('leetha_verdict')) {
    /**
     * Read one MAC's verdict from leetha's SQLite database, read-only.
     * Returns the Open-AudIT type, os_family and os_version it gives, without
     * empty ones, or an empty array when no verdict has certainty 70 or more.
     */
    function leetha_verdict(string $mac, string $db_path): array
    {
        // Leetha category (lowercase, spaces as _) => Open-AudIT devices.type.
        // Other categories keep their own name.
        $types = [
            'workstation' => 'computer', 'laptop' => 'computer', 'desktop' => 'computer',
            'computer' => 'computer', 'server' => 'computer', 'thin_client' => 'computer',
            'sbc' => 'computer', 'virtual_machine' => 'computer', 'hypervisor' => 'computer',
            'esxi' => 'computer', 'proxmox' => 'computer', 'hyper_v' => 'computer',
            'xen' => 'computer', 'kvm_host' => 'computer', 'container_host' => 'computer',
            'docker_host' => 'computer', 'kubernetes_node' => 'computer', 'k8s_node' => 'computer',
            'dns_server' => 'computer', 'ntp_server' => 'computer', 'ci_server' => 'computer',
            'ci_runner' => 'computer', 'monitoring' => 'computer', 'siem' => 'computer',
            'scada_server' => 'computer', 'wordpress_server' => 'computer', 'key_server' => 'computer',
            // Leetha's gateway is an AI gateway (LiteLLM), a server, not a network gateway
            'gateway' => 'computer',
            'phone' => 'smart phone', 'smartphone' => 'smart phone', 'mobile' => 'smart phone',
            'mobile_phone' => 'smart phone',
            'tablet' => 'tablet', 'e_reader' => 'tablet', 'ebook_reader' => 'tablet', 'ereader' => 'tablet',
            'pda' => 'pda',
            'printer' => 'printer', 'multifunction' => 'printer', 'multifunction_device' => 'printer',
            'mfp' => 'printer', 'label_printer' => 'printer', 'sharp_printer' => 'printer',
            'aio' => 'printer', 'lbp' => 'printer', 'clbp' => 'printer',
            'scanner' => 'scanner',
            'barcode_scanner' => 'bar code reader',
            'router' => 'router', 'industrial_router' => 'router',
            'mesh_router' => 'wireless router',
            'switch' => 'switch', 'industrial_switch' => 'switch',
            'firewall' => 'firewall',
            'access_point' => 'wap', 'wap' => 'wap', 'wireless_access_point' => 'wap',
            'wireless_controller' => 'wac',
            'wireless_bridge' => 'wireless link',
            'load_balancer' => 'load balancer',
            'vpn' => 'vpn terminator',
            'wan_optimizer' => 'wan accelerator',
            'ids_ips' => 'network ids', 'ips' => 'network ids',
            'proxy' => 'proxy',
            'network_device' => 'network device', 'networking' => 'network device',
            'network_appliance' => 'network device', 'network_management_device' => 'network device',
            'network_diagnostics' => 'network device',
            'cable_modem' => 'cable modem', 'docsis_cable_modem' => 'cable modem',
            'serial_server' => 'serial to ethernet', 'device_server' => 'serial to ethernet',
            'bmc' => 'remote access controller', 'lights_out_management' => 'remote access controller',
            'nas' => 'nas', 'file_storage' => 'nas',
            'storage' => 'storage misc', 'storage_array' => 'storage misc', 'backup_appliance' => 'storage misc',
            'cloud_backup' => 'storage misc',
            'smart_tv' => 'media device', 'tv' => 'media device', 'smarttv' => 'media device',
            'iptv' => 'media device', 'media_device' => 'media device', 'media_player' => 'media device',
            'media_server' => 'media device', 'streaming_device' => 'media device',
            'video_streaming' => 'media device', 'smart_display' => 'media device',
            'smart_speaker' => 'media device', 'speaker' => 'media device', 'av_receiver' => 'media device',
            'digital_media_receiver' => 'media device', 'media_link_controller' => 'media device',
            'multimedia_device' => 'media device', 'network_audio' => 'media device', 'audio' => 'media device',
            'video_encoder' => 'media device', 'audio_encoder' => 'media device',
            'game_console' => 'game console', 'gaming_console' => 'game console', 'gaming' => 'game console',
            'camera' => 'security camera', 'ip_camera' => 'security camera', 'dvr' => 'security camera',
            'doorbell_camera' => 'security camera', 'ip_network_camera' => 'security camera',
            'web_cam' => 'webcam',
            'voip_phone' => 'voip phone', 'voip' => 'voip phone', 'video_phone' => 'voip phone',
            'sip_device' => 'voip phone',
            'voip_gateway' => 'voip gateway', 'sip_gateway' => 'voip gateway',
            'pbx' => 'pbx', 'voip_server' => 'pbx', 'voip_switch' => 'pbx',
            'video_conferencing' => 'video conference',
            'telecom' => 'telecom misc',
            'building_automation' => 'building management', 'building_controller' => 'building management',
            'hvac_controller' => 'building management', 'lighting_controller' => 'building management',
            'pos_terminal' => 'point of sale',
            'ups' => 'ups',
            // Leetha's bridge is a HomeKit bridge, not a network bridge
            'bridge' => 'home hub',
        ];

        // Leetha platform => Open-AudIT's own os_family. Other platforms keep their own name.
        // Exact case: leetha's "IOS" is Cisco, "iOS" is Apple.
        $os_families = [
            'macOS' => 'MacOS', 'macOS 13+' => 'MacOS', 'Mac OS' => 'MacOS', 'Mac OS X' => 'MacOS', 'MacOS X' => 'MacOS',
            'iOS' => 'Apple IOS', 'iOS 16+' => 'Apple IOS', 'iPadOS' => 'Apple IOS',
            'Android 10+' => 'Android', 'Android 10-12' => 'Android', 'Android 12+' => 'Android',
            'Android 13-15' => 'Android',
            'Windows 8.1' => 'Windows 8',
            'Windows Server 2003' => 'Windows 2003', 'Windows Server 2008' => 'Windows 2008',
            'Windows Server 2008 R2' => 'Windows 2008', 'Windows Server 2012' => 'Windows 2012',
            'Windows Server 2012 R2' => 'Windows 2012', 'Windows Server 2016' => 'Windows 2016',
            'Windows Server 2019' => 'Windows 2019', 'Windows Server 2022' => 'Windows 2022',
            'Linux (Ubuntu)' => 'Ubuntu', 'Linux/Ubuntu' => 'Ubuntu', 'Linux (Debian)' => 'Debian',
            'Linux/Debian' => 'Debian', 'Linux (CentOS)' => 'CentOS', 'Linux (Fedora)' => 'Fedora',
            'Linux (RHEL)' => 'RedHat', 'Linux/RHEL' => 'RedHat', 'RHEL' => 'RedHat',
            'Linux (AlmaLinux)' => 'AlmaLinux', 'Linux (Rocky)' => 'Rocky Linux', 'Linux (SUSE)' => 'SUSE',
            'ESXi' => 'VMware ESXi',
            'IOS' => 'Cisco IOS', 'IOS-XE' => 'Cisco IOS-XE', 'IOS XE' => 'Cisco IOS-XE', 'NX-OS' => 'Cisco NX-OS',
            'CatOS' => 'Cisco CatOS',
            'PAN-OS' => 'Pan-OS',
            'DSM' => 'Synology DSM',
            'AIX' => 'IBM AIX',
            'EOS' => 'Arista EOS',
        ];

        $leetha = new \SQLite3($db_path, SQLITE3_OPEN_READONLY);
        $leetha->enableExceptions(true);
        try {
            $query = $leetha->prepare('SELECT category, platform, platform_version FROM verdicts WHERE hw_addr = :mac AND certainty >= 70');
            $query->bindValue(':mac', $mac, SQLITE3_TEXT);
            $row = $query->execute()->fetchArray(SQLITE3_ASSOC);
        } finally {
            $leetha->close();
        }
        if (empty($row)) {
            return [];
        }

        // Leetha builds these from LAN packets: strip markup and fit the column sizes.
        // Feed labels come as is ("Wireless Access Point"), so match them as "wireless_access_point".
        $category = str_replace([' ', '-'], '_', strtolower(trim(strip_tags((string) $row['category']))));
        $platform = trim(strip_tags((string) $row['platform']));
        $verdict = [
            'type' => $types[$category] ?? substr(str_replace('_', ' ', $category), 0, 50),
            'os_family' => substr($os_families[$platform] ?? $platform, 0, 50),
            'os_version' => substr(trim(strip_tags((string) $row['platform_version'])), 0, 200),
        ];

        return array_filter($verdict);
    }
}

if (! function_exists('execute_leetha_lookup')) {
    /**
     * Set type, os_family and os_version from leetha's verdict for the device's MAC.
     * Called only when no credential worked, so all three are still empty.
     */
    function execute_leetha_lookup($device)
    {
        if (empty($device) or empty($device->mac_address)) {
            return $device;
        }

        $discoveryLogModel = new \App\Models\DiscoveryLogModel();
        $log = new \StdClass();
        $log->ip = !empty($device->ip) ? $device->ip : '';
        $log->severity = 7;
        $log->command_status = 'notice';
        $log->discovery_id = $device->discovery_id;
        if (!empty($device->id)) {
            $log->device_id = $device->id;
        }

        if (!file_exists(LEETHA_DB_PATH)) {
            $log->message = 'No leetha database at ' . LEETHA_DB_PATH;
            $discoveryLogModel->create($log);
            return $device;
        }

        // Leetha stores lowercase colon MACs, like the DHCP fingerprint cache
        $mac = strtolower(trim((string) $device->mac_address));
        $command_start = microtime(true);
        try {
            $verdict = leetha_verdict($mac, LEETHA_DB_PATH);
        } catch (Throwable $e) {
            $log->command_output = $e->getMessage();
            $log->message = 'Leetha lookup failed for ' . $mac;
            $log->command_time_to_execute = microtime(true) - $command_start;
            $discoveryLogModel->create($log);
            return $device;
        }
        $log->command_time_to_execute = microtime(true) - $command_start;

        if (empty($verdict)) {
            $log->message = 'No leetha verdict with certainty 70 or more for ' . $mac;
            $discoveryLogModel->create($log);
            return $device;
        }

        foreach ($verdict as $key => $value) {
            $device->{$key} = $value;
        }
        $log->command_output = json_encode($verdict);
        $log->message = 'Set ' . implode(', ', array_keys($verdict)) . ' from leetha for ' . $log->ip;
        $discoveryLogModel->create($log);

        return $device;
    }
}

if (! function_exists('execute_localname_scanner')) {
    /**
     * Resolve hostname via geeklab/localname when credentials did not provide one.
     * $protocol_type: mdns | netbios | llmnr
     */
    function execute_localname_scanner($device, string $protocol_type)
    {
        if (empty($device) or empty($device->ip)) {
            return $device;
        }
        if (!empty($device->hostname)) {
            return $device;
        }
        if (!filter_var($device->ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            return $device;
        }

        $resolvers = [
            'mdns' => \Geeklab\Localname\Resolvers\Mdns::class,
            'netbios' => \Geeklab\Localname\Resolvers\Netbios::class,
            'llmnr' => \Geeklab\Localname\Resolvers\Llmnr::class,
        ];

        $discoveryLogModel = new \App\Models\DiscoveryLogModel();
        $log = new \StdClass();
        $log->ip = $device->ip;
        $log->severity = 7;
        $log->command_status = 'notice';
        $log->discovery_id = $device->discovery_id;
        // Where does this id comes from.
        if (!empty($device->id)) {
            $log->device_id = $device->id;
        }

        $label = strtoupper($protocol_type);
        if (!extension_loaded('sockets')) {
            $log->message = 'ext-sockets not loaded, skipping ' . $label . ' for ' . $device->ip;
            $discoveryLogModel->create($log);
            return $device;
        }

        $log->message = 'Checking ' . $label;
        $discoveryLogModel->create($log);

        $log->message = 'Checking ' . $label . ' for ' . $device->ip;
        $log->command = '::resolve(' . $device->ip . ')';
        $command_start = microtime(true);
        $resolved_name = '';
        try {
            $resolver = new $resolvers[$protocol_type](timeout: 15.0);
            $result = $resolver->resolve($device->ip);
            log_message('debug', $label . ' resolve raw for ' . $device->ip . ': ' . json_encode($result));
            if (!empty($result)) {
                $resolved_name = sanitize_hostname((string) $result);
            }
            $log->command_output = $resolved_name;
        } catch (Throwable $e) {
            $log->command_output = $e->getMessage();
            $log->message = $label . ' error for ' . $device->ip;
            $log->command_time_to_execute = microtime(true) - $command_start;
            $discoveryLogModel->create($log);
            return $device;
        }
        $log->command_time_to_execute = microtime(true) - $command_start;

        $resolved_name = preg_replace('/\.local$/i', '', $resolved_name);

        if ($resolved_name === '' or filter_var($resolved_name, FILTER_VALIDATE_IP)) {
            $log->message = 'No ' . $label . ' hostname for ' . $device->ip;
            $discoveryLogModel->create($log);
            return $device;
        }

        $device->hostname = $resolved_name;

        $log->message = 'Set hostname from ' . $label . ' for ' . $device->ip;
        $discoveryLogModel->create($log);

        return $device;
    }
}

/**
 * Test if the passed IP is in an existing network in the database
 *
 * @param  string $ip_address A standard IP
 * @return bool               Returns true if ip is contained in any network in the database, false otherwise
 */
function check_ip(string $ip = ''): bool
{
    if (empty($ip)) {
        return false;
    }

    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
        return true;
    }

    if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
        return false;
    }

    if (function_exists('get_instance')) {
        $instance = & get_instance();
    } else {
        $instance = new stdClass();
        $instance->config = config('OpenAudit');
    }

    if ($ip === '127.0.0.1' or $ip === '127.0.1.1') {
        return true;
    }
    if ($ip === '::1') {
        return true;
    }
    // TODO - IPv6 support
    if (stripos($ip, ':') !== false) {
        return true;
    }

    $db = db_connect();
    $sql = "SELECT COUNT(id) AS count FROM networks WHERE ((-1 << (33 - INSTR(BIN(INET_ATON(cidr_to_mask(SUBSTR(network, LOCATE('/', network)+1)))), '0'))) & INET_ATON(?) = INET_ATON(SUBSTR(network, 1, LOCATE('/', network)-1)) OR network = '" . $ip . "/32')";

    $result = $db->query($sql, [$ip])->getResult();

    if (!empty($db->error()->code)) {
        log_message('error', json_encode($db->error()));
        return false;
    }

    if (intval($result[0]->count) > 0) {
        return true;
    } else {
        log_message('warning', 'IP not in the list of blessed subnets (supplied IP: ' . $ip . ')');
        return false;
    }
}
