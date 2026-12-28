<style>
@media (min-width: 1200px) {
    #archiveRegisterModal {
        --bs-modal-margin: .75rem;
    }
    #archiveRegisterModal [data-register-content] > .container-fluid {
        padding-block: 0 !important;
    }
    #archiveRegisterModal #archiveRegisterForm {
        max-width: none !important;
        padding: .75rem 1rem !important;
    }
    #archiveRegisterModal .arsip-wizard-step-btn {
        padding-block: .25rem;
        min-height: 2.25rem;
    }
    #archiveRegisterModal section {
        margin-bottom: 0 !important;
    }
    #archiveRegisterModal [data-wizard-heading],
    #archiveRegisterModal #wizardStep3 > p {
        margin-bottom: .375rem !important;
        padding-bottom: .25rem !important;
    }
    #archiveRegisterModal .row.g-3 {
        --bs-gutter-y: .5rem;
    }
    #archiveRegisterModal .form-label {
        margin-bottom: .125rem;
    }
    #archiveRegisterModal :is(.form-control, .form-select) {
        font-size: .875rem;
        padding-block: .25rem;
    }
    #archiveRegisterModal #wizardStep1 .col-12:has(> #dynamicMetadataFields):not(:has(> #dynamicMetadataFields > *)) {
        display: none;
    }
    #archiveRegisterModal :is(#wizardStep1Nav, #wizardStep2Nav, #wizardStep3Nav) {
        margin-top: .5rem !important;
        padding-top: .5rem !important;
    }
    #archiveRegisterModal :is(fieldset, #wizardReviewContent .rounded-4) {
        padding: .5rem .75rem !important;
    }
    #archiveRegisterModal :is(legend, #archiveLocationFilterDetails) {
        margin-bottom: .25rem !important;
    }
    #archiveRegisterModal .arsip-help-details {
        margin-top: .5rem !important;
        padding: .375rem 1rem !important;
    }
    #archiveRegisterModal .modal-footer {
        padding-block: .125rem !important;
    }
    #archiveRegisterModal .modal-header > .min-w-0 {
        display: flex;
        flex-wrap: wrap;
        align-items: baseline;
        column-gap: 1rem;
    }
    #archiveRegisterModal .arsip-review-row {
        display: grid;
        grid-template-columns: minmax(0, 2fr) minmax(0, 3fr);
        gap: .5rem;
        align-items: baseline;
        overflow-wrap: anywhere;
    }
    #archiveRegisterModal #archiveLocationFilterDetails {
        padding-block: .125rem;
    }
    #archiveRegisterModal #archiveLocationFilterDetails > summary {
        min-height: 1.75rem;
    }
    #archiveRegisterModal [data-register-content] {
        max-width: 1100px !important;
    }
    #archiveRegisterModal .arsip-help-details > summary {
        min-height: 1.5rem;
    }
    #archiveRegisterModal .arsip-review-dl {
        gap: .25rem;
    }
    #archiveRegisterModal .arsip-review-row:not(:last-child) {
        padding-bottom: .25rem;
    }
    #archiveRegisterModal #archiveSelectedLocationPreview {
        padding-block: .25rem !important;
    }
    #archiveRegisterModal .form-text {
        font-size: .8125rem;
        line-height: 1.35;
    }
    #archiveRegisterModal .arsip-wizard-stepper {
        margin-bottom: .5rem;
    }
    #archiveRegisterModal .arsip-other-actions-panel {
        left: 0;
        right: auto;
    }
    #archiveRegisterModal #wizardStep3 > p {
        font-size: .8125rem;
        line-height: 1.35;
    }
}
@media (min-width: 1200px) and (max-height: 719px) {
    #archiveRegisterModal {
        --bs-modal-margin: .375rem;
    }
    #archiveRegisterModal :is(.modal-header, .modal-body) {
        padding-block: .25rem !important;
    }
    #archiveRegisterModal #archiveRegisterForm {
        padding-block: .375rem !important;
    }
    #archiveRegisterModal .arsip-review-dl {
        gap: .125rem;
    }
    #archiveRegisterModal #wizardReviewContent .border-bottom {
        padding-bottom: .25rem !important;
        margin-bottom: .25rem !important;
    }
    #archiveRegisterModal .arsip-help-details {
        margin-top: .25rem !important;
        padding-block: .25rem !important;
    }
}
</style>

<div class="modal fade arsip-bidang-scope" id="archiveRegisterModal" tabindex="-1"
     aria-labelledby="archiveRegisterTitle" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-xl modal-fullscreen-xl-down modal-dialog-scrollable modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header py-2">
                <div class="min-w-0">
                    <h5 id="archiveRegisterTitle" class="modal-title fw-bold">Registrasi Arsip Baru</h5>
                    <div class="small text-secondary text-break">{{ $unit->kode }} — {{ $unit->nama }}</div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body px-0 py-2">
                <div data-register-notice class="mx-3 my-2" role="status" tabindex="-1" hidden></div>
                <div data-register-content class="mx-auto" style="max-width: 1000px"></div>
                <div data-register-fallback class="px-3 pb-3" hidden>
                    <a href="{{ route('elabel.dynamic.register.create') }}" class="btn btn-primary">Buka halaman Tambah Arsip</a>
                </div>
                <div data-register-success class="text-center py-4 px-3" hidden>
                    <i class="bi bi-check-circle text-success display-5" aria-hidden="true"></i>
                    <h5 tabindex="-1" class="fw-bold mt-3">Arsip berhasil didaftarkan</h5>
                    <p>Nomor register <strong class="font-monospace text-break"></strong></p>
                    <p data-register-restricted class="small text-secondary" hidden>Untuk membuka detail dokumen ini, Anda memerlukan izin dari Superadmin.</p>
                    <div class="d-flex flex-wrap justify-content-center gap-2">
                        <button type="button" class="btn btn-primary" data-register-again>Tambah Arsip Lagi</button>
                        <a class="btn btn-outline-primary" data-register-detail hidden>Lihat Detail Arsip</a>
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Kembali ke Katalog</button>
                    </div>
                </div>
            </div>
            <div class="modal-footer py-2">
                <button type="button" class="btn btn-outline-secondary btn-sm arsip-touch-btn" data-bs-dismiss="modal">Batal</button>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const trigger = document.getElementById('openArchiveRegister');
    const modal = document.getElementById('archiveRegisterModal');
    if (!trigger || !modal || !window.bootstrap?.Modal || !window.fetch || !window.AbortController) return;

    @include('elabel.dynamic.catalog.partials.register-wizard')

    const dialog = bootstrap.Modal.getOrCreateInstance(modal);
    const body = modal.querySelector('.modal-body');
    const content = modal.querySelector('[data-register-content]');
    const notice = modal.querySelector('[data-register-notice]');
    const fallback = modal.querySelector('[data-register-fallback]');
    const success = modal.querySelector('[data-register-success]');
    const detail = modal.querySelector('[data-register-detail]');
    const footer = modal.querySelector('.modal-footer');
    const unitId = trigger.dataset.unitId;
    const headers = { Accept: 'application/json', 'X-Archive-Unit-Id': unitId };
    let wizard = null;
    let loading = null;
    let saving = false;
    let locked = false;
    let refreshCatalog = false;

    function message(text, error = false) {
        notice.textContent = text;
        notice.hidden = !text;
        notice.classList.toggle('text-danger', error);
        if (error) notice.focus();
    }

    function clearForm() {
        loading?.abort();
        loading = null;
        wizard?.destroy();
        wizard = null;
        locked = false;
        content.inert = false;
        footer.querySelector('button').textContent = 'Batal';
        content.replaceChildren();
        detail.removeAttribute('href');
        detail.hidden = true;
        success.querySelector('strong').textContent = '';
        success.hidden = true;
        fallback.hidden = true;
        footer.hidden = false;
        body.scrollTop = 0;
    }

    function setSaving(value) {
        saving = value;
        content.inert = value || locked;
        modal.querySelectorAll('[data-bs-dismiss]').forEach(button => button.disabled = value);
        content.setAttribute('aria-busy', String(value));
    }

    function requireCatalogCheck(text) {
        locked = true;
        refreshCatalog = true;
        footer.querySelector('button').textContent = 'Kembali ke Katalog';
        message(text, true);
    }

    async function save(form) {
        const url = new URL(form.action);
        url.searchParams.set('format', 'modal');
        setSaving(true);
        message('Menyimpan arsip…');
        notice.focus();
        const timeout = new AbortController();
        const timer = setTimeout(() => timeout.abort(), 180000);
        try {
            const response = await fetch(url, {
                method: 'POST', body: new FormData(form), headers,
                credentials: 'same-origin', redirect: 'error', signal: timeout.signal,
            });
            if ([401, 403, 409, 419].includes(response.status)) {
                requireCatalogCheck('Sesi, izin, atau unit aktif berubah. Muat ulang Katalog sebelum mendaftar kembali.');
                return;
            }
            const result = await response.json();
            if (response.status === 422 && result.errors && Object.keys(result.errors).length) {
                setSaving(false);
                message('');
                wizard.showServerErrors(result.errors);
                return;
            }
            if (response.status !== 201 || String(result.unit_id) !== unitId || !result.register_no) {
                throw new Error('Unexpected registration response');
            }
            refreshCatalog = true;
            clearForm();
            message('');
            success.querySelector('strong').textContent = result.register_no;
            success.querySelector('[data-register-restricted]').hidden = Boolean(result.detail_url);
            if (result.detail_url) {
                detail.href = result.detail_url;
                detail.hidden = false;
            }
            footer.hidden = true;
            success.hidden = false;
            success.querySelector('h5').focus();
        } catch {
            // The server may already have committed the registration. Never retry an uncertain POST.
            requireCatalogCheck('Status penyimpanan belum dapat dipastikan. Periksa Katalog sebelum mendaftarkan ulang.');
        } finally {
            clearTimeout(timer);
            setSaving(false);
        }
    }

    async function loadForm() {
        clearForm();
        message('Memuat formulir…');
        notice.focus();
        const request = new AbortController();
        loading = request;
        const timer = setTimeout(() => request.abort(), 20000);
        try {
            const url = new URL(trigger.href);
            url.searchParams.set('format', 'modal');
            const response = await fetch(url, {
                headers, credentials: 'same-origin', cache: 'no-store', redirect: 'error', signal: request.signal,
            });
            if (!response.ok) throw new Error('Registration unavailable');
            const result = await response.json();
            if (loading !== request) return;
            if (String(result.unit_id) !== unitId) {
                refreshCatalog = true;
                message('Unit aktif berubah. Tutup modal untuk memuat ulang Katalog.', true);
                return;
            }
            if (!result.html) throw new Error('Missing form');
            content.innerHTML = result.html;
            const form = content.querySelector('#archiveRegisterForm');
            if (form) {
                if (form.dataset.unitId !== unitId) throw new Error('Unit mismatch');
                wizard = initArchiveRegister(form, save);
                if (!wizard || !form.hasAttribute('data-wizard-active')) throw new Error('Wizard unavailable');
            }
            message('');
            content.querySelector('[data-wizard-heading], a.btn')?.focus({ preventScroll: true });
        } catch {
            if (loading !== request) return;
            clearForm();
            fallback.hidden = false;
            message('Formulir tidak dapat dimuat di sini. Gunakan halaman Tambah Arsip.', true);
        } finally {
            clearTimeout(timer);
            if (loading === request) loading = null;
        }
    }

    trigger.addEventListener('click', function (event) {
        if (event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        event.preventDefault();
        dialog.show(trigger);
    });
    modal.addEventListener('shown.bs.modal', loadForm);
    modal.querySelector('[data-register-again]').addEventListener('click', loadForm);
    modal.addEventListener('hide.bs.modal', function (event) {
        if (saving || (!locked && wizard?.dirty && !window.confirm('Buang isian yang belum disimpan?'))) {
            event.preventDefault();
            return;
        }
        clearForm();
    });
    modal.addEventListener('hidden.bs.modal', function () {
        if (refreshCatalog) window.location.reload();
        else trigger.focus({ preventScroll: true });
    });
    // Bootstrap moves this modal outside main, beyond the ordinary unit switcher's form list.
    document.querySelector('.js-arsip-unit-switcher-form')?.addEventListener('submit', function (event) {
        if (modal.classList.contains('show')) event.preventDefault();
    });
});
</script>
