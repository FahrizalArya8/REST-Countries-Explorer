<?php
/**
 * Laman Eksplorasi & Direktori Mata Uang Dunia
 * Kontribusi Fitur: Annanta (Katalog ISO 4217, Simbol, & Negara Pengguna Mata Uang)
 */

require_once __DIR__ . '/../config/api_client.php';

$pageTitle  = 'Direktori Mata Uang Dunia — Atlas Negara Dunia';
$activeMenu = 'mata-uang';
$basePath   = '../';

$allResult    = getAllCountries();
$allCountries = $allResult['success'] ? $allResult['data'] : [];
$errorMessage = $allResult['error'] ?? null;

// Bangun katalog seluruh mata uang dari daftar negara
$currencyCatalog       = [];
$countriesWithCurrency = 0;

foreach ($allCountries as $country) {
    if (empty($country['currencies']) || !is_array($country['currencies'])) {
        continue;
    }

    $countriesWithCurrency++;

    foreach ($country['currencies'] as $rawCode => $info) {
        $code = strtoupper(trim((string) $rawCode));
        if ($code === '') {
            continue;
        }

        if (!isset($currencyCatalog[$code])) {
            $currencyCatalog[$code] = [
                'code'      => $code,
                'name'      => $info['name'] ?? $code,
                'symbol'    => $info['symbol'] ?? $code,
                'countries' => [],
            ];
        }

        $currencyCatalog[$code]['countries'][] = [
            'name' => $country['name']['common'] ?? $code,
            'cca3' => $country['cca3'] ?? '',
            'flag' => $country['flags']['svg'] ?? ($country['flags']['png'] ?? ''),
        ];
    }
}

// Hitung statistik mata uang
$totalCurrencies = count($currencyCatalog);
$multiCountryCnt = 0;
$mostUsedCurr    = null;

foreach ($currencyCatalog as $curr) {
    $usageCount = count($curr['countries']);
    if ($usageCount > 1) {
        $multiCountryCnt++;
    }
    if ($mostUsedCurr === null || $usageCount > count($mostUsedCurr['countries'])) {
        $mostUsedCurr = $curr;
    }
}

// Jika pengguna memilih satu kode mata uang spesifik, panggil endpoint /v3.1/currency/{kode}
$selectedCode      = strtoupper(trim((string) ($_GET['kode'] ?? '')));
$spotlightCountries = [];
$spotlightError     = null;
$spotlightMeta      = $currencyCatalog[$selectedCode] ?? null;

if ($selectedCode !== '') {
    $currApiResult = getCountriesByCurrency($selectedCode);
    if ($currApiResult['success']) {
        $spotlightCountries = $currApiResult['data'];
    } else {
        $spotlightError = $currApiResult['error'];
    }
}

// Filter & pengurutan direktori mata uang
$searchQuery = trim((string) ($_GET['q'] ?? ''));
$scopeFilter = trim((string) ($_GET['scope'] ?? 'all'));
$sortBy      = trim((string) ($_GET['sort'] ?? 'code_asc'));

$filteredCurrencies = array_filter($currencyCatalog, function (array $curr) use ($searchQuery, $scopeFilter): bool {
    $count = count($curr['countries']);
    if ($scopeFilter === 'multi' && $count <= 1) {
        return false;
    }
    if ($scopeFilter === 'single' && $count !== 1) {
        return false;
    }

    if ($searchQuery !== '') {
        $kw     = mb_strtolower($searchQuery, 'UTF-8');
        $code   = mb_strtolower($curr['code'], 'UTF-8');
        $name   = mb_strtolower($curr['name'], 'UTF-8');
        $symbol = mb_strtolower($curr['symbol'], 'UTF-8');

        $countryMatch = false;
        foreach ($curr['countries'] as $c) {
            if (mb_strpos(mb_strtolower($c['name'], 'UTF-8'), $kw) !== false) {
                $countryMatch = true;
                break;
            }
        }

        if (
            mb_strpos($code, $kw) === false &&
            mb_strpos($name, $kw) === false &&
            mb_strpos($symbol, $kw) === false &&
            !$countryMatch
        ) {
            return false;
        }
    }

    return true;
});

$filteredCurrencies = array_values($filteredCurrencies);

usort($filteredCurrencies, function (array $a, array $b) use ($sortBy): int {
    switch ($sortBy) {
        case 'countries_desc':
            $cmp = count($b['countries']) <=> count($a['countries']);
            return $cmp !== 0 ? $cmp : strcmp($a['code'], $b['code']);
        case 'name_asc':
            return strcasecmp($a['name'], $b['name']);
        case 'code_asc':
        default:
            return strcmp($a['code'], $b['code']);
    }
});

require_once __DIR__ . '/../includes/header.php';
?>

<section class="page-header">
    <div>
        <div class="page-eyebrow">
            <?= svgIcon('banknote', 14) ?>
            <span>Sistem Moneter Global</span>
        </div>
        <h1 class="page-title">Eksplorasi Mata Uang Dunia</h1>
        <p class="page-subtitle">
            Telusuri standar kode mata uang ISO 4217, simbol moneter, serta daftar negara yang menggunakan mata uang resmi terkait.
        </p>
    </div>
    <div class="api-badge">
        <span class="api-dot"></span>
        <span>Endpoint: <?= $selectedCode !== '' ? '/v3.1/currency/' . e(strtolower($selectedCode)) : '/v3.1/all (currencies)' ?></span>
    </div>
</section>

<?php if ($errorMessage !== null): ?>
    <div class="error-state">
        <div class="state-icon">
            <?= svgIcon('alert-circle', 22) ?>
        </div>
        <h2 class="state-title">Gagal Memuat Data Mata Uang</h2>
        <p class="state-desc"><?= e($errorMessage) ?></p>
        <a href="index.php?refresh=1" class="btn btn-primary">
            <?= svgIcon('refresh', 16) ?>
            <span>Coba Lagi</span>
        </a>
    </div>
<?php else: ?>

    <section class="stats-grid" aria-label="Statistik Mata Uang Dunia">
        <article class="stat-card">
            <div>
                <div class="stat-label">Total Mata Uang Unik</div>
                <div class="stat-value"><?= formatAngka($totalCurrencies) ?></div>
                <div class="stat-note">Terdaftar standar ISO 4217</div>
            </div>
            <div class="stat-icon"><?= svgIcon('banknote', 18) ?></div>
        </article>

        <article class="stat-card">
            <div>
                <div class="stat-label">Mata Uang Lintas Negara</div>
                <div class="stat-value"><?= formatAngka($multiCountryCnt) ?></div>
                <div class="stat-note">Dipakai lebih dari 1 negara</div>
            </div>
            <div class="stat-icon"><?= svgIcon('globe', 18) ?></div>
        </article>

        <article class="stat-card">
            <div>
                <div class="stat-label">Paling Banyak Dipakai</div>
                <div class="stat-value"><?= e($mostUsedCurr['code'] ?? '-') ?></div>
                <div class="stat-note">
                    <?= $mostUsedCurr ? formatAngka(count($mostUsedCurr['countries'])) . ' negara & teritori' : '-' ?>
                </div>
            </div>
            <div class="stat-icon"><?= svgIcon('layers', 18) ?></div>
        </article>

        <article class="stat-card">
            <div>
                <div class="stat-label">Wilayah Bermata Uang</div>
                <div class="stat-value"><?= formatAngka($countriesWithCurrency) ?></div>
                <div class="stat-note">Negara dengan alat bayar resmi</div>
            </div>
            <div class="stat-icon"><?= svgIcon('flag', 18) ?></div>
        </article>
    </section>

    <?php if ($selectedCode !== ''): ?>
        <section class="spotlight-box" aria-label="Detail Negara Pengguna Mata Uang <?= e($selectedCode) ?>">
            <div class="spotlight-header">
                <div class="currency-head">
                    <div class="currency-symbol">
                        <?= e(mb_substr($spotlightMeta['symbol'] ?? $selectedCode, 0, 4, 'UTF-8')) ?>
                    </div>
                    <div>
                        <span class="currency-code"><?= e($selectedCode) ?></span>
                        <h2 class="card-title" style="font-size: 1.2rem; margin-top: 2px;">
                            <?= e($spotlightMeta['name'] ?? ('Kode Mata Uang ' . $selectedCode)) ?>
                        </h2>
                        <div style="font-size: 0.82rem; color: var(--text-muted);">
                            Digunakan secara resmi oleh <?= formatAngka(count($spotlightCountries)) ?> negara/wilayah (Endpoint <code>/v3.1/currency/<?= e(strtolower($selectedCode)) ?></code>)
                        </div>
                    </div>
                </div>

                <a href="index.php" class="btn btn-outline btn-sm">
                    <?= svgIcon('x', 14) ?>
                    <span>Tutup Rincian</span>
                </a>
            </div>

            <?php if ($spotlightError !== null): ?>
                <p style="font-size: 0.88rem; color: var(--text-muted);"><?= e($spotlightError) ?></p>
            <?php else: ?>
                <div class="country-grid">
                    <?php foreach ($spotlightCountries as $sc):
                        $cName   = $sc['name']['common'] ?? 'Tanpa Nama';
                        $cCode   = $sc['cca3'] ?? '';
                        $cFlag   = $sc['flags']['svg'] ?? ($sc['flags']['png'] ?? '');
                        $cRegion = terjemahkanBenua($sc['region'] ?? '');
                        $cCap    = formatIbuKota($sc);
                        $cPop    = formatAngka($sc['population'] ?? 0);
                    ?>
                        <a href="../detail_Rahman/index.php?code=<?= urlencode($cCode) ?>" class="country-card">
                            <div class="flag-frame">
                                <?php if ($cFlag !== ''): ?>
                                    <img src="<?= e($cFlag) ?>" alt="Bendera <?= e($cName) ?>" loading="lazy">
                                <?php endif; ?>
                                <span class="code-pill"><?= e($cCode) ?></span>
                            </div>
                            <div class="card-body">
                                <div class="card-region"><?= e($cRegion) ?></div>
                                <h3 class="card-title"><?= e($cName) ?></h3>
                                <div class="card-meta" style="margin-top: 10px;">
                                    <div class="meta-row">
                                        <span class="meta-label"><?= svgIcon('map-pin', 14) ?><span>Ibu Kota</span></span>
                                        <span class="meta-val"><?= e($cCap) ?></span>
                                    </div>
                                    <div class="meta-row">
                                        <span class="meta-label"><?= svgIcon('users', 14) ?><span>Populasi</span></span>
                                        <span class="meta-val"><?= e($cPop) ?></span>
                                    </div>
                                </div>
                            </div>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <section class="filter-panel" aria-label="Pencarian Mata Uang">
        <form method="GET" action="index.php" class="filter-form">
            <div class="input-group">
                <span class="input-icon"><?= svgIcon('search', 16) ?></span>
                <input
                    type="text"
                    name="q"
                    value="<?= e($searchQuery) ?>"
                    class="form-input"
                    placeholder="Cari kode (IDR, USD, EUR), nama mata uang (Rupiah), atau negara..."
                >
            </div>

            <select name="scope" class="form-select" aria-label="Cakupan penggunaan">
                <option value="all" <?= $scopeFilter === 'all' ? 'selected' : '' ?>>Semua Mata Uang</option>
                <option value="multi" <?= $scopeFilter === 'multi' ? 'selected' : '' ?>>Lintas Negara (&gt; 1 Negara)</option>
                <option value="single" <?= $scopeFilter === 'single' ? 'selected' : '' ?>>Khusus 1 Negara</option>
            </select>

            <select name="sort" class="form-select" aria-label="Urutkan mata uang">
                <option value="code_asc" <?= $sortBy === 'code_asc' ? 'selected' : '' ?>>Kode ISO (A - Z)</option>
                <option value="name_asc" <?= $sortBy === 'name_asc' ? 'selected' : '' ?>>Nama Mata Uang (A - Z)</option>
                <option value="countries_desc" <?= $sortBy === 'countries_desc' ? 'selected' : '' ?>>Paling Banyak Negara</option>
            </select>

            <button type="submit" class="btn btn-primary">
                <?= svgIcon('sliders', 15) ?>
                <span>Cari</span>
            </button>

            <?php if ($searchQuery !== '' || $scopeFilter !== 'all' || $sortBy !== 'code_asc'): ?>
                <a href="index.php" class="btn btn-outline">
                    <?= svgIcon('x', 15) ?>
                    <span>Reset</span>
                </a>
            <?php endif; ?>
        </form>
    </section>

    <div class="results-bar">
        <div>
            Menampilkan <strong><?= formatAngka(count($filteredCurrencies)) ?></strong> dari <strong><?= formatAngka($totalCurrencies) ?></strong> mata uang dunia
        </div>
    </div>

    <?php if (empty($filteredCurrencies)): ?>
        <div class="empty-state">
            <div class="state-icon">
                <?= svgIcon('banknote', 20) ?>
            </div>
            <h2 class="state-title">Mata Uang Tidak Ditemukan</h2>
            <p class="state-desc">Tidak ada mata uang atau negara yang sesuai dengan kata kunci pencarian Anda.</p>
            <a href="index.php" class="btn btn-outline">Tampilkan Semua Mata Uang</a>
        </div>
    <?php else: ?>
        <section class="currency-grid" aria-label="Katalog Mata Uang">
            <?php foreach ($filteredCurrencies as $curr):
                $code         = $curr['code'];
                $symbolShort  = mb_substr($curr['symbol'], 0, 4, 'UTF-8');
                $countryCount = count($curr['countries']);
                $previewList  = array_slice($curr['countries'], 0, 4);
                $remaining    = $countryCount - count($previewList);
                $queryLink    = 'index.php?' . http_build_query(array_filter([
                    'kode'  => $code,
                    'q'     => $searchQuery,
                    'scope' => $scopeFilter !== 'all' ? $scopeFilter : null,
                    'sort'  => $sortBy !== 'code_asc' ? $sortBy : null,
                ]));
            ?>
                <article class="currency-card <?= $selectedCode === $code ? 'is-highlighted' : '' ?>">
                    <div class="currency-head">
                        <div class="currency-symbol" title="Simbol: <?= e($curr['symbol']) ?>">
                            <?= e($symbolShort) ?>
                        </div>
                        <div>
                            <span class="currency-code"><?= e($code) ?></span>
                            <h2 class="currency-name"><?= e($curr['name']) ?></h2>
                        </div>
                    </div>

                    <div style="font-size: 0.8rem; color: var(--text-muted); display: flex; justify-content: space-between;">
                        <span>Simbol Resmi: <strong style="color: var(--text-primary);"><?= e($curr['symbol']) ?></strong></span>
                        <span><strong><?= formatAngka($countryCount) ?></strong> negara</span>
                    </div>

                    <div class="currency-countries">
                        <?php foreach ($previewList as $c): ?>
                            <a href="../detail_Rahman/index.php?code=<?= urlencode($c['cca3']) ?>" class="mini-country-chip" title="Lihat profil <?= e($c['name']) ?>">
                                <?php if ($c['flag'] !== ''): ?>
                                    <img src="<?= e($c['flag']) ?>" alt="" loading="lazy">
                                <?php endif; ?>
                                <span><?= e($c['name']) ?></span>
                            </a>
                        <?php endforeach; ?>
                        <?php if ($remaining > 0): ?>
                            <span class="mini-country-chip">+<?= $remaining ?> lainnya</span>
                        <?php endif; ?>
                    </div>

                    <a href="<?= e($queryLink) ?>" class="card-footer-link" style="margin-top: auto;">
                        <span>Lihat Negara Pengguna</span>
                        <?= svgIcon('arrow-right', 15) ?>
                    </a>
                </article>
            <?php endforeach; ?>
        </section>
    <?php endif; ?>

<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>