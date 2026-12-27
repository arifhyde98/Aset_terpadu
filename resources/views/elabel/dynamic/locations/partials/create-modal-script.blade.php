<script>
document.addEventListener('DOMContentLoaded', function () {
    const modalEl = document.getElementById(@json($modalId));
    const formEl = document.getElementById(@json($formId));
    const triggerBtn = document.getElementById(@json($triggerId));
    const focusInput = document.getElementById(@json($focusInputId));
    const saveAndAddHidden = formEl ? formEl.querySelector('input[name="save_and_add"]') : null;
    const shouldAutoOpen = @json((bool) $shouldAutoOpen);
    const hasValidationErrors = @json((bool) ($hasValidationErrors ?? false));
    const cleanDefaults = @json($cleanDefaults ?? []);

    if (!modalEl || !formEl || typeof window.bootstrap === 'undefined' || !window.bootstrap.Modal) {
        return;
    }

    // Sembunyikan formulir cadangan HTML hanya jika modal JS berhasil siap
    document.querySelectorAll('.js-location-fallback-container').forEach(function (el) {
        el.classList.add('d-none');
    });

    let isDirty = hasValidationErrors;
    let isSubmitting = false;

    const clearValidationUi = function () {
        formEl.querySelectorAll('.is-invalid').forEach(function (el) {
            el.classList.remove('is-invalid');
            el.removeAttribute('aria-invalid');
        });
        formEl.querySelectorAll('.invalid-feedback').forEach(function (el) {
            el.classList.add('d-none');
        });
    };

    const resetToCleanDefaults = function () {
        Object.keys(cleanDefaults).forEach(function (fieldName) {
            const field = formEl.elements.namedItem(fieldName);
            if (!field) return;
            const targetVal = cleanDefaults[fieldName];
            field.value = targetVal === null || targetVal === undefined ? '' : String(targetVal);
        });
        clearValidationUi();
    };

    const markDirty = function () {
        isDirty = true;
    };

    formEl.addEventListener('input', markDirty);
    formEl.addEventListener('change', markDirty);

    formEl.querySelectorAll('button[data-save-mode]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            if (saveAndAddHidden) {
                saveAndAddHidden.value = btn.dataset.saveMode === 'add_another' ? '1' : '0';
            }
        });
    });

    formEl.addEventListener('submit', function (ev) {
        if (isSubmitting) {
            ev.preventDefault();
            return;
        }
        isSubmitting = true;
        isDirty = false;
        formEl.querySelectorAll('button[type="submit"]').forEach(function (btn) {
            btn.disabled = true;
        });
    });

    modalEl.addEventListener('hide.bs.modal', function (ev) {
        if (isSubmitting || !isDirty) {
            return;
        }
        const ok = window.confirm('Ada isian formulir yang belum disimpan. Tutup dialog dan buang perubahan?');
        if (!ok) {
            ev.preventDefault();
            return;
        }
        resetToCleanDefaults();
        isDirty = false;
        document.dispatchEvent(new CustomEvent('arsip:form-clean', { detail: { form: formEl } }));
    });

    modalEl.addEventListener('shown.bs.modal', function () {
        if (focusInput && typeof focusInput.focus === 'function') {
            focusInput.focus();
            if (typeof focusInput.select === 'function' && focusInput.value) {
                focusInput.select();
            }
        }
    });

    modalEl.addEventListener('hidden.bs.modal', function () {
        isSubmitting = false;
        formEl.querySelectorAll('button[type="submit"]').forEach(function (btn) {
            btn.disabled = false;
        });
        if (triggerBtn && document.body.contains(triggerBtn) && typeof triggerBtn.focus === 'function') {
            triggerBtn.focus({ preventScroll: true });
        }
    });

    if (shouldAutoOpen) {
        bootstrap.Modal.getOrCreateInstance(modalEl).show();
    }
});
</script>
