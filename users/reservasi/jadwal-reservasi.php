<?php
require_once __DIR__ . '/../../config/bootstrap.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../services/_load.php';
require_once __DIR__ . '/../../middleware/check-role.php';
check_role('pasien');

$page_title = $page_title ?? 'Jadwal Dokter';
$page_description = "Cek ketersediaan jadwal praktik dokter dan pilih waktu kunjungan Anda.";
$back_url = $back_url ?? './../index.php';
$breadcrumbs = $breadcrumbs ?? [
    ['label' => $page_title]
];

date_default_timezone_set('Asia/Jakarta');

$today = new DateTime('today');

$month = isset($_GET['m']) ? max(1, min(12, (int)$_GET['m'])) : (int)$today->format('n');
$year  = isset($_GET['y']) ? (int)$_GET['y'] : (int)$today->format('Y');

$doctorId   = isset($_GET['dokter_id']) && ctype_digit((string) $_GET['dokter_id']) ? (int) $_GET['dokter_id'] : 0;
$scheduleId = isset($_GET['jadwal_id']) && ctype_digit((string) $_GET['jadwal_id']) ? (int) $_GET['jadwal_id'] : 0;

// Daftar tanggal penuh dari kalender (sudah dihitung dari $kalender di bawah)
$fullQuotaDates = [];

$prevMonth = $month === 1 ? 12 : $month - 1;
$prevYear  = $month === 1 ? $year - 1 : $year;
$nextMonth = $month === 12 ? 1 : $month + 1;
$nextYear  = $month === 12 ? $year + 1 : $year;

$daysInMonth     = cal_days_in_month(CAL_GREGORIAN, $month, $year);
$prevMonthDays   = cal_days_in_month(CAL_GREGORIAN, $prevMonth, $prevYear);
$firstDayOfMonth = (int)date('w', strtotime(sprintf('%04d-%02d-01', $year, $month)));

$bulanIndo = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
$monthName = $bulanIndo[$month - 1];

$selectedDateStr = isset($_GET['tanggal']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $_GET['tanggal'])
    ? (string) $_GET['tanggal']
    : '';

$kalender = QueryPasienJadwal::kalender($month, $year, $doctorId);

// Tentukan tanggal yang dipilih: dari URL (format lengkap YYYY-MM-DD) atau tanggal pertama yang tersedia.
if ($selectedDateStr === '') {
    $firstKey = array_key_first($kalender);
    $selectedDateStr = $firstKey ? sprintf('%04d-%02d-%02d', $year, $month, (int) $firstKey) : '';
}
$selectedDate = $selectedDateStr ? (int) date('j', strtotime($selectedDateStr)) : 0;

$fullQuotaDate = [];
foreach ($kalender as $hari => $status) {
    if ($status === 'penuh') $fullQuotaDate[] = (int) $hari;
}

// Slot pada tanggal terpilih (difilter per dokter bila datang dari kartu beranda).
$jadwalTanggal = $selectedDateStr !== ''
    ? QueryPasienJadwal::daftar($selectedDateStr, 0, $doctorId)
    : [];

// Slot yang sudah dipilih lewat URL (mis. kembali dari halaman form).
$jadwalTerpilih = null;
foreach ($jadwalTanggal as $slot) {
    if ((int) $slot['id'] === $scheduleId) {
        $jadwalTerpilih = $slot;
        break;
    }
}
if ($jadwalTerpilih === null && $scheduleId > 0) {
    // Slot tidak lagi tersedia: jangan diam-diam memilih slot lain.
    $scheduleId = 0;
}
$kuotaTersedia = $jadwalTerpilih ? (int) $jadwalTerpilih['sisa_kuota'] : 0;

$dokterProfil = $doctorId > 0 ? QueryPasienDokter::profil($doctorId) : null;

$dokterNama = trim((string) ($dokterProfil['nama'] ?? $jadwalTerpilih['dokter'] ?? ''));
if ($dokterNama === '') {
    $dokterNama = 'Dokter akan ditentukan';
}
$dokterPoli = trim((string) ($dokterProfil['poli'] ?? $jadwalTerpilih['poli'] ?? 'Poli'));
if ($dokterPoli === '') {
    $dokterPoli = 'Poli';
}
$dokterDeskripsi = trim((string) ($dokterProfil['deskripsi'] ?? ''));

$apakahLogin = isset($_SESSION['user_id'], $_SESSION['role']);
$namaPasien  = null;

if ($apakahLogin) {
    require_once __DIR__ . '/../../middleware/check-role.php';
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
    <link rel="stylesheet" href="./../../assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css">
</head>

<body class="bg-gray-100 antialiased text-gray-800">
    <div class="w-full mx-auto min-h-screen bg-page flex flex-col shadow-xl">

        <?php require_once __DIR__ . "/../components/header.php" ?>

        <main class="px-5 md:px-20 py-6 overflow-y-auto">
            <div class="max-w-6xl mx-auto grid grid-cols-1 md:grid-cols-12 gap-8 md:gap-12 items-start">

                <!-- Profile doctor -->
                <div class="md:col-span-5 flex flex-col">
                    <section class="flex gap-4 justify-between items-start">
                        <div class="flex-1 pt-1">
                            <div class="flex items-center gap-2 text-primary font-medium text-sm mb-2">
                                <i class="fas fa-calendar-alt"></i>
                                <span>Jadwal Pengobatan</span>
                            </div>
                            <h1 class="text-2xl md:text-3xl font-bold text-gray-900 leading-tight"><?= e($dokterNama) ?></h1>
                            <p class="mt-3 text-sm text-gray-500 leading-relaxed pr-2">
                                Dokter praktik di <?= e($dokterPoli) ?>. Jadwal praktik lihat kalender di bawah.
                            </p>
                            <?php if ($dokterDeskripsi !== ''): ?>
                                <p class="mt-2 text-sm text-gray-600 leading-relaxed pr-2 whitespace-pre-line"><?= e($dokterDeskripsi) ?></p>
                            <?php endif; ?>
                            <?php if ($doctorId > 0 && $jadwalTerpilih === null): ?>
                                <p class="mt-3 text-sm font-medium text-amber-600">Belum ada jadwal tersedia untuk dokter ini.</p>
                            <?php endif; ?>
                        </div>

                        <div class="w-2/5 aspect-[3/4] bg-primary-100 rounded-xl overflow-hidden relative shrink-0">
                            <img src="./../../assets/img/doc-pic-reserv.png" alt="<?= e($dokterNama) ?>" class="absolute inset-0 w-full h-full object-cover">
                        </div>
                    </section>
                </div>

                <!-- Date -->
                <section class="md:col-span-7 bg-white rounded-3xl px-4 md:px-6 pt-5 pb-8 shadow-[0_4px_20px_rgba(0,0,0,0.03)] border border-gray-100">
                    <div class="flex justify-between items-center mb-6">
                        <h2 class="font-bold text-sm md:text-base text-gray-900">Pilih Tanggal</h2>
                        <div class="flex items-center gap-2">
                            <a href="?m=<?= $prevMonth ?>&y=<?= $prevYear ?>&dokter_id=<?= urlencode($doctorId) ?>&jadwal_id=<?= urlencode($scheduleId) ?>"
                                aria-label="Bulan Sebelumnya"
                                class="w-8 h-8 rounded-lg bg-gray-50 border border-gray-200 text-gray-600 hover:bg-primary-50 hover:text-primary-600 flex items-center justify-center transition-colors">
                                <i class="fas fa-chevron-left text-xs"></i>
                            </a>
                            <span class="bg-primary-50 text-primary-700 px-4 py-1.5 rounded text-xs font-semibold min-w-[115px] text-center">
                                <?= $monthName ?> <?= $year ?>
                            </span>
                            <a href="?m=<?= $nextMonth ?>&y=<?= $nextYear ?>&dokter_id=<?= urlencode($doctorId) ?>&jadwal_id=<?= urlencode($scheduleId) ?>"
                                aria-label="Bulan Berikutnya"
                                class="w-8 h-8 rounded-lg bg-gray-50 border border-gray-200 text-gray-600 hover:bg-primary-50 hover:text-primary-600 flex items-center justify-center transition-colors">
                                <i class="fas fa-chevron-right text-xs"></i>
                            </a>
                        </div>
                    </div>

                    <!-- Kalender -->
                    <div class="pt-2">
                        <!-- Grid Header Hari -->
                        <div class="grid grid-cols-7 mb-4 text-center text-sm font-medium text-gray-500">
                            <div>Min</div>
                            <div>Sen</div>
                            <div>Sel</div>
                            <div>Rab</div>
                            <div>Kam</div>
                            <div>Jum</div>
                            <div>Sab</div>
                        </div>

                        <!-- Grid Tanggal -->
                        <div class="grid grid-cols-7 gap-y-4 text-center">
                            <?php
                            for ($i = $firstDayOfMonth - 1; $i >= 0; $i--) {
                                $day = $prevMonthDays - $i;
                                echo "<div class='text-sm text-gray-300 font-medium py-2'>$day</div>";
                            }

                            for ($day = 1; $day <= $daysInMonth; $day++) {
                                $dayFormatted = sprintf("%02d", $day);
                                $dateStr = sprintf('%04d-%02d-%02d', $year, $month, $day);
                                $status = $kalender[$day] ?? null;
                                $isSelected = ($dateStr === $selectedDateStr);
                                $isFullQuota = in_array($day, $fullQuotaDate, true);

                                $wrapperClass = "flex flex-col items-center justify-center";
                                $textClass = "text-sm font-medium py-1.5 px-2 w-8 h-8 flex items-center justify-center transition-colors";
                                $dotIndicator = "";

                                if ($status === null) {
                                    $wrapperClass .= " cursor-not-allowed";
                                    $textClass .= " text-gray-300";
                                } else {
                                    if ($isSelected) {
                                        $textClass .= " bg-primary-600 text-white rounded shadow-md";
                                    } elseif ($isFullQuota) {
                                        $textClass .= " text-gray-400 bg-gray-100 rounded line-through";
                                    } else {
                                        $textClass .= " text-gray-900 hover:bg-gray-100 rounded cursor-pointer";
                                    }
                                }

                                if ($isFullQuota) {
                                    $dotIndicator = "<div class='w-1.5 h-1.5 bg-red-600 rounded-full mt-1'></div>";
                                }

                                $dateHref = '?tanggal=' . urlencode($dateStr)
                                    . '&m=' . $month . '&y=' . $year
                                    . '&dokter_id=' . urlencode((string) $doctorId);

                                echo "<div class='$wrapperClass'>";
                                if ($status !== null && !$isFullQuota) {
                                    echo "<a href='$dateHref' class='date-btn $textClass' data-date='$dateStr'>$dayFormatted</a>";
                                } else {
                                    echo "<span class='$textClass'>$dayFormatted</span>";
                                }
                                echo $dotIndicator;
                                echo "</div>";
                            }

                            $totalCells = $firstDayOfMonth + $daysInMonth;
                            $remainingCells = (7 - ($totalCells % 7)) % 7;

                            for ($day = 1; $day <= $remainingCells; $day++) {
                                $dayFormatted = sprintf("%02d", $day);
                                echo "<div class='flex flex-col items-center justify-center'><span class='text-sm text-gray-300 font-medium w-8 h-8 flex items-center justify-center'>$dayFormatted</span></div>";
                            }
                            ?>
                        </div>

                        <div class="flex items-center justify-center mt-8 mb-5">
                            <div class="flex items-center gap-6">
                                <div class="flex items-center gap-2">
                                    <div class="w-3 h-3 bg-red-600 rounded-full"></div>
                                    <span class="text-xs font-medium text-gray-500">Kuota penuh</span>
                                </div>
                                <div class="flex items-center gap-2">
                                    <div class="w-3 h-3 bg-primary rounded-sm"></div>
                                    <span class="text-xs font-medium text-gray-500">Dipilih</span>
                                </div>
                            </div>
                        </div>

                        <!-- Pilih Jam / Slot -->
                        <div class="mt-2 border-t border-gray-100 pt-5">
                            <div class="flex items-center justify-between mb-3">
                                <h2 class="font-bold text-sm md:text-base text-gray-900">Pilih Jam</h2>
                                <?php if ($selectedDateStr !== ''): ?>
                                    <span class="text-xs text-gray-500"><?= e(FormatPasien::tanggalPendek($selectedDateStr)) ?></span>
                                <?php endif; ?>
                            </div>

                            <?php if ($selectedDateStr === ''): ?>
                                <p class="text-sm text-gray-500">Pilih tanggal terlebih dahulu.</p>
                            <?php elseif (!$jadwalTanggal): ?>
                                <p class="text-sm text-gray-500">Belum ada slot yang tersedia pada tanggal ini.</p>
                            <?php else: ?>
                                <div class="grid grid-cols-2 sm:grid-cols-3 gap-2">
                                    <?php foreach ($jadwalTanggal as $slot): ?>
                                        <?php
                                        $penuh       = (int) $slot['sisa_kuota'] <= 0;
                                        $aktif       = $jadwalTerpilih !== null && (int) $slot['id'] === (int) $jadwalTerpilih['id'];
                                        $kelasSlot   = $aktif
                                            ? 'bg-primary text-white border-primary shadow-md'
                                            : ($penuh
                                                ? 'bg-gray-100 text-gray-400 border-gray-200 cursor-not-allowed'
                                                : 'bg-white text-gray-800 border-gray-200 hover:border-primary hover:text-primary cursor-pointer');
                                        ?>
                                        <button type="button"
                                            class="slot-btn rounded-xl border px-3 py-2.5 text-left transition-colors <?= $kelasSlot ?>"
                                            data-jadwal-id="<?= (int) $slot['id'] ?>"
                                            data-penuh="<?= $penuh ? '1' : '0' ?>"
                                            <?= $penuh ? 'disabled' : '' ?>>
                                            <span class="block text-sm font-bold"><?= e(FormatPasien::jam($slot['jam_mulai'])) ?></span>
                                            <span class="block text-[11px] <?= $aktif ? 'text-white/80' : 'text-gray-500' ?>">
                                                <?= e($slot['dokter'] ?? 'Dokter akan ditentukan') ?>
                                            </span>
                                            <?php if ($penuh): ?>
                                                <span class="block text-[10px] font-semibold mt-0.5">Sudah terisi</span>
                                            <?php endif; ?>
                                        </button>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </div>

                        <form id="reservation-form" action="./form-reservasi.php" method="GET" class="mt-5">
                            <input type="hidden" name="dokter_id" value="<?= htmlspecialchars((string) $doctorId) ?>">
                            <input type="hidden" name="jadwal_id" id="input-jadwal" value="<?= $jadwalTerpilih ? (int) $jadwalTerpilih['id'] : 0 ?>">
                            <input type="hidden" name="tanggal" id="input-tanggal" value="<?= htmlspecialchars($selectedDateStr) ?>" required>

                            <button type="submit" id="submit-reservasi-btn"
                                <?= ($jadwalTerpilih !== null && $kuotaTersedia > 0) ? '' : 'disabled' ?>
                                class="w-full py-2.5 block bg-primary hover:bg-primary-700 disabled:bg-gray-300 disabled:cursor-not-allowed text-white text-center font-semibold rounded-full shadow-lg transition-colors cursor-pointer">
                                Reservasi
                            </button>
                        </form>
                    </div>
                </section>

            </div>
        </main>
    </div>
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const slotButtons = Array.from(document.querySelectorAll('.slot-btn'));
            const inputJadwal = document.getElementById('input-jadwal');
            const submitBtn = document.getElementById('submit-reservasi-btn');
            const reservationForm = document.getElementById('reservation-form');
            const kelasAktif = ['bg-primary', 'text-white', 'border-primary', 'shadow-md'];
            const kelasIdle = ['bg-white', 'text-gray-800', 'border-gray-200', 'hover:border-primary', 'hover:text-primary'];

            function tandaiSlot(btn) {
                slotButtons.forEach(item => {
                    item.classList.remove(...kelasAktif);
                    item.classList.add(...kelasIdle);
                });
                btn.classList.remove(...kelasIdle);
                btn.classList.add(...kelasAktif);
                inputJadwal.value = btn.dataset.jadwalId;
                submitBtn.disabled = false;
            }

            slotButtons.forEach(btn => {
                if (btn.disabled) return;
                if (btn.dataset.jadwalId === inputJadwal.value) {
                    btn.classList.remove(...kelasIdle);
                    btn.classList.add(...kelasAktif);
                }
                btn.addEventListener('click', () => tandaiSlot(btn));
            });

            reservationForm.addEventListener('submit', (e) => {
                if (!inputJadwal.value || inputJadwal.value === '0') {
                    e.preventDefault();
                    alert('Silakan pilih jam pemeriksaan terlebih dahulu.');
                }
            });
        });
    </script>
    <script src="./../../node_modules/flowbite/dist/flowbite.min.js"></script>
    <script src="./../../assets/js/flowbite-init.js"></script>
</body>

</html>