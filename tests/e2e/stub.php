<?php

// A stand-in for the InternetData API, answering the addresses the e2e scenarios use in the shapes the
// real API answers them, by plan: no key (its fewer fields), a free-plan key, which answers the same
// on its quota (`free-key`), one past it (`quota-spent`), a paid key past its organization's overage
// cap (`cap-reached`), or any other key as a paid one.
// Every request is appended to /tmp/stub.log, so a scenario can count lookups. Run with `php -S`.

declare(strict_types=1);

$path = (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$key = trim(preg_replace('/^Bearer\s+/i', '', $_SERVER['HTTP_AUTHORIZATION'] ?? '') ?: ($_SERVER['HTTP_X_API_KEY'] ?? ''));
$agent = isset($_GET['user_agent']) && is_string($_GET['user_agent']) ? $_GET['user_agent'] : '';
file_put_contents('/tmp/stub.log', sprintf("%s %s %s%s\n", $_SERVER['REQUEST_METHOD'] ?? '', $path, $key === '' ? '-' : $key, $agent === '' ? '' : ' ua=' . rawurlencode($agent)), FILE_APPEND);
header('Content-Type: application/json');

function reply(int $status, array $body): never
{
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_SLASHES);
    exit;
}

if ($path === '/oauth/device_authorization') {
    @unlink('/tmp/stub-polls');
    reply(200, [
        'device_code' => 'device-code-1',
        'user_code' => 'WXYZ-1234',
        'verification_uri' => 'http://stub.test/device',
        'verification_uri_complete' => 'http://stub.test/device?user_code=WXYZ-1234',
        'expires_in' => 600,
        'interval' => 1,
    ]);
}
if ($path === '/oauth/token') {
    $polls = (int) @file_get_contents('/tmp/stub-polls') + 1;
    file_put_contents('/tmp/stub-polls', (string) $polls);
    if ($polls < 2) {
        reply(400, ['error' => 'authorization_pending']);
    }
    reply(200, [
        'access_token' => 'access-1',
        'token_type' => 'Bearer',
        'expires_in' => 3600,
        'refresh_token' => 'refresh-1',
        'scope' => 'apikeys.read apikeys.reveal',
        'mslm:apikey_id' => '0ab424cc-7619-4dad-b027-afacdc2cedb0',
        'mslm:apikey' => 'max-key',
    ]);
}
if ($path === '/oauth/revoke') {
    reply(200, []);
}
if ($path === '/api/v1/entitlement') {
    if ($key === '' || $key === 'bad-key') {
        reply(401, ['error' => 'invalid API key']);
    }
    $free = $key === 'free-key' || $key === 'quota-spent';
    // A free key's usage is a quota, as a paid key's is.
    reply(200, [
        'org_id' => '85bb51e4-2eb6-4a31-8e4d-02ba8b98fe61',
        'apikey' => ['id' => '0ab424cc-7619-4dad-b027-afacdc2cedb0', 'expires' => null, 'allowed_cidrs' => []],
        'plan' => ['key' => $free ? 'free' : 'max', 'name' => $free ? 'Free' : 'Max', 'tier' => $free ? 'free' : 'max'],
        'usage' => $free
            ? [
                'requests' => $key === 'quota-spent' ? 600 : 37,
                'quota' => 600,
                'hard_limit' => 600,
                'window_start' => '2026-12-01T00:00:00Z',
                'window_end' => '2027-01-01T00:00:00Z',
            ]
            : [
                'requests' => 1240,
                'quota' => 5000000,
                'hard_limit' => null,
                'window_start' => '2026-11-01T00:00:00Z',
                'window_end' => '2026-12-01T00:00:00Z',
            ],
    ]);
}
if ($key === 'spent-key') {
    reply(429, ['error' => 'quota exceeded']);
}

$ip = ltrim($path, '/');
if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
    reply(400, ['error' => 'not a valid IP address']);
}
$country = fn (string $code, string $name, string $continent, string $continentName, string $timezone): array => [
    'continent' => $continent, 'continent_name' => $continentName, 'country' => $code, 'country_name' => $name,
    'timezone' => $timezone, 'currency_code' => 'EUR', 'currency_name' => 'Euro', 'currency_symbol' => 'EUR',
    'flag_emoji' => '', 'flag_unicode' => '',
];
$location = $country('DE', 'Germany', 'EU', 'Europe', 'Europe/Berlin');
$asn = ['asn' => 3320, 'name' => 'Deutsche Telekom AG', 'domain' => 'telekom.de', 'type' => 'isp', 'prefix' => $ip . '/32'];
$company = ['name' => 'Deutsche Telekom AG', 'domain' => 'telekom.de'];
$free = [
    'is_bot' => false, 'is_tor' => false, 'is_relay' => false, 'is_anycast' => false, 'is_carrier' => false,
    'is_satellite' => false, 'is_ssh' => false, 'is_smtp' => false, 'is_web' => false, 'is_dns_resolver' => false,
    'is_bittorrent' => false,
];
$paid = [
    'is_vpn' => false, 'is_resproxy' => false, 'is_dcproxy' => false, 'is_ispproxy' => false, 'is_mobproxy' => false, 'is_pubproxy' => false,
    'is_hosting' => false, 'is_cdn' => false,
];
$details = ['tor' => (object) [], 'relay' => (object) []];
$paidDetails = [
    'vpn' => (object) [], 'resproxy' => (object) [], 'dcproxy' => (object) [], 'ispproxy' => (object) [], 'mobproxy' => (object) [],
    'pubproxy' => (object) [], 'hosting' => (object) [], 'cdn' => (object) [], 'carrier' => (object) [],
    'satellite' => (object) [], 'ssh' => (object) [], 'smtp' => (object) [], 'web' => [],
    'dns_resolver' => (object) [], 'bittorrent' => (object) [], 'bot' => (object) [],
];
$bot = fn (string $provider, string $name, string $agent, array $categories, string $by): array => [
    'provider' => $provider, 'provider_name' => $name, 'agents' => [$agent], 'categories' => $categories,
    'verified' => true, 'identity' => 'verified', 'verified_by' => $by, 'confidence' => 'high',
    'first_seen' => '2026-11-15', 'last_seen' => '2026-11-22',
];
$class = fn (string $provider): array => [
    'provider' => $provider, 'provider_name' => ucfirst($provider), 'confidence' => 'high', 'last_seen' => '2026-11-13',
];
$proxy = fn (int $hits): array => [
    'provider' => 'ippeak', 'provider_name' => 'IPPeak', 'first_seen' => '2026-08-06', 'last_seen' => '2026-11-10',
    'hits' => $hits, 'hits_days_pct' => 2, 'providers_num' => 1,
];
// A web server on a port of the address. A VPN's server and a home router both run one, so the VPN visitor and
// the clean one carry it, which puts a list in a paid answer.
$web = fn (int $port, string $title): array => [
    'port' => $port, 'tls_ok' => $port === 443, 'session_ok' => true, 'status_code' => 200, 'server' => 'nginx',
    'location' => '', 'title' => $title, 'cert_subject_cn' => '', 'cert_subject_o' => '', 'cert_issuer_dn' => '',
    'cert_browser_trusted' => false, 'tls_version' => $port === 443 ? 'TLSv1.3' : '', 'first_seen' => '2026-10-23',
    'last_seen' => '2026-11-10',
];
switch ($ip) {
    case '45.83.91.1':
        $paid['is_vpn'] = $paid['is_hosting'] = $free['is_web'] = true;
        $paidDetails['vpn'] = $class('nordvpn');
        $paidDetails['hosting'] = $class('m247');
        $paidDetails['web'] = [$web(80, ''), $web(443, '')];
        $location = $country('SE', 'Sweden', 'EU', 'Europe', 'Europe/Stockholm');
        $asn = ['asn' => 9009, 'name' => 'M247 Europe SRL', 'domain' => 'm247global.com', 'type' => 'hosting', 'prefix' => '45.83.91.0/24'];
        $company = ['name' => 'M247 Europe SRL', 'domain' => 'm247.com'];
        break;
    case '81.2.69.142':
        $free['is_web'] = true;
        $paidDetails['web'] = [$web(80, 'Router login')];
        break;
    case '185.220.101.1':
        $free['is_tor'] = true;
        $paid['is_hosting'] = true;
        $details['tor'] = $class('');
        $paidDetails['hosting'] = $class('');
        $asn = ['asn' => 60729, 'name' => 'Stiftung Erneuerbare Freiheit', 'domain' => 'zwiebelfreunde.de', 'type' => 'hosting', 'prefix' => '185.220.101.0/24'];
        $company = ['name' => 'Stiftung Erneuerbare Freiheit', 'domain' => 'zwiebelfreunde.de'];
        break;
    case '85.255.232.1':
        $paid['is_carrier'] = $paid['is_resproxy'] = true;
        $paidDetails['resproxy'] = $proxy(2);
        break;
    case '85.255.232.2':
        $paid['is_carrier'] = $paid['is_resproxy'] = true;
        unset($paidDetails['resproxy']);
        break;
    case '5.6.7.8':
        $paid['is_resproxy'] = true;
        $paidDetails['resproxy'] = $proxy(2);
        break;
    case '66.249.66.1':
        $paid['is_hosting'] = $free['is_bot'] = true;
        $paidDetails['hosting'] = $class('gcp');
        $paidDetails['bot'] = $bot('google', 'Google', 'Googlebot', ['ai_search', 'other', 'search_engine'], 'list');
        $location = $country('US', 'United States', 'NA', 'North America', 'America/Chicago');
        $asn = ['asn' => 15169, 'name' => 'Google LLC', 'domain' => 'google.com', 'type' => 'hosting', 'prefix' => '66.249.64.0/19'];
        $company = ['name' => 'Google LLC', 'domain' => 'google.com'];
        break;
    case '5.255.253.1':
        // A search engine's crawler outside the plugin's published ranges, which only a paid answer vouches for.
        $free['is_bot'] = true;
        $paidDetails['bot'] = $bot('yandex', 'Yandex', 'YandexBot', ['search_engine'], 'rdns');
        $location = $country('RU', 'Russia', 'EU', 'Europe', 'Europe/Moscow');
        $asn = ['asn' => 13238, 'name' => 'YANDEX LLC', 'domain' => 'yandex.ru', 'type' => 'business', 'prefix' => '5.255.192.0/18'];
        $company = ['name' => 'YANDEX LLC', 'domain' => 'yandex.ru'];
        break;
    case '90.0.0.1':
        $location = $country('FR', 'France', 'EU', 'Europe', 'Europe/Paris');
        $asn = ['asn' => 3215, 'name' => 'Orange S.A.', 'domain' => 'orange.com', 'type' => 'isp', 'prefix' => '90.0.0.0/16'];
        $company = ['name' => 'Orange S.A.', 'domain' => 'orange.com'];
        break;
    case '24.48.0.1':
        $location = $country('US', 'United States', 'NA', 'North America', 'America/New_York');
        $asn = ['asn' => 7922, 'name' => 'Comcast Cable Communications, LLC', 'domain' => 'comcast.com', 'type' => 'isp', 'prefix' => '24.48.0.0/16'];
        $company = ['name' => 'Comcast Cable Communications, LLC', 'domain' => 'comcast.com'];
        break;
}
// An answer without a key has no network type, company or abuse contact, which a paid answer carries.
$keyless = ['ip' => $ip, 'is_bogon' => false] + $free + $details + [
    'location' => $location, 'asn' => array_diff_key($asn, ['type' => 1]) + ['country' => $location['country'], 'rpki_status' => 'valid'],
    'hostname' => '',
];
$full = ['ip' => $ip, 'is_bogon' => false] + $paid + $free + $paidDetails + $details + [
    'location' => $location + ['region' => '', 'region_code' => '', 'city' => '', 'postal_code' => '', 'latitude' => 0, 'longitude' => 0,
        'accuracy_radius' => 100, 'geoname_id' => '', 'dma_code' => '', 'last_changed' => '2026-10-06'],
    'asn' => $asn + ['country' => $location['country'], 'rpki_status' => 'valid'],
    'company' => $company + ['type' => $asn['type'], 'country' => $location['country']],
    'hostname' => '',
    'abuse' => ['email' => 'abuse@' . $asn['domain'], 'name' => $asn['name'], 'phone' => '', 'address' => '',
        'country' => $location['country'], 'network' => $asn['prefix'], 'validated' => true, 'unvalidated_since' => ''],
];
// A paid answer adds a verdict on the User-Agent sent with it: Googlebot is borne
// out only on Google's crawler address.
if ($agent !== '') {
    $crawler = str_contains($agent, 'Googlebot') || str_contains($agent, 'GPTBot');
    $full['user_agent'] = [
        'agent' => $crawler ? (str_contains($agent, 'Googlebot') ? 'Googlebot' : 'GPTBot') : 'Unknown',
        'kind' => $crawler ? 'bot' : 'unknown',
        'verdict' => $crawler ? ($ip === '66.249.66.1' ? 'verified' : 'spoofed') : 'not_bot',
    ];
}
if ($key === '') {
    reply(200, $keyless);
}
if ($key === 'free-key') {
    reply(200, $keyless + ['cap_reached' => false]);
}
if ($key === 'quota-spent') {
    reply(200, $keyless + ['cap_reached' => true]);
}
if ($key === 'cap-reached') {
    reply(200, $keyless + ['cap_reached' => true]);
}
reply(200, $full + ['cap_reached' => false]);
