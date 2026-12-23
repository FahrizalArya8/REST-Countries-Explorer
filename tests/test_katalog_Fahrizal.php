<?php
/**
 * Test Suite — Pondasi REST Client & Katalog Utama
 * Penanggung Jawab: Fahrizal (Ketua Kelompok)
 *
 * Cara menjalankan:
 *   php tests/test_katalog_Fahrizal.php
 *   php tests/test_katalog_Fahrizal.php --offline
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Skrip test ini hanya boleh dijalankan melalui CLI.\n");
}

$rootDir     = dirname(__DIR__);
$offlineOnly = in_array('--offline', $argv ?? [], true);

require_once $rootDir . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'api_client.php';

$results = ['passed' => 0, 'failed' => 0, 'skipped' => 0];

function recordResult(string $id, string $category, string $title, string $status, string $detail = ''): void
{
    global $results;
    if ($status === 'PASS') {
        $results['passed']++;
    } elseif ($status === 'FAIL') {
        $results['failed']++;
    } else {
        $results['skipped']++;
    }

    echo sprintf("[%s] %s (%s) - %s\n", str_pad($status, 4, ' ', STR_PAD_BOTH), $id, $category, $title);
    if ($detail !== '') {
        foreach (explode("\n", $detail) as $line) {
            echo "       " . $line . "\n";
        }
    }
}

echo "============================================================\n";
echo "  TEST: Pondasi REST Client & Katalog (Fahrizal - Ketua Kelompok)\n";
echo "  Mode: " . ($offlineOnly ? 'Offline Only (--offline)' : 'Full (Offline + Online API)') . "\n";
echo "============================================================\n\n";

// TC-01: File Exist (file pondasi & katalog utama)
$filesToCheck = [
    'index.php',
    'config/api_client.php',
    'includes/header.php',
    'includes/footer.php',
    'assets/style.css',
    'README.md',
];

$missingFiles = [];
foreach ($filesToCheck as $relPath) {
    $fullPath = $rootDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relPath);
    if (!is_file($fullPath) || filesize($fullPath) === 0) {
        $missingFiles[] = $relPath;
    }
}

if (empty($missingFiles)) {
    recordResult('TC-01', 'Offline', 'File Exist (pondasi & katalog utama)', 'PASS', count($filesToCheck) . ' file ditemukan dan tidak kosong.');
} else {
    recordResult('TC-01', 'Offline', 'File Exist (pondasi & katalog utama)', 'FAIL', 'Tidak ditemukan / kosong: ' . implode(', ', $missingFiles));
}

// TC-02: Valid Syntax PHP (php -l)
$phpFiles = array_values(array_filter($filesToCheck, static function (string $p): bool {
    return substr($p, -4) === '.php';
}));
$syntaxErrors = [];
$phpBinary    = escapeshellarg(PHP_BINARY);

foreach ($phpFiles as $relPath) {
    $fullPath = $rootDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relPath);
    if (!is_file($fullPath)) {
        $syntaxErrors[] = $relPath . ' (file tidak ditemukan)';
        continue;
    }
    $output   = [];
    $exitCode = 0;
    exec($phpBinary . ' -l ' . escapeshellarg($fullPath) . ' 2>&1', $output, $exitCode);
    $joined = trim(implode(' ', $output));
    if ($exitCode !== 0 || strpos($joined, 'No syntax errors detected') === false) {
        $syntaxErrors[] = $relPath . ' => ' . $joined;
    }
}

if (empty($syntaxErrors)) {
    recordResult('TC-02', 'Offline', 'Valid Syntax PHP (php -l)', 'PASS', count($phpFiles) . ' file PHP lolos pemeriksaan sintaks.');
} else {
    recordResult('TC-02', 'Offline', 'Valid Syntax PHP (php -l)', 'FAIL', implode("\n", $syntaxErrors));
}

// TC-03: Konfigurasi Sumber API & Ekstensi Wajib (Pengganti API Key)
// REST Countries v3.1 bersifat publik tanpa API Key.
$configErrors = [];
if (!extension_loaded('curl')) {
    $configErrors[] = 'Ekstensi PHP curl belum aktif.';
}
if (!extension_loaded('json')) {
    $configErrors[] = 'Ekstensi PHP json belum aktif.';
}
if (!defined('REST_COUNTRIES_SOURCES') || !is_array(REST_COUNTRIES_SOURCES) || empty(REST_COUNTRIES_SOURCES)) {
    $configErrors[] = 'REST_COUNTRIES_SOURCES kosong atau tidak terdefinisi.';
} else {
    foreach (REST_COUNTRIES_SOURCES as $idx => $url) {
        $valid = is_string($url)
            && trim($url) !== ''
            && filter_var($url, FILTER_VALIDATE_URL) !== false
            && parse_url($url, PHP_URL_SCHEME) === 'https';
        if (!$valid) {
            $configErrors[] = 'URL sumber API #' . $idx . ' tidak valid: ' . (string) $url;
        }
    }
}

if (empty($configErrors)) {
    recordResult('TC-03', 'Offline', 'Sumber API HTTPS Valid & Ekstensi Aktif (tanpa API Key)', 'PASS', count(REST_COUNTRIES_SOURCES) . ' endpoint HTTPS valid; curl & json aktif.');
} else {
    recordResult('TC-03', 'Offline', 'Sumber API HTTPS Valid & Ekstensi Aktif (tanpa API Key)', 'FAIL', implode("\n", $configErrors));
}

// TC-04 & TC-05: Online API (HTTP 200 & Valid JSON Response)
if ($offlineOnly) {
    recordResult('TC-04', 'Online', 'HTTP Response Code harus 200', 'SKIP', 'Dilewati (--offline).');
    recordResult('TC-05', 'Online', 'Valid JSON Response & Skema Dasar Negara', 'SKIP', 'Dilewati (--offline).');
} else {
    $fetchedResult = null;
    $fetchedUrl    = '';
    $reports       = [];

    foreach (REST_COUNTRIES_SOURCES as $url) {
        $res       = restClientGetUrl($url);
        $reports[] = sprintf('%s => HTTP %d (%s)', $url, $res['http_code'], $res['success'] ? 'OK' : ($res['error'] ?? 'Error'));
        if ($res['http_code'] === 200 && $res['success'] && $fetchedResult === null) {
            $fetchedResult = $res;
            $fetchedUrl    = $url;
        }
    }

    if ($fetchedResult !== null) {
        recordResult('TC-04', 'Online', 'HTTP Response Code harus 200', 'PASS', implode("\n", $reports));
    } else {
        recordResult('TC-04', 'Online', 'HTTP Response Code harus 200', 'FAIL', implode("\n", $reports));
    }

    if ($fetchedResult === null) {
        recordResult('TC-05', 'Online', 'Valid JSON Response & Skema Dasar Negara', 'FAIL', 'Tidak ada endpoint yang mengembalikan HTTP 200.');
    } else {
        $validRows = array_values(array_filter($fetchedResult['data'], static function ($row): bool {
            return is_array($row) && (isset($row['name']) || isset($row['cca3']) || isset($row['alpha3Code']));
        }));

        $jsonErrors = [];
        if (count($validRows) < 190) {
            $jsonErrors[] = 'Jumlah negara valid terlalu sedikit: ' . count($validRows);
        }

        $sample       = !empty($validRows) ? normalizeCountryRecord($validRows[0]) : [];
        $requiredKeys = ['name', 'cca2', 'cca3', 'region', 'capital', 'population', 'area', 'flags', 'currencies', 'maps'];
        $missingKeys  = array_diff($requiredKeys, array_keys($sample));
        if (!empty($missingKeys)) {
            $jsonErrors[] = 'Atribut hilang setelah normalisasi: ' . implode(', ', $missingKeys);
        }

        if (empty($jsonErrors)) {
            recordResult('TC-05', 'Online', 'Valid JSON Response & Skema Dasar Negara', 'PASS', sprintf('Sumber: %s | %d negara valid.', $fetchedUrl, count($validRows)));
        } else {
            recordResult('TC-05', 'Online', 'Valid JSON Response & Skema Dasar Negara', 'FAIL', implode("\n", $jsonErrors));
        }
    }
}

$total = $results['passed'] + $results['failed'] + $results['skipped'];
echo "\n------------------------------------------------------------\n";
echo sprintf("RINGKASAN: %d Total | %d Lulus | %d Gagal | %d Dilewati\n", $total, $results['passed'], $results['failed'], $results['skipped']);
echo "------------------------------------------------------------\n";

exit($results['failed'] > 0 ? 1 : 0);
