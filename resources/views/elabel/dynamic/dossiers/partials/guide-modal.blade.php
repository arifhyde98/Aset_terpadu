{{-- Modal Panduan Penggunaan Berkas Kegiatan (Reusable pada Daftar & Detail) --}}
<div class="modal fade" id="modalDossierGuide" tabindex="-1" aria-labelledby="modalDossierGuideLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
        <div class="modal-content border-0 shadow rounded-4 bg-body text-body">
            <div class="modal-header border-bottom">
                <h5 class="modal-title fw-bold" id="modalDossierGuideLabel">
                    <i class="bi bi-book-half me-2 text-primary"></i>Panduan Penggunaan Berkas Kegiatan
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body small">
                <div class="bg-info-subtle text-info-emphasis border border-info-subtle rounded-3 p-3 mb-3">
                    <div class="fw-semibold mb-1"><i class="bi bi-info-circle-fill me-1"></i>Apa itu Berkas Kegiatan?</div>
                    <div>
                        <strong>Berkas Kegiatan</strong> adalah folder administratif untuk mengelompokkan dokumen arsip yang berkaitan dengan satu kegiatan pemerintahan serta memantau kelengkapan persyaratannya secara terstruktur.
                    </div>
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-12 col-md-6">
                        <div class="border rounded-3 p-3 h-100 bg-body-tertiary">
                            <div class="fw-bold mb-1"><i class="bi bi-file-earmark-text me-1 text-primary"></i>Dokumen vs Berkas Kegiatan</div>
                            <ul class="mb-0 ps-3 text-body-secondary">
                                <li><strong>Dokumen Arsip:</strong> surat/berkas satuan yang didaftarkan di menu <em>Tambah Arsip</em> (misalnya Surat Tugas, SPD, Berita Acara).</li>
                                <li><strong>Berkas Kegiatan:</strong> kumpulan daftar persyaratan yang menautkan dokumen-dokumen tersebut untuk satu kegiatan.</li>
                            </ul>
                        </div>
                    </div>
                    <div class="col-12 col-md-6">
                        <div class="border rounded-3 p-3 h-100 bg-body-tertiary">
                            <div class="fw-bold mb-1"><i class="bi bi-box-seam me-1 text-primary"></i>Berkas Kegiatan vs Box &amp; Map</div>
                            <ul class="mb-0 ps-3 text-body-secondary">
                                <li><strong>Box &amp; Map:</strong> lokasi penyimpanan fisik kertas di rak ruangan.</li>
                                <li><strong>Berkas Kegiatan:</strong> pengelompokan administratif lintas jenis/lokasi. Satu dokumen dapat ditautkan ke beberapa kegiatan tanpa memindahkan box atau menggandakan file.</li>
                            </ul>
                        </div>
                    </div>
                </div>

                <h6 class="fw-bold mb-2"><i class="bi bi-signpost-split me-1 text-primary"></i>Alur Penggunaan (5 Langkah)</h6>
                <ol class="ps-3 mb-3">
                    <li class="mb-1"><strong>Buat Kegiatan:</strong> Isi nama kegiatan, tahun, penanggung jawab, dan status (<em>Draf</em> untuk persiapan, <em>Aktif</em> untuk kegiatan berjalan). Kode berkas (<span class="font-monospace">BK-TAHUN-XXXXXX</span>) dibuat otomatis oleh sistem.</li>
                    <li class="mb-1"><strong>Tambah Persyaratan:</strong> Susun daftar dokumen yang dibutuhkan. Tandai <strong>Wajib</strong> (memengaruhi persentase kelengkapan) atau <strong>Opsional</strong> (pendukung, tidak mengurangi persentase). <em>Catatan: menambahkan persyaratan belum berarti mengunggah berkas.</em></li>
                    <li class="mb-1"><strong>Tautkan Dokumen:</strong> Cari dokumen yang sudah terdaftar menggunakan nomor register, nomor dokumen, atau nama dokumen. Jika belum terdaftar, buka menu <em>Tambah Arsip</em> di tab baru, simpan dokumen, lalu kembali dan cari ulang.</li>
                    <li class="mb-1"><strong>Periksa Kelengkapan:</strong> Persentase dihitung dari persyaratan <strong>wajib</strong> yang sudah ditautkan sesuai hak akses Anda. Kelengkapan administratif berbeda dari ketersediaan fisik (dokumen sedang dipinjam atau keluar tetap tampil dengan penanda status).</li>
                    <li class="mb-0"><strong>Tutup Kegiatan:</strong> Setelah pemeriksaan selesai, tutup kegiatan untuk mengunci daftar dan tautan agar tidak berubah.</li>
                </ol>

                <div class="border rounded-3 p-3 mb-3 bg-body-tertiary">
                    <div class="fw-bold mb-1"><i class="bi bi-briefcase me-1 text-primary"></i>Contoh Nyata: Perjalanan Dinas Pengukuran Dampelas (2026)</div>
                    <div class="row g-2">
                        <div class="col-12 col-md-7">
                            <div class="fw-semibold text-danger-emphasis mb-1">Persyaratan Wajib (5 dokumen — 20% per dokumen):</div>
                            <ol class="mb-0 ps-3 text-body-secondary">
                                <li>Surat Tugas</li>
                                <li>Surat Perjalanan Dinas (SPD)</li>
                                <li>Laporan Hasil Perjalanan Dinas</li>
                                <li>Berita Acara Pengukuran</li>
                                <li>Hasil Pengukuran</li>
                            </ol>
                        </div>
                        <div class="col-12 col-md-5">
                            <div class="fw-semibold text-body-secondary mb-1">Persyaratan Opsional (pendukung):</div>
                            <ul class="mb-0 ps-3 text-body-secondary">
                                <li>Dokumentasi Foto</li>
                                <li>Dokumen Pendukung Lainnya</li>
                            </ul>
                        </div>
                    </div>
                </div>

                <div class="bg-warning-subtle text-warning-emphasis border border-warning-subtle rounded-3 p-3 mb-3">
                    <div class="fw-semibold mb-1"><i class="bi bi-shield-check me-1"></i>Penting: Melepas Tautan vs Menghapus Persyaratan</div>
                    <ul class="mb-0 ps-3">
                        <li><strong>Lepas Tautan</strong> hanya memutus hubungan dokumen dari persyaratan ini. <strong>Dokumen sumber, riwayat, dan berkas PDF di katalog tetap aman tersimpan.</strong></li>
                        <li><strong>Hapus Persyaratan</strong> hanya dapat dilakukan pada baris persyaratan yang masih kosong (belum tertaut dokumen).</li>
                    </ul>
                </div>

                @if($dossierTemplateEnabled ?? false)
                    <div class="border rounded-3 p-3 mb-0 bg-body-tertiary">
                        <div class="fw-bold mb-1"><i class="bi bi-collection me-1 text-primary"></i>Templat Berkas Kegiatan (Buat Manual vs Gunakan Templat)</div>
                        <ul class="mb-0 ps-3 text-body-secondary">
                            <li><strong>Buat Manual:</strong> cocok untuk kegiatan khusus dengan daftar persyaratan yang belum berpola.</li>
                            <li><strong>Gunakan Templat:</strong> cocok untuk kegiatan berulang (misalnya <em>Perjalanan Dinas Pengukuran</em>, <em>Rapat Koordinasi</em>, atau <em>Pengadaan Peralatan</em>) agar seluruh persyaratan wajib &amp; opsional langsung terisi otomatis.</li>
                            <li><strong>Perlindungan Snapshot:</strong> sistem hanya menyalin daftar persyaratan (tanpa dokumen/lampiran). Perubahan atau penonaktifan templat tidak pernah mengubah berkas kegiatan yang sudah dibuat.</li>
                        </ul>
                    </div>
                @endif
            </div>
            <div class="modal-footer border-top">
                <button type="button" class="btn btn-primary btn-sm px-3" data-bs-dismiss="modal">Saya Mengerti</button>
            </div>
        </div>
    </div>
</div>
