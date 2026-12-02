<?php

date_default_timezone_set(getenv('TZ') ?: 'Europe/Zurich');

const DATA_DIR   = __DIR__ . '/data';
const IP_FILE    = DATA_DIR . '/curr_ip.txt';
const FAIL_FILE  = DATA_DIR . '/failed_notified_ip.txt';
const API_CONFIG = __DIR__ . '/dns-api-config.json';

if (!is_dir(DATA_DIR)) {
    mkdir(DATA_DIR, 0775, true);
}

info('start');

$currIP = trim((string) @file_get_contents(getenv('CHECK_URL') ?: 'https://www.ipv4.dosh.ch'));
$lastIP = is_file(IP_FILE) ? trim(file_get_contents(IP_FILE)) : '';

if (!filter_var($currIP, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
    info('IP check failed, got: "' . $currIP . '"');
    exit(0);
}

if ($currIP !== $lastIP) {
    info("IP change: $lastIP => $currIP");

    $failedIP = is_file(FAIL_FILE) ? trim(file_get_contents(FAIL_FILE)) : '';
    if ($failedIP !== $currIP) {
        telegram('Die IP des Servers hat sich geändert' . PHP_EOL . "$lastIP => $currIP");
    }

    $cfg = json_decode(file_get_contents(API_CONFIG), true);

    $success = true;
    foreach ($cfg['zones'] as $zone) {
        foreach ($zone['record_ids'] as $recordID) {
            if (!dnsCall($cfg['token'], $zone['zone_id'], $recordID, $currIP)) {
                $success = false;
            }
        }
    }

    if ($success) {
        info('dns successfully changed');
        telegram('DNS-Anpassung erfolgreich');
        file_put_contents(IP_FILE, $currIP);
        @unlink(FAIL_FILE);
    } else {
        info('dns call failed');
        if ($failedIP !== $currIP) {
            telegram('DNS-Anpassung fehlgeschlagen (Retry beim nächsten Check)');
            file_put_contents(FAIL_FILE, $currIP);
        }
    }
}

info('finished');

function telegram(string $text): void {
    $ch = curl_init('https://api.telegram.org/bot' . getenv('TG_BOT_TOKEN') . '/sendMessage');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_POSTFIELDS     => [
            'chat_id' => getenv('TG_CHAT_ID'),
            'text'    => $text,
        ],
    ]);
    curl_exec($ch);
    if (curl_errno($ch)) {
        info('telegram error: ' . curl_error($ch));
    }
    curl_close($ch);
}

function dnsCall($token, $zoneID, $recordID, $ip): bool {
    $ch = curl_init();
    curl_setopt_array($ch, [
        CURLOPT_URL            => sprintf('https://api.ns1.hosttech.eu/api/user/v1/zones/%d/records/%d', $zoneID, $recordID),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 20,
        CURLOPT_CUSTOMREQUEST  => 'PUT',
        CURLOPT_POSTFIELDS     => json_encode(['ipv4' => $ip, 'ttl' => 600]),
        CURLOPT_HTTPHEADER     => [
            'Authorization: Bearer ' . $token,
            'Content-Type: application/json',
        ],
    ]);
    curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return $code === 200;
}

function info(string $msg): void {
    echo '[' . date('d.m.Y H:i:s') . '] ' . $msg . PHP_EOL;
}