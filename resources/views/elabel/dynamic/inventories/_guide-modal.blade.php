<div class="modal fade" id="modalInventoryGuide" tabindex="-1" aria-labelledby="modalInventoryGuideLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
        <div class="modal-content border-0 shadow rounded-4 bg-body text-body">
            <div class="modal-header border-bottom">
                <h5 class="modal-title fw-bold" id="modalInventoryGuideLabel">
                    <i class="bi bi-book-half me-2 text-primary"></i>Panduan Penggunaan Stock Opname Arsip
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body small">
                <div class="bg-info-subtle text-info-emphasis border border-info-subtle rounded-3 p-3 mb-3">
                    <div class="fw-semibold mb-1"><i class="bi bi-info-circle-fill me-1"></i>Apa itu Stock Opname Arsip?</div>
                    <div>
                        <strong>Stock Opname</strong> adalah pemeriksaan kesesuaian antara dokumen fisik di dalam box penyimpanan dengan catatan sistem.
                        Stock Opname <strong>hanya mencatat hasil pemeriksaan</strong> dan <strong>tidak otomatis</strong> memindahkan, menghapus, mengembalikan pinjaman, atau mengubah data dokumen induk.
                    </div>
                </div>

                <h6 class="fw-bold mb-2">Alur Pemeriksaan (5 Langkah)</h6>
                <ol class="ps-3 mb-3">
                    <li class="mb-1"><strong>Pilih Box:</strong> Pindai label QR pada box memakai kamera HP, ketik kode QR/nomor box manual, atau pilih box dari daftar unit.</li>
                    <li class="mb-1"><strong>Mulai Pemeriksaan:</strong> Sistem menyimpan <em>snapshot</em> daftar dokumen fisik yang seharusnya berada di box tersebut (dokumen murni elektronik tidak diikutkan).</li>
                    <li class="mb-1"><strong>Periksa Dokumen:</strong> Cocokkan setiap berkas fisik dan pilih status hasilnya. Setiap hasil langsung tersimpan sehingga sesi dapat ditinggalkan dan dilanjutkan kembali.</li>
                    <li class="mb-1"><strong>Tinjau Hasil:</strong> Jika data berubah saat formulir terbuka, hasil belum tersimpan. Muat ulang halaman, periksa kembali lokasi, status dan pinjaman dokumen, lalu pilih dan simpan hasil terbaru. Tinjau juga dokumen yang masuk setelah sesi dimulai. Gunakan catatan per dokumen untuk informasi khusus. Perhatikan bahwa <strong>Progres 100%</strong> berarti seluruh dokumen sudah diperiksa, namun masih dapat memiliki selisih (misalnya dipinjam, salah lokasi, rusak, atau tidak ditemukan).</li>
                    <li class="mb-0"><strong>Tutup Pemeriksaan:</strong> Setelah seluruh dokumen diperiksa, tutup dan kunci sesi agar hasil menjadi catatan audit permanen. Tindak lanjut perbaikan lokasi/peminjaman dilakukan melalui menu resmi Pemindahan atau Layanan Arsip.</li>
                </ol>

                <h6 class="fw-bold mb-2">Arti Setiap Status Hasil Pemeriksaan</h6>
                <div class="row g-2 mb-3">
                    <div class="col-12 col-md-6">
                        <div class="border rounded-3 p-2 h-100 bg-body-tertiary">
                            <span class="badge bg-secondary-subtle text-secondary-emphasis border border-secondary-subtle mb-1">Belum Diperiksa</span>
                            <div class="text-body-secondary">Dokumen belum dicocokkan oleh petugas pada sesi ini.</div>
                        </div>
                    </div>
                    <div class="col-12 col-md-6">
                        <div class="border rounded-3 p-2 h-100 bg-body-tertiary">
                            <span class="badge bg-success-subtle text-success-emphasis border border-success-subtle mb-1">Lengkap / Ditemukan</span>
                            <div class="text-body-secondary">Dokumen fisik ditemukan sesuai box dan kondisinya baik.</div>
                        </div>
                    </div>
                    <div class="col-12 col-md-6">
                        <div class="border rounded-3 p-2 h-100 bg-body-tertiary">
                            <span class="badge bg-info-subtle text-info-emphasis border border-info-subtle mb-1">Dipinjam</span>
                            <div class="text-body-secondary">Dokumen tidak di box karena sedang dipinjam secara fisik (wajib terverifikasi transaksi peminjaman aktif yang sah).</div>
                        </div>
                    </div>
                    <div class="col-12 col-md-6">
                        <div class="border rounded-3 p-2 h-100 bg-body-tertiary">
                            <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle mb-1">Salah Lokasi</span>
                            <div class="text-body-secondary">Dokumen ditemukan di box atau tempat lain; catat lokasi aktualnya tanpa mengubah lokasi asli otomatis.</div>
                        </div>
                    </div>
                    <div class="col-12 col-md-6">
                        <div class="border rounded-3 p-2 h-100 bg-body-tertiary">
                            <span class="badge bg-danger-subtle text-danger-emphasis border border-danger-subtle mb-1">Rusak</span>
                            <div class="text-body-secondary">Dokumen ditemukan di box namun kondisi fisiknya mengalami kerusakan (catat detail kerusakan).</div>
                        </div>
                    </div>
                    <div class="col-12 col-md-6">
                        <div class="border rounded-3 p-2 h-100 bg-body-tertiary">
                            <span class="badge bg-danger text-white mb-1">Tidak Ditemukan</span>
                            <div class="text-body-secondary">Dokumen tidak berada di box dan tidak tercatat sedang dipinjam.</div>
                        </div>
                    </div>
                </div>

                <div class="bg-warning-subtle text-warning-emphasis border border-warning-subtle rounded-3 p-3 mb-3">
                    <div class="fw-semibold mb-1"><i class="bi bi-qr-code-scan me-1"></i>Penggunaan Kamera QR &amp; Privasi</div>
                    <ul class="mb-0 ps-3">
                        <li>Pemindaian kamera QR diproses <strong>sepenuhnya lokal di perangkat Anda</strong> tanpa mengirim gambar ke layanan eksternal.</li>
                        <li>Jika kamera tidak tersedia, izin kamera ditolak, atau browser tidak mendukung, gunakan <strong>input kode QR manual</strong> atau <strong>pilih box dari daftar</strong>.</li>
                        <li>Ringkasan jumlah, progres, dan daftar dokumen hanya menampilkan dokumen sesuai hak akses Anda.</li>
                    </ul>
                </div>

                <div class="border rounded-3 p-3 bg-body-tertiary">
                    <div class="fw-semibold mb-1"><i class="bi bi-lightbulb me-1 text-primary"></i>Contoh Kasus Pemeriksaan</div>
                    <div class="text-body-secondary">
                        Petugas Bidang Aset memindai QR <code>BOX-ASET-2026-001</code> di Rak RK-01 Tingkat 2. Dari 5 dokumen fisik, 3 ditemukan lengkap, 1 sedang dipinjam aktif (terverifikasi sistem), dan 1 belum ditemukan. Setelah seluruh 5 dokumen diperiksa (progres 100% dengan 2 selisih), petugas menutup sesi untuk dokumentasi tindak lanjut.
                    </div>
                </div>
            </div>
            <div class="modal-footer border-top">
                <button type="button" class="btn btn-primary btn-sm px-3" data-bs-dismiss="modal">Saya Mengerti</button>
            </div>
        </div>
    </div>
</div>
