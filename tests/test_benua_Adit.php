<?php
/**
 * Test Suite — Modul Eksplorasi & Filter Benua
 * Penanggung Jawab: Adit
 *
 * Cara menjalankan:
 *   php tests/test_benua_Adit.php
 *   php tests/test_benua_Adit.php --offline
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
echo "  TEST: Modul Filter Benua (Adit)\n";
echo "  Mode: " . ($offlineOnly ? 'Offline Only (--offline)' : 'Full (Offline + Online API)') . "\n";
echo "============================================================\n\n";

// TC-01: File Exist (modul benua & dependency)
$filesToCheck = [
    'benua_Adit/index.php',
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
    recordResult('TC-01', 'Offline', 'File Exist (modul Filter Benua)', 'PASS', count($filesToCheck) . ' file ditemukan dan tidak kosong.');
} else {
    recordResult('TC-01', 'Offline', 'File Exist (modul Filter Benua)', 'FAIL', 'Tidak ditemukan / kosong: ' . implode(', ', $missingFiles));
}

// TC-02: Valid Syntax PHP (benua_Adit/index.php)
$targetFile = $rootDir . DIRECTORY_SEPARATOR . 'benua_Adit' . DIRECTORY_SEPARATOR . 'index.php';
$output     = [];
$exitCode   = 0;
exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($targetFile) . ' 2>&1', $output, $exitCode);
$joined = trim(implode(' ', $output));

if ($exitCode === 0 && strpos($joined, 'No syntax errors detected') !== false) {
    recordResult('TC-02', 'Offline', 'Valid Syntax PHP (benua_Adit/index.php)', 'PASS', $joined);
} else {
    recordResult('TC-02', 'Offline', 'Valid Syntax PHP (benua_Adit/index.php)', 'FAIL', $joined);
}

// TC-03: Pemetaan 6 Benua ke Bahasa Indonesia
$expectedRegions = [
    'Asia'      => 'Asia',
    'Europe'    => 'Eropa',
    'Africa'    => 'Afrika',
    'Americas'  => 'Amerika',
    'Oceania'   => 'Oseania',
    'Antarctic' => 'Antarktika',
];

$mapErrors = [];
foreach ($expectedRegions as $en => $id) {
    $actual = terjemahkanBenua($en);
    if ($actual !== $id) {
        $mapErrors[] = "$en seharusnya '$id', aktual '$actual'.";
    }
}

if (empty($mapErrors)) {
    recordResult('TC-03', 'Offline', 'Fungsi terjemahkanBenua() untuk 6 benua', 'PASS', 'Seluruh 6 nama benua terpetakan sesuai Bahasa Indonesia.');
} else {
    recordResult('TC-03', 'Offline', 'Fungsi terjemahkanBenua() untuk 6 benua', 'FAIL', implode("\n", $mapErrors));
}

// TC-04: Helper Statistik & Kartu Negara (formatAngka & formatIbuKota)
$helperErrors = [];
if (formatAngka(1250000) !== '1.250.000') {
    $helperErrors[] = 'formatAngka(1250000) seharusnya "1.250.000".';
}
if (formatIbuKota(['capital' => ['Tokyo']]) !== 'Tokyo') {
    $helperErrors[] = 'formatIbuKota() gagal untuk array capital.';
}
if (formatIbuKota(['capital' => []]) !== 'Tidak tersedia') {
    $helperErrors[] = 'formatIbuKota() gagal fallback saat capital kosong.';
}

if (empty($helperErrors)) {
    recordResult('TC-04', 'Offline', 'Helper formatAngka() & formatIbuKota()', 'PASS', 'Format ribuan Indonesia dan teks ibu kota sesuai.');
} else {
    recordResult('TC-04', 'Offline', 'Helper formatAngka() & formatIbuKota()', 'FAIL', implode("\n", $helperErrors));
}

// TC-05: Online Filter Benua (getCountriesByRegion)
if ($offlineOnly) {
    recordResult('TC-05', 'Online', 'Filter Benua via getCountriesByRegion("Asia")', 'SKIP', 'Dilewati (--offline).');
} else {
    $regionResult = getCountriesByRegion('Asia');
    $apiErrors    = [];

    if (!$regionResult['success']) {
        $apiErrors[] = $regionResult['error'] ?? 'Gagal mengambil data benua Asia.';
    } elseif (empty($regionResult['data'])) {
        $apiErrors[] = 'Data benua Asia kosong.';
    } else {
        $wrongRegion = 0;
        $foundIDN    = false;
        foreach ($regionResult['data'] as $country) {
            if (strcasecmp($country['region'] ?? '', 'Asia') !== 0) {
                $wrongRegion++;
            }
            if (($country['cca3'] ?? '') === 'IDN') {
                $foundIDN = true;
            }
        }
        if ($wrongRegion > 0) {
            $apiErrors[] = "$wrongRegion negara tidak termasuk region Asia.";
        }
        if (!$foundIDN) {
            $apiErrors[] = 'Indonesia (IDN) tidak ditemukan dalam hasil filter Asia.';
        }
    }

    if (empty($apiErrors)) {
        recordResult('TC-05', 'Online', 'Filter Benua via getCountriesByRegion("Asia")', 'PASS', count($regionResult['data']) . ' negara Asia valid; IDN ditemukan.');
    } else {
        recordResult('TC-05', 'Online', 'Filter Benua via getCountriesByRegion("Asia")', 'FAIL', implode("\n", $apiErrors));
    }
}

$total = $results['passed'] + $results['failed'] + $results['skipped'];
echo "\n------------------------------------------------------------\n";
echo sprintf("RINGKASAN: %d Total | %d Lulus | %d Gagal | %d Dilewati\n", $total, $results['passed'], $results['failed'], $results['skipped']);
echo "------------------------------------------------------------\n";

exit($results['failed'] > 0 ? 1 : 0);
