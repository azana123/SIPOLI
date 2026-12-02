<?php
$dokterIdFormPeriksa = (int) ($_SESSION['profil_id'] ?? 0);
$periksaAntreanId    = isset($_GET['periksa_antrean_id']) && ctype_digit((string) $_GET['periksa_antrean_id']) ? (int) $_GET['periksa_antrean_id'] : null;
$redirectBackPeriksa = basename($_SERVER['PHP_SELF'] ?? 'dashboard.php');

$pasienPeriksa = null;
$katalogObat   = [];

if (isset($pdo) && $periksaAntreanId !== null && $dokterIdFormPeriksa > 0) {
    try {
        $stmtMulai = QueryDokterFormPeriksa::mulai([
            ':dok_id' => $dokterIdFormPeriksa,
            ':id'     => $periksaAntreanId,
        ]);

        $stmtRsvHadir = QueryDokterFormPeriksa::rsvHadir([':id' => $periksaAntreanId]);

        $stmtDataAnt = QueryDokterFormPeriksa::dataAnt([':id' => $periksaAntreanId]);
        $pasienPeriksa = $stmtDataAnt->fetch();

        $katalogObat = QueryDokterFormPeriksa::katalogObat();

    } catch (PDOException $e) {
        $pasienPeriksa = null;
        error_log('[dokter-load-periksa-gigi] ' . $e->getMessage());
    }
}

$isPeriksaOpen = !empty($pasienPeriksa);
$draftData     = $isPeriksaOpen ? ($_SESSION['draft_pemeriksaan'][(int) $pasienPeriksa['antrean_id']] ?? []) : [];
?>
<!-- Modal Mulai Pemeriksaan Pasien (Poli Gigi) -->
<div id="modal-pemeriksaan" data-modal-backdrop="static" tabindex="-1" aria-hidden="<?= $isPeriksaOpen ? 'false' : 'true' ?>" class="<?= $isPeriksaOpen ? 'flex bg-gray-900/50' : 'hidden' ?> overflow-y-auto overflow-x-hidden fixed top-0 right-0 left-0 z-50 justify-center items-center w-full md:inset-0 h-[calc(100%-1rem)] max-h-full">
    <div class="relative p-4 w-full max-w-3xl max-h-full">
        <!-- Modal Content -->
        <div class="relative bg-white rounded shadow-xl border border-gray-100 flex flex-col max-h-[90vh]">

            <!-- Modal Header -->
            <div class="flex items-start justify-between p-6 shrink-0 pb-4">
                <div>
                    <h3 class="text-2xl font-bold text-gray-900">
                        Pemeriksaan Gigi
                    </h3>
                    <p class="text-base text-gray-500 mt-1">
                        Catat keluhan gigi, diagnosa, prosedur, dan resep obat bila diperlukan.
                    </p>
                </div>
                <a href="<?= htmlspecialchars($redirectBackPeriksa, ENT_QUOTES, 'UTF-8') ?>" class="text-gray-500 bg-transparent hover:bg-gray-100 rounded text-sm w-8 h-8 inline-flex justify-center items-center transition-colors">
                    <svg class="w-4 h-4" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 14 14">
                        <path stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="m1 1 6 6m0 0 6 6M7 7l6-6M7 7l-6 6" />
                    </svg>
                    <span class="sr-only">Tutup modal</span>
                </a>
            </div>

            <?php if ($pasienPeriksa): ?>
                <?php
                $lblCivPeriksa = ($pasienPeriksa['status_civitas'] === 'mahasiswa') ? 'NIM' : 'NIP';
                $jamPeriksaFmt = !empty($pasienPeriksa['jam_mulai'])
                    ? str_replace(':', '.', substr($pasienPeriksa['jam_mulai'], 0, 5)) . ' WIB'
                    : date('H.i', strtotime($pasienPeriksa['waktu_daftar'])) . ' WIB';
                ?>
                <!-- Modal Body (Scrollable Form) -->
                <form action="" method="POST" data-api-endpoint="/api/dokter/pemeriksaan.php" class="overflow-y-auto">
                    <input type="hidden" name="antrean_id" value="<?= (int) $pasienPeriksa['antrean_id'] ?>">

                    <div class="px-6 pb-6 space-y-6">

                        <!-- Box Info Pasien -->
                        <div class="p-4 bg-page border border-primary-100 rounded flex flex-col md:flex-row md:items-start justify-between gap-4">
                            <div>
                                <div class="flex items-center gap-2 mb-1.5">
                                    <h4 class="text-base font-bold text-primary"><?= e($pasienPeriksa['nama_pasien']) ?></h4>
                                    <span class="text-sm text-gray-500">&bull; <?= $lblCivPeriksa ?> <?= e($pasienPeriksa['nim_nip']) ?> &bull; <span class="capitalize"><?= e($pasienPeriksa['status_civitas']) ?></span></span>
                                </div>
                                <p class="text-sm text-gray-600 mb-0.5">
                                    Antrean #<?= (int) $pasienPeriksa['no_antrean'] ?>: <span class="font-bold text-gray-900"><?= e($jamPeriksaFmt) ?></span> | <?= e($pasienPeriksa['nama_poli']) ?>
                                </p>
                                <p class="text-sm text-gray-600">
                                    Keluhan awal: <span class="font-bold text-primary"><?= e($pasienPeriksa['keluhan_awal'] ?: 'Walk-in / Pemeriksaan langsung') ?></span>
                                </p>
                                <?php if (!empty($pasienPeriksa['riwayat_alergi'])): ?>
                                    <p class="text-xs font-bold text-red-700 bg-red-50 px-2.5 py-1 rounded mt-2 inline-block">
                                        Riwayat Alergi: <?= e($pasienPeriksa['riwayat_alergi']) ?>
                                    </p>
                                <?php endif; ?>
                            </div>
                            <div class="shrink-0">
                                <span class="inline-flex items-center px-2.5 py-1 text-primary-700 text-xs font-semibold rounded bg-primary-100">
                                    Sedang Diperiksa
                                </span>
                            </div>
                        </div>

                        <!-- Keluhan & Anamnesis Gigi -->
                        <div>
                            <h5 class="text-base font-bold text-gray-900 mb-3">Keluhan &amp; Anamnesis Gigi</h5>
                            <div>
                                <label for="keluhan_gigi" class="block mb-2 text-sm font-medium text-gray-600">Keluhan Utama</label>
                                <textarea id="keluhan_gigi" name="keluhan_gigi" rows="3" placeholder="Contoh: Gigi belakang kanan sakit saat diminum dingin..." class="bg-white border border-gray-200 text-gray-900 text-base rounded focus:ring-primary-500 focus:border-primary-500 block w-full p-4 placeholder-gray-400" required><?= e($draftData['keluhan_gigi'] ?? '') ?></textarea>
                            </div>
                            <div class="mt-4">
                                <label for="anamnesis_gigi" class="block mb-2 text-sm font-medium text-gray-600">Anamnesis Gigi (opsional)</label>
                                <textarea id="anamnesis_gigi" name="anamnesis_gigi" rows="3" placeholder="Contoh: Riwayat penambangan 2 tahun lalu, tidak ada alergi obat..." class="bg-white border border-gray-200 text-gray-900 text-base rounded focus:ring-primary-500 focus:border-primary-500 block w-full p-4 placeholder-gray-400"><?= e($draftData['anamnesis_gigi'] ?? '') ?></textarea>
                            </div>
                        </div>

                        <!-- Diagnosis Medis Gigi -->
                        <div>
                            <label for="diagnosis_gigi" class="block mb-2 text-base font-bold text-gray-900">Diagnosis Gigi *</label>
                            <input type="text" id="diagnosis_gigi" name="diagnosis_gigi" value="<?= e($draftData['diagnosis_gigi'] ?? '') ?>" placeholder="Contoh: Karies profunda, Gingivitis..." class="bg-white border border-gray-200 text-gray-900 text-base rounded focus:ring-primary-500 focus:border-primary-500 block w-full p-4 placeholder-gray-400" required>
                        </div>

                        <!-- Prosedur Gigi -->
                        <div>
                            <label for="prosedur_gigi" class="block mb-2 text-sm font-medium text-gray-600">Prosedur Gigi (opsional)</label>
                            <input type="text" id="prosedur_gigi" name="prosedur_gigi" value="<?= e($draftData['prosedur_gigi'] ?? '') ?>" placeholder="Contoh: Penambangan, Ekstraksi, Pencabangan..." class="bg-white border border-gray-200 text-gray-900 text-sm rounded focus:ring-primary-500 focus:border-primary-500 block w-full p-3 placeholder-gray-400">
                        </div>

                        <!-- Tindak Lanjut -->
                        <div>
                            <label for="tindak_lanjut_gigi" class="block mb-2 text-sm font-bold text-gray-900">Tindak Lanjut (opsional)</label>
                            <input type="text" id="tindak_lanjut_gigi" name="tindak_lanjut_gigi" value="<?= e($draftData['tindak_lanjut_gigi'] ?? '') ?>" placeholder="Contoh: Kontrol 1 minggu..." class="bg-white border border-gray-200 text-gray-900 text-sm rounded focus:ring-primary-500 focus:border-primary-500 block w-full p-3 placeholder-gray-400">
                        </div>

                        <?php require __DIR__ . '/resep-obat-fields.php'; ?>

                    </div>

                    <!-- Modal Footer -->
                    <div class="flex items-center justify-between p-6 border-t border-gray-100 shrink-0 bg-white">
                        <span class="text-sm text-gray-500 font-bold">* Wajib diisi</span>
                        <div class="flex items-center gap-3">
                            <a href="<?= htmlspecialchars($redirectBackPeriksa, ENT_QUOTES, 'UTF-8') ?>" class="px-6 py-2.5 text-sm font-bold text-gray-700 bg-white border border-gray-300 rounded hover:bg-gray-50 transition-colors cursor-pointer">
                                Tutup
                            </a>
                            <button type="submit" name="action_pemeriksaan" value="draft" formnovalidate class="px-6 py-2.5 text-sm font-bold text-primary-700 bg-primary-50 border border-primary-600 hover:bg-primary-100 rounded transition-colors cursor-pointer">
                                Simpan Draf
                            </button>
                            <button type="submit" name="action_pemeriksaan" value="selesai" class="px-6 py-2.5 text-sm font-bold text-white bg-primary hover:bg-primary-700 rounded transition-colors cursor-pointer">
                                Selesaikan Pemeriksaan
                            </button>
                        </div>
                    </div>
                </form>
            <?php endif; ?>

        </div>
    </div>
</div>
