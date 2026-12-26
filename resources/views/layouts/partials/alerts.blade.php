@if(session('success'))
    <div class="alert alert-success d-flex align-items-center border-0 border-start border-success border-4 rounded-3 shadow-sm mb-4 animate__animated animate__fadeInDown" role="status" aria-live="polite" data-flash-alert="success" data-auto-dismiss="true">
        <i class="bi bi-check-circle-fill fs-5 text-success me-3" aria-hidden="true"></i>
        <div class="fw-medium">{{ session('success') }}</div>
        <button type="button" class="btn-close ms-auto shadow-none" data-bs-dismiss="alert" aria-label="Tutup"></button>
    </div>
@endif

@if(session('error'))
    <div class="alert alert-danger d-flex align-items-center border-0 border-start border-danger border-4 rounded-3 shadow-sm mb-4 animate__animated animate__fadeInDown" role="alert" data-flash-alert="error" data-auto-dismiss="false">
        <i class="bi bi-exclamation-triangle-fill fs-5 text-danger me-3" aria-hidden="true"></i>
        <div class="fw-medium">{{ session('error') }}</div>
        <button type="button" class="btn-close ms-auto shadow-none" data-bs-dismiss="alert" aria-label="Tutup"></button>
    </div>
@endif

@if(session('warning'))
    <div class="alert alert-warning d-flex align-items-center border-0 border-start border-warning border-4 rounded-3 shadow-sm mb-4 animate__animated animate__fadeInDown" role="alert" data-flash-alert="warning" data-auto-dismiss="false">
        <i class="bi bi-exclamation-circle-fill fs-5 text-warning me-3" aria-hidden="true"></i>
        <div class="fw-medium">{{ session('warning') }}</div>
        <button type="button" class="btn-close ms-auto shadow-none" data-bs-dismiss="alert" aria-label="Tutup"></button>
    </div>
@endif

@if ($errors->any())
    <div id="validationErrorSummary" tabindex="-1" class="alert alert-danger d-flex align-items-start border-0 border-start border-danger border-4 rounded-3 shadow-sm mb-4 animate__animated animate__fadeInDown" role="alert" data-flash-alert="validation" data-auto-dismiss="false">
        <i class="bi bi-x-circle-fill fs-5 text-danger me-3 mt-1" aria-hidden="true"></i>
        <div>
            <div class="fw-bold">Periksa kembali isian formulir:</div>
            <ul class="mb-0 small">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
        <button type="button" class="btn-close ms-auto shadow-none" data-bs-dismiss="alert" aria-label="Tutup"></button>
    </div>
@endif
