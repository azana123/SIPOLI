<?php
$page_title       = $page_title ?? 'Jadwal Dokter';
$page_description = "Cek ketersediaan jadwal praktik dokter dan pilih waktu kunjungan Anda.";
$back_url         = $back_url ?? './../index.php';
$breadcrumbs      = $breadcrumbs ?? [
    ['label' => $page_title]
];

require_once __DIR__ . '/../config/bootstrap.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../services/_load.php';
require_once __DIR__ . '/../middleware/check-role.php';
check_role('pasien');

$reservasiId = isset($_GET['reservasi_id']) && ctype_digit((string) $_GET['reservasi_id']) ? (int) $_GET['reservasi_id'] : 0;

$reservasiReschedule = null;
$pesanReschedule     = '';
$jadwalSaatIniId     = 0;
$reservasiIdDiminta  = $reservasiId > 0;

if ($reservasiId > 0) {
    try {
        $reservasiReschedule = QueryPasienReservasi::detail($reservasiId, (int) ($_SESSION['profil_id'] ?? 0));
        $statusReservasi     = (string) ($reservasiReschedule['status'] ?? '');

        if (!in_array($statusReservasi, ['menunggu', 'dikonfirmasi'], true)) {
            $pesanReschedule = 'Reservasi ini tidak dapat dijadwalkan ulang karena statusnya sudah '
                . ($reservasiReschedule['status_label'] ?? $statusReservasi) . '.';
            $reservasiReschedule = null;
        } elseif ((int) ($reservasiReschedule['reschedule_count'] ?? 0) >= 1) {
            $pesanReschedule = 'Reservasi ini sudah pernah dijadwalkan ulang. Reschedule hanya dapat dilakukan 1 kali.';
            $reservasiReschedule = null;
        }
    } catch (ApiException $e) {
        $pesanReschedule     = $e->getMessage();
        $reservasiReschedule = null;
    } catch (PDOException $e) {
        $pesanReschedule     = 'Data reservasi gagal dimuat. Silakan coba lagi.';
        $reservasiReschedule = null;
    }
}

$modeReschedule = $reservasiReschedule !== null;

if ($modeReschedule) {
    $reservasiId     = (int) $reservasiReschedule['id'];
    $jadwalSaatIniId = (int) $reservasiReschedule['jadwal_id'];
} else {
    $reservasiId = 0;
}

$queryReservasi = $reservasiId > 0 ? '&reservasi_id=' . $reservasiId : '';
$blokirJadwal   = $reservasiIdDiminta && !$modeReschedule;

$hariIni = $pdo->query('SELECT fn_today()::text')->fetchColumn() ?: date('Y-m-d');
$tanggalDipilih = isset($_GET['tanggal']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $_GET['tanggal'])
    ? (string) $_GET['tanggal']
    : $hariIni;
$poliId = isset($_GET['poli_id']) && ctype_digit((string) $_GET['poli_id']) ? (int) $_GET['poli_id'] : 0;

// Saat ubah jadwal, kunci pilihan ke poli reservasi agar tidak salah poli.
if ($modeReschedule) {
    $poliId = (int) $reservasiReschedule['poli_id'];
}

$queryPoli = $poliId > 0 ? '&poli_id=' . $poliId : '';

// Tentukan tanggal mulai untuk jendela 7 hari (default: H+1)
$defaultStart = date('Y-m-d', strtotime($hariIni . ' +1 day'));
$startDate = isset($_GET['start']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $_GET['start'])
    ? (string) $_GET['start']
    : $defaultStart;

// Hitung rentang prev & next (masing-masing geser 7 hari)
$prevStart = date('Y-m-d', strtotime($startDate . ' -7 days'));
$nextStart = date('Y-m-d', strtotime($startDate . ' +7 days'));

// Cek apakah tombol prev boleh diklik (cegah mundur melebihi H+1)
$isPrevDisabled = $startDate <= $defaultStart;

$jadwal = QueryPasienJadwal::daftar($tanggalDipilih, $poliId);

$hariMap  = [1 => 'Sen', 2 => 'Sel', 3 => 'Rab', 4 => 'Kam', 5 => 'Jum', 6 => 'Sab', 7 => 'Min'];
$bulanMap = [1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April', 5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus', 9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'];

$labelBulan = $bulanMap[(int) date('n', strtotime($tanggalDipilih))] . ' ' . date('Y', strtotime($tanggalDipilih));
$labelTanggal = $hariMap[(int) date('N', strtotime($tanggalDipilih))] . ', ' . (int) date('j', strtotime($tanggalDipilih)) . ' ' . $bulanMap[(int) date('n', strtotime($tanggalDipilih))];

// Tampilkan 7 hari ke depan dari $startDate
$daftarTanggal = [];
for ($i = 0; $i < 7; $i++) {
    $t = date('Y-m-d', strtotime($startDate . ' +' . $i . ' day'));
    $daftarTanggal[] = [
        'tanggal' => $t,
        'hari'    => $hariMap[(int) date('N', strtotime($t))],
        'angka'   => (int) date('j', strtotime($t)),
    ];
}

$apakahLogin = isset($_SESSION['user_id'], $_SESSION['role']);
$namaPasien  = null;

if ($apakahLogin) {
    require_once __DIR__ . '/../middleware/check-role.php';
    check_role(['admin', 'dokter', 'pasien']);

    $peran = (string) ($_SESSION['role'] ?? '');
    if ($peran !== 'pasien') {
        redirect_by_role($peran);
    }

    try {
        $stmtNama = $pdo->prepare('SELECT nama FROM pasien WHERE user_id = :uid AND is_active = TRUE LIMIT 1');
        $stmtNama->execute([':uid' => (int) $_SESSION['user_id']]);
        $namaPasien = (string) ($stmtNama->fetchColumn() ?: ($_SESSION['username'] ?? 'Pasien'));
    } catch (PDOException $e) {
        $namaPasien = (string) ($_SESSION['username'] ?? 'Pasien');
    }
}
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($page_title) ?> | SIPOLI</title>
    <link rel="stylesheet" href="./../assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css">
</head>

<body class="bg-gray-100 antialiased text-gray-800">
    <div class="w-full mx-auto min-h-screen bg-page flex flex-col shadow-xl">

        <?php require_once __DIR__ . "/components/header.php" ?>

        <main class="flex-1 px-5 md:px-20 py-6 overflow-y-auto">
            <section class="content w-full" id="jadwal-app">

                <?php if ($pesanReschedule !== ''): ?>
                    <div class="mb-4 flex items-start gap-2 rounded-base border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
                        <i class="fas fa-exclamation-circle mt-0.5"></i>
                        <span><?= e($pesanReschedule) ?></span>
                    </div>
                <?php endif; ?>

                <?php if ($modeReschedule): ?>
                    <div class="mb-4 flex items-start gap-2 rounded-base border border-primary-200 bg-brand-softer px-4 py-3 text-sm text-fg-brand-strong">
                        <i class="fas fa-calendar-alt mt-0.5"></i>
                        <span>
                            Mengubah jadwal reservasi <strong><?= e($reservasiReschedule['no_reservasi']) ?></strong>.
                            Hanya menampilkan jadwal <strong><?= e($reservasiReschedule['poli']) ?></strong> yang masih tersedia.
                        </span>
                    </div>
                <?php elseif (!$blokirJadwal): ?>
                <div class="category">
                    <ul class="flex justify-between md:justify-start md:gap-3">
                        <li>
                            <input type="radio" id="semua" name="hosting" value="" onchange="location.href='?tanggal=<?= $tanggalDipilih ?>&start=<?= $startDate ?>'" <?= $poliId === 0 ? 'checked' : '' ?> class="hidden peer" required />
                            <label for="semua" class="inline-flex items-center justify-between text-sm py-3 px-4 rounded-full text-body bg-neutral-primary-soft border-1 border-default rounded-base cursor-pointer peer-checked:hover:bg-brand-softer peer-checked:border-brand-subtle peer-checked:bg-brand-softer hover:bg-neutral-secondary-medium peer-checked:text-fg-brand-strong">
                                <div class="block">
                                    <div class="w-full font-semibold">Semua</div>
                                </div>
                            </label>
                        </li>
                        <li>
                            <input type="radio" id="umum" name="hosting" value="1" onchange="location.href='?poli_id=1&tanggal=<?= $tanggalDipilih ?>&start=<?= $startDate ?>'" <?= $poliId === 1 ? 'checked' : '' ?> class="hidden peer" required />
                            <label for="umum" class="inline-flex items-center justify-between text-sm py-3 px-4 rounded-full text-body bg-neutral-primary-soft border-1 border-default rounded-base cursor-pointer peer-checked:hover:bg-brand-softer peer-checked:border-brand-subtle peer-checked:bg-brand-softer hover:bg-neutral-secondary-medium peer-checked:text-fg-brand-strong">
                                <div class="block">
                                    <div class="w-full font-semibold">Umum</div>
                                </div>
                            </label>
                        </li>
                        <li>
                            <input type="radio" id="gigi" name="hosting" value="2" onchange="location.href='?poli_id=2&tanggal=<?= $tanggalDipilih ?>&start=<?= $startDate ?>'" <?= $poliId === 2 ? 'checked' : '' ?> class="hidden peer" required />
                            <label for="gigi" class="inline-flex items-center justify-between text-sm py-3 px-4 rounded-full text-body bg-neutral-primary-soft border-1 border-default rounded-base cursor-pointer peer-checked:hover:bg-brand-softer peer-checked:border-brand-subtle peer-checked:bg-brand-softer hover:bg-neutral-secondary-medium peer-checked:text-fg-brand-strong">
                                <div class="block">
                                    <div class="w-full font-semibold">Gigi</div>
                                </div>
                            </label>
                        </li>
                        <li>
                            <input type="radio" id="konseling" name="hosting" value="3" onchange="location.href='?poli_id=3&tanggal=<?= $tanggalDipilih ?>&start=<?= $startDate ?>'" <?= $poliId === 3 ? 'checked' : '' ?> class="hidden peer" required />
                            <label for="konseling" class="inline-flex items-center justify-between text-sm py-3 px-4 rounded-full text-body bg-neutral-primary-soft border-1 border-default rounded-base cursor-pointer peer-checked:hover:bg-brand-softer peer-checked:border-brand-subtle peer-checked:bg-brand-softer hover:bg-neutral-secondary-medium peer-checked:text-fg-brand-strong">
                                <div class="block">
                                    <div class="w-full font-semibold">Konseling</div>
                                </div>
                            </label>
                        </li>
                    </ul>
                </div>
                <?php endif; ?>

                <?php if ($blokirJadwal): ?>
                    <div class="bg-white border border-default-medium rounded-base p-6 text-center">
                        <p class="text-sm text-gray-600 mb-4">Silakan kembali ke daftar reservasi untuk memilih tindakan lain.</p>
                        <a href="./reservasi/reservasi.php" class="inline-flex items-center justify-center rounded-full bg-primary-500 px-4 py-2.5 text-sm font-semibold text-white hover:bg-primary-700">
                            Kembali ke daftar reservasi
                        </a>
                    </div>
                <?php else: ?>

                <h4 class="month my-3 text-xl font-bold"><?= e($labelBulan) ?></h4>

                <!-- UI Slider Tanggal dengan Prev/Next -->
                <div class="flex items-center justify-between gap-2">
                    <!-- Tombol Prev (otomatis pilih tanggal di $prevStart) -->
                    <?php if ($isPrevDisabled): ?>
                        <div class="p-2 text-gray-300 bg-gray-50 rounded shadow-sm cursor-not-allowed flex-shrink-0 flex items-center justify-center">
                            <i class="fas fa-chevron-left"></i>
                        </div>
                    <?php else: ?>
                        <a href="?tanggal=<?= $prevStart ?><?= $queryPoli ?><?= $queryReservasi ?>&start=<?= $prevStart ?>" class="p-2 bg-white text-gray-600 rounded shadow-sm hover:bg-primary-100 hover:text-primary-700 transition flex-shrink-0 flex items-center justify-center">
                            <i class="fas fa-chevron-left"></i>
                        </a>
                    <?php endif; ?>

                    <!-- Grid Tanggal -->
                    <div class="date-filter grid grid-cols-7 gap-2 flex-1">
                        <?php foreach ($daftarTanggal as $t): ?>
                            <a href="?tanggal=<?= e($t['tanggal']) ?><?= $queryPoli ?><?= $queryReservasi ?>&start=<?= $startDate ?>" class="<?= $t['tanggal'] === $tanggalDipilih ? 'bg-primary-500 text-white shadow-md' : 'bg-white text-gray-700 hover:bg-gray-50' ?> rounded flex flex-col items-center justify-center py-2 text-sm transition-colors border border-gray-100">
                                <span class="day text-xs font-medium"><?= e($t['hari']) ?></span>
                                <span class="date font-bold text-lg leading-none mt-1"><?= (int) $t['angka'] ?></span>
                            </a>
                        <?php endforeach; ?>
                    </div>

                    <!-- Tombol Next (otomatis pilih tanggal di $nextStart) -->
                    <a href="?tanggal=<?= $nextStart ?><?= $queryPoli ?><?= $queryReservasi ?>&start=<?= $nextStart ?>" class="p-2 bg-white text-gray-600 rounded shadow-sm hover:bg-primary-100 hover:text-primary-700 transition flex-shrink-0 flex items-center justify-center">
                        <i class="fas fa-chevron-right"></i>
                    </a>
                </div>

                <p class="date text-primary-700 font-medium my-3"><?= e($labelTanggal) ?></p>

                <div class="schedule md:grid md:grid-cols-3 md:gap-3">
                    <?php if (!$jadwal): ?>
                        <div class="bg-neutral-primary-soft w-full p-6 rounded-base text-sm text-gray-500 md:col-span-3">
                            Belum ada jadwal yang tersedia untuk tanggal ini.
                        </div>
                    <?php else: ?>
                        <?php foreach ($jadwal as $j): ?>
                            <div class="bg-neutral-primary-soft w-full p-6 rounded-base flex flex-col gap-4 mb-4 md:mb-0">
                                <div class="flex gap-3">
                                    <div class="icon w-12 h-12 rounded-full bg-primary-100 flex justify-center items-center">
                                        <i class="fas fa-calendar-alt text-primary text-2xl"></i>
                                    </div>
                                    <div class="desc flex-1">
                                        <h6 class="font-bold"><?= e($j['poli']) ?></h6>
                                        <p class="doctor-name text-sm"><?= e($j['dokter'] ?? 'Dokter akan ditentukan') ?></p>
                                        <p class="date text-sm"><?= e($j['tanggal_pendek']) ?>. <?= e($j['jam']) ?></p>
                                    </div>
                                    <?php if ($j['penuh']): ?>
                                        <div class="status-badge">
                                            <span class="bg-danger-soft text-fg-danger text-xs font-medium px-2 py-1 rounded">Penuh</span>
                                        </div>
                                    <?php endif; ?>
                                </div>
                                <?php if ($modeReschedule && (int) $j['id'] === $jadwalSaatIniId): ?>
                                    <span class="action-link text-gray-500 bg-neutral-secondary-medium box-border border border-default-medium shadow-xs font-medium text-center rounded-full text-sm px-4 py-2.5 cursor-default">
                                        Jadwal saat ini
                                    </span>
                                <?php elseif ($j['penuh']): ?>
                                    <span class="action-link text-gray-300 bg-neutral-secondary-medium box-border border border-default-medium shadow-xs font-medium text-center rounded-full text-sm px-4 py-2.5">
                                        Kuota Penuh
                                    </span>
                                <?php elseif ($modeReschedule): ?>
                                    <button type="button"
                                        data-api-click
                                        data-api-endpoint="/api/pasien/reservasi.php"
                                        data-api-payload='{"action":"reschedule","reservasi_id":<?= $reservasiId ?>,"jadwal_baru_id":<?= (int) $j['id'] ?>}'
                                        data-api-redirect="/users/reservasi/detail-reservasi.php?id=<?= $reservasiId ?>"
                                        class="action-link text-page text-center rounded-full text-sm px-4 py-2.5 bg-primary-500 hover:bg-primary-700">
                                        <span class="font-medium">Ubah Jadwal</span>
                                    </button>
                                <?php else: ?>
                                    <a href="./reservasi/form-reservasi.php?jadwal_id=<?= (int) $j['id'] ?>" class="action-link text-page text-center rounded-full text-sm px-4 py-2.5 bg-primary-500 hover:bg-primary-700">
                                        <span class="font-medium">Reservasi</span>
                                    </a>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>

                <?php endif; ?>
            </section>
        </main>
    </div>

    <script src="./../assets/js/app.js"></script>
    <?php require __DIR__ . '/components/api-script.php'; ?>
    <script src="./../node_modules/flowbite/dist/flowbite.min.js"></script>
    <script src="./../assets/js/flowbite-init.js"></script>
</body>

</html>