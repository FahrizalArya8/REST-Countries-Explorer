<?php
/**
 * Test Suite — Modul Peringkat Populasi & Profil Detail Negara
 * Penanggung Jawab: Rahman
 *
 * Cara menjalankan:
 *   php tests/test_detail_Rahman.php
 *   php tests/test_detail_Rahman.php --offline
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
echo "  TEST: Modul Populasi & Detail Negara (Rahman)\n";
echo "  Mode: " . ($offlineOnly ? 'Offline Only (--offline)' : 'Full (Offline + Online API)') . "\n";
echo "============================================================\n\n";

// TC-01: File Exist (modul detail negara & dependency)
$filesToCheck = [
    'detail_Rahman/index.php',
    'config/api_client.php',
    'includes/header.php',
    'includes/footer.php',
];

$missingFiles = [];
foreach ($filesToCheck as $relPath) {
    $fullPath = $rootDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relPath);
    if (!is_file($fullPath) || filesize($fullPath) === 0) {
        $missingFiles[] = $relPath;
    }
}

if (empty($missingFiles)) {
    recordResult('TC-01', 'Offline', 'File Exist (modul Populasi & Detail)', 'PASS', count($filesToCheck) . ' file ditemukan dan tidak kosong.');
} else {
    recordResult('TC-01', 'Offline', 'File Exist (modul Populasi & Detail)', 'FAIL', 'Tidak ditemukan / kosong: ' . implode(', ', $missingFiles));
}

// TC-02: Valid Syntax PHP (detail_Rahman/index.php)
$targetFile = $rootDir . DIRECTORY_SEPARATOR . 'detail_Rahman' . DIRECTORY_SEPARATOR . 'index.php';
$output     = [];
$exitCode   = 0;
exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($targetFile) . ' 2>&1', $output, $exitCode);
$joined = trim(implode(' ', $output));

if ($exitCode === 0 && strpos($joined, 'No syntax errors detected') !== false) {
    recordResult('TC-02', 'Offline', 'Valid Syntax PHP (detail_Rahman/index.php)', 'PASS', $joined);
} else {
    recordResult('TC-02', 'Offline', 'Valid Syntax PHP (detail_Rahman/index.php)', 'FAIL', $joined);
}

// TC-03: Normalisasi Profil Detail & Fallback URL (bendera & peta)
$profile = normalizeCountryRecord([
    'name'       => ['common' => 'Indonesia', 'official' => 'Republic of Indonesia'],
    'cca2'       => 'id',
    'cca3'       => 'idn',
    'region'     => 'Asia',
    'subregion'  => 'South-Eastern Asia',
    'capital'    => ['Jakarta'],
    'population' => 273523621,
    'area'       => 1904569,
    'languages'  => ['ind' => 'Indonesian'],
    'timezones'  => ['UTC+07:00', 'UTC+08:00', 'UTC+09:00'],
    'borders'    => ['TLS', 'MYS', 'PNG'],
    'tld'        => ['.id'],
]);

$requiredKeys = ['name', 'cca2', 'cca3', 'region', 'subregion', 'capital', 'population', 'area', 'flags', 'coatOfArms', 'languages', 'timezones', 'borders', 'tld', 'idd', 'maps'];
$missingKeys  = array_diff($requiredKeys, array_keys($profile));
$profErrors   = [];

if (!empty($missingKeys)) {
    $profErrors[] = 'Atribut profil hilang: ' . implode(', ', $missingKeys);
}
if (($profile['flags']['svg'] ?? '') !== 'https://flagcdn.com/id.svg') {
    $profErrors[] = 'Fallback bendera FlagCDN tidak sesuai.';
}
if (strpos($profile['maps']['googleMaps'] ?? '', 'google.com/maps') === false) {
    $profErrors[] = 'Fallback tautan Google Maps tidak sesuai.';
}

if (empty($profErrors)) {
    recordResult('TC-03', 'Offline', 'Normalisasi Profil Detail & Fallback URL', 'PASS', count($requiredKeys) . ' atribut profil lengkap dengan fallback bendera & peta.');
} else {
    recordResult('TC-03', 'Offline', 'Normalisasi Profil Detail & Fallback URL', 'FAIL', implode("\n", $profErrors));
}

// TC-04: Keamanan Output XSS (e()) & Validasi Kode Negara Kosong
$xssInput    = '<script>alert("xss")</script>';
$xssActual   = e($xssInput);
$emptyCode   = getCountryByCode('');
$secErrors   = [];

if ($xssActual !== '&lt;script&gt;alert(&quot;xss&quot;)&lt;/script&gt;') {
    $secErrors[] = 'Escaping XSS tidak sesuai: ' . $xssActual;
}
if ($emptyCode['success'] !== false) {
    $secErrors[] = 'getCountryByCode("") seharusnya mengembalikan success = false.';
}

if (empty($secErrors)) {
    recordResult('TC-04', 'Offline', 'Anti-XSS e() & Validasi Kode Kosong', 'PASS', 'Input HTML berbahaya di-escape aman dan kode kosong ditolak.');
} else {
    recordResult('TC-04', 'Offline', 'Anti-XSS e() & Validasi Kode Kosong', 'FAIL', implode("\n", $secErrors));
}

// TC-05: Online Lookup Detail Negara (IDN valid & ZZZ tidak ditemukan)
if ($offlineOnly) {
    recordResult('TC-05', 'Online', 'Lookup Profil Negara via getCountryByCode()', 'SKIP', 'Dilewati (--offline).');
} else {
    $idnRes = getCountryByCode('IDN');
    $zzzRes = getCountryByCode('ZZZ');
    $apiErr = [];

    if (!$idnRes['success'] || ($idnRes['data']['name']['common'] ?? '') !== 'Indonesia') {
        $apiErr[] = $idnRes['error'] ?? 'Profil Indonesia (IDN) tidak sesuai.';
    }
    if ($zzzRes['success']) {
        $apiErr[] = 'Kode fiktif ZZZ seharusnya mengembalikan success = false.';
    }

    if (empty($apiErr)) {
        recordResult('TC-05', 'Online', 'Lookup Profil Negara via getCountryByCode()', 'PASS', 'IDN => Indonesia (' . formatIbuKota($idnRes['data']) . '); ZZZ => ditolak dengan aman.');
    } else {
        recordResult('TC-05', 'Online', 'Lookup Profil Negara via getCountryByCode()', 'FAIL', implode("\n", $apiErr));
    }
}

$total = $results['passed'] + $results['failed'] + $results['skipped'];
echo "\n------------------------------------------------------------\n";
echo sprintf("RINGKASAN: %d Total | %d Lulus | %d Gagal | %d Dilewati\n", $total, $results['passed'], $results['failed'], $results['skipped']);
echo "------------------------------------------------------------\n";

exit($results['failed'] > 0 ? 1 : 0);
