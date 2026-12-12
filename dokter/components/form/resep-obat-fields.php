<?php
/**
 * Blok resep obat untuk form pemeriksaan dokter.
 * Dipakai oleh form poli umum, gigi, dan konseling.
 *
 * Variabel yang dibutuhkan: $katalogObat (array dari QueryDokterFormPeriksa).
 */
$katalogObat = $katalogObat ?? [];
?>
<!-- Grup Resep Obat -->
<div class="p-5 bg-gray-50/50 border border-gray-200 rounded">
    <div class="flex flex-col md:flex-row md:items-start justify-between gap-2 mb-4">
        <div>
            <h5 class="text-base font-bold text-gray-900">Resep obat (opsional)</h5>
            <p class="text-sm text-gray-500">
                Pilih obat dari katalog klinik atau tulis obat luar yang tidak tersedia di katalog.
                Stok baru dipotong saat admin menyerahkan obat.
            </p>
        </div>
        <span class="inline-flex items-center px-2.5 py-1 text-xs font-semibold text-primary-700 bg-primary-50 border border-primary-100 rounded-base shrink-0">
            Bisa obat katalog &amp; obat luar
        </span>
    </div>

    <div id="container-resep-obat" class="space-y-4">
        <div class="card-obat p-5 bg-page border border-primary-100 rounded space-y-4">
            <div class="header-obat flex items-center justify-between gap-3">
                <h4 class="judul-item-obat text-base font-bold text-gray-900">Obat 1</h4>
                <span class="text-xs text-gray-500 text-right">Stok 0 tetap bisa diresepkan dan akan masuk resep luar</span>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-12 gap-4">
                <div class="md:col-span-4">
                    <label class="block mb-2 text-sm font-medium text-gray-700">Jenis obat</label>
                    <select name="jenis_obat[]" onchange="toggleJenisObat(this)" class="jenis-obat bg-white border border-gray-300 text-gray-900 text-sm rounded focus:ring-primary-500 focus:border-primary-500 block w-full p-2.5">
                        <option value="katalog">Obat katalog klinik</option>
                        <option value="luar">Obat luar (tidak ada di katalog)</option>
                    </select>
                </div>

                <div class="obat-katalog-fields md:col-span-8">
                    <div class="space-y-4">
                        <div>
                            <label class="block mb-2 text-sm font-medium text-gray-700">Nama obat katalog</label>
                            <select name="obat_id[]" onchange="updateInfoKatalogObat(this)" class="select-obat bg-white border border-gray-300 text-gray-900 text-sm rounded focus:ring-primary-500 focus:border-primary-500 block w-full p-2.5">
                                <option value="">-- Tanpa obat / Pilih obat --</option>
                                <?php foreach ($katalogObat as $ob): ?>
                                    <?php
                                    $obStok    = (int) ($ob['stok'] ?? 0);
                                    $obExpired = in_array($ob['is_expired'] ?? false, [true, 't', '1', 1], true);
                                    $obSuffix  = $obExpired ? ' — kadaluarsa' : ($obStok <= 0 ? ' — stok habis' : '');
                                    ?>
                                    <option value="<?= (int) $ob['id'] ?>"
                                            data-bentuk="<?= e(ucfirst((string) $ob['bentuk'])) ?>"
                                            data-satuan="<?= e(ucfirst((string) $ob['satuan'])) ?>"
                                            data-stok="<?= $obStok ?>"
                                            data-expired="<?= $obExpired ? '1' : '0' ?>">
                                        <?= e($ob['nama_obat']) ?> (<?= e($ob['kode_obat']) ?>)<?= e($obSuffix) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                            <div>
                                <label class="block mb-2 text-sm font-medium text-gray-700">Bentuk</label>
                                <div class="info-bentuk p-2.5 bg-cyan-50/70 border border-cyan-100/60 text-center text-sm font-medium text-gray-600 rounded">&mdash;</div>
                            </div>

                            <div>
                                <label class="block mb-2 text-sm font-medium text-gray-700">Satuan</label>
                                <div class="info-satuan p-2.5 bg-cyan-50/70 border border-cyan-100/60 text-center text-sm font-medium text-gray-600 rounded">&mdash;</div>
                            </div>

                            <div>
                                <label class="block mb-2 text-sm font-medium text-gray-700">Stok klinik</label>
                                <div class="info-stok p-2.5 bg-cyan-50/70 border border-cyan-100/60 text-center text-sm font-bold text-primary-700 rounded">&mdash;</div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="obat-luar-fields md:col-span-8 hidden">
                    <div class="grid grid-cols-1 md:grid-cols-12 gap-4">
                        <div class="md:col-span-8">
                            <label class="block mb-2 text-sm font-medium text-gray-700">Nama obat luar</label>
                            <input type="text" name="nama_obat_luar[]" maxlength="150" placeholder="Contoh: Salbutamol inhaler 100 mcg" class="input-obat-luar bg-white border border-gray-300 text-gray-900 text-sm rounded focus:ring-primary-500 focus:border-primary-500 block w-full p-2.5">
                        </div>
                        <div class="md:col-span-4">
                            <label class="block mb-2 text-sm font-medium text-gray-700">Satuan obat luar</label>
                            <input type="text" name="satuan_luar[]" maxlength="20" placeholder="Contoh: botol / tablet" class="input-obat-luar bg-white border border-gray-300 text-gray-900 text-sm rounded focus:ring-primary-500 focus:border-primary-500 block w-full p-2.5">
                        </div>
                    </div>
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div>
                    <label class="block mb-2 text-sm font-medium text-gray-700">Jumlah</label>
                    <input type="number" min="1" name="jumlah[]" placeholder="Contoh: 1" class="bg-white border border-gray-300 text-gray-900 text-sm rounded focus:ring-primary-500 focus:border-primary-500 block w-full p-2.5">
                </div>
                <div>
                    <label class="block mb-2 text-sm font-medium text-gray-700">Dosis</label>
                    <input type="text" name="dosis[]" placeholder="Contoh: 3x1" class="bg-white border border-gray-300 text-gray-900 text-sm rounded focus:ring-primary-500 focus:border-primary-500 block w-full p-2.5">
                </div>
                <div>
                    <label class="block mb-2 text-sm font-medium text-gray-700">Aturan pakai</label>
                    <input type="text" name="aturan[]" placeholder="Contoh: Sesudah makan" class="bg-white border border-gray-300 text-gray-900 text-sm rounded focus:ring-primary-500 focus:border-primary-500 block w-full p-2.5">
                </div>
            </div>

            <div>
                <label class="block mb-2 text-sm font-medium text-gray-700">Catatan item (opsional)</label>
                <input type="text" name="catatan[]" placeholder="Tambahkan catatan khusus untuk obat ini..." class="bg-white border border-gray-300 text-gray-900 text-sm rounded focus:ring-primary-500 focus:border-primary-500 block w-full p-2.5">
            </div>
        </div>
    </div>

    <button type="button" onclick="tambahBarisObatDokter()" class="mt-4 border border-gray-300 text-primary bg-white hover:bg-gray-50 rounded-base px-3.5 py-1.5 text-xs font-semibold transition-colors shadow-sm cursor-pointer inline-flex items-center">
        <svg xmlns="http://www.w3.org/2000/svg" height="20px" viewBox="0 -960 960 960" width="20px" fill="#0f7485" class="mr-1">
            <path d="M440-440H200v-80h240v-240h80v240h240v80H520v240h-80v-240Z" />
        </svg>
        Tambah Obat Lain
    </button>

    <div class="mt-4 p-4 bg-page rounded">
        <h4 class="text-sm font-bold text-primary mb-0.5">Resep diteruskan ke admin</h4>
        <p class="text-sm text-gray-600">Admin akan mengecek ketersediaan stok. Obat yang tidak diserahkan klinik akan dicetak sebagai resep untuk ditebus di apotek luar.</p>
    </div>
</div>

<script>
function updateInfoKatalogObat(selectEl) {
    const card = selectEl.closest('.card-obat');
    if (!card) return;
    const opt = selectEl.options[selectEl.selectedIndex];
    const bentuk = opt.getAttribute('data-bentuk') || '—';
    const satuan = opt.getAttribute('data-satuan') || '—';
    const stok   = opt.getAttribute('data-stok');
    const expired = opt.getAttribute('data-expired') === '1';

    let stokTeks = '—';
    if (stok !== null) {
        stokTeks = stok;
        if (expired) stokTeks += ' (kadaluarsa)';
        else if (Number(stok) <= 0) stokTeks += ' (habis)';
    }

    card.querySelector('.info-bentuk').textContent = bentuk;
    card.querySelector('.info-satuan').textContent = satuan;
    card.querySelector('.info-stok').textContent   = stokTeks;
}

function toggleJenisObat(selectEl) {
    const card = selectEl.closest('.card-obat');
    if (!card) return;
    const isLuar = selectEl.value === 'luar';
    const katalog = card.querySelector('.obat-katalog-fields');
    const luar = card.querySelector('.obat-luar-fields');
    const selectObat = card.querySelector('.select-obat');

    katalog.classList.toggle('hidden', isLuar);
    luar.classList.toggle('hidden', !isLuar);

    if (isLuar) {
        if (selectObat) {
            selectObat.value = '';
            updateInfoKatalogObat(selectObat);
        }
    } else {
        card.querySelectorAll('.input-obat-luar').forEach(inp => { inp.value = ''; });
    }
}

function tambahBarisObatDokter() {
    const container = document.getElementById('container-resep-obat');
    if (!container) return;
    const cards = container.querySelectorAll('.card-obat');
    const clone = cards[0].cloneNode(true);
    const nomorBaru = cards.length + 1;

    clone.querySelector('.judul-item-obat').textContent = 'Obat ' + nomorBaru;
    clone.querySelector('.info-bentuk').textContent = '—';
    clone.querySelector('.info-satuan').textContent = '—';
    clone.querySelector('.info-stok').textContent   = '—';

    clone.querySelectorAll('input').forEach(inp => { inp.value = ''; });
    clone.querySelectorAll('select').forEach(sel => { sel.selectedIndex = 0; });
    clone.querySelector('.obat-katalog-fields').classList.remove('hidden');
    clone.querySelector('.obat-luar-fields').classList.add('hidden');

    const headerFlex = clone.querySelector('.header-obat');
    if (headerFlex && !clone.querySelector('.btn-hapus-obat')) {
        const btnHapus = document.createElement('button');
        btnHapus.type = 'button';
        btnHapus.className = 'btn-hapus-obat text-xs font-semibold text-red-600 hover:underline cursor-pointer shrink-0';
        btnHapus.textContent = 'Hapus baris';
        btnHapus.onclick = function() {
            clone.remove();
            urutkanNomorObat();
        };
        headerFlex.appendChild(btnHapus);
    }

    container.appendChild(clone);
}

function urutkanNomorObat() {
    const container = document.getElementById('container-resep-obat');
    if (!container) return;
    container.querySelectorAll('.card-obat').forEach((card, idx) => {
        card.querySelector('.judul-item-obat').textContent = 'Obat ' + (idx + 1);
    });
}
</script>
