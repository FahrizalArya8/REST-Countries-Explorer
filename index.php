<?php
/**
 * Laman Utama: Katalog Bendera & Pencarian Negara / Ibu Kota
 * Kontribusi Fitur: Anggota 1 (Pondasi REST Client & Katalog Utama)
 */

require_once __DIR__ . '/config/api_client.php';

$pageTitle  = 'Katalog Negara & Bendera — Atlas Negara Dunia';
$activeMenu = 'katalog';
$basePath   = '';

$apiResult    = getAllCountries();
$allCountries = $apiResult['success'] ? $apiResult['data'] : [];
$errorMessage = $apiResult['error'] ?? null;

// Hitung metrik global
$totalNegara     = count($allCountries);
$totalPopulasi   = 0;
$daftarBenua     = [];
$daftarMataUang  = [];

foreach ($allCountries as $item) {
    $totalPopulasi += (int) ($item['population'] ?? 0);

    if (!empty($item['region'])) {
        $daftarBenua[$item['region']] = true;
    }

    if (!empty($item['currencies']) && is_array($item['currencies'])) {
        foreach (array_keys($item['currencies']) as $currCode) {
            $daftarMataUang[$currCode] = true;
        }
    }
}

ksort($daftarBenua);

// Parameter pencarian, filter, urutan, dan halaman
$searchQuery  = trim((string) ($_GET['q'] ?? ''));
$filterRegion = trim((string) ($_GET['region'] ?? ''));
$sortBy       = trim((string) ($_GET['sort'] ?? 'name_asc'));
$perPageInput = trim((string) ($_GET['per_page'] ?? '24'));
$currentPage  = max(1, (int) ($_GET['page'] ?? 1));

// Penyaringan data di memori aplikasi
$filteredCountries = array_filter($allCountries, function (array $country) use ($searchQuery, $filterRegion): bool {
    if ($filterRegion !== '' && strcasecmp($country['region'] ?? '', $filterRegion) !== 0) {
        return false;
    }

    if ($searchQuery !== '') {
        $keyword  = mb_strtolower($searchQuery, 'UTF-8');
        $common   = mb_strtolower($country['name']['common'] ?? '', 'UTF-8');
        $official = mb_strtolower($country['name']['official'] ?? '', 'UTF-8');
        $cca3     = mb_strtolower($country['cca3'] ?? '', 'UTF-8');
        $cca2     = mb_strtolower($country['cca2'] ?? '', 'UTF-8');
        $capital  = mb_strtolower(formatIbuKota($country), 'UTF-8');

        $matched = (
            mb_strpos($common, $keyword) !== false ||
            mb_strpos($official, $keyword) !== false ||
            mb_strpos($cca3, $keyword) !== false ||
            mb_strpos($cca2, $keyword) !== false ||
            mb_strpos($capital, $keyword) !== false
        );

        if (!$matched) {
            return false;
        }
    }

    return true;
});

$filteredCountries = array_values($filteredCountries);

// Pengurutan data
usort($filteredCountries, function (array $a, array $b) use ($sortBy): int {
    switch ($sortBy) {
        case 'name_desc':
            return strcasecmp($b['name']['common'] ?? '', $a['name']['common'] ?? '');
        case 'pop_desc':
            return ((int) ($b['population'] ?? 0)) <=> ((int) ($a['population'] ?? 0));
        case 'pop_asc':
            return ((int) ($a['population'] ?? 0)) <=> ((int) ($b['population'] ?? 0));
        case 'area_desc':
            return ((float) ($b['area'] ?? 0)) <=> ((float) ($a['area'] ?? 0));
        case 'name_asc':
        default:
            return strcasecmp($a['name']['common'] ?? '', $b['name']['common'] ?? '');
    }
});

// Pengaturan pagination
$totalFiltered = count($filteredCountries);
$perPage       = ($perPageInput === 'all') ? max(1, $totalFiltered) : (in_array((int) $perPageInput, [24, 48, 96], true) ? (int) $perPageInput : 24);
$totalPages    = max(1, (int) ceil($totalFiltered / $perPage));
$currentPage   = min($currentPage, $totalPages);
$offset        = ($currentPage - 1) * $perPage;
$pagedList     = array_slice($filteredCountries, $offset, $perPage);

/**
 * Helper membuat URL halaman dengan mempertahankan query aktif
 */
function buildCatalogPageUrl(int $targetPage): string
{
    $params         = $_GET;
    $params['page'] = $targetPage;
    unset($params['refresh']);
    return 'index.php?' . http_build_query($params);
}

require_once __DIR__ . '/includes/header.php';
?>

<section class="page-header">
    <div>
        <div class="page-eyebrow">
            <?= svgIcon('flag', 14) ?>
            <span>Eksplorasi Global</span>
        </div>
        <h1 class="page-title">Katalog Bendera &amp; Negara Dunia</h1>
        <p class="page-subtitle">
            Direktori interaktif negara-negara di dunia beserta bendera kebangsaan, ibu kota, populasi, dan mata uang resmi melalui REST Countries API.
        </p>
    </div>
    <div class="api-badge">
        <span class="api-dot"></span>
        <span>Endpoint: /v3.1/all <?= !empty($apiResult['cached']) ? '(Session Cache)' : '(Live cURL)' ?></span>
    </div>
</section>

<?php if ($errorMessage !== null): ?>
    <div class="error-state">
        <div class="state-icon">
            <?= svgIcon('alert-circle', 22) ?>
        </div>
        <h2 class="state-title">Gagal Memuat Data API</h2>
        <p class="state-desc"><?= e($errorMessage) ?></p>
        <a href="index.php?refresh=1" class="btn btn-primary">
            <?= svgIcon('refresh', 16) ?>
            <span>Coba Muat Ulang</span>
        </a>
    </div>
<?php else: ?>

    <section class="stats-grid" aria-label="Ringkasan Statistik Dunia">
        <article class="stat-card">
            <div>
                <div class="stat-label">Negara &amp; Teritori</div>
                <div class="stat-value"><?= formatAngka($totalNegara) ?></div>
                <div class="stat-note">Terdata di REST Countries</div>
            </div>
            <div class="stat-icon"><?= svgIcon('flag', 18) ?></div>
        </article>

        <article class="stat-card">
            <div>
                <div class="stat-label">Estimasi Populasi Dunia</div>
                <div class="stat-value"><?= formatAngka($totalPopulasi) ?></div>
                <div class="stat-note">Akumulasi seluruh wilayah</div>
            </div>
            <div class="stat-icon"><?= svgIcon('users', 18) ?></div>
        </article>

        <article class="stat-card">
            <div>
                <div class="stat-label">Cakupan Wilayah</div>
                <div class="stat-value"><?= formatAngka(count($daftarBenua)) ?> Benua</div>
                <div class="stat-note">Klasifikasi regional utama</div>
            </div>
            <div class="stat-icon"><?= svgIcon('compass', 18) ?></div>
        </article>

        <article class="stat-card">
            <div>
                <div class="stat-label">Mata Uang Resmi</div>
                <div class="stat-value"><?= formatAngka(count($daftarMataUang)) ?> Kode</div>
                <div class="stat-note">Standar kode ISO 4217</div>
            </div>
            <div class="stat-icon"><?= svgIcon('banknote', 18) ?></div>
        </article>
    </section>

    <section class="filter-panel" aria-label="Pencarian dan Pengurutan">
        <form method="GET" action="index.php" class="filter-form">
            <div class="input-group">
                <span class="input-icon"><?= svgIcon('search', 16) ?></span>
                <input
                    type="text"
                    name="q"
                    value="<?= e($searchQuery) ?>"
                    class="form-input"
                    placeholder="Cari nama negara, kode ISO (IDN), atau ibu kota (Jakarta)..."
                    aria-label="Cari negara atau ibu kota"
                >
            </div>

            <select name="region" class="form-select" aria-label="Filter benua">
                <option value="">Semua Benua</option>
                <?php foreach (array_keys($daftarBenua) as $reg): ?>
                    <option value="<?= e($reg) ?>" <?= strcasecmp($filterRegion, $reg) === 0 ? 'selected' : '' ?>>
                        <?= e(terjemahkanBenua($reg)) ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <select name="sort" class="form-select" aria-label="Urutkan berdasarkan">
                <option value="name_asc" <?= $sortBy === 'name_asc' ? 'selected' : '' ?>>Urutkan: Nama (A - Z)</option>
                <option value="name_desc" <?= $sortBy === 'name_desc' ? 'selected' : '' ?>>Urutkan: Nama (Z - A)</option>
                <option value="pop_desc" <?= $sortBy === 'pop_desc' ? 'selected' : '' ?>>Populasi Terbesar</option>
                <option value="pop_asc" <?= $sortBy === 'pop_asc' ? 'selected' : '' ?>>Populasi Terkecil</option>
                <option value="area_desc" <?= $sortBy === 'area_desc' ? 'selected' : '' ?>>Luas Wilayah Terbesar</option>
            </select>

            <select name="per_page" class="form-select" style="flex: 0 1 150px;" aria-label="Jumlah per halaman">
                <option value="24" <?= $perPageInput === '24' ? 'selected' : '' ?>>24 / halaman</option>
                <option value="48" <?= $perPageInput === '48' ? 'selected' : '' ?>>48 / halaman</option>
                <option value="96" <?= $perPageInput === '96' ? 'selected' : '' ?>>96 / halaman</option>
                <option value="all" <?= $perPageInput === 'all' ? 'selected' : '' ?>>Tampilkan Semua</option>
            </select>

            <button type="submit" class="btn btn-primary">
                <?= svgIcon('sliders', 15) ?>
                <span>Terapkan</span>
            </button>

            <?php if ($searchQuery !== '' || $filterRegion !== '' || $sortBy !== 'name_asc'): ?>
                <a href="index.php" class="btn btn-outline">
                    <?= svgIcon('x', 15) ?>
                    <span>Reset</span>
                </a>
            <?php endif; ?>
        </form>
    </section>

    <div class="results-bar">
        <div>
            Menampilkan <strong><?= formatAngka(count($pagedList)) ?></strong> dari <strong><?= formatAngka($totalFiltered) ?></strong> negara
            <?php if ($searchQuery !== ''): ?>
                untuk kata kunci <strong>"<?= e($searchQuery) ?>"</strong>
            <?php endif; ?>
            <?php if ($filterRegion !== ''): ?>
                di benua <strong><?= e(terjemahkanBenua($filterRegion)) ?></strong>
            <?php endif; ?>
        </div>
        <div>
            Halaman <strong><?= $currentPage ?></strong> dari <strong><?= $totalPages ?></strong>
        </div>
    </div>

    <?php if (empty($pagedList)): ?>
        <div class="empty-state">
            <div class="state-icon">
                <?= svgIcon('search', 20) ?>
            </div>
            <h2 class="state-title">Negara Tidak Ditemukan</h2>
            <p class="state-desc">
                Tidak ada negara atau ibu kota yang cocok dengan kriteria pencarian Anda. Silakan ubah kata kunci atau atur ulang filter.
            </p>
            <a href="index.php" class="btn btn-outline">Tampilkan Semua Negara</a>
        </div>
    <?php else: ?>
        <section class="country-grid" aria-label="Daftar Katalog Negara">
            <?php foreach ($pagedList as $country):
                $commonName   = $country['name']['common'] ?? 'Tanpa Nama';
                $officialName = $country['name']['official'] ?? $commonName;
                $cca3         = trim((string) ($country['cca3'] ?? ''));
                $cca2         = trim((string) ($country['cca2'] ?? ''));
                $detailCode   = $cca3 !== '' ? $cca3 : $cca2;
                $flagUrl      = $country['flags']['svg'] ?? ($country['flags']['png'] ?? '');
                $flagAlt      = $country['flags']['alt'] ?? ('Bendera ' . $commonName);
                $regionLabel  = terjemahkanBenua($country['region'] ?? '');
                $capitalText  = formatIbuKota($country);
                $population   = formatAngka($country['population'] ?? 0);

                $currCodes = (!empty($country['currencies']) && is_array($country['currencies']))
                    ? implode(', ', array_keys($country['currencies']))
                    : 'Tidak ada';
            ?>
                <?php if ($detailCode !== ''): ?>
                    <a href="<?= e('detail_Rahman/index.php?code=' . urlencode($detailCode)) ?>" class="country-card">
                <?php else: ?>
                    <div class="country-card" aria-disabled="true">
                <?php endif; ?>
                    <div class="flag-frame">
                        <?php if ($flagUrl !== ''): ?>
                            <img src="<?= e($flagUrl) ?>" alt="<?= e($flagAlt) ?>" loading="lazy">
                        <?php endif; ?>
                        <?php if ($cca3 !== ''): ?>
                            <span class="code-pill"><?= e($cca3) ?></span>
                        <?php endif; ?>
                    </div>

                    <div class="card-body">
                        <div class="card-region"><?= e($regionLabel) ?></div>
                        <h2 class="card-title"><?= e($commonName) ?></h2>
                        <div class="card-official" title="<?= e($officialName) ?>"><?= e($officialName) ?></div>

                        <div class="card-meta">
                            <div class="meta-row">
                                <span class="meta-label">
                                    <?= svgIcon('map-pin', 14) ?>
                                    <span>Ibu Kota</span>
                                </span>
                                <span class="meta-val" title="<?= e($capitalText) ?>"><?= e($capitalText) ?></span>
                            </div>

                            <div class="meta-row">
                                <span class="meta-label">
                                    <?= svgIcon('users', 14) ?>
                                    <span>Populasi</span>
                                </span>
                                <span class="meta-val"><?= e($population) ?></span>
                            </div>

                            <div class="meta-row">
                                <span class="meta-label">
                                    <?= svgIcon('banknote', 14) ?>
                                    <span>Mata Uang</span>
                                </span>
                                <span class="meta-val" title="<?= e(formatMataUangRingkas($country)) ?>"><?= e($currCodes) ?></span>
                            </div>
                        </div>

                        <div class="card-footer-link">
                            <span>Lihat Profil Negara</span>
                            <?= svgIcon('arrow-right', 15) ?>
                        </div>
                    </div>
                <?php if ($detailCode !== ''): ?>
                    </a>
                <?php else: ?>
                    </div>
                <?php endif; ?>
            <?php endforeach; ?>
        </section>

        <?php if ($totalPages > 1): ?>
            <nav class="pagination" aria-label="Navigasi Halaman">
                <?php if ($currentPage > 1): ?>
                    <a href="<?= e(buildCatalogPageUrl($currentPage - 1)) ?>" class="page-link">
                        <?= svgIcon('arrow-left', 14) ?>
                        <span>Sebelumnya</span>
                    </a>
                <?php endif; ?>

                <?php
                $startPage = max(1, $currentPage - 2);
                $endPage   = min($totalPages, $currentPage + 2);

                if ($startPage > 1): ?>
                    <a href="<?= e(buildCatalogPageUrl(1)) ?>" class="page-link">1</a>
                    <?php if ($startPage > 2): ?>
                        <span class="page-ellipsis">...</span>
                    <?php endif; ?>
                <?php endif; ?>

                <?php for ($p = $startPage; $p <= $endPage; $p++): ?>
                    <a href="<?= e(buildCatalogPageUrl($p)) ?>" class="page-link <?= $p === $currentPage ? 'is-active' : '' ?>">
                        <?= $p ?>
                    </a>
                <?php endfor; ?>

                <?php if ($endPage < $totalPages): ?>
                    <?php if ($endPage < $totalPages - 1): ?>
                        <span class="page-ellipsis">...</span>
                    <?php endif; ?>
                    <a href="<?= e(buildCatalogPageUrl($totalPages)) ?>" class="page-link"><?= $totalPages ?></a>
                <?php endif; ?>

                <?php if ($currentPage < $totalPages): ?>
                    <a href="<?= e(buildCatalogPageUrl($currentPage + 1)) ?>" class="page-link">
                        <span>Berikutnyaa</span>
                        <?= svgIcon('arrow-right', 14) ?>
                    </a>
                <?php endif; ?>
            </nav>
        <?php endif; ?>
    <?php endif; ?>

<?php endif; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
