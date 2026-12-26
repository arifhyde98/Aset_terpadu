/**
 * Pencarian server berpaginasi untuk Arsip Bidang (Layanan, Pemindahan, Unggah Massal).
 * Mendukung paginasi penuh (page=1..N via Muat Lebih Banyak & infinite scroll),
 * filter dinamis (tahun, box_id via getExtraParams), debounce 300ms,
 * AbortController anti-race/lintas unit, pencegahan duplikasi, coba lagi saat gagal,
 * serta nama aksesibel untuk kontrol hasil transformasi Tom Select.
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
    const perPage = Number(options.perPage || 20);
    const statusEl = options.statusEl || (selectEl.dataset.statusTarget ? document.getElementById(selectEl.dataset.statusTarget) : null);

    if (!searchUrl) return null;

    let activeController = null;
    let requestSeq = 0;
    let currentQuery = '';
    let currentPage = 1;
    let lastPage = 1;
    let hasMore = false;
    let totalCount = 0;
    let isLoadingMore = false;
    let lastError = false;
    let loadMoreError = false;
    const itemStore = new Map();
    const loadedKeys = new Set();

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

    let footerEl = null;

    const renderFooter = (instance) => {
        if (!footerEl) return;
        if (isLoadingMore) {
            footerEl.className = 'p-2 border-top bg-body-tertiary text-center small text-secondary';
            footerEl.innerHTML = '<span class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span>Memuat halaman berikutnya...';
            footerEl.classList.remove('d-none');
            return;
        }
        if (loadMoreError) {
            footerEl.className = 'p-2 border-top bg-body-tertiary d-flex justify-content-between align-items-center small text-danger';
            footerEl.innerHTML = '<span>Gagal memuat halaman berikutnya.</span><button type="button" class="btn btn-link btn-sm p-0 js-ts-load-more">Coba lagi</button>';
            footerEl.classList.remove('d-none');
            return;
        }
        if (hasMore) {
            footerEl.className = 'p-2 border-top bg-body-tertiary d-flex justify-content-between align-items-center gap-2 small';
            footerEl.innerHTML = `<span class="text-secondary">Menampilkan ${loadedKeys.size} dari ${totalCount}</span><button type="button" class="btn btn-outline-primary btn-sm py-0 px-2 js-ts-load-more">Muat Lebih Banyak</button>`;
            footerEl.classList.remove('d-none');
            return;
        }
        footerEl.classList.add('d-none');
        footerEl.innerHTML = '';
    };

    const buildSearchUrl = (query, page) => {
        const url = new URL(searchUrl, window.location.origin);
        url.searchParams.set('context', context);
        url.searchParams.set('per_page', String(perPage));
        url.searchParams.set('page', String(page));
        if (query && query.trim() !== '') {
            url.searchParams.set('q', query.trim());
        }
        if (typeof options.getExtraParams === 'function') {
            const extra = options.getExtraParams() || {};
            Object.keys(extra).forEach((k) => {
                if (extra[k] !== null && extra[k] !== undefined && String(extra[k]).trim() !== '') {
                    url.searchParams.set(k, String(extra[k]).trim());
                }
            });
        }
        return url.toString();
    };

    const fetchPage = (query, page, append, callback, instance) => {
        const currentSeq = ++requestSeq;
        if (activeController) {
            activeController.abort();
        }
        activeController = new AbortController();

        if (!append) {
            currentQuery = query;
            currentPage = 1;
            lastPage = 1;
            hasMore = false;
            totalCount = 0;
            lastError = false;
            loadMoreError = false;
            loadedKeys.clear();
            setStatus('Mencari dokumen...');
        } else {
            isLoadingMore = true;
            loadMoreError = false;
            setStatus('Memuat halaman berikutnya...');
            renderFooter(instance);
        }

        fetch(buildSearchUrl(query, page), {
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
                    if (callback) callback();
                    return;
                }
                if (unitId && payload.unit_id && String(payload.unit_id) !== unitId) {
                    if (callback) callback();
                    return;
                }

                const newRows = [];
                (payload.data || []).forEach((row) => {
                    const valKey = valueField === 'register_no' ? String(row.register_no) : String(row.id);
                    const label = `${row.register_no || '-'} — ${row.nama_dokumen || '-'}${row.tahun_dokumen ? ' (' + row.tahun_dokumen + ')' : ''}`;
                    const enriched = { ...row, id: String(row.id), _label: label };
                    itemStore.set(valKey, enriched);
                    if (!loadedKeys.has(valKey)) {
                        loadedKeys.add(valKey);
                        newRows.push(enriched);
                    }
                });

                currentPage = Number(payload.meta?.current_page ?? page);
                lastPage = Number(payload.meta?.last_page ?? currentPage);
                hasMore = Boolean(payload.meta?.has_more ?? (currentPage < lastPage));
                totalCount = Number(payload.meta?.total ?? loadedKeys.size);
                isLoadingMore = false;
                loadMoreError = false;

                setStatus(
                    totalCount > 0
                        ? `Menampilkan ${loadedKeys.size} dari ${totalCount} dokumen yang cocok.`
                        : 'Tidak ada dokumen yang cocok.'
                );

                if (append && instance) {
                    newRows.forEach((r) => instance.addOption(r));
                    instance.refreshOptions(false);
                    renderFooter(instance);
                } else {
                    if (instance) {
                        const selectedVal = instance.getValue();
                        Object.keys(instance.options).forEach((k) => {
                            if (String(k) !== String(selectedVal)) {
                                instance.removeOption(k);
                            }
                        });
                    }
                    if (callback) callback(newRows);
                    renderFooter(instance);
                }
            })
            .catch((err) => {
                if (err && err.name === 'AbortError') {
                    if (callback) callback();
                    return;
                }
                if (currentSeq !== requestSeq) {
                    if (callback) callback();
                    return;
                }
                isLoadingMore = false;
                if (append) {
                    loadMoreError = true;
                    setStatus('Gagal memuat halaman berikutnya. Klik Coba lagi.', true);
                    renderFooter(instance);
                } else {
                    lastError = true;
                    setStatus('Gagal memuat hasil pencarian. Periksa koneksi lalu coba lagi.', true);
                    if (callback) callback();
                    renderFooter(instance);
                }
            });
    };

    const instance = new window.TomSelect(selectEl, {
        valueField: valueField === 'register_no' ? 'register_no' : 'id',
        labelField: '_label',
        searchField: ['register_no', 'nomor_dokumen', 'nama_dokumen'],
        create: false,
        maxOptions: null,
        loadThrottle: 300,
        preload: 'focus',
        allowEmptyOption: true,
        dropdownParent: 'body',
        placeholder: options.placeholder || selectEl.getAttribute('placeholder') || 'Ketik nomor register, nomor, atau nama dokumen...',
        shouldLoad: () => true,
        // Jangan menyaring ulang sisi klien sehingga hasil server page 2..N selalu tampil utuh
        score: () => () => 1,
        load: function (query, callback) {
            fetchPage(query, 1, false, callback, this);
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

            // F05: Pastikan input hasil transformasi Tom Select memiliki nama aksesibel
            if (this.control_input) {
                let accessibleName = selectEl.getAttribute('aria-label') || '';
                if (!accessibleName && selectEl.id) {
                    const linkedLabel = document.querySelector(`label[for="${CSS.escape(selectEl.id)}"]`);
                    if (linkedLabel) {
                        accessibleName = linkedLabel.textContent.replace(/\*/g, '').trim();
                    }
                }
                if (!accessibleName) {
                    accessibleName = options.placeholder || selectEl.getAttribute('placeholder') || 'Cari dokumen arsip';
                }
                this.control_input.setAttribute('aria-label', accessibleName);
                const describedBy = selectEl.getAttribute('aria-describedby');
                if (describedBy) {
                    this.control_input.setAttribute('aria-describedby', describedBy);
                }
            }

            // Footer Muat Lebih Banyak di dalam dropdown
            footerEl = document.createElement('div');
            footerEl.className = 'd-none';
            this.dropdown.appendChild(footerEl);

            this.dropdown.addEventListener('mousedown', (e) => {
                if (e.target && (e.target.classList.contains('js-ts-load-more') || e.target.classList.contains('js-ts-retry'))) {
                    e.preventDefault();
                    e.stopPropagation();
                }
            });

            this.dropdown.addEventListener('click', (e) => {
                if (e.target && e.target.classList.contains('js-ts-retry')) {
                    e.preventDefault();
                    this.loadedSearches = {};
                    this.load(currentQuery);
                } else if (e.target && e.target.classList.contains('js-ts-load-more')) {
                    e.preventDefault();
                    if (!isLoadingMore && hasMore) {
                        fetchPage(currentQuery, currentPage + 1, true, null, this);
                    }
                }
            });

            // Infinite scroll ketika mendekati bawah daftar dropdown
            if (this.dropdown_content) {
                this.dropdown_content.addEventListener('scroll', () => {
                    if (isLoadingMore || !hasMore || loadMoreError) return;
                    const el = this.dropdown_content;
                    if (el.scrollTop + el.clientHeight >= el.scrollHeight - 28) {
                        fetchPage(currentQuery, currentPage + 1, true, null, this);
                    }
                });
            }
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

    instance.reloadArchiveSearch = function () {
        this.loadedSearches = {};
        const q = this.control_input ? this.control_input.value : currentQuery;
        fetchPage(q || '', 1, false, (rows) => {
            (rows || []).forEach((r) => this.addOption(r));
            this.refreshOptions(false);
        }, this);
    };

    instance._archiveItemStore = itemStore;
    if (window.tsInstances) {
        window.tsInstances.set(selectEl, instance);
    }

    return instance;
};
