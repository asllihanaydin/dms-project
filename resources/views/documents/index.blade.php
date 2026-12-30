@extends('layouts.app')

@section('content')
    @if (request()->filled('folder_id') && isset($flatFolders[request('folder_id')]))
        @php
            $activeFilterFolderId = (int) request('folder_id');
            $activeFilterFolderPath = (string) $flatFolders[$activeFilterFolderId];
            $activeFilterFolderParts = explode(' > ', $activeFilterFolderPath);
            $activeFilterFolderName = end($activeFilterFolderParts);
        @endphp
        <script>
            window.DMS_DROP_CONTEXT = {
                folderId: @json($activeFilterFolderId),
                folderName: @json($activeFilterFolderName),
                breadcrumb: @json(str_replace(' > ', ' › ', $activeFilterFolderPath))
            };
        </script>
    @endif
    <div class="page-header flex-between mb-20" style="flex-wrap: wrap; gap: 20px;">
        <div>
            <h1 class="page-title" style="font-size: 1.8rem; color: var(--primary-color);">📂
                {{ __('Tüm Belgeler ve Arşiv') }}</h1>
            <p class="text-muted" style="font-size: 0.95rem;">
                {{ __('Sistemdeki yetkili olduğunuz tüm dokümanlarda arama yapın, filtreleyin ve yönetin.') }}</p>
        </div>

        <div class="header-actions" style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
            <a id="btnExportDocumentsCsv"
                href="{{ route('documents.export-csv', request()->query()) }}"
                class="btn btn-outline-success"
                style="display: flex; align-items: center; gap: 8px; padding: 12px 16px; font-weight: 600;"
                title="{{ __('Aktif filtrelere uyan belgeleri Excel uyumlu CSV olarak indir') }}">
                <i data-lucide="file-spreadsheet" style="width: 18px;"></i> {{ __('Excel / CSV Aktar') }}
            </a>
            <a href="{{ route('documents.calendar') }}" class="btn btn-outline-primary"
                style="display: flex; align-items: center; gap: 8px; padding: 12px 18px; font-weight: 600;">
                <i data-lucide="calendar-range" style="width: 18px;"></i> {{ __('Belge Takvimi') }}
            </a>
            <a href="{{ route('documents.create') }}" class="btn btn-primary"
                style="display: flex; align-items: center; gap: 8px; padding: 12px 24px; font-weight: 600; box-shadow: 0 4px 6px rgba(37, 99, 235, 0.2);">
                <i data-lucide="upload-cloud" style="width: 18px;"></i> {{ __('Yeni Belge Yükle') }}
            </a>
        </div>
    </div>

    <div class="stats-grid mb-30"
        style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 20px;">

        <a href="{{ route('documents.index', array_merge(request()->query(), ['status' => 'published'])) }}"
            class="filter-card theme-success">
            <div class="icon-box"><i data-lucide="check-circle" style="width: 24px; height: 24px;"></i></div>
            <div>
                <div class="card-value">{{ $stats->approved ?? 0 }}</div>
                <div class="card-label">{{ __('ONAYLI BELGELER') }}</div>
            </div>
        </a>

        <a href="{{ route('documents.index', array_merge(request()->query(), ['status' => 'rejected'])) }}"
            class="filter-card theme-danger">
            <div class="icon-box"><i data-lucide="x-circle" style="width: 24px; height: 24px;"></i></div>
            <div>
                <div class="card-value">{{ $stats->rejected ?? 0 }}</div>
                <div class="card-label">{{ __('REDDEDİLENLER') }}</div>
            </div>
        </a>

        <a href="{{ route('documents.index', array_merge(request()->query(), ['privacy' => 'public'])) }}"
            class="filter-card theme-info">
            <div class="icon-box"><i data-lucide="globe" style="width: 24px; height: 24px;"></i></div>
            <div>
                <div class="card-value">{{ $stats->public ?? 0 }}</div>
                <div class="card-label">{{ __('HERKESE AÇIK') }}</div>
            </div>
        </a>

        <a href="{{ route('documents.index', array_merge(request()->query(), ['privacy' => 'secret'])) }}"
            class="filter-card theme-warning">
            <div class="icon-box"><i data-lucide="shield-alert" style="width: 24px; height: 24px;"></i></div>
            <div>
                <div class="card-value">{{ $stats->secret ?? 0 }}</div>
                <div class="card-label">{{ __('GİZLİ BELGELER') }}</div>
            </div>
        </a>

    </div>

    {{-- FAZ 4: KAYITLI FİLTRELERİM & GELİŞMİŞ ARAMA PANELİ --}}
    <div class="filter-panel glass-card mb-30"
        style="padding: 20px; border-radius: 12px; background: #fff; box-shadow: 0 4px 15px rgba(0,0,0,0.03); border: 1px solid var(--border-color);">

        {{-- 1. Kayıtlı Filtrelerim Barı --}}
        <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; padding-bottom: 16px; margin-bottom: 18px; border-bottom: 1px solid #f1f5f9;">
            <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                <span style="font-size: 0.78rem; font-weight: 800; color: #475569; text-transform: uppercase; letter-spacing: 0.5px; display: inline-flex; align-items: center; gap: 5px;">
                    <i data-lucide="bookmark" style="width: 15px; color: var(--primary-color);"></i>
                    {{ __('Kayıtlı Filtrelerim:') }}
                </span>

                @if (isset($savedFilters) && $savedFilters->isNotEmpty())
                    @foreach ($savedFilters as $sf)
                        <div style="display: inline-flex; align-items: center; background: #eff6ff; border: 1px solid #bfdbfe; border-radius: 999px; overflow: hidden;">
                            <a href="{{ route('documents.index', is_array($sf->filters_json) ? $sf->filters_json : []) }}"
                                style="padding: 4px 10px 4px 12px; font-size: 0.8rem; font-weight: 600; color: #1e40af; text-decoration: none;">
                                {{ $sf->name }}
                            </a>
                            <form action="{{ route('saved-filters.destroy', $sf->id) }}" method="POST" style="margin: 0; display: inline-flex;"
                                onsubmit="return confirm('Bu kayıtlı filtreyi silmek istediğinize emin misiniz?');">
                                @csrf
                                @method('DELETE')
                                <button type="submit" title="{{ __('Kayıtlı Filtreyi Sil') }}"
                                    style="background: transparent; border: none; border-left: 1px solid #bfdbfe; color: #dc2626; padding: 4px 8px; cursor: pointer; font-size: 0.8rem; line-height: 1;">
                                    &times;
                                </button>
                            </form>
                        </div>
                    @endforeach
                @else
                    <span style="font-size: 0.8rem; color: var(--text-muted); font-style: italic;">
                        {{ __('Henüz kayıtlı bir filtreniz yok. Aşağıdan kriter seçip kaydedebilirsiniz.') }}
                    </span>
                @endif
            </div>

            {{-- Mevcut Filtreyi Kaydet Formu --}}
            <form action="{{ route('saved-filters.store') }}" method="POST" id="saveCurrentFilterForm"
                style="display: flex; align-items: center; gap: 8px; margin: 0;">
                @csrf
                <input type="hidden" name="module" value="documents">
                <input type="hidden" name="filters_json" id="savedFiltersJsonInput">
                <input type="text" name="name" class="form-control" required maxlength="100"
                    placeholder="{{ __('Filtre adı (Örn: Kalite Kilitli)...') }}"
                    style="height: 34px; font-size: 0.82rem; width: 210px; padding: 4px 10px;">
                <button type="submit" class="btn btn-sm btn-outline-primary"
                    style="height: 34px; display: inline-flex; align-items: center; gap: 5px; white-space: nowrap; font-size: 0.8rem;">
                    <i data-lucide="bookmark-plus" style="width: 14px;"></i> {{ __('Filtreyi Kaydet') }}
                </button>
            </form>
        </div>

        {{-- 2. Gelişmiş Arama ve Filtre Formu --}}
        <form id="searchForm" method="GET" action="{{ route('documents.index') }}">
            <div class="doc-filter-row-1">
                {{-- Kelime ile Ara --}}
                <div style="position: relative;">
                    <label style="font-size: 0.78rem; font-weight: 700; color: var(--text-muted); margin-bottom: 6px; display: block;">
                        {{ __('Kelime ile Ara') }}
                    </label>
                    <i data-lucide="search" style="position: absolute; left: 14px; bottom: 11px; color: var(--text-muted); width: 17px;"></i>
                    <input type="text" id="liveSearchInput" name="q" value="{{ request('q') }}" class="form-control"
                        placeholder="{{ __('Belge Adı, No, Etiket veya OCR İçeriği...') }}"
                        style="width: 100%; height: 40px; padding: 8px 14px 8px 40px; border-radius: 8px; border: 1px solid var(--border-color); font-size: 0.9rem;">
                    <i data-lucide="loader" id="searchSpinner" class="spin"
                        style="position: absolute; right: 14px; bottom: 11px; color: var(--primary-color); width: 17px; display: none;"></i>
                </div>

                {{-- Statü Durumu (AKTİF) --}}
                <div>
                    <label style="font-size: 0.78rem; font-weight: 700; color: var(--text-muted); margin-bottom: 6px; display: block;">
                        {{ __('Statü Durumu') }}
                    </label>
                    <select id="statusFilter" name="status" class="form-control"
                        style="width: 100%; height: 40px; padding: 8px 12px; border-radius: 8px; border: 1px solid var(--border-color); font-size: 0.88rem;">
                        <option value="">{{ __('Tüm Statüler') }}</option>
                        <option value="draft" {{ request('status') === 'draft' ? 'selected' : '' }}>{{ __('Taslak') }}</option>
                        <option value="pending_approval" {{ in_array(request('status'), ['pending', 'pending_approval'], true) ? 'selected' : '' }}>{{ __('Onay Bekleyenler') }}</option>
                        <option value="approved" {{ request('status') === 'approved' ? 'selected' : '' }}>{{ __('Onaylandı (Yayın Bekliyor)') }}</option>
                        <option value="published" {{ request('status') === 'published' ? 'selected' : '' }}>{{ __('Yayında Olanlar') }}</option>
                        <option value="rejected" {{ request('status') === 'rejected' ? 'selected' : '' }}>{{ __('Reddedilenler') }}</option>
                        <option value="archived" {{ request('status') === 'archived' ? 'selected' : '' }}>{{ __('Yürürlükten Kaldırılanlar (Arşiv)') }}</option>
                    </select>
                </div>

                {{-- Gizlilik Seviyesi --}}
                <div>
                    <label style="font-size: 0.78rem; font-weight: 700; color: var(--text-muted); margin-bottom: 6px; display: block;">
                        {{ __('Gizlilik Seviyesi') }}
                    </label>
                    <select id="privacyFilter" name="privacy" class="form-control"
                        style="width: 100%; height: 40px; padding: 8px 12px; border-radius: 8px; border: 1px solid var(--border-color); font-size: 0.88rem;">
                        <option value="">{{ __('Tüm Gizlilikler') }}</option>
                        @if (isset($privacyLevels))
                            @foreach ($privacyLevels as $key => $label)
                                <option value="{{ $key }}" {{ request('privacy') == $key ? 'selected' : '' }}>
                                    {{ __($label) }}
                                </option>
                            @endforeach
                        @endif
                    </select>
                </div>

                {{-- Başlangıç Tarihi --}}
                <div>
                    <label style="font-size: 0.78rem; font-weight: 700; color: var(--text-muted); margin-bottom: 6px; display: block;">
                        {{ __('Başlangıç Tarihi') }}
                    </label>
                    <input type="date" name="start_date" id="startDate" class="form-control"
                        value="{{ request('start_date') }}"
                        style="width: 100%; height: 40px; padding: 8px 10px; border-radius: 8px; border: 1px solid var(--border-color); font-size: 0.88rem;">
                </div>

                {{-- Bitiş Tarihi --}}
                <div>
                    <label style="font-size: 0.78rem; font-weight: 700; color: var(--text-muted); margin-bottom: 6px; display: block;">
                        {{ __('Bitiş Tarihi') }}
                    </label>
                    <input type="date" name="end_date" id="endDate" class="form-control"
                        value="{{ request('end_date') }}"
                        style="width: 100%; height: 40px; padding: 8px 10px; border-radius: 8px; border: 1px solid var(--border-color); font-size: 0.88rem;">
                </div>
            </div>

            {{-- 2. Satır: Departman, Klasör (+Alt Klasörler), Doküman Tipi, Etiket, Sıralama --}}
            <div class="doc-filter-row-2">
                {{-- Departman --}}
                <div>
                    <label style="font-size: 0.78rem; font-weight: 700; color: var(--text-muted); margin-bottom: 6px; display: block;">
                        {{ __('İlgili Departman') }}
                    </label>
                    <select id="departmentFilter" name="department_id" class="form-control"
                        style="width: 100%; height: 40px; padding: 8px 12px; border-radius: 8px; border: 1px solid var(--border-color); font-size: 0.88rem;">
                        <option value="">{{ __('Tüm Departmanlar') }}</option>
                        @foreach ($departments ?? [] as $dept)
                            <option value="{{ $dept->id }}" {{ (string) request('department_id') === (string) $dept->id ? 'selected' : '' }}>
                                {{ $dept->name }}
                            </option>
                        @endforeach
                    </select>
                </div>

                {{-- Klasör --}}
                <div>
                    <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 6px; gap: 8px;">
                        <label style="font-size: 0.78rem; font-weight: 700; color: var(--text-muted); margin: 0;">
                            {{ __('Klasör / Dizin') }}
                        </label>
                        <label style="display: inline-flex; align-items: center; gap: 4px; font-size: 0.74rem; font-weight: 600; color: var(--primary-color); cursor: pointer; margin: 0;"
                            title="{{ __('Seçili klasörün tüm alt klasörlerindeki belgeleri de listele') }}">
                            <input type="checkbox" id="includeSubfoldersFilter" name="include_subfolders" value="1"
                                {{ (!request()->has('include_subfolders') || request()->boolean('include_subfolders')) ? 'checked' : '' }}>
                            {{ __('Alt klasörler dahil') }}
                        </label>
                    </div>
                    <select id="folderFilter" name="folder_id" class="form-control"
                        style="width: 100%; height: 40px; padding: 8px 12px; border-radius: 8px; border: 1px solid var(--border-color); font-size: 0.88rem;">
                        <option value="">{{ __('Tüm Klasörler') }}</option>
                        @foreach ($flatFolders ?? [] as $fId => $fPath)
                            <option value="{{ $fId }}" {{ (string) request('folder_id') === (string) $fId ? 'selected' : '' }}>
                                {{ $fPath }}
                            </option>
                        @endforeach
                    </select>
                </div>

                {{-- Doküman Tipi --}}
                <div>
                    <label style="font-size: 0.78rem; font-weight: 700; color: var(--text-muted); margin-bottom: 6px; display: block;">
                        {{ __('Doküman Tipi') }}
                    </label>
                    <select id="docTypeFilter" name="document_type_id" class="form-control"
                        style="width: 100%; height: 40px; padding: 8px 12px; border-radius: 8px; border: 1px solid var(--border-color); font-size: 0.88rem;">
                        <option value="">{{ __('Tüm Doküman Tipleri') }}</option>
                        @foreach ($documentTypes ?? [] as $dt)
                            <option value="{{ $dt->id }}" {{ (string) request('document_type_id') === (string) $dt->id ? 'selected' : '' }}>
                                {{ $dt->name }}
                            </option>
                        @endforeach
                    </select>
                </div>

                {{-- Etiket --}}
                <div>
                    <label style="font-size: 0.78rem; font-weight: 700; color: var(--text-muted); margin-bottom: 6px; display: block;">
                        {{ __('Etiket') }}
                    </label>
                    <select id="tagFilter" name="tag_id" class="form-control"
                        style="width: 100%; height: 40px; padding: 8px 12px; border-radius: 8px; border: 1px solid var(--border-color); font-size: 0.88rem;">
                        <option value="">{{ __('Tüm Etiketler') }}</option>
                        @foreach ($tags ?? [] as $tag)
                            <option value="{{ $tag->id }}" {{ (string) request('tag_id') === (string) $tag->id ? 'selected' : '' }}>
                                #{{ $tag->name }}
                            </option>
                        @endforeach
                    </select>
                </div>

                {{-- Sıralama --}}
                <div>
                    <label style="font-size: 0.78rem; font-weight: 700; color: var(--text-muted); margin-bottom: 6px; display: block;">
                        {{ __('Sıralama') }}
                    </label>
                    <select id="sortFilter" name="sort" class="form-control"
                        style="width: 100%; height: 40px; padding: 8px 12px; border-radius: 8px; border: 1px solid var(--border-color); font-size: 0.88rem;">
                        <option value="newest" {{ request('sort', 'newest') === 'newest' ? 'selected' : '' }}>{{ __('En Yeni (Yüklenme)') }}</option>
                        <option value="oldest" {{ request('sort') === 'oldest' ? 'selected' : '' }}>{{ __('En Eski (Yüklenme)') }}</option>
                        <option value="updated_desc" {{ request('sort') === 'updated_desc' ? 'selected' : '' }}>{{ __('Son Güncellenen') }}</option>
                        <option value="expire_asc" {{ request('sort') === 'expire_asc' ? 'selected' : '' }}>{{ __('Bitiş Tarihi Yaklaşan') }}</option>
                        <option value="review_asc" {{ request('sort') === 'review_asc' ? 'selected' : '' }}>{{ __('Gözden Geçirme Yaklaşan') }}</option>
                        <option value="title_asc" {{ request('sort') === 'title_asc' ? 'selected' : '' }}>{{ __('Başlık (A → Z)') }}</option>
                        <option value="title_desc" {{ request('sort') === 'title_desc' ? 'selected' : '' }}>{{ __('Başlık (Z → A)') }}</option>
                        <option value="number_asc" {{ request('sort') === 'number_asc' ? 'selected' : '' }}>{{ __('Doküman Kodu (A → Z)') }}</option>
                    </select>
                </div>
            </div>

            {{-- 2.5 Satır: Seçili Doküman Tipine Özel Dinamik Metadata Filtreleri --}}
            <div id="customMetaFiltersBox"
                style="display: none; margin: 14px 0 16px 0; padding: 14px 16px; border-radius: 10px; background: #f8fafc; border: 1px dashed #93c5fd;">
                <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 10px; gap: 8px; flex-wrap: wrap;">
                    <span style="font-size: 0.78rem; font-weight: 800; color: #1e40af; text-transform: uppercase; letter-spacing: 0.4px; display: inline-flex; align-items: center; gap: 6px;">
                        <i data-lucide="sliders-horizontal" style="width: 14px;"></i>
                        {{ __('Doküman Tipine Özel Alan Filtreleri') }}
                        <span id="customMetaFiltersTypeName" style="font-weight: 600; color: #475569; text-transform: none;"></span>
                    </span>
                    <button type="button" id="clearCustomMetaFiltersBtn" class="btn btn-sm btn-outline-secondary"
                        style="font-size: 0.74rem; padding: 3px 9px;">
                        {{ __('Özel Alanları Temizle') }}
                    </button>
                </div>
                <div id="customMetaFiltersGrid"
                    style="display: grid; grid-template-columns: repeat(auto-fill, minmax(210px, 1fr)); gap: 10px;"></div>
            </div>

            {{-- 3. Satır: Özel Durum Filtreleri ve Sıfırlama --}}
            <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 12px;">
                <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
                    <label style="display: inline-flex; align-items: center; gap: 6px; font-size: 0.82rem; font-weight: 600; color: #b45309; background: #fffbeb; border: 1px solid #fcd34d; padding: 7px 11px; border-radius: 8px; cursor: pointer; white-space: nowrap;">
                        <input type="checkbox" id="isLockedFilter" name="is_locked" value="1" {{ request()->boolean('is_locked') ? 'checked' : '' }}>
                        <i data-lucide="lock" style="width: 14px;"></i> {{ __('Sadece Kilitli') }}
                    </label>

                    <label style="display: inline-flex; align-items: center; gap: 6px; font-size: 0.82rem; font-weight: 600; color: #1d4ed8; background: #eff6ff; border: 1px solid #bfdbfe; padding: 7px 11px; border-radius: 8px; cursor: pointer; white-space: nowrap;">
                        <input type="checkbox" id="reviewDueFilter" name="review_due" value="1" {{ request()->boolean('review_due') ? 'checked' : '' }}>
                        <i data-lucide="calendar-clock" style="width: 14px;"></i> {{ __('Gözden Geçirme Yaklaşan') }}
                    </label>

                    <div style="display: inline-flex; align-items: center; gap: 6px; background: #f5f3ff; border: 1px solid #ddd6fe; padding: 4px 10px; border-radius: 8px;">
                        <i data-lucide="user-check" style="width: 14px; color: #6d28d9; flex-shrink: 0;"></i>
                        <select id="subjectUserFilter" name="subject_user_id" class="form-control"
                            style="border: none; background: transparent; font-size: 0.82rem; font-weight: 600; color: #5b21b6; padding: 3px 4px; outline: none; max-width: 240px;">
                            <option value="">{{ __('Tüm Personeller (Özlük)') }}</option>
                            @foreach ($allEmployees ?? [] as $emp)
                                <option value="{{ $emp->id }}" {{ (string) request('subject_user_id') === (string) $emp->id ? 'selected' : '' }}>
                                    {{ $emp->display_label }}{{ !$emp->is_active ? ' [Pasif]' : '' }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <a href="{{ route('documents.index') }}" class="btn btn-outline-secondary" title="{{ __('Tüm Filtreleri Temizle') }}"
                    style="height: 36px; padding: 0 14px; display: inline-flex; align-items: center; gap: 5px; font-size: 0.82rem; white-space: nowrap;">
                    <i data-lucide="rotate-ccw" style="width: 14px;"></i> {{ __('Filtreleri Sıfırla') }}
                </a>
            </div>
        </form>
    </div>

    <div class="card glass-card p-20" style="min-height: 400px; box-shadow: 0 4px 6px rgba(0,0,0,0.02);">
        @include('documents.partials.bulk-actions-bar', [
            'flatFolders' => $flatFolders ?? [],
            'tags' => $tags ?? collect(),
        ])
        <div id="document-list-container" style="transition: opacity 0.2s ease;">
            @include('documents.partials.list')
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            lucide.createIcons();

            const searchInput = document.getElementById('liveSearchInput');
            const startDate = document.getElementById('startDate');
            const endDate = document.getElementById('endDate');
            const statusFilter = document.getElementById('statusFilter');
            const privacyFilter = document.getElementById('privacyFilter');
            const departmentFilter = document.getElementById('departmentFilter');
            const subjectUserFilter = document.getElementById('subjectUserFilter');
            const folderFilter = document.getElementById('folderFilter');
            const includeSubfoldersFilter = document.getElementById('includeSubfoldersFilter');
            const docTypeFilter = document.getElementById('docTypeFilter');
            const tagFilter = document.getElementById('tagFilter');
            const sortFilter = document.getElementById('sortFilter');
            const isLockedFilter = document.getElementById('isLockedFilter');
            const reviewDueFilter = document.getElementById('reviewDueFilter');
            const exportCsvBtn = document.getElementById('btnExportDocumentsCsv');
            const exportCsvBaseUrl = '{{ route('documents.export-csv') }}';
            const listContainer = document.getElementById('document-list-container');
            const spinner = document.getElementById('searchSpinner');
            const saveFilterForm = document.getElementById('saveCurrentFilterForm');
            const savedFiltersJsonInput = document.getElementById('savedFiltersJsonInput');
            const customMetaBox = document.getElementById('customMetaFiltersBox');
            const customMetaGrid = document.getElementById('customMetaFiltersGrid');
            const customMetaTypeName = document.getElementById('customMetaFiltersTypeName');
            const clearCustomMetaBtn = document.getElementById('clearCustomMetaFiltersBtn');
            const docTypeFieldsMap = @json($docTypeFieldsMap ?? []);
            const employeesForFilter = @json($employeesForJs ?? []);
            const initialMetaValues = @json(request()->query('meta', []));
            const initialMetaMinValues = @json(request()->query('meta_min', []));
            const initialMetaMaxValues = @json(request()->query('meta_max', []));

            if (!searchInput || !listContainer) return;

            let debounceTimer;

            function escapeHtmlAttr(val) {
                return String(val ?? '')
                    .replace(/&/g, '&amp;')
                    .replace(/</g, '&lt;')
                    .replace(/>/g, '&gt;')
                    .replace(/"/g, '&quot;')
                    .replace(/'/g, '&#39;');
            }

            function renderCustomMetaFilterInputs(useInitialValues = false) {
                if (!customMetaBox || !customMetaGrid || !docTypeFilter) return;
                const typeId = String(docTypeFilter.value || '');
                const fields = docTypeFieldsMap[typeId];

                if (!typeId || !Array.isArray(fields) || fields.length === 0) {
                    customMetaBox.style.display = 'none';
                    customMetaGrid.innerHTML = '';
                    return;
                }

                const selectedOpt = docTypeFilter.options[docTypeFilter.selectedIndex];
                if (customMetaTypeName && selectedOpt) {
                    customMetaTypeName.textContent = '— ' + selectedOpt.textContent.trim();
                }

                let html = '';
                fields.forEach(f => {
                    if (!f || !f.name) return;
                    const key = String(f.name);
                    const label = String(f.label || key);
                    const fType = String(f.type || 'text').toLowerCase();

                    if (fType === 'number' || fType === 'integer') {
                        const minVal = useInitialValues ? (initialMetaMinValues[key] ?? '') : '';
                        const maxVal = useInitialValues ? (initialMetaMaxValues[key] ?? '') : '';
                        html += `<div>
                            <label style="font-size: 0.74rem; font-weight: 700; color: #334155; margin-bottom: 4px; display: block;">
                                ${escapeHtmlAttr(label)} <span style="color:#64748b; font-weight:500;">(Min – Max)</span>
                            </label>
                            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 6px;">
                                <input type="text" inputmode="decimal" class="form-control dms-meta-filter-input"
                                    data-meta-kind="meta_min" data-meta-key="${escapeHtmlAttr(key)}"
                                    name="meta_min[${escapeHtmlAttr(key)}]" value="${escapeHtmlAttr(minVal)}"
                                    placeholder="Min"
                                    style="height: 36px; padding: 5px 8px; border-radius: 7px; border: 1px solid #cbd5e1; font-size: 0.82rem; background: #fff;">
                                <input type="text" inputmode="decimal" class="form-control dms-meta-filter-input"
                                    data-meta-kind="meta_max" data-meta-key="${escapeHtmlAttr(key)}"
                                    name="meta_max[${escapeHtmlAttr(key)}]" value="${escapeHtmlAttr(maxVal)}"
                                    placeholder="Max"
                                    style="height: 36px; padding: 5px 8px; border-radius: 7px; border: 1px solid #cbd5e1; font-size: 0.82rem; background: #fff;">
                            </div>
                        </div>`;
                    } else if (fType === 'date') {
                        const val = useInitialValues ? (initialMetaValues[key] ?? '') : '';
                        html += `<div>
                            <label style="font-size: 0.74rem; font-weight: 700; color: #334155; margin-bottom: 4px; display: block;">
                                ${escapeHtmlAttr(label)}
                            </label>
                            <input type="date" class="form-control dms-meta-filter-input"
                                data-meta-kind="meta" data-meta-key="${escapeHtmlAttr(key)}"
                                name="meta[${escapeHtmlAttr(key)}]" value="${escapeHtmlAttr(val)}"
                                style="width: 100%; height: 36px; padding: 5px 8px; border-radius: 7px; border: 1px solid #cbd5e1; font-size: 0.82rem; background: #fff;">
                        </div>`;
                    } else if (fType === 'select') {
                        const val = useInitialValues ? (initialMetaValues[key] ?? '') : '';
                        let optsHtml = '<option value="">Tümü</option>';
                        (Array.isArray(f.options) ? f.options : []).forEach(opt => {
                            const sel = String(opt) === String(val) ? ' selected' : '';
                            optsHtml += `<option value="${escapeHtmlAttr(opt)}"${sel}>${escapeHtmlAttr(opt)}</option>`;
                        });
                        html += `<div>
                            <label style="font-size: 0.74rem; font-weight: 700; color: #334155; margin-bottom: 4px; display: block;">
                                ${escapeHtmlAttr(label)}
                            </label>
                            <select class="form-control dms-meta-filter-input"
                                data-meta-kind="meta" data-meta-key="${escapeHtmlAttr(key)}"
                                name="meta[${escapeHtmlAttr(key)}]"
                                style="width: 100%; height: 36px; padding: 5px 8px; border-radius: 7px; border: 1px solid #cbd5e1; font-size: 0.82rem; background: #fff;">${optsHtml}</select>
                        </div>`;
                    } else if (fType === 'user') {
                        const val = useInitialValues ? (initialMetaValues[key] ?? '') : '';
                        let uOptsHtml = '<option value="">Tüm Personeller</option>';
                        employeesForFilter.forEach(emp => {
                            const sel = String(emp.id) === String(val) ? ' selected' : '';
                            uOptsHtml += `<option value="${escapeHtmlAttr(emp.id)}"${sel}>${escapeHtmlAttr(emp.label || emp.name)}</option>`;
                        });
                        html += `<div>
                            <label style="font-size: 0.74rem; font-weight: 700; color: #334155; margin-bottom: 4px; display: block;">
                                ${escapeHtmlAttr(label)}
                            </label>
                            <select class="form-control dms-meta-filter-input"
                                data-meta-kind="meta" data-meta-key="${escapeHtmlAttr(key)}"
                                name="meta[${escapeHtmlAttr(key)}]"
                                style="width: 100%; height: 36px; padding: 5px 8px; border-radius: 7px; border: 1px solid #cbd5e1; font-size: 0.82rem; background: #fff;">${uOptsHtml}</select>
                        </div>`;
                    } else {
                        const val = useInitialValues ? (initialMetaValues[key] ?? '') : '';
                        html += `<div>
                            <label style="font-size: 0.74rem; font-weight: 700; color: #334155; margin-bottom: 4px; display: block;">
                                ${escapeHtmlAttr(label)}
                            </label>
                            <input type="text" class="form-control dms-meta-filter-input"
                                data-meta-kind="meta" data-meta-key="${escapeHtmlAttr(key)}"
                                name="meta[${escapeHtmlAttr(key)}]" value="${escapeHtmlAttr(val)}"
                                placeholder="${escapeHtmlAttr(f.placeholder || (label + ' ara...'))}"
                                style="width: 100%; height: 36px; padding: 5px 9px; border-radius: 7px; border: 1px solid #cbd5e1; font-size: 0.82rem; background: #fff;">
                        </div>`;
                    }
                });

                customMetaGrid.innerHTML = html;
                customMetaBox.style.display = 'block';
                if (typeof lucide !== 'undefined') lucide.createIcons();

                customMetaGrid.querySelectorAll('.dms-meta-filter-input').forEach(inp => {
                    const useChange = inp.tagName === 'SELECT' || inp.type === 'date';
                    inp.addEventListener(useChange ? 'change' : 'input', triggerSearch);
                });
            }

            if (clearCustomMetaBtn && customMetaGrid) {
                clearCustomMetaBtn.addEventListener('click', function () {
                    customMetaGrid.querySelectorAll('.dms-meta-filter-input').forEach(inp => {
                        inp.value = '';
                    });
                    triggerSearch();
                });
            }

            function collectCurrentFilters() {
                const folderVal = folderFilter ? folderFilter.value : '';
                const filters = {
                    q: searchInput ? searchInput.value.trim() : '',
                    start_date: startDate ? startDate.value : '',
                    end_date: endDate ? endDate.value : '',
                    status: statusFilter ? statusFilter.value : '',
                    privacy: privacyFilter ? privacyFilter.value : '',
                    department_id: departmentFilter ? departmentFilter.value : '',
                    subject_user_id: subjectUserFilter ? subjectUserFilter.value : '',
                    folder_id: folderVal,
                    include_subfolders: (folderVal && includeSubfoldersFilter && !includeSubfoldersFilter.checked) ? '0' : '',
                    document_type_id: docTypeFilter ? docTypeFilter.value : '',
                    tag_id: tagFilter ? tagFilter.value : '',
                    sort: (sortFilter && sortFilter.value && sortFilter.value !== 'newest') ? sortFilter.value : '',
                    is_locked: (isLockedFilter && isLockedFilter.checked) ? '1' : '',
                    review_due: (reviewDueFilter && reviewDueFilter.checked) ? '1' : ''
                };

                if (customMetaGrid) {
                    customMetaGrid.querySelectorAll('.dms-meta-filter-input').forEach(inp => {
                        const kind = inp.getAttribute('data-meta-kind');
                        const key = inp.getAttribute('data-meta-key');
                        const val = inp.value.trim();
                        if (kind && key && val !== '') {
                            filters[`${kind}[${key}]`] = val;
                        }
                    });
                }

                return filters;
            }

            function syncExportCsvUrl(filters) {
                if (!exportCsvBtn) return;
                const exportUrl = new URL(exportCsvBaseUrl, window.location.origin);
                Object.keys(filters).forEach(key => {
                    if (filters[key] !== '' && filters[key] !== null && filters[key] !== undefined) {
                        exportUrl.searchParams.set(key, filters[key]);
                    }
                });
                exportCsvBtn.href = exportUrl.toString();
            }

            renderCustomMetaFilterInputs(true);
            syncExportCsvUrl(collectCurrentFilters());

            if (saveFilterForm && savedFiltersJsonInput) {
                saveFilterForm.addEventListener('submit', function () {
                    const flat = collectCurrentFilters();
                    const structured = {};
                    Object.keys(flat).forEach(k => {
                        if (flat[k] === '' || flat[k] === null || flat[k] === undefined) return;
                        const match = k.match(/^(meta|meta_min|meta_max)\[(.+)\]$/);
                        if (match) {
                            if (!structured[match[1]]) structured[match[1]] = {};
                            structured[match[1]][match[2]] = flat[k];
                        } else {
                            structured[k] = flat[k];
                        }
                    });
                    savedFiltersJsonInput.value = JSON.stringify(structured);
                });
            }

            const triggerSearch = () => {
                clearTimeout(debounceTimer);

                if (spinner) spinner.style.display = 'block';
                listContainer.style.opacity = '0.5';

                debounceTimer = setTimeout(() => {
                    const filters = collectCurrentFilters();
                    syncExportCsvUrl(filters);
                    fetchDocuments(filters);
                }, 350);
            };

            searchInput.addEventListener('input', triggerSearch);
            if (docTypeFilter) {
                docTypeFilter.addEventListener('change', function () {
                    renderCustomMetaFilterInputs(false);
                    triggerSearch();
                });
            }
            [
                startDate,
                endDate,
                statusFilter,
                privacyFilter,
                departmentFilter,
                subjectUserFilter,
                folderFilter,
                includeSubfoldersFilter,
                tagFilter,
                sortFilter,
                isLockedFilter,
                reviewDueFilter
            ].forEach(el => {
                if (el) el.addEventListener('change', triggerSearch);
            });

            function fetchDocuments(filters) {
                const url = new URL(window.location.href);

                // Eski meta[...] parametrelerini temizle ki tip değiştiğinde çakışma olmasın
                Array.from(url.searchParams.keys()).forEach(paramKey => {
                    if (/^(meta|meta_min|meta_max)\[/.test(paramKey)) {
                        url.searchParams.delete(paramKey);
                    }
                });

                Object.keys(filters).forEach(key => {
                    if (filters[key]) {
                        url.searchParams.set(key, filters[key]);
                    } else {
                        url.searchParams.delete(key);
                    }
                });

                url.searchParams.delete('page');
                window.history.pushState({}, '', url);

                fetch(url, {
                        method: 'GET',
                        headers: {
                            'X-Requested-With': 'XMLHttpRequest',
                            'Accept': 'text/html'
                        }
                    })
                    .then(response => {
                        if (!response.ok) throw new Error('Sunucu Hatası');
                        return response.text();
                    })
                    .then(html => {
                        listContainer.innerHTML = html;
                        lucide.createIcons();
                    })
                    .catch(error => {
                        console.error('{{ __('Arama hatası') }}', error);
                    })
                    .finally(() => {
                        if (spinner) spinner.style.display = 'none';
                        listContainer.style.opacity = '1';
                    });
            }

            // --- FAVORİ TOGGLE (YILDIZ) İŞLEMİ ---
            const csrfToken = '{{ csrf_token() }}';

            listContainer.addEventListener('click', async function(e) {
                const btn = e.target.closest('.toggle-fav-btn');
                if (!btn) return;

                e.preventDefault();
                e.stopPropagation();

                const docId = btn.getAttribute('data-id');
                const icon = btn.querySelector('.fav-icon');

                const isCurrentlyFav = icon.style.fill !== 'none';
                icon.style.fill = isCurrentlyFav ? 'none' : 'var(--warning-color)';
                btn.style.transform = "scale(1.2)";
                setTimeout(() => btn.style.transform = "scale(1)", 200);

                try {
                    const response = await fetch(`{{ url('/documents') }}/${docId}/favorite`, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': csrfToken,
                            'Accept': 'application/json'
                        }
                    });

                    const data = await response.json();

                    if (!response.ok) throw new Error(data.message || 'Sunucu hatası oluştu');

                    icon.style.fill = data.is_favorited ? 'var(--warning-color)' : 'none';
                } catch (error) {
                    icon.style.fill = isCurrentlyFav ? 'var(--warning-color)' : 'none';
                    console.error('{{ __('Favori işlemi başarısız:') }}', error);
                }
            });
        });
    </script>
    <style>
        @keyframes spin {
            from {
                transform: translateY(-50%) rotate(0deg);
            }

            to {
                transform: translateY(-50%) rotate(360deg);
            }
        }

        .spin {
            animation: spin 1s linear infinite;
        }

        .stat-card {
            padding: 20px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            gap: 15px;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.02);
            text-decoration: none;
            color: inherit;
            transition: all 0.25s ease;
            cursor: pointer;
        }

        .stat-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -2px rgba(0, 0, 0, 0.05);
        }

        .stat-card:active {
            transform: translateY(-1px);
        }

        .theme-success {
            background-color: #f0fdf4;
            color: #166534;
            border: 1px solid #bbf7d0;
        }

        .theme-success .icon-box {
            background-color: #dcfce7;
            color: #16a34a;
        }

        .theme-danger {
            background-color: #fef2f2;
            color: #991b1b;
            border: 1px solid #fecaca;
        }

        .theme-danger .icon-box {
            background-color: #fee2e2;
            color: #dc2626;
        }

        .theme-info {
            background-color: #f0f9ff;
            color: #1e3a8a;
            border: 1px solid #bfdbfe;
        }

        .theme-info .icon-box {
            background-color: #dbeafe;
            color: #2563eb;
        }

        .theme-warning {
            background-color: #fffbeb;
            color: #92400e;
            border: 1px solid #fde68a;
        }

        .theme-warning .icon-box {
            background-color: #fef3c7;
            color: #d97706;
        }

        .theme-primary {
            background-color: #eff6ff;
            color: #1e40af;
            border: 1px solid #bfdbfe;
        }

        .theme-primary .icon-box {
            background-color: #dbeafe;
            color: #1d4ed8;
        }

        .theme-secondary {
            background-color: #f8fafc;
            color: #475569;
            border: 1px solid #e2e8f0;
        }

        .theme-secondary .icon-box {
            background-color: #f1f5f9;
            color: #64748b;
        }

        .badge.theme-success,
        .badge.theme-danger,
        .badge.theme-info,
        .badge.theme-warning,
        .badge.theme-primary,
        .badge.theme-secondary {
            padding: 4px 8px;
            border-radius: 6px;
            font-size: 0.75rem;
            font-weight: 700;
            display: inline-flex;
            align-items: center;
        }

        .filter-card {
            padding: 20px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            gap: 15px;
            text-decoration: none !important;
            transition: all 0.25s cubic-bezier(0.4, 0, 0.2, 1);
            cursor: pointer;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.02);
        }

        .filter-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.08), 0 4px 6px -2px rgba(0, 0, 0, 0.04);
        }

        .filter-card:active {
            transform: translateY(-1px);
        }

        .filter-card .icon-box {
            padding: 12px;
            border-radius: 10px;
        }

        .filter-card .card-value {
            font-size: 1.6rem;
            font-weight: 800;
            line-height: 1;
        }

        .filter-card .card-label {
            font-size: 0.75rem;
            font-weight: 700;
            margin-top: 4px;
            letter-spacing: 0.5px;
            opacity: 0.8;
        }
    </style>
@endpush
