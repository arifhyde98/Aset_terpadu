<div class="modal fade" id="modalImportGuide" tabindex="-1" aria-labelledby="modalImportGuideLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
        <div class="modal-content border-0 shadow rounded-4 bg-body text-body">
            <div class="modal-header border-bottom">
                <h5 class="modal-title fw-bold" id="modalImportGuideLabel">
                    <i class="bi bi-journal-text me-2 text-primary"></i>Panduan Import Massal Arsip Bidang
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body small">
                <div class="bg-info-subtle text-info-emphasis border border-info-subtle rounded-3 p-3 mb-3">
                    <strong>Alur Kerja Aman (Pratinjau Sebelum Simpan):</strong> Sistem memeriksa seluruh baris terlebih dahulu sebelum mendaftarkan dokumen apa pun ke Katalog Arsip.
                </div>
                <ol class="ps-3 mb-3 d-flex flex-column gap-2">
                    <li><strong>Pilih Jenis Arsip &amp; Unduh Templat:</strong> Unduh templat CSV atau Excel (`.xlsx`) sesuai versi formulir jenis arsip terbaru agar kolom `meta_*` cocok.</li>
                    <li><strong>Isi Data Dokumen Fisik:</strong> Impor massal metadata hanya berlaku untuk dokumen berbentuk <code>fisik</code> dengan nomor box yang sudah aktif di unit Anda.</li>
                    <li><strong>Unggah &amp; Pratinjau:</strong> Unggah berkas untuk memeriksa validitas kolom, kapasitas box, dan duplikasi. Pada tahap ini belum ada dokumen yang masuk ke katalog.</li>
                    <li><strong>Commit Impor atau Unduh Laporan Error:</strong> Jika ada baris bermasalah, Anda dapat mengunduh laporan error CSV, atau melakukan <strong>Commit</strong> untuk mendaftarkan baris yang valid saja.</li>
                    <li><strong>Ulangi Baris Gagal (Jika Ada):</strong> Jika sebagian baris gagal saat commit (misalnya box penuh), perbaiki kapasitas box lalu klik <strong>Ulangi Baris Gagal</strong> tanpa menduplikasi baris yang sudah tersimpan.</li>
                </ol>
                <div class="border rounded-3 p-3 bg-body-tertiary">
                    <div class="fw-semibold mb-1">Contoh Pengisian Pemerintahan:</div>
                    <div class="text-body-secondary">
                        <code>nomor_dokumen: 900/SP2D-045/2026</code> · <code>nama_dokumen: SP2D Belanja Modal Triwulan I</code> · <code>tahun_dokumen: 2026</code> · <code>medium: fisik</code> · <code>access_level: internal</code> · <code>nomor_box: BOX-01</code>
                    </div>
                </div>
            </div>
            <div class="modal-footer border-top">
                <button type="button" class="btn btn-primary btn-sm px-3" data-bs-dismiss="modal">Mengerti</button>
            </div>
        </div>
    </div>
</div>
