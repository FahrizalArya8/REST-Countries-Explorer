<?php
/**
 * Test Suite — Modul Direktori Mata Uang Dunia
 * Penanggung Jawab: Annanta
 *
 * Cara menjalankan:
 *   php tests/test_mata_uang_Annanta.php
 *   php tests/test_mata_uang_Annanta.php --offline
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
echo "  TEST: Modul Direktori Mata Uang (Annanta)\n";
echo "  Mode: " . ($offlineOnly ? 'Offline Only (--offline)' : 'Full (Offline + Online API)') . "\n";
echo "============================================================\n\n";

// TC-01: File Exist (modul mata uang & dependency)
$filesToCheck = [
    'mata-uang_Annanta/index.php',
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
    recordResult('TC-01', 'Offline', 'File Exist (modul Mata Uang)', 'PASS', count($filesToCheck) . ' file ditemukan dan tidak kosong.');
} else {
    recordResult('TC-01', 'Offline', 'File Exist (modul Mata Uang)', 'FAIL', 'Tidak ditemukan / kosong: ' . implode(', ', $missingFiles));
}

// TC-02: Valid Syntax PHP (mata-uang_Annanta/index.php)
$targetFile = $rootDir . DIRECTORY_SEPARATOR . 'mata-uang_Annanta' . DIRECTORY_SEPARATOR . 'index.php';
$output     = [];
$exitCode   = 0;
exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($targetFile) . ' 2>&1', $output, $exitCode);
$joined = trim(implode(' ', $output));

if ($exitCode === 0 && strpos($joined, 'No syntax errors detected') !== false) {
    recordResult('TC-02', 'Offline', 'Valid Syntax PHP (mata-uang_Annanta/index.php)', 'PASS', $joined);
} else {
    recordResult('TC-02', 'Offline', 'Valid Syntax PHP (mata-uang_Annanta/index.php)', 'FAIL', $joined);
}

// TC-03: Normalisasi Mata Uang (skema REST Countries v3.1 & mirror ApiCountries)
$normV31 = normalizeCountryRecord([
    'name'       => ['common' => 'Indonesia'],
    'cca3'       => 'IDN',
    'currencies' => ['idr' => ['name' => 'Indonesian rupiah', 'symbol' => 'Rp']],
]);
$normMirror = normalizeCountryRecord([
    'name'       => 'Indonesia',
    'alpha3Code' => 'IDN',
    'currencies' => [['code' => 'IDR', 'name' => 'Indonesian rupiah', 'symbol' => 'Rp']],
]);

$normErrors = [];
if (!isset($normV31['currencies']['IDR']) || ($normV31['currencies']['IDR']['symbol'] ?? '') !== 'Rp') {
    $normErrors[] = 'Normalisasi skema v3.1 untuk mata uang IDR gagal.';
}
if (!isset($normMirror['currencies']['IDR']) || ($normMirror['currencies']['IDR']['name'] ?? '') !== 'Indonesian rupiah') {
    $normErrors[] = 'Normalisasi skema mirror ApiCountries untuk mata uang IDR gagal.';
}

if (empty($normErrors)) {
    recordResult('TC-03', 'Offline', 'Normalisasi Mata Uang (2 skema JSON API)', 'PASS', 'Skema v3.1 dan mirror ApiCountries berhasil diseragamkan ke key ISO 4217.');
} else {
    recordResult('TC-03', 'Offline', 'Normalisasi Mata Uang (2 skema JSON API)', 'FAIL', implode("\n", $normErrors));
}

// TC-04: Helper formatMataUangRingkas()
$summaryOk    = formatMataUangRingkas($normV31);
$summaryEmpty = formatMataUangRingkas(['currencies' => []]);
$fmtErrors    = [];

if ($summaryOk !== 'IDR · Indonesian rupiah (Rp)') {
    $fmtErrors[] = "Output tidak sesuai: '$summaryOk'.";
}
if ($summaryEmpty !== 'Tidak tersedia') {
    $fmtErrors[] = "Fallback kosong tidak sesuai: '$summaryEmpty'.";
}

if (empty($fmtErrors)) {
    recordResult('TC-04', 'Offline', 'Fungsi formatMataUangRingkas()', 'PASS', 'Ringkasan mata uang dan fallback kosong sesuai harapan.');
} else {
    recordResult('TC-04', 'Offline', 'Fungsi formatMataUangRingkas()', 'FAIL', implode("\n", $fmtErrors));
}

// TC-05: Online Filter Mata Uang (IDR valid & ZZZ tidak ditemukan)
if ($offlineOnly) {
    recordResult('TC-05', 'Online', 'Filter Mata Uang via getCountriesByCurrency()', 'SKIP', 'Dilewati (--offline).');
} else {
    $idrRes = getCountriesByCurrency('IDR');
    $zzzRes = getCountriesByCurrency('ZZZ');
    $apiErr = [];

    if (!$idrRes['success'] || empty($idrRes['data'])) {
        $apiErr[] = $idrRes['error'] ?? 'Gagal mencari negara pengguna IDR.';
    } else {
        $foundIDN = false;
        foreach ($idrRes['data'] as $c) {
            if (($c['cca3'] ?? '') === 'IDN') {
                $foundIDN = true;
                break;
            }
        }
        if (!$foundIDN) {
            $apiErr[] = 'Indonesia (IDN) tidak ditemukan untuk mata uang IDR.';
        }
    }

    if ($zzzRes['success']) {
        $apiErr[] = 'Kode mata uang fiktif ZZZ seharusnya mengembalikan success = false.';
    }

    if (empty($apiErr)) {
        recordResult('TC-05', 'Online', 'Filter Mata Uang via getCountriesByCurrency()', 'PASS', sprintf('IDR => %d negara (IDN ditemukan); ZZZ => ditolak dengan aman.', count($idrRes['data'])));
    } else {
        recordResult('TC-05', 'Online', 'Filter Mata Uang via getCountriesByCurrency()', 'FAIL', implode("\n", $apiErr));
    }
}

$total = $results['passed'] + $results['failed'] + $results['skipped'];
echo "\n------------------------------------------------------------\n";
echo sprintf("RINGKASAN: %d Total | %d Lulus | %d Gagal | %d Dilewati\n", $total, $results['passed'], $results['failed'], $results['skipped']);
echo "------------------------------------------------------------\n";

exit($results['failed'] > 0 ? 1 : 0);
