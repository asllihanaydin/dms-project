@extends('layouts.app')

@section('content')
    <div class="page-header flex-between mb-20" style="flex-wrap: wrap; gap: 16px;">
        <div>
            <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
                <h1 class="page-title" style="margin: 0; font-size: 1.6rem; color: var(--primary-color);">
                    📋 {{ __('ISO 10013 Doküman Ana Listesi (Master List)') }}
                </h1>
                @include('partials.iso10013-tip', ['tip' => 'master_list'])
            </div>
            <p class="text-muted" style="margin: 6px 0 0 0; font-size: 0.92rem;">
                {{ __('Yürürlükteki, gözden geçirme bekleyen ve yürürlükten kaldırılan tüm dokümanların güncel revizyon ve ISO 10013:2021 uyum kaydı.') }}
            </p>
        </div>

        <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
            <a href="{{ route('documents.master-list.audit-pack', request()->query()) }}"
                class="btn btn-primary"
                title="{{ __('Mevcut filtrelere göre Master Liste PDF + Excel + Denetime Hazırlık ve Eksikler Raporunu tek ZIP olarak indir') }}"
                style="display: inline-flex; align-items: center; gap: 7px; font-weight: 700; background: linear-gradient(135deg, #1e3a8a, #2563eb); border: none;">
                <i data-lucide="package-check" style="width: 17px;"></i> {{ __('Denetim Paketi (ZIP)') }}
            </a>
            <a href="{{ route('documents.master-list.export', array_merge(request()->query(), ['format' => 'pdf'])) }}"
                class="btn btn-outline-danger" style="display: inline-flex; align-items: center; gap: 7px; font-weight: 600;">
                <i data-lucide="file-text" style="width: 17px;"></i> {{ __('PDF') }}
            </a>
            <a href="{{ route('documents.master-list.export', array_merge(request()->query(), ['format' => 'csv'])) }}"
                class="btn btn-outline-success" style="display: inline-flex; align-items: center; gap: 7px; font-weight: 600;">
                <i data-lucide="file-spreadsheet" style="width: 17px;"></i> {{ __('Excel / CSV') }}
            </a>
            <button type="button" onclick="openIso10013GuideModal()" class="btn btn-outline-primary"
                style="display: inline-flex; align-items: center; gap: 7px; font-weight: 600;">
                <i data-lucide="book-open-check" style="width: 17px;"></i> {{ __('ISO Rehberi') }}
            </button>
        </div>
    </div>

    {{-- ÖZET KPI KARTLARI --}}
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(190px, 1fr)); gap: 14px; margin-bottom: 20px;">
        <a href="{{ route('documents.master-list', ['scope' => 'active']) }}"
            style="text-decoration: none; background: #fff; border: 1px solid {{ $scope === 'active' ? '#16a34a' : 'var(--border-color)' }}; border-left: 4px solid #16a34a; border-radius: 10px; padding: 14px 16px;">
            <div style="font-size: 0.76rem; font-weight: 700; color: #166534; text-transform: uppercase;">{{ __('Yürürlükte (Aktif)') }}</div>
            <div style="font-size: 1.55rem; font-weight: 800; color: #15803d; margin-top: 4px;">{{ $summary->active_count }}</div>
        </a>

        <a href="{{ route('documents.master-list', ['scope' => 'active', 'review_state' => 'overdue']) }}"
            style="text-decoration: none; background: #fff; border: 1px solid {{ request('review_state') === 'overdue' ? '#dc2626' : 'var(--border-color)' }}; border-left: 4px solid #dc2626; border-radius: 10px; padding: 14px 16px;">
            <div style="font-size: 0.76rem; font-weight: 700; color: #991b1b; text-transform: uppercase;">{{ __('Gözden Geçirme Geciken') }}</div>
            <div style="font-size: 1.55rem; font-weight: 800; color: #dc2626; margin-top: 4px;">{{ $summary->review_overdue }}</div>
        </a>

        <a href="{{ route('documents.master-list', ['scope' => 'obsolete']) }}"
            style="text-decoration: none; background: #fff; border: 1px solid {{ $scope === 'obsolete' ? '#64748b' : 'var(--border-color)' }}; border-left: 4px solid #64748b; border-radius: 10px; padding: 14px 16px;">
            <div style="font-size: 0.76rem; font-weight: 700; color: #475569; text-transform: uppercase;">{{ __('Yürürlükten Kaldırılan') }}</div>
            <div style="font-size: 1.55rem; font-weight: 800; color: #334155; margin-top: 4px;">{{ $summary->obsolete_count }}</div>
        </a>

        <a href="{{ route('documents.master-list', ['scope' => 'draft']) }}"
            style="text-decoration: none; background: #fff; border: 1px solid {{ $scope === 'draft' ? '#d97706' : 'var(--border-color)' }}; border-left: 4px solid #d97706; border-radius: 10px; padding: 14px 16px;">
            <div style="font-size: 0.76rem; font-weight: 700; color: #92400e; text-transform: uppercase;">{{ __('Taslak / Onay Bekleyen') }}</div>
            <div style="font-size: 1.55rem; font-weight: 800; color: #b45309; margin-top: 4px;">{{ $summary->draft_count }}</div>
        </a>

        <a href="{{ route('documents.master-list', ['scope' => 'all', 'origin' => 'external']) }}"
            style="text-decoration: none; background: #fff; border: 1px solid {{ request('origin') === 'external' ? '#2563eb' : 'var(--border-color)' }}; border-left: 4px solid #2563eb; border-radius: 10px; padding: 14px 16px;">
            <div style="font-size: 0.76rem; font-weight: 700; color: #1e40af; text-transform: uppercase;">{{ __('Dış Kaynaklı (Md. 4.4.6)') }}</div>
            <div style="font-size: 1.55rem; font-weight: 800; color: #1d4ed8; margin-top: 4px;">{{ $summary->external_count }}</div>
        </a>
    </div>

    {{-- KALİTE KOKPİTİ: TEK BAKIŞTA ISO EKSİKLERİ --}}
    <div style="background: linear-gradient(135deg, #f8fafc, #eff6ff); border: 1px solid #cbd5e1; border-radius: 12px; padding: 12px 16px; margin-bottom: 18px; display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 12px;">
        <div style="display: flex; align-items: center; gap: 8px;">
            <i data-lucide="radar" style="width: 18px; color: #1d4ed8;"></i>
            <strong style="font-size: 0.86rem; color: #1e3a8a;">{{ __('Kalite Kokpiti (Aktif Belgelerde Hızlı Eksik Tespiti):') }}</strong>
        </div>
        <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
            <a href="{{ route('documents.master-list', ['scope' => 'active', 'missing_filter' => 'no_review']) }}"
                style="text-decoration: none; display: inline-flex; align-items: center; gap: 6px; padding: 5px 11px; border-radius: 999px; font-size: 0.76rem; font-weight: 700; background: {{ request('missing_filter') === 'no_review' ? '#d97706' : '#fffbeb' }}; color: {{ request('missing_filter') === 'no_review' ? '#fff' : '#92400e' }}; border: 1px solid #fcd34d;">
                ⚠️ {{ __('Gözden Geçirme Eksik:') }} <span>{{ $summary->missing_review }}</span>
            </a>
            <a href="{{ route('documents.master-list', ['scope' => 'active', 'missing_filter' => 'no_retention']) }}"
                style="text-decoration: none; display: inline-flex; align-items: center; gap: 6px; padding: 5px 11px; border-radius: 999px; font-size: 0.76rem; font-weight: 700; background: {{ request('missing_filter') === 'no_retention' ? '#ea580c' : '#fff7ed' }}; color: {{ request('missing_filter') === 'no_retention' ? '#fff' : '#9a3412' }}; border: 1px solid #fdba74;">
                🗄️ {{ __('Saklama Süresi 0 Yıl:') }} <span>{{ $summary->missing_retention }}</span>
            </a>
            <a href="{{ route('documents.master-list', ['scope' => 'active', 'missing_filter' => 'expired']) }}"
                style="text-decoration: none; display: inline-flex; align-items: center; gap: 6px; padding: 5px 11px; border-radius: 999px; font-size: 0.76rem; font-weight: 700; background: {{ request('missing_filter') === 'expired' ? '#dc2626' : '#fef2f2' }}; color: {{ request('missing_filter') === 'expired' ? '#fff' : '#991b1b' }}; border: 1px solid #fca5a5;">
                ⏰ {{ __('Geçerliliği Dolmuş:') }} <span>{{ $summary->expired_active }}</span>
            </a>
            <span style="display: inline-flex; align-items: center; gap: 5px; padding: 5px 11px; border-radius: 999px; font-size: 0.76rem; font-weight: 800; background: #dcfce7; color: #166534; border: 1px solid #86efac;">
                📊 {{ __('Liste Ort. Uyum:') }} %{{ $summary->avg_score ?? 0 }}
            </span>
        </div>
    </div>

    {{-- FİLTRE PANELİ --}}
    <div class="card glass-card mb-20" style="padding: 18px; border-radius: 12px; border: 1px solid var(--border-color); background: #fff;">
        <form method="GET" action="{{ route('documents.master-list') }}"
            style="display: grid; grid-template-columns: 1.5fr 1fr 1.15fr 1fr 1fr 0.9fr 1fr auto; gap: 10px; align-items: end;">
            <div>
                <label style="font-size: 0.76rem; font-weight: 700; color: var(--text-muted); display: block; margin-bottom: 4px;">{{ __('Arama') }}</label>
                <input type="text" name="q" value="{{ request('q') }}" class="form-control"
                    placeholder="{{ __('Kod, başlık veya içerik...') }}" style="height: 38px; font-size: 0.85rem;">
            </div>
            <div>
                <label style="font-size: 0.76rem; font-weight: 700; color: var(--text-muted); display: block; margin-bottom: 4px;">{{ __('Kapsam') }}</label>
                <select name="scope" class="form-control" style="height: 38px; font-size: 0.85rem;">
                    <option value="active" {{ $scope === 'active' ? 'selected' : '' }}>{{ __('Yürürlükte (Aktif)') }}</option>
                    <option value="obsolete" {{ $scope === 'obsolete' ? 'selected' : '' }}>{{ __('Yürürlükten Kaldırılan') }}</option>
                    <option value="draft" {{ $scope === 'draft' ? 'selected' : '' }}>{{ __('Taslak / Onay Bekleyen') }}</option>
                    <option value="all" {{ $scope === 'all' ? 'selected' : '' }}>{{ __('Tümü') }}</option>
                </select>
            </div>
            <div>
                <label style="font-size: 0.76rem; font-weight: 700; color: #1d4ed8; display: block; margin-bottom: 4px;">{{ __('ISO Standardı') }}</label>
                <select name="iso_standard" class="form-control" style="height: 38px; font-size: 0.84rem; border-color: {{ !empty($selectedIsoStandard) ? '#2563eb' : 'var(--border-color)' }};">
                    <option value="">{{ __('Tüm ISO Standartları') }}</option>
                    @foreach (($isoStandards ?? []) as $isoStd)
                        <option value="{{ $isoStd['id'] }}" {{ ($selectedIsoStandard ?? '') === $isoStd['id'] ? 'selected' : '' }}>
                            {{ $isoStd['code'] }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div>
                <label style="font-size: 0.76rem; font-weight: 700; color: var(--text-muted); display: block; margin-bottom: 4px;">{{ __('Departman') }}</label>
                <select name="department_id" class="form-control" style="height: 38px; font-size: 0.85rem;">
                    <option value="">{{ __('Tümü') }}</option>
                    @foreach ($departments as $dept)
                        <option value="{{ $dept->id }}" {{ (string) request('department_id') === (string) $dept->id ? 'selected' : '' }}>{{ $dept->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label style="font-size: 0.76rem; font-weight: 700; color: var(--text-muted); display: block; margin-bottom: 4px;">{{ __('Doküman Tipi') }}</label>
                <select name="document_type_id" class="form-control" style="height: 38px; font-size: 0.85rem;">
                    <option value="">{{ __('Tümü') }}</option>
                    @foreach ($documentTypes as $dt)
                        <option value="{{ $dt->id }}" {{ (string) request('document_type_id') === (string) $dt->id ? 'selected' : '' }}>{{ $dt->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label style="font-size: 0.76rem; font-weight: 700; color: var(--text-muted); display: block; margin-bottom: 4px;">{{ __('Kaynak (4.4.6)') }}</label>
                <select name="origin" class="form-control" style="height: 38px; font-size: 0.85rem;">
                    <option value="">{{ __('Tümü') }}</option>
                    <option value="internal" {{ request('origin') === 'internal' ? 'selected' : '' }}>{{ __('İç Kaynaklı') }}</option>
                    <option value="external" {{ request('origin') === 'external' ? 'selected' : '' }}>{{ __('Dış Kaynaklı') }}</option>
                </select>
            </div>
            <div>
                <label style="font-size: 0.76rem; font-weight: 700; color: var(--text-muted); display: block; margin-bottom: 4px;">{{ __('Gözden Geçirme') }}</label>
                <select name="review_state" class="form-control" style="height: 38px; font-size: 0.85rem;">
                    <option value="">{{ __('Tümü') }}</option>
                    <option value="overdue" {{ request('review_state') === 'overdue' ? 'selected' : '' }}>{{ __('Süresi Geçmiş') }}</option>
                    <option value="upcoming" {{ request('review_state') === 'upcoming' ? 'selected' : '' }}>{{ __('30 Gün İçinde') }}</option>
                    <option value="missing" {{ request('review_state') === 'missing' ? 'selected' : '' }}>{{ __('Tarih Girilmemiş') }}</option>
                </select>
            </div>
            <div style="display: flex; gap: 6px;">
                <button type="submit" class="btn btn-primary" style="height: 38px; padding: 0 14px;">{{ __('Filtrele') }}</button>
                <a href="{{ route('documents.master-list') }}" class="btn btn-outline-secondary" style="height: 38px; padding: 0 10px; display: inline-flex; align-items: center;">
                    <i data-lucide="rotate-ccw" style="width: 15px;"></i>
                </a>
            </div>
        </form>
    </div>

    {{-- ANA LİSTE TABLOSU --}}
    <div class="card" style="background: #fff; border: 1px solid var(--border-color); border-radius: 12px; overflow: hidden;">
        <div class="table-responsive">
            <table class="table" style="width: 100%; border-collapse: collapse; font-size: 0.86rem;">
                <thead style="background: #f8fafc; border-bottom: 2px solid var(--border-color); color: var(--text-muted);">
                    <tr>
                        <th style="padding: 12px 14px;">{{ __('Doküman Kodu & Başlık') }}</th>
                        <th style="padding: 12px 10px;">{{ __('Tip & Kaynak') }}</th>
                        <th style="padding: 12px 10px;">{{ __('Klasör / Departman') }}</th>
                        <th style="padding: 12px 10px; text-align: center;">{{ __('Güncel Revizyon') }}</th>
                        <th style="padding: 12px 10px; text-align: center;">{{ __('Gözden Geçirme') }}</th>
                        <th style="padding: 12px 10px; text-align: center;">{{ __('Saklama (Böl/Arş)') }}</th>
                        <th style="padding: 12px 10px; text-align: center;">{{ __('Durum') }}</th>
                        <th style="padding: 12px 14px; text-align: center;">{{ __('ISO 10013 Uyum') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($documents as $doc)
                        @php
                            $eval = $evaluations[$doc->id] ?? ['score' => 0, 'level' => 'low', 'origin' => 'internal', 'external_source' => null];
                            $scoreBg = $eval['level'] === 'high' ? '#dcfce7' : ($eval['level'] === 'medium' ? '#fef3c7' : '#fee2e2');
                            $scoreColor = $eval['level'] === 'high' ? '#166534' : ($eval['level'] === 'medium' ? '#92400e' : '#991b1b');
                            $reviewPast = $doc->review_at && \Carbon\Carbon::parse($doc->review_at)->startOfDay()->isPast() && in_array($doc->status, ['published', 'approved'], true);
                        @endphp
                        <tr style="border-bottom: 1px solid #f1f5f9;">
                            <td style="padding: 12px 14px;">
                                <a href="{{ route('documents.show', $doc->id) }}" style="font-weight: 700; color: var(--primary-color); text-decoration: none;">
                                    {{ $doc->document_number }}
                                </a>
                                <div style="font-weight: 500; color: var(--text-color); margin-top: 2px;">{{ $doc->title }}</div>
                                @if (!empty($eval['applicable_standards']))
                                    <div style="display: flex; flex-wrap: wrap; gap: 4px; margin-top: 5px;">
                                        @foreach ($eval['applicable_standards'] as $appStd)
                                            @php $bClr = $appStd['badge_color'] ?? '#1d4ed8'; @endphp
                                            <span style="font-size: 0.66rem; font-weight: 700; color: {{ !empty($appStd['is_core']) ? '#1d4ed8' : $bClr }}; background: {{ !empty($appStd['is_core']) ? '#eff6ff' : '#fff' }}; border: 1px solid {{ $bClr }}; padding: 1px 6px; border-radius: 999px;"
                                                title="{{ $appStd['name'] }}">
                                                {{ $appStd['code'] }}
                                            </span>
                                        @endforeach
                                    </div>
                                @endif
                            </td>
                            <td style="padding: 12px 10px;">
                                <div>{{ $doc->documentType?->name ?? '-' }}</div>
                                @if ($eval['origin'] === 'external')
                                    <span class="badge" style="background: #eff6ff; color: #1d4ed8; border: 1px solid #bfdbfe; font-size: 0.7rem; padding: 2px 6px; margin-top: 3px; display: inline-block;"
                                        title="{{ $eval['external_source'] ?? '' }}">
                                        {{ __('Dış Kaynaklı') }}
                                    </span>
                                @else
                                    <span style="font-size: 0.74rem; color: var(--text-muted);">{{ __('İç Kaynaklı') }}</span>
                                @endif
                            </td>
                            <td style="padding: 12px 10px; font-size: 0.82rem;">
                                <div>{{ $doc->folder?->name ?? '-' }}</div>
                                <div style="color: var(--text-muted); font-size: 0.76rem;">{{ $doc->relatedDepartment?->name ?? '-' }}</div>
                            </td>
                            <td style="padding: 12px 10px; text-align: center; white-space: nowrap;">
                                <strong>v{{ $doc->currentVersion?->version_number ?? '1' }}</strong>
                                <div style="font-size: 0.74rem; color: var(--text-muted);">
                                    {{ $doc->currentVersion?->created_at?->format('d.m.Y') ?? '-' }}
                                </div>
                            </td>
                            <td style="padding: 12px 10px; text-align: center; white-space: nowrap;">
                                @if ($doc->review_at)
                                    <span style="font-weight: 600; color: {{ $reviewPast ? '#dc2626' : 'var(--text-color)' }};">
                                        {{ \Carbon\Carbon::parse($doc->review_at)->format('d.m.Y') }}
                                    </span>
                                    @if ($reviewPast)
                                        <div style="font-size: 0.7rem; color: #dc2626; font-weight: 700;">{{ __('Gecikmiş') }}</div>
                                    @endif
                                @else
                                    <span style="color: #94a3b8; font-style: italic; font-size: 0.78rem;">{{ __('Belirsiz') }}</span>
                                @endif
                            </td>
                            <td style="padding: 12px 10px; text-align: center; white-space: nowrap; font-size: 0.82rem;">
                                {{ (int) ($doc->department_retention_years ?? 0) }} / {{ (int) ($doc->archive_retention_years ?? 0) }} {{ __('yıl') }}
                            </td>
                            <td style="padding: 12px 10px; text-align: center; white-space: nowrap;">
                                <span class="badge badge-secondary" style="font-size: 0.72rem;">{{ __($doc->status_text) }}</span>
                            </td>
                            <td style="padding: 12px 14px; text-align: center; white-space: nowrap;">
                                <a href="{{ route('documents.show', $doc->id) }}#iso10013-compliance-card"
                                    style="display: inline-flex; align-items: center; gap: 4px; background: {{ $scoreBg }}; color: {{ $scoreColor }}; padding: 4px 10px; border-radius: 999px; font-weight: 700; font-size: 0.78rem; text-decoration: none;">
                                    %{{ $eval['score'] }}
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" style="padding: 36px; text-align: center; color: var(--text-muted);">
                                {{ __('Seçilen filtrelere uyan doküman bulunamadı.') }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($documents->hasPages())
            <div style="padding: 14px 18px; background: #f8fafc; border-top: 1px solid var(--border-color); display: flex; justify-content: flex-end;">
                {{ $documents->links() }}
            </div>
        @endif
    </div>
@endsection

@push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            if (window.lucide) window.lucide.createIcons();
        });
    </script>
@endpush
