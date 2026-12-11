@extends('layouts.app')

@push('styles')
<style>
    .drive-toolbar {
        background: #ffffff;
        border: 1px solid #e3e7df;
        border-radius: 10px;
        padding: 14px 16px;
        box-shadow: 0 1px 4px rgba(24, 33, 20, 0.05);
    }

    .drive-surface {
        position: relative;
        background: #ffffff;
        border: 1px solid #e3e7df;
        border-radius: 10px;
        min-height: 460px;
        box-shadow: 0 1px 4px rgba(24, 33, 20, 0.05);
        transition: border-color 0.15s ease, background-color 0.15s ease;
    }

    .drive-surface.drag-active {
        border: 2px dashed var(--tni-olive-deep, #4b5320);
        background-color: rgba(191, 161, 74, 0.08);
    }

    .drive-drag-overlay {
        display: none;
        position: absolute;
        inset: 0;
        z-index: 20;
        background: rgba(255, 255, 255, 0.9);
        border-radius: 10px;
        align-items: center;
        justify-content: center;
        flex-direction: column;
        pointer-events: none;
    }

    .drive-surface.drag-active .drive-drag-overlay {
        display: flex;
    }

    .drive-breadcrumb {
        background: transparent;
        padding: 0;
        margin: 0;
        font-size: 0.92rem;
    }

    .drive-breadcrumb .breadcrumb-item a {
        color: var(--tni-olive-deep, #4b5320);
        font-weight: 600;
    }

    .drive-grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(175px, 1fr));
        gap: 14px;
    }

    .drive-card {
        position: relative;
        min-width: 0;
        border: 1px solid #e5e8e2;
        border-radius: 10px;
        padding: 14px 12px 12px;
        background: #fafbf9;
        cursor: pointer;
        transition: transform 0.12s ease, box-shadow 0.12s ease, border-color 0.12s ease, background-color 0.12s ease;
        user-select: none;
    }

    .drive-card:hover {
        background: #ffffff;
        border-color: var(--tni-gold, #bfa14a);
        box-shadow: 0 4px 12px rgba(24, 33, 20, 0.08);
        transform: translateY(-1px);
    }

    .drive-card.selected {
        background: rgba(191, 161, 74, 0.12);
        border-color: var(--tni-gold, #bfa14a);
    }

    .drive-card-check {
        position: absolute;
        top: 10px;
        left: 10px;
        z-index: 3;
    }

    .drive-card-menu {
        position: absolute;
        top: 6px;
        right: 6px;
        z-index: 4;
    }

    .drive-card-icon {
        font-size: 2.6rem;
        height: 58px;
        display: flex;
        align-items: center;
        justify-content: center;
        margin-top: 8px;
        margin-bottom: 10px;
    }

    .drive-card-name {
        display: block;
        width: 100%;
        font-size: 0.88rem;
        font-weight: 600;
        color: #263022;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
        text-align: center;
    }

    .drive-breadcrumb-label {
        display: inline-block;
        max-width: 200px;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
        vertical-align: bottom;
    }

    .drive-table {
        table-layout: fixed;
        width: 100%;
    }

    .drive-card-meta {
        font-size: 0.74rem;
        color: #6c757d;
        text-align: center;
        margin-top: 2px;
    }

    .drive-table tbody tr {
        cursor: pointer;
    }

    .drive-table tbody tr.selected {
        background-color: rgba(191, 161, 74, 0.12);
    }

    .drive-table td {
        vertical-align: middle;
    }

    .drive-upload-dropzone {
        border: 2px dashed #c8d0c2;
        border-radius: 10px;
        padding: 28px 16px;
        text-align: center;
        background: #f8faf6;
        cursor: pointer;
        transition: border-color 0.15s ease, background-color 0.15s ease;
    }

    .drive-upload-dropzone:hover,
    .drive-upload-dropzone.dragover {
        border-color: var(--tni-olive-deep, #4b5320);
        background: rgba(191, 161, 74, 0.1);
    }

    .drive-file-queue {
        max-height: 220px;
        overflow-y: auto;
    }

    .drive-preview-frame {
        width: 100%;
        height: 70vh;
        border: 0;
        border-radius: 6px;
        background: #f4f6f9;
    }

    .drive-preview-image {
        max-width: 100%;
        max-height: 70vh;
        border-radius: 6px;
        box-shadow: 0 2px 10px rgba(0, 0, 0, 0.12);
    }

    .drive-preview-text {
        max-height: 68vh;
        overflow: auto;
        background: #1e241c;
        color: #e8efe5;
        padding: 16px;
        border-radius: 6px;
        font-size: 0.85rem;
        white-space: pre-wrap;
        word-break: break-word;
    }

    .btn-tni-primary {
        background-color: var(--tni-olive-deep, #4b5320);
        border-color: var(--tni-olive-deep, #4b5320);
        color: #ffffff;
    }

    .btn-tni-primary:hover,
    .btn-tni-primary:focus {
        background-color: var(--tni-olive-hover, #313f2b);
        border-color: var(--tni-olive-hover, #313f2b);
        color: #ffffff;
    }
</style>
@endpush

@section('content-header')
<div class="row mb-2 align-items-center">
    <div class="col-sm-6">
        <h1 class="m-0 font-weight-bold text-dark">
            <i class="fas fa-hdd mr-2 text-olive"></i>Drive Arsip
        </h1>
    </div>
    <div class="col-sm-6 text-sm-right mt-2 mt-sm-0">
        <span class="badge badge-warning px-3 py-2" style="font-size: 0.82rem;">
            <i class="fas fa-info-circle mr-1"></i>
            Batas ukuran maksimal: <strong>{{ $maxFileSizeMb }} MB</strong> per file
        </span>
    </div>
</div>
@endsection

@section('content')
<div class="container-fluid">
    <!-- Toolbar -->
    <div class="drive-toolbar mb-3">
        <div class="row align-items-center">
            <div class="col-lg-5 mb-2 mb-lg-0 d-flex flex-wrap" style="gap: 8px;">
                <button type="button" class="btn btn-tni-primary btn-sm" id="btnOpenUpload">
                    <i class="fas fa-cloud-upload-alt mr-1"></i> Upload File / ZIP
                </button>
                <button type="button" class="btn btn-outline-secondary btn-sm" id="btnNewFolder">
                    <i class="fas fa-folder-plus mr-1"></i> Folder Baru
                </button>
                <button type="button" class="btn btn-outline-secondary btn-sm" id="btnRefresh" title="Muat ulang">
                    <i class="fas fa-sync-alt"></i>
                </button>
            </div>
            <div class="col-lg-7">
                <div class="d-flex flex-wrap justify-content-lg-end align-items-center" style="gap: 8px;">
                    <div class="input-group input-group-sm" style="max-width: 240px;">
                        <div class="input-group-prepend">
                            <span class="input-group-text bg-white"><i class="fas fa-search text-muted"></i></span>
                        </div>
                        <input type="text" id="driveSearch" class="form-control" placeholder="Cari file atau folder...">
                    </div>

                    <select id="driveSort" class="form-control form-control-sm" style="width: auto;">
                        <option value="name:asc">Nama (A - Z)</option>
                        <option value="name:desc">Nama (Z - A)</option>
                        <option value="modified:desc">Terbaru Diubah</option>
                        <option value="modified:asc">Terlama Diubah</option>
                        <option value="size:desc">Ukuran Terbesar</option>
                        <option value="size:asc">Ukuran Terkecil</option>
                    </select>

                    <div class="btn-group btn-group-sm" role="group" aria-label="Mode tampilan">
                        <button type="button" class="btn btn-outline-secondary" id="btnViewGrid" title="Tampilan Grid">
                            <i class="fas fa-th-large"></i>
                        </button>
                        <button type="button" class="btn btn-outline-secondary" id="btnViewList" title="Tampilan List">
                            <i class="fas fa-list"></i>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Main Drive Surface -->
    <div class="drive-surface p-3" id="driveSurface">
        <div class="drive-drag-overlay">
            <i class="fas fa-cloud-upload-alt fa-3x text-olive mb-2"></i>
            <h5 class="font-weight-bold mb-1">Lepaskan file atau arsip ZIP di sini</h5>
            <small class="text-muted">Maksimal {{ $maxFileSizeMb }} MB per file</small>
        </div>

        <!-- Breadcrumb & Summary Bar -->
        <div class="d-flex flex-wrap justify-content-between align-items-center pb-3 mb-3 border-bottom" style="gap: 10px;">
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb drive-breadcrumb" id="driveBreadcrumbs">
                    <li class="breadcrumb-item active">Drive Utama</li>
                </ol>
            </nav>

            <div class="d-flex align-items-center flex-wrap" style="gap: 12px;">
                <div class="custom-control custom-checkbox d-none" id="selectAllWrap">
                    <input type="checkbox" class="custom-control-input" id="driveSelectAll">
                    <label class="custom-control-label small font-weight-semibold text-dark" for="driveSelectAll" style="cursor: pointer;">
                        Pilih Semua
                    </label>
                </div>
                <span class="text-muted small" id="driveSummary">Memuat...</span>
            </div>
        </div>

        <!-- Bulk Action Bar (hidden until items selected) -->
        <div class="alert alert-light border d-none justify-content-between align-items-center flex-wrap py-2 px-3 mb-3" id="bulkBar" style="gap: 8px;">
            <div>
                <strong id="bulkCount">0</strong> item dipilih
            </div>
            <div class="d-flex flex-wrap" style="gap: 6px;">
                <button type="button" class="btn btn-success btn-xs" id="btnBulkDownload">
                    <i class="fas fa-download mr-1"></i> Download (.zip)
                </button>
                <button type="button" class="btn btn-primary btn-xs" id="btnBulkMove">
                    <i class="fas fa-arrows-alt mr-1"></i> Pindahkan
                </button>
                <button type="button" class="btn btn-danger btn-xs" id="btnBulkDelete">
                    <i class="fas fa-trash-alt mr-1"></i> Hapus Terpilih
                </button>
                <button type="button" class="btn btn-outline-secondary btn-xs" id="btnBulkClear">
                    Batal
                </button>
            </div>
        </div>

        <!-- Content Container -->
        <div id="driveContent">
            <div class="text-center py-5 text-muted">
                <i class="fas fa-spinner fa-spin fa-2x mb-2"></i>
                <div>Memuat isi Drive...</div>
            </div>
        </div>
    </div>
</div>

<!-- Modal Upload -->
<div class="modal fade" id="uploadModal" tabindex="-1" role="dialog" aria-labelledby="uploadModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title font-weight-bold" id="uploadModalLabel">
                    <i class="fas fa-cloud-upload-alt mr-2 text-olive"></i>Upload File / Arsip ZIP
                </h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Tutup">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <div class="alert alert-info py-2 px-3 small mb-3">
                    <i class="fas fa-shield-alt mr-1"></i>
                    Anda dapat memilih <strong>banyak file sekaligus</strong> atau file <strong>.zip</strong>.
                    Batas ukuran setiap file adalah <strong>maksimal {{ $maxFileSizeMb }} MB</strong> (termasuk setiap file di dalam arsip ZIP).
                </div>

                <div class="drive-upload-dropzone mb-3" id="uploadDropzone">
                    <i class="fas fa-file-upload fa-2x text-muted mb-2"></i>
                    <div class="font-weight-bold">Klik untuk memilih file atau seret file ke area ini</div>
                    <small class="text-muted">Mendukung upload multiple file &amp; arsip .zip</small>
                    <input type="file" id="uploadFileInput" multiple class="d-none">
                </div>

                <div class="custom-control custom-checkbox mb-3">
                    <input type="checkbox" class="custom-control-input" id="extractZipCheckbox" checked>
                    <label class="custom-control-label" for="extractZipCheckbox">
                        Ekstrak otomatis isi file <code>.zip</code> ke folder saat ini (struktur subfolder dipertahankan)
                    </label>
                </div>

                <div id="uploadQueueContainer" class="d-none">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <span class="small font-weight-bold">Daftar File (<span id="uploadQueueCount">0</span>)</span>
                        <button type="button" class="btn btn-link btn-xs text-danger p-0" id="btnClearQueue">Kosongkan</button>
                    </div>
                    <ul class="list-group list-group-flush border rounded drive-file-queue" id="uploadQueueList"></ul>
                </div>

                <div class="progress mt-3 d-none" id="uploadProgressWrap" style="height: 20px;">
                    <div class="progress-bar progress-bar-striped progress-bar-animated bg-success" id="uploadProgressBar"
                        role="progressbar" style="width: 0%;">0%</div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal" id="btnCancelUpload">Tutup</button>
                <button type="button" class="btn btn-tni-primary btn-sm" id="btnStartUpload" disabled>
                    <i class="fas fa-upload mr-1"></i> Mulai Upload
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Modal Move -->
<div class="modal fade" id="moveModal" tabindex="-1" role="dialog" aria-labelledby="moveModalLabel" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title font-weight-bold" id="moveModalLabel">
                    <i class="fas fa-folder-open mr-2 text-olive"></i>Pindahkan Item
                </h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Tutup">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <p class="small text-muted mb-2">
                    Memindahkan: <strong id="moveItemName" class="text-dark"></strong>
                </p>
                <div class="form-group mb-0">
                    <label for="moveDestinationSelect" class="small font-weight-bold">Folder Tujuan</label>
                    <select id="moveDestinationSelect" class="form-control"></select>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal">Batal</button>
                <button type="button" class="btn btn-tni-primary btn-sm" id="btnConfirmMove">
                    <i class="fas fa-check mr-1"></i> Pindahkan
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Modal Preview -->
<div class="modal fade" id="previewModal" tabindex="-1" role="dialog" aria-labelledby="previewModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title font-weight-bold text-truncate" id="previewModalLabel" style="max-width: 80%;">
                    Pratinjau File
                </h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Tutup">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body text-center" id="previewModalBody"></div>
            <div class="modal-footer">
                <a href="#" class="btn btn-tni-primary btn-sm" id="btnPreviewDownload">
                    <i class="fas fa-download mr-1"></i> Download
                </a>
                <button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal">Tutup</button>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
(function () {
    const ROUTES = {
        list: @json(route('drive.list')),
        folders: @json(route('drive.folders')),
        createFolder: @json(route('drive.folder.create')),
        upload: @json(route('drive.upload')),
        rename: @json(route('drive.rename')),
        move: @json(route('drive.move')),
        delete: @json(route('drive.delete')),
        download: @json(route('drive.download')),
        downloadBulk: @json(route('drive.download.bulk')),
        preview: @json(route('drive.preview')),
    };

    const MAX_FILE_SIZE_BYTES = {{ $maxFileSizeBytes }};
    const CSRF_TOKEN = document.querySelector('meta[name="csrf-token"]').getAttribute('content');

    const state = {
        path: '',
        search: '',
        sort: 'name',
        dir: 'asc',
        viewMode: localStorage.getItem('sip_drive_view') || 'grid',
        items: [],
        selected: new Set(),
        uploadQueue: [],
        moveTargetPaths: [],
    };

    const els = {
        surface: document.getElementById('driveSurface'),
        content: document.getElementById('driveContent'),
        breadcrumbs: document.getElementById('driveBreadcrumbs'),
        summary: document.getElementById('driveSummary'),
        selectAllWrap: document.getElementById('selectAllWrap'),
        selectAllCheckbox: document.getElementById('driveSelectAll'),
        search: document.getElementById('driveSearch'),
        sort: document.getElementById('driveSort'),
        btnViewGrid: document.getElementById('btnViewGrid'),
        btnViewList: document.getElementById('btnViewList'),
        btnRefresh: document.getElementById('btnRefresh'),
        btnNewFolder: document.getElementById('btnNewFolder'),
        btnOpenUpload: document.getElementById('btnOpenUpload'),
        bulkBar: document.getElementById('bulkBar'),
        bulkCount: document.getElementById('bulkCount'),
        btnBulkDownload: document.getElementById('btnBulkDownload'),
        btnBulkMove: document.getElementById('btnBulkMove'),
        btnBulkDelete: document.getElementById('btnBulkDelete'),
        btnBulkClear: document.getElementById('btnBulkClear'),
        uploadDropzone: document.getElementById('uploadDropzone'),
        uploadFileInput: document.getElementById('uploadFileInput'),
        extractZipCheckbox: document.getElementById('extractZipCheckbox'),
        uploadQueueContainer: document.getElementById('uploadQueueContainer'),
        uploadQueueCount: document.getElementById('uploadQueueCount'),
        uploadQueueList: document.getElementById('uploadQueueList'),
        btnClearQueue: document.getElementById('btnClearQueue'),
        btnStartUpload: document.getElementById('btnStartUpload'),
        uploadProgressWrap: document.getElementById('uploadProgressWrap'),
        uploadProgressBar: document.getElementById('uploadProgressBar'),
        moveItemName: document.getElementById('moveItemName'),
        moveDestinationSelect: document.getElementById('moveDestinationSelect'),
        btnConfirmMove: document.getElementById('btnConfirmMove'),
        previewModalLabel: document.getElementById('previewModalLabel'),
        previewModalBody: document.getElementById('previewModalBody'),
        btnPreviewDownload: document.getElementById('btnPreviewDownload'),
    };

    function escapeHtml(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function formatBytes(bytes) {
        if (!bytes || bytes <= 0) return '0 B';
        const units = ['B', 'KB', 'MB', 'GB'];
        const i = Math.min(Math.floor(Math.log(bytes) / Math.log(1024)), units.length - 1);
        return (i === 0 ? bytes : (bytes / Math.pow(1024, i)).toFixed(2)) + ' ' + units[i];
    }

    function getItemIcon(item) {
        if (item.type === 'folder') {
            return '<i class="fas fa-folder text-warning"></i>';
        }
        const ext = (item.extension || '').toLowerCase();
        if (['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp'].includes(ext)) {
            return '<i class="fas fa-file-image text-purple"></i>';
        }
        if (ext === 'pdf') {
            return '<i class="fas fa-file-pdf text-danger"></i>';
        }
        if (['xls', 'xlsx', 'csv'].includes(ext)) {
            return '<i class="fas fa-file-excel text-success"></i>';
        }
        if (['doc', 'docx'].includes(ext)) {
            return '<i class="fas fa-file-word text-primary"></i>';
        }
        if (['ppt', 'pptx'].includes(ext)) {
            return '<i class="fas fa-file-powerpoint text-orange"></i>';
        }
        if (['zip', 'rar', '7z', 'tar', 'gz'].includes(ext)) {
            return '<i class="fas fa-file-archive text-secondary"></i>';
        }
        if (['txt', 'md', 'json', 'log'].includes(ext)) {
            return '<i class="fas fa-file-alt text-info"></i>';
        }
        return '<i class="fas fa-file text-muted"></i>';
    }

    function updateViewToggleButtons() {
        els.btnViewGrid.classList.toggle('active', state.viewMode === 'grid');
        els.btnViewList.classList.toggle('active', state.viewMode === 'list');
    }

    function syncSelectAllState() {
        const total = state.items.length;
        const selectedCount = state.selected.size;

        if (total === 0) {
            els.selectAllWrap.classList.add('d-none');
            els.selectAllCheckbox.checked = false;
            els.selectAllCheckbox.indeterminate = false;
        } else {
            els.selectAllWrap.classList.remove('d-none');
            els.selectAllCheckbox.checked = selectedCount === total;
            els.selectAllCheckbox.indeterminate = selectedCount > 0 && selectedCount < total;
        }

        const listCheckAll = document.getElementById('checkAllItems');
        if (listCheckAll) {
            listCheckAll.checked = total > 0 && selectedCount === total;
            listCheckAll.indeterminate = selectedCount > 0 && selectedCount < total;
        }
    }

    function toggleSelectAll(checked) {
        if (checked) {
            state.items.forEach((i) => state.selected.add(i.path));
        } else {
            state.selected.clear();
        }
        updateBulkBar();
        renderItems();
    }

    function updateBulkBar() {
        const count = state.selected.size;
        els.bulkCount.textContent = count;
        if (count > 0) {
            els.bulkBar.classList.remove('d-none');
            els.bulkBar.classList.add('d-flex');
        } else {
            els.bulkBar.classList.add('d-none');
            els.bulkBar.classList.remove('d-flex');
        }
        syncSelectAllState();
    }

    async function loadDirectory(path = state.path) {
        state.path = path;
        state.selected.clear();
        updateBulkBar();

        const params = new URLSearchParams({
            path: state.path,
            search: state.search,
            sort: state.sort,
            dir: state.dir,
        });

        try {
            const resp = await fetch(`${ROUTES.list}?${params.toString()}`, {
                headers: { 'Accept': 'application/json' },
            });
            const data = await resp.json();
            if (!resp.ok) {
                throw new Error(data.message || 'Gagal memuat folder.');
            }

            state.items = data.items || [];
            renderBreadcrumbs(data.breadcrumbs || []);
            renderSummary(data.summary || {});
            renderItems();
            syncSelectAllState();
        } catch (err) {
            els.content.innerHTML = `
                <div class="text-center py-5 text-danger">
                    <i class="fas fa-exclamation-triangle fa-2x mb-2"></i>
                    <div>${escapeHtml(err.message)}</div>
                </div>`;
        }
    }

    function renderBreadcrumbs(breadcrumbs) {
        els.breadcrumbs.innerHTML = breadcrumbs.map((crumb, idx) => {
            const isLast = idx === breadcrumbs.length - 1;
            const icon = idx === 0 ? '<i class="fas fa-home mr-1"></i>' : '';
            const label = `<span class="drive-breadcrumb-label" title="${escapeHtml(crumb.name)}">${escapeHtml(crumb.name)}</span>`;
            if (isLast) {
                return `<li class="breadcrumb-item active">${icon}${label}</li>`;
            }
            return `<li class="breadcrumb-item"><a href="#" data-crumb-path="${escapeHtml(crumb.path)}">${icon}${label}</a></li>`;
        }).join('');
    }

    function renderSummary(summary) {
        const folders = summary.folder_count ?? 0;
        const files = summary.file_count ?? 0;
        const size = summary.total_size_formatted ?? '0 B';
        els.summary.textContent = `${folders} folder • ${files} file • ${size}`;
    }

    function renderItems() {
        if (!state.items.length) {
            const emptyMsg = state.search
                ? `Tidak ditemukan item untuk pencarian "${escapeHtml(state.search)}".`
                : 'Folder ini masih kosong. Klik "Upload File / ZIP" atau seret file ke sini.';
            els.content.innerHTML = `
                <div class="text-center py-5 text-muted">
                    <i class="far fa-folder-open fa-3x mb-3 opacity-50"></i>
                    <div class="font-weight-semibold mb-1">Belum ada berkas</div>
                    <small>${emptyMsg}</small>
                </div>`;
            return;
        }

        if (state.viewMode === 'list') {
            renderListView();
        } else {
            renderGridView();
        }
    }

    function buildActionMenu(item) {
        const previewBtn = item.previewable
            ? `<a class="dropdown-item" href="#" data-action="preview" data-path="${escapeHtml(item.path)}"><i class="fas fa-eye mr-2 text-info"></i>Pratinjau</a>`
            : '';
        const openBtn = item.type === 'folder'
            ? `<a class="dropdown-item" href="#" data-action="open" data-path="${escapeHtml(item.path)}"><i class="fas fa-folder-open mr-2 text-warning"></i>Buka Folder</a>`
            : '';
        const downloadLabel = item.type === 'folder' ? 'Download (.zip)' : 'Download';

        return `
            <div class="dropdown-menu dropdown-menu-right shadow-sm">
                ${openBtn}
                ${previewBtn}
                <a class="dropdown-item" href="${ROUTES.download}?path=${encodeURIComponent(item.path)}">
                    <i class="fas fa-download mr-2 text-success"></i>${downloadLabel}
                </a>
                <a class="dropdown-item" href="#" data-action="rename" data-path="${escapeHtml(item.path)}">
                    <i class="fas fa-edit mr-2 text-primary"></i>Ubah Nama
                </a>
                <a class="dropdown-item" href="#" data-action="move" data-path="${escapeHtml(item.path)}">
                    <i class="fas fa-arrows-alt mr-2 text-secondary"></i>Pindahkan
                </a>
                <div class="dropdown-divider"></div>
                <a class="dropdown-item text-danger" href="#" data-action="delete" data-path="${escapeHtml(item.path)}">
                    <i class="fas fa-trash-alt mr-2"></i>Hapus
                </a>
            </div>`;
    }

    function renderGridView() {
        const cards = state.items.map((item) => {
            const isSelected = state.selected.has(item.path);
            return `
                <div class="drive-card ${isSelected ? 'selected' : ''}" data-item-path="${escapeHtml(item.path)}" data-item-type="${item.type}">
                    <div class="drive-card-check">
                        <input type="checkbox" class="item-checkbox" data-path="${escapeHtml(item.path)}" ${isSelected ? 'checked' : ''}>
                    </div>
                    <div class="dropdown drive-card-menu">
                        <button class="btn btn-link btn-sm text-muted px-2 py-1" type="button" data-toggle="dropdown" aria-expanded="false">
                            <i class="fas fa-ellipsis-v"></i>
                        </button>
                        ${buildActionMenu(item)}
                    </div>
                    <div class="drive-card-icon">${getItemIcon(item)}</div>
                    <div class="drive-card-name" title="${escapeHtml(item.name)}">${escapeHtml(item.name)}</div>
                    <div class="drive-card-meta">${escapeHtml(item.size_formatted)}</div>
                </div>`;
        }).join('');

        els.content.innerHTML = `<div class="drive-grid">${cards}</div>`;
    }

    function renderListView() {
        const allChecked = state.items.length > 0 && state.items.every((i) => state.selected.has(i.path));
        const rows = state.items.map((item) => {
            const isSelected = state.selected.has(item.path);
            return `
                <tr class="${isSelected ? 'selected' : ''}" data-item-path="${escapeHtml(item.path)}" data-item-type="${item.type}">
                    <td class="text-center">
                        <input type="checkbox" class="item-checkbox" data-path="${escapeHtml(item.path)}" ${isSelected ? 'checked' : ''}>
                    </td>
                    <td>
                        <div class="d-flex align-items-center" style="min-width: 0;">
                            <span class="mr-2 flex-shrink-0">${getItemIcon(item)}</span>
                            <span class="font-weight-semibold text-dark text-truncate" title="${escapeHtml(item.name)}">${escapeHtml(item.name)}</span>
                        </div>
                    </td>
                    <td class="text-muted small text-nowrap">${escapeHtml(item.modified_formatted)}</td>
                    <td class="text-muted small text-nowrap">${escapeHtml(item.size_formatted)}</td>
                    <td class="text-right text-nowrap">
                        <div class="dropdown">
                            <button class="btn btn-link btn-sm text-muted" type="button" data-toggle="dropdown" aria-expanded="false">
                                <i class="fas fa-ellipsis-v"></i>
                            </button>
                            ${buildActionMenu(item)}
                        </div>
                    </td>
                </tr>`;
        }).join('');

        els.content.innerHTML = `
            <div class="table-responsive">
                <table class="table table-hover table-sm drive-table mb-0">
                    <thead class="thead-light">
                        <tr>
                            <th class="text-center" style="width: 40px;">
                                <input type="checkbox" id="checkAllItems" ${allChecked ? 'checked' : ''}>
                            </th>
                            <th>Nama</th>
                            <th class="text-nowrap" style="width: 155px;">Terakhir Diubah</th>
                            <th class="text-nowrap" style="width: 105px;">Ukuran</th>
                            <th class="text-right text-nowrap" style="width: 65px;">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>${rows}</tbody>
                </table>
            </div>`;
    }

    function findItemByPath(path) {
        return state.items.find((i) => i.path === path);
    }

    function openItem(item) {
        if (!item) return;
        if (item.type === 'folder') {
            loadDirectory(item.path);
        } else if (item.previewable) {
            openPreviewModal(item);
        } else {
            window.location.href = `${ROUTES.download}?path=${encodeURIComponent(item.path)}`;
        }
    }

    async function openPreviewModal(item) {
        const previewUrl = `${ROUTES.preview}?path=${encodeURIComponent(item.path)}`;
        const downloadUrl = `${ROUTES.download}?path=${encodeURIComponent(item.path)}`;
        const ext = (item.extension || '').toLowerCase();

        els.previewModalLabel.textContent = item.name;
        els.btnPreviewDownload.setAttribute('href', downloadUrl);

        if (['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp'].includes(ext)) {
            els.previewModalBody.innerHTML = `<img src="${previewUrl}" alt="${escapeHtml(item.name)}" class="drive-preview-image">`;
        } else if (ext === 'pdf') {
            els.previewModalBody.innerHTML = `<iframe src="${previewUrl}" class="drive-preview-frame"></iframe>`;
        } else {
            els.previewModalBody.innerHTML = '<div class="py-4 text-muted"><i class="fas fa-spinner fa-spin mr-2"></i>Memuat pratinjau...</div>';
            try {
                const resp = await fetch(previewUrl);
                const text = await resp.text();
                els.previewModalBody.innerHTML = `<pre class="drive-preview-text text-left mb-0">${escapeHtml(text)}</pre>`;
            } catch (err) {
                els.previewModalBody.innerHTML = '<div class="text-danger py-4">Gagal memuat pratinjau teks.</div>';
            }
        }

        $('#previewModal').modal('show');
    }

    async function promptNewFolder() {
        const { value: folderName } = await Swal.fire({
            title: 'Buat Folder Baru',
            input: 'text',
            inputPlaceholder: 'Masukkan nama folder...',
            showCancelButton: true,
            confirmButtonText: 'Buat Folder',
            cancelButtonText: 'Batal',
            confirmButtonColor: '#4b5320',
            inputValidator: (value) => {
                if (!value || !value.trim()) {
                    return 'Nama folder tidak boleh kosong.';
                }
            },
        });

        if (!folderName) return;

        try {
            const resp = await fetch(ROUTES.createFolder, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': CSRF_TOKEN,
                },
                body: JSON.stringify({ path: state.path, name: folderName.trim() }),
            });
            const data = await resp.json();
            if (!resp.ok) throw new Error(data.message || 'Gagal membuat folder.');

            Swal.fire({ type: 'success', title: 'Berhasil', text: data.message, timer: 1600, showConfirmButton: false });
            loadDirectory();
        } catch (err) {
            Swal.fire({ type: 'error', title: 'Gagal', text: err.message });
        }
    }

    async function promptRename(item) {
        const { value: newName } = await Swal.fire({
            title: 'Ubah Nama',
            input: 'text',
            inputValue: item.name,
            showCancelButton: true,
            confirmButtonText: 'Simpan',
            cancelButtonText: 'Batal',
            confirmButtonColor: '#4b5320',
            inputValidator: (value) => {
                if (!value || !value.trim()) {
                    return 'Nama tidak boleh kosong.';
                }
            },
        });

        if (!newName || newName.trim() === item.name) return;

        try {
            const resp = await fetch(ROUTES.rename, {
                method: 'PATCH',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': CSRF_TOKEN,
                },
                body: JSON.stringify({ path: item.path, new_name: newName.trim() }),
            });
            const data = await resp.json();
            if (!resp.ok) throw new Error(data.message || 'Gagal mengubah nama.');

            Swal.fire({ type: 'success', title: 'Berhasil', text: data.message, timer: 1500, showConfirmButton: false });
            loadDirectory();
        } catch (err) {
            Swal.fire({ type: 'error', title: 'Gagal', text: err.message });
        }
    }

    async function openMoveModal(itemsOrItem) {
        const list = Array.isArray(itemsOrItem) ? itemsOrItem : [itemsOrItem];
        if (!list.length) return;

        state.moveTargetPaths = list.map((i) => i.path);
        els.moveItemName.textContent = list.length === 1
            ? list[0].name
            : `${list.length} item terpilih`;
        els.moveDestinationSelect.innerHTML = '<option value="">Memuat daftar folder...</option>';
        $('#moveModal').modal('show');

        const selectedFolderPaths = list.filter((i) => i.type === 'folder').map((i) => i.path);

        try {
            const resp = await fetch(ROUTES.folders, { headers: { 'Accept': 'application/json' } });
            const data = await resp.json();
            const folders = data.folders || [];

            els.moveDestinationSelect.innerHTML = folders
                .filter((f) => !selectedFolderPaths.some((fp) => f.path === fp || f.path.startsWith(fp + '/')))
                .map((f) => {
                    const indent = '\u00A0\u00A0'.repeat(f.depth);
                    const prefix = f.depth > 0 ? '└ ' : '';
                    return `<option value="${escapeHtml(f.path)}">${indent}${prefix}${escapeHtml(f.label)}</option>`;
                })
                .join('');
        } catch (err) {
            els.moveDestinationSelect.innerHTML = '<option value="">Gagal memuat folder</option>';
        }
    }

    async function confirmMove() {
        if (!state.moveTargetPaths.length) return;

        const payload = state.moveTargetPaths.length === 1
            ? { path: state.moveTargetPaths[0], destination: els.moveDestinationSelect.value }
            : { paths: state.moveTargetPaths, destination: els.moveDestinationSelect.value };

        try {
            const resp = await fetch(ROUTES.move, {
                method: 'PATCH',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': CSRF_TOKEN,
                },
                body: JSON.stringify(payload),
            });
            const data = await resp.json();
            if (!resp.ok) throw new Error(data.message || 'Gagal memindahkan item.');

            $('#moveModal').modal('hide');
            Swal.fire({ type: 'success', title: 'Berhasil', text: data.message, timer: 1500, showConfirmButton: false });
            loadDirectory();
        } catch (err) {
            Swal.fire({ type: 'error', title: 'Gagal', text: err.message });
        }
    }

    async function confirmDelete(paths) {
        if (!paths.length) return;

        const label = paths.length === 1 ? `"${paths[0].split('/').pop()}"` : `${paths.length} item terpilih`;
        const confirm = await Swal.fire({
            type: 'warning',
            title: 'Hapus Item?',
            text: `Anda yakin ingin menghapus ${label}? Tindakan ini tidak dapat dibatalkan.`,
            showCancelButton: true,
            confirmButtonText: 'Ya, Hapus',
            cancelButtonText: 'Batal',
            confirmButtonColor: '#c82333',
        });

        if (!confirm || (!confirm.isConfirmed && !confirm.value)) return;

        try {
            const resp = await fetch(ROUTES.delete, {
                method: 'DELETE',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': CSRF_TOKEN,
                },
                body: JSON.stringify({ paths }),
            });
            const data = await resp.json();
            if (!resp.ok) throw new Error(data.message || 'Gagal menghapus item.');

            Swal.fire({ type: 'success', title: 'Terhapus', text: data.message, timer: 1500, showConfirmButton: false });
            loadDirectory();
        } catch (err) {
            Swal.fire({ type: 'error', title: 'Gagal', text: err.message });
        }
    }

    // Upload Queue Management
    function isFileAllowedInQueue(file) {
        const isZip = file.name.toLowerCase().endsWith('.zip');
        const extractZip = els.extractZipCheckbox.checked;
        if (isZip && extractZip) {
            return true; // tiap file di dalam ZIP divalidasi <= 10 MB di server
        }
        return file.size <= MAX_FILE_SIZE_BYTES;
    }

    function addFilesToQueue(fileList) {
        Array.from(fileList || []).forEach((file) => {
            state.uploadQueue.push(file);
        });
        renderUploadQueue();
    }

    function renderUploadQueue() {
        const queue = state.uploadQueue;
        els.uploadQueueCount.textContent = queue.length;

        if (!queue.length) {
            els.uploadQueueContainer.classList.add('d-none');
            els.btnStartUpload.disabled = true;
            return;
        }

        els.uploadQueueContainer.classList.remove('d-none');
        let validCount = 0;

        els.uploadQueueList.innerHTML = queue.map((file, index) => {
            const allowed = isFileAllowedInQueue(file);
            if (allowed) validCount++;
            const isZip = file.name.toLowerCase().endsWith('.zip');
            const statusBadge = allowed
                ? (isZip && els.extractZipCheckbox.checked
                    ? '<span class="badge badge-info ml-2">ZIP (Ekstrak)</span>'
                    : '<span class="badge badge-success ml-2">Siap</span>')
                : '<span class="badge badge-danger ml-2">Melebihi 10 MB</span>';

            return `
                <li class="list-group-item py-2 px-3 d-flex justify-content-between align-items-center ${allowed ? '' : 'list-group-item-danger'}">
                    <div class="text-truncate pr-2" style="max-width: 78%;">
                        <span class="font-weight-semibold small">${escapeHtml(file.name)}</span>
                        <small class="text-muted ml-2">${formatBytes(file.size)}</small>
                        ${statusBadge}
                    </div>
                    <button type="button" class="btn btn-link btn-xs text-danger p-0" data-remove-queue="${index}" title="Hapus dari daftar">
                        <i class="fas fa-times"></i>
                    </button>
                </li>`;
        }).join('');

        els.btnStartUpload.disabled = validCount === 0;
    }

    async function startUpload() {
        const validFiles = state.uploadQueue.filter(isFileAllowedInQueue);
        const clientRejected = state.uploadQueue
            .filter((f) => !isFileAllowedInQueue(f))
            .map((f) => ({
                name: f.name,
                reason: `Ukuran file (${formatBytes(f.size)}) melebihi batas maksimal 10 MB.`,
            }));

        if (!validFiles.length) return;

        els.btnStartUpload.disabled = true;
        els.uploadProgressWrap.classList.remove('d-none');
        els.uploadProgressBar.style.width = '0%';
        els.uploadProgressBar.textContent = '0%';

        const batchSize = 10; // aman dari limit max_file_uploads=20 PHP
        const totalBatches = Math.ceil(validFiles.length / batchSize);
        let allUploaded = [];
        let allRejected = [...clientRejected];

        try {
            for (let b = 0; b < totalBatches; b++) {
                const chunk = validFiles.slice(b * batchSize, (b + 1) * batchSize);
                const formData = new FormData();
                formData.append('path', state.path);
                formData.append('extract_zip', els.extractZipCheckbox.checked ? '1' : '0');
                chunk.forEach((file) => formData.append('files[]', file));

                const resp = await fetch(ROUTES.upload, {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': CSRF_TOKEN,
                    },
                    body: formData,
                });

                const data = await resp.json();
                if (Array.isArray(data.uploaded)) {
                    allUploaded = allUploaded.concat(data.uploaded);
                }
                if (Array.isArray(data.rejected)) {
                    allRejected = allRejected.concat(data.rejected);
                } else if (!resp.ok && data.message) {
                    allRejected.push({ name: 'Batch ' + (b + 1), reason: data.message });
                }

                const pct = Math.round(((b + 1) / totalBatches) * 100);
                els.uploadProgressBar.style.width = `${pct}%`;
                els.uploadProgressBar.textContent = `${pct}%`;
            }

            state.uploadQueue = [];
            els.uploadFileInput.value = '';
            renderUploadQueue();
            $('#uploadModal').modal('hide');
            await loadDirectory();

            if (allRejected.length === 0) {
                Swal.fire({
                    type: 'success',
                    title: 'Upload Selesai',
                    text: `${allUploaded.length} file berhasil diunggah.`,
                    timer: 2000,
                    showConfirmButton: false,
                });
            } else {
                const rejectedHtml = allRejected.slice(0, 10)
                    .map((r) => `<li class="text-left small"><strong>${escapeHtml(r.name)}</strong>: ${escapeHtml(r.reason)}</li>`)
                    .join('');
                const moreNote = allRejected.length > 10
                    ? `<div class="small text-muted mt-1">...dan ${allRejected.length - 10} file lainnya.</div>`
                    : '';

                Swal.fire({
                    type: allUploaded.length > 0 ? 'warning' : 'error',
                    title: allUploaded.length > 0 ? 'Upload Selesai Sebagian' : 'Upload Ditolak',
                    html: `
                        <p class="mb-2">${allUploaded.length} file berhasil, ${allRejected.length} file ditolak:</p>
                        <ul class="pl-3 mb-0">${rejectedHtml}</ul>
                        ${moreNote}`,
                });
            }
        } catch (err) {
            Swal.fire({ type: 'error', title: 'Gagal Upload', text: err.message });
        } finally {
            els.uploadProgressWrap.classList.add('d-none');
            els.btnStartUpload.disabled = state.uploadQueue.filter(isFileAllowedInQueue).length === 0;
        }
    }

    // Event Bindings
    els.breadcrumbs.addEventListener('click', function (e) {
        const link = e.target.closest('a[data-crumb-path]');
        if (!link) return;
        e.preventDefault();
        loadDirectory(link.getAttribute('data-crumb-path'));
    });

    els.content.addEventListener('click', function (e) {
        const actionEl = e.target.closest('[data-action]');
        if (actionEl) {
            e.preventDefault();
            e.stopPropagation();
            const action = actionEl.getAttribute('data-action');
            const itemPath = actionEl.getAttribute('data-path');
            const item = findItemByPath(itemPath);
            if (!item) return;

            if (action === 'open') loadDirectory(item.path);
            else if (action === 'preview') openPreviewModal(item);
            else if (action === 'rename') promptRename(item);
            else if (action === 'move') openMoveModal(item);
            else if (action === 'delete') confirmDelete([item.path]);
            return;
        }

        if (e.target.closest('.dropdown')) return;

        if (e.target.id === 'checkAllItems') {
            toggleSelectAll(e.target.checked);
            return;
        }

        if (e.target.classList.contains('item-checkbox')) {
            e.stopPropagation();
            const itemPath = e.target.getAttribute('data-path');
            if (e.target.checked) state.selected.add(itemPath);
            else state.selected.delete(itemPath);
            updateBulkBar();
            const holder = e.target.closest('[data-item-path]');
            if (holder) holder.classList.toggle('selected', e.target.checked);
            return;
        }

        const itemEl = e.target.closest('[data-item-path]');
        if (itemEl) {
            const item = findItemByPath(itemEl.getAttribute('data-item-path'));
            openItem(item);
        }
    });

    let searchTimer = null;
    els.search.addEventListener('input', function () {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(() => {
            state.search = els.search.value.trim();
            loadDirectory();
        }, 250);
    });

    els.sort.addEventListener('change', function () {
        const [sort, dir] = els.sort.value.split(':');
        state.sort = sort;
        state.dir = dir;
        loadDirectory();
    });

    els.btnViewGrid.addEventListener('click', function () {
        state.viewMode = 'grid';
        localStorage.setItem('sip_drive_view', 'grid');
        updateViewToggleButtons();
        renderItems();
    });

    els.btnViewList.addEventListener('click', function () {
        state.viewMode = 'list';
        localStorage.setItem('sip_drive_view', 'list');
        updateViewToggleButtons();
        renderItems();
    });

    els.btnRefresh.addEventListener('click', () => loadDirectory());
    els.btnNewFolder.addEventListener('click', promptNewFolder);
    els.btnOpenUpload.addEventListener('click', () => $('#uploadModal').modal('show'));
    els.btnConfirmMove.addEventListener('click', confirmMove);

    function triggerBulkDownload(paths) {
        if (!paths.length) return;
        const form = document.createElement('form');
        form.method = 'POST';
        form.action = ROUTES.downloadBulk;
        form.style.display = 'none';

        const csrfInput = document.createElement('input');
        csrfInput.type = 'hidden';
        csrfInput.name = '_token';
        csrfInput.value = CSRF_TOKEN;
        form.appendChild(csrfInput);

        paths.forEach((p) => {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = 'paths[]';
            input.value = p;
            form.appendChild(input);
        });

        document.body.appendChild(form);
        form.submit();
        document.body.removeChild(form);
    }

    els.btnBulkDownload.addEventListener('click', () => triggerBulkDownload(Array.from(state.selected)));
    els.btnBulkMove.addEventListener('click', () => {
        const selectedItems = Array.from(state.selected)
            .map((p) => findItemByPath(p))
            .filter(Boolean);
        if (selectedItems.length) {
            openMoveModal(selectedItems);
        }
    });
    els.btnBulkDelete.addEventListener('click', () => confirmDelete(Array.from(state.selected)));
    els.btnBulkClear.addEventListener('click', () => toggleSelectAll(false));
    els.selectAllCheckbox.addEventListener('change', (e) => toggleSelectAll(e.target.checked));

    // Upload Modal Events
    els.uploadDropzone.addEventListener('click', () => els.uploadFileInput.click());
    els.uploadFileInput.addEventListener('change', (e) => {
        addFilesToQueue(e.target.files);
        e.target.value = '';
    });

    els.uploadDropzone.addEventListener('dragover', (e) => {
        e.preventDefault();
        els.uploadDropzone.classList.add('dragover');
    });
    els.uploadDropzone.addEventListener('dragleave', () => {
        els.uploadDropzone.classList.remove('dragover');
    });
    els.uploadDropzone.addEventListener('drop', (e) => {
        e.preventDefault();
        els.uploadDropzone.classList.remove('dragover');
        addFilesToQueue(e.dataTransfer.files);
    });

    els.extractZipCheckbox.addEventListener('change', renderUploadQueue);
    els.btnClearQueue.addEventListener('click', () => {
        state.uploadQueue = [];
        renderUploadQueue();
    });
    els.uploadQueueList.addEventListener('click', (e) => {
        const btn = e.target.closest('[data-remove-queue]');
        if (!btn) return;
        const idx = parseInt(btn.getAttribute('data-remove-queue'), 10);
        state.uploadQueue.splice(idx, 1);
        renderUploadQueue();
    });
    els.btnStartUpload.addEventListener('click', startUpload);

    // Drag & Drop directly onto Drive surface
    let dragCounter = 0;
    els.surface.addEventListener('dragenter', (e) => {
        e.preventDefault();
        dragCounter++;
        els.surface.classList.add('drag-active');
    });
    els.surface.addEventListener('dragover', (e) => {
        e.preventDefault();
    });
    els.surface.addEventListener('dragleave', () => {
        dragCounter = Math.max(0, dragCounter - 1);
        if (dragCounter === 0) {
            els.surface.classList.remove('drag-active');
        }
    });
    els.surface.addEventListener('drop', (e) => {
        e.preventDefault();
        dragCounter = 0;
        els.surface.classList.remove('drag-active');
        if (e.dataTransfer.files && e.dataTransfer.files.length > 0) {
            addFilesToQueue(e.dataTransfer.files);
            $('#uploadModal').modal('show');
        }
    });

    // Clear iframe on preview modal close
    $('#previewModal').on('hidden.bs.modal', function () {
        els.previewModalBody.innerHTML = '';
    });

    // Init
    updateViewToggleButtons();
    loadDirectory('');
})();
</script>
@endpush
