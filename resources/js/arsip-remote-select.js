/**
 * Pencarian server berpaginasi untuk Arsip Bidang (Layanan, Pemindahan, Unggah Massal).
 * Mendukung paginasi penuh (page=1..N via Muat Lebih Banyak & infinite scroll),
 * filter dinamis (tahun, box_id via getExtraParams), debounce 300ms,
 * AbortController anti-race/lintas unit, pencegahan duplikasi, sinkronisasi cache
 * pencarian berulang (F02-R1: alpha -> beta -> alpha, alpha -> kosong -> alpha),
 * coba lagi saat gagal, serta nama aksesibel untuk kontrol Tom Select.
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
    let hasLoadedOnce = false;
    let currentPage = 1;
    let lastPage = 1;
    let hasMore = false;
    let totalCount = 0;
    let isLoadingPage1 = false;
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

    const clearUnselectedOptions = (inst) => {
        if (!inst) return;
        if (typeof inst.clearOptions === 'function') {
            inst.clearOptions();
            return;
        }
        const selectedVal = inst.getValue();
        const selectedSet = new Set(
            Array.isArray(selectedVal) ? selectedVal.map(String) : (selectedVal !== '' && selectedVal !== null && selectedVal !== undefined ? [String(selectedVal)] : [])
        );
        Object.keys(inst.options).forEach((k) => {
            if (!selectedSet.has(String(k))) {
                inst.removeOption(k, true);
            }
        });
    };

    const resetSearchState = (inst) => {
        if (inst) {
            inst.loadedSearches = {};
            clearUnselectedOptions(inst);
            inst.loadedSearches = {};
        }
        currentPage = 1;
        lastPage = 1;
        hasMore = false;
        totalCount = 0;
        isLoadingMore = false;
        lastError = false;
        loadMoreError = false;
        loadedKeys.clear();
    };

    let footerEl = null;

    const renderFooter = () => {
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
        if (hasMore && !isLoadingPage1 && !lastError) {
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

    const fetchPage = (query, page, append, callback, inst) => {
        const normalizedQuery = String(query ?? '');
        const currentSeq = ++requestSeq;
        if (activeController) {
            activeController.abort();
        }
        activeController = new AbortController();

        if (!append) {
            currentQuery = normalizedQuery;
            isLoadingPage1 = true;
            resetSearchState(inst);
            if (inst) {
                inst.refreshOptions(false);
            }
            renderFooter();
            setStatus('Mencari dokumen...');
        } else {
            isLoadingMore = true;
            loadMoreError = false;
            setStatus('Memuat halaman berikutnya...');
            renderFooter();
        }

        fetch(buildSearchUrl(normalizedQuery, page), {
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
                    isLoadingPage1 = false;
                    isLoadingMore = false;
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

                hasLoadedOnce = true;
                currentPage = Number(payload.meta?.current_page ?? page);
                lastPage = Number(payload.meta?.last_page ?? currentPage);
                hasMore = Boolean(payload.meta?.has_more ?? (currentPage < lastPage));
                totalCount = Number(payload.meta?.total ?? loadedKeys.size);
                isLoadingPage1 = false;
                isLoadingMore = false;
                lastError = false;
                loadMoreError = false;

                setStatus(
                    totalCount > 0
                        ? `Menampilkan ${loadedKeys.size} dari ${totalCount} dokumen yang cocok.`
                        : 'Tidak ada dokumen yang cocok.'
                );

                if (append && inst) {
                    newRows.forEach((r) => inst.addOption(r));
                    inst.refreshOptions(false);
                    inst.loadedSearches = {};
                    renderFooter();
                } else {
                    if (inst) {
                        clearUnselectedOptions(inst);
                    }
                    if (callback) {
                        callback(newRows);
                    } else if (inst) {
                        newRows.forEach((r) => inst.addOption(r));
                        inst.refreshOptions(false);
                    }
                    if (inst) {
                        inst.loadedSearches = {};
                    }
                    renderFooter();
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
                isLoadingPage1 = false;
                isLoadingMore = false;
                if (inst) {
                    inst.loadedSearches = {};
                }
                if (append) {
                    loadMoreError = true;
                    setStatus('Gagal memuat halaman berikutnya. Klik Coba lagi.', true);
                    renderFooter();
                } else {
                    lastError = true;
                    loadedKeys.clear();
                    clearUnselectedOptions(inst);
                    setStatus('Gagal memuat hasil pencarian. Periksa koneksi lalu coba lagi.', true);
                    if (callback) callback();
                    if (inst) inst.refreshOptions(false);
                    renderFooter();
                }
            });
    };

    const instance = new window.TomSelect(selectEl, {
        valueField: valueField === 'register_no' ? 'register_no' : 'id',
        labelField: '_label',
        searchField: ['register_no', 'nomor_dokumen', 'nama_dokumen'],
        create: false,
        maxOptions: null,
        refreshThrottle: 0,
        loadThrottle: 300,
        preload: 'focus',
        allowEmptyOption: true,
        dropdownParent: 'body',
        placeholder: options.placeholder || selectEl.getAttribute('placeholder') || 'Ketik nomor register, nomor, atau nama dokumen...',
        // F02-R1: Tom Select memanggil shouldLoad(query) TEPAT SEBELUM canLoad(query) & load(query).
        // Bersihkan loadedSearches dan opsi lama di sini agar alpha -> beta -> alpha dan
        // alpha -> kosong -> alpha SELALU memicu permintaan baru dan tidak pernah menampilkan opsi lama.
        shouldLoad: function (query) {
            const nextQuery = String(query ?? '');
            this.loadedSearches = {};
            if (nextQuery !== currentQuery) {
                if (activeController) {
                    activeController.abort();
                }
                ++requestSeq;
                currentQuery = nextQuery;
                isLoadingPage1 = true;
                resetSearchState(this);
                renderFooter();
                setStatus('Mencari dokumen...');
            }
            return true;
        },
        // Hanya tampilkan opsi yang merupakan hasil resmi pencarian/halaman aktif (mencegah hasil lama/stale tampil)
        score: function () {
            return function (item) {
                const valKey = valueField === 'register_no' ? String(item.register_no) : String(item.id);
                return loadedKeys.has(valKey) ? 1 : 0;
            };
        },
        load: function (query, callback) {
            this.loadedSearches = {};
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
                if (isLoadingPage1) {
                    return '<div class="p-2 text-secondary small">Mencari dokumen...</div>';
                }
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
                    const q = this.control_input ? this.control_input.value : currentQuery;
                    fetchPage(q || '', 1, false, null, this);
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
        onDropdownOpen: function () {
            if (!hasLoadedOnce && !isLoadingPage1 && !isLoadingMore) {
                this.loadedSearches = {};
                const q = this.control_input ? this.control_input.value : '';
                fetchPage(q || '', 1, false, null, this);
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
        fetchPage(q || '', 1, false, null, this);
    };

    instance._archiveItemStore = itemStore;
    if (window.tsInstances) {
        window.tsInstances.set(selectEl, instance);
    }

    return instance;
};
