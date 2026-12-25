<div class="modal fade" id="modalUploadGuide" tabindex="-1" aria-labelledby="modalUploadGuideLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
        <div class="modal-content border-0 shadow rounded-4 bg-body text-body">
            <div class="modal-header border-bottom">
                <h5 class="modal-title fw-bold" id="modalUploadGuideLabel">
                    <i class="bi bi-journal-text me-2 text-primary"></i>Panduan Upload Massal &amp; Ekspor Privat
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body small">
                <div class="bg-info-subtle text-info-emphasis border border-info-subtle rounded-3 p-3 mb-3">
                    <strong>Prinsip Non-Overwrite:</strong> Mengunggah berkas untuk nomor register yang sudah memiliki lampiran <strong>tidak menghapus atau menimpa</strong> berkas lama. Sistem selalu menyimpan sebagai versi baru (<code>v1</code>, <code>v2</code>, <code>v3</code>, ...).
                </div>
                <ol class="ps-3 mb-3 d-flex flex-column gap-2">
                    <li><strong>Penamaan Berkas:</strong> Beri nama berkas sesuai nomor register dokumen, misalnya <code>REG-BIDASET-20261225-ABC123.pdf</code> (maksimal 50 berkas per unggahan).</li>
                    <li><strong>Pencegahan Konflik:</strong> Jangan unggah dua berkas dengan nomor register yang sama dalam satu batch; sistem akan menolak berkas yang berkonflik tanpa menimpa.</li>
                    <li><strong>Ekspor Katalog Privat:</strong> Anda dapat menjadwalkan ekspor katalog CSV/XLSX sesuai hak akses Anda. Tautan unduh hanya dapat dibuka oleh Anda sendiri dan berlaku selama 24 jam.</li>
                </ol>
            </div>
            <div class="modal-footer border-top">
                <button type="button" class="btn btn-primary btn-sm px-3" data-bs-dismiss="modal">Mengerti</button>
            </div>
        </div>
    </div>
</div>
