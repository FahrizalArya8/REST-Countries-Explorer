<?php
/**
 * Laman Eksplorasi & Filter Benua
 * Kontribusi Fitur: Adit (Filter Benua, Sub-Wilayah, & Statistik Regional)
 */

require_once __DIR__ . '/../config/api_client.php';

$pageTitle  = 'Filter Benua & Wilayah — Atlas Negara Dunia';
$activeMenu = 'benua';
$basePath   = '../';

$validRegions = ['Asia', 'Europe', 'Africa', 'Americas', 'Oceania', 'Antarctic'];
$selectedRegion = trim((string) ($_GET['region'] ?? 'Asia'));
if (!in_array($selectedRegion, $validRegions, true)) {
    $selectedRegion = 'Asia';
}

// Ambil ikhtisar seluruh negara untuk ringkasan 6 kartu benua di atas
$allResult    = getAllCountries();
$allCountries = $allResult['success'] ? $allResult['data'] : [];

$regionOverview = [];
foreach ($validRegions as $reg) {
    $regionOverview[$reg] = [
        'count'      => 0,
        'population' => 0,
    ];
}

foreach ($allCountries as $c) {
    $reg = $c['region'] ?? '';
    if (isset($regionOverview[$reg])) {
        $regionOverview[$reg]['count']++;
        $regionOverview[$reg]['population'] += (int) ($c['population'] ?? 0);
    }
}

// Ambil daftar negara benua aktif dari endpoint khusus /v3.1/region/{region}
$regionApiResult = getCountriesByRegion($selectedRegion);
$regionCountries = $regionApiResult['success'] ? $regionApiResult['data'] : [];
$errorMessage    = $regionApiResult['error'] ?? ($allResult['error'] ?? null);

// Hitung statistik benua terpilih & kumpulkan daftar sub-wilayah
$benuaTotalNegara   = count($regionCountries);
$benuaTotalPopulasi = 0;
$benuaTotalLuas     = 0.0;
$negaraTerpadat     = null;
$subregionList      = [];

foreach ($regionCountries as $item) {
    $pop  = (int) ($item['population'] ?? 0);
    $area = (float) ($item['area'] ?? 0);

    $benuaTotalPopulasi += $pop;
    $benuaTotalLuas     += $area;

    if ($negaraTerpadat === null || $pop > (int) ($negaraTerpadat['population'] ?? 0)) {
        $negaraTerpadat = $item;
    }

    if (!empty($item['subregion'])) {
        $subregionList[$item['subregion']] = true;
    }
}

ksort($subregionList);

// Filter lanjutan di dalam benua (sub-wilayah, kata kunci, dan urutan)
$selectedSubregion = trim((string) ($_GET['subregion'] ?? ''));
$searchKeyword     = trim((string) ($_GET['q'] ?? ''));
$sortBy            = trim((string) ($_GET['sort'] ?? 'name_asc'));

$displayedCountries = array_filter($regionCountries, function (array $country) use ($selectedSubregion, $searchKeyword): bool {
    if ($selectedSubregion !== '' && strcasecmp($country['subregion'] ?? '', $selectedSubregion) !== 0) {
        return false;
    }

    if ($searchKeyword !== '') {
        $kw      = mb_strtolower($searchKeyword, 'UTF-8');
        $common  = mb_strtolower($country['name']['common'] ?? '', 'UTF-8');
        $capital = mb_strtolower(formatIbuKota($country), 'UTF-8');
        $cca3    = mb_strtolower($country['cca3'] ?? '', 'UTF-8');

        if (
            mb_strpos($common, $kw) === false &&
            mb_strpos($capital, $kw) === false &&
            mb_strpos($cca3, $kw) === false
        ) {
            return false;
        }
    }

    return true;
});

$displayedCountries = array_values($displayedCountries);

usort($displayedCountries, function (array $a, array $b) use ($sortBy): int {
    switch ($sortBy) {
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

require_once __DIR__ . '/../includes/header.php';
?>

<section class="page-header">
    <div>
        <div class="page-eyebrow">
            <?= svgIcon('compass', 14) ?>
            <span>Eksplorasi Geografis</span>
        </div>
        <h1 class="page-title">Filter Negara Berdasarkan Benua</h1>
        <p class="page-subtitle">
            Pilih wilayah benua untuk menelusuri cakupan negara, pembagian sub-wilayah, luas daratan, serta konsentrasi populasi regional.
        </p>
    </div>
    <div class="api-badge">
        <span class="api-dot"></span>
        <span>Endpoint: /v3.1/region/<?= e(strtolower($selectedRegion)) ?></span>
    </div>
</section>

<?php if ($errorMessage !== null): ?>
    <div class="error-state">
        <div class="state-icon">
            <?= svgIcon('alert-circle', 22) ?>
        </div>
        <h2 class="state-title">Gagal Memuat Data Wilayah</h2>
        <p class="state-desc"><?= e($errorMessage) ?></p>
        <a href="index.php?region=<?= urlencode($selectedRegion) ?>&amp;refresh=1" class="btn btn-primary">
            <?= svgIcon('refresh', 16) ?>
            <span>Muat Ulang</span>
        </a>
    </div>
<?php else: ?>

    <nav class="region-selector-grid" aria-label="Pilih Benua">
        <?php foreach ($validRegions as $reg):
            $isActive = ($reg === $selectedRegion);
            $count    = $regionOverview[$reg]['count'] ?? 0;
        ?>
            <a href="index.php?region=<?= urlencode($reg) ?>" class="region-tile <?= $isActive ? 'is-selected' : '' ?>">
                <div class="region-tile-top">
                    <?= svgIcon('compass', 16) ?>
                    <?= svgIcon('arrow-right', 14) ?>
                </div>
                <div class="region-tile-name"><?= e(terjemahkanBenua($reg)) ?></div>
                <div class="region-tile-meta"><?= formatAngka($count) ?> negara</div>
            </a>
        <?php endforeach; ?>
    </nav>

    <section class="stats-grid" aria-label="Statistik Benua <?= e(terjemahkanBenua($selectedRegion)) ?>">
        <article class="stat-card">
            <div>
                <div class="stat-label">Negara di <?= e(terjemahkanBenua($selectedRegion)) ?></div>
                <div class="stat-value"><?= formatAngka($benuaTotalNegara) ?></div>
                <div class="stat-note"><?= formatAngka(count($subregionList)) ?> sub-wilayah geografis</div>
            </div>
            <div class="stat-icon"><?= svgIcon('flag', 18) ?></div>
        </article>

        <article class="stat-card">
            <div>
                <div class="stat-label">Total Populasi Regional</div>
                <div class="stat-value"><?= formatAngka($benuaTotalPopulasi) ?></div>
                <div class="stat-note">Jiwa di wilayah <?= e(terjemahkanBenua($selectedRegion)) ?></div>
            </div>
            <div class="stat-icon"><?= svgIcon('users', 18) ?></div>
        </article>

        <article class="stat-card">
            <div>
                <div class="stat-label">Total Luas Wilayah</div>
                <div class="stat-value"><?= formatAngka($benuaTotalLuas) ?> km²</div>
                <div class="stat-note">Akumulasi luas daratan</div>
            </div>
            <div class="stat-icon"><?= svgIcon('layers', 18) ?></div>
        </article>

        <article class="stat-card">
            <div>
                <div class="stat-label">Populasi Terbanyak</div>
                <div class="stat-value"><?= e($negaraTerpadat['name']['common'] ?? '-') ?></div>
                <div class="stat-note">
                    <?= $negaraTerpadat ? formatAngka($negaraTerpadat['population'] ?? 0) . ' jiwa' : 'Tidak ada data' ?>
                </div>
            </div>
            <div class="stat-icon"><?= svgIcon('bar-chart', 18) ?></div>
        </article>
    </section>

    <section class="filter-panel" aria-label="Filter Sub-Wilayah dan Pencarian">
        <form method="GET" action="index.php" class="filter-form">
            <input type="hidden" name="region" value="<?= e($selectedRegion) ?>">

            <div class="input-group">
                <span class="input-icon"><?= svgIcon('search', 16) ?></span>
                <input
                    type="text"
                    name="q"
                    value="<?= e($searchKeyword) ?>"
                    class="form-input"
                    placeholder="Cari negara atau ibu kota di benua <?= e(terjemahkanBenua($selectedRegion)) ?>..."
                >
            </div>

            <?php if (!empty($subregionList)): ?>
                <select name="subregion" class="form-select" aria-label="Pilih Sub-Wilayah">
                    <option value="">Semua Sub-Wilayah</option>
                    <?php foreach (array_keys($subregionList) as $sub): ?>
                        <option value="<?= e($sub) ?>" <?= strcasecmp($selectedSubregion, $sub) === 0 ? 'selected' : '' ?>>
                            <?= e($sub) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            <?php endif; ?>

            <select name="sort" class="form-select" aria-label="Urutkan">
                <option value="name_asc" <?= $sortBy === 'name_asc' ? 'selected' : '' ?>>Nama (A - Z)</option>
                <option value="pop_desc" <?= $sortBy === 'pop_desc' ? 'selected' : '' ?>>Populasi Terbesar</option>
                <option value="pop_asc" <?= $sortBy === 'pop_asc' ? 'selected' : '' ?>>Populasi Terkecil</option>
                <option value="area_desc" <?= $sortBy === 'area_desc' ? 'selected' : '' ?>>Luas Wilayah Terbesar</option>
            </select>

            <button type="submit" class="btn btn-primary">
                <?= svgIcon('sliders', 15) ?>
                <span>Filter</span>
            </button>

            <?php if ($selectedSubregion !== '' || $searchKeyword !== '' || $sortBy !== 'name_asc'): ?>
                <a href="index.php?region=<?= urlencode($selectedRegion) ?>" class="btn btn-outline">
                    <?= svgIcon('x', 15) ?>
                    <span>Reset</span>
                </a>
            <?php endif; ?>
        </form>
    </section>

    <div class="results-bar">
        <div>
            Menampilkan <strong><?= formatAngka(count($displayedCountries)) ?></strong> negara di benua <strong><?= e(terjemahkanBenua($selectedRegion)) ?></strong>
            <?php if ($selectedSubregion !== ''): ?>
                — Sub-wilayah <strong><?= e($selectedSubregion) ?></strong>
            <?php endif; ?>
        </div>
    </div>

    <?php if (empty($displayedCountries)): ?>
        <div class="empty-state">
            <div class="state-icon">
                <?= svgIcon('compass', 20) ?>
            </div>
            <h2 class="state-title">Tidak Ada Negara yang Cocok</h2>
            <p class="state-desc">Tidak ditemukan negara di benua <?= e(terjemahkanBenua($selectedRegion)) ?> dengan filter yang dipilih.</p>
            <a href="index.php?region=<?= urlencode($selectedRegion) ?>" class="btn btn-outline">Reset Filter Wilayah</a>
        </div>
    <?php else: ?>
        <section class="country-grid" aria-label="Daftar Negara di <?= e(terjemahkanBenua($selectedRegion)) ?>">
            <?php foreach ($displayedCountries as $country):
                $commonName  = $country['name']['common'] ?? 'Tanpa Nama';
                $subregion   = $country['subregion'] ?: terjemahkanBenua($country['region'] ?? '');
                $cca3        = $country['cca3'] ?? '';
                $flagUrl     = $country['flags']['svg'] ?? ($country['flags']['png'] ?? '');
                $flagAlt     = $country['flags']['alt'] ?? ('Bendera ' . $commonName);
                $capitalText = formatIbuKota($country);
                $population  = formatAngka($country['population'] ?? 0);
                $areaText    = formatAngka($country['area'] ?? 0) . ' km²';
            ?>
                <a href="../detail_Rahman/index.php?code=<?= urlencode($cca3) ?>" class="country-card">
                    <div class="flag-frame">
                        <?php if ($flagUrl !== ''): ?>
                            <img src="<?= e($flagUrl) ?>" alt="<?= e($flagAlt) ?>" loading="lazy">
                        <?php endif; ?>
                        <?php if ($cca3 !== ''): ?>
                            <span class="code-pill"><?= e($cca3) ?></span>
                        <?php endif; ?>
                    </div>

                    <div class="card-body">
                        <div class="card-region"><?= e($subregion) ?></div>
                        <h2 class="card-title"><?= e($commonName) ?></h2>
                        <div class="card-official"><?= e($country['name']['official'] ?? $commonName) ?></div>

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
                                    <?= svgIcon('layers', 14) ?>
                                    <span>Luas</span>
                                </span>
                                <span class="meta-val"><?= e($areaText) ?></span>
                            </div>
                        </div>

                        <div class="card-footer-link">
                            <span>Detail Negara</span>
                            <?= svgIcon('arrow-right', 15) ?>
                        </div>
                    </div>
                </a>
            <?php endforeach; ?>
        </section>
    <?php endif; ?>

<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>