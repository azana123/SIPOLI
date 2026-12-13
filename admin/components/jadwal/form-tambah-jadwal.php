<?php
$todayForm   = $todayDb ?? date('Y-m-d');
$maxForm     = date('Y-m-d', strtotime($todayForm . ' +7 days'));
$tanggalForm = ($filterTanggal >= $todayForm && $filterTanggal <= $maxForm) ? $filterTanggal : $todayForm;
?>
<!-- Modal Tambah Jadwal Praktik -->
<div id="modal-tambah-jadwal" data-modal-backdrop="static" tabindex="-1" aria-hidden="true" class="hidden overflow-y-auto overflow-x-hidden fixed top-0 right-0 left-0 z-50 justify-center items-center w-full md:inset-0 h-[calc(100%-1rem)] max-h-full">
    <div class="relative p-4 w-full max-w-lg max-h-full">
        <!-- Modal Content -->
        <div class="relative bg-white rounded shadow-lg border border-gray-100">
            
            <!-- Modal Header -->
            <div class="flex items-center justify-between p-5 border-b border-gray-100">
                <h3 class="text-xl font-bold text-gray-900">
                    Tambah Jadwal Praktik
                </h3>
                <button type="button" class="text-gray-500 bg-transparent hover:bg-gray-100 rounded text-sm w-8 h-8 inline-flex justify-center items-center transition-colors" data-modal-hide="modal-tambah-jadwal">
                    <svg class="w-4 h-4" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 14 14">
                        <path stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="m1 1 6 6m0 0 6 6M7 7l6-6M7 7l-6 6"/>
                    </svg>
                    <span class="sr-only">Tutup modal</span>
                </button>
            </div>

            <!-- Modal Body (Form) -->
            <form id="form-tambah-jadwal" action="jadwal.php" method="POST" data-api-endpoint="/api/admin/jadwal.php" data-api-redirect="/admin/jadwal.php?tanggal=<?= urlencode($filterTanggal) ?>" data-today="<?= e($todayForm) ?>" data-max-date="<?= e($maxForm) ?>" data-jam-tutup="<?= e($pengaturanJadwal['jam_tutup']) ?>" data-jeda="<?= (int) $pengaturanJadwal['jeda_antar_blok_menit'] ?>" data-slot-harian="<?= e(json_encode($slotHarian, JSON_UNESCAPED_UNICODE)) ?>" class="p-5 space-y-5">
                <input type="hidden" name="action" value="create">
                <input type="hidden" name="redirect_tanggal" value="<?= e($filterTanggal) ?>">

                <!-- Baris 1: Poli & Dokter -->
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label for="add_poli_id" class="block mb-2 text-sm text-gray-500">Poli *</label>
                        <select id="add_poli_id" name="poli_id" onchange="syncFormJadwal('add')" class="bg-white border border-primary text-gray-900 text-base rounded focus:ring-primary-500 focus:border-primary-600 block w-full px-4 py-3" required>
                            <?php foreach ($listPoli as $p): ?>
                                <option value="<?= (int) $p['id'] ?>"
                                        data-butuh-reservasi="<?= $p['butuh_reservasi'] ? '1' : '0' ?>"
                                        data-kuota-default="<?= (int) ($p['kuota_harian'] ?? 0) ?>"
                                        data-durasi-menit="<?= (int) ($p['durasi_menit'] ?? 0) ?>">
                                    <?= e($p['nama']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label for="add_dokter_id" class="block mb-2 text-sm text-gray-500">Dokter</label>
                        <select id="add_dokter_id" name="dokter_id" class="bg-white border border-primary text-gray-900 text-base rounded focus:ring-primary-500 focus:border-primary-600 block w-full px-4 py-3">
                            <option value="">-- Pilih dokter --</option>
                            <?php foreach ($listDokter as $d): ?>
                                <option value="<?= (int) $d['id'] ?>" data-poli-id="<?= (int) $d['poli_id'] ?>">
                                    <?= e($d['nama']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <p id="add_dokter_hint" class="mt-1 text-xs text-gray-500"></p>
                    </div>
                </div>

                <!-- Baris 2: Tanggal -->
                <div>
                    <label for="add_tanggal" class="block mb-2 text-sm text-gray-500">Tanggal mulai *</label>
                    <input type="date" id="add_tanggal" name="tanggal" value="<?= e($tanggalForm) ?>" min="<?= e($todayForm) ?>" max="<?= e($maxForm) ?>" onchange="syncJumlahHari(); syncJamSelesai('add')" class="bg-white border border-primary text-gray-900 text-base rounded focus:ring-primary-500 focus:border-primary-600 block w-full px-4 py-3" required>
                </div>

                <!-- Baris 2b: Jumlah hari -->
                <div class="p-4 border border-primary-100 bg-primary-50/40 rounded">
                    <label class="block mb-3 text-sm font-bold text-primary-700">Buat untuk berapa hari?</label>
                    <div class="flex items-center gap-3">
                        <button type="button" onclick="ubahJumlahHari(-1)" class="w-10 h-10 flex items-center justify-center bg-white border border-primary text-primary-600 rounded hover:bg-primary-50 transition-colors focus:ring-2 focus:ring-primary-300">
                            <svg class="w-4 h-4" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 18 2">
                                <path stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M1 1h16"/>
                            </svg>
                        </button>
                        <input type="hidden" id="add_jumlah_hari" name="jumlah_hari" value="1">
                        <span id="add_jumlah_hari_display" class="text-xl font-normal text-gray-900 w-8 text-center">1</span>
                        <button type="button" onclick="ubahJumlahHari(1)" class="w-10 h-10 flex items-center justify-center bg-primary text-white rounded hover:bg-primary-700 transition-colors focus:ring-2 focus:ring-primary-300">
                            <svg class="w-4 h-4" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 18 18">
                                <path stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 1v16M1 9h16"/>
                            </svg>
                        </button>
                        <span class="text-sm text-gray-500">hari</span>
                    </div>
                    <p id="add_jumlah_hari_hint" class="mt-2 text-xs text-gray-500">Jadwal dibuat berurutan mulai tanggal tersebut. Jika satu tanggal bentrok, semua tanggal yang dipilih batal dibuat. Maksimal 7 hari.</p>
                </div>

                <!-- Baris 3: Jam Mulai & Jam Selesai -->
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label for="add_jam_mulai" class="block mb-2 text-sm text-gray-500">Jam mulai *</label>
                        <input type="time" id="add_jam_mulai" name="jam_mulai" value="09:00" onchange="syncJamSelesai('add')" class="bg-white border border-primary text-gray-900 text-base rounded focus:ring-primary-500 focus:border-primary-600 block w-full px-4 py-3" required>
                    </div>
                    <div>
                        <label for="add_jam_selesai" class="block mb-2 text-sm text-gray-500">Jam selesai *</label>
                        <input type="time" id="add_jam_selesai" name="jam_selesai" value="12:00" class="bg-white border border-primary text-gray-900 text-base rounded focus:ring-primary-500 focus:border-primary-600 block w-full px-4 py-3" required>
                        <p class="mt-1 text-xs text-gray-400">Terisi otomatis untuk poli Gigi dan Konseling.</p>
                    </div>
                </div>

                <!-- Box Slot (poli reservasi) -->
                <div id="add_slot_wrap" class="p-5 border border-primary bg-page rounded space-y-4">
                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label for="add_jumlah_slot" class="block mb-2 text-sm text-gray-500">Jumlah slot (kuota) *</label>
                            <input type="number" id="add_jumlah_slot" name="jumlah_slot" min="1" max="100" step="1" value="4" oninput="syncJamSelesai('add')" class="bg-white border border-primary text-gray-900 text-base rounded focus:ring-primary-500 focus:border-primary-600 block w-full px-4 py-3" required>
                        </div>
                        <div>
                            <label for="add_durasi_menit" class="block mb-2 text-sm text-gray-500">Durasi per slot (menit) *</label>
                            <input type="number" id="add_durasi_menit" name="durasi_menit" min="5" max="240" step="5" value="30" oninput="syncJamSelesai('add')" class="bg-white border border-primary text-gray-900 text-base rounded focus:ring-primary-500 focus:border-primary-600 block w-full px-4 py-3" required>
                        </div>
                    </div>

                    <div class="p-4 rounded bg-white border border-primary-100">
                        <p class="text-sm text-gray-700">
                            Jam selesai otomatis:
                            <span id="add_jam_selesai_display" class="font-bold text-primary-700">12:00 WIB</span>
                        </p>
                        <p id="add_slot_hint" class="mt-1 text-xs text-gray-500 leading-relaxed"></p>
                    </div>

                    <p id="add_harian_info" class="text-xs text-gray-500 leading-relaxed"></p>
                </div>

                <!-- Publikasikan Jadwal -->
                <div>
                    <label class="inline-flex items-center cursor-pointer">
                        <input type="checkbox" name="dipublikasi" value="1" checked class="w-5 h-5 bg-white border border-primary rounded text-primary-600 focus:ring-primary-500">
                        <span class="ml-3 text-sm font-medium text-gray-700">Langsung publikasikan jadwal (agar tampil di halaman reservasi pasien)</span>
                    </label>
                </div>

                <!-- Modal Footer / Action Buttons -->
                <div class="flex items-center justify-end gap-4 pt-4">
                    <button type="button" data-modal-hide="modal-tambah-jadwal" class="px-6 py-3 text-sm font-bold text-primary bg-white border border-primary rounded hover:bg-primary hover:text-white focus:ring-4 focus:outline-none focus:ring-primary-100 transition-colors">
                        Batal
                    </button>
                    <button type="submit" class="px-6 py-3 text-sm font-bold text-white bg-primary hover:bg-primary-700 focus:ring-4 focus:outline-none focus:ring-primary-300 rounded transition-colors">
                        Simpan Jadwal
                    </button>
                </div>

            </form>
        </div>
    </div>
</div>

<script>
function keMenit(jam) {
    const m = /^(\d{2}):(\d{2})/.exec(String(jam || ''));
    if (!m) return null;
    return parseInt(m[1], 10) * 60 + parseInt(m[2], 10);
}

function keJam(menit) {
    const h = Math.floor(menit / 60);
    const m = menit % 60;
    return String(h).padStart(2, '0') + ':' + String(m).padStart(2, '0');
}

function formJadwal(prefix) {
    return document.getElementById(prefix === 'add' ? 'form-tambah-jadwal' : 'form-edit-jadwal');
}

function opsiPoliTerpilih(prefix) {
    const select = document.getElementById(prefix + '_poli_id');
    if (!select) return null;
    return select.options[select.selectedIndex] || null;
}

function poliButuhReservasi(prefix) {
    const opt = opsiPoliTerpilih(prefix);
    return opt ? opt.getAttribute('data-butuh-reservasi') === '1' : false;
}

function jamTutupKlinik(prefix) {
    const form = formJadwal(prefix);
    return form && form.dataset.jamTutup ? form.dataset.jamTutup : '20:00';
}

function filterDokterPoli(prefix) {
    const poliSelect = document.getElementById(prefix + '_poli_id');
    const dokterSelect = document.getElementById(prefix + '_dokter_id');
    if (!poliSelect || !dokterSelect) return;

    const poliId = poliSelect.value;
    Array.from(dokterSelect.options).forEach(opt => {
        if (opt.value === '') {
            opt.hidden = false;
            return;
        }
        const match = opt.getAttribute('data-poli-id') === poliId;
        opt.hidden = !match;
        if (!match && opt.selected) {
            dokterSelect.value = '';
        }
    });
}

function updateDurasiEdit(prefix) {
    if (prefix !== 'edit') return;
    const info = document.getElementById('edit_durasi_slot');
    if (!info) return;

    const mulai = keMenit(document.getElementById('edit_jam_mulai')?.value);
    const selesai = keMenit(document.getElementById('edit_jam_selesai')?.value);
    if (mulai === null || selesai === null) {
        info.textContent = '';
        return;
    }

    const durasi = selesai - mulai;
    if (durasi > 0) {
        info.className = 'text-xs text-gray-500';
        info.textContent = 'Durasi slot: ' + durasi + ' menit. Kuota otomatis 1 pasien per slot.';
    } else {
        info.className = 'text-xs font-medium text-red-600';
        info.textContent = 'Jam selesai harus lebih lambat dari jam mulai.';
    }
}

function updateHarianInfo(prefix, jumlah, durasi) {
    const info = document.getElementById('add_harian_info');
    const form = formJadwal(prefix);
    if (!info || !form) return;

    let peta = {};
    try {
        peta = JSON.parse(form.dataset.slotHarian || '{}');
    } catch (e) {
        peta = {};
    }

    const poliId = document.getElementById('add_poli_id')?.value || '';
    const tanggal = document.getElementById('add_tanggal')?.value || '';
    const rec = peta[poliId + '|' + tanggal];
    const bagian = [];

    if (rec) {
        bagian.push('Total slot poli ini pada tanggal tersebut: ' + rec.jumlah + ' slot (termasuk blok yang sudah ada).');
        bagian.push('Setelah ditambah: ' + (rec.jumlah + jumlah) + ' slot.');
        const jeda = parseInt(form.dataset.jeda || '30', 10) || 0;
        const selesai = keMenit(rec.selesai);
        if (selesai !== null) {
            bagian.push('Blok terakhir selesai ' + rec.selesai + ', jadi blok baru paling cepat mulai ' + keJam(selesai + jeda) + ' (jeda ' + jeda + ' menit).');
        }
    } else {
        bagian.push('Belum ada slot poli ini pada tanggal tersebut. Setelah ditambah: ' + jumlah + ' slot.');
    }

    info.textContent = bagian.join(' ');
}

function syncJamSelesai(prefix) {
    const butuh = poliButuhReservasi(prefix);
    const mulaiInput = document.getElementById(prefix + '_jam_mulai');
    const selesaiInput = document.getElementById(prefix + '_jam_selesai');
    if (!mulaiInput || !selesaiInput) return;

    if (prefix === 'add') {
        const slotWrap = document.getElementById('add_slot_wrap');
        const walkinNote = document.getElementById('add_walkin_note');
        if (slotWrap) slotWrap.classList.toggle('hidden', !butuh);
        if (walkinNote) walkinNote.classList.toggle('hidden', butuh);
        selesaiInput.readOnly = butuh;
        selesaiInput.classList.toggle('bg-gray-50', butuh);
    }

    if (!butuh) {
        updateDurasiEdit(prefix);
        return;
    }

    if (prefix !== 'add') {
        updateDurasiEdit(prefix);
        return;
    }

    const jumlahInput = document.getElementById('add_jumlah_slot');
    const durasiInput = document.getElementById('add_durasi_menit');
    const display = document.getElementById('add_jam_selesai_display');
    const hint = document.getElementById('add_slot_hint');
    const jumlah = Math.max(1, parseInt(jumlahInput?.value || '1', 10) || 1);
    const durasi = Math.max(5, parseInt(durasiInput?.value || '30', 10) || 30);
    const mulai = keMenit(mulaiInput.value);
    const tutup = keMenit(jamTutupKlinik(prefix));

    if (mulai === null) return;

    const selesai = mulai + jumlah * durasi;
    if (selesai > 24 * 60) {
        selesaiInput.value = '';
        if (display) display.textContent = 'melewati tengah malam';
        if (hint) {
            hint.className = 'mt-1 text-xs font-medium text-red-600 leading-relaxed';
            hint.textContent = 'Jumlah slot × durasi terlalu panjang. Kurangi jumlah slot atau durasi.';
        }
        return;
    }

    const teksSelesai = keJam(selesai);
    selesaiInput.value = teksSelesai;
    if (display) display.textContent = teksSelesai + ' WIB';

    if (hint) {
        const lewat = tutup !== null && selesai > tutup;
        hint.className = 'mt-1 text-xs leading-relaxed ' + (lewat ? 'font-medium text-red-600' : 'text-gray-500');
        if (lewat) {
            hint.textContent = 'Jam selesai melewati jam tutup klinik (' + jamTutupKlinik(prefix) + '). Kurangi jumlah slot atau durasi.';
        } else {
            const maksSlot = tutup !== null ? Math.floor((tutup - mulai) / durasi) : 0;
            hint.textContent = 'Jam tutup klinik ' + jamTutupKlinik(prefix) + '. Dari jam mulai ini maksimal ' + maksSlot + ' slot.';
        }
    }

    updateHarianInfo(prefix, jumlah, durasi);
}

function syncFormJadwal(prefix, keepCurrent) {
    const opt = opsiPoliTerpilih(prefix);
    if (!opt) return;

    filterDokterPoli(prefix);

    const butuhDokter = poliButuhReservasi(prefix);
    const dokterSelect = document.getElementById(prefix + '_dokter_id');
    const dokterHint = document.getElementById(prefix + '_dokter_hint');
    if (dokterSelect) dokterSelect.required = butuhDokter;
    if (dokterHint) {
        dokterHint.textContent = butuhDokter
            ? 'Wajib dipilih untuk Gigi dan Konseling.'
            : 'Jika kosong, akan dilayani petugas klinik';
    }

    if (prefix === 'add' && !keepCurrent) {
        const durasiInput = document.getElementById('add_durasi_menit');
        const jumlahInput = document.getElementById('add_jumlah_slot');
        const durasiDefault = parseInt(opt.getAttribute('data-durasi-menit') || '0', 10);
        const jumlahDefault = parseInt(opt.getAttribute('data-kuota-default') || '0', 10);

        if (durasiInput && durasiDefault >= 5) durasiInput.value = durasiDefault;
        if (jumlahInput) jumlahInput.value = jumlahDefault > 0 ? jumlahDefault : 4;
    }

    syncJamSelesai(prefix);
}

function batasHariJadwal() {
    const form = document.getElementById('form-tambah-jadwal');
    const input = document.getElementById('add_tanggal');
    if (!form || !input || !input.value) return null;

    const msHari = 86400000;
    const start = new Date(input.value + 'T00:00:00');
    const max = new Date(form.dataset.maxDate + 'T00:00:00');
    let maks = Math.round((max - start) / msHari) + 1;
    if (input.value < form.dataset.today) maks = 1;
    maks = Math.max(1, Math.min(7, maks));

    return { start: start, maks: maks };
}

function perbaruiJumlahHari(nilai, info) {
    const hidden = document.getElementById('add_jumlah_hari');
    const display = document.getElementById('add_jumlah_hari_display');
    const hint = document.getElementById('add_jumlah_hari_hint');
    if (!hidden || !display) return;

    hidden.value = nilai;
    display.textContent = nilai;

    if (hint && info) {
        const akhir = new Date(info.start.getTime() + (nilai - 1) * 86400000);
        hint.textContent = 'Jadwal dibuat untuk ' + nilai + ' hari, s.d. ' +
            akhir.toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' }) +
            ' (maksimal ' + info.maks + ' hari).';
    }
}

function syncJumlahHari() {
    const hidden = document.getElementById('add_jumlah_hari');
    if (!hidden) return;

    const info = batasHariJadwal();
    if (!info) return;

    let nilai = parseInt(hidden.value || '1', 10) || 1;
    if (nilai > info.maks) nilai = info.maks;
    if (nilai < 1) nilai = 1;
    perbaruiJumlahHari(nilai, info);
}

function ubahJumlahHari(delta) {
    const hidden = document.getElementById('add_jumlah_hari');
    if (!hidden) return;

    const info = batasHariJadwal();
    let nilai = (parseInt(hidden.value || '1', 10) || 1) + delta;
    if (nilai < 1) nilai = 1;
    if (info && nilai > info.maks) nilai = info.maks;
    perbaruiJumlahHari(nilai, info);
}

document.addEventListener('DOMContentLoaded', function() {
    syncFormJadwal('add', false);
    syncJumlahHari();
    if (document.getElementById('edit_poli_id')) {
        syncFormJadwal('edit', true);
    }
});
</script>