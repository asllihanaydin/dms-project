{{-- DÖVİZ BAZLI FİNANSAL ÖZET ŞERİDİ (Filtrelenen belgelerde tutar/döviz alanı varsa canlı hesaplanır) --}}
@if (!empty($financialSummary['totals_by_currency']))
    <div style="margin-bottom: 14px; padding: 13px 16px; border-radius: 12px; background: linear-gradient(135deg, #f0fdf4 0%, #eff6ff 100%); border: 1px solid #bfdbfe; display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 12px;">
        <div style="display: flex; align-items: center; gap: 10px;">
            <div style="width: 38px; height: 38px; border-radius: 10px; background: #1e3a8a; color: #fff; display: flex; align-items: center; justify-content: center; flex-shrink: 0;">
                <i data-lucide="coins" style="width: 20px; height: 20px;"></i>
            </div>
            <div>
                <div style="font-size: 0.72rem; font-weight: 800; text-transform: uppercase; letter-spacing: 0.4px; color: #1e40af;">
                    {{ __('Filtrelenen Belgeler Finansal Özeti') }} ({{ $financialSummary['amount_label'] ?? __('Toplam Tutar') }})
                </div>
                <div style="font-size: 0.78rem; color: #475569;">
                    <strong>{{ number_format((int) ($financialSummary['docs_with_amount'] ?? 0), 0, ',', '.') }}</strong>
                    / {{ number_format((int) ($financialSummary['total_matched_docs'] ?? 0), 0, ',', '.') }} {{ __('belgede tutar tespit edildi') }}
                    @if (!empty($financialSummary['truncated']))
                        <span>({{ __('ilk 5.000 kayıt') }})</span>
                    @endif
                </div>
            </div>
        </div>
        <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
            @foreach ($financialSummary['totals_by_currency'] as $tot)
                @php
                    $currPalette = match ($tot['currency']) {
                        'EUR' => ['bg' => '#eff6ff', 'border' => '#93c5fd', 'color' => '#1d4ed8'],
                        'USD' => ['bg' => '#ecfdf5', 'border' => '#6ee7b7', 'color' => '#047857'],
                        'TRY' => ['bg' => '#fffbeb', 'border' => '#fcd34d', 'color' => '#b45309'],
                        'GBP' => ['bg' => '#f5f3ff', 'border' => '#c4b5fd', 'color' => '#6d28d9'],
                        default => ['bg' => '#f8fafc', 'border' => '#cbd5e1', 'color' => '#334155'],
                    };
                @endphp
                <div style="background: {{ $currPalette['bg'] }}; border: 1px solid {{ $currPalette['border'] }}; color: {{ $currPalette['color'] }}; padding: 6px 12px; border-radius: 10px; display: inline-flex; flex-direction: column; min-width: 120px;">
                    <span style="font-size: 0.68rem; font-weight: 800; opacity: 0.85; display: flex; justify-content: space-between; gap: 8px;">
                        <span>{{ $tot['currency'] }}</span>
                        <span>{{ $tot['count'] }} {{ __('belge') }}</span>
                    </span>
                    <span style="font-size: 1.02rem; font-weight: 800; line-height: 1.25; font-variant-numeric: tabular-nums;">
                        {{ number_format((float) $tot['amount'], 2, ',', '.') }} {{ $tot['currency'] }}
                    </span>
                </div>
            @endforeach
        </div>
    </div>
@endif

<div class="card"
    style="border-radius: 12px; overflow: hidden; border: 1px solid var(--border-color); background: #fff;">
    <div class="table-responsive">
        <table class="table modern-table dms-docs-table" style="margin: 0; width: 100%; text-align: left; border-collapse: collapse;">
            <thead
                style="background: #f8fafc; color: var(--text-muted); font-size: 0.78rem; text-transform: uppercase; border-bottom: 2px solid var(--border-color);">
                <tr>
                    <th style="padding: 12px 4px 12px 12px; width: 34px; text-align: center;">
                        <input type="checkbox" id="bulkSelectAllDocs" title="{{ __('Tümünü Seç') }}"
                            style="width: 15px; height: 15px; cursor: pointer; accent-color: var(--primary-color);">
                    </th>
                    <th style="padding: 12px 10px;">{{ __('Doküman Bilgisi') }}</th>
                    <th style="padding: 12px 10px;">{{ __('Doküman Tipi') }}</th>
                    <th style="padding: 12px 10px;">{{ __('Gizlilik ve Konum') }}</th>
                    <th style="padding: 12px 8px; white-space: nowrap;">{{ __('Statü') }}</th>
                    <th style="padding: 12px 8px; white-space: nowrap;">{{ __('Tarih') }}</th>
                    <th class="text-right" style="padding: 12px 12px 12px 8px; text-align: right; white-space: nowrap;">{{ __('İşlemler') }}</th>
                </tr>
            </thead>
            <tbody>
                @php
                    $activeSearchTerm = trim((string) ($keyword ?? request('q', '')));
                    $snippetService = $activeSearchTerm !== '' ? app(\App\Services\SearchSnippetService::class) : null;
                @endphp
                @forelse($documents as $doc)
                    @php
                        $searchSnippet = $snippetService ? $snippetService->buildDocumentSnippet($doc, $activeSearchTerm) : null;
                    @endphp
                    <tr style="border-bottom: 1px solid var(--border-color); transition: background 0.2s ease;">

                        <td style="padding: 13px 4px 12px 12px; vertical-align: top; text-align: center;">
                            <input type="checkbox" class="bulk-doc-checkbox" value="{{ $doc->id }}"
                                aria-label="{{ __('Belgeyi seç') }}: {{ $doc->title }}"
                                style="width: 15px; height: 15px; cursor: pointer; accent-color: var(--primary-color); margin-top: 2px;">
                        </td>

                        {{-- 1. DOKÜMAN BİLGİSİ (Numara, Başlık, Arama İçerik Önizlemesi, Yükleyen) --}}
                        <td style="padding: 12px 10px; vertical-align: top; min-width: 200px; max-width: 380px; overflow-wrap: anywhere;">
                            <div
                                style="font-weight: 700; color: var(--primary-color); display: flex; align-items: center; flex-wrap: wrap; gap: 5px; font-size: 0.88rem;">
                                <span>{!! $snippetService ? $snippetService->highlightText((string) $doc->document_number, $activeSearchTerm) : e($doc->document_number) !!}</span>
                                @if ($doc->requires_vault)
                                    <i data-lucide="shield-check" style="width: 15px; height: 15px; color: var(--warning-color);"
                                        title="{{ __('Kasa Korumalı') }}"></i>
                                @endif
                                @if ($doc->is_locked)
                                    <span style="display: inline-flex; align-items: center; gap: 3px; background: #fffbeb; color: #b45309; border: 1px solid #fcd34d; padding: 1px 6px; border-radius: 999px; font-size: 0.66rem; font-weight: 700;"
                                        title="{{ __('Kilit Sahibi: :user', ['user' => $doc->lockedBy?->name ?? __('Bilinmiyor')]) }}">
                                        <i data-lucide="lock" style="width: 10px; height: 10px;"></i>
                                        {{ $doc->lockedBy?->name ?? __('Kilitli') }}{{ $doc->locked_at ? ' (' . $doc->locked_at->diffForHumans() . ')' : '' }}
                                    </span>
                                @endif
                            </div>
                            <div
                                style="font-size: 0.94rem; font-weight: 600; margin: 3px 0 5px 0; color: var(--text-color); line-height: 1.32;">
                                <a href="{{ route('documents.show', $doc->id) }}"
                                    style="color: inherit; text-decoration: none; transition: color 0.2s;"
                                    onmouseover="this.style.color='var(--accent-color)'"
                                    onmouseout="this.style.color='inherit'">
                                    {!! $snippetService ? $snippetService->highlightText((string) $doc->title, $activeSearchTerm) : e($doc->title) !!}
                                </a>
                            </div>

                            {{-- GOOGLE TARZI İÇERİK ARAMA ÖNİZLEMESİ --}}
                            @if ($searchSnippet)
                                <div class="dms-search-snippet">
                                    <div class="dms-search-snippet-meta">
                                        <span class="dms-search-snippet-source">
                                            {{ $searchSnippet['source_type'] === 'content' ? '📄' : ($searchSnippet['source_type'] === 'tag' ? '🏷️' : '📋') }}
                                            {{ $searchSnippet['source_label'] }}
                                        </span>
                                        @if (($searchSnippet['match_count'] ?? 0) > 1)
                                            <span class="dms-search-snippet-count">{{ $searchSnippet['match_count'] }} {{ __('eşleşme') }}</span>
                                        @endif
                                    </div>
                                    <div class="dms-search-snippet-text">{!! $searchSnippet['html'] !!}</div>
                                </div>
                            @endif
                            <div
                                style="font-size: 0.74rem; color: var(--text-muted); display: flex; align-items: center; gap: 4px;">
                                <i data-lucide="user" style="width: 13px; height: 13px;"></i>
                                @if ($doc->currentVersion && $doc->currentVersion->createdBy)
                                    <a href="{{ route('profile.show', $doc->currentVersion->createdBy->id) }}"
                                        target="_blank" rel="noopener noreferrer"
                                        style="color: var(--accent-color); text-decoration: none; font-weight: 600; transition: opacity 0.2s;"
                                        onmouseover="this.style.textDecoration='underline'"
                                        onmouseout="this.style.textDecoration='none'">
                                        {{ $doc->currentVersion->createdBy->name }}
                                    </a>
                                @else
                                    <span style="font-style: italic;">{{ __('Sistem') }}</span>
                                @endif
                            </div>
                            @if ($doc->subjectUser)
                                <div style="margin-top: 4px;">
                                    <a href="{{ route('documents.index', ['subject_user_id' => $doc->subjectUser->id]) }}"
                                        title="{{ __('Bu personele ait tüm belgeleri listele') }}"
                                        style="display: inline-flex; align-items: center; gap: 4px; font-size: 0.7rem; font-weight: 700; color: #5b21b6; background: #f5f3ff; border: 1px solid #ddd6fe; padding: 1px 7px; border-radius: 999px; text-decoration: none;">
                                        <i data-lucide="user-check" style="width: 11px; height: 11px;"></i>
                                        <span>{{ $doc->subjectUser->name }}{{ $doc->subjectUser->registration_no ? ' · ' . $doc->subjectUser->registration_no : '' }}</span>
                                    </a>
                                </div>
                            @endif
                        </td>

                        {{-- 2. DOKÜMAN TİPİ --}}
                        <td style="padding: 12px 10px; vertical-align: top; max-width: 155px;">
                            <span class="badge badge-secondary"
                                style="font-size: 0.72rem; padding: 4px 8px; border-radius: 6px; background: #f1f5f9; color: #475569; border: 1px solid #e2e8f0; display: inline-block; line-height: 1.3; white-space: normal;">
                                {{ $doc->documentType?->name ? __($doc->documentType->name) : __('Genel Doküman') }}
                            </span>
                        </td>

                        {{-- 3. GİZLİLİK VE KONUM (BREADCRUMB) --}}
                        <td style="padding: 12px 10px; vertical-align: top; max-width: 195px;">
                            <span class="badge {{ $doc->privacy_color }}"
                                style="margin-bottom: 6px; padding: 3px 7px; border-radius: 6px; font-size: 0.7rem; font-weight: 700; display: inline-flex; align-items: center; gap: 4px; white-space: nowrap;">
                                {{ mb_strtoupper(__($doc->privacy_level_text)) }}
                            </span>

                            {{-- MODERN KONUM ROZETİ (LOCATION BADGE) --}}
                            <div style="margin-top: 2px;">
                                @if ($doc->folder)
                                    <a href="{{ route('folders.show', $doc->folder_id) }}"
                                        title="{{ __('Klasöre Git') }}"
                                        style="display: inline-flex; align-items: center; gap: 5px; background: #eef2ff; color: #4f46e5; padding: 3px 8px; border-radius: 10px; font-size: 0.72rem; font-weight: 600; text-decoration: none; border: 1px solid #c7d2fe; line-height: 1.3; transition: all 0.2s;"
                                        onmouseover="this.style.background='#e0e7ff'; this.style.borderColor='#a5b4fc';"
                                        onmouseout="this.style.background='#eef2ff'; this.style.borderColor='#c7d2fe';">
                                        <i data-lucide="folder-tree" style="width: 13px; height: 13px; flex-shrink: 0;"></i>
                                        <span>{{ $doc->folder->parent ? $doc->folder->parent->name . ' > ' : '' }}{{ $doc->folder->name }}</span>
                                    </a>
                                @else
                                    <span
                                        style="display: inline-flex; align-items: center; gap: 5px; background: #f1f5f9; color: var(--text-muted); padding: 3px 8px; border-radius: 10px; font-size: 0.72rem; font-weight: 600; border: 1px solid #e2e8f0;">
                                        <i data-lucide="globe" style="width: 13px; height: 13px; flex-shrink: 0;"></i>
                                        <span>{{ __('Ana Dizin') }}</span>
                                    </span>
                                @endif
                            </div>
                        </td>

                        {{-- 4. STATÜ --}}
                        <td style="padding: 12px 8px; vertical-align: top; white-space: nowrap;">
                            <span class="badge {{ $doc->status_color }}"
                                style="padding: 3px 8px; border-radius: 6px; font-size: 0.71rem; font-weight: 700; white-space: nowrap;">
                                {{ mb_strtoupper(__($doc->status_text)) }}
                            </span>
                        </td>

                        {{-- 5. TARİH --}}
                        <td
                            style="padding: 12px 8px; vertical-align: top; font-size: 0.8rem; color: var(--text-muted); font-weight: 500; white-space: nowrap;">
                            <div style="display: inline-flex; align-items: center; gap: 4px; white-space: nowrap;">
                                <i data-lucide="calendar" style="width: 13px; height: 13px; flex-shrink: 0;"></i>
                                <span>{{ $doc->created_at->format('d.m.Y') }}</span>
                            </div>
                            @if ($doc->review_at)
                                @php
                                    $revDate = \Carbon\Carbon::parse($doc->review_at);
                                    $isOverdue = $revDate->isPast() && !$revDate->isToday();
                                @endphp
                                <div style="margin-top: 4px; font-size: 0.7rem; font-weight: 700; color: {{ $isOverdue ? '#dc2626' : '#1d4ed8' }}; display: flex; align-items: center; gap: 3px; white-space: nowrap;"
                                    title="{{ __('Periyodik Gözden Geçirme Tarihi') }}">
                                    <i data-lucide="calendar-clock" style="width: 11px; height: 11px; flex-shrink: 0;"></i>
                                    <span>{{ __('G.G:') }} {{ $revDate->format('d.m.Y') }}</span>
                                </div>
                            @endif
                        </td>

                        {{-- 6. İŞLEMLER --}}
                        <td style="padding: 12px 12px 12px 8px; vertical-align: top; text-align: right; white-space: nowrap;">
                            <div style="display: inline-flex; justify-content: flex-end; align-items: center; gap: 4px; flex-wrap: nowrap;">
                                <button type="button" onclick="openDocumentQuickPreview({{ (int) $doc->id }})"
                                    class="btn btn-sm btn-outline-secondary" title="{{ __('Hızlı Önizleme Çekmecesi') }}"
                                    style="display: inline-flex; align-items: center; justify-content: center; width: 30px; height: 30px; padding: 0; flex-shrink: 0;">
                                    <i data-lucide="panel-right-open" style="width: 15px; height: 15px;"></i>
                                </button>

                                <a href="{{ route('documents.show', $doc->id) }}"
                                    class="btn btn-sm btn-outline-primary" title="{{ __('Tam Sayfada Görüntüle') }}"
                                    style="display: inline-flex; align-items: center; justify-content: center; width: 30px; height: 30px; padding: 0; flex-shrink: 0;">
                                    <i data-lucide="eye" style="width: 15px; height: 15px;"></i>
                                </a>

                                @can('delete', $doc)
                                    <form action="{{ route('documents.destroy', $doc->id) }}" method="POST"
                                        data-dms-confirm="{{ __('Bu belgeyi çöp kutusuna taşımak istediğinize emin misiniz?') }}"
                                        data-dms-confirm-title="{{ __('Belgeyi Sil') }}"
                                        data-dms-confirm-ok="{{ __('Evet, Sil') }}"
                                        style="margin: 0; display: inline-flex;">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-outline-danger"
                                            title="{{ __('Sil') }}"
                                            style="display: inline-flex; align-items: center; justify-content: center; width: 30px; height: 30px; padding: 0; flex-shrink: 0;">
                                            <i data-lucide="trash-2" style="width: 15px; height: 15px;"></i>
                                        </button>
                                    </form>
                                @endcan

                                @php
                                    // Yük getirmemesi için isFav optimizasyonu
                                    $isFav = auth()->user()->favorites->contains($doc->id);
                                @endphp
                                <button type="button" class="btn btn-sm toggle-fav-btn" data-id="{{ $doc->id }}"
                                    style="display: inline-flex; align-items: center; justify-content: center; width: 30px; height: 30px; padding: 0; flex-shrink: 0; border-radius: 6px; background: transparent; border: 1px solid var(--warning-color); cursor: pointer; transition: transform 0.2s;"
                                    title="{{ __('Favorilere Ekle/Çıkar') }}">
                                    <i data-lucide="star" class="fav-icon"
                                        style="width: 15px; height: 15px; color: var(--warning-color); fill: {{ $isFav ? 'var(--warning-color)' : 'none' }};"></i>
                                </button>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="text-center py-50 text-muted"
                            style="padding: 60px 20px; text-align: center;">
                            <div
                                style="display: flex; flex-direction: column; align-items: center; justify-content: center;">
                                <div
                                    style="background: #f1f5f9; padding: 20px; border-radius: 50%; margin-bottom: 15px;">
                                    <i data-lucide="search-x" style="width: 48px; height: 48px; color: #94a3b8;"></i>
                                </div>
                                <h3
                                    style="font-size: 1.2rem; color: var(--text-color); font-weight: 700; margin-bottom: 5px;">
                                    {{ __('Sonuç Bulunamadı') }}</h3>
                                <p style="font-size: 0.95rem;">
                                    {{ __('Arama kriterlerinize uygun veya görüntüleme yetkiniz olan belge bulunamadı.') }}
                                </p>
                            </div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<div class="mt-20" style="display: flex; justify-content: flex-end;">
    {{ $documents->links() }}
</div>
