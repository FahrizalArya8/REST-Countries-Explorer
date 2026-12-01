<?php
/**
 * Konfigurasi & Helper PHP cURL REST Client
 * Sumber Data: REST Countries v3.1 Public Dataset / Mirror API (Tanpa Database)
 */

if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
    $currentSavePath = session_save_path();
    if ($currentSavePath !== '' && !is_writable($currentSavePath)) {
        session_save_path(sys_get_temp_dir());
    }
    @session_start();
}

/**
 * Daftar endpoint publik REST Countries v3.1 (tanpa API Key) dengan failover otomatis:
 * 1. Repositori resmi REST Countries v3.1 (GitLab Open-Source Dataset)
 * 2. Mirror publik ApiCountries REST API
 */
define('REST_COUNTRIES_SOURCES', [
    'https://gitlab.com/restcountries/restcountries/-/raw/master/src/main/resources/countriesV3.1.json',
    'https://www.apicountries.com/countries',
]);

define('CACHE_TTL_SECONDS', 1800); // Simpan cache selama 30 menit
define('TEMP_CACHE_FILE', rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'atlas_negara_v31_cache.json');

/**
 * Menangani permintaan penyegaran cache manual melalui parameter ?refresh=1
 */
if (isset($_GET['refresh']) && $_GET['refresh'] === '1') {
    unset($_SESSION['atlas_cache']);
    if (is_file(TEMP_CACHE_FILE)) {
        @unlink(TEMP_CACHE_FILE);
    }
}

/**
 * Fungsi inti HTTP GET menggunakan PHP cURL ke URL target
 *
 * @param string $url URL penuh endpoint API
 * @return array ['success' => bool, 'data' => array, 'error' => ?string, 'http_code' => int]
 */
function restClientGetUrl(string $url): array
{
    $ch = curl_init();
    curl_setopt_array($ch, [
        CURLOPT_URL            => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS      => 4,
        CURLOPT_CONNECTTIMEOUT => 12,
        CURLOPT_TIMEOUT        => 25,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_ENCODING       => '', // Aktifkan kompresi gzip/deflate otomatis agar cepat
        CURLOPT_HTTPHEADER     => [
            'Accept: application/json',
            'User-Agent: AtlasNegara-RESTClient/1.0 (PHP/' . PHP_VERSION . ')',
        ],
    ]);

    $responseBody = curl_exec($ch);
    $errno        = curl_errno($ch);
    $errorMsg     = curl_error($ch);
    $httpCode     = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);

    // Fallback khusus untuk server lokal (XAMPP/Laragon Windows) yang belum mengatur cacert.pem
    if ($responseBody === false && in_array($errno, [60, 77, 35], true)) {
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);
        $responseBody = curl_exec($ch);
        $errno        = curl_errno($ch);
        $errorMsg     = curl_error($ch);
        $httpCode     = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    }

    curl_close($ch);

    if ($responseBody === false || $errno !== 0) {
        return [
            'success'   => false,
            'data'      => [],
            'error'     => 'Gagal terhubung ke server API: ' . ($errorMsg ?: 'Koneksi terputus.'),
            'http_code' => $httpCode,
        ];
    }

    if ($httpCode < 200 || $httpCode >= 300) {
        return [
            'success'   => false,
            'data'      => [],
            'error'     => 'Server API mengembalikan status HTTP ' . $httpCode . '.',
            'http_code' => $httpCode,
        ];
    }

    $decoded = json_decode($responseBody, true);
    if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded)) {
        return [
            'success'   => false,
            'data'      => [],
            'error'     => 'Format respons JSON dari API tidak valid.',
            'http_code' => $httpCode,
        ];
    }

    // Tolak respons objek error (misal {"success": false, "errors": [...]}) meskipun berstatus HTTP 200
    if (
        (isset($decoded['success']) && $decoded['success'] === false) ||
        isset($decoded['errors']) ||
        (isset($decoded['status']) && is_numeric($decoded['status']) && (int) $decoded['status'] >= 400)
    ) {
        $apiErrMsg = $decoded['errors'][0]['message'] ?? ($decoded['message'] ?? 'Endpoint API menolak permintaan.');
        return [
            'success'   => false,
            'data'      => [],
            'error'     => $apiErrMsg,
            'http_code' => $httpCode,
        ];
    }

    return [
        'success'   => true,
        'data'      => $decoded,
        'error'     => null,
        'http_code' => $httpCode,
    ];
}

/**
 * Menyeragamkan struktur satu data negara ke standar skema REST Countries v3.1
 * sekaligus memangkas atribut terjemahan berlebih agar hemat memori session
 */
function normalizeCountryRecord(array $raw): array
{
    $cca2 = strtoupper(trim((string) ($raw['cca2'] ?? ($raw['alpha2Code'] ?? ''))));
    $cca3 = strtoupper(trim((string) ($raw['cca3'] ?? ($raw['alpha3Code'] ?? ($raw['cioc'] ?? '')))));

    // Normalisasi nama negara
    if (isset($raw['name']) && is_array($raw['name'])) {
        $nameObj = [
            'common'     => (string) ($raw['name']['common'] ?? ($cca3 ?: 'Tanpa Nama')),
            'official'   => (string) ($raw['name']['official'] ?? ($raw['name']['common'] ?? '')),
            'nativeName' => is_array($raw['name']['nativeName'] ?? null) ? $raw['name']['nativeName'] : [],
        ];
    } else {
        $commonStr = is_string($raw['name'] ?? null) ? $raw['name'] : ($cca3 ?: 'Tanpa Nama');
        $nameObj   = [
            'common'     => $commonStr,
            'official'   => (string) ($raw['officialName'] ?? $commonStr),
            'nativeName' => !empty($raw['nativeName']) && is_string($raw['nativeName'])
                ? ['nat' => ['official' => $raw['nativeName'], 'common' => $raw['nativeName']]]
                : [],
        ];
    }

    // Normalisasi bendera (FlagCDN berbasis kode ISO alpha-2 jika belum tersedia)
    $lowerCca2 = strtolower($cca2);
    $flags     = [
        'svg' => '',
        'png' => '',
        'alt' => 'Bendera ' . $nameObj['common'],
    ];

    if (isset($raw['flags']) && is_array($raw['flags'])) {
        $flags['svg'] = (string) ($raw['flags']['svg'] ?? ($raw['flags'][0] ?? ''));
        $flags['png'] = (string) ($raw['flags']['png'] ?? ($raw['flags'][1] ?? ''));
        if (!empty($raw['flags']['alt'])) {
            $flags['alt'] = (string) $raw['flags']['alt'];
        }
    }
    if ($flags['svg'] === '' && $lowerCca2 !== '') {
        $flags['svg'] = 'https://flagcdn.com/' . $lowerCca2 . '.svg';
    }
    if ($flags['png'] === '' && $lowerCca2 !== '') {
        $flags['png'] = 'https://flagcdn.com/w320/' . $lowerCca2 . '.png';
    }

    // Normalisasi lambang negara (Coat of Arms)
    $coatOfArms = ['svg' => '', 'png' => ''];
    if (isset($raw['coatOfArms']) && is_array($raw['coatOfArms'])) {
        $coatOfArms['svg'] = (string) ($raw['coatOfArms']['svg'] ?? '');
        $coatOfArms['png'] = (string) ($raw['coatOfArms']['png'] ?? '');
    } elseif (!array_key_exists('coatOfArms', $raw) && $lowerCca2 !== '') {
        $coatOfArms['svg'] = 'https://mainfacts.com/media/images/coats_of_arms/' . $lowerCca2 . '.svg';
    }

    // Normalisasi ibu kota menjadi array string
    $capitals = [];
    if (!empty($raw['capital'])) {
        if (is_array($raw['capital'])) {
            $capitals = array_values(array_filter(array_map('strval', $raw['capital'])));
        } elseif (is_string($raw['capital'])) {
            $capitals = [$raw['capital']];
        }
    }

    // Normalisasi mata uang menjadi associative array ['IDR' => ['name' => ..., 'symbol' => ...]]
    $currencies = [];
    if (!empty($raw['currencies']) && is_array($raw['currencies'])) {
        foreach ($raw['currencies'] as $k => $v) {
            if (!is_array($v)) {
                continue;
            }
            if (is_int($k)) {
                $cCode = strtoupper(trim((string) ($v['code'] ?? '')));
                if ($cCode !== '') {
                    $currencies[$cCode] = [
                        'name'   => (string) ($v['name'] ?? $cCode),
                        'symbol' => (string) ($v['symbol'] ?? $cCode),
                    ];
                }
            } else {
                $cCode = strtoupper(trim((string) $k));
                if ($cCode !== '') {
                    $currencies[$cCode] = [
                        'name'   => (string) ($v['name'] ?? $cCode),
                        'symbol' => (string) ($v['symbol'] ?? $cCode),
                    ];
                }
            }
        }
    }

    // Normalisasi bahasa resmi
    $languages = [];
    if (!empty($raw['languages']) && is_array($raw['languages'])) {
        foreach ($raw['languages'] as $k => $v) {
            if (is_string($v)) {
                $languages[(string) $k] = $v;
            } elseif (is_array($v) && !empty($v['name'])) {
                $langKey             = (string) ($v['iso639_2'] ?? ($v['iso639_1'] ?? $k));
                $languages[$langKey] = (string) $v['name'];
            }
        }
    }

    // Normalisasi domain internet (TLD)
    $tld = [];
    if (!empty($raw['tld']) && is_array($raw['tld'])) {
        $tld = array_values(array_map('strval', $raw['tld']));
    } elseif (!empty($raw['topLevelDomain']) && is_array($raw['topLevelDomain'])) {
        $tld = array_values(array_map('strval', $raw['topLevelDomain']));
    }

    // Normalisasi kode telepon internasional
    $idd = ['root' => '', 'suffixes' => []];
    if (!empty($raw['idd']) && is_array($raw['idd'])) {
        $idd['root']     = (string) ($raw['idd']['root'] ?? '');
        $idd['suffixes'] = is_array($raw['idd']['suffixes'] ?? null) ? $raw['idd']['suffixes'] : [];
    } elseif (!empty($raw['callingCodes']) && is_array($raw['callingCodes'])) {
        $firstCall   = (string) ($raw['callingCodes'][0] ?? '');
        $idd['root'] = $firstCall !== '' ? '+' . ltrim($firstCall, '+') : '';
    }

    // Normalisasi tautan peta
    $maps = [
        'googleMaps'     => (string) ($raw['maps']['googleMaps'] ?? ''),
        'openStreetMaps' => (string) ($raw['maps']['openStreetMaps'] ?? ''),
    ];
    if ($maps['googleMaps'] === '') {
        $maps['googleMaps'] = 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode($nameObj['common']);
    }

    return [
        'name'        => $nameObj,
        'cca2'        => $cca2,
        'cca3'        => $cca3,
        'independent' => (bool) ($raw['independent'] ?? true),
        'region'      => (string) ($raw['region'] ?? 'Other'),
        'subregion'   => (string) ($raw['subregion'] ?? ''),
        'capital'     => $capitals,
        'population'  => (int) ($raw['population'] ?? 0),
        'area'        => (float) ($raw['area'] ?? 0),
        'flags'       => $flags,
        'coatOfArms'  => $coatOfArms,
        'currencies'  => $currencies,
        'languages'   => $languages,
        'timezones'   => is_array($raw['timezones'] ?? null) ? array_values($raw['timezones']) : [],
        'borders'     => is_array($raw['borders'] ?? null) ? array_values($raw['borders']) : [],
        'tld'         => $tld,
        'idd'         => $idd,
        'maps'        => $maps,
    ];
}

/**
 * Membaca data dari session cache atau file sementara jika masih berlaku
 */
function getSessionCache(string $key): ?array
{
    if (isset($_SESSION['atlas_cache'][$key])) {
        $entry = $_SESSION['atlas_cache'][$key];
        if ((time() - ($entry['timestamp'] ?? 0)) <= CACHE_TTL_SECONDS && is_array($entry['payload'] ?? null)) {
            return $entry['payload'];
        }
        unset($_SESSION['atlas_cache'][$key]);
    }

    if ($key === 'all_countries' && is_file(TEMP_CACHE_FILE)) {
        $mtime = @filemtime(TEMP_CACHE_FILE);
        if ($mtime !== false && (time() - $mtime) <= CACHE_TTL_SECONDS) {
            $rawJson = @file_get_contents(TEMP_CACHE_FILE);
            if ($rawJson !== false) {
                $parsed = json_decode($rawJson, true);
                if (is_array($parsed) && !empty($parsed)) {
                    $_SESSION['atlas_cache'][$key] = [
                        'timestamp' => $mtime,
                        'payload'   => $parsed,
                    ];
                    return $parsed;
                }
            }
        }
    }

    return null;
}

/**
 * Menyimpan hasil respons API ke session sementara
 */
function setSessionCache(string $key, array $payload): void
{
    if (!isset($_SESSION['atlas_cache']) || !is_array($_SESSION['atlas_cache'])) {
        $_SESSION['atlas_cache'] = [];
    }

    $_SESSION['atlas_cache'][$key] = [
        'timestamp' => time(),
        'payload'   => $payload,
    ];

    if ($key === 'all_countries') {
        @file_put_contents(TEMP_CACHE_FILE, json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }
}

/**
 * Mengambil seluruh daftar negara melalui PHP cURL dengan failover otomatis antar sumber publik
 */
function getAllCountries(): array
{
    $cacheKey = 'all_countries';
    $cached   = getSessionCache($cacheKey);
    if ($cached !== null) {
        return [
            'success' => true,
            'data'    => $cached,
            'error'   => null,
            'cached'  => true,
        ];
    }

    $lastError = 'Tidak dapat menghubungi endpoint publik REST Countries.';

    foreach (REST_COUNTRIES_SOURCES as $sourceUrl) {
        $result = restClientGetUrl($sourceUrl);
        if (!$result['success']) {
            $lastError = $result['error'] ?? $lastError;
            continue;
        }

        // Pastikan elemen yang diolah benar-benar berupa daftar array objek negara
        $validRows = array_values(array_filter($result['data'], function ($row): bool {
            return is_array($row) && (isset($row['name']) || isset($row['cca3']) || isset($row['alpha3Code']));
        }));

        if (empty($validRows)) {
            $lastError = 'Respons endpoint tidak berisi daftar negara yang valid.';
            continue;
        }

        $countries = array_map('normalizeCountryRecord', $validRows);

        usort($countries, function (array $a, array $b): int {
            return strcasecmp($a['name']['common'] ?? '', $b['name']['common'] ?? '');
        });

        setSessionCache($cacheKey, $countries);

        return [
            'success' => true,
            'data'    => $countries,
            'error'   => null,
            'cached'  => false,
        ];
    }

    return [
        'success' => false,
        'data'    => [],
        'error'   => $lastError,
        'cached'  => false,
    ];
}

/**
 * Mengambil daftar negara berdasarkan benua (region)
 */
function getCountriesByRegion(string $region): array
{
    $cleanRegion = trim($region);
    $allResult   = getAllCountries();
    if (!$allResult['success']) {
        return $allResult;
    }

    $filtered = array_values(array_filter($allResult['data'], function (array $country) use ($cleanRegion): bool {
        return strcasecmp($country['region'] ?? '', $cleanRegion) === 0;
    }));

    return [
        'success' => true,
        'data'    => $filtered,
        'error'   => null,
        'cached'  => $allResult['cached'] ?? false,
    ];
}

/**
 * Mengambil daftar negara berdasarkan kode mata uang ISO 4217
 */
function getCountriesByCurrency(string $currencyCode): array
{
    $cleanCode = strtoupper(trim($currencyCode));
    $allResult = getAllCountries();
    if (!$allResult['success']) {
        return $allResult;
    }

    $filtered = array_values(array_filter($allResult['data'], function (array $country) use ($cleanCode): bool {
        if (empty($country['currencies']) || !is_array($country['currencies'])) {
            return false;
        }
        foreach (array_keys($country['currencies']) as $code) {
            if (strcasecmp((string) $code, $cleanCode) === 0) {
                return true;
            }
        }
        return false;
    }));

    if (empty($filtered)) {
        return [
            'success' => false,
            'data'    => [],
            'error'   => 'Tidak ditemukan negara pengguna mata uang dengan kode ' . $cleanCode . '.',
        ];
    }

    return [
        'success' => true,
        'data'    => $filtered,
        'error'   => null,
        'cached'  => $allResult['cached'] ?? false,
    ];
}

/**
 * Mengambil detail lengkap satu negara berdasarkan kode ISO (alpha-2 / alpha-3)
 */
function getCountryByCode(string $code): array
{
    $cleanCode = strtoupper(preg_replace('/[^a-zA-Z0-9]/', '', $code));
    if ($cleanCode === '') {
        return [
            'success' => false,
            'data'    => [],
            'error'   => 'Kode negara tidak valid.',
        ];
    }

    $allResult = getAllCountries();
    if (!$allResult['success']) {
        return $allResult;
    }

    foreach ($allResult['data'] as $country) {
        if (
            strcasecmp($country['cca3'] ?? '', $cleanCode) === 0 ||
            strcasecmp($country['cca2'] ?? '', $cleanCode) === 0
        ) {
            return [
                'success' => true,
                'data'    => $country,
                'error'   => null,
                'cached'  => $allResult['cached'] ?? false,
            ];
        }
    }

    return [
        'success' => false,
        'data'    => [],
        'error'   => 'Negara dengan kode ISO "' . $cleanCode . '" tidak ditemukan.',
    ];
}

/**
 * Sanitasi string HTML untuk keamanan output
 */
function e(?string $text): string
{
    return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
}

/**
 * Format angka ribuan bergaya Indonesia
 */
function formatAngka($number): string
{
    return number_format((float) $number, 0, ',', '.');
}

/**
 * Terjemahan nama region ke Bahasa Indonesia
 */
function terjemahkanBenua(string $region): string
{
    $map = [
        'Asia'      => 'Asia',
        'Europe'    => 'Eropa',
        'Africa'    => 'Afrika',
        'Americas'  => 'Amerika',
        'Oceania'   => 'Oseania',
        'Antarctic' => 'Antarktika',
    ];

    return $map[$region] ?? ($region !== '' ? $region : 'Wilayah Lain');
}

/**
 * Mengambil teks ibu kota negara
 */
function formatIbuKota(array $country): string
{
    if (!empty($country['capital']) && is_array($country['capital'])) {
        return implode(', ', $country['capital']);
    }
    return 'Tidak tersedia';
}

/**
 * Mengambil ringkasan mata uang negara
 */
function formatMataUangRingkas(array $country): string
{
    if (empty($country['currencies']) || !is_array($country['currencies'])) {
        return 'Tidak tersedia';
    }

    $items = [];
    foreach ($country['currencies'] as $code => $info) {
        $name   = $info['name'] ?? $code;
        $symbol = !empty($info['symbol']) ? ' (' . $info['symbol'] . ')' : '';
        $items[] = $code . ' · ' . $name . $symbol;
    }

    return implode(', ', $items);
}

/**
 * Kumpulan SVG Icon bergaris bersih (stroke outline) tanpa ketergantungan eksternal
 */
function svgIcon(string $name, int $size = 18, string $class = ''): string
{
    $cls  = $class !== '' ? ' class="' . e($class) . '"' : '';
    $attr = 'width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"' . $cls;

    $paths = [
        'globe' => '<circle cx="12" cy="12" r="10"></circle><line x1="2" y1="12" x2="22" y2="12"></line><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"></path>',
        'flag' => '<path d="M4 15s1-1 4-1 5 2 8 2 4-1 4-1V3s-1 1-4 1-5-2-8-2-4 1-4 1z"></path><line x1="4" y1="22" x2="4" y2="15"></line>',
        'compass' => '<circle cx="12" cy="12" r="10"></circle><polygon points="16.24 7.76 14.12 14.12 7.76 16.24 9.88 9.88 16.24 7.76"></polygon>',
        'banknote' => '<rect x="2" y="6" width="20" height="12" rx="2"></rect><circle cx="12" cy="12" r="2.5"></circle><path d="M6 12h.01M18 12h.01"></path>',
        'users' => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"></path><circle cx="9" cy="7" r="4"></circle><path d="M22 21v-2a4 4 0 0 0-3-3.87"></path><path d="M16 3.13a4 4 0 0 1 0 7.75"></path>',
        'map-pin' => '<path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"></path><circle cx="12" cy="10" r="3"></circle>',
        'search' => '<circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line>',
        'sliders' => '<line x1="4" y1="21" x2="4" y2="14"></line><line x1="4" y1="10" x2="4" y2="3"></line><line x1="12" y1="21" x2="12" y2="12"></line><line x1="12" y1="8" x2="12" y2="3"></line><line x1="20" y1="21" x2="20" y2="16"></line><line x1="20" y1="12" x2="20" y2="3"></line><line x1="1" y1="14" x2="7" y2="14"></line><line x1="9" y1="8" x2="15" y2="8"></line><line x1="17" y1="16" x2="23" y2="16"></line>',
        'layers' => '<polygon points="12 2 2 7 12 12 22 7 12 2"></polygon><polyline points="2 17 12 22 22 17"></polyline><polyline points="2 12 12 17 22 12"></polyline>',
        'arrow-right' => '<line x1="5" y1="12" x2="19" y2="12"></line><polyline points="12 5 19 12 12 19"></polyline>',
        'arrow-left' => '<line x1="19" y1="12" x2="5" y2="12"></line><polyline points="12 19 5 12 12 5"></polyline>',
        'arrow-up-right' => '<line x1="7" y1="17" x2="17" y2="7"></line><polyline points="7 7 17 7 17 17"></polyline>',
        'refresh' => '<polyline points="23 4 23 10 17 10"></polyline><polyline points="1 20 1 14 7 14"></polyline><path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0 0 20.49 15"></path>',
        'clock' => '<circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline>',
        'languages' => '<path d="m5 8 6 6"></path><path d="m4 14 6-6 2-3"></path><path d="M2 5h12"></path><path d="M7 2h1"></path><path d="m22 22-5-10-5 10"></path><path d="M14 18h6"></path>',
        'shield' => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path>',
        'navigation' => '<polygon points="3 11 22 2 13 21 11 13 3 11"></polygon>',
        'alert-circle' => '<circle cx="12" cy="12" r="10"></circle><line x1="12" y1="8" x2="12" y2="12"></line><line x1="12" y1="16" x2="12.01" y2="16"></line>',
        'x' => '<line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line>',
        'bar-chart' => '<line x1="18" y1="20" x2="18" y2="10"></line><line x1="12" y1="20" x2="12" y2="4"></line><line x1="6" y1="20" x2="6" y2="14"></line>',
        'menu' => '<line x1="3" y1="12" x2="21" y2="12"></line><line x1="3" y1="6" x2="21" y2="6"></line><line x1="3" y1="18" x2="21" y2="18"></line>',
    ];

    $inner = $paths[$name] ?? $paths['globe'];
    return '<svg ' . $attr . '>' . $inner . '</svg>';
}

/**
 * Polyfill ringan jika ekstensi mbstring belum aktif pada instalasi PHP lokal anggota
 */
if (!function_exists('mb_strtolower')) {
    function mb_strtolower(string $str, ?string $encoding = null): string
    {
        return strtolower($str);
    }
}
if (!function_exists('mb_strpos')) {
    function mb_strpos(string $haystack, string $needle, int $offset = 0, ?string $encoding = null)
    {
        return strpos($haystack, $needle, $offset);
    }
}
if (!function_exists('mb_substr')) {
    function mb_substr(string $str, int $start, ?int $length = null, ?string $encoding = null): string
    {
        return $length === null ? substr($str, $start) : substr($str, $start, $length);
    }
}
