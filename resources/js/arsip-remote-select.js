/**
 * Pencarian server berpaginasi untuk Arsip Bidang (Layanan, Pemindahan, Unggah Massal).
 * Memakai TomSelect yang sudah ada tanpa inisialisasi ganda, debounce 300ms,
 * AbortController untuk mencegah respons stale/lintas unit, serta status cari/gagal/coba lagi.
 */
window.initArchiveRemoteSelect = function (selectEl, options = {}) {
    if (!selectEl || !window.TomSelect) return null;
    if (window.tsInstances && window.tsInstances.has(selectEl)) {
        return window.tsInstances.get(selectEl);
    }

    const searchUrl = options.searchUrl || selectEl.dataset.searchUrl;
    const context = options.context || selectEl.dataset.remoteArchiveSelect || 'service';
    const unitId = String(options.unitId || selectEl.dataset.unitId || '');
    const valueField = options.valueField || selectEl.dataset.valueField || 'id';
    const statusEl = options.statusEl || (selectEl.dataset.statusTarget ? document.getElementById(selectEl.dataset.statusTarget) : null);

    if (!searchUrl) return null;

    let activeController = null;
    let requestSeq = 0;
    let lastQuery = '';
    let lastError = false;
    const itemStore = new Map();

    // Seed initial pre-selected option if present
    Array.from(selectEl.options).forEach((opt) => {
        if (opt.value) {
            itemStore.set(String(opt.value), {
                id: opt.dataset.id || opt.value,
                register_no: opt.dataset.registerNo || opt.value,
                nomor_dokumen: opt.dataset.nomorDokumen || '',
                nama_dokumen: opt.dataset.namaDokumen || opt.textContent || '',
                medium: opt.dataset.medium || '',
                box_nomor: opt.dataset.boxNomor || '',
                folder_label: opt.dataset.folderLabel || '',
                has_file: opt.dataset.hasFile === '1',
                _label: opt.textContent,
            });
        }
    });

    const setStatus = (msg, isError = false) => {
        if (!statusEl) return;
        statusEl.textContent = msg;
        statusEl.className = isError ? 'form-text text-danger small' : 'form-text text-secondary small';
    };

    const escapeHtml = (str) => String(str ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');

    const instance = new window.TomSelect(selectEl, {
        valueField: valueField === 'register_no' ? 'register_no' : 'id',
        labelField: '_label',
        searchField: ['register_no', 'nomor_dokumen', 'nama_dokumen'],
        create: false,
        maxOptions: 25,
        loadThrottle: 300,
        preload: 'focus',
        allowEmptyOption: true,
        dropdownParent: 'body',
        placeholder: options.placeholder || selectEl.getAttribute('placeholder') || 'Ketik nomor register, nomor, atau nama dokumen...',
        shouldLoad: () => true,
        load: function (query, callback) {
            lastQuery = query;
            lastError = false;
            const currentSeq = ++requestSeq;

            if (activeController) {
                activeController.abort();
            }
            activeController = new AbortController();

            setStatus('Mencari dokumen...');

            const url = new URL(searchUrl, window.location.origin);
            url.searchParams.set('context', context);
            url.searchParams.set('per_page', '20');
            if (query && query.trim() !== '') {
                url.searchParams.set('q', query.trim());
            }
            if (options.getExtraParams) {
                const extra = options.getExtraParams() || {};
                Object.keys(extra).forEach((k) => {
                    if (extra[k] !== null && extra[k] !== undefined && String(extra[k]).trim() !== '') {
                        url.searchParams.set(k, String(extra[k]).trim());
                    }
                });
            }

            fetch(url.toString(), {
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    ...(unitId ? { 'X-Archive-Unit-Id': unitId } : {}),
                },
                signal: activeController.signal,
            })
                .then((res) => {
                    if (!res.ok) throw new Error('HTTP ' + res.status);
                    return res.json();
                })
                .then((payload) => {
                    if (currentSeq !== requestSeq) {
                        callback();
                        return;
                    }
                    if (unitId && payload.unit_id && String(payload.unit_id) !== unitId) {
                        callback();
                        return;
                    }

                    const rows = (payload.data || []).map((row) => {
                        const valKey = valueField === 'register_no' ? String(row.register_no) : String(row.id);
                        const label = `${row.register_no || '-'} — ${row.nama_dokumen || '-'}${row.tahun_dokumen ? ' (' + row.tahun_dokumen + ')' : ''}`;
                        const enriched = { ...row, id: String(row.id), _label: label };
                        itemStore.set(valKey, enriched);
                        return enriched;
                    });

                    const total = payload.meta?.total ?? rows.length;
                    setStatus(total > 0 ? `Menampilkan ${rows.length} dari ${total} dokumen yang cocok.` : 'Tidak ada dokumen yang cocok.');
                    callback(rows);
                })
                .catch((err) => {
                    if (err && err.name === 'AbortError') {
                        callback();
                        return;
                    }
                    if (currentSeq !== requestSeq) {
                        callback();
                        return;
                    }
                    lastError = true;
                    setStatus('Gagal memuat hasil pencarian. Periksa koneksi lalu coba lagi.', true);
                    callback();
                });
        },
        render: {
            option: function (item) {
                const reg = escapeHtml(item.register_no || '-');
                const nama = escapeHtml(item.nama_dokumen || '-');
                const metaParts = [];
                if (item.nomor_dokumen) metaParts.push(escapeHtml(item.nomor_dokumen));
                if (item.tahun_dokumen) metaParts.push(escapeHtml(item.tahun_dokumen));
                if (item.medium) metaParts.push(escapeHtml(item.medium));
                if (item.box_nomor) metaParts.push('Box: ' + escapeHtml(item.box_nomor));
                return `<div class="py-1"><div class="fw-semibold small"><span class="font-monospace">${reg}</span> — ${nama}</div><div class="text-secondary" style="font-size:0.75rem;">${metaParts.join(' · ')}</div></div>`;
            },
            no_results: function (data) {
                if (lastError) {
                    return '<div class="p-2 small text-danger d-flex justify-content-between align-items-center"><span>Gagal memuat data.</span><button type="button" class="btn btn-link btn-sm p-0 js-ts-retry">Coba lagi</button></div>';
                }
                return `<div class="p-2 text-muted small">Tidak ditemukan "${escapeHtml(data.input)}"</div>`;
            },
            loading: function () {
                return '<div class="p-2 text-secondary small">Mencari dokumen...</div>';
            },
        },
        onInitialize: function () {
            if (selectEl.classList.contains('form-select-sm')) {
                this.wrapper.classList.add('ts-sm');
            }
            this.dropdown.addEventListener('click', (e) => {
                if (e.target && e.target.classList.contains('js-ts-retry')) {
                    e.preventDefault();
                    this.load(lastQuery);
                }
            });
        },
        onChange: function (value) {
            const selected = itemStore.get(String(value)) || null;
            selectEl.dispatchEvent(new CustomEvent('archive:selected', { detail: selected, bubbles: true }));
            selectEl.dispatchEvent(new Event('change', { bubbles: true }));
            if (typeof options.onSelect === 'function') {
                options.onSelect(selected, value);
            }
        },
    });

    instance._archiveItemStore = itemStore;
    if (window.tsInstances) {
        window.tsInstances.set(selectEl, instance);
    }

    return instance;
};
