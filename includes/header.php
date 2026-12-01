<?php
/**
 * Komponen Header & Navigasi Utama
 * Variabel opsional dari halaman pemanggil:
 * - $pageTitle  (string) Judul halaman
 * - $activeMenu (string) 'katalog' | 'benua' | 'mata-uang' | 'detail'
 * - $basePath   (string) '' untuk root, '../' untuk subfolder
 */

$pageTitle  = $pageTitle ?? 'Atlas Negara Dunia — REST Client';
$activeMenu = $activeMenu ?? 'katalog';
$basePath   = $basePath ?? '';

$currentParams = $_GET;
$currentParams['refresh'] = '1';
$refreshUrl = '?' . http_build_query($currentParams);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= e($basePath) ?>assets/style.css">
</head>
<body>
    <header class="site-header">
        <div class="container header-inner">
            <a href="<?= e($basePath) ?>index.php" class="brand">
                <span class="brand-mark">
                    <?= svgIcon('globe', 20) ?>
                </span>
                <span class="brand-text">
                    <span class="brand-name">Atlas Negara</span>
                    <span class="brand-sub">REST Countries Client</span>
                </span>
            </a>

            <button type="button" class="nav-toggle" id="navToggle" aria-label="Buka navigasi" aria-expanded="false">
                <?= svgIcon('menu', 20) ?>
            </button>

            <nav class="site-nav" id="siteNav" aria-label="Navigasi Utama">
                <a href="<?= e($basePath) ?>index.php" class="nav-link <?= $activeMenu === 'katalog' ? 'is-active' : '' ?>">
                    <?= svgIcon('flag', 16) ?>
                    <span>Katalog Bendera</span>
                </a>
                <a href="<?= e($basePath) ?>benua_Adit/index.php" class="nav-link <?= $activeMenu === 'benua' ? 'is-active' : '' ?>">
                    <?= svgIcon('compass', 16) ?>
                    <span>Filter Benua</span>
                </a>
                <a href="<?= e($basePath) ?>mata-uang_Annanta/index.php" class="nav-link <?= $activeMenu === 'mata-uang' ? 'is-active' : '' ?>">
                    <?= svgIcon('banknote', 16) ?>
                    <span>Mata Uang</span>
                </a>
                <a href="<?= e($basePath) ?>detail_Rahman/index.php" class="nav-link <?= $activeMenu === 'detail' ? 'is-active' : '' ?>">
                    <?= svgIcon('bar-chart', 16) ?>
                    <span>Populasi &amp; Detail</span>
                </a>
                <a href="<?= e($refreshUrl) ?>" class="nav-refresh" title="Muat ulang data langsung dari API">
                    <?= svgIcon('refresh', 15) ?>
                    <span class="nav-refresh-label">Segarkan Data</span>
                </a>
            </nav>
        </div>
    </header>

    <main class="site-main">
        <div class="container">
