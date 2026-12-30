@extends('layouts.app')

@php
    $user = auth()->user();
    // Kendi ID'si ve bu belgenin gizlilik kapsamına uygun aktif vekalet veren ID'leri
    $allIdsToCheck = array_merge([$user->id], $user->getActiveDelegatorIdsForDocument($document));

    $canApprove = false;
    $pendingApproval = $document
        ->approvals()
        ->whereIn('user_id', $allIdsToCheck) // Vekalet yetkisiyle ara
        ->where('status', 'pending')
        ->orderBy('step_order', 'asc')
        ->orderByRaw('CASE WHEN user_id = ? THEN 0 ELSE 1 END', [$user->id])
        ->orderBy('id', 'asc')
        ->first();

    if ($pendingApproval) {
        $unapprovedPrevious = $document
            ->approvals()
            ->where('step_order', '<', $pendingApproval->step_order)
            ->where('status', '!=', 'approved')
            ->exists();

        $canApprove = !$unapprovedPrevious;
    }
@endphp

@section('content')
    @if (session('success'))
        <div class="alert alert-success mb-20 flex"
            style="align-items: center; gap: 10px; background: #dcfce7; color: #166534; border: 1px solid #bbf7d0; padding: 15px; border-radius: 8px;">
            <i data-lucide="check-circle" style="color: var(--success-color);"></i>
            <div><strong>{{ __('Başarılı!') }}</strong> {{ session('success') }}</div>
        </div>
    @endif

    @if (session('shared_pin_notice'))
        @php
            $pinNotice = session('shared_pin_notice');
            $pinValue = (string) ($pinNotice['pin'] ?? '');
            $pinEmails = (string) ($pinNotice['emails'] ?? '');
            $pinDocTitle = (string) ($pinNotice['doc_title'] ?? $document->title);
            $readyMsg = "Merhaba, \"{$pinDocTitle}\" belgesine erişim için PIN kodunuz: {$pinValue}";
        @endphp
        <div class="mb-20"
            style="background: linear-gradient(135deg, #eff6ff 0%, #f8fafc 100%); border: 1px solid #93c5fd; border-left: 5px solid #2563eb; border-radius: 10px; padding: 16px 20px; display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 14px;">
            <div>
                <div style="font-size: 0.78rem; font-weight: 800; color: #1e40af; text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 4px;">
                    🔒 {{ __('Dış Paylaşım Erişim PIN Kodu Oluşturuldu') }}
                </div>
                <div style="font-size: 0.88rem; color: #334155;">
                    {{ __('Alıcı:') }} <strong>{{ $pinEmails }}</strong> —
                    {{ __('PIN Kodu:') }}
                    <span style="display: inline-block; background: #1e293b; color: #fff; font-family: monospace; font-size: 1.05rem; font-weight: 800; letter-spacing: 0.16em; padding: 3px 12px; border-radius: 6px; margin-left: 4px;">{{ $pinValue }}</span>
                </div>
                <div style="font-size: 0.76rem; color: #64748b; margin-top: 4px;">
                    {{ __('Bu kodu unutursanız istediğiniz zaman "Dış Paylaşımlar" sekmesinden veya Dış Paylaşım Merkezi\'nden tekrar görüntüleyebilir / yenileyebilirsiniz.') }}
                </div>
            </div>
            <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                <button type="button" class="btn btn-sm btn-primary"
                    onclick="navigator.clipboard?.writeText(@js($pinValue)); this.textContent='PIN Kopyalandı!'; setTimeout(() => this.textContent='PIN Kopyala', 1600);">
                    {{ __('PIN Kopyala') }}
                </button>
                <button type="button" class="btn btn-sm btn-outline-primary"
                    onclick="navigator.clipboard?.writeText(@js($readyMsg)); this.textContent='Mesaj Kopyalandı!'; setTimeout(() => this.textContent='Hazır Mesajı Kopyala', 1600);">
                    {{ __('Hazır Mesajı Kopyala') }}
                </button>
            </div>
        </div>
    @endif

    @if (session('error'))
        <div class="alert alert-danger mb-20 flex"
            style="align-items: center; gap: 10px; background: #fee2e2; color: #991b1b; border: 1px solid #fecaca; padding: 15px; border-radius: 8px;">
            <i data-lucide="alert-triangle" style="color: var(--danger-color);"></i>
            <div><strong>{{ __('Hata:') }}</strong> {{ session('error') }}</div>
        </div>
    @endif

    {{-- YAPIŞKAN (STICKY) ÜST AKSİYON ÇUBUĞU --}}
    <div id="dmsStickyDocBar" class="dms-sticky-doc-bar" aria-hidden="true">
        <div style="display: flex; align-items: center; gap: 10px; min-width: 0; flex: 1;">
            <span style="background: #eff6ff; color: #1d4ed8; font-weight: 800; font-size: 0.78rem; padding: 3px 9px; border-radius: 6px; white-space: nowrap;">
                {{ $document->document_number }}
            </span>
            <strong style="font-size: 0.92rem; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 420px;">
                {{ $document->title }}
            </strong>
            @if ($document->currentVersion)
                <span style="background: #f1f5f9; color: #334155; font-size: 0.74rem; font-weight: 700; padding: 2px 8px; border-radius: 999px; white-space: nowrap;">
                    v{{ $document->currentVersion->version_number }}
                </span>
            @endif
        </div>
        <div style="display: flex; align-items: center; gap: 7px; flex-wrap: wrap;">
            @if ($document->currentVersion)
                <a href="{{ route('documents.download', ['document' => $document->id, 'download' => 1]) }}"
                    class="btn btn-sm btn-outline-primary" style="text-decoration: none; font-weight: 600;">
                    ⬇ {{ __('İndir') }}
                </a>
                @if (!empty($supportsControlledPdf) && !$document->shouldSkipIsoStamp())
                    <a href="{{ route('documents.download', ['document' => $document->id, 'format' => 'controlled_pdf', 'download' => 1]) }}"
                        class="btn btn-sm btn-outline-secondary" style="text-decoration: none; font-weight: 600;">
                        📄 {{ __('Kontrollü PDF') }}
                    </a>
                @endif
            @endif
            @can('update', $document)
                @if ($document->status !== 'archived')
                    <a href="{{ route('documents.edit', $document->id) }}"
                        class="btn btn-sm btn-outline-secondary" style="text-decoration: none; font-weight: 600;">
                        ✏️ {{ __('Düzenle') }}
                    </a>
                @endif
            @endcan
            <button type="button" class="btn btn-sm btn-primary"
                onclick="window.scrollTo({ top: 0, behavior: 'smooth' });" style="font-weight: 700;">
                ↑ {{ __('Yukarı') }}
            </button>
        </div>
    </div>

    <div id="dmsDocHeaderSentinel" class="breadcrumb" style="display: flex; align-items: center; gap: 8px; margin-bottom: 20px;">
        <i data-lucide="folder" style="width: 16px; color: var(--text-muted);"></i>
        <span>{{ __($breadcrumb) }}</span>
        <span class="separator">/</span>
        <span class="current font-bold" style="color: var(--primary-color);">{{ $document->document_number }}</span>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const stickyBar = document.getElementById('dmsStickyDocBar');
            const sentinel = document.getElementById('dmsDocHeaderSentinel');
            if (!stickyBar || !sentinel) return;

            function onScroll() {
                const show = window.scrollY > 240;
                stickyBar.classList.toggle('visible', show);
                stickyBar.setAttribute('aria-hidden', show ? 'false' : 'true');
            }
            window.addEventListener('scroll', onScroll, { passive: true });
            onScroll();
        });
    </script>

    @if ($document->status === 'archived')
        <div class="alert alert-danger flex-between"
            style="background-color: #fef2f2; border-left: 4px solid var(--danger-color); margin-bottom: 20px; padding: 15px;">
            <div style="display: flex; align-items: center; gap: 10px; color: #991b1b;">
                <i data-lucide="archive" style="color: var(--danger-color);"></i>
                <span><strong>{{ __('SİSTEM ARŞİVİ:') }}</strong>
                    {{ __('BU BELGE YÜRÜRLÜKTEN KALDIRILARAK ARŞİVLENMİŞTİR (SALT OKUNUR). ÜZERİNDE DEĞİŞİKLİK YAPILAMAZ.') }}</span>
            </div>
        </div>
    @endif

    @if ($document->status === 'approved')
        <div class="alert alert-success flex-between"
            style="background: #f0fdf4; border: 1px solid #bbf7d0; border-left: 4px solid #16a34a; padding: 15px; margin-bottom: 20px; border-radius: 8px;">
            <div style="display: flex; align-items: center; gap: 10px; color: #166534;">
                <i data-lucide="check-circle-2" style="color: #16a34a;"></i>
                <span><strong>{{ __('Onay Tamamlandı:') }}</strong>
                    {{ __('Bu belgenin tüm kontrol ve onay adımları tamamlanmıştır. Yayına alınmayı bekliyor.') }}</span>
            </div>
            @can('checkout', $document)
                <form action="{{ route('documents.publish', $document->id) }}" method="POST" style="margin: 0;">
                    @csrf
                    <button type="submit" class="btn btn-sm btn-success" style="display: inline-flex; align-items: center; gap: 6px; font-weight: 600;">
                        <i data-lucide="rocket" style="width: 15px;"></i> {{ __('Şimdi Yayına Al') }}
                    </button>
                </form>
            @endcan
        </div>
    @endif

    @if (!empty($pendingVersion) && !empty($canViewPendingVersion))
        <div class="alert flex-between"
            style="background: {{ !empty($isPreviewingPending) ? '#eff6ff' : '#fffbeb' }}; border: 1px solid {{ !empty($isPreviewingPending) ? '#93c5fd' : '#fcd34d' }}; border-left: 4px solid {{ !empty($isPreviewingPending) ? '#2563eb' : '#d97706' }}; padding: 14px 18px; margin-bottom: 20px; border-radius: 8px;">
            <div style="display: flex; align-items: center; gap: 10px; color: {{ !empty($isPreviewingPending) ? '#1e3a8a' : '#92400e' }}; font-size: 0.9rem;">
                <i data-lucide="{{ !empty($isPreviewingPending) ? 'eye' : 'clock' }}" style="width: 20px; flex-shrink: 0;"></i>
                @if (!empty($isPreviewingPending))
                    <span>
                        <strong>{{ __('Onay Bekleyen Sürüm Önizleme Modu:') }}</strong>
                        {{ __('Şu anda henüz yayına girmemiş olan') }} <strong>v{{ $pendingVersion->version_number }}</strong>
                        {{ __('taslak revizyonunu inceliyorsunuz. (Standart okuyucular yayındaki aktif v:active sürümünü görmeye devam eder.)', ['active' => $activeVersion?->version_number ?? '1.0']) }}
                    </span>
                @else
                    <span>
                        <strong>{{ __('Onay Bekleyen Yeni Revizyon:') }}</strong>
                        {{ __('Bu belge için yüklenmiş ve onay/kontrol bekleyen') }} <strong>v{{ $pendingVersion->version_number }}</strong>
                        {{ __('sürümü mevcuttur. Şu anda yayındaki aktif sürümü (v:active) görüntülüyorsunuz.', ['active' => $activeVersion?->version_number ?? '1.0']) }}
                    </span>
                @endif
            </div>
            <div>
                @if (!empty($isPreviewingPending))
                    <a href="{{ route('documents.show', $document->id) }}" class="btn btn-sm btn-outline-primary" style="background: #fff; font-weight: 600;">
                        ↩️ {{ __('Aktif Sürüme (v:active) Dön', ['active' => $activeVersion?->version_number ?? '1.0']) }}
                    </a>
                @else
                    <a href="{{ route('documents.show', ['document' => $document->id, 'preview_pending' => 1]) }}" class="btn btn-sm btn-warning" style="color: #fff; font-weight: 600;">
                        👁️ {{ __('Bekleyen Sürümü (v:pending) İncele', ['pending' => $pendingVersion->version_number]) }}
                    </a>
                @endif
            </div>
        </div>
    @endif

    @if (in_array($document->status, ['archived', 'rejected'], true))
        <div class="alert alert-danger flex-between"
            style="background: #fef2f2; border: 1px solid #fecaca; border-left: 5px solid #dc2626; color: #991b1b; padding: 14px 18px; border-radius: 10px; margin-bottom: 18px; gap: 12px; flex-wrap: wrap;">
            <div style="display: flex; align-items: center; gap: 10px;">
                <i data-lucide="shield-off" style="width: 22px; height: 22px; color: #dc2626; flex-shrink: 0;"></i>
                <div>
                    <strong>{{ $document->status === 'archived' ? __('YÜRÜRLÜKTEN KALDIRILDI (GEÇERSİZ KOPYA)') : __('REDDEDİLMİŞ DOKÜMAN (KULLANIM DIŞI)') }}</strong>
                    @include('partials.iso10013-tip', ['tip' => 'obsolete_disposition'])
                    <div style="font-size: 0.85rem; margin-top: 2px;">
                        {{ __('ISO 10013:2021 Md. 4.4.5 gereği bu doküman aktif operasyonlarda kullanılmamalıdır; yalnızca tarihsel kayıt ve denetim amaçlı salt-okunur olarak saklanmaktadır.') }}
                    </div>
                </div>
            </div>
        </div>
    @endif

    @if (in_array($document->status, ['published', 'approved'], true) && $document->review_at && \Carbon\Carbon::parse($document->review_at)->startOfDay()->isPast())
        <div class="alert flex-between"
            style="background: #fef2f2; border: 1px solid #fecaca; border-left: 4px solid #dc2626; padding: 13px 18px; margin-bottom: 18px; border-radius: 8px; flex-wrap: wrap; gap: 12px;">
            <div style="display: flex; align-items: center; gap: 10px; color: #991b1b; font-size: 0.88rem;">
                <i data-lucide="calendar-alert" style="width: 20px; color: #dc2626; flex-shrink: 0;"></i>
                <div>
                    <strong>{{ __('ISO Periyodik Gözden Geçirme Süresi Geçti:') }}</strong>
                    {{ __('Bu belgenin gözden geçirme tarihi (:date) geçmiş durumda. Değişiklik varsa yeni revizyon yükleyin; değişiklik yoksa aşağıdan gözden geçirme onayı verin.', ['date' => \Carbon\Carbon::parse($document->review_at)->format('d.m.Y')]) }}
                </div>
            </div>
            @can('update', $document)
                <button type="button" onclick="document.getElementById('isoReviewConfirmModal').style.display='flex'"
                    class="btn btn-sm btn-success" style="display: inline-flex; align-items: center; gap: 6px; font-weight: 700;">
                    <i data-lucide="check-circle-2" style="width: 15px;"></i> {{ __('Gözden Geçirildi (Değişiklik Yok)') }}
                </button>
            @endcan
        </div>
    @endif

    @if ($document->is_locked)
        <div class="alert alert-warning lock-banner flex-between"
            style="background: #fffbeb; border-color: #fcd34d; border-left-width: 4px; padding: 15px; margin-bottom: 20px;">
            <div style="display: flex; align-items: center; gap: 10px; color: #92400e;">
                <i data-lucide="lock" style="color: var(--warning-color);"></i>
                <span><strong>{{ __('Dikkat:') }}</strong> {{ __('Bu belge şu anda') }}
                    <strong>{{ $document->lockedBy?->name ?? __('Bilinmeyen Kullanıcı') }}</strong>
                    @if ($document->locked_at)
                        <span style="font-size: 0.84rem; background: #fef3c7; padding: 2px 8px; border-radius: 999px; border: 1px solid #fde68a;">
                            ⏱️ {{ $document->locked_at->diffForHumans() }} ({{ $document->locked_at->format('d.m.Y H:i') }})
                        </span>
                    @endif
                    {{ __('tarafından revize edilmek üzere kilitlenmiştir. İşlem bitene kadar salt-okunurdur.') }}</span>
            </div>

            @if ($document->status !== 'archived')
                @can('forceUnlock', $document)
                    <button type="button" class="btn btn-sm btn-outline-danger" style="background: #fff;"
                        onclick="document.getElementById('forceUnlockModal').style.display='flex'">
                        <i data-lucide="unlock" style="width: 14px;"></i> {{ __('Kilidi Zorla Aç') }}
                    </button>
                @endcan
            @endif
        </div>
    @endif

    <div class="page-header flex-between"
        style="background: var(--surface-color); padding: 20px; border-radius: var(--border-radius); border: 1px solid var(--border-color); box-shadow: var(--card-shadow); margin-bottom: 25px; flex-wrap: wrap; gap: 16px;">
        <div style="flex: 1; min-width: 300px;">
            <div class="shiny-doc-badge" style="flex-wrap: wrap;">
                <div class="badge-item">
                    <i data-lucide="file-code-2" style="width: 14px;"></i>
                    <span><strong>{{ __('Belge No:') }}</strong> {{ $document->document_number }}</span>
                </div>
                <div class="badge-divider"></div>
                <div class="badge-item badge-version">
                    <i data-lucide="git-merge" style="width: 14px;"></i>
                    <span><strong>{{ __('Rev:') }}</strong> v{{ $document->currentVersion?->version_number ?? '1.0' }}</span>
                </div>
                <div class="badge-divider"></div>
                <div class="badge-item">
                    <i data-lucide="calendar" style="width: 14px;"></i>
                    <span><strong>{{ __('Doküman Tarihi:') }}</strong> {{ $document->created_at?->format('d.m.Y') ?? '-' }}</span>
                </div>
                @if ($document->currentVersion?->created_at && $document->currentVersion->created_at->format('d.m.Y') !== $document->created_at?->format('d.m.Y'))
                    <div class="badge-divider"></div>
                    <div class="badge-item">
                        <i data-lucide="refresh-cw" style="width: 13px;"></i>
                        <span><strong>{{ __('Rev. Tarihi:') }}</strong> {{ $document->currentVersion->created_at->format('d.m.Y') }}</span>
                    </div>
                @endif
            </div>

            <h1 class="page-title" style="margin-bottom: 8px; font-size: 1.48rem; color: var(--primary-color);">
                {{ $document->title }}
            </h1>

            {{-- ISO 10013 Md. 4.3.2 Kurumsal Kimlik Şeridi --}}
            <div style="display: flex; flex-wrap: wrap; gap: 12px; align-items: center; font-size: 0.8rem; color: var(--text-muted); margin-bottom: 10px;">
                <span style="display: inline-flex; align-items: center; gap: 4px;">
                    <i data-lucide="user" style="width: 13px;"></i>
                    <strong>{{ __('Hazırlayan:') }}</strong> {{ $document->currentVersion?->createdBy?->name ?? __('Sistem') }}
                </span>
                @if ($document->documentType)
                    <span style="display: inline-flex; align-items: center; gap: 4px;">
                        <i data-lucide="file-type" style="width: 13px;"></i>
                        <strong>{{ __('Tür:') }}</strong> {{ $document->documentType->name }}
                    </span>
                @endif
                @if ($document->relatedDepartment)
                    <span style="display: inline-flex; align-items: center; gap: 4px;">
                        <i data-lucide="building-2" style="width: 13px;"></i>
                        <strong>{{ __('Departman:') }}</strong> {{ $document->relatedDepartment->name }}
                    </span>
                @endif
                @if ($document->subjectUser)
                    <span style="display: inline-flex; align-items: center; gap: 4px; background: #f5f3ff; color: #5b21b6; border: 1px solid #ddd6fe; padding: 1px 9px; border-radius: 999px; font-weight: 600;">
                        <i data-lucide="user-check" style="width: 13px;"></i>
                        <strong>{{ __('İlgili Personel:') }}</strong>
                        <a href="{{ route('documents.index', ['subject_user_id' => $document->subjectUser->id]) }}"
                            style="color: #5b21b6; text-decoration: underline;">
                            {{ $document->subjectUser->display_label }}
                        </a>
                    </span>
                @endif
                <span style="display: inline-flex; align-items: center; gap: 4px;">
                    <i data-lucide="calendar-clock" style="width: 13px;"></i>
                    <strong>{{ __('Gözden Geçirme:') }}</strong>
                    @if ($document->review_at)
                        @php $isBannerReviewPast = \Carbon\Carbon::parse($document->review_at)->startOfDay()->isPast() && in_array($document->status, ['published', 'approved'], true); @endphp
                        <span style="color: {{ $isBannerReviewPast ? '#dc2626' : 'inherit' }}; font-weight: {{ $isBannerReviewPast ? '700' : '500' }};">
                            {{ \Carbon\Carbon::parse($document->review_at)->format('d.m.Y') }}
                        </span>
                    @else
                        <span style="font-style: italic;">{{ __('Belirlenmemiş') }}</span>
                    @endif
                </span>
                @if ($document->expire_at)
                    <span style="display: inline-flex; align-items: center; gap: 5px;">
                        <i data-lucide="hourglass" style="width: 13px;"></i>
                        <strong>{{ __('Geçerlilik Bitiş:') }}</strong> {{ \Carbon\Carbon::parse($document->expire_at)->format('d.m.Y') }}
                        <a href="{{ route('documents.calendar.ics', ['document' => $document->id, 'type' => 'expire']) }}"
                            title="{{ __('Outlook Takvimine Ekle (.ics)') }}"
                            style="display: inline-flex; align-items: center; gap: 3px; font-size: 0.72rem; font-weight: 700; color: #1d4ed8; background: #eff6ff; border: 1px solid #bfdbfe; padding: 1px 7px; border-radius: 999px; text-decoration: none;">
                            <i data-lucide="calendar-plus" style="width: 11px; height: 11px;"></i> .ics
                        </a>
                    </span>
                @endif
            </div>

            <div class="doc-meta-tags" style="display: flex; gap: 8px; flex-wrap: wrap; align-items: center;">
                <span class="badge badge-secondary"
                    style="background: var(--bg-color); color: var(--text-color); border: 1px solid var(--border-color);">{{ mb_strtoupper(__($document->status_text)) }}</span>
                <span class="badge badge-warning"
                    style="background: #fef3c7; color: #b45309; display: flex; align-items: center; gap: 5px;">
                    @if ($document->requires_vault)
                        <i data-lucide="shield-alert" style="width: 14px;"></i>
                    @endif
                    {{ mb_strtoupper(__($document->privacy_level_text)) }}
                </span>
                @if (!empty($iso10013Compliance))
                    @php
                        $isoBg = $iso10013Compliance['level'] === 'high' ? '#dcfce7' : ($iso10013Compliance['level'] === 'medium' ? '#fef3c7' : '#fee2e2');
                        $isoClr = $iso10013Compliance['level'] === 'high' ? '#166534' : ($iso10013Compliance['level'] === 'medium' ? '#92400e' : '#991b1b');
                    @endphp
                    <button type="button" id="bannerIsoScorePill"
                        onclick="runIso10013DeepAudit()"
                        title="{{ __('Çoklu ISO uyumluluk denetimini başlat') }}"
                        style="display: inline-flex; align-items: center; gap: 5px; background: {{ $isoBg }}; color: {{ $isoClr }}; border: 1px solid rgba(0,0,0,0.08); padding: 3px 10px; border-radius: 999px; font-size: 0.74rem; font-weight: 800; cursor: pointer;">
                        <i data-lucide="award" style="width: 13px;"></i>
                        ISO 10013: %{{ $iso10013Compliance['score'] }}
                    </button>
                    @foreach (($iso10013Compliance['applicable_standards'] ?? []) as $appStd)
                        @if (empty($appStd['is_core']))
                            @php $stdColor = $appStd['badge_color'] ?? '#1d4ed8'; @endphp
                            <button type="button" onclick="runIso10013DeepAudit()"
                                title="{{ $appStd['name'] }} — {{ implode(' · ', $appStd['match_reasons'] ?? []) }}"
                                style="display: inline-flex; align-items: center; gap: 4px; background: #fff; color: {{ $stdColor }}; border: 1px solid {{ $stdColor }}; padding: 2px 9px; border-radius: 999px; font-size: 0.72rem; font-weight: 800; cursor: pointer;">
                                + {{ $appStd['code'] }}
                            </button>
                        @endif
                    @endforeach
                    @if ($iso10013Compliance['origin'] === 'external')
                        <span class="badge" style="background: #eff6ff; color: #1d4ed8; border: 1px solid #bfdbfe; font-size: 0.74rem; font-weight: 700;">
                            {{ __('Dış Kaynaklı (Md. 4.4.6)') }}
                        </span>
                    @endif
                @endif
                @foreach ($document->tags as $tag)
                    <span class="badge badge-secondary"
                        style="background: #f1f5f9; color: #475569;">#{{ $tag->name }}</span>
                @endforeach
            </div>
        </div>

        <div class="action-group" style="display: flex; gap: 10px; align-items: center; justify-content: flex-end; flex-wrap: wrap;">

            {{-- 1. BİRİNCİL VE ACİL AKSİYONLAR (Her Zaman Görünür) --}}

            @if ($document->status !== 'archived' && $canApprove)
                <button id="openApprovalModal" class="btn btn-warning pulse-animation"
                    style="background: var(--warning-color); color: #fff; border: none; box-shadow: 0 4px 6px -1px rgba(245, 158, 11, 0.3);">
                    <i data-lucide="zap" style="width: 18px;"></i> {{ __('İşlem Yap (Sıra Sizde)') }}
                </button>
            @endif

            @if ($document->is_locked && $document->locked_by === auth()->id())
                <button type="button" id="openCheckinModal" class="btn btn-success"
                    style="background: var(--success-color); color: #fff; box-shadow: 0 4px 6px -1px rgba(16, 185, 129, 0.3);">
                    <i data-lucide="upload-cloud" style="width: 18px;"></i> {{ __('Yeni Versiyon Yükle') }}
                </button>
            @endif

            @if ($document->delivered_to_user_id === auth()->id() && $document->physical_receipt_status === 'pending')
                @php
                    $pendingMovement = $document->physicalMovements
                        ->where('status', 'pending')
                        ->where('receiver_id', auth()->id())
                        ->first();
                @endphp
                @if ($pendingMovement)
                    <div style="display: flex; gap: 5px; align-items: center;">
                        <button type="button" class="btn btn-success btn-physical-action" data-action="accept"
                            data-id="{{ $pendingMovement->id }}">
                            <i data-lucide="check" style="width: 18px;"></i> {{ __('Evrakı Al') }}
                        </button>
                        <button type="button" class="btn btn-danger btn-physical-action" data-action="reject"
                            data-id="{{ $pendingMovement->id }}">
                            <i data-lucide="x" style="width: 18px;"></i>
                        </button>
                    </div>
                @endif
            @endif

            {{-- ISO 10013:2021 Canlı Uyumluluk Kontrol Butonu --}}
            <button type="button" id="btnRunIso10013Audit" onclick="runIso10013DeepAudit()"
                class="btn btn-outline-success"
                style="display: inline-flex; align-items: center; gap: 6px; font-weight: 600; background: #f0fdf4; border-color: #86efac; color: #166534;">
                <i data-lucide="shield-check" style="width: 17px;"></i>
                {{ __('ISO Uyumluluğunu Kontrol Et') }}
            </button>

            {{-- Standart Yazdırma Butonu --}}
            <a href="{{ route('documents.download', $document->id) }}?v={{ $document->currentVersion?->id ?? time() }}&download=1"
                class="btn btn-primary" style="box-shadow: 0 4px 6px -1px rgba(37, 99, 235, 0.3);" download>
                <i data-lucide="{{ $document->requires_vault ? 'lock' : 'download' }}" style="width: 18px;"></i>
                {{ $document->requires_vault ? __('Kasadan Yazdır') : __('Yazdır') }}
            </a>
            @include('partials.iso10013-tip', ['tip' => 'uncontrolled_copy'])


            {{-- 2. İKİNCİL AKSİYONLAR (Modern Dropdown Menü) --}}
            <div class="dropdown-container" style="position: relative;">
                <button type="button" class="btn btn-outline-secondary" id="docActionsBtn"
                    style="display: flex; align-items: center; gap: 5px; background: #fff;">
                    <i data-lucide="more-vertical" style="width: 18px;"></i> {{ __('İşlemler') }}
                </button>

                <div id="docActionsMenu" class="dropdown-menu"
                    style="display: none; position: absolute; right: 0; top: 110%; width: 220px; background: #fff; border: 1px solid var(--border-color); border-radius: 8px; box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.1), 0 8px 10px -6px rgba(0, 0, 0, 0.1); z-index: 50; overflow: hidden;">

                    @if (!$document->is_locked && $document->status !== 'archived')
                        {{-- 1. Yalnızca Sahibine/Admine Özel (Metadata Düzenleme) --}}
                        @can('update', $document)
                            <a href="{{ route('documents.edit', $document->id) }}" class="dropdown-item">
                                <i data-lucide="edit-3"></i> {{ __('Özellikleri Düzenle') }}
                            </a>
                        @endcan

                        {{-- 2. Revize Yetkisi (Matristen veya Özel Yetki Alanlar İçin) --}}
                        @can('checkout', $document)
                            <form action="{{ route('documents.checkout', $document->id) }}" method="POST"
                                style="margin:0;">
                                @csrf
                                <button type="submit" class="dropdown-item w-100 text-left">
                                    <i data-lucide="lock"></i> {{ __('Revize İçin Kilitle') }}
                                </button>
                            </form>
                        @endcan
                    @endif

                    {{-- 3. Onay Akışını Başlat --}}
                    @if (in_array($document->status, ['draft', 'rejected', 'published', 'pending', 'pending_approval', 'approved']))
                        {{-- Onay akışını başlatmayı sadece belge sahibine, adminlere veya matriste düzenleme yetkisi olanlara açıyoruz --}}
                        @can('checkout', $document)
                            <button type="button" id="openStartWorkflowModal" class="dropdown-item w-100 text-left">
                                <i data-lucide="play-circle"></i> {{ __('Onay Akışını Başlat') }}
                            </button>
                        @endcan
                    @endif

                    @if (in_array($document->status, ['approved', 'draft']))
                        @can('checkout', $document)
                            <form action="{{ route('documents.publish', $document->id) }}" method="POST" style="margin: 0;">
                                @csrf
                                <button type="submit" class="dropdown-item w-100 text-left" style="color: var(--success-color); font-weight: 600;">
                                    <i data-lucide="rocket"></i> {{ __('Yayına Al') }}
                                </button>
                            </form>
                        @endcan
                    @endif

                    @if ($document->status !== 'archived')
                        @can('update', $document)
                            <button type="button" class="dropdown-item w-100 text-left"
                                onclick="document.getElementById('archiveDocumentModal').style.display='flex'">
                                <i data-lucide="archive"></i> {{ __('İptal / Arşive Al') }}
                            </button>
                        @endcan
                    @endif

                    {{-- 4. Fiziksel Zimmetleme --}}
                    @if (in_array($document->documentType?->name, ['Sözleşme', 'Vekaletname', 'İpotek/Rehin']) || !empty($document->delivered_to_user_id) || !empty($document->physical_location))
                        {{-- Zimmetleme işlemini sadece Admin ve belge sahibine bırakıyoruz --}}
                        @can('update', $document)
                            <button type="button" id="openAssignPhysicalModal" class="dropdown-item w-100 text-left">
                                <i data-lucide="inbox"></i> {{ __('Zimmetle / Teslim Et') }}
                            </button>
                        @endcan
                    @endif

                    {{-- 5. HERKESE AÇIK AKSİYON: Bilgilendirmede Bulun --}}
                    {{-- Belgeyi okuyabilen (zaten bu sayfada olan) HERKESE AÇIK. @can zırhından çıkarıldı. --}}
                    <button type="button" id="openShareModal" class="dropdown-item w-100 text-left">
                        <i data-lucide="share-2"></i> {{ __('Bilgilendirmede Bulun') }}
                    </button>

                    {{-- 6. Belgeyi Sil --}}
                    @can('delete', $document)
                        <div style="height: 1px; background: var(--border-color); margin: 4px 0;"></div>
                        <form action="{{ route('documents.destroy', $document->id) }}" method="POST" style="margin:0;"
                            onsubmit="return confirm('{{ __('DİKKAT: Bu belgeyi sistemden kaldırmak istediğinize emin misiniz? Bu işlem geri alınamaz.') }}');">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="dropdown-item w-100 text-left text-danger hover-danger">
                                <i data-lucide="trash-2"></i> {{ __('Belgeyi Sil') }}
                            </button>
                        </form>
                    @endcan
                </div>
            </div>
        </div>
    </div>

    {{-- ISO / İK TEBLİĞ VE DAĞITIM ONAYI: "OKUDUM, ANLADIM" ŞERİDİ (YÜRÜRLÜKTEKİ BELGELERDE) --}}
    @if (in_array($document->status, ['published', 'approved'], true) && !empty($ackSummary) && $document->currentVersion)
        @php
            $userAssignedAck = !empty($ackSummary['user_is_assigned']);
            $userAckRec = $ackSummary['user_assignment'] ?? null;
            $ackCampaignObj = $ackSummary['campaign'] ?? null;
            $isUserAckOverdue = $userAckRec && method_exists($userAckRec, 'isOverdue') && $userAckRec->isOverdue();
        @endphp
        @if (empty($ackSummary['user_acknowledged']))
            <div id="isoAcknowledgeStrip"
                style="background: {{ $isUserAckOverdue ? 'linear-gradient(135deg, #fef2f2, #fffbeb)' : ($userAssignedAck ? 'linear-gradient(135deg, #f5f3ff, #eff6ff)' : 'linear-gradient(135deg, #eff6ff, #f0fdf4)') }}; border: 1px solid {{ $isUserAckOverdue ? '#fca5a5' : ($userAssignedAck ? '#c4b5fd' : '#86efac') }}; border-left: 4px solid {{ $isUserAckOverdue ? '#dc2626' : ($userAssignedAck ? '#7c3aed' : '#16a34a') }}; border-radius: 10px; padding: 13px 18px; margin-bottom: 18px; display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 12px;">
                <div style="display: flex; align-items: flex-start; gap: 10px; color: {{ $isUserAckOverdue ? '#7f1d1d' : ($userAssignedAck ? '#4c1d95' : '#14532d') }}; font-size: 0.86rem; flex: 1; min-width: 260px;">
                    <i data-lucide="clipboard-check" style="width: 20px; color: {{ $isUserAckOverdue ? '#dc2626' : ($userAssignedAck ? '#7c3aed' : '#16a34a') }}; flex-shrink: 0; margin-top: 2px;"></i>
                    <div>
                        <div style="display: flex; align-items: center; gap: 7px; flex-wrap: wrap;">
                            <strong>
                                {{ $userAssignedAck ? __('Tebliğ / Zorunlu Okudum Onayı (v:ver):', ['ver' => $ackSummary['version_number']]) : __('ISO Dağıtım / Okudum Onayı (v:ver):', ['ver' => $ackSummary['version_number']]) }}
                            </strong>
                            @if ($userAckRec?->due_date)
                                <span style="font-size: 0.72rem; font-weight: 800; padding: 2px 8px; border-radius: 999px; background: {{ $isUserAckOverdue ? '#fee2e2' : '#fef3c7' }}; color: {{ $isUserAckOverdue ? '#991b1b' : '#92400e' }};">
                                    {{ $isUserAckOverdue ? '⚠️ GECİKTİ · ' : '📅 ' }}{{ __('Son Tarih:') }} {{ $userAckRec->due_date->format('d.m.Y') }}
                                </span>
                            @endif
                        </div>
                        <div style="margin-top: 2px;">
                            {{ __('Bu belgenin güncel sürümünü incelediyseniz resmi tebellüğ / denetim izine kaydedilmek üzere onaylayın.') }}
                        </div>
                        @if (!empty($ackCampaignObj?->note))
                            <div style="margin-top: 5px; font-size: 0.79rem; background: rgba(255,255,255,0.75); border: 1px solid rgba(148,163,184,0.35); border-radius: 6px; padding: 5px 9px; color: #334155;">
                                <strong>📝 {{ __('Tebliğ Notu:') }}</strong> {{ $ackCampaignObj->note }}
                            </div>
                        @endif
                    </div>
                </div>
                <form action="{{ route('documents.acknowledge', $document->id) }}" method="POST" style="margin: 0; display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                    @csrf
                    <input type="text" name="acknowledgment_note" maxlength="500"
                        placeholder="{{ __('İsteğe bağlı not / şerh...') }}"
                        style="padding: 6px 10px; border: 1px solid #cbd5e1; border-radius: 7px; font-size: 0.8rem; width: 205px; background: #fff;">
                    <button type="submit" class="btn btn-sm btn-success"
                        style="display: inline-flex; align-items: center; gap: 6px; font-weight: 700; padding: 7px 14px;">
                        <i data-lucide="check-circle" style="width: 15px;"></i> {{ __('Okudum, Anladım ve Kabul Ediyorum') }}
                    </button>
                </form>
            </div>
        @else
            <div style="background: #f0fdf4; border: 1px solid #bbf7d0; border-radius: 8px; padding: 9px 14px; margin-bottom: 16px; display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 8px; font-size: 0.8rem; color: #166534;">
                <span style="display: inline-flex; align-items: center; gap: 6px; font-weight: 600; flex-wrap: wrap;">
                    <i data-lucide="badge-check" style="width: 16px; color: #16a34a;"></i>
                    {{ __('Güncel v:ver sürümünü :date tarihinde okuyup anladığınızı onayladınız.', ['ver' => $ackSummary['version_number'], 'date' => $ackSummary['user_acknowledged_at']]) }}
                    @if (!empty($ackSummary['user_acknowledgment_note']))
                        <span style="font-weight: 500; color: #475569;">({{ __('Notunuz:') }} {{ $ackSummary['user_acknowledgment_note'] }})</span>
                    @endif
                </span>
                @if ($ackSummary['target_total'] > 0)
                    <span style="font-size: 0.76rem; font-weight: 700; background: #fff; border: 1px solid #86efac; padding: 2px 9px; border-radius: 999px;">
                        {{ $ackSummary['scope_label'] ?? __('Hedef') }}: %{{ $ackSummary['rate'] }} ({{ $ackSummary['dept_acknowledged'] ?? 0 }}/{{ $ackSummary['target_total'] }})
                    </span>
                @endif
            </div>
        @endif
    @endif

    <div class="doc-detail-layout"
        style="display: grid; grid-template-columns: 250px 1fr; gap: 25px; align-items: start;">

        <aside class="doc-tabs-sidebar card"
            style="padding: 10px 0; background: var(--surface-color); border-radius: var(--border-radius); border: 1px solid var(--border-color);">
            <div class="sidebar-section-title"
                style="padding: 10px 20px; font-size: 0.75rem; color: var(--text-muted); font-weight: 700; letter-spacing: 0.5px;">
                {{ __('BELGE DETAYLARI') }}</div>
            <ul class="vertical-tabs" id="smartTabs" style="list-style: none; padding: 0;">
                <li class="tab-item active" data-target="tab-preview"
                    style="padding: 12px 16px; cursor: pointer; display: flex; align-items: center; gap: 8px; border-left: 3px solid var(--accent-color); background: var(--bg-color); color: var(--accent-color); font-weight: 500;">
                    <i data-lucide="eye" style="width: 17px; flex-shrink: 0;"></i>
                    <span style="flex: 1;">{{ __('Doküman Önizleme') }}</span>
                    <span class="iso10013-tab-clause" title="ISO 10013:2021 Md. 4.3.3 / 4.4.2">4.3.3</span>
                </li>
                {{-- <li class="tab-item" data-target="tab-ai"
                    style="padding: 12px 20px; cursor: pointer; display: flex; align-items: center; gap: 10px; border-left: 3px solid transparent; color: var(--text-muted); position: relative;">
                    <i data-lucide="bot" style="width: 18px;"></i> {{ __('Belge Asistanı') }}
                    <!-- YENİ: Dikkat çekici yönlendirme balonu -->
                    <div id="aiWelcomeTooltip" class="ai-tooltip">
                        Belge hakkında sorularını sor! ✨
                    </div>
                </li> --}}
                <li class="tab-item" data-target="tab-info"
                    style="padding: 12px 16px; cursor: pointer; display: flex; align-items: center; gap: 8px; border-left: 3px solid transparent; color: var(--text-muted);">
                    <i data-lucide="info" style="width: 17px; flex-shrink: 0;"></i>
                    <span style="flex: 1;">{{ __('Doküman Bilgileri') }}</span>
                    <span class="iso10013-tab-clause" title="ISO 10013:2021 Md. 4.3.2">4.3.2</span>
                </li>
                <li class="tab-item" data-target="tab-versions"
                    style="padding: 12px 16px; cursor: pointer; display: flex; align-items: center; gap: 8px; border-left: 3px solid transparent; color: var(--text-muted);">
                    <i data-lucide="history" style="width: 17px; flex-shrink: 0;"></i>
                    <span style="flex: 1;">{{ __('Revizyon Geçmişi') }}</span>
                    <span class="iso10013-tab-clause" title="ISO 10013:2021 Md. 4.4.4">4.4.4</span>
                </li>
                <li class="tab-item" data-target="tab-attachments"
                    style="padding: 12px 16px; cursor: pointer; display: flex; align-items: center; justify-content: space-between; gap: 8px; border-left: 3px solid transparent; color: var(--text-muted);">
                    <div style="display: flex; align-items: center; gap: 8px; min-width: 0;">
                        <i data-lucide="paperclip" style="width: 17px; flex-shrink: 0;"></i>
                        <span>{{ __('Ek Belgeler ve Revizyonları') }}</span>
                    </div>
                    <div style="display: flex; align-items: center; gap: 4px; flex-shrink: 0;">
                        @if ($document->attachments->count() > 0)
                            <span class="badge badge-secondary"
                                style="font-size: 0.68rem; background: #e2e8f0; color: #475569;">{{ $document->attachments->count() }}</span>
                        @endif
                        <span class="iso10013-tab-clause" title="ISO 10013:2021 Md. 4.2 / 4.4.4">4.2</span>
                    </div>
                </li>
                @php
                    $totalRelationsCount = ($document->outgoingRelations?->count() ?? 0) + ($document->incomingRelations?->count() ?? 0);
                @endphp
                <li class="tab-item" data-target="tab-relations"
                    style="padding: 12px 16px; cursor: pointer; display: flex; align-items: center; justify-content: space-between; gap: 8px; border-left: 3px solid transparent; color: var(--text-muted);">
                    <div style="display: flex; align-items: center; gap: 8px; min-width: 0;">
                        <i data-lucide="git-branch" style="width: 17px; flex-shrink: 0;"></i>
                        <span>{{ __('İlişkili Dokümanlar') }}</span>
                    </div>
                    <div style="display: flex; align-items: center; gap: 4px; flex-shrink: 0;">
                        @if ($totalRelationsCount > 0)
                            <span class="badge badge-secondary"
                                style="font-size: 0.68rem; background: #e2e8f0; color: #475569;">{{ $totalRelationsCount }}</span>
                        @endif
                        <span class="iso10013-tab-clause" title="ISO 10013:2021 Md. 4.2">4.2</span>
                    </div>
                </li>
                <li class="tab-item" data-target="tab-approvals"
                    style="padding: 12px 16px; cursor: pointer; display: flex; align-items: center; gap: 8px; border-left: 3px solid transparent; color: var(--text-muted);">
                    <i data-lucide="check-square" style="width: 17px; flex-shrink: 0;"></i>
                    <span style="flex: 1;">{{ __('İş Akışı Durumu') }}</span>
                    <span class="iso10013-tab-clause" title="ISO 10013:2021 Md. 4.3.4">4.3.4</span>
                </li>
                <li class="tab-item" data-target="tab-physical"
                    style="padding: 12px 16px; cursor: pointer; display: flex; align-items: center; gap: 8px; border-left: 3px solid transparent; color: var(--text-muted);">
                    <i data-lucide="map-pin" style="width: 17px; flex-shrink: 0;"></i>
                    <span style="flex: 1;">{{ __('Fiziksel Zimmet') }}</span>
                    <span class="iso10013-tab-clause" title="ISO 10013:2021 Md. 4.3.3 / 4.4.3">4.4.3</span>
                </li>

                @php
                    $canViewExternalSharesTab = auth()->user()->hasAnyRole(['Super Admin', 'Admin', 'Direktör', 'Müdür'])
                        || $isOwner
                        || auth()->user()->can('update', $document);
                    $docExternalShares = $document->externalShares->sortByDesc('created_at');
                    $activeExternalSharesCount = $docExternalShares->filter(fn($s) => $s->isActive())->count();
                @endphp

                @if ($canViewExternalSharesTab)
                    <li class="tab-item" data-target="tab-external-shares"
                        style="padding: 12px 16px; cursor: pointer; display: flex; align-items: center; justify-content: space-between; gap: 8px; border-left: 3px solid transparent; color: var(--text-muted);">
                        <div style="display: flex; align-items: center; gap: 8px; min-width: 0;">
                            <i data-lucide="share-2" style="width: 17px; flex-shrink: 0;"></i>
                            <span>{{ __('Dış Paylaşımlar') }}</span>
                        </div>
                        <div style="display: flex; align-items: center; gap: 4px; flex-shrink: 0;">
                            @if ($docExternalShares->count() > 0)
                                <span class="badge badge-secondary"
                                    style="font-size: 0.68rem; background: {{ $activeExternalSharesCount > 0 ? '#dcfce7' : '#e2e8f0' }}; color: {{ $activeExternalSharesCount > 0 ? '#166534' : '#475569' }};">
                                    {{ $activeExternalSharesCount }}/{{ $docExternalShares->count() }}
                                </span>
                            @endif
                            <span class="iso10013-tab-clause" title="ISO 10013:2021 Md. 4.4.2">4.4.2</span>
                        </div>
                    </li>
                @endif

                @if (auth()->user()->hasAnyRole(['Super Admin', 'Admin', 'Direktör', 'Müdür']) || $isOwner)
                    <div class="sidebar-section-title mt-20"
                        style="padding: 20px 16px 10px 16px; font-size: 0.75rem; color: var(--text-muted); font-weight: 700; letter-spacing: 0.5px;">
                        {{ __('YÖNETİM & GÜVENLİK') }}</div>
                    <li class="tab-item" data-target="tab-permissions"
                        style="padding: 12px 16px; cursor: pointer; display: flex; align-items: center; gap: 8px; border-left: 3px solid transparent; color: var(--text-muted);">
                        <i data-lucide="shield" style="width: 17px; flex-shrink: 0;"></i>
                        <span style="flex: 1;">{{ __('Yetki Matrisi') }}</span>
                        <span class="iso10013-tab-clause" title="ISO 10013:2021 Md. 4.4.2">4.4.2</span>
                    </li>
                    <li class="tab-item" data-target="tab-history"
                        style="padding: 12px 16px; cursor: pointer; display: flex; align-items: center; gap: 8px; border-left: 3px solid transparent; color: var(--text-muted);">
                        <i data-lucide="activity" style="width: 17px; flex-shrink: 0;"></i>
                        <span style="flex: 1;">{{ __('Sistem Logları') }}</span>
                        <span class="iso10013-tab-clause" title="ISO 10013:2021 Md. 4.4.4 / 4.4.5">4.4.5</span>
                    </li>
                @endif
            </ul>
        </aside>

        <main class="doc-tab-content card relative-container"
            style="padding: 30px; min-height: 600px; background: var(--surface-color); border-radius: var(--border-radius); border: 1px solid var(--border-color);">

            @php
                $mimeType = $document->currentVersion->mime_type ?? '';
                $origFileName = $document->currentVersion->original_file_name ?? '';
                $storedFilePath = $document->currentVersion->file_path ?? '';
                $isUdf = $mimeType === \App\Services\UdfParserService::MIME_TYPE
                    || str_ends_with(strtolower($origFileName), '.udf')
                    || str_ends_with(strtolower($storedFilePath), '.udf');
                $isPdf = !$isUdf && str_contains($mimeType, 'pdf');
                $isImage = !$isUdf && str_starts_with($mimeType, 'image/');
                $lowerOrigName = strtolower($origFileName);
                $lowerStoredPath = strtolower($storedFilePath);
                $videoExts = ['mp4', 'webm', 'mov', 'm4v', 'avi', 'mkv'];
                $videoExt = strtolower(pathinfo($lowerOrigName ?: $lowerStoredPath, PATHINFO_EXTENSION));
                $isVideo = !$isUdf && (
                    str_starts_with($mimeType, 'video/')
                    || in_array($videoExt, $videoExts, true)
                );
                $videoStreamMime = $isVideo
                    ? app(\App\Services\UploadFileSecurityService::class)->resolveCanonicalVideoMime($videoExt, $mimeType)
                    : '';
                $isWord = !$isUdf && (
                    str_contains($mimeType, 'word')
                    || str_contains($mimeType, 'officedocument.wordprocessingml')
                    || str_ends_with($lowerOrigName, '.docx')
                    || str_ends_with($lowerOrigName, '.docm')
                    || str_ends_with($lowerStoredPath, '.docx')
                    || str_ends_with($lowerStoredPath, '.docm')
                );
                $isExcel = !$isUdf && !$isWord && (
                    str_contains($mimeType, 'spreadsheetml')
                    || str_contains($mimeType, 'ms-excel')
                    || str_contains($mimeType, 'excel')
                    || str_ends_with($lowerOrigName, '.xlsx')
                    || str_ends_with($lowerOrigName, '.xls')
                    || str_ends_with($lowerOrigName, '.xlsm')
                    || str_ends_with($lowerOrigName, '.ods')
                    || str_ends_with($lowerOrigName, '.csv')
                    || str_ends_with($lowerStoredPath, '.xlsx')
                    || str_ends_with($lowerStoredPath, '.xls')
                    || str_ends_with($lowerStoredPath, '.xlsm')
                    || str_ends_with($lowerStoredPath, '.ods')
                    || str_ends_with($lowerStoredPath, '.csv')
                );
            @endphp

            <div id="tab-preview" class="preview-container tab-pane"
                style="background: #f8fafc; padding: 12px; border-radius: 8px; border: 1px solid var(--border-color); height: 920px; display: block; opacity: 1; transition: opacity 0.3s;">
                <div style="display: flex; flex-direction: column; height: 100%; gap: 8px;">
                    <div style="display: flex; align-items: center; justify-content: space-between; gap: 10px; padding: 2px 4px; flex-wrap: wrap;">
                        <div style="display: flex; align-items: center; gap: 6px; font-size: 0.85rem; font-weight: 700; color: var(--primary-color); flex-wrap: wrap;">
                            <i data-lucide="eye" style="width: 16px;"></i>
                            <span>{{ $document->shouldSkipIsoStamp() ? __('Orijinal Belge Önizleme') : __('Kontrollü Elektronik Önizleme') }} (v{{ $document->currentVersion?->version_number ?? '1' }})</span>
                            @if ($document->shouldSkipIsoStamp())
                                <span style="display: inline-flex; align-items: center; gap: 4px; font-size: 0.72rem; font-weight: 700; color: #0f766e; background: #ccfbf1; border: 1px solid #99f6e4; padding: 2px 8px; border-radius: 999px;"
                                    title="{{ __('Bu doküman tipinde e-imza ve resmi belge bütünlüğünü korumak için otomatik ISO anteti basılmaz.') }}">
                                    🛡️ {{ __('Orijinal PDF Korunuyor (ISO Antetsiz)') }}
                                </span>
                            @endif
                            @include('partials.iso10013-tip', ['tip' => 'document_preview'])
                        </div>
                        <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                            @if ($document->currentVersion && $document->shouldSkipIsoStamp())
                                <a href="{{ route('documents.download', $document->id) }}?v={{ $document->currentVersion->id }}&download=1"
                                    class="btn btn-sm btn-primary"
                                    title="{{ __('Belgeyi orijinal (ISO antetsiz / e-imza korumalı) haliyle indir') }}"
                                    style="display: inline-flex; align-items: center; gap: 5px; font-size: 0.76rem; padding: 4px 10px; font-weight: 700;">
                                    <i data-lucide="download" style="width: 14px;"></i> {{ __('Orijinal Belgeyi İndir') }}
                                </a>
                            @elseif ($document->currentVersion && !empty($supportsControlledPdf))
                                <a href="{{ route('documents.download', $document->id) }}?v={{ $document->currentVersion->id }}&format=controlled_pdf&t={{ time() }}"
                                    target="_blank" rel="noopener"
                                    class="btn btn-sm btn-outline-secondary"
                                    title="{{ __('KÖKSAN Antetli Kontrollü PDF çıktısını yeni sekmede aç ve yazdır') }}"
                                    style="display: inline-flex; align-items: center; gap: 5px; font-size: 0.76rem; padding: 4px 10px; background: #fff;">
                                    <i data-lucide="printer" style="width: 14px;"></i> {{ __('Antetli Yazdır / Önizle') }}
                                </a>
                                <a href="{{ route('documents.download', $document->id) }}?v={{ $document->currentVersion->id }}&download=1&format=controlled_pdf"
                                    class="btn btn-sm btn-primary"
                                    title="{{ __('KÖKSAN logolu ve ISO antetli kontrollü PDF olarak indir') }}"
                                    style="display: inline-flex; align-items: center; gap: 5px; font-size: 0.76rem; padding: 4px 10px; font-weight: 700;">
                                    <i data-lucide="file-down" style="width: 14px;"></i> {{ __('Antetli PDF İndir') }}
                                </a>
                            @endif
                        </div>
                    </div>

                    {{-- KÖKSAN KURUMSAL ISO DOKÜMAN ANTETİ (PDF ve video dışı dosyalarda önizleme tepesinde; PDF'lerde bizzat sayfa içinde damgalı gelir; orijinal korumalı belgelerde basılmaz) --}}
                    @if (!$isPdf && !$isVideo && !$document->shouldSkipIsoStamp() && !empty($headerMeta))
                        @php $showPreviewPageNo = !$isImage && ($isWord || $isExcel || $isUdf); @endphp
                        <div id="koksanPreviewCorporateHeader"
                            style="background: #ffffff; border: 1.5px solid #1e293b; border-radius: 6px; overflow: hidden; box-shadow: 0 2px 6px rgba(15,23,42,0.06); flex-shrink: 0;">
                            <table style="width: 100%; border-collapse: collapse; font-size: 0.76rem; color: #0f172a; table-layout: fixed;">
                                <tbody>
                                    <tr>
                                        <td rowspan="{{ $showPreviewPageNo ? 4 : 3 }}" style="width: 135px; border-right: 1px solid #1e293b; padding: 8px; text-align: center; vertical-align: middle; background: #fff;">
                                            @if (!empty($headerMeta['logo_exists']))
                                                <img src="{{ asset('assets/images/koksan-logo.jpg') }}" alt="KÖKSAN"
                                                    style="max-width: 112px; max-height: 54px; object-fit: contain;">
                                            @else
                                                <strong style="font-size: 1.15rem; color: #1e3a8a; letter-spacing: 0.5px;">KÖKSAN</strong>
                                            @endif
                                        </td>
                                        <td rowspan="{{ $showPreviewPageNo ? 4 : 3 }}" style="border-right: 1px solid #1e293b; padding: 8px 12px; text-align: center; vertical-align: middle; background: #fff;">
                                            <div style="font-size: 0.94rem; font-weight: 800; color: #0f172a; line-height: 1.3; word-break: break-word;">
                                                {{ mb_strtoupper($headerMeta['title'], 'UTF-8') }}
                                            </div>
                                            <div style="font-size: 0.72rem; color: #475569; margin-top: 4px; font-weight: 600;">
                                                {{ $headerMeta['document_type'] }} · {{ $headerMeta['department'] }}
                                            </div>
                                        </td>
                                        <td style="width: 108px; border-right: 1px solid #cbd5e1; border-bottom: 1px solid #cbd5e1; padding: 4px 8px; background: #f8fafc; font-weight: 600; color: #475569;">{{ __('Doküman No') }}</td>
                                        <td style="width: 175px; border-bottom: 1px solid #cbd5e1; padding: 4px 8px; font-weight: 800; color: #1e3a8a; word-break: break-all;">{{ $headerMeta['document_number'] }}</td>
                                    </tr>
                                    <tr>
                                        <td style="border-right: 1px solid #cbd5e1; border-bottom: 1px solid #cbd5e1; padding: 4px 8px; background: #f8fafc; font-weight: 600; color: #475569;">{{ __('Yayın Tarihi') }}</td>
                                        <td style="border-bottom: 1px solid #cbd5e1; padding: 4px 8px; font-weight: 700;">{{ $headerMeta['publish_date'] }}</td>
                                    </tr>
                                    <tr>
                                        <td style="border-right: 1px solid #cbd5e1; {{ $showPreviewPageNo ? 'border-bottom: 1px solid #cbd5e1;' : '' }} padding: 4px 8px; background: #f8fafc; font-weight: 600; color: #475569;">{{ __('Rev. No / Tarihi') }}</td>
                                        <td style="{{ $showPreviewPageNo ? 'border-bottom: 1px solid #cbd5e1;' : '' }} padding: 4px 8px; font-weight: 700;">{{ $headerMeta['rev_no'] }} / {{ $headerMeta['rev_date'] }}</td>
                                    </tr>
                                    @if ($showPreviewPageNo)
                                        <tr>
                                            <td style="border-right: 1px solid #cbd5e1; padding: 4px 8px; background: #f8fafc; font-weight: 600; color: #475569;">{{ __('Sayfa No') }}</td>
                                            <td style="padding: 4px 8px; font-weight: 700;">
                                                <span id="previewHeaderPageNo">1 / {{ $headerMeta['page_count'] ?? 1 }}</span>
                                            </td>
                                        </tr>
                                    @endif
                                </tbody>
                            </table>
                        </div>
                    @endif

                    <div style="flex: 1; min-height: 0; position: relative;">

                @if ($document->currentVersion)
                    @if ($isUdf)
                        <div style="display: flex; flex-direction: column; height: 100%; gap: 8px;">
                            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; background: #fff; border: 1px solid #cbd5e1; border-left: 4px solid #0f766e; border-radius: 6px; padding: 10px 14px;">
                                <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap; font-size: 0.84rem;">
                                    @if (!empty($udfInfo['is_signed']))
                                        <span style="display: inline-flex; align-items: center; gap: 5px; background: #dcfce7; color: #166534; border: 1px solid #86efac; padding: 3px 10px; border-radius: 999px; font-weight: 700; font-size: 0.76rem;">
                                            <i data-lucide="badge-check" style="width: 14px;"></i> {{ __('e-İmzalı UYAP Belgesi (.udf)') }}
                                        </span>
                                    @else
                                        <span style="display: inline-flex; align-items: center; gap: 5px; background: #ccfbf1; color: #0f766e; border: 1px solid #99f6e4; padding: 3px 10px; border-radius: 999px; font-weight: 700; font-size: 0.76rem;">
                                            <i data-lucide="scale" style="width: 14px;"></i> {{ __('UYAP Belgesi (.udf)') }}
                                        </span>
                                    @endif

                                    @if (!empty($udfInfo['metadata']['mahkeme']))
                                        <span style="color: #334155;"><strong>{{ __('Birim:') }}</strong> {{ $udfInfo['metadata']['mahkeme'] }}</span>
                                    @endif
                                    @if (!empty($udfInfo['metadata']['esas_no']))
                                        <span style="color: #1e40af; background: #eff6ff; padding: 2px 8px; border-radius: 4px; font-weight: 600;">{{ __('Esas:') }} {{ $udfInfo['metadata']['esas_no'] }}</span>
                                    @endif
                                    @if (!empty($udfInfo['metadata']['karar_no']))
                                        <span style="color: #6d28d9; background: #f5f3ff; padding: 2px 8px; border-radius: 4px; font-weight: 600;">{{ __('Karar:') }} {{ $udfInfo['metadata']['karar_no'] }}</span>
                                    @endif
                                </div>

                                <div style="display: flex; align-items: center; gap: 8px;">
                                    <a href="{{ route('documents.download', $document->id) }}?v={{ $document->currentVersion?->id }}&download=1&format=pdf"
                                        class="btn btn-sm btn-outline-primary" style="display: inline-flex; align-items: center; gap: 5px; font-size: 0.78rem;">
                                        <i data-lucide="file-text" style="width: 14px;"></i> {{ __('PDF İndir') }}
                                    </a>
                                    <a href="{{ route('documents.download', $document->id) }}?v={{ $document->currentVersion?->id }}&download=1&format=udf"
                                        class="btn btn-sm btn-outline-secondary" style="display: inline-flex; align-items: center; gap: 5px; font-size: 0.78rem;">
                                        <i data-lucide="download" style="width: 14px;"></i> {{ __('Orijinal .UDF İndir') }}
                                    </a>
                                </div>
                            </div>
                            <iframe
                                src="{{ route('documents.download', $document->id) }}?v={{ $document->currentVersion?->id }}&t={{ time() }}#toolbar=0&navpanes=0&view=FitH"
                                width="100%" style="flex: 1; border: none; border-radius: 4px; overflow: hidden; background: #fff;">
                            </iframe>
                        </div>
                    @elseif ($isPdf)
                        <iframe
                            src="{{ route('documents.download', $document->id) }}?v={{ $document->currentVersion?->id }}&t={{ time() }} #toolbar=0&navpanes=0&scrollbar=0&view=FitH"
                            width="100%" height="100%" style="border: none; border-radius: 4px; overflow: hidden;">
                        </iframe>
                    @elseif ($isImage)
                        <div
                            style="display: flex; align-items: center; justify-content: center; height: 100%; background: #e2e8f0; border-radius: 4px; overflow: hidden;">
                            <img src="{{ route('documents.download', $document->id) }}?v={{ $document->currentVersion?->id }}&t={{ time() }}"
                                alt="{{ $document->title }}"
                                style="max-width: 100%; max-height: 100%; object-fit: contain; box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1);">
                        </div>
                    @elseif ($isVideo)
                        @php
                            $isDlpVideo = $document->privacy_level === 'strictly_confidential';
                            $videoSizeMb = number_format(($document->currentVersion->file_size ?? 0) / 1048576, 2, ',', '.');
                            $videoSrcUrl = route('documents.download', $document->id) . '?v=' . ($document->currentVersion?->id) . '&t=' . time();
                        @endphp
                        <div style="display: flex; flex-direction: column; height: 100%; gap: 10px; background: #0f172a; border-radius: 8px; padding: 14px; overflow: hidden;">
                            <div style="flex: 1; min-height: 0; position: relative; display: flex; align-items: center; justify-content: center; background: #020617; border-radius: 6px; overflow: hidden;">
                                <video controls playsinline preload="metadata"
                                    @if ($isDlpVideo) controlsList="nodownload" oncontextmenu="return false;" @endif
                                    style="width: 100%; height: 100%; max-height: 100%; outline: none; background: #000; object-fit: contain;">
                                    <source src="{{ $videoSrcUrl }}" type="{{ $videoStreamMime }}">
                                    {{ __('Tarayıcınız bu video formatını doğrudan oynatamıyor. Aşağıdaki butondan videoyu indirebilirsiniz.') }}
                                </video>
                                @if ($isDlpVideo)
                                    <div aria-hidden="true"
                                        style="position: absolute; inset: 0; pointer-events: none; display: flex; align-items: center; justify-content: center; overflow: hidden; z-index: 2;">
                                        <div style="transform: rotate(-24deg); color: rgba(255, 255, 255, 0.22); font-size: 1.05rem; font-weight: 800; letter-spacing: 1px; text-align: center; text-shadow: 0 1px 3px rgba(0,0,0,0.45); user-select: none; white-space: nowrap;">
                                            KÖKSAN ÇOK GİZLİ · {{ auth()->user()?->name }} ({{ auth()->user()?->email }}) · {{ now()->format('d.m.Y H:i') }}
                                        </div>
                                    </div>
                                @endif
                            </div>
                            <div style="display: flex; align-items: center; justify-content: space-between; gap: 10px; flex-wrap: wrap; color: #cbd5e1; font-size: 0.78rem; padding: 2px 4px;">
                                <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                                    <span style="display: inline-flex; align-items: center; gap: 5px; background: rgba(244, 63, 94, 0.18); color: #fda4af; border: 1px solid rgba(244, 63, 94, 0.35); padding: 2px 9px; border-radius: 999px; font-weight: 700;">
                                        <i data-lucide="film" style="width: 13px;"></i> {{ strtoupper($videoExt ?: 'VIDEO') }}
                                    </span>
                                    <span style="color: #e2e8f0; font-weight: 600;">{{ $origFileName }}</span>
                                    <span style="color: #94a3b8;">({{ $videoSizeMb }} MB)</span>
                                    @if ($isDlpVideo)
                                        <span style="display: inline-flex; align-items: center; gap: 4px; background: rgba(245, 158, 11, 0.18); color: #fcd34d; border: 1px solid rgba(245, 158, 11, 0.35); padding: 2px 8px; border-radius: 999px; font-weight: 700;">
                                            🔒 {{ __('Çok Gizli Video (Filigran Korumalı)') }}
                                        </span>
                                    @endif
                                </div>
                                @if (!$isDlpVideo)
                                    <a href="{{ route('documents.download', ['document' => $document->id, 'v' => $document->currentVersion?->id, 'download' => 1]) }}"
                                        class="btn btn-sm btn-primary"
                                        style="display: inline-flex; align-items: center; gap: 5px; font-size: 0.76rem; padding: 4px 11px; font-weight: 700;">
                                        <i data-lucide="download" style="width: 14px;"></i> {{ __('Videoyu İndir') }}
                                    </a>
                                @endif
                            </div>
                        </div>
                    @elseif ($isWord)
                        <style>
                            #docx-preview-container {
                                background: #e2e8f0 !important;
                                padding: 16px !important;
                            }
                            #docx-preview-container .docx-wrapper {
                                background: transparent !important;
                                padding: 0 !important;
                                display: flex;
                                flex-direction: column;
                                align-items: center;
                                gap: 16px;
                            }
                            #docx-preview-container .docx-wrapper > section.docx {
                                width: 210mm !important;
                                max-width: 100% !important;
                                min-height: 297mm !important;
                                background: #ffffff !important;
                                box-shadow: 0 3px 14px rgba(15, 23, 42, 0.14) !important;
                                margin: 0 auto !important;
                                box-sizing: border-box !important;
                            }
                        </style>
                        <div id="docx-preview-container" style="width: 100%; height: 100%; overflow: auto; background: #e2e8f0; border-radius: 4px; padding: 16px;">
                            <div style="display: flex; justify-content: center; align-items: center; height: 100%; color: var(--text-muted);" id="docx-loading">
                                <i data-lucide="loader" class="spin" style="width: 24px; margin-right: 10px; animation: spin 1s linear infinite;"></i> {{ __('Word belgesi A4 formatında yükleniyor...') }}
                            </div>
                        </div>
                        @push('scripts')
                            <script src="https://unpkg.com/jszip/dist/jszip.min.js"></script>
                            <script src="https://unpkg.com/docx-preview/dist/docx-preview.min.js"></script>
                            <script>
                                document.addEventListener('DOMContentLoaded', function() {
                                    const docxUrl = "{{ route('documents.download', $document->id) }}?v={{ $document->currentVersion?->id }}&t={{ time() }}";
                                    fetch(docxUrl)
                                        .then(response => {
                                            if(!response.ok) throw new Error("Ağ hatası");
                                            return response.blob();
                                        })
                                        .then(blob => {
                                            const container = document.getElementById("docx-preview-container");
                                            document.getElementById('docx-loading').style.display = 'none';
                                            
                                            // A4 (210x297mm) sayfa düzeni ile render et
                                            docx.renderAsync(blob, container, null, {
                                                inWrapper: true,
                                                ignoreWidth: false,
                                                ignoreHeight: false,
                                                breakPages: true,
                                                className: 'docx'
                                            })
                                                .then(() => {
                                                    const pageCounterEl = document.getElementById('previewHeaderPageNo');
                                                    const sections = Array.from(container.querySelectorAll('section.docx'));
                                                    if (pageCounterEl && sections.length > 0) {
                                                        // Her bölümün gerçek A4 (210x297mm -> oran 1.4143) sayfa yüksekliğine göre A4 sayfa sayısını hesapla
                                                        const sectionMeta = sections.map(sec => {
                                                            const rect = sec.getBoundingClientRect();
                                                            const a4HeightPx = Math.max(400, (rect.width || 794) * (297 / 210));
                                                            const subPages = Math.max(1, Math.ceil((sec.scrollHeight - 40) / a4HeightPx));
                                                            return { sec, a4HeightPx, subPages };
                                                        });
                                                        const totalA4Pages = sectionMeta.reduce((acc, m) => acc + m.subPages, 0);
                                                        pageCounterEl.textContent = '1 / ' + totalA4Pages;

                                                        const updateCurrentA4Page = () => {
                                                            const cRect = container.getBoundingClientRect();
                                                            const viewMidY = cRect.top + (cRect.height * 0.35);
                                                            let current = 1;
                                                            let offset = 0;
                                                            for (let i = 0; i < sectionMeta.length; i++) {
                                                                const m = sectionMeta[i];
                                                                const r = m.sec.getBoundingClientRect();
                                                                if (r.top <= viewMidY) {
                                                                    const scrolledInto = Math.max(0, viewMidY - r.top);
                                                                    const subIdx = Math.min(m.subPages, Math.floor(scrolledInto / m.a4HeightPx) + 1);
                                                                    current = offset + subIdx;
                                                                }
                                                                offset += m.subPages;
                                                            }
                                                            pageCounterEl.textContent = Math.min(totalA4Pages, Math.max(1, current)) + ' / ' + totalA4Pages;
                                                        };
                                                        container.addEventListener('scroll', updateCurrentA4Page, { passive: true });
                                                    }
                                                })
                                                .catch(e => {
                                                    container.innerHTML = '<div style="padding:20px; color:var(--danger-color); display:flex; flex-direction:column; align-items:center;"><i data-lucide="file-x" style="width:48px;height:48px;margin-bottom:15px;opacity:0.5;"></i><p>Bu Word belgesi (.doc veya karmaşık formatlı) önizlenemedi.</p><a href="' + docxUrl + '&download=1" class="btn btn-primary mt-15"><i data-lucide="download" style="width: 16px; margin-right: 5px;"></i>Dosyayı Bilgisayara Yazdır</a></div>';
                                                    lucide.createIcons();
                                                });
                                        })
                                        .catch(e => {
                                             document.getElementById('docx-loading').innerHTML = 'Dosya yüklenirken hata oluştu.';
                                        });
                                });
                            </script>
                        @endpush
                    @elseif ($isExcel)
                        <div id="excel-preview-wrapper" style="display: flex; flex-direction: column; height: 100%; background: #fff; border-radius: 6px; border: 1px solid #e2e8f0; overflow: hidden;">
                            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; padding: 10px 14px; background: #f8fafc; border-bottom: 1px solid #e2e8f0;">
                                <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
                                    <span style="display: inline-flex; align-items: center; gap: 6px; background: #dcfce7; color: #166534; border: 1px solid #86efac; padding: 3px 10px; border-radius: 999px; font-weight: 700; font-size: 0.76rem;">
                                        <i data-lucide="sheet" style="width: 14px;"></i> {{ __('Excel Canlı Önizleme') }}
                                    </span>
                                    <span id="excel-stats-badge" style="font-size: 0.78rem; color: #475569; font-weight: 500;">{{ __('Yükleniyor...') }}</span>
                                </div>
                                <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                                    <div style="position: relative;">
                                        <i data-lucide="search" style="width: 14px; position: absolute; left: 9px; top: 50%; transform: translateY(-50%); color: #94a3b8; pointer-events: none;"></i>
                                        <input type="text" id="excel-search-input" placeholder="{{ __('Tabloda ara...') }}"
                                            style="padding: 5px 10px 5px 28px; font-size: 0.8rem; border: 1px solid #cbd5e1; border-radius: 6px; width: 200px; outline: none; background: #fff;">
                                    </div>
                                    <a href="{{ route('documents.download', ['document' => $document->id, 'v' => $document->currentVersion?->id, 'download' => 1]) }}"
                                        class="btn btn-sm btn-outline-primary" style="display: inline-flex; align-items: center; gap: 5px; font-size: 0.78rem;">
                                        <i data-lucide="download" style="width: 14px;"></i> {{ __('Excel İndir') }}
                                    </a>
                                </div>
                            </div>

                            <div id="excel-sheet-tabs" style="display: none; gap: 4px; padding: 8px 12px 0; background: #f1f5f9; border-bottom: 1px solid #cbd5e1; overflow-x: auto; flex-shrink: 0;"></div>

                            <div id="excel-row-limit-notice" style="display: none; padding: 6px 14px; background: #fffbeb; color: #92400e; border-bottom: 1px solid #fde68a; font-size: 0.78rem; align-items: center; gap: 6px;">
                                <i data-lucide="info" style="width: 14px; flex-shrink: 0;"></i>
                                <span id="excel-row-limit-text"></span>
                            </div>

                            <div id="excel-table-viewport" style="flex: 1; overflow: auto; position: relative; background: #fff;">
                                <div id="excel-loading" style="display: flex; justify-content: center; align-items: center; height: 100%; color: var(--text-muted); gap: 10px;">
                                    <i data-lucide="loader" class="spin" style="width: 24px; animation: spin 1s linear infinite;"></i>
                                    <span>{{ __('Excel tablosu hazırlanıyor...') }}</span>
                                </div>
                            </div>
                        </div>

                        <style>
                            .excel-preview-table {
                                width: 100%;
                                border-collapse: collapse;
                                font-size: 0.82rem;
                                color: #1e293b;
                            }
                            .excel-preview-table thead th {
                                position: sticky;
                                top: 0;
                                z-index: 2;
                                background: #f1f5f9;
                                color: #0f172a;
                                font-weight: 700;
                                text-align: left;
                                padding: 8px 12px;
                                border-bottom: 2px solid #cbd5e1;
                                border-right: 1px solid #e2e8f0;
                                white-space: nowrap;
                            }
                            .excel-preview-table tbody td {
                                padding: 7px 12px;
                                border-bottom: 1px solid #e2e8f0;
                                border-right: 1px solid #f1f5f9;
                                max-width: 360px;
                                overflow: hidden;
                                text-overflow: ellipsis;
                                white-space: nowrap;
                            }
                            .excel-preview-table tbody tr:nth-child(even) {
                                background: #f8fafc;
                            }
                            .excel-preview-table tbody tr:hover {
                                background: #eff6ff;
                            }
                            .excel-preview-table .excel-row-num {
                                background: #f8fafc;
                                color: #64748b;
                                font-weight: 600;
                                text-align: center;
                                width: 46px;
                                min-width: 46px;
                                border-right: 1px solid #cbd5e1;
                                user-select: none;
                            }
                            .excel-sheet-tab-btn {
                                padding: 6px 14px;
                                border: 1px solid transparent;
                                border-bottom: none;
                                border-radius: 6px 6px 0 0;
                                background: transparent;
                                color: #475569;
                                font-size: 0.8rem;
                                font-weight: 600;
                                cursor: pointer;
                                white-space: nowrap;
                                transition: background 0.15s, color 0.15s;
                            }
                            .excel-sheet-tab-btn:hover {
                                background: #e2e8f0;
                                color: #0f172a;
                            }
                            .excel-sheet-tab-btn.active {
                                background: #fff;
                                color: #166534;
                                border-color: #cbd5e1;
                                position: relative;
                                bottom: -1px;
                            }
                        </style>

                        @push('scripts')
                            <script src="https://cdn.sheetjs.com/xlsx-0.20.2/package/dist/xlsx.full.min.js"></script>
                            <script>
                                document.addEventListener('DOMContentLoaded', function() {
                                    const excelUrl = "{{ route('documents.download', $document->id) }}?v={{ $document->currentVersion?->id }}&t={{ time() }}";
                                    const downloadUrl = "{{ route('documents.download', ['document' => $document->id, 'v' => $document->currentVersion?->id, 'download' => 1]) }}";
                                    const MAX_RENDER_ROWS = 1000;

                                    const viewport = document.getElementById('excel-table-viewport');
                                    const tabsBar = document.getElementById('excel-sheet-tabs');
                                    const statsBadge = document.getElementById('excel-stats-badge');
                                    const searchInput = document.getElementById('excel-search-input');
                                    const limitNotice = document.getElementById('excel-row-limit-notice');
                                    const limitText = document.getElementById('excel-row-limit-text');

                                    let workbook = null;
                                    let activeSheetName = null;
                                    let activeRows = [];

                                    function colIndexToLetter(index) {
                                        let letter = '';
                                        let n = index;
                                        while (n >= 0) {
                                            letter = String.fromCharCode((n % 26) + 65) + letter;
                                            n = Math.floor(n / 26) - 1;
                                        }
                                        return letter;
                                    }

                                    function renderTable(query) {
                                        const normalizedQuery = (query || '').trim().toLowerCase();
                                        viewport.innerHTML = '';

                                        if (!activeRows || activeRows.length === 0) {
                                            const emptyDiv = document.createElement('div');
                                            emptyDiv.style.cssText = 'display:flex;align-items:center;justify-content:center;height:100%;color:#64748b;font-size:0.9rem;';
                                            emptyDiv.textContent = 'Bu çalışma sayfasında veri bulunmuyor.';
                                            viewport.appendChild(emptyDiv);
                                            statsBadge.textContent = '0 satır × 0 sütun';
                                            limitNotice.style.display = 'none';
                                            return;
                                        }

                                        let maxCols = 0;
                                        for (let i = 0; i < activeRows.length; i++) {
                                            if (Array.isArray(activeRows[i]) && activeRows[i].length > maxCols) {
                                                maxCols = activeRows[i].length;
                                            }
                                        }
                                        if (maxCols === 0) {
                                            maxCols = 1;
                                        }

                                        const headerRow = Array.isArray(activeRows[0]) ? activeRows[0] : [];
                                        const dataRows = activeRows.slice(1);

                                        const filteredRows = normalizedQuery
                                            ? dataRows.filter(row => Array.isArray(row) && row.some(cell => String(cell ?? '').toLowerCase().includes(normalizedQuery)))
                                            : dataRows;

                                        const totalDataCount = filteredRows.length;
                                        const truncated = totalDataCount > MAX_RENDER_ROWS;
                                        const rowsToRender = truncated ? filteredRows.slice(0, MAX_RENDER_ROWS) : filteredRows;

                                        if (truncated) {
                                            limitText.textContent = 'Performans için ilk ' + MAX_RENDER_ROWS.toLocaleString('tr-TR') + ' satır gösteriliyor (Toplam: ' + totalDataCount.toLocaleString('tr-TR') + ' satır). Tüm veriler için dosyayı indirebilirsiniz.';
                                            limitNotice.style.display = 'flex';
                                        } else {
                                            limitNotice.style.display = 'none';
                                        }

                                        statsBadge.textContent = (activeRows.length).toLocaleString('tr-TR') + ' satır × ' + maxCols + ' sütun' + (normalizedQuery ? (' (' + totalDataCount + ' eşleşme)') : '');

                                        const table = document.createElement('table');
                                        table.className = 'excel-preview-table';

                                        const thead = document.createElement('thead');
                                        const headTr = document.createElement('tr');
                                        const cornerTh = document.createElement('th');
                                        cornerTh.className = 'excel-row-num';
                                        cornerTh.textContent = '#';
                                        headTr.appendChild(cornerTh);

                                        for (let c = 0; c < maxCols; c++) {
                                            const th = document.createElement('th');
                                            const rawHeader = headerRow[c];
                                            th.textContent = (rawHeader !== undefined && rawHeader !== null && String(rawHeader).trim() !== '')
                                                ? String(rawHeader)
                                                : colIndexToLetter(c);
                                            headTr.appendChild(th);
                                        }
                                        thead.appendChild(headTr);
                                        table.appendChild(thead);

                                        const tbody = document.createElement('tbody');
                                        const fragment = document.createDocumentFragment();

                                        if (rowsToRender.length === 0) {
                                            const tr = document.createElement('tr');
                                            const td = document.createElement('td');
                                            td.colSpan = maxCols + 1;
                                            td.style.cssText = 'text-align:center;padding:28px;color:#64748b;';
                                            td.textContent = normalizedQuery ? 'Arama kriterine uygun satır bulunamadı.' : 'Başlık satırı dışında veri satırı bulunmuyor.';
                                            tr.appendChild(td);
                                            fragment.appendChild(tr);
                                        } else {
                                            for (let r = 0; r < rowsToRender.length; r++) {
                                                const row = Array.isArray(rowsToRender[r]) ? rowsToRender[r] : [];
                                                const tr = document.createElement('tr');

                                                const numTd = document.createElement('td');
                                                numTd.className = 'excel-row-num';
                                                numTd.textContent = String(r + 2);
                                                tr.appendChild(numTd);

                                                for (let c = 0; c < maxCols; c++) {
                                                    const td = document.createElement('td');
                                                    const val = row[c] !== undefined && row[c] !== null ? String(row[c]) : '';
                                                    td.textContent = val;
                                                    if (val.length > 40) {
                                                        td.title = val;
                                                    }
                                                    tr.appendChild(td);
                                                }
                                                fragment.appendChild(tr);
                                            }
                                        }

                                        tbody.appendChild(fragment);
                                        table.appendChild(tbody);
                                        viewport.appendChild(table);

                                        // Excel tablosunu A4 Yatay (ortalama 26 satır/sayfa) düzenine göre sayfa numaralandır
                                        const pageCounterEl = document.getElementById('previewHeaderPageNo');
                                        if (pageCounterEl) {
                                            const ROWS_PER_A4 = 26;
                                            const totalA4Pages = Math.max(1, Math.ceil((totalDataCount + 1) / ROWS_PER_A4));
                                            pageCounterEl.textContent = '1 / ' + totalA4Pages;
                                            viewport.onscroll = function () {
                                                const maxScroll = Math.max(1, viewport.scrollHeight - viewport.clientHeight);
                                                const ratio = Math.min(1, Math.max(0, viewport.scrollTop / maxScroll));
                                                const current = Math.min(totalA4Pages, Math.floor(ratio * totalA4Pages) + 1);
                                                pageCounterEl.textContent = current + ' / ' + totalA4Pages;
                                            };
                                        }
                                    }

                                    function selectSheet(sheetName) {
                                        activeSheetName = sheetName;
                                        const sheet = workbook.Sheets[sheetName];
                                        activeRows = XLSX.utils.sheet_to_json(sheet, { header: 1, defval: '', raw: false });

                                        Array.from(tabsBar.querySelectorAll('.excel-sheet-tab-btn')).forEach(btn => {
                                            btn.classList.toggle('active', btn.dataset.sheet === sheetName);
                                        });

                                        renderTable(searchInput ? searchInput.value : '');
                                    }

                                    if (searchInput) {
                                        let searchTimer = null;
                                        searchInput.addEventListener('input', function() {
                                            clearTimeout(searchTimer);
                                            const val = this.value;
                                            searchTimer = setTimeout(() => renderTable(val), 180);
                                        });
                                    }

                                    fetch(excelUrl)
                                        .then(response => {
                                            if (!response.ok) throw new Error('Ağ hatası (' + response.status + ')');
                                            return response.arrayBuffer();
                                        })
                                        .then(buffer => {
                                            if (typeof XLSX === 'undefined') {
                                                throw new Error('Excel görüntüleme kütüphanesi yüklenemedi.');
                                            }
                                            workbook = XLSX.read(buffer, { type: 'array' });
                                            const sheetNames = workbook.SheetNames || [];
                                            if (sheetNames.length === 0) {
                                                throw new Error('Çalışma kitabı boş.');
                                            }

                                            if (sheetNames.length > 1) {
                                                tabsBar.style.display = 'flex';
                                                tabsBar.innerHTML = '';
                                                sheetNames.forEach(name => {
                                                    const btn = document.createElement('button');
                                                    btn.type = 'button';
                                                    btn.className = 'excel-sheet-tab-btn';
                                                    btn.dataset.sheet = name;
                                                    btn.textContent = name;
                                                    btn.addEventListener('click', () => selectSheet(name));
                                                    tabsBar.appendChild(btn);
                                                });
                                            }

                                            selectSheet(sheetNames[0]);
                                            if (typeof lucide !== 'undefined') lucide.createIcons();
                                        })
                                        .catch(err => {
                                            viewport.innerHTML = '';
                                            const errBox = document.createElement('div');
                                            errBox.style.cssText = 'display:flex;flex-direction:column;align-items:center;justify-content:center;height:100%;padding:24px;text-align:center;color:var(--danger-color);gap:10px;';
                                            const msg = document.createElement('p');
                                            msg.textContent = 'Excel dosyası tarayıcıda önizlenemedi: ' + (err.message || 'Bilinmeyen hata');
                                            const link = document.createElement('a');
                                            link.href = downloadUrl;
                                            link.className = 'btn btn-primary';
                                            link.textContent = 'Dosyayı Bilgisayara İndir';
                                            errBox.appendChild(msg);
                                            errBox.appendChild(link);
                                            viewport.appendChild(errBox);
                                            statsBadge.textContent = 'Önizleme başarısız';
                                        });
                                });
                            </script>
                        @endpush
                    @else
                        <div
                            style="display: flex; flex-direction: column; align-items: center; justify-content: center; height: 100%; color: var(--text-muted);">
                            <i data-lucide="file-x"
                                style="width: 48px; height: 48px; margin-bottom: 15px; opacity: 0.5;"></i>
                            <p>{{ __('Bu dosya formatı') }} ({{ $mimeType }}) {{ __('tarayıcıda önizlenemez.') }}</p>
                            <a href="{{ route('documents.download', ['document' => $document->id, 'download' => 1]) }}"
                                class="btn btn-primary mt-15">
                                <i data-lucide="download" style="width: 16px; margin-right: 5px;"></i>
                                {{ __('Dosyayı Bilgisayara İndir') }}
                            </a>
                        </div>
                    @endif
                @else
                    <div
                        style="display: flex; flex-direction: column; align-items: center; justify-content: center; height: 100%; color: var(--text-muted);">
                        <i data-lucide="alert-circle"
                            style="width: 48px; height: 48px; margin-bottom: 15px; opacity: 0.5;"></i>
                        <p>{{ __('Bu belgeye ait fiziksel bir dosya bulunamadı.') }}</p>
                    </div>
                @endif
                    </div>
                    @if (!$isPdf && !$isVideo && !$document->shouldSkipIsoStamp() && !empty($headerMeta))
                        <div style="flex-shrink: 0; border-top: 1px solid {{ !empty($headerMeta['is_warning_status']) ? '#fca5a5' : '#cbd5e1' }}; background: {{ !empty($headerMeta['is_warning_status']) ? '#fef2f2' : '#ffffff' }}; color: {{ !empty($headerMeta['is_warning_status']) ? '#b91c1c' : '#64748b' }}; font-size: 0.72rem; font-weight: {{ !empty($headerMeta['is_warning_status']) ? '700' : '500' }}; text-align: center; padding: 5px 10px; border-radius: 4px;">
                            {{ $headerMeta['footer_text'] }}
                        </div>
                    @endif
                </div>
            </div>

            {{-- 2. AI  --}}
            <div id="tab-ai" class="tab-pane" style="display: none; opacity: 0; transition: opacity 0.3s;">
                <div class="rag-chat-container">
                    <div class="rag-chat-header">
                        <div style="display: flex; align-items: center; gap: 10px;">
                            <div
                                style="width: 32px; height: 32px; background: var(--primary-color); border-radius: 8px; display: flex; align-items: center; justify-content: center; color: white;">
                                <i data-lucide="bot" style="width: 18px;"></i>
                            </div>
                            <div>
                                <h3 style="margin: 0; font-size: 1rem; color: var(--primary-color);">DMS Yapay Zeka
                                    Asistanı</h3>
                                <span style="font-size: 0.75rem; color: var(--text-muted);">{{ $document->title }}
                                    bağlamında çalışır</span>
                            </div>
                        </div>
                    </div>

                    <div class="rag-chat-messages" id="chatBox">
                        <div class="chat-bubble chat-ai">
                            <strong>Merhaba!</strong> Ben KÖKSAN DMS Asistanı.<br>
                            Bu belge hakkında analiz yapmak, özet çıkarmak veya spesifik bir maddeyi sormak için hazırım.
                            Size nasıl yardımcı olabilirim?
                        </div>
                    </div>

                    <div class="rag-chat-input-area">
                        <input type="text" id="chatInput" class="rag-input"
                            placeholder="Dokümanla ilgili sorunuzu yazın..." autocomplete="off">
                        <button id="chatSendBtn" class="rag-btn">
                            <i data-lucide="send" style="width: 18px;"></i>
                        </button>
                    </div>
                </div>
            </div>

            <div id="tab-info" class="tab-pane" style="display: none; opacity: 0; transition: opacity 0.3s;">
                <div class="tab-header" style="margin-bottom: 25px;">
                    <h2 style="font-size: 1.25rem; margin-bottom: 5px; display: flex; align-items: center; flex-wrap: wrap; gap: 6px;">
                        {{ __('Doküman Üst Verileri (Kurumsal Kimlik)') }}
                        @include('partials.iso10013-tip', ['tip' => 'document_identification'])
                    </h2>
                    <p class="text-muted" style="font-size: 0.9rem;">
                        {{ __('Bu belgenin sistem üzerindeki kimlik, ISO 10013 uyumluluk ve imha bilgileri aşağıdadır.') }}
                    </p>
                </div>

                {{-- CANLI ISO 10013:2021 UYUMLULUK KONTROL KARTI --}}
                @if (!empty($iso10013Compliance))
                    @php
                        $barColor = $iso10013Compliance['level'] === 'high' ? '#16a34a' : ($iso10013Compliance['level'] === 'medium' ? '#d97706' : '#dc2626');
                        $cardBg = $iso10013Compliance['level'] === 'high' ? '#f0fdf4' : ($iso10013Compliance['level'] === 'medium' ? '#fffbeb' : '#fef2f2');
                    @endphp
                    <div id="iso10013-compliance-card"
                        style="margin-bottom: 24px; border: 1px solid var(--border-color); border-left: 4px solid {{ $barColor }}; border-radius: 12px; background: #fff; overflow: hidden;">
                        <div style="padding: 14px 18px; background: {{ $cardBg }}; border-bottom: 1px solid var(--border-color); display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 12px;">
                            <div style="display: flex; align-items: center; gap: 10px;">
                                <i data-lucide="award" style="width: 22px; height: 22px; color: {{ $barColor }};"></i>
                                <div>
                                    <div style="font-weight: 800; font-size: 0.96rem; color: #0f172a;">
                                        {{ __('ISO 10013:2021 Uyumluluk Karnesi') }} — %{{ $iso10013Compliance['score'] }} ({{ $iso10013Compliance['passed_count'] }}/{{ $iso10013Compliance['total_count'] }})
                                    </div>
                                    <div style="font-size: 0.78rem; color: #475569;">
                                        {{ $iso10013Compliance['level_label'] }} ·
                                        {{ __('Kaynak:') }}
                                        <strong>{{ $iso10013Compliance['origin'] === 'external' ? __('Dış Kaynaklı') : __('İç Kaynaklı') }}</strong>
                                        @if ($iso10013Compliance['external_source'])
                                            ({{ $iso10013Compliance['external_source'] }})
                                        @endif
                                        @php $docMetaArr = is_array($document->metadata) ? $document->metadata : []; @endphp
                                        @if (!empty($docMetaArr['last_reviewed_at']))
                                            · {{ __('Son Gözden Geçirme:') }} <strong>{{ $docMetaArr['last_reviewed_at'] }}</strong> ({{ $docMetaArr['last_reviewed_by'] ?? '' }})
                                        @endif
                                    </div>
                                </div>
                            </div>
                            <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                                @can('update', $document)
                                    @if ($document->status !== 'archived')
                                        <button type="button" onclick="document.getElementById('isoReviewConfirmModal').style.display='flex'"
                                            class="btn btn-sm btn-outline-success" style="background: #fff; font-size: 0.78rem; font-weight: 600;">
                                            <i data-lucide="check-circle-2" style="width: 13px;"></i> {{ __('Gözden Geçirildi (Değişiklik Yok)') }}
                                        </button>
                                    @endif
                                    @if ($iso10013Compliance['score'] < 100)
                                        <a href="{{ route('documents.edit', $document->id) }}" class="btn btn-sm btn-outline-primary" style="background: #fff; font-size: 0.78rem;">
                                            <i data-lucide="edit-3" style="width: 13px;"></i> {{ __('Eksikleri Tamamla') }}
                                        </a>
                                    @endif
                                @endcan
                                <button type="button" onclick="openIso10013GuideModal()" class="btn btn-sm btn-outline-secondary" style="background: #fff; font-size: 0.78rem;">
                                    {{ __('Rehber') }}
                                </button>
                            </div>
                        </div>
                        <div style="height: 5px; background: #e2e8f0; width: 100%;">
                            <div style="height: 100%; width: {{ $iso10013Compliance['score'] }}%; background: {{ $barColor }}; transition: width 0.3s ease;"></div>
                        </div>
                        <div style="padding: 14px 18px; display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 10px;">
                            @php $canEditDocForIso = auth()->user()->can('update', $document); @endphp
                            @foreach ($iso10013Compliance['checks'] as $chk)
                                @php
                                    $chkBg = $chk['status'] === 'pass' ? '#f0fdf4' : ($chk['status'] === 'info' ? '#f8fafc' : ($chk['status'] === 'warn' ? '#fffbeb' : '#fef2f2'));
                                    $chkBorder = $chk['status'] === 'pass' ? '#bbf7d0' : ($chk['status'] === 'info' ? '#cbd5e1' : ($chk['status'] === 'warn' ? '#fde68a' : '#fecaca'));
                                    $chkIcon = $chk['status'] === 'pass' ? '✅' : ($chk['status'] === 'info' ? 'ℹ️' : ($chk['status'] === 'warn' ? '⚠️' : '❌'));
                                    $chkAction = $chk['action'] ?? null;
                                    $isActionable = !empty($chkAction) && (($chkAction['type'] ?? '') !== 'edit' || $canEditDocForIso);
                                @endphp
                                <div @if ($isActionable)
                                        role="button" tabindex="0"
                                        class="iso-check-actionable"
                                        data-iso-action-type="{{ $chkAction['type'] }}"
                                        data-iso-action-target="{{ $chkAction['target'] }}"
                                        data-iso-action-hint="{{ $chk['label'] }}"
                                        onclick="handleIsoFixAction(this.dataset.isoActionType, this.dataset.isoActionTarget, this.dataset.isoActionHint)"
                                        onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();this.click();}"
                                        title="{{ __('Düzeltmek için tıklayın: ') . ($chkAction['label'] ?? '') }}"
                                    @endif
                                    style="padding: 9px 11px; border-radius: 8px; background: {{ $chkBg }}; border: 1px solid {{ $chkBorder }}; font-size: 0.8rem; {{ $isActionable ? 'cursor: pointer;' : '' }}">
                                    <div style="display: flex; align-items: center; justify-content: space-between; gap: 6px; margin-bottom: 3px;">
                                        <strong style="color: #0f172a;">{{ $chkIcon }} {{ $chk['label'] }}</strong>
                                        <span style="font-size: 0.68rem; font-weight: 700; color: #1d4ed8; background: #fff; padding: 1px 6px; border-radius: 999px; border: 1px solid #bfdbfe; white-space: nowrap;">
                                            {{ $chk['clause'] }}
                                        </span>
                                    </div>
                                    <div style="color: #475569; font-size: 0.76rem; line-height: 1.4;">{{ $chk['detail'] }}</div>
                                    @if ($isActionable)
                                        <div style="margin-top: 7px; display: flex; justify-content: flex-end;">
                                            <span class="iso-fix-pill">
                                                {{ $chkAction['label'] ?? __('Düzeltmeye Git') }} →
                                            </span>
                                        </div>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif

                {{-- GELİŞMİŞ OKUDUM / ANLADIM & TEBLİĞ-TEBELLÜĞ TAKİBİ KARTI --}}
                @if (!empty($ackSummary) && $document->currentVersion)
                    @php
                        $canRemindAck = !empty($canManageAck);
                        $ackBarClr = $ackSummary['rate'] >= 80 ? '#16a34a' : ($ackSummary['rate'] >= 40 ? '#d97706' : '#dc2626');
                        $activeCampaign = $ackSummary['campaign'] ?? null;
                    @endphp
                    <div id="iso-ack-tracker-card"
                        style="margin-bottom: 24px; border: 1px solid var(--border-color); border-left: 4px solid {{ $ackBarClr }}; border-radius: 12px; background: #fff; overflow: hidden;">
                        <div style="padding: 14px 18px; background: #f8fafc; border-bottom: 1px solid var(--border-color); display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 10px;">
                            <div>
                                <div style="font-weight: 800; font-size: 0.94rem; color: #0f172a; display: flex; align-items: center; flex-wrap: wrap; gap: 7px;">
                                    <span>📌 {{ __('Okudum / Anladım & Tebliğ–Tebellüğ Takibi') }} (v{{ $ackSummary['version_number'] }})</span>
                                    <span style="font-size: 0.71rem; font-weight: 700; background: {{ !empty($ackSummary['has_campaign']) ? '#ede9fe' : '#e2e8f0' }}; color: {{ !empty($ackSummary['has_campaign']) ? '#5b21b6' : '#475569' }}; padding: 2px 8px; border-radius: 999px;">
                                        🎯 {{ $ackSummary['scope_label'] ?? __('Departman Hedefi') }}
                                    </span>
                                    @if ($activeCampaign?->due_date)
                                        <span style="font-size: 0.71rem; font-weight: 700; background: {{ ($ackSummary['overdue_count'] ?? 0) > 0 ? '#fee2e2' : '#fef3c7' }}; color: {{ ($ackSummary['overdue_count'] ?? 0) > 0 ? '#991b1b' : '#92400e' }}; padding: 2px 8px; border-radius: 999px;">
                                            📅 {{ __('Son Tarih:') }} {{ $activeCampaign->due_date->format('d.m.Y') }}
                                            @if (($ackSummary['overdue_count'] ?? 0) > 0)
                                                · {{ $ackSummary['overdue_count'] }} {{ __('geciken') }}
                                            @endif
                                        </span>
                                    @endif
                                    @if ($activeCampaign?->auto_remind_days)
                                        <span style="font-size: 0.7rem; font-weight: 600; background: #eff6ff; color: #1d4ed8; padding: 2px 8px; border-radius: 999px;">
                                            🔄 {{ $activeCampaign->auto_remind_days }} {{ __('günde bir hatırlat') }}
                                        </span>
                                    @endif
                                    @if ($activeCampaign?->escalate_to_manager)
                                        <span style="font-size: 0.7rem; font-weight: 600; background: #fff7ed; color: #c2410c; padding: 2px 8px; border-radius: 999px;">
                                            ⚡ {{ __('Yönetici Eskalasyonu Açık') }}
                                        </span>
                                    @endif
                                </div>
                                <div style="font-size: 0.77rem; color: #475569; margin-top: 4px;">
                                    @if ($ackSummary['target_total'] > 0)
                                        {{ __('Hedef Tamamlanma:') }} <strong>{{ $ackSummary['dept_acknowledged'] ?? 0 }} / {{ $ackSummary['target_total'] }}</strong> (%{{ $ackSummary['rate'] }}) ·
                                        {{ __('Toplam Onaylayan:') }} <strong>{{ $ackSummary['acknowledged_count'] }}</strong>
                                    @else
                                        {{ __('Toplam Onaylayan Personel:') }} <strong>{{ $ackSummary['acknowledged_count'] }}</strong>
                                    @endif
                                </div>
                            </div>
                            <div style="display: flex; align-items: center; gap: 6px; flex-wrap: wrap;">
                                @if ($canRemindAck && in_array($document->status, ['published', 'approved'], true))
                                    <button type="button" onclick="openAckCampaignModal()" class="btn btn-sm btn-primary"
                                        style="font-size: 0.77rem; font-weight: 700; display: inline-flex; align-items: center; gap: 5px;">
                                        <i data-lucide="users" style="width: 13px;"></i>
                                        {{ !empty($ackSummary['has_campaign']) ? __('Hedef Kitleyi Düzenle') : __('Tebliğ / Hedef Ata') }}
                                    </button>
                                @endif
                                @if ($canRemindAck && $ackSummary['unacknowledged_users']->isNotEmpty())
                                    <form action="{{ route('documents.acknowledge.remind', $document->id) }}" method="POST" style="margin: 0;"
                                        onsubmit="return confirm('{{ __('Henüz onaylamayan :count personele hatırlatma bildirimi gönderilsin mi?', ['count' => $ackSummary['unacknowledged_users']->count()]) }}');">
                                        @csrf
                                        <button type="submit" class="btn btn-sm btn-outline-primary" style="background: #fff; font-size: 0.77rem; font-weight: 600;">
                                            <i data-lucide="bell-ring" style="width: 13px;"></i>
                                            {{ __('Hatırlat') }} ({{ $ackSummary['unacknowledged_users']->count() }})
                                        </button>
                                    </form>
                                @endif
                                <a href="{{ route('documents.acknowledge.report', ['document' => $document->id, 'format' => 'pdf']) }}"
                                    class="btn btn-sm btn-outline-danger" style="background: #fff; font-size: 0.76rem; font-weight: 600; display: inline-flex; align-items: center; gap: 4px;"
                                    title="{{ __('Resmi Tebliğ–Tebellüğ Kanıt Raporunu PDF indir') }}">
                                    <i data-lucide="file-text" style="width: 13px;"></i> {{ __('Kanıt PDF') }}
                                </a>
                                <a href="{{ route('documents.acknowledge.report', ['document' => $document->id, 'format' => 'csv']) }}"
                                    class="btn btn-sm btn-outline-success" style="background: #fff; font-size: 0.76rem; font-weight: 600; display: inline-flex; align-items: center; gap: 4px;"
                                    title="{{ __('Onay / Tebliğ Listesini Excel/CSV indir') }}">
                                    <i data-lucide="file-spreadsheet" style="width: 13px;"></i> CSV
                                </a>
                            </div>
                        </div>
                        @if ($ackSummary['target_total'] > 0)
                            <div style="height: 5px; background: #e2e8f0;">
                                <div style="height: 100%; width: {{ $ackSummary['rate'] }}%; background: {{ $ackBarClr }};"></div>
                            </div>
                        @endif
                        <div style="padding: 14px 18px; display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 14px;">
                            <div style="background: #f0fdf4; border: 1px solid #bbf7d0; border-radius: 8px; padding: 10px 12px;">
                                <div style="font-weight: 700; font-size: 0.8rem; color: #166534; margin-bottom: 6px;">
                                    ✅ {{ __('Tebellüğ / Onay Verenler') }} ({{ $ackSummary['acknowledged_entries']->count() }})
                                </div>
                                <div style="max-height: 180px; overflow-y: auto; display: flex; flex-direction: column; gap: 5px; font-size: 0.76rem;">
                                    @forelse ($ackSummary['acknowledged_entries'] as $ackLog)
                                        <div style="background: #fff; padding: 5px 8px; border-radius: 6px; border: 1px solid #dcfce7;">
                                            <div style="display: flex; justify-content: space-between; gap: 8px; align-items: center;">
                                                <span style="font-weight: 700; color: #0f172a;">
                                                    {{ $ackLog->user?->name ?? 'Kullanıcı' }}
                                                    @if ($ackLog->user?->registration_no)
                                                        <span style="font-weight: 500; color: #64748b;">({{ $ackLog->user->registration_no }})</span>
                                                    @endif
                                                </span>
                                                <span style="color: #059669; font-weight: 600; white-space: nowrap;">{{ $ackLog->created_at?->format('d.m.Y H:i') }}</span>
                                            </div>
                                            <div style="font-size: 0.71rem; color: #64748b; display: flex; justify-content: space-between; gap: 6px; margin-top: 2px;">
                                                <span>{{ $ackLog->user?->department?->name ?? '' }}</span>
                                                @if (!empty($ackLog->ip_address))
                                                    <span style="font-family: monospace;">IP: {{ $ackLog->ip_address }}</span>
                                                @endif
                                            </div>
                                            @if (!empty($ackLog->note))
                                                <div style="font-size: 0.72rem; color: #334155; margin-top: 3px; padding-top: 3px; border-top: 1px dashed #e2e8f0;">
                                                    💬 {{ $ackLog->note }}
                                                </div>
                                            @endif
                                        </div>
                                    @empty
                                        <span style="color: #64748b; font-style: italic;">{{ __('Bu sürüm için henüz onay veren personel yok.') }}</span>
                                    @endforelse
                                </div>
                            </div>

                            <div style="background: #fffbeb; border: 1px solid #fde68a; border-radius: 8px; padding: 10px 12px;">
                                <div style="font-weight: 700; font-size: 0.8rem; color: #92400e; margin-bottom: 6px;">
                                    ⏳ {{ __('Henüz Onaylamayan Hedef Personel') }} ({{ $ackSummary['unacknowledged_users']->count() }})
                                </div>
                                <div style="max-height: 180px; overflow-y: auto; display: flex; flex-direction: column; gap: 5px; font-size: 0.76rem;">
                                    @forelse ($ackSummary['unacknowledged_users'] as $unreadU)
                                        <div style="background: #fff; padding: 5px 8px; border-radius: 6px; border: 1px solid {{ !empty($unreadU->is_overdue) ? '#fca5a5' : '#fef3c7' }};">
                                            <div style="display: flex; justify-content: space-between; gap: 8px; align-items: center;">
                                                <span style="font-weight: 700; color: #0f172a;">
                                                    {{ $unreadU->name }}
                                                    @if (!empty($unreadU->registration_no))
                                                        <span style="font-weight: 500; color: #64748b;">({{ $unreadU->registration_no }})</span>
                                                    @endif
                                                </span>
                                                @if (!empty($unreadU->is_overdue))
                                                    <span style="font-size: 0.68rem; font-weight: 800; background: #fee2e2; color: #991b1b; padding: 1px 6px; border-radius: 999px;">GECİKTİ</span>
                                                @elseif (($unreadU->reminder_count ?? 0) > 0)
                                                    <span style="font-size: 0.68rem; font-weight: 700; background: #eff6ff; color: #1d4ed8; padding: 1px 6px; border-radius: 999px;">🔔 {{ $unreadU->reminder_count }}x</span>
                                                @endif
                                            </div>
                                            <div style="font-size: 0.71rem; color: #64748b; display: flex; justify-content: space-between; gap: 6px; margin-top: 2px;">
                                                <span>{{ $unreadU->department_name ?? $unreadU->email }}</span>
                                                <span>{{ $unreadU->email }}</span>
                                            </div>
                                        </div>
                                    @empty
                                        <span style="color: #166534; font-weight: 600;">{{ $ackSummary['target_total'] > 0 ? __('Hedef kitledeki tüm personel onayladı!') : __('Henüz hedef kitle atanmamış. Yukarıdaki "Tebliğ / Hedef Ata" butonundan hedef belirleyebilirsiniz.') }}</span>
                                    @endforelse
                                </div>
                            </div>
                        </div>
                    </div>
                @endif

                <div class="metadata-grid" style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px;">

                    {{-- 1. TEMEL BİLGİLER --}}
                    <div
                        style="border: 1px solid var(--border-color); border-radius: 8px; padding: 20px; background: #fafafa;">
                        <h3
                            style="font-size: 1rem; color: var(--primary-color); margin-bottom: 15px; border-bottom: 2px solid var(--border-color); padding-bottom: 10px;">
                            {{ __('Temel Bilgiler') }}
                        </h3>
                        <div style="display: flex; flex-direction: column; gap: 12px;">
                            <div
                                style="display: flex; justify-content: space-between; align-items: center; padding: 8px; background: #fff; border: 1px solid #e5e7eb; border-radius: 6px;">
                                <span
                                    style="color: var(--text-muted); font-size: 0.85rem; font-weight: 500;">{{ __('Doküman Adı') }}</span>
                                <span class="font-bold text-right"
                                    style="font-size: 0.95rem;">{{ $document->title }}</span>
                            </div>
                            <div
                                style="display: flex; justify-content: space-between; align-items: center; padding: 8px; background: #fff; border: 1px solid #e5e7eb; border-radius: 6px;">
                                <span
                                    style="color: var(--text-muted); font-size: 0.85rem; font-weight: 500;">{{ __('Doküman Kodu') }}</span>
                                <span class="font-bold text-right"
                                    style="color: var(--accent-color); font-size: 0.95rem;">{{ $document->document_number }}</span>
                            </div>
                            <div
                                style="display: flex; justify-content: space-between; align-items: center; padding: 8px; background: #fff; border: 1px solid #e5e7eb; border-radius: 6px;">
                                <span
                                    style="color: var(--text-muted); font-size: 0.85rem; font-weight: 500;">{{ __('Doküman Tipi') }}</span>
                                <span
                                    class="badge badge-secondary">{{ __($document->documentType?->name ?? 'Belirtilmedi') }}</span>
                            </div>
                            <div
                                style="display: flex; justify-content: space-between; align-items: center; padding: 8px; background: #fff; border: 1px solid #e5e7eb; border-radius: 6px;">
                                <span
                                    style="color: var(--text-muted); font-size: 0.85rem; font-weight: 500;">{{ __('Standart Madde No') }}</span>
                                <span style="font-size: 0.95rem;">{{ $document->system_article_no ?? '-' }}</span>
                            </div>
                            <div
                                style="display: flex; justify-content: space-between; align-items: center; padding: 8px; background: #fff; border: 1px solid #e5e7eb; border-radius: 6px;">
                                <span
                                    style="color: var(--text-muted); font-size: 0.85rem; font-weight: 500;">{{ __('Etiketler') }}</span>
                                <div style="display: flex; gap: 5px; flex-wrap: wrap; justify-content: flex-end;">
                                    @forelse ($document->tags as $tag)
                                        <span class="badge badge-secondary"
                                            style="background: #eef2ff; color: #4f46e5; border: 1px solid #c7d2fe; font-size: 0.75rem; padding: 3px 8px; border-radius: 4px;">#{{ $tag->name }}</span>
                                    @empty
                                        <span
                                            style="font-size: 0.9rem; color: var(--text-muted); font-style: italic;">{{ __('Etiket atanmamış') }}</span>
                                    @endforelse
                                </div>
                            </div>
                        </div>
                    </div>

                    {{-- 2. ORGANİZASYON VE GİZLİLİK --}}
                    <div
                        style="border: 1px solid var(--border-color); border-radius: 8px; padding: 20px; background: #fafafa;">
                        <h3
                            style="font-size: 1rem; color: var(--primary-color); margin-bottom: 15px; border-bottom: 2px solid var(--border-color); padding-bottom: 10px;">
                            {{ __('Organizasyon ve Gizlilik') }}
                        </h3>
                        <div style="display: flex; flex-direction: column; gap: 12px;">
                            <div
                                style="display: flex; justify-content: space-between; align-items: center; padding: 8px; background: #fff; border: 1px solid #e5e7eb; border-radius: 6px;">
                                <span
                                    style="color: var(--text-muted); font-size: 0.85rem; font-weight: 500;">{{ __('Sahibi (Hazırlayan)') }}</span>
                                <span
                                    style="font-size: 0.95rem;">{{ $document->currentVersion?->createdBy?->name ?? __('Bilinmiyor') }}</span>
                            </div>
                            <div
                                style="display: flex; justify-content: space-between; align-items: center; padding: 8px; background: #fff; border: 1px solid #e5e7eb; border-radius: 6px;">
                                <span
                                    style="color: var(--text-muted); font-size: 0.85rem; font-weight: 500;">{{ __('İlgili Departman') }}</span>
                                <span
                                    style="font-size: 0.95rem;">{{ $document->relatedDepartment?->name ?? __('Genel (Tüm Şirket)') }}</span>
                            </div>
                            @if ($document->subjectUser)
                                <div
                                    style="display: flex; justify-content: space-between; align-items: center; padding: 8px; background: #f5f3ff; border: 1px solid #ddd6fe; border-radius: 6px;">
                                    <span
                                        style="color: #5b21b6; font-size: 0.85rem; font-weight: 600;">👤 {{ __('İlgili Personel (Özlük)') }}</span>
                                    <a href="{{ route('documents.index', ['subject_user_id' => $document->subjectUser->id]) }}"
                                        style="font-size: 0.9rem; font-weight: 700; color: #5b21b6; text-decoration: none;">
                                        {{ $document->subjectUser->display_label }} →
                                    </a>
                                </div>
                            @endif
                            <div
                                style="display: flex; justify-content: space-between; align-items: center; padding: 8px; background: #fff; border: 1px solid #e5e7eb; border-radius: 6px;">
                                <span
                                    style="color: var(--text-muted); font-size: 0.85rem; font-weight: 500;">{{ __('Gizlilik Seviyesi') }}</span>
                                <span
                                    class="badge badge-warning">{{ mb_strtoupper(__($document->privacy_level_text)) }}</span>
                            </div>
                            <div
                                style="display: flex; justify-content: space-between; align-items: center; padding: 8px; background: #fff; border: 1px solid #e5e7eb; border-radius: 6px;">
                                <span
                                    style="color: var(--text-muted); font-size: 0.85rem; font-weight: 500;">{{ __('Bulunduğu Dizin') }}</span>
                                <span
                                    style="font-size: 0.8rem; color: var(--text-muted); text-align: right;">{{ __($breadcrumb) }}</span>
                            </div>
                        </div>
                    </div>

                    {{-- 3. SAKLAMA VE İMHA POLİTİKASI + GEÇERLİLİK ÖZEL DURUMU (EKSİK OLAN KISIM EKLENDİ) --}}
                    <div
                        style="border: 1px solid var(--border-color); border-radius: 8px; padding: 20px; grid-column: span 2; background: #fafafa;">
                        <h3
                            style="font-size: 1rem; color: var(--danger-color); margin-bottom: 15px; border-bottom: 2px solid var(--border-color); padding-bottom: 10px;">
                            {{ __('Saklama, İmha Politikası ve Geçerlilik') }}
                        </h3>

                        <div style="display: grid; grid-template-columns: repeat(4, 1fr); gap: 15px;">
                            <div style="background: #fff; padding: 15px; border-radius: 6px; border: 1px solid #e5e7eb;">
                                <div style="font-size: 0.8rem; color: var(--text-muted); margin-bottom: 5px;">
                                    {{ __('Geçerlilik Bitiş') }}
                                </div>
                                <div style="font-size: 1.1rem; font-weight: bold; color: var(--text-color);">
                                    @if ($document->expire_at)
                                        {{ \Carbon\Carbon::parse($document->expire_at)->format('d.m.Y') }}
                                        <div style="margin-top: 6px;">
                                            <a href="{{ route('documents.calendar.ics', ['document' => $document->id, 'type' => 'expire']) }}"
                                                style="display: inline-flex; align-items: center; gap: 4px; font-size: 0.72rem; font-weight: 700; color: #1d4ed8; background: #eff6ff; border: 1px solid #bfdbfe; padding: 3px 8px; border-radius: 6px; text-decoration: none;"
                                                title="{{ __('Bu vade tarihini 7 gün ve 1 gün hatırlatmasıyla Outlook takviminize ekleyin') }}">
                                                <i data-lucide="calendar-plus" style="width: 13px; height: 13px;"></i> {{ __('Outlook\'a Ekle (.ics)') }}
                                            </a>
                                        </div>
                                    @else
                                        <span
                                            style="color: var(--success-color); display: inline-flex; align-items: center; gap: 4px;">
                                            <i data-lucide="infinity" style="width: 18px;"></i> {{ __('Süresiz') }}
                                        </span>
                                    @endif
                                </div>
                            </div>
                            <div style="background: #fff; padding: 15px; border-radius: 6px; border: 1px solid #e5e7eb;">
                                <div style="font-size: 0.8rem; color: var(--text-muted); margin-bottom: 5px;">
                                    {{ __('Periyodik Gözden Geçirme') }}
                                </div>
                                <div style="font-size: 1.1rem; font-weight: bold; color: var(--text-color);">
                                    @if ($document->review_at)
                                        @php
                                            $reviewDate = \Carbon\Carbon::parse($document->review_at);
                                            $isReviewOverdue = $reviewDate->isPast() && !$reviewDate->isToday();
                                        @endphp
                                        <span style="color: {{ $isReviewOverdue ? 'var(--danger-color)' : 'var(--primary-color)' }}; display: inline-flex; align-items: center; gap: 4px;">
                                            <i data-lucide="calendar-clock" style="width: 17px;"></i>
                                            {{ $reviewDate->format('d.m.Y') }}
                                        </span>
                                        <div style="margin-top: 6px;">
                                            <a href="{{ route('documents.calendar.ics', ['document' => $document->id, 'type' => 'review']) }}"
                                                style="display: inline-flex; align-items: center; gap: 4px; font-size: 0.72rem; font-weight: 700; color: #1d4ed8; background: #eff6ff; border: 1px solid #bfdbfe; padding: 3px 8px; border-radius: 6px; text-decoration: none;"
                                                title="{{ __('Bu gözden geçirme tarihini Outlook takviminize ekleyin') }}">
                                                <i data-lucide="calendar-plus" style="width: 13px; height: 13px;"></i> {{ __('Outlook\'a Ekle (.ics)') }}
                                            </a>
                                        </div>
                                    @else
                                        <span style="color: var(--text-muted); font-size: 0.9rem; font-weight: 500;">{{ __('Belirtilmedi') }}</span>
                                    @endif
                                </div>
                            </div>
                            <div style="background: #fff; padding: 15px; border-radius: 6px; border: 1px solid #e5e7eb;">
                                <div style="font-size: 0.8rem; color: var(--text-muted); margin-bottom: 5px;">
                                    {{ __('İlk Kayıt Tarihi') }}
                                </div>
                                <div style="font-size: 1.1rem; font-weight: bold; color: var(--text-color);">
                                    {{ $document->created_at->format('d.m.Y') }}
                                </div>
                            </div>
                        </div>

                        {{-- YENİ EKLENEN: GEÇERLİLİK ÖZEL DURUMU --}}
                        @if (!empty($document->validity_description))
                            <div
                                style="margin-top: 15px; background: #fff; padding: 15px; border-radius: 6px; border: 1px solid #e5e7eb; border-left: 4px solid var(--warning-color);">
                                <div
                                    style="display: flex; align-items: center; gap: 6px; font-size: 0.85rem; color: var(--text-muted); font-weight: 600; margin-bottom: 8px;">
                                    <i data-lucide="info" style="width: 16px; color: var(--warning-color);"></i>
                                    {{ __('Geçerlilik Özel Durum / Açıklama') }}
                                </div>
                                <div style="font-size: 0.95rem; color: var(--text-color); line-height: 1.5;">
                                    {!! nl2br(e($document->validity_description)) !!}
                                </div>
                            </div>
                        @endif
                    </div>

                    {{-- 4. DİNAMİK DOKÜMAN BİLGİLERİ (METADATA) --}}
                    @if (!empty($document->mapped_metadata))
                        <div
                            style="border: 1px solid var(--border-color); border-radius: 8px; padding: 20px; grid-column: span 2; background: #f8fafc;">
                            <h3
                                style="font-size: 1rem; color: var(--primary-color); margin-bottom: 15px; border-bottom: 2px solid var(--border-color); padding-bottom: 10px; display: flex; align-items: center; gap: 8px;">
                                <i data-lucide="file-json" style="width: 18px; color: var(--accent-color);"></i>
                                {{ __('Dinamik Doküman Bilgileri') }}
                            </h3>

                            <div
                                style="display: grid; grid-template-columns: repeat(auto-fill, minmax(250px, 1fr)); gap: 15px;">
                                @foreach ($document->mapped_metadata as $meta)
                                    <div
                                        style="background: #fff; padding: 12px 15px; border-radius: 6px; border: 1px solid #e2e8f0; display: flex; flex-direction: column; justify-content: center;">
                                        <span
                                            style="font-size: 0.75rem; font-weight: 600; color: var(--text-muted); margin-bottom: 4px; text-transform: uppercase; letter-spacing: 0.5px;">
                                            {{ $meta['label'] }}
                                        </span>
                                        <span
                                            style="font-size: 1rem; font-weight: 500; color: var(--text-color); word-break: break-word;">
                                            {{ $meta['value'] }}
                                        </span>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @endif

                    {{-- 5. FİZİKSEL ARŞİV VE ZİMMET DURUMU (KOPYASI TEMİZLENDİ, TEK BİR TANE KALDI) --}}
                    @if (in_array($document->documentType?->name, ['Sözleşme', 'Vekaletname', 'İpotek/Rehin']) || !empty($document->delivered_to_user_id) || !empty($document->physical_location))
                        <div
                            style="border: 1px solid var(--border-color); border-radius: 8px; padding: 20px; grid-column: span 2; background: #f8fafc;">
                            <h3
                                style="font-size: 1rem; color: var(--primary-color); margin-bottom: 15px; border-bottom: 2px solid var(--border-color); padding-bottom: 10px; display: flex; align-items: center; gap: 8px;">
                                <i data-lucide="archive" style="width: 18px;"></i>
                                {{ __('Fiziksel Arşiv ve Zimmet Durumu') }}
                            </h3>
                            <div style="display: flex; justify-content: space-between; align-items: center;">
                                <div>
                                    <p style="margin-bottom: 8px; font-size: 0.95rem;">
                                        <strong>{{ __('Zimmetli Personel:') }}</strong>
                                        {{ $document->deliveredToUser?->name ?? __('Henüz Zimmetlenmedi') }}
                                    </p>
                                    <p style="margin-bottom: 8px; font-size: 0.95rem;">
                                        <strong>{{ __('Arşiv Konumu (Dolap/Raf):') }}</strong>
                                        {{ $document->physical_location ?? __('Belirtilmedi') }}
                                    </p>
                                    <p
                                        style="margin-bottom: 0; font-size: 0.95rem; display: flex; align-items: center; gap: 8px;">
                                        <strong>{{ __('Teslimat Durumu:') }}</strong>
                                        @if ($document->physical_receipt_status === 'pending')
                                            <span class="badge badge-warning">⏳ {{ __('Teslim Alma Bekleniyor') }}</span>
                                        @elseif($document->physical_receipt_status === 'received')
                                            <span class="badge badge-success">✅
                                                {{ __('Teslim Alındı ve Arşivlendi') }}</span>
                                        @else
                                            <span class="badge badge-secondary">{{ __('Fiziksel İşlem Yok') }}</span>
                                        @endif
                                    </p>
                                </div>
                            </div>
                        </div>
                    @endif
                </div>
            </div>

            <div id="tab-versions" class="tab-pane" style="display: none; opacity: 0; transition: opacity 0.3s;">
                <div class="tab-header" style="margin-bottom: 20px;">
                    <h2 style="font-size: 1.25rem; display: flex; align-items: center; flex-wrap: wrap; gap: 6px;">
                        {{ __('Revizyon ve Değişiklik Geçmişi') }}
                        @include('partials.iso10013-tip', ['tip' => 'change_control'])
                    </h2>
                </div>

                <div style="display: flex; flex-direction: column; gap: 15px;">
                    @foreach ($document->versions->sortByDesc('id') as $version)
                        @php
                            $isPendingRevision = !empty($pendingVersion) && $version->id === $pendingVersion->id && !$version->is_current;
                        @endphp
                        @if ($isPendingRevision && empty($canViewPendingVersion))
                            @continue
                        @endif
                        <div
                            style="border: 1px solid {{ $version->is_current ? 'var(--success-color)' : ($isPendingRevision ? '#f59e0b' : 'var(--border-color)') }}; border-left-width: 4px; border-radius: 8px; padding: 15px; background: {{ $version->is_current ? '#f0fdf4' : ($isPendingRevision ? '#fffbeb' : '#fff') }};">
                            <div
                                style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px;">
                                <div style="display: flex; align-items: center; gap: 10px;">
                                    <span
                                        style="font-weight: 800; font-size: 1.1rem; color: var(--text-color);">v{{ $version->version_number }}</span>
                                    @if ($version->is_current)
                                        <span class="badge badge-success"
                                            style="font-size: 0.7rem;">{{ __('Aktif Sürüm') }}</span>
                                    @elseif ($isPendingRevision)
                                        <span class="badge badge-warning"
                                            style="font-size: 0.7rem;">⏳ {{ __('Onay Bekleyen Sürüm') }}</span>
                                    @endif
                                </div>
                                <div
                                    style="color: var(--text-muted); font-size: 0.85rem; display: flex; align-items: center; gap: 10px;">
                                    <span style="display: flex; align-items: center; gap: 4px;"><i data-lucide="user"
                                            style="width: 14px;"></i>
                                        {{ $version->createdBy?->name ?? __('Bilinmiyor') }}</span>
                                    <span>|</span>
                                    <span style="display: flex; align-items: center; gap: 4px;"><i data-lucide="clock"
                                            style="width: 14px;"></i>
                                        {{ $version->created_at->format('d.m.Y H:i') }}</span>
                                </div>
                            </div>
                            <div
                                style="margin-bottom: 15px; display: inline-flex; align-items: center; gap: 8px; background: #f8fafc; padding: 6px 12px; border: 1px solid #e2e8f0; border-radius: 6px; font-size: 0.85rem;">
                                <i data-lucide="paperclip" style="width: 14px; color: var(--primary-color);"></i>
                                <span style="color: var(--text-muted); font-weight: 600;">{{ __('Dosya:') }}</span>
                                <span
                                    style="color: var(--text-color); font-style: {{ $version->original_file_name ? 'normal' : 'italic' }};">
                                    {{ $version->original_file_name ?? __('Sistemde kayıtlı isim bulunamadı.') }}
                                </span>
                            </div>
                            @if ($version->revision_reason)
                                <div
                                    style="background: var(--surface-color); border: 1px dashed var(--border-color); padding: 12px; border-radius: 6px; font-size: 0.9rem; color: var(--text-color);">
                                    <strong
                                        style="color: var(--warning-color); display: flex; align-items: center; gap: 5px; margin-bottom: 5px;"><i
                                            data-lucide="file-edit"
                                            style="width: 14px;"></i>{{ __('Revizyon Notu:') }}</strong>
                                    <p style="margin: 0;">{{ $version->revision_reason }}</p>
                                </div>
                            @else
                                <div style="font-size: 0.9rem; color: var(--text-muted); font-style: italic;">
                                    {{ __('Revizyon notu girilmemiş.') }}
                                </div>
                            @endif

                            <div
                                style="text-align: right; margin-top: 15px; display: flex; gap: 10px; justify-content: flex-end;">
                                <button type="button" class="btn btn-sm btn-outline-info btn-preview-version"
                                    style="font-size: 0.8rem;" title="{{ __('Bu Sürümü Önizle') }}"
                                    data-url="{{ route('documents.download', $document->id) }}?v={{ $version->id }}&t={{ time() }}"
                                    data-mime="{{ $version->mime_type ?? '' }}"
                                    data-version="{{ $version->version_number }}">
                                    <i data-lucide="eye" style="width: 14px;"></i> {{ __('Bu Sürümü Önizle') }}
                                </button>
                                
                                @php
                                    $visibleCompareVersions = $document->versions
                                        ->filter(function ($v) use ($pendingVersion, $canViewPendingVersion) {
                                            $vIsPending = !empty($pendingVersion) && $v->id === $pendingVersion->id && !$v->is_current;
                                            return !($vIsPending && empty($canViewPendingVersion));
                                        })
                                        ->sort(fn($a, $b) => version_compare((string) $b->version_number, (string) $a->version_number) ?: ($b->id <=> $a->id));
                                @endphp
                                @if($visibleCompareVersions->count() > 1)
                                <div style="display: inline-flex; align-items: center; gap: 5px;">
                                    <select id="compareTarget_{{ $version->id }}" style="font-size: 0.8rem; padding: 4px 8px; height: 31px; border-radius: 4px; border: 1px solid var(--border-color); width: auto; background-color: #fff; color: var(--text-color);">
                                        @foreach($visibleCompareVersions as $v)
                                            @if($v->id !== $version->id)
                                                <option value="{{ $v->id }}" {{ $v->is_current ? 'selected' : '' }}>v{{ $v->version_number }} {{ $v->is_current ? '(Güncel)' : '' }}</option>
                                            @endif
                                        @endforeach
                                    </select>
                                    <button type="button" class="btn btn-sm btn-outline-secondary" style="font-size: 0.8rem;"
                                        onclick="openDiffModal({{ $document->id }}, {{ $version->id }}, document.getElementById('compareTarget_{{ $version->id }}').value)">
                                        <i data-lucide="git-compare" style="width: 14px;"></i> {{ __('Karşılaştır') }}
                                    </button>
                                </div>
                                @endif
                                
                                <a href="{{ route('documents.download', $document->id) }}?v={{ $version->id }}"
                                    class="btn btn-sm btn-outline-primary" style="font-size: 0.8rem;">
                                    <i data-lucide="download" style="width: 14px;"></i> {{ __('Bu Sürümü Yazdır') }}
                                </a>

                                {{-- ISO 9001 ROLLBACK (ÖNCEKİ SÜRÜME GERİ DÖN) --}}
                                @if (!$version->is_current && !$isPendingRevision && !$document->is_locked && !in_array($document->status, ['pending_approval', 'pending', 'archived']))
                                    @can('rollbackVersion', [$document, $version])
                                        <button type="button" class="btn btn-sm btn-outline-success" style="font-size: 0.8rem; font-weight: 600;"
                                            onclick="openRollbackVersionModal('{{ route('documents.versions.rollback', [$document->id, $version->id]) }}', 'v{{ $version->version_number }}')">
                                            <i data-lucide="rotate-ccw" style="width: 14px;"></i> {{ __('Bu Sürüme Geri Dön') }}
                                        </button>
                                    @endcan
                                @endif

                                {{-- GÜVENLİK KALKANI: GÜNCELLEME YETKİSİ --}}
                                @can('updateVersion', [$document, $version])
                                    <button type="button" class="btn btn-sm btn-outline-warning" style="font-size: 0.8rem;"
                                        data-action="{{ route('documents.versions.update', [$document->id, $version->id]) }}"
                                        data-version-number="{{ $version->version_number }}"
                                        data-reason="{{ $version->revision_reason }}"
                                        data-filename="{{ $version->original_file_name ?? '' }}"
                                        onclick="openEditVersionModalFromBtn(this)">
                                        <i data-lucide="edit" style="width: 14px;"></i> {{ __('Düzenle') }}
                                    </button>
                                @endcan

                                {{-- GÜVENLİK KALKANI: SİLME YETKİSİ --}}
                                @can('deleteVersion', [$document, $version])
                                    <form action="{{ route('documents.versions.destroy', [$document->id, $version->id]) }}"
                                        method="POST"
                                        onsubmit="return confirm('{{ __('DİKKAT: Bu versiyonu silmek istediğinize emin misiniz?\nEğer aktif versiyonu siliyorsanız, sistem bir önceki versiyonu otomatik olarak aktif hale getirecektir.') }}');"
                                        style="margin: 0;">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-outline-danger"
                                            style="font-size: 0.8rem;">
                                            <i data-lucide="trash-2" style="width: 14px;"></i> {{ __('Sil') }}
                                        </button>
                                    </form>
                                @endcan
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>

            <div id="tab-approvals" class="tab-pane" style="display: none; opacity: 0; transition: opacity 0.3s;">
                <div
                    style="margin-bottom: 35px; padding: 20px; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 12px;">
                    <h4
                        style="font-size: 0.9rem; color: var(--primary-color); margin: 0 0 15px 0; display: flex; align-items: center; flex-wrap: wrap; gap: 8px;">
                        <i data-lucide="map" style="width: 18px;"></i> {{ __('Planlanan Onay Akış Şeması') }}
                        @include('partials.iso10013-tip', ['tip' => 'approval_workflow'])
                    </h4>

                    <div style="display: flex; align-items: center; gap: 15px; flex-wrap: wrap;">
                        @php
                            $steps = $document->approvals->groupBy('step_order')->sortKeys();
                        @endphp

                        @foreach ($steps as $stepOrder => $approvers)
                            <div style="display: flex; align-items: center; gap: 10px;">
                                <div
                                    style="background: #fff; border: 1px solid var(--border-color); padding: 10px 15px; border-radius: 8px; box-shadow: 0 2px 4px rgba(0,0,0,0.02); min-width: 140px;">
                                    <div
                                        style="font-size: 0.65rem; color: var(--text-muted); font-weight: 700; margin-bottom: 4px;">
                                        {{ __('ADIM') }} {{ $stepOrder }}</div>
                                    @foreach ($approvers as $app)
                                        <div
                                            style="font-size: 0.85rem; font-weight: 600; color: var(--text-color); display: flex; align-items: center; justify-content: space-between; gap: 6px; margin-bottom: 3px;">
                                            <span style="display: inline-flex; align-items: center; gap: 4px;">
                                                <i data-lucide="user" style="width: 12px; opacity: 0.6;"></i>
                                                {{ $app->user?->name }}
                                            </span>
                                            <span style="font-size: 0.65rem; padding: 1px 6px; border-radius: 4px; background: {{ $app->role_type === 'reviewer' ? '#e0f2fe' : '#ede9fe' }}; color: {{ $app->role_type === 'reviewer' ? '#0369a1' : '#6d28d9' }};">
                                                {{ $app->role_type_text }}
                                            </span>
                                        </div>
                                    @endforeach
                                </div>

                                @if (!$loop->last)
                                    <i data-lucide="chevrons-right" style="color: #cbd5e1; width: 20px;"></i>
                                @else
                                    @if ($document->status === 'rejected')
                                        {{-- 1. DURUM: REDDEDİLDİYSE --}}
                                        <i data-lucide="x-circle" style="color: var(--danger-color); width: 20px;"></i>
                                        <span
                                            style="font-size: 0.7rem; font-weight: 800; color: var(--danger-color);">{{ __('İPTAL / REDDEDİLDİ') }}</span>
                                    @elseif(in_array($document->status, ['approved', 'published']))
                                        {{-- 2. DURUM: BAŞARIYLA TAMAMLANDIYSA --}}
                                        <i data-lucide="check-circle"
                                            style="color: var(--success-color); width: 20px;"></i>
                                        <span
                                            style="font-size: 0.7rem; font-weight: 800; color: var(--success-color);">{{ __('YAYINLANDI') }}</span>
                                    @else
                                        {{-- 3. DURUM: HALA ONAY SÜRECİNDEYSE VEYA BEKLİYORSA --}}
                                        <i data-lucide="target" style="color: var(--primary-color); width: 20px;"></i>
                                        <span
                                            style="font-size: 0.7rem; font-weight: 800; color: var(--primary-color);">{{ __('HEDEF: YAYIN') }}</span>
                                    @endif
                                @endif
                            </div>
                        @endforeach
                    </div>
                    <p style="font-size: 0.75rem; color: var(--text-muted); margin-top: 15px; font-style: italic;">
                        *
                        {{ __('Aynı adım kutusundaki kullanıcılar belgeyi eş zamanlı (paralel) olarak görürler. Bir sonraki adıma geçmek için adımdaki herkesin onay vermesi gerekir.') }}
                    </p>
                </div>

                <div style="height: 1px; background: #e2e8f0; margin-bottom: 30px; position: relative;">
                    <span
                        style="position: absolute; left: 50%; top: 50%; transform: translate(-50%, -50%); background: #fff; padding: 0 15px; font-size: 0.75rem; color: var(--text-muted); font-weight: 600; text-transform: uppercase; letter-spacing: 1px;">
                        {{ __('Canlı Süreç Takibi') }}
                    </span>
                </div>

                <div class="workflow-timeline" style="position: relative; padding-left: 30px;">
                    <div
                        style="position: absolute; left: 11px; top: 10px; bottom: 10px; width: 2px; background: #e2e8f0; z-index: 1;">
                    </div>

                    @foreach ($steps as $step => $approvers)
                        <div class="timeline-step" style="position: relative; margin-bottom: 30px;">
                            <div
                                style="position: absolute; left: -30px; top: 0; width: 24px; height: 24px; border-radius: 50%; background: #fff; border: 2px solid var(--primary-color); display: flex; align-items: center; justify-content: center; font-size: 0.75rem; font-weight: bold; color: var(--primary-color); z-index: 2;">
                                {{ $step }}
                            </div>

                            <h4
                                style="font-size: 0.95rem; color: var(--text-muted); margin: 0 0 10px 10px; font-weight: 600; letter-spacing: 0.5px;">
                                {{ __('ADIM') }} {{ $step }} {{ __('DETAYLARI') }}</h4>

                            <div style="display: flex; flex-direction: column; gap: 10px; padding-left: 10px;">
                                @foreach ($approvers as $approval)
                                    @php
                                        $isApproved = $approval->status === 'approved';
                                        $isRejected = $approval->status === 'rejected';
                                        $borderColor = $isApproved
                                            ? 'var(--success-color)'
                                            : ($isRejected
                                                ? 'var(--danger-color)'
                                                : 'var(--warning-color)');
                                        $bgColor = $isApproved ? '#f0fdf4' : ($isRejected ? '#fef2f2' : '#fffbeb');
                                        $iconColor = $isApproved ? '#16a34a' : ($isRejected ? '#dc2626' : '#d97706');
                                        $iconName = $isApproved ? 'check-circle' : ($isRejected ? 'x-circle' : 'clock');
                                    @endphp

                                    <div class="approval-card"
                                        style="background: #fff; border: 1px solid #e2e8f0; border-left: 4px solid {{ $borderColor }}; border-radius: 8px; padding: 15px; display: flex; flex-direction: column; gap: 10px;">
                                        <div style="display: flex; justify-content: space-between; align-items: center;">
                                            <div style="display: flex; align-items: center; gap: 10px;">
                                                <div
                                                    style="background: {{ $bgColor }}; color: {{ $iconColor }}; padding: 8px; border-radius: 8px;">
                                                    <i data-lucide="{{ $iconName }}"
                                                        style="width: 18px; height: 18px;"></i>
                                                </div>
                                                <div>
                                                    <div
                                                        style="font-weight: 600; color: var(--text-color); font-size: 0.95rem; display: flex; align-items: center; gap: 8px;">
                                                        <span>{{ $approval->user?->name }}</span>
                                                        <span style="font-size: 0.7rem; padding: 2px 7px; border-radius: 999px; background: {{ $approval->role_type === 'reviewer' ? '#e0f2fe' : '#ede9fe' }}; color: {{ $approval->role_type === 'reviewer' ? '#0369a1' : '#6d28d9' }}; font-weight: 700;">
                                                            {{ $approval->role_type_text }}
                                                        </span>
                                                    </div>
                                                    <div style="font-size: 0.75rem; color: var(--text-muted);">
                                                        {{ $approval->user?->roles->pluck('name')->first() }}</div>
                                                </div>
                                            </div>
                                            <div style="text-align: right;">
                                                @if ($isApproved)
                                                    <span class="badge badge-success">{{ __('Onayladı') }}</span>
                                                @elseif($isRejected)
                                                    <span class="badge badge-danger">{{ __('Reddetti') }}</span>
                                                @else
                                                    <span class="badge badge-warning">{{ __('Bekliyor') }}</span>
                                                @endif

                                                @if ($approval->action_date)
                                                    <div
                                                        style="font-size: 0.7rem; color: var(--text-muted); margin-top: 4px;">
                                                        {{ \Carbon\Carbon::parse($approval->action_date)->format('d.m.Y H:i') }}
                                                    </div>
                                                @endif
                                            </div>
                                        </div>

                                        @if ($approval->comment)
                                            <div
                                                style="margin-top: 5px; padding: 10px 15px; background: #f8fafc; border-radius: 6px; border: 1px solid #e2e8f0; font-size: 0.85rem; color: var(--text-color); display: flex; gap: 10px; align-items: flex-start;">
                                                <i data-lucide="message-square"
                                                    style="width: 16px; color: var(--text-muted); margin-top: 2px; flex-shrink: 0;"></i>
                                                <div style="font-style: italic; line-height: 1.4;">{!! nl2br(e($approval->comment)) !!}
                                                </div>
                                            </div>
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
            <div id="tab-physical" class="tab-pane" style="display: none; opacity: 0; transition: opacity 0.3s;">
                <div class="tab-header flex-between" style="margin-bottom: 20px;">
                    <h2 style="font-size: 1.25rem; display: flex; align-items: center; flex-wrap: wrap; gap: 8px;">
                        <i data-lucide="archive" class="text-warning" style="width: 24px;"></i>
                        {{ __('Fiziksel Evrak Geçmişi ve Zimmet') }}
                        @include('partials.iso10013-tip', ['tip' => 'physical_custody'])
                    </h2>
                    {{-- Evrak ya bana zimmetliyse YA DA henüz kimseye zimmetlenmemişse ve evrakın sahibi bensem butonu göster --}}
                    @if (
                        $document->physical_receipt_status !== 'pending' &&
                            ($document->delivered_to_user_id == auth()->id() || (is_null($document->delivered_to_user_id) && $isOwner)))
                        <button id="btnInitiatePhysical" class="btn btn-sm btn-primary"
                            style="box-shadow: 0 4px 6px -1px rgba(37, 99, 235, 0.2);">
                            <i data-lucide="send" style="width: 16px;"></i> {{ __('Evrakı Başkasına Devret') }}
                        </button>
                    @endif
                </div>

                <div
                    style="background: #fff; padding: 30px; border-radius: 12px; border: 1px solid var(--border-color); box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.02);">

                    {{-- Üst Bilgi (Özet) --}}
                    <div
                        style="display: flex; align-items: center; gap: 15px; margin-bottom: 30px; padding-bottom: 20px; border-bottom: 1px dashed var(--border-color);">
                        <div
                            style="background: #f8fafc; padding: 15px; border-radius: 8px; flex: 1; border-left: 4px solid var(--primary-color);">
                            <span
                                style="display: block; font-size: 0.8rem; color: var(--text-muted); font-weight: 600; text-transform: uppercase; margin-bottom: 4px;">
                                {{ __('Şu Anki Konum / Zimmet') }}
                            </span>
                            <strong style="font-size: 1.1rem; color: var(--text-color);">
                                @if ($document->physical_receipt_status === 'received')
                                    <i data-lucide="user-check"
                                        style="width: 18px; vertical-align: middle; color: var(--success-color);"></i>
                                    {{ $document->deliveredToUser?->name ?? __('Bilinmiyor') }}
                                    @if ($document->physical_location)
                                        <span
                                            style="font-weight: normal; color: var(--text-muted); font-size: 0.9rem;">({{ $document->physical_location }})</span>
                                    @endif
                                @elseif($document->physical_receipt_status === 'pending')
                                    <i data-lucide="hourglass"
                                        style="width: 18px; vertical-align: middle; color: var(--warning-color);"></i>
                                    {{ $document->deliveredToUser?->name ?? __('Bilinmiyor') }}
                                    ({{ __('Onay Bekliyor') }})
                                @else
                                    <i data-lucide="folder-minus"
                                        style="width: 18px; vertical-align: middle; color: var(--text-muted);"></i>
                                    {{ __('Zimmet Başlatılmadı (Belge Sahibi:') }}
                                    {{ $document->currentVersion?->createdBy?->name ?? __('Bilinmiyor') }})
                                @endif
                            </strong>
                        </div>
                    </div>

                    <div class="timeline" style="margin-left: 15px;">
                        @forelse($document->physicalMovements as $movement)
                            @php
                                // Statüye göre UI ayarları
                                $statusColors = [
                                    'pending' => [
                                        'bg' => '#fffbeb',
                                        'border' => '#fcd34d',
                                        'text' => '#d97706',
                                        'icon' => 'hourglass',
                                        'label' => 'Teslimat Bekleniyor',
                                    ],
                                    'accepted' => [
                                        'bg' => '#f0fdf4',
                                        'border' => '#bbf7d0',
                                        'text' => '#16a34a',
                                        'icon' => 'check-circle-2',
                                        'label' => 'Teslim Alındı',
                                    ],
                                    'rejected' => [
                                        'bg' => '#fef2f2',
                                        'border' => '#fecaca',
                                        'text' => '#dc2626',
                                        'icon' => 'x-circle',
                                        'label' => 'Reddedildi / İade',
                                    ],
                                ];
                                $ui = $statusColors[$movement->status];
                            @endphp

                            <div class="timeline-item" style="margin-bottom: 30px;">
                                {{-- Sol taraftaki yuvarlak nokta --}}
                                <div class="timeline-marker"
                                    style="background-color: {{ $ui['text'] }}; border-color: #fff;"></div>

                                <div class="timeline-content"
                                    style="background: #fff; border: 1px solid var(--border-color); border-radius: 10px; overflow: hidden; box-shadow: 0 2px 4px rgba(0,0,0,0.02); transition: transform 0.2s, box-shadow 0.2s;"
                                    onmouseover="this.style.transform='translateY(-2px)'; this.style.boxShadow='0 10px 15px -3px rgba(0,0,0,0.05)';"
                                    onmouseout="this.style.transform='none'; this.style.boxShadow='0 2px 4px rgba(0,0,0,0.02)';">

                                    {{-- Kutu Başlığı (Kimden Kime) --}}
                                    <div
                                        style="background: #f8fafc; padding: 12px 20px; border-bottom: 1px solid var(--border-color); display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
                                        <div style="display: flex; align-items: center; gap: 12px; font-size: 0.95rem;">
                                            <span
                                                style="display: flex; align-items: center; gap: 6px; font-weight: 600; color: var(--text-color);">
                                                <div
                                                    style="width: 24px; height: 24px; border-radius: 50%; background: #e2e8f0; display: flex; align-items: center; justify-content: center; font-size: 0.7rem;">
                                                    {{ substr($movement->sender->name, 0, 1) }}</div>
                                                {{ $movement->sender->name }}
                                            </span>

                                            <i data-lucide="arrow-right"
                                                style="width: 16px; color: var(--text-muted);"></i>

                                            <span
                                                style="display: flex; align-items: center; gap: 6px; font-weight: 600; color: var(--text-color);">
                                                <div
                                                    style="width: 24px; height: 24px; border-radius: 50%; background: #e2e8f0; display: flex; align-items: center; justify-content: center; font-size: 0.7rem;">
                                                    {{ substr($movement->receiver->name, 0, 1) }}</div>
                                                {{ $movement->receiver->name }}
                                            </span>
                                        </div>
                                        <div style="display: flex; align-items: center; gap: 15px;">
                                            <span
                                                style="display: inline-flex; align-items: center; gap: 4px; background: {{ $ui['bg'] }}; color: {{ $ui['text'] }}; border: 1px solid {{ $ui['border'] }}; padding: 4px 10px; border-radius: 20px; font-size: 0.75rem; font-weight: 600;">
                                                <i data-lucide="{{ $ui['icon'] }}" style="width: 14px;"></i>
                                                {{ __($ui['label']) }}
                                            </span>
                                            <span
                                                style="color: var(--text-muted); font-size: 0.8rem; display: flex; align-items: center; gap: 4px;">
                                                <i data-lucide="calendar" style="width: 14px;"></i>
                                                {{ $movement->action_at->format('d M Y - H:i') }}
                                            </span>
                                        </div>
                                    </div>

                                    {{-- Kutu İçeriği (Notlar ve Lokasyon) --}}
                                    <div style="padding: 20px;">
                                        <div style="display: flex; gap: 15px;">
                                            <i data-lucide="message-square"
                                                style="width: 20px; color: var(--text-muted); flex-shrink: 0; margin-top: 2px;"></i>
                                            <div style="flex: 1;">
                                                @php
                                                    // Yorum içindeki "[Kabul Notu]:" ve "[Ret Nedeni]:" gibi sistem etiketlerini görsel olarak zenginleştirelim ve çevirelim
                                                    $formattedComment = e($movement->comment);
                                                    $formattedComment = str_replace(
                                                        '[Kabul Notu]:',
                                                        '<br><br><strong style="color: #16a34a;"><i data-lucide="check" style="width:14px; vertical-align:middle;"></i> ' .
                                                            __('Kabul Notu:') .
                                                            '</strong> ',
                                                        $formattedComment,
                                                    );
                                                    $formattedComment = str_replace(
                                                        '[Ret Nedeni]:',
                                                        '<br><br><strong style="color: #dc2626;"><i data-lucide="alert-triangle" style="width:14px; vertical-align:middle;"></i> ' .
                                                            __('Ret Nedeni:') .
                                                            '</strong> ',
                                                        $formattedComment,
                                                    );
                                                @endphp
                                                <p
                                                    style="margin: 0; color: var(--text-color); line-height: 1.6; font-size: 0.95rem;">
                                                    {!! nl2br($formattedComment) !!}
                                                </p>
                                            </div>
                                        </div>

                                        @if ($movement->location_details)
                                            <div
                                                style="margin-top: 15px; padding-top: 15px; border-top: 1px solid #f1f5f9; display: flex; align-items: center; gap: 8px; color: var(--text-muted); font-size: 0.85rem;">
                                                <i data-lucide="map-pin"
                                                    style="width: 16px; color: var(--primary-color);"></i>
                                                <strong
                                                    style="color: var(--text-color);">{{ __('Belirtilen Lokasyon:') }}</strong>
                                                {{ $movement->location_details }}
                                            </div>
                                        @endif

                                        {{-- Aksiyon Butonları (Sadece Bekleyen ve Alıcı İçin) --}}
                                        @if ($movement->status === 'pending' && $movement->receiver_id == auth()->id())
                                            <div
                                                style="margin-top: 20px; padding-top: 15px; border-top: 1px dashed #cbd5e1; display: flex; gap: 10px;">
                                                <button class="btn btn-success btn-physical-action" data-action="accept"
                                                    data-id="{{ $movement->id }}"
                                                    style="display: flex; align-items: center; gap: 6px; box-shadow: 0 4px 6px -1px rgba(22, 163, 74, 0.2);">
                                                    <i data-lucide="check-square" style="width: 18px;"></i>
                                                    {{ __('Evrakı Teslim Al') }}
                                                </button>
                                                <button class="btn btn-outline-danger btn-physical-action"
                                                    data-action="reject" data-id="{{ $movement->id }}"
                                                    style="display: flex; align-items: center; gap: 6px; background: #fff;">
                                                    <i data-lucide="x-circle" style="width: 18px;"></i>
                                                    {{ __('Teslimatı Reddet') }}
                                                </button>
                                            </div>
                                        @endif
                                    </div>
                                </div>
                            </div>
                        @empty
                            <div
                                style="text-align: center; padding: 40px; background: #f8fafc; border-radius: 12px; border: 2px dashed #cbd5e1;">
                                <div
                                    style="width: 64px; height: 64px; background: #e2e8f0; border-radius: 50%; display: flex; align-items: center; justify-content: center; margin: 0 auto 15px;">
                                    <i data-lucide="folder-clock" style="width: 32px; height: 32px; color: #94a3b8;"></i>
                                </div>
                                <h4 style="margin: 0 0 5px 0; color: var(--text-color);">{{ __('Fiziksel Hareket Yok') }}
                                </h4>
                                <p style="margin: 0; color: var(--text-muted); font-size: 0.9rem;">
                                    {{ __('Bu evrak henüz sistem üzerinden kimseye zimmetlenmemiş.') }}</p>
                            </div>
                        @endforelse
                    </div>
                </div>
            </div>

            @if (auth()->user()->hasAnyRole(['Super Admin', 'Admin']) || $isOwner)
                <div id="tab-permissions" class="tab-pane" style="display: none; opacity: 0; transition: opacity 0.3s;">
                    <h2 style="font-size: 1.25rem; margin-bottom: 20px; display: flex; align-items: center; flex-wrap: wrap; gap: 6px;">
                        {{ __('Erişim ve Yetki Matrisi') }}
                        @include('partials.iso10013-tip', ['tip' => 'privacy_access'])
                    </h2>

                    {{-- 1. BÖLÜM: SİSTEM KURALLARI (Genel Kurallar) --}}
                    <div
                        style="border: 1px solid var(--border-color); border-radius: 8px; padding: 20px; margin-bottom: 30px; background: #fafafa;">
                        <h3
                            style="font-size: 1rem; margin-bottom: 15px; border-bottom: 2px solid var(--border-color); padding-bottom: 10px;">
                            <i data-lucide="settings"
                                style="width: 18px; vertical-align: middle; color: var(--text-muted); margin-right: 5px;"></i>
                            {{ __('Otomatik Sistem İzinleri (Genel Kurallar)') }}
                        </h3>
                        <div class="alert alert-info" style="font-size: 0.9rem; margin-bottom: 15px;">
                            <strong>{{ __('Mevcut Gizlilik Seviyesi:') }}</strong>
                            {{ mb_strtoupper(__($document->privacy_level_text)) }}<br>
                            {{ __('Sistem kuralları gereği bu belgeyi varsayılan olarak aşağıdaki gruplar görebilir:') }}
                        </div>
                        <ul
                            style="list-style: none; padding: 0; margin: 0; display: flex; flex-direction: column; gap: 8px;">
                            <li
                                style="display: flex; align-items: center; gap: 10px; padding: 8px 12px; background: #fff; border: 1px solid #e2e8f0; border-radius: 6px;">
                                <i data-lucide="crown" style="width: 16px; color: var(--warning-color);"></i>
                                {{ __('Sistem Yöneticileri (Super Admin, Admin)') }}
                            </li>
                            <li
                                style="display: flex; align-items: center; gap: 10px; padding: 8px 12px; background: #fff; border: 1px solid #e2e8f0; border-radius: 6px;">
                                <i data-lucide="user-check" style="width: 16px; color: var(--accent-color);"></i>
                                {{ __('Doküman Sahibi') }} ({{ $document->currentVersion?->createdBy?->name ?? '-' }})
                            </li>
                            @if ($document->privacy_level !== 'strictly_confidential')
                                <li
                                    style="display: flex; align-items: center; gap: 10px; padding: 8px 12px; background: #fff; border: 1px solid #e2e8f0; border-radius: 6px;">
                                    <i data-lucide="git-merge" style="width: 16px; color: var(--success-color);"></i>
                                    {{ __('Onay Akışındaki Kullanıcılar') }}
                                </li>
                                <li
                                    style="display: flex; align-items: center; gap: 10px; padding: 8px 12px; background: #fff; border: 1px solid #e2e8f0; border-radius: 6px;">
                                    <i data-lucide="folder-check" style="width: 16px; color: var(--text-muted);"></i>
                                    {{ __('Klasör Yetkisi Olanlar') }} <span
                                        style="font-size: 0.8rem; color: var(--text-muted); font-style: italic;">({{ __('Gizlilik seviyesi engel olmadığı sürece') }})</span>
                                </li>
                            @endif
                        </ul>
                    </div>

                    {{-- YENİ 2. BÖLÜM: KLASÖR YETKİLERİ --}}
                    @if ($document->folder)
                        <div
                            style="border: 1px solid var(--border-color); border-radius: 8px; padding: 20px; margin-bottom: 30px; background: #f8fafc;">
                            <h3
                                style="font-size: 1rem; margin-bottom: 15px; border-bottom: 2px solid #e2e8f0; padding-bottom: 10px; color: var(--primary-color); display: flex; align-items: center; gap: 8px;">
                                <i data-lucide="folder-open" style="width: 18px;"></i>
                                {{ __('Klasörün Erişim Yetkileri') }} ({{ $document->folder->name }})
                            </h3>

                            <div class="alert alert-warning"
                                style="font-size: 0.85rem; margin-bottom: 15px; padding: 10px; background: #fffbeb; border-left: 4px solid #f59e0b; color: #92400e;">
                                <i data-lucide="info" style="width: 16px; vertical-align: middle;"></i>
                                <strong>{{ __('Bilgilendirme:') }}</strong>
                                {{ __('Aşağıdaki kişi ve departmanlar bu klasöre giriş yapabilirler. Ancak bir klasöre giriş izni olmak, içindeki yüksek gizlilikli belgeleri okuyabilmek anlamına gelmez. Eğer kişi klasöre giriyor ama bu belgeyi göremiyorsa, alttaki "Belgeye Özel İstisnalar" alanından kişiye özel okuma yetkisi vermelisiniz.') }}
                            </div>

                            <div style="display: flex; flex-direction: column; gap: 15px;">
                                {{-- Rol Bazlı Klasör Yetkileri --}}
                                @if ($document->folder->rolePermissions && $document->folder->rolePermissions->count() > 0)
                                    <div>
                                        <strong
                                            style="font-size: 0.85rem; color: var(--text-color);">{{ __('Klasöre Girebilen Departman ve Roller:') }}</strong>
                                        <div style="display: flex; gap: 8px; flex-wrap: wrap; margin-top: 8px;">
                                            @foreach ($document->folder->rolePermissions as $rp)
                                                <span class="badge badge-secondary"
                                                    style="background: #fff; border: 1px solid #cbd5e1; color: #475569; padding: 6px 12px; font-size: 0.8rem;">
                                                    <i data-lucide="users"
                                                        style="width: 14px; margin-right: 4px; display: inline-block; vertical-align: middle;"></i>
                                                    {{ \Spatie\Permission\Models\Role::find($rp->role_id)?->name ?? 'Bilinmeyen Rol' }}
                                                    <span style="opacity: 0.7; margin-left: 5px;">
                                                        (@if ($rp->can_manage)
                                                            Tam Yetki
                                                        @elseif($rp->can_upload)
                                                            Yükleme
                                                        @else
                                                            Sadece Okuma
                                                        @endif)
                                                    </span>
                                                </span>
                                            @endforeach
                                        </div>
                                    </div>
                                @endif

                                {{-- Kullanıcı Bazlı (Granular) Klasör Yetkileri --}}
                                @if ($document->folder->specificUsers && $document->folder->specificUsers->count() > 0)
                                    <div>
                                        <strong
                                            style="font-size: 0.85rem; color: var(--text-color);">{{ __('Klasöre Özel Tanımlı Personeller:') }}</strong>
                                        <div style="display: flex; gap: 8px; flex-wrap: wrap; margin-top: 8px;">
                                            @foreach ($document->folder->specificUsers as $su)
                                                <span class="badge badge-secondary"
                                                    style="background: #fff; border: 1px solid #cbd5e1; color: #475569; padding: 6px 12px; font-size: 0.8rem;">
                                                    <i data-lucide="user"
                                                        style="width: 14px; margin-right: 4px; display: inline-block; vertical-align: middle;"></i>
                                                    {{ $su->name }}
                                                    <span style="opacity: 0.7; margin-left: 5px;">
                                                        (@if ($su->pivot->access_level === 'manage')
                                                            Yönetici
                                                        @elseif($su->pivot->access_level === 'upload')
                                                            Yükleme
                                                        @elseif($su->pivot->access_level === 'edit')
                                                            Düzenleme
                                                        @else
                                                            Okuma
                                                        @endif)
                                                    </span>
                                                </span>
                                            @endforeach
                                        </div>
                                    </div>
                                @endif

                                {{-- Klasör tamamen açıksa (Global) --}}
                                @if (
                                    (!isset($document->folder->rolePermissions) || $document->folder->rolePermissions->count() === 0) &&
                                        (!isset($document->folder->specificUsers) || $document->folder->specificUsers->count() === 0))
                                    <div
                                        style="font-size: 0.85rem; color: var(--text-muted); font-style: italic; background: #fff; padding: 10px; border-radius: 6px; border: 1px dashed #cbd5e1;">
                                        <i data-lucide="globe"
                                            style="width: 14px; vertical-align: middle; margin-right: 5px;"></i>
                                        {{ __('Bu klasör genel erişime açıktır. Sistemdeki tüm kullanıcılar (Gizlilik kurallarına takılmadığı sürece) bu klasöre erişebilir.') }}
                                    </div>
                                @endif
                            </div>
                        </div>
                    @endif

                    {{-- 3. BÖLÜM: BELGEYE ÖZEL İSTİSNALAR --}}
                    <div
                        style="border: 1px solid var(--border-color); border-radius: 8px; padding: 20px; background: #fff;">
                        <h3 style="font-size: 1rem; color: var(--primary-color); margin-bottom: 5px;">
                            {{ __('Sadece Bu Belgeye Özel Atanan Personeller') }}
                        </h3>
                        <p style="font-size: 0.85rem; color: var(--text-muted); margin-bottom: 20px;">
                            {{ __('Klasör ve sistem yetkilerine') }} <strong>{{ __('ek olarak') }}</strong>,
                            {{ __('sadece bu belgeyi görebilmesi/düzenleyebilmesi için kişilere özel izinler verebilirsiniz.') }}
                        </p>

                        <form action="{{ route('documents.permissions.store', $document->id) }}" method="POST"
                            style="display: flex; gap: 15px; align-items: flex-end; background: var(--bg-color); padding: 15px; border-radius: 8px; border: 1px dashed #cbd5e1; margin-bottom: 25px;">
                            @csrf
                            <div style="flex: 2;">
                                <label
                                    style="display: block; font-size: 0.85rem; font-weight: 500; margin-bottom: 5px;">{{ __('Kullanıcı Seçin') }}
                                    <span class="text-danger">*</span></label>
                                @php
                                    $allActiveUsers = \App\Models\User::where('is_active', true)
                                        ->where('id', '!=', auth()->id())
                                        ->orderBy('name')
                                        ->get();
                                @endphp
                                <select name="user_id" class="form-control" style="height: 42px;" required>
                                    <option value="">{{ __('-- Personel Seçin --') }}</option>
                                    @foreach ($allActiveUsers as $u)
                                        <option value="{{ $u->id }}">{{ $u->name }}
                                            ({{ $u->roles->pluck('name')->first() ?? __('Personel') }})
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            <div style="flex: 1;">
                                <label
                                    style="display: block; font-size: 0.85rem; font-weight: 500; margin-bottom: 5px;">{{ __('Yetki Seviyesi') }}
                                    <span class="text-danger">*</span></label>
                                <select name="access_level" class="form-control" style="height: 42px;" required>
                                    <option value="read">{{ __('Sadece Okuyabilir') }}</option>
                                    <option value="edit">{{ __('Düzenleyebilir') }}</option>
                                </select>
                            </div>
                            <button type="submit" class="btn btn-primary"
                                style="height: 42px; padding: 0 20px; white-space: nowrap;">
                                <i data-lucide="plus" style="width: 16px;"></i> {{ __('Yetki Ekle') }}
                            </button>
                        </form>

                        <div style="border: 1px solid var(--border-color); border-radius: 8px; overflow: hidden;">
                            <table style="width: 100%; border-collapse: collapse; font-size: 0.9rem; text-align: left;">
                                <thead
                                    style="background: var(--bg-color); border-bottom: 1px solid var(--border-color); color: var(--text-muted); font-size: 0.8rem; text-transform: uppercase;">
                                    <tr>
                                        <th style="padding: 12px 15px; font-weight: 600;">{{ __('Kullanıcı Bilgisi') }}
                                        </th>
                                        <th style="padding: 12px 15px; font-weight: 600;">
                                            {{ __('Tanımlanan Yetki Seviyesi') }}</th>
                                        <th style="padding: 12px 15px; font-weight: 600;">{{ __('Eklenme Tarihi') }}</th>
                                        <th style="padding: 12px 15px; font-weight: 600; text-align: right;">
                                            {{ __('İşlem') }}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($document->specificUsers as $specUser)
                                        <tr style="border-bottom: 1px solid var(--border-color);">
                                            <td style="padding: 12px 15px;">
                                                <div style="font-weight: 600; color: var(--text-color);">
                                                    {{ $specUser->name }}</div>
                                                <div style="font-size: 0.8rem; color: var(--text-muted);">
                                                    {{ $specUser->email }}</div>
                                            </td>
                                            <td style="padding: 12px 15px;">
                                                @if ($specUser->pivot->access_level === 'edit')
                                                    <span class="badge badge-warning"
                                                        style="display: inline-flex; align-items: center; gap: 4px;">
                                                        <i data-lucide="edit-2" style="width: 12px;"></i>
                                                        {{ __('Okur ve Düzenler') }}
                                                    </span>
                                                @else
                                                    <span class="badge badge-secondary"
                                                        style="display: inline-flex; align-items: center; gap: 4px;">
                                                        <i data-lucide="eye" style="width: 12px;"></i>
                                                        {{ __('Sadece Okur') }}
                                                    </span>
                                                @endif
                                            </td>
                                            <td style="padding: 12px 15px; color: var(--text-muted);">
                                                {{ $specUser->pivot->created_at->format('d.m.Y H:i') }}
                                            </td>
                                            <td style="padding: 12px 15px; text-align: right;">
                                                <form
                                                    action="{{ route('documents.permissions.destroy', [$document->id, $specUser->id]) }}"
                                                    method="POST"
                                                    onsubmit="return confirm('{{ __('Bu özel yetkiyi kaldırmak istediğinize emin misiniz?') }}');">
                                                    @csrf @method('DELETE')
                                                    <button type="submit" class="btn btn-sm btn-outline-danger"
                                                        style="padding: 6px 10px; display: inline-flex; align-items: center; gap: 4px;">
                                                        <i data-lucide="trash-2" style="width: 14px;"></i>
                                                        {{ __('Kaldır') }}
                                                    </button>
                                                </form>
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="4"
                                                style="padding: 30px; text-align: center; color: var(--text-muted);">
                                                {{ __('Bu belge için tanımlanmış özel bir istisna yetkisi bulunmuyor.') }}
                                            </td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            @endif

            @if (auth()->user()->hasAnyRole(['Super Admin', 'Admin', 'Direktör', 'Müdür']) || $isOwner)
                <div id="tab-history" class="tab-pane" style="display: none; opacity: 0; transition: opacity 0.3s;">
                    <h2 style="font-size: 1.25rem; margin-bottom: 20px; display: flex; align-items: center; flex-wrap: wrap; gap: 8px;">
                        {{ __('Sistem ve Görüntüleme Logları') }}
                        @include('partials.iso10013-tip', ['tip' => 'audit_traceability'])
                    </h2>

                    <h3
                        style="font-size: 1rem; color: var(--primary-color); margin-bottom: 15px; border-bottom: 2px solid var(--border-color); padding-bottom: 10px;">
                        {{ __('İşlem Logları') }}</h3>

                    @php
                        // Log sözlüklerindeki Türkçe kelimeleri dinamik __() kalkanı ile çevireceğiz.
                        // PHP tarafını değiştirmene gerek yok, aşağıda foreach içinde __() ekledim.
                    @endphp

                    <div
                        style="border: 1px solid var(--border-color); border-radius: 8px; overflow: hidden; margin-bottom: 30px;">
                        <div style="max-height: 350px; overflow-y: auto;">
                            <table style="width: 100%; border-collapse: collapse; font-size: 0.85rem; text-align: left;">
                                <thead
                                    style="background: var(--bg-color); border-bottom: 1px solid var(--border-color); position: sticky; top: 0; z-index: 10;">
                                    <tr>
                                        <th style="padding: 10px 15px; color: var(--text-muted); font-weight: 600;">
                                            {{ __('Tarih') }}</th>
                                        <th style="padding: 10px 15px; color: var(--text-muted); font-weight: 600;">
                                            {{ __('Kullanıcı') }}</th>
                                        <th style="padding: 10px 15px; color: var(--text-muted); font-weight: 600;">
                                            {{ __('İşlem (Olay)') }}</th>
                                        <th style="padding: 10px 15px; color: var(--text-muted); font-weight: 600;">
                                            {{ __('Detaylar (Değişen Alanlar)') }}</th>
                                        <th style="padding: 10px 15px; color: var(--text-muted); font-weight: 600;">IP
                                            {{ __('Adresi') }}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($auditLogs as $log)
                                        <tr style="border-bottom: 1px solid var(--border-color);">
                                            <td style="padding: 12px 15px; white-space: nowrap; color: var(--text-color);">
                                                {{ $log->created_at->format('d.m.Y H:i:s') }}</td>
                                            <td style="padding: 12px 15px; font-weight: 500;">
                                                {{ $log->user?->name ?? __('Sistem') }}</td>
                                            <td style="padding: 12px 15px;">
                                                <span class="badge {{ $colorDict[$log->event] ?? 'badge-secondary' }}"
                                                    style="font-size: 0.7rem; padding: 4px 8px;">
                                                    {{ __($eventDict[$log->event] ?? strtoupper($log->event)) }}
                                                </span>
                                            </td>
                                            <td style="padding: 12px 15px;">
                                                @if (!empty($log->old_values) || !empty($log->new_values))
                                                    @php
                                                        $olds = is_string($log->old_values)
                                                            ? json_decode($log->old_values, true)
                                                            : (array) ($log->old_values ?? []);
                                                        $news = is_string($log->new_values)
                                                            ? json_decode($log->new_values, true)
                                                            : (array) ($log->new_values ?? []);
                                                    @endphp
                                                    @if (count($news) > 0)
                                                        <ul
                                                            style="margin: 0; padding-left: 0; list-style-type: none; display: flex; flex-direction: column; gap: 4px;">
                                                            @foreach ($news as $field => $newValue)
                                                                @php
                                                                    $translatedField = __(
                                                                        $fieldDict[$field] ?? strtoupper($field),
                                                                    );
                                                                    $oldValue = $olds[$field] ?? __('Boş');
                                                                    $oldValueStr =
                                                                        is_array($oldValue) || is_object($oldValue)
                                                                            ? json_encode(
                                                                                $oldValue,
                                                                                JSON_UNESCAPED_UNICODE,
                                                                            )
                                                                            : (string) $oldValue;
                                                                    $newValueStr =
                                                                        is_array($newValue) || is_object($newValue)
                                                                            ? json_encode(
                                                                                $newValue,
                                                                                JSON_UNESCAPED_UNICODE,
                                                                            )
                                                                            : (string) $newValue;

                                                                    $oldPrint = \Illuminate\Support\Str::limit(
                                                                        __($valDict[$oldValueStr] ?? $oldValueStr),
                                                                        30,
                                                                    );
                                                                    $newPrint = \Illuminate\Support\Str::limit(
                                                                        __($valDict[$newValueStr] ?? $newValueStr),
                                                                        30,
                                                                    );
                                                                @endphp
                                                                <li
                                                                    style="padding: 6px; background: #f8fafc; border-radius: 4px; border-left: 3px solid #cbd5e1; font-size: 0.8rem;">
                                                                    <strong
                                                                        style="color: #475569;">{{ $translatedField }}:</strong>
                                                                    <span
                                                                        style="color: var(--danger-color); text-decoration: line-through; margin-left: 5px;">{{ $oldPrint }}</span>
                                                                    <i data-lucide="arrow-right"
                                                                        style="width: 12px; margin: 0 4px; vertical-align: middle; color: var(--text-muted);"></i>
                                                                    <span
                                                                        style="color: var(--success-color); font-weight: bold;">{{ $newPrint }}</span>
                                                                </li>
                                                            @endforeach
                                                        </ul>
                                                    @else
                                                        <span class="text-muted">-</span>
                                                    @endif
                                                @else
                                                    <span class="text-muted">-</span>
                                                @endif
                                            </td>
                                            <td style="padding: 12px 15px; color: var(--text-muted); font-size: 0.75rem;">
                                                {{ $log->ip_address }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <h3
                        style="font-size: 1rem; color: var(--primary-color); margin-bottom: 15px; border-bottom: 2px solid var(--border-color); padding-bottom: 10px;">
                        {{ __('Okuma/İnceleme Süreleri') }} </h3>
                    <div style="border: 1px solid var(--border-color); border-radius: 8px; overflow: hidden;">
                        <div style="max-height: 250px; overflow-y: auto;">
                            <table style="width: 100%; border-collapse: collapse; font-size: 0.85rem; text-align: left;">
                                <thead
                                    style="background: var(--bg-color); border-bottom: 1px solid var(--border-color); position: sticky; top: 0; z-index: 10;">
                                    <tr>
                                        <th style="padding: 10px 15px; color: var(--text-muted); font-weight: 600;">
                                            {{ __('Tarih') }}</th>
                                        <th style="padding: 10px 15px; color: var(--text-muted); font-weight: 600;">
                                            {{ __('Kullanıcı') }}</th>
                                        <th style="padding: 10px 15px; color: var(--text-muted); font-weight: 600;">
                                            {{ __('Süre (Saniye)') }}</th>
                                        <th style="padding: 10px 15px; color: var(--text-muted); font-weight: 600;">
                                            {{ __('Kalite') }}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($readLogs as $rLog)
                                        <tr style="border-bottom: 1px solid var(--border-color);">
                                            <td style="padding: 12px 15px; color: var(--text-color);">
                                                {{ $rLog->created_at->format('d.m.Y H:i') }}</td>
                                            <td style="padding: 12px 15px; font-weight: 500;">
                                                {{ $rLog->user?->name ?? __('Misafir') }}</td>
                                            <td style="padding: 12px 15px; font-weight: bold;">
                                                {{ $rLog->duration_seconds }} {{ __('sn') }}</td>
                                            <td style="padding: 12px 15px;">
                                                @if ($rLog->duration_seconds < 5)
                                                    <span class="badge badge-danger"
                                                        style="font-size: 0.7rem;">{{ __('Çok Kısa') }}</span>
                                                @elseif($rLog->duration_seconds < 30)
                                                    <span class="badge badge-warning"
                                                        style="font-size: 0.7rem;">{{ __('Hızlı İnceleme') }}</span>
                                                @else
                                                    <span class="badge badge-success"
                                                        style="font-size: 0.7rem;">{{ __('Detaylı Okuma') }}</span>
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            @endif

            @if ($canViewExternalSharesTab)
                <div id="tab-external-shares" class="tab-pane" style="display: none; opacity: 0; transition: opacity 0.3s;">
                    <div class="flex-between" style="margin-bottom: 20px; flex-wrap: wrap; gap: 10px;">
                        <div>
                            <h2 style="font-size: 1.25rem; margin: 0 0 4px 0; display: flex; align-items: center; flex-wrap: wrap; gap: 8px;">
                                <i data-lucide="share-2" style="width: 20px; color: var(--primary-color);"></i>
                                {{ __('Dış Paylaşım Bağlantıları ve İzlenebilirlik') }}
                                @include('partials.iso10013-tip', ['tip' => 'external_share'])
                            </h2>
                            <p class="text-muted" style="font-size: 0.86rem; margin: 0;">
                                {{ __('Bu belge için kurum dışına üretilmiş tüm bağlantıları, erişim sayaçlarını, PIN durumunu ve anlık iptal işlemlerini yönetin.') }}
                            </p>
                        </div>
                        <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                            <a href="{{ route('external-shares.index', ['q' => $document->document_number]) }}" class="btn btn-sm btn-outline-secondary"
                                style="display: inline-flex; align-items: center; gap: 5px;">
                                <i data-lucide="external-link" style="width: 14px;"></i> {{ __('Kontrol Merkezinde Aç') }}
                            </a>
                            <button type="button" onclick="document.getElementById('openShareModal')?.click();" class="btn btn-sm btn-primary"
                                style="display: inline-flex; align-items: center; gap: 5px;">
                                <i data-lucide="plus" style="width: 14px;"></i> {{ __('Yeni Dış Paylaşım') }}
                            </button>
                        </div>
                    </div>

                    @if ($docExternalShares->isEmpty())
                        <div style="text-align: center; padding: 48px 20px; background: #f8fafc; border: 1px dashed #cbd5e1; border-radius: 10px; color: #64748b;">
                            <i data-lucide="share-2" style="width: 36px; height: 36px; opacity: 0.45; margin-bottom: 10px;"></i>
                            <div style="font-weight: 700; color: #334155;">{{ __('Bu belge henüz kurum dışına paylaşılmamış.') }}</div>
                            <p style="font-size: 0.84rem; margin: 6px 0 14px 0;">{{ __('PIN korumalı, süreli veya görüntüleme limitli güvenli paylaşım linki oluşturabilirsiniz.') }}</p>
                            <button type="button" onclick="document.getElementById('openShareModal')?.click();" class="btn btn-sm btn-primary">
                                {{ __('Dış Paydaş ile Paylaş') }}
                            </button>
                        </div>
                    @else
                        <div style="border: 1px solid var(--border-color); border-radius: 10px; overflow-x: auto;">
                            <table class="table" style="margin: 0; width: 100%; border-collapse: collapse; font-size: 0.84rem;">
                                <thead style="background: #f8fafc; color: #475569; font-size: 0.74rem; text-transform: uppercase; border-bottom: 1px solid #e2e8f0;">
                                    <tr>
                                        <th style="padding: 12px 14px;">{{ __('Alıcı') }}</th>
                                        <th style="padding: 12px 14px;">{{ __('Güvenlik & Geçerlilik') }}</th>
                                        <th style="padding: 12px 14px;">{{ __('Erişim Sayacı & Son IP') }}</th>
                                        <th style="padding: 12px 14px;">{{ __('Durum') }}</th>
                                        <th style="padding: 12px 14px; text-align: right;">{{ __('İşlemler') }}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($docExternalShares as $extShare)
                                        @php
                                            $extUrl = route('shared.document.show', $extShare->token);
                                            $extStatusColors = [
                                                'active' => ['#dcfce7', '#166534'],
                                                'revoked' => ['#fee2e2', '#b91c1c'],
                                                'expired' => ['#f1f5f9', '#475569'],
                                                'limit_reached' => ['#fef3c7', '#92400e'],
                                            ];
                                            [$stBg, $stFg] = $extStatusColors[$extShare->status_key] ?? ['#f1f5f9', '#475569'];
                                        @endphp
                                        <tr style="border-bottom: 1px solid #f1f5f9;">
                                            <td style="padding: 12px 14px; vertical-align: top;">
                                                <div style="font-weight: 700; color: #0f172a;">{{ $extShare->email }}</div>
                                                <div style="font-size: 0.74rem; color: #64748b;">
                                                    {{ $extShare->creator?->name ?? __('Sistem') }} · {{ $extShare->created_at->format('d.m.Y H:i') }}
                                                </div>
                                            </td>
                                            <td style="padding: 12px 14px; vertical-align: top;">
                                                <div style="display: flex; gap: 5px; flex-wrap: wrap; margin-bottom: 3px;">
                                                    @if ($extShare->hasPin())
                                                        <span style="background: #eff6ff; color: #1d4ed8; border: 1px solid #bfdbfe; padding: 1px 7px; border-radius: 999px; font-size: 0.7rem; font-weight: 700;">
                                                            🔒 PIN
                                                        </span>
                                                    @endif
                                                    @if ($extShare->max_views)
                                                        <span style="background: #fffbeb; color: #b45309; border: 1px solid #fde68a; padding: 1px 7px; border-radius: 999px; font-size: 0.7rem; font-weight: 700;">
                                                            {{ $extShare->view_count }}/{{ $extShare->max_views }}
                                                        </span>
                                                    @endif
                                                </div>
                                                <div style="font-size: 0.74rem; color: #475569;">
                                                    {{ $extShare->expires_at ? __('Son: ') . $extShare->expires_at->format('d.m.Y H:i') : __('Süresiz') }}
                                                </div>
                                            </td>
                                            <td style="padding: 12px 14px; vertical-align: top;">
                                                <div style="font-weight: 700; color: #0f172a;">
                                                    {{ $extShare->view_count }} {{ __('görüntüleme') }} · {{ $extShare->download_count }} {{ __('indirme') }}
                                                </div>
                                                <div style="font-size: 0.72rem; color: #64748b;">
                                                    @if ($extShare->last_accessed_at)
                                                        {{ $extShare->last_accessed_at->format('d.m.Y H:i') }} ({{ $extShare->last_accessed_ip ?? '-' }})
                                                    @else
                                                        {{ __('Henüz erişilmedi') }}
                                                    @endif
                                                </div>
                                            </td>
                                            <td style="padding: 12px 14px; vertical-align: top;">
                                                <span style="display: inline-block; padding: 2px 8px; border-radius: 999px; font-size: 0.72rem; font-weight: 700; background: {{ $stBg }}; color: {{ $stFg }};">
                                                    {{ $extShare->status_label }}
                                                </span>
                                            </td>
                                            <td style="padding: 12px 14px; vertical-align: top; text-align: right;">
                                                <div style="display: inline-flex; gap: 5px; flex-wrap: wrap; justify-content: flex-end;">
                                                    <button type="button" class="btn btn-sm btn-outline-secondary"
                                                        onclick="navigator.clipboard?.writeText('{{ $extUrl }}'); this.textContent='Kopyalandı!'; setTimeout(() => this.textContent='Link', 1400);"
                                                        style="padding: 4px 8px; font-size: 0.74rem;">
                                                        {{ __('Link') }}
                                                    </button>
                                                    @if ($extShare->hasPin())
                                                        <button type="button" class="btn btn-sm btn-outline-primary doc-pin-reveal-btn"
                                                            data-reveal-url="{{ route('external-shares.reveal-pin', $extShare->id) }}"
                                                            data-regen-url="{{ route('external-shares.regenerate-pin', $extShare->id) }}"
                                                            data-email="{{ $extShare->email }}"
                                                            style="padding: 4px 8px; font-size: 0.74rem;">
                                                            🔑 {{ __('PIN') }}
                                                        </button>
                                                    @endif
                                                    @if (!$extShare->isRevoked())
                                                        <form action="{{ route('external-shares.revoke', $extShare->id) }}" method="POST" style="margin: 0;"
                                                            onsubmit="return confirm('{{ $extShare->email }} için paylaşım bağlantısını iptal etmek istediğinize emin misiniz?');">
                                                            @csrf
                                                            <button type="submit" class="btn btn-sm btn-outline-danger" style="padding: 4px 8px; font-size: 0.74rem;">
                                                                {{ __('İptal Et') }}
                                                            </button>
                                                        </form>
                                                    @else
                                                        <form action="{{ route('external-shares.reactivate', $extShare->id) }}" method="POST" style="margin: 0;">
                                                            @csrf
                                                            <button type="submit" class="btn btn-sm btn-outline-success" style="padding: 4px 8px; font-size: 0.74rem;">
                                                                {{ __('Aktifleştir') }}
                                                            </button>
                                                        </form>
                                                    @endif
                                                </div>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
                <script>
                    document.addEventListener('DOMContentLoaded', function() {
                        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '{{ csrf_token() }}';
                        document.querySelectorAll('.doc-pin-reveal-btn').forEach(btn => {
                            btn.addEventListener('click', async function() {
                                const revealUrl = this.dataset.revealUrl;
                                const regenUrl = this.dataset.regenUrl;
                                const email = this.dataset.email;
                                try {
                                    const res = await fetch(revealUrl, {
                                        method: 'POST',
                                        headers: { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' }
                                    });
                                    const data = await res.json();
                                    if (data.success && data.pin) {
                                        navigator.clipboard?.writeText(data.pin);
                                        if (confirm(email + ' için mevcut PIN Kodu: ' + data.pin + '\n(Panoya kopyalandı)\n\nYeni bir PIN üretmek ister misiniz?')) {
                                            const r2 = await fetch(regenUrl, {
                                                method: 'POST',
                                                headers: { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' }
                                            });
                                            const d2 = await r2.json();
                                            if (d2.success && d2.pin) {
                                                navigator.clipboard?.writeText(d2.pin);
                                                alert('Yeni PIN Kodu: ' + d2.pin + '\n(Panoya kopyalandı)');
                                            }
                                        }
                                    } else if (data.needs_regenerate) {
                                        if (confirm((data.message || 'Eski PIN okunamadı.') + '\n\nŞimdi yeni 6 haneli PIN üretilsin mi?')) {
                                            const r2 = await fetch(regenUrl, {
                                                method: 'POST',
                                                headers: { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' }
                                            });
                                            const d2 = await r2.json();
                                            if (d2.success && d2.pin) {
                                                navigator.clipboard?.writeText(d2.pin);
                                                alert('Yeni PIN Kodu: ' + d2.pin + '\n(Panoya kopyalandı)');
                                            }
                                        }
                                    } else {
                                        alert(data.message || 'PIN alınamadı.');
                                    }
                                } catch (e) {
                                    alert('PIN sorgulanırken hata oluştu.');
                                }
                            });
                        });
                    });
                </script>
            @endif
            <div id="tab-attachments" class="tab-pane" style="display: none; opacity: 0; transition: opacity 0.3s;">
                <div class="tab-header flex-between" style="margin-bottom: 25px;">
                    <div>
                        <h2 style="font-size: 1.25rem; margin-bottom: 5px; display: flex; align-items: center; flex-wrap: wrap; gap: 8px;">
                            {{ __('Ek Belgeler ve Revizyonları') }}
                            @include('partials.iso10013-tip', ['tip' => 'attachments_control'])
                        </h2>
                        <p class="text-muted" style="font-size: 0.9rem;">
                            {{ __('Bu dokümanla ilişkili ek formlar, sözleşmeler veya görsel kanıtlar. Ek belgelerin de kendi versiyon geçmişleri bulunur.') }}
                        </p>
                    </div>

                    @can('manageAttachment', [$document])
                        <button id="openUploadAttachmentModal" class="btn btn-primary"
                            style="display: flex; align-items: center; gap: 8px;">
                            <i data-lucide="upload" style="width: 16px;"></i> {{ __('Yeni Ek Belge Yükle') }}
                        </button>
                    @endcan
                </div>

                @if ($document->attachments->isEmpty())
                    <div
                        style="text-align: center; padding: 40px; background: #f8fafc; border-radius: 12px; border: 2px dashed #cbd5e1;">
                        <div
                            style="width: 64px; height: 64px; background: #e2e8f0; border-radius: 50%; display: flex; align-items: center; justify-content: center; margin: 0 auto 15px;">
                            <i data-lucide="paperclip" style="width: 32px; height: 32px; color: #94a3b8;"></i>
                        </div>
                        <h4 style="margin: 0 0 5px 0; color: var(--text-color);">{{ __('Henüz Ek Yok') }}</h4>
                        <p style="margin: 0; color: var(--text-muted); font-size: 0.9rem;">
                            {{ __('Bu dokümana bağlanmış herhangi bir ek belge bulunmuyor.') }}
                        </p>
                    </div>
                @else
                    <div style="display: flex; flex-direction: column; gap: 20px;">
                        @foreach ($document->attachments as $attachment)
                            <div
                                style="background: #fff; border: 1px solid var(--border-color); border-radius: 10px; overflow: hidden; box-shadow: 0 2px 4px rgba(0,0,0,0.02);">
                                {{-- Ek Belge Üst Kısım (Ana Bilgiler) --}}
                                <div
                                    style="display: flex; justify-content: space-between; align-items: flex-start; padding: 20px; border-bottom: 1px solid #f1f5f9;">
                                    <div style="display: flex; gap: 15px;">
                                        <div
                                            style="width: 48px; height: 48px; border-radius: 10px; background: #e0f2fe; display: flex; align-items: center; justify-content: center; color: #0284c7; flex-shrink: 0;">
                                            @php $mime = $attachment->currentVersion?->mime_type ?? ''; @endphp
                                            @if (str_contains($mime, 'pdf'))
                                                <i data-lucide="file-text" style="width: 24px;"></i>
                                            @elseif(str_contains($mime, 'image'))
                                                <i data-lucide="image" style="width: 24px;"></i>
                                            @else
                                                <i data-lucide="file" style="width: 24px;"></i>
                                            @endif
                                        </div>
                                        <div>
                                            <h4
                                                style="margin: 0 0 5px 0; font-size: 1.08rem; color: var(--text-color); display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                                                {{ $attachment->title ?: ($attachment->currentVersion?->original_name ?? __('Ek Belge')) }}
                                                <span class="badge badge-success"
                                                    style="font-size: 0.7rem; padding: 3px 6px;">v{{ $attachment->currentVersion?->version_number ?? 1 }}</span>
                                            </h4>
                                            @if ($attachment->currentVersion?->original_name && $attachment->currentVersion->original_name !== $attachment->title)
                                                <div style="font-size: 0.78rem; color: #64748b; margin: 0 0 6px 0; display: flex; align-items: center; gap: 5px;">
                                                    <i data-lucide="file" style="width: 13px;"></i>
                                                    <span>{{ $attachment->currentVersion->original_name }}</span>
                                                </div>
                                            @endif
                                            @if ($attachment->description)
                                                <p
                                                    style="margin: 0 0 10px 0; font-size: 0.85rem; color: var(--text-muted);">
                                                    {{ $attachment->description }}
                                                </p>
                                            @endif
                                            <div
                                                style="display: flex; gap: 15px; font-size: 0.75rem; color: var(--text-muted);">
                                                <span style="display: flex; align-items: center; gap: 4px;"><i
                                                        data-lucide="user" style="width: 14px;"></i>
                                                    {{ $attachment->uploader?->name }}</span>
                                                <span style="display: flex; align-items: center; gap: 4px;"><i
                                                        data-lucide="calendar" style="width: 14px;"></i>
                                                    {{ $attachment->currentVersion?->created_at->format('d.m.Y H:i') ?? $attachment->created_at->format('d.m.Y H:i') }}</span>
                                                <span style="display: flex; align-items: center; gap: 4px;"><i
                                                        data-lucide="hard-drive" style="width: 14px;"></i>
                                                    {{ number_format(($attachment->currentVersion?->file_size ?? 0) / 1024, 2) }}
                                                    KB</span>
                                            </div>
                                        </div>
                                    </div>

                                    {{-- Sağ Üst Aksiyon Butonları --}}
                                    <div style="display: flex; gap: 8px; flex-wrap: wrap; justify-content: flex-end;">
                                        <a href="{{ route('documents.document-attachments.download', $attachment->id) }}"
                                            class="btn btn-sm btn-outline-primary" style="padding: 6px 12px;"
                                            title="{{ __('İndir (Güncel Versiyon)') }}">
                                            <i data-lucide="download" style="width: 16px;"></i> {{ __('İndir') }}
                                        </a>

                                        <button type="button" class="btn btn-sm btn-outline-secondary"
                                            onclick="toggleAttachmentHistory({{ $attachment->id }})"
                                            title="{{ __('Versiyon Geçmişi') }}">
                                            <i data-lucide="history" style="width: 16px;"></i> {{ __('Geçmiş') }}
                                        </button>

                                        @can('manageAttachment', [$document, $attachment])
                                            <button type="button" class="btn btn-sm btn-outline-warning"
                                                title="{{ __('Ek Belgeyi Düzenle (Başlık, Açıklama, Dosya)') }}"
                                                data-id="{{ $attachment->id }}"
                                                data-title="{{ $attachment->title }}"
                                                data-desc="{{ $attachment->description ?? '' }}"
                                                data-version="{{ $attachment->currentVersion?->version_number ?? '1' }}"
                                                data-filename="{{ $attachment->currentVersion?->original_name ?? '' }}"
                                                onclick="openEditAttachmentModalFromBtn(this)"
                                                style="padding: 6px 11px; display: inline-flex; align-items: center; gap: 5px;">
                                                <i data-lucide="edit-3" style="width: 15px;"></i> {{ __('Düzenle') }}
                                            </button>

                                            <div class="dropdown-container" style="position: relative;">
                                                <button type="button" class="btn btn-sm btn-outline-secondary"
                                                    onclick="toggleAttDropdown({{ $attachment->id }})">
                                                    <i data-lucide="more-vertical" style="width: 16px;"></i>
                                                </button>
                                                <div id="attDropdown_{{ $attachment->id }}" class="dropdown-menu"
                                                    style="display: none; position: absolute; right: 0; top: 110%; width: 225px; background: #fff; border: 1px solid var(--border-color); border-radius: 8px; box-shadow: 0 10px 15px -3px rgba(0,0,0,0.1); z-index: 50;">
                                                    <button type="button" class="dropdown-item w-100 text-left"
                                                        data-id="{{ $attachment->id }}"
                                                        data-title="{{ $attachment->title }}"
                                                        data-desc="{{ $attachment->description ?? '' }}"
                                                        data-version="{{ $attachment->currentVersion?->version_number ?? '1' }}"
                                                        data-filename="{{ $attachment->currentVersion?->original_name ?? '' }}"
                                                        onclick="openEditAttachmentModalFromBtn(this)">
                                                        <i data-lucide="edit-3"></i> {{ __('Ek Belgeyi Düzenle') }}
                                                    </button>
                                                    @php
                                                        $attExistingVersions = $attachment->versions
                                                            ->pluck('version_number')
                                                            ->map(fn ($v) => ltrim(trim((string) $v), 'vV'))
                                                            ->values()
                                                            ->toArray();
                                                    @endphp
                                                    <button type="button" class="dropdown-item w-100 text-left"
                                                        onclick="openCheckinAttachmentModal({{ $attachment->id }}, @js($attachment->title), @js($attExistingVersions))">
                                                        <i data-lucide="upload-cloud"></i> Yeni Versiyon Yükle (Tekli/Toplu)
                                                    </button>
                                                    <div style="height: 1px; background: var(--border-color); margin: 4px 0;">
                                                    </div>
                                                    <form
                                                        action="{{ route('documents.document-attachments.destroy', $attachment->id) }}"
                                                        method="POST"
                                                        onsubmit="return confirm('Bu ek belgeyi tüm geçmişiyle tamamen silmek istediğinize emin misiniz?');"
                                                        style="margin: 0;">
                                                        @csrf @method('DELETE')
                                                        <button type="submit"
                                                            class="dropdown-item w-100 text-left text-danger hover-danger">
                                                            <i data-lucide="trash-2"></i> Ek Belgeyi Sil
                                                        </button>
                                                    </form>
                                                </div>
                                            </div>
                                        @endcan
                                    </div>
                                </div>

                                {{-- Ek Belge Versiyon Geçmişi (Akordeon) --}}
                                <div id="attHistory_{{ $attachment->id }}"
                                    style="display: none; background: #f8fafc; padding: 20px; border-top: 1px dashed #cbd5e1;">
                                    <h5
                                        style="margin: 0 0 15px 0; font-size: 0.95rem; color: var(--primary-color); display: flex; align-items: center; gap: 6px;">
                                        <i data-lucide="git-commit" style="width: 16px;"></i> Revizyon Geçmişi
                                    </h5>

                                    <div style="display: flex; flex-direction: column; gap: 10px;">
                                        @foreach ($attachment->versions->sortByDesc('version_number') as $ver)
                                            <div
                                                style="background: #fff; border: 1px solid #e2e8f0; border-left: 4px solid {{ $ver->is_current ? 'var(--success-color)' : '#cbd5e1' }}; border-radius: 6px; padding: 12px; display: flex; justify-content: space-between; align-items: center;">
                                                <div>
                                                    <div
                                                        style="font-weight: 600; color: var(--text-color); font-size: 0.9rem; display: flex; align-items: center; gap: 8px;">
                                                        v{{ $ver->version_number }}
                                                        @if ($ver->is_current)
                                                            <span class="badge badge-success"
                                                                style="font-size: 0.65rem;">Aktif Sürüm</span>
                                                        @endif
                                                    </div>
                                                    <div
                                                        style="font-size: 0.8rem; color: var(--text-muted); margin-top: 4px;">
                                                        {{ $ver->original_name }}
                                                        ({{ number_format($ver->file_size / 1024, 2) }} KB)
                                                    </div>
                                                    @if ($ver->revision_reason)
                                                        <div
                                                            style="font-size: 0.8rem; color: #92400e; margin-top: 4px; background: #fffbeb; padding: 4px 8px; border-radius: 4px; display: inline-block;">
                                                            <i data-lucide="message-square"
                                                                style="width: 12px; vertical-align: middle;"></i>
                                                            {{ $ver->revision_reason }}
                                                        </div>
                                                    @endif
                                                </div>
                                                <div style="display: flex; gap: 8px;">
                                                    <a href="{{ route('documents.document-attachments.download', $attachment->id) }}?v={{ $ver->id }}"
                                                        class="btn btn-sm btn-outline-secondary" title="Yazdır">
                                                        <i data-lucide="download" style="width: 14px;"></i>
                                                    </a>
                                                    @can('manageAttachment', [$document, $attachment])
                                                        <button type="button" class="btn btn-sm btn-outline-warning"
                                                            title="{{ __('Revizyonu Düzenle') }}"
                                                            data-action="{{ route('documents.document-attachments.versions.update', $ver->id) }}"
                                                            data-version-number="{{ $ver->version_number }}"
                                                            data-reason="{{ $ver->revision_reason }}"
                                                            data-filename="{{ $ver->original_name ?? '' }}"
                                                            onclick="openEditVersionModalFromBtn(this)">
                                                            <i data-lucide="edit" style="width: 14px;"></i>
                                                        </button>
                                                        <form
                                                            action="{{ route('documents.document-attachments.versions.destroy', $ver->id) }}"
                                                            method="POST"
                                                            onsubmit="return confirm('Bu spesifik versiyonu silmek istediğinize emin misiniz?');"
                                                            style="margin:0;">
                                                            @csrf @method('DELETE')
                                                            <button type="submit" class="btn btn-sm btn-outline-danger"
                                                                title="Sil">
                                                                <i data-lucide="trash" style="width: 14px;"></i>
                                                            </button>
                                                        </form>
                                                    @endcan
                                                </div>
                                            </div>
                                        @endforeach
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>

            {{-- FAZ 4: İLİŞKİLİ DOKÜMANLAR VE ISO HİYERARŞİSİ PANELİ --}}
            @include('documents.partials.relations-panel')
        </main>
    </div>

    <div id="approvalModal" class="modal-overlay"
        style="display: none; position: fixed; inset: 0; background: rgba(0,0,0,0.5); z-index: 1000; justify-content: center; align-items: center;">
        <div class="modal-content"
            style="background: #fff; padding: 30px; border-radius: 12px; width: 100%; max-width: 450px; box-shadow: 0 20px 25px -5px rgba(0,0,0,0.1);">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
                <h2 style="font-size: 1.25rem;">{{ __('Kararınızı Belirtin') }}</h2>
                <button type="button" class="close-modal"
                    style="background: none; border: none; font-size: 1.5rem; cursor: pointer; color: var(--text-muted);">&times;</button>
            </div>

            {{-- YENİ: Vekalet Durumu Bilgilendirmesi --}}
            @if ($pendingApproval && $pendingApproval->user_id !== auth()->id())
                <div class="alert alert-info"
                    style="margin-bottom: 15px; padding: 10px; font-size: 0.85rem; background: #e0f2fe; border-left: 4px solid #0284c7; border-radius: 4px;">
                    <i data-lucide="info" style="width: 14px; vertical-align: middle; color: #0284c7;"></i>
                    <strong>Vekaleten İşlem:</strong> Bu işlemi şu anda size vekil veren
                    <strong>{{ $pendingApproval->user->name }}</strong> adına yapıyorsunuz.
                </div>
            @endif

            <form id="approvalForm" method="POST" action="{{ route('documents.approve', $document->id) }}">
                @csrf
                <p style="color: var(--text-muted); font-size: 0.9rem; margin-bottom: 20px;">
                    {{ __('Lütfen bu belge için kararınızı belirtin.') }}</p>

                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 15px; margin-bottom: 20px;">
                    <label
                        style="border: 2px solid var(--border-color); border-radius: 8px; padding: 20px 10px; text-align: center; cursor: pointer; transition: all 0.2s;"
                        class="decision-label" data-type="approve">
                        <input type="radio" name="decision" value="approve" required style="display: none;">
                        <i data-lucide="check-circle"
                            style="color: var(--text-muted); margin: 0 auto 10px; width: 32px; height: 32px; display: block;"
                            class="decision-icon"></i>
                        <div style="font-weight: 600; color: var(--text-muted);" class="decision-text">
                            {{ __('Onayla') }}</div>
                    </label>
                    <label
                        style="border: 2px solid var(--border-color); border-radius: 8px; padding: 20px 10px; text-align: center; cursor: pointer; transition: all 0.2s;"
                        class="decision-label" data-type="reject">
                        <input type="radio" name="decision" value="reject" required style="display: none;">
                        <i data-lucide="x-circle"
                            style="color: var(--text-muted); margin: 0 auto 10px; width: 32px; height: 32px; display: block;"
                            class="decision-icon"></i>
                        <div style="font-weight: 600; color: var(--text-muted);" class="decision-text">
                            {{ __('Reddet') }}</div>
                    </label>
                </div>

                <div id="rejectCommentWrapper" style="display: none; margin-bottom: 20px;">
                    <label
                        style="display: block; font-size: 0.9rem; margin-bottom: 5px; color: var(--danger-color); font-weight: 500;">{{ __('Red Sebebi (Zorunlu)') }}</label>
                    <textarea name="comment" id="rejectComment" class="form-control" rows="3"
                        style="width: 100%; border: 1px solid var(--border-color); border-radius: 6px; padding: 12px; font-family: inherit;"
                        placeholder="{{ __('Lütfen reddetme sebebinizi açıklayın...') }}"></textarea>
                </div>

                <button type="submit" class="btn btn-primary"
                    style="width: 100%; padding: 12px; justify-content: center; font-size: 1rem;">{{ __('Kararımı İlet') }}</button>
            </form>
        </div>
    </div>

    @php
        $existingVersionNumbersList = $document->versions
            ->pluck('version_number')
            ->map(fn($v) => ltrim(trim((string) $v), 'vV'))
            ->values()
            ->all();
        $highestExistingVersionInt = 0;
        foreach ($existingVersionNumbersList as $vStr) {
            $vInt = (int) $vStr;
            if ($vInt > $highestExistingVersionInt) {
                $highestExistingVersionInt = $vInt;
            }
        }
        $nextSuggestedVersionInt = $highestExistingVersionInt + 1;
    @endphp

    <div id="checkinModal" class="modal-overlay"
        style="display: none; position: fixed; inset: 0; background: rgba(0,0,0,0.5); z-index: 1000; justify-content: center; align-items: center; padding: 16px;">
        <div class="modal-content"
            style="background: #fff; padding: 26px 28px; border-radius: 12px; width: 100%; max-width: 680px; max-height: 90vh; overflow-y: auto; box-shadow: 0 20px 25px -5px rgba(0,0,0,0.15);">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px;">
                <div>
                    <h2 style="font-size: 1.25rem; margin: 0;">{{ __('Yeni Versiyon / Revizyon Yükle') }}</h2>
                    <div style="font-size: 0.82rem; color: var(--text-muted); margin-top: 3px;">
                        {{ __('Tek bir dosya veya geçmiş revizyonlarınız için birden fazla dosyayı tek seferde seçip revizyon numaralarını belirleyebilirsiniz.') }}
                    </div>
                </div>
                <button type="button" class="close-modal checkin-close"
                    style="background: none; border: none; font-size: 1.5rem; cursor: pointer; color: var(--text-muted);">&times;</button>
            </div>
            <form id="checkinForm" action="{{ route('documents.checkin', $document->id) }}" method="POST"
                enctype="multipart/form-data">
                @csrf
                <div id="checkinError" class="alert alert-danger"
                    style="display: none; margin-bottom: 15px; padding: 10px 12px; border-radius: 6px; background: #fee2e2; color: #991b1b; border: 1px solid #fecaca; font-size: 0.86rem;">
                </div>

                {{-- Dosya Seçme / Sürükle-Bırak Alanı --}}
                <div style="margin-bottom: 16px;">
                    <label style="display: block; font-size: 0.9rem; font-weight: 600; margin-bottom: 8px;">
                        {{ __('Revizyon Dosyaları (Tekli veya Çoklu)') }} <span style="color: var(--danger-color);">*</span>
                    </label>
                    <div id="checkinDropArea" style="position: relative; width: 100%;">
                        <input type="file" id="checkinFile" multiple
                            accept="{{ app(\App\Services\UploadFileSecurityService::class)->acceptAttribute() }}"
                            style="position: absolute; inset: 0; margin: 0; padding: 0; width: 100%; height: 100%; outline: none; opacity: 0; cursor: pointer; z-index: 2;">
                        <label for="checkinFile"
                            style="display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 6px; padding: 18px; background-color: #f8fafc; border: 2px dashed #cbd5e1; border-radius: 8px; color: var(--text-muted); font-size: 0.92rem; transition: all 0.2s ease; cursor: pointer;">
                            <div style="display: flex; align-items: center; gap: 8px; color: var(--primary-color); font-weight: 600;">
                                <i data-lucide="file-up" style="width: 22px; height: 22px; color: var(--accent-color);"></i>
                                <span id="checkin-file-name">{{ __('Dosya(ları) Seçin veya Buraya Sürükleyin') }}</span>
                            </div>
                            <span style="font-size: 0.78rem; color: #64748b;">
                                {{ __('Mevcut sürümler:') }}
                                {{ !empty($existingVersionNumbersList) ? implode(', ', array_map(fn($v) => 'v' . $v, $existingVersionNumbersList)) : 'v1.0' }}
                                &bull; {{ __('Birden fazla revizyonu tek seferde ekleyebilirsiniz') }}
                            </span>
                        </label>
                    </div>
                </div>

                {{-- Seçilen Revizyon Dosyaları Listesi (Her Dosya İçin Revizyon No + Opsiyonel Not) --}}
                <div id="checkinFilesListWrapper" style="display: none; margin-bottom: 18px;">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px;">
                        <span style="font-size: 0.85rem; font-weight: 700; color: var(--primary-color);">
                            {{ __('Yüklenecek Revizyonlar') }} (<span id="checkinSelectedCount">0</span>)
                        </span>
                        <button type="button" id="checkinClearFilesBtn" class="btn btn-sm btn-outline-secondary"
                            style="padding: 3px 10px; font-size: 0.76rem;">
                            {{ __('Listeyi Temizle') }}
                        </button>
                    </div>

                    <div id="checkinFormatMismatchNotice"
                        style="display: none; margin-bottom: 10px; font-size: 0.78rem; color: #92400e; background: #fffbeb; border: 1px solid #fcd34d; border-left: 4px solid #d97706; padding: 8px 11px; border-radius: 7px; line-height: 1.45;">
                    </div>

                    <div id="checkinFilesRows" style="display: flex; flex-direction: column; gap: 10px; max-height: 290px; overflow-y: auto; padding-right: 4px;">
                    </div>

                    <div style="margin-top: 8px; font-size: 0.77rem; color: #475569; background: #eff6ff; border: 1px solid #bfdbfe; padding: 8px 10px; border-radius: 6px;">
                        <i data-lucide="info" style="width: 13px; vertical-align: middle; color: #2563eb;"></i>
                        {{ __('Yüklenen revizyonlar numaralarına göre sırayla kaydedilir; en yüksek revizyon numarası otomatik olarak aktif sürüm olur.') }}
                    </div>
                </div>

                <button type="submit" id="checkinSubmitBtn" class="btn btn-success"
                    style="width: 100%; padding: 12px; justify-content: center; font-size: 1rem; font-weight: 600;">
                    <i data-lucide="unlock" style="width: 18px;"></i> {{ __('Yükle ve Kilidi Kaldır') }}
                </button>
            </form>
        </div>
    </div>


    {{-- TEK BİR DİNAMİK MODAL (Tüm Fiziksel İşlemler İçin) --}}
    <div id="dynamicPhysicalModal" class="modal-overlay"
        style="display: none; position: fixed; inset: 0; background: rgba(0,0,0,0.5); z-index: 1000; justify-content: center; align-items: center;">
        <div class="modal-content"
            style="background: #fff; padding: 30px; border-radius: 12px; width: 100%; max-width: 500px; box-shadow: 0 20px 25px -5px rgba(0,0,0,0.1);">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
                <h2 id="physicalModalTitle" style="font-size: 1.25rem;">{{ __('Fiziksel Evrak İşlemi') }}</h2>
                <button type="button" class="close-modal" onclick="closePhysicalModal()"
                    style="background: none; border: none; font-size: 1.5rem; cursor: pointer; color: var(--text-muted);">&times;</button>
            </div>

            <form id="physicalForm" method="POST" action="">
                @csrf
                <input type="hidden" name="_method" id="physicalMethod" value="POST">
                <input type="hidden" name="action" id="physicalAction" value="">
                <div id="physicalErrorBox" class="alert alert-danger"
                    style="display: none; margin-bottom: 15px; padding: 10px; border-radius: 6px; background: #fee2e2; color: #991b1b; border: 1px solid #fecaca; font-size: 0.85rem;">
                </div>

                {{-- Devir başlatılıyorsa Alıcı Seçimi Görünür --}}
                <div id="receiverSelection" style="display: none; margin-bottom: 20px;">
                    <label
                        style="display: block; font-size: 0.9rem; font-weight: 500; margin-bottom: 8px;">{{ __('Teslim Edilecek Personel / Rota') }}
                        <span style="color: var(--danger-color);">*</span></label>
                    @php
                        $allUsersPhysical = \App\Models\User::where('is_active', true)
                            ->where('id', '!=', auth()->id())
                            ->orderBy('name')
                            ->get();
                    @endphp

                    {{-- YENİ: multiple ve name="receiver_ids[]" eklendi --}}
                    <select name="receiver_ids[]" id="physicalReceiverSelect" class="form-control" style="width: 100%;"
                        multiple>
                        <option value="">{{ __('-- Sırayla Personel(ler) Seçin --') }}</option>
                        @foreach ($allUsersPhysical as $u)
                            <option value="{{ $u->id }}">{{ $u->name }}
                                ({{ $u->roles->pluck('name')->first() ?? 'Personel' }})
                            </option>
                        @endforeach
                    </select>
                    <small style="color: var(--text-muted); font-size: 0.75rem; margin-top: 5px; display: block;">
                        <i data-lucide="info" style="width: 12px; vertical-align: middle;"></i> Zincirleme posta rotası
                        oluşturmak için sırayla birden fazla kişi seçebilirsiniz.
                    </small>
                </div>

                <div id="locationField" style="margin-bottom: 20px;">
                    <label
                        style="display: block; font-size: 0.9rem; font-weight: 500; margin-bottom: 8px;">{{ __('Evrakın Konumu (Opsiyonel)') }}</label>
                    <input type="text" name="location_details" class="form-control"
                        style="width: 100%; padding: 10px; border: 1px solid var(--border-color); border-radius: 6px;"
                        placeholder="Örn: Arşiv B, Dolap 4">
                </div>

                <div style="margin-bottom: 25px;">
                    <label
                        style="display: block; font-size: 0.9rem; font-weight: 500; margin-bottom: 8px;">{{ __('Açıklama / Not') }}
                        <span style="color: var(--danger-color);">*</span></label>
                    <textarea name="comment" class="form-control" rows="3" required
                        style="width: 100%; padding: 10px; border: 1px solid var(--border-color); border-radius: 6px; font-family: inherit;"
                        placeholder="{{ __('Zorunlu açıklama giriniz...') }}"></textarea>
                </div>

                <button type="submit" id="physicalSubmitBtn" class="btn btn-primary"
                    style="width: 100%; padding: 12px; justify-content: center; font-size: 1rem;">
                    {{ __('İşlemi Tamamla') }}
                </button>
            </form>
        </div>
    </div>

    {{-- FAZ 3: YAŞAM DÖNGÜSÜ MODALLARI (Force Unlock, ISO Rollback, Obsolete/Arşiv, Çok Adımlı Onay Akışı) --}}
    @include('documents.partials.lifecycle-modals')

    {{-- YENİ EKLER İÇİN TOPLU / TEKLİ DOSYA YÜKLEME MODALI --}}
    <div id="uploadAttachmentModal" class="modal-overlay"
        style="display: none; position: fixed; inset: 0; background: rgba(15, 23, 42, 0.55); backdrop-filter: blur(2px); z-index: 1000; justify-content: center; align-items: center; padding: 16px;">
        <div class="modal-content"
            style="background: #fff; padding: 26px 28px; border-radius: 14px; width: 100%; max-width: 660px; max-height: 90vh; overflow-y: auto; box-shadow: 0 25px 50px -12px rgba(0,0,0,0.25);">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 14px;">
                <div>
                    <h2 style="font-size: 1.2rem; margin: 0; display: flex; align-items: center; gap: 8px;">
                        <i data-lucide="paperclip" style="width: 20px; color: var(--primary-color);"></i>
                        {{ __('Yeni Ek Belge Yükle (Tekli / Toplu)') }}
                    </h2>
                    <div style="font-size: 0.78rem; color: #64748b; margin-top: 2px;">
                        {{ __('Tek bir dosya veya birden fazla ek dosyayı aynı anda sürükleyip başlık/açıklamalarını düzenleyerek yükleyebilirsiniz.') }}
                    </div>
                </div>
                <button type="button" class="close-modal attachment-close"
                    style="background: none; border: none; font-size: 1.5rem; cursor: pointer; color: var(--text-muted);">&times;</button>
            </div>

            <div id="attUploadError"
                style="display: none; margin-bottom: 14px; padding: 10px 13px; border-radius: 8px; background: #fef2f2; border: 1px solid #fecaca; color: #b91c1c; font-size: 0.84rem; font-weight: 600;"></div>

            <form id="uploadAttachmentForm" action="{{ route('documents.document-attachments.store', $document->id) }}"
                method="POST" enctype="multipart/form-data">
                @csrf

                <div style="margin-bottom: 16px;">
                    <label style="display: block; font-size: 0.86rem; font-weight: 600; margin-bottom: 6px;">
                        {{ __('Ek Dosyalar') }} <span style="color: var(--danger-color);">*</span>
                    </label>
                    <div id="attMultiDropzone"
                        style="position: relative; width: 100%; padding: 22px 16px; background: #f8fafc; border: 2px dashed #93c5fd; border-radius: 10px; text-align: center; cursor: pointer; transition: all 0.2s;">
                        <input type="file" id="attachmentFile" multiple
                            style="position: absolute; inset: 0; width: 100%; height: 100%; opacity: 0; cursor: pointer; z-index: 2;">
                        <div style="display: flex; flex-direction: column; align-items: center; gap: 6px; pointer-events: none;">
                            <i data-lucide="upload-cloud" style="width: 28px; height: 28px; color: var(--accent-color);"></i>
                            <div style="font-size: 0.92rem; font-weight: 700; color: #1e293b;">
                                {{ __('Dosyaları buraya sürükleyin veya seçmek için tıklayın') }}
                            </div>
                            <div style="font-size: 0.76rem; color: #64748b;">
                                {{ __('Birden fazla dosya seçebilirsiniz (Maks. 30 dosya • Belgeler: :docMax MB / Videolar (MP4, WebM, MOV vb.): :vidMax MB • PDF, Word, Excel, UYAP .udf, Görsel, Video, ZIP/RAR)', ['docMax' => config('dms.uploads.max_single_file_size', 20), 'vidMax' => config('dms.uploads.max_video_file_size', 200)]) }}
                            </div>
                        </div>
                    </div>
                </div>

                {{-- Seçilen Ek Dosyalar Listesi --}}
                <div id="attEntriesContainer" style="display: none; flex-direction: column; gap: 10px; margin-bottom: 16px; max-height: 290px; overflow-y: auto; padding-right: 4px;"></div>

                <div style="margin-bottom: 18px;">
                    <label style="display: block; font-size: 0.84rem; font-weight: 600; margin-bottom: 5px; color: #475569;">
                        {{ __('Ortak Açıklama (Opsiyonel)') }}
                    </label>
                    <textarea id="attCommonDescription" name="description" class="form-control" rows="2"
                        placeholder="{{ __('Satır bazında açıklama girilmeyen dosyalara otomatik uygulanır...') }}"
                        style="width: 100%; padding: 9px 10px; border-radius: 7px; border: 1px solid #cbd5e1; font-size: 0.85rem;"></textarea>
                </div>

                <button type="submit" id="attachmentSubmitBtn" class="btn btn-primary"
                    style="width: 100%; padding: 12px; justify-content: center; font-size: 0.98rem; display: flex; align-items: center; gap: 8px;">
                    <i data-lucide="upload" style="width: 18px;"></i>
                    <span id="attachmentSubmitText">{{ __('Ek Belgeleri Sisteme Yükle') }}</span>
                </button>
            </form>
        </div>
    </div>
    {{-- DIŞ PAYDAŞ PAYLAŞIM MODALI --}}
    <div id="shareExternalModal" class="modal-overlay"
        style="display: none; position: fixed; inset: 0; background: rgba(0,0,0,0.5); z-index: 1000; justify-content: center; align-items: center;">
        <div class="modal-content"
            style="background: #fff; padding: 30px; border-radius: 12px; width: 100%; max-width: 550px; box-shadow: 0 20px 25px -5px rgba(0,0,0,0.1);">

            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
                <h2 style="font-size: 1.25rem; display: flex; align-items: center; gap: 8px;">
                    <i data-lucide="send" style="color: var(--primary-color);"></i> {{ __('Doküman Bildirimi') }}
                </h2>
                <button type="button" class="close-modal share-close"
                    style="background: none; border: none; font-size: 1.5rem; cursor: pointer; color: var(--text-muted);">&times;</button>
            </div>

            <div class="alert alert-info"
                style="font-size: 0.85rem; margin-bottom: 20px; background: #e0f2fe; color: #0369a1; border: 1px solid #bae6fd; padding: 12px; border-radius: 6px;">
                <i data-lucide="info" style="width: 16px; vertical-align: middle;"></i>
                {{ __('Ana belge ve sekmelerden yüklediğiniz tüm ek belgeler, alıcıya tek bir bağlantı üzerinden iletilecektir.') }}
            </div>

            <form action="{{ route('documents.share', $document->id) }}" method="POST">
                @csrf
                <div style="margin-bottom: 20px;">
                    <label style="display: block; font-size: 0.9rem; font-weight: 500; margin-bottom: 8px;">
                        {{ __('Alıcı E-Posta Adresleri') }} <span style="color: var(--danger-color);">*</span>
                    </label>
                    <select id="externalEmailsSelect" name="external_emails[]" multiple required
                        placeholder="{{ __('E-posta yazıp Enter\'a basın...') }}" style="width: 100%;"></select>
                </div>

                <div style="margin-bottom: 18px;">
                    <label style="display: block; font-size: 0.9rem; font-weight: 500; margin-bottom: 8px;">
                        {{ __('Dokümana Karşı Tarafın Erişim Geçerlilik Tarihi') }}
                    </label>
                    <input type="datetime-local" name="external_expires_at" class="form-control"
                        style="width: 100%; padding: 10px; border: 1px solid var(--border-color); border-radius: 6px;">
                    <small
                        style="color: var(--text-muted); font-size: 0.75rem;">{{ __('Boş bırakırsanız erişim bağlantısı süresiz geçerli olur.') }}</small>
                </div>

                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-bottom: 18px;">
                    <div>
                        <label style="display: block; font-size: 0.85rem; font-weight: 600; margin-bottom: 6px;">
                            🔒 {{ __('Erişim PIN Kodu (Opsiyonel)') }}
                        </label>
                        <div style="display: flex; gap: 6px;">
                            <input type="text" id="externalPinInput" name="external_pin" minlength="4" maxlength="12"
                                placeholder="{{ __('4-12 karakter') }}" class="form-control"
                                style="flex: 1; padding: 9px 10px; border: 1px solid var(--border-color); border-radius: 6px;">
                            <button type="button"
                                onclick="document.getElementById('externalPinInput').value = String(Math.floor(100000 + Math.random() * 900000));"
                                class="btn btn-sm btn-outline-primary" title="{{ __('Rastgele 6 haneli PIN üret') }}"
                                style="white-space: nowrap; padding: 0 10px;">
                                {{ __('Üret') }}
                            </button>
                        </div>
                        <small style="color: var(--text-muted); font-size: 0.72rem;">{{ __('E-postada paylaşılmaz; alıcıya ayrı kanaldan iletin.') }}</small>
                    </div>

                    <div>
                        <label style="display: block; font-size: 0.85rem; font-weight: 600; margin-bottom: 6px;">
                            👁️ {{ __('Maks. Görüntüleme Limiti') }}
                        </label>
                        <input type="number" name="external_max_views" min="1" max="1000" placeholder="{{ __('Sınırsız') }}"
                            class="form-control"
                            style="width: 100%; padding: 9px 10px; border: 1px solid var(--border-color); border-radius: 6px;">
                        <small style="color: var(--text-muted); font-size: 0.72rem;">{{ __('Boş bırakırsanız sınırsız açılabilir.') }}</small>
                    </div>
                </div>

                <div style="margin-bottom: 22px;">
                    <label style="display: block; font-size: 0.9rem; font-weight: 500; margin-bottom: 8px;">
                        {{ __('Ekstra Paylaşım Notu (Opsiyonel)') }}
                    </label>
                    <textarea name="external_note" rows="3" class="form-control"
                        style="width: 100%; padding: 10px; border: 1px solid var(--border-color); border-radius: 6px; font-family: inherit;"
                        placeholder="{{ __('Alıcıya iletilmek üzere özel bir not ekleyebilirsiniz...') }}"></textarea>
                </div>

                <button type="submit" class="btn btn-primary"
                    style="width: 100%; padding: 12px; justify-content: center; font-size: 1rem;">
                    <i data-lucide="mail" style="width: 18px;"></i> {{ __('Bağlantıyı Gönder') }}
                </button>
            </form>
        </div>
    </div>
    {{-- VERSİYON (REVİZYON) DÜZENLEME MODALI --}}
    <div id="editVersionModal" class="modal-overlay"
        style="display: none; position: fixed; inset: 0; background: rgba(0,0,0,0.5); z-index: 1000; justify-content: center; align-items: center;">
        <div class="modal-content"
            style="background: #fff; padding: 30px; border-radius: 12px; width: 100%; max-width: 520px; box-shadow: 0 20px 25px -5px rgba(0,0,0,0.1);">

            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 18px;">
                <h2 id="editVersionModalTitle" style="font-size: 1.25rem; margin: 0;">{{ __('Revizyonu Düzenle') }}</h2>
                <button type="button" class="close-modal version-close" onclick="closeVersionModal()"
                    style="background: none; border: none; font-size: 1.5rem; cursor: pointer; color: var(--text-muted);">&times;</button>
            </div>

            <form id="editVersionForm" method="POST" enctype="multipart/form-data">
                @csrf
                @method('PUT')

                <div class="alert alert-warning"
                    style="font-size: 0.84rem; margin-bottom: 15px; padding: 10px 12px; border-radius: 6px; background: #fffbeb; border-left: 4px solid #f59e0b; color: #92400e;">
                    <i data-lucide="info" style="width: 14px; vertical-align: middle;"></i>
                    {{ __('Not: Bu revizyonun versiyon numarasını, revizyon açıklamasını veya fiziksel dosyasını güncelleyebilirsiniz. Dosyayı değiştirmeyecekseniz dosya alanını boş bırakın.') }}
                </div>

                <div id="editVersionCurrentFileBox"
                    style="display: none; margin-bottom: 15px; padding: 8px 12px; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 6px; font-size: 0.83rem; color: #334155;">
                    <strong>{{ __('Mevcut Dosya:') }}</strong> <span id="editVersionCurrentFileName"></span>
                </div>

                <div style="margin-bottom: 16px;">
                    <label style="display: block; font-size: 0.88rem; font-weight: 600; margin-bottom: 6px;">
                        {{ __('Versiyon Numarası') }}
                    </label>
                    <input type="text" name="version_number" id="editVersionNumber" class="form-control"
                        placeholder="Örn: 1.0, 1.1, 2.0"
                        style="width: 100%; padding: 10px 12px; border: 1px solid var(--border-color); border-radius: 6px; font-weight: 600;">
                </div>

                <div style="margin-bottom: 16px;">
                    <label
                        style="display: block; font-size: 0.88rem; font-weight: 600; margin-bottom: 6px;">{{ __('Yeni Fiziksel Dosya (Opsiyonel)') }}</label>
                    <input type="file" name="file" id="editVersionFileInput" class="form-control"
                        style="width: 100%; padding: 10px; border: 1px solid var(--border-color); border-radius: 6px;">
                </div>

                <div style="margin-bottom: 22px;">
                    <label
                        style="display: block; font-size: 0.88rem; font-weight: 600; margin-bottom: 6px;">{{ __('Revizyon Nedeni / Değişiklik Özeti') }}</label>
                    <textarea name="revision_reason" id="editVersionReason" rows="3"
                        style="width: 100%; padding: 12px; border: 1px solid var(--border-color); border-radius: 6px; font-family: inherit;"
                        placeholder="{{ __('Bu versiyonda neler değişti?') }}"></textarea>
                </div>

                <button type="submit" class="btn btn-warning"
                    style="width: 100%; padding: 12px; justify-content: center; font-size: 1rem; color: #fff; font-weight: 600;">
                    <i data-lucide="save" style="width: 18px;"></i> {{ __('Revizyon Değişikliklerini Kaydet') }}
                </button>
            </form>
        </div>
    </div>
    {{-- EK BELGE DÜZENLEME (BAŞLIK, AÇIKLAMA, VERSİYON, FİZİKSEL DOSYA) MODALI --}}
    <div id="editAttachmentModal" class="modal-overlay"
        style="display: none; position: fixed; inset: 0; background: rgba(15, 23, 42, 0.55); backdrop-filter: blur(2px); z-index: 1000; justify-content: center; align-items: center; padding: 16px;">
        <div class="modal-content"
            style="background: #fff; padding: 26px 28px; border-radius: 14px; width: 100%; max-width: 540px; max-height: 90vh; overflow-y: auto; box-shadow: 0 25px 50px -12px rgba(0,0,0,0.25);">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px;">
                <h2 style="font-size: 1.2rem; margin: 0; display: flex; align-items: center; gap: 8px;">
                    <i data-lucide="edit-3" style="width: 20px; color: var(--primary-color);"></i>
                    {{ __('Ek Belgeyi Düzenle') }}
                </h2>
                <button type="button" class="close-modal" onclick="closeAttachmentModals()"
                    style="background: none; border: none; font-size: 1.5rem; cursor: pointer; color: var(--text-muted);">&times;</button>
            </div>
            <form id="editAttachmentForm" method="POST" enctype="multipart/form-data"
                onsubmit="sessionStorage.setItem('dms_reopen_tab', 'tab-attachments');">
                @csrf @method('PUT')

                <div style="margin-bottom: 14px;">
                    <label style="display: block; font-size: 0.86rem; font-weight: 600; margin-bottom: 5px;">
                        {{ __('Ek Belge Başlığı / Adı') }} <span class="text-danger">*</span>
                    </label>
                    <input type="text" name="title" id="editAttTitle" class="form-control" required
                        style="width: 100%; padding: 9px 11px; border: 1px solid #cbd5e1; border-radius: 7px;">
                </div>

                <div style="margin-bottom: 14px;">
                    <label style="display: block; font-size: 0.86rem; font-weight: 600; margin-bottom: 5px;">
                        {{ __('Açıklama (Opsiyonel)') }}
                    </label>
                    <textarea name="description" id="editAttDesc" class="form-control" rows="2"
                        placeholder="{{ __('Ek belge hakkında kısa açıklama...') }}"
                        style="width: 100%; padding: 9px 11px; border: 1px solid #cbd5e1; border-radius: 7px;"></textarea>
                </div>

                <div style="display: grid; grid-template-columns: 160px 1fr; gap: 12px; margin-bottom: 14px;">
                    <div>
                        <label style="display: block; font-size: 0.84rem; font-weight: 600; margin-bottom: 5px;">
                            {{ __('Aktif Versiyon No') }}
                        </label>
                        <input type="text" name="version_number" id="editAttVersion" class="form-control"
                            placeholder="Örn: 1, 2, 1.1"
                            style="width: 100%; padding: 9px 11px; border: 1px solid #cbd5e1; border-radius: 7px; font-weight: 600;">
                    </div>
                    <div>
                        <label style="display: block; font-size: 0.84rem; font-weight: 600; margin-bottom: 5px;">
                            {{ __('Mevcut Dosya') }}
                        </label>
                        <div id="editAttCurrentFile"
                            style="padding: 9px 11px; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 7px; font-size: 0.82rem; color: #334155; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">
                            -
                        </div>
                    </div>
                </div>

                <div style="margin-bottom: 20px;">
                    <label style="display: block; font-size: 0.86rem; font-weight: 600; margin-bottom: 5px;">
                        {{ __('Fiziksel Dosyayı Değiştir (Opsiyonel)') }}
                    </label>
                    <input type="file" name="file" id="editAttFileInput" class="form-control"
                        style="width: 100%; padding: 8px 10px; border: 1px solid #cbd5e1; border-radius: 7px;">
                    <small style="display: block; margin-top: 4px; font-size: 0.74rem; color: #64748b;">
                        {{ __('Mevcut dosyayı korumak istiyorsanız boş bırakın. Yeni revizyon eklemek yerine mevcut aktif dosyanın üzerine yazar.') }}
                    </small>
                </div>

                <button type="submit" class="btn btn-primary"
                    style="width: 100%; padding: 12px; justify-content: center; display: flex; align-items: center; gap: 7px; font-weight: 600;">
                    <i data-lucide="save" style="width: 17px;"></i> {{ __('Değişiklikleri Kaydet') }}
                </button>
            </form>
        </div>
    </div>

    {{-- EK BELGE CHECK-IN (TEKLİ / TOPLU YENİ VERSİYON) MODALI --}}
    <div id="checkinAttachmentModal" class="modal-overlay"
        style="display: none; position: fixed; inset: 0; background: rgba(15, 23, 42, 0.55); backdrop-filter: blur(2px); z-index: 1000; justify-content: center; align-items: center; padding: 16px;">
        <div class="modal-content"
            style="background: #fff; padding: 26px 28px; border-radius: 14px; width: 100%; max-width: 640px; max-height: 90vh; overflow-y: auto; box-shadow: 0 25px 50px -12px rgba(0,0,0,0.25);">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 14px;">
                <div>
                    <h2 style="font-size: 1.2rem; margin: 0;">{{ __('Ek Belge İçin Yeni Versiyon (Tekli / Toplu)') }}</h2>
                    <div id="checkinAttachmentSubtitle" style="font-size: 0.8rem; font-weight: 600; color: #2563eb; margin-top: 2px;"></div>
                </div>
                <button type="button" class="close-modal" onclick="closeAttachmentModals()"
                    style="background: none; border: none; font-size: 1.5rem; cursor: pointer; color: var(--text-muted);">&times;</button>
            </div>

            <div class="alert alert-info"
                style="font-size: 0.82rem; margin-bottom: 14px; padding: 10px 12px; border-radius: 7px; background: #e0f2fe; color: #0369a1; border: 1px solid #bae6fd;">
                <i data-lucide="info" style="width: 14px; vertical-align: middle;"></i>
                {{ __('Tek seferde bir veya birden fazla revizyon dosyası seçip her birinin revizyon numarasını belirleyebilirsiniz. En yüksek revizyon otomatik aktif sürüm olur.') }}
            </div>

            <div id="attCheckinError"
                style="display: none; margin-bottom: 12px; padding: 10px 13px; border-radius: 8px; background: #fef2f2; border: 1px solid #fecaca; color: #b91c1c; font-size: 0.84rem; font-weight: 600;"></div>

            <form id="checkinAttachmentForm" method="POST" enctype="multipart/form-data">
                @csrf
                <div style="margin-bottom: 14px;">
                    <label style="display: block; font-size: 0.86rem; font-weight: 600; margin-bottom: 6px;">
                        {{ __('Revizyon Dosyaları') }} <span style="color: var(--danger-color);">*</span>
                    </label>
                    <div style="position: relative; width: 100%; padding: 18px 14px; background: #f8fafc; border: 2px dashed #86efac; border-radius: 10px; text-align: center; cursor: pointer;">
                        <input type="file" id="attCheckinFileInput" multiple
                            style="position: absolute; inset: 0; width: 100%; height: 100%; opacity: 0; cursor: pointer; z-index: 2;">
                        <div style="pointer-events: none; font-size: 0.88rem; font-weight: 700; color: #166534;">
                            <i data-lucide="upload-cloud" style="width: 22px; vertical-align: middle; margin-right: 6px;"></i>
                            {{ __('Revizyon dosyalarını sürükleyin veya seçin (Tekli / Çoklu)') }}
                        </div>
                    </div>
                </div>

                <div id="attCheckinEntriesContainer" style="display: none; flex-direction: column; gap: 9px; margin-bottom: 14px; max-height: 250px; overflow-y: auto; padding-right: 4px;"></div>

                <div style="margin-bottom: 18px;">
                    <label style="display: block; font-size: 0.84rem; font-weight: 600; margin-bottom: 5px; color: #475569;">
                        {{ __('Ortak Revizyon Notu (Opsiyonel)') }}
                    </label>
                    <textarea id="attCheckinCommonReason" name="revision_reason" class="form-control" rows="2"
                        placeholder="{{ __('Örn: İmza eklendi...') }}"
                        style="width: 100%; padding: 9px 10px; border-radius: 7px; border: 1px solid #cbd5e1; font-size: 0.85rem;"></textarea>
                </div>

                <button type="submit" id="attCheckinSubmitBtn" class="btn btn-success"
                    style="width: 100%; padding: 12px; justify-content: center; display: flex; align-items: center; gap: 8px;">
                    <i data-lucide="upload-cloud" style="width: 18px;"></i>
                    <span id="attCheckinSubmitText">{{ __('Yeni Versiyon Olarak Yükle') }}</span>
                </button>
            </form>
        </div>
    </div>
    {{-- VERSİYON ÖNİZLEME MODALI (TEK MODAL - DİNAMİK İÇERİK) --}}
    <div id="previewVersionModal" class="modal-overlay"
        style="display: none; position: fixed; inset: 0; background: rgba(0,0,0,0.7); z-index: 9999; justify-content: center; align-items: center; padding: 20px;">
        <div class="modal-content"
            style="background: #fff; padding: 20px; border-radius: 12px; width: 100%; max-width: 1000px; height: 90vh; display: flex; flex-direction: column; box-shadow: 0 25px 50px -12px rgba(0,0,0,0.5);">

            <div
                style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px; padding-bottom: 10px; border-bottom: 1px solid var(--border-color);">
                <h2 style="font-size: 1.25rem; display: flex; align-items: center; gap: 8px;">
                    <i data-lucide="eye" style="color: var(--primary-color);"></i>
                    <span id="previewVersionTitle">{{ __('Versiyon Önizlemesi') }}</span>
                </h2>
                <button type="button" class="close-modal" onclick="closePreviewVersionModal()"
                    style="background: none; border: none; font-size: 1.5rem; cursor: pointer; color: var(--text-muted);">&times;</button>
            </div>

            {{-- Dinamik JS İçeriği Buraya Basılacak --}}
            <div id="previewVersionContent"
                style="flex: 1; background: #f8fafc; border-radius: 8px; border: 1px solid var(--border-color); overflow: hidden; display: flex; align-items: center; justify-content: center;">
            </div>
        </div>
    </div>

    {{-- DİFF VIEWER MODAL (GELİŞMİŞ SÜRÜM KARŞILAŞTIRMA) --}}
    @php
        $modalCompareVersions = $document->versions
            ->filter(function ($v) use ($pendingVersion, $canViewPendingVersion) {
                $vIsPending = !empty($pendingVersion) && $v->id === $pendingVersion->id && !$v->is_current;
                return !($vIsPending && empty($canViewPendingVersion));
            })
            ->sort(fn($a, $b) => version_compare((string) $b->version_number, (string) $a->version_number) ?: ($b->id <=> $a->id))
            ->values();
    @endphp
    <div id="diffViewerModal" class="modal-overlay"
        style="display: none; position: fixed; inset: 0; background: rgba(15, 23, 42, 0.85); z-index: 9999; justify-content: center; align-items: center; padding: 16px;"
        onclick="if (event.target === this) closeDiffModal();">
        <div class="modal-content"
            style="background: #fff; padding: 0; border-radius: 12px; width: 100%; height: 100%; max-width: 1640px; display: flex; flex-direction: column; box-shadow: 0 25px 50px -12px rgba(0,0,0,0.5); overflow: hidden; position: relative;">

            {{-- 1. ÜST BAŞLIK + SÜRÜM SEÇİCİ + MOD GEÇİŞİ --}}
            <div class="modal-header flex-between"
                style="padding: 14px 20px; border-bottom: 1px solid var(--border-color); background: #f8fafc; gap: 12px; flex-wrap: wrap;">
                <div style="display: flex; align-items: center; gap: 10px;">
                    <i data-lucide="git-compare" style="width: 22px; height: 22px; color: var(--primary-color);"></i>
                    <div>
                        <h3 style="margin: 0; font-size: 1.1rem; color: var(--primary-color); line-height: 1.2;">
                            {{ __('Versiyon Karşılaştırma') }}
                        </h3>
                        <div id="diffHeaderSubtitle" style="font-size: 0.78rem; color: var(--text-muted); margin-top: 2px;">
                            {{ $document->document_number }} · {{ \Illuminate\Support\Str::limit($document->title, 50) }}
                        </div>
                    </div>
                </div>

                {{-- Modal İçi Hızlı Sürüm Değiştirici --}}
                @if ($modalCompareVersions->count() > 1)
                    <div style="display: flex; align-items: center; gap: 6px; background: #fff; padding: 5px 8px; border: 1px solid var(--border-color); border-radius: 8px; flex-wrap: wrap;">
                        <select id="diffModalSelectOld"
                            style="font-size: 0.8rem; padding: 4px 8px; height: 30px; border-radius: 6px; border: 1px solid #cbd5e1; background: #fff; color: var(--text-color);">
                            @foreach ($modalCompareVersions as $mv)
                                <option value="{{ $mv->id }}">v{{ $mv->version_number }}{{ $mv->is_current ? ' (Güncel)' : '' }}</option>
                            @endforeach
                        </select>
                        <span style="font-size: 0.85rem; color: var(--text-muted); font-weight: 700;">↔</span>
                        <select id="diffModalSelectNew"
                            style="font-size: 0.8rem; padding: 4px 8px; height: 30px; border-radius: 6px; border: 1px solid #cbd5e1; background: #fff; color: var(--text-color);">
                            @foreach ($modalCompareVersions as $mv)
                                <option value="{{ $mv->id }}">v{{ $mv->version_number }}{{ $mv->is_current ? ' (Güncel)' : '' }}</option>
                            @endforeach
                        </select>
                        <button type="button" class="btn btn-sm btn-primary" onclick="applyModalVersionCompare()"
                            style="height: 30px; padding: 0 10px; font-size: 0.78rem; display: inline-flex; align-items: center; gap: 4px;">
                            <i data-lucide="refresh-cw" style="width: 13px;"></i> {{ __('Kıyasla') }}
                        </button>
                    </div>
                @endif

                <div style="display: flex; align-items: center; gap: 12px;">
                    <div class="btn-group" role="group"
                        style="display: flex; gap: 4px; background: #e2e8f0; padding: 3px; border-radius: 8px;">
                        <button type="button" id="btnDiffText" class="btn btn-sm btn-primary" onclick="switchDiffMode('text')"
                            style="border: none; border-radius: 6px; padding: 6px 14px; font-size: 0.82rem; display: inline-flex; align-items: center; gap: 6px;">
                            <i data-lucide="file-text" style="width: 15px;"></i> {{ __('Metin Modu') }}
                        </button>
                        <button type="button" id="btnDiffVisual" class="btn btn-sm btn-outline-secondary" onclick="switchDiffMode('visual')"
                            style="border: none; border-radius: 6px; padding: 6px 14px; font-size: 0.82rem; color: #475569; display: inline-flex; align-items: center; gap: 6px;">
                            <i data-lucide="image" style="width: 15px;"></i> {{ __('Görsel Mod') }}
                        </button>
                    </div>
                    <button type="button" onclick="closeDiffModal()" title="{{ __('Kapat (ESC)') }}"
                        style="background: none; border: none; font-size: 1.6rem; line-height: 1; cursor: pointer; color: var(--text-muted); padding: 2px 6px;">&times;</button>
                </div>
            </div>

            {{-- 2. ÖZET İSTATİSTİK VE SÜRÜM BİLGİ ŞERİDİ --}}
            <div id="diffSummaryBar"
                style="display: none; padding: 10px 20px; border-bottom: 1px solid var(--border-color); background: #fff; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap; font-size: 0.82rem;">
                <div id="diffVersionMetaSummary" style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;"></div>
                <div id="diffStatsSummary" style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;"></div>
            </div>

            {{-- 3A. METİN MODU ARAÇ ÇUBUĞU --}}
            <div id="diffToolbarText"
                style="display: none; padding: 8px 20px; border-bottom: 1px solid var(--border-color); background: #f8fafc; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap;">
                <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
                    <div style="display: inline-flex; gap: 3px; background: #e2e8f0; padding: 3px; border-radius: 6px;">
                        <button type="button" id="btnScopeChanges" onclick="setDiffTextScope('changes')"
                            class="btn btn-sm btn-primary" style="border: none; border-radius: 4px; padding: 4px 10px; font-size: 0.78rem;">
                            {{ __('Sadece Değişiklikler') }}
                        </button>
                        <button type="button" id="btnScopeAll" onclick="setDiffTextScope('all')"
                            class="btn btn-sm btn-outline-secondary" style="border: none; border-radius: 4px; padding: 4px 10px; font-size: 0.78rem; color: #475569; background: transparent;">
                            {{ __('Tüm Metin') }}
                        </button>
                    </div>

                    <div style="display: inline-flex; gap: 3px; background: #e2e8f0; padding: 3px; border-radius: 6px;">
                        <button type="button" id="btnLayoutSide" onclick="setDiffTextLayout('side-by-side')"
                            class="btn btn-sm btn-primary" style="border: none; border-radius: 4px; padding: 4px 10px; font-size: 0.78rem;">
                            {{ __('Yan Yana') }}
                        </button>
                        <button type="button" id="btnLayoutLine" onclick="setDiffTextLayout('line-by-line')"
                            class="btn btn-sm btn-outline-secondary" style="border: none; border-radius: 4px; padding: 4px 10px; font-size: 0.78rem; color: #475569; background: transparent;">
                            {{ __('Tek Sütun') }}
                        </button>
                    </div>
                </div>

                <div id="diffNavControls" style="display: none; align-items: center; gap: 6px;">
                    <button type="button" class="btn btn-sm btn-outline-secondary" onclick="navigateDiffBlock(-1)"
                        style="padding: 4px 10px; font-size: 0.78rem; background: #fff;">
                        ↑ {{ __('Önceki Fark') }}
                    </button>
                    <span id="diffNavCounter" style="font-size: 0.8rem; font-weight: 600; color: var(--text-color); min-width: 58px; text-align: center;">0 / 0</span>
                    <button type="button" class="btn btn-sm btn-outline-secondary" onclick="navigateDiffBlock(1)"
                        style="padding: 4px 10px; font-size: 0.78rem; background: #fff;">
                        ↓ {{ __('Sonraki Fark') }}
                    </button>
                </div>
            </div>

            {{-- 3B. GÖRSEL MOD ARAÇ ÇUBUĞU (ÇOK SAYFALI PDF + ZOOM + RESEMBLE OVERLAY) --}}
            <div id="diffToolbarVisual"
                style="display: none; padding: 10px 20px; border-bottom: 1px solid var(--border-color); background: #fff; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap; box-shadow: 0 2px 4px rgba(0,0,0,0.02); z-index: 10;">
                {{-- Çok Sayfalı PDF Sayfalama --}}
                <div id="visualPageControls" style="display: none; align-items: center; gap: 8px; flex-wrap: wrap;">
                    <button type="button" id="btnVisualPrevPage" class="btn btn-sm btn-outline-secondary" onclick="changeVisualPage(-1)"
                        style="padding: 5px 10px; font-size: 0.8rem;">
                        ← {{ __('Önceki') }}
                    </button>
                    <select id="visualPageSelect" onchange="goToVisualPage(parseInt(this.value, 10))"
                        style="font-size: 0.8rem; padding: 4px 8px; height: 31px; border-radius: 6px; border: 1px solid #cbd5e1; background: #fff;"></select>
                    <button type="button" id="btnVisualNextPage" class="btn btn-sm btn-outline-secondary" onclick="changeVisualPage(1)"
                        style="padding: 5px 10px; font-size: 0.8rem;">
                        {{ __('Sonraki') }} →
                    </button>
                    <span id="visualPageMismatchBadge"
                        style="display: none; background: #fef3c7; color: #92400e; border: 1px solid #fde68a; padding: 4px 10px; border-radius: 999px; font-size: 0.76rem; font-weight: 600;"></span>
                </div>

                {{-- Orta: Fark İşaretleme & Yüzde --}}
                <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
                    <span id="visualMismatchBadge"
                        style="display: none; padding: 5px 12px; border-radius: 999px; font-size: 0.8rem; font-weight: 600;"></span>
                    <button type="button" id="btnToggleVisualDiff" class="btn btn-sm btn-primary" onclick="toggleVisualOverlay()"
                        style="display: none; transition: all 0.2s; align-items: center; gap: 6px; padding: 6px 14px;">
                        <i data-lucide="layers" style="width: 16px;"></i> <span id="toggleVisualText">{{ __('Farkları İşaretle') }}</span>
                    </button>
                </div>

                {{-- Sağ: Yakınlaştırma --}}
                <div id="visualZoomControls" style="display: none; align-items: center; gap: 4px;">
                    <button type="button" class="btn btn-sm btn-outline-secondary" onclick="adjustVisualZoom(-20)" style="padding: 4px 9px; font-size: 0.82rem;">−</button>
                    <span id="visualZoomLabel" style="font-size: 0.78rem; font-weight: 600; min-width: 48px; text-align: center;">100%</span>
                    <button type="button" class="btn btn-sm btn-outline-secondary" onclick="adjustVisualZoom(20)" style="padding: 4px 9px; font-size: 0.82rem;">+</button>
                    <button type="button" class="btn btn-sm btn-outline-secondary" onclick="resetVisualZoom()" style="padding: 4px 9px; font-size: 0.76rem;">{{ __('Sığdır') }}</button>
                </div>
            </div>

            <div id="diffLoadingSpinner"
                style="display: none; position: absolute; inset: 0; background: rgba(255,255,255,0.85); z-index: 50; align-items: center; justify-content: center; flex-direction: column; gap: 14px;">
                <i data-lucide="loader" class="spin" style="width: 44px; height: 44px; color: var(--primary-color); animation: spin 1s linear infinite;"></i>
                <span id="diffLoadingText" style="font-weight: 600; color: var(--text-color); font-size: 1rem;">{{ __('Karşılaştırma İşleniyor...') }}</span>
            </div>

            <div class="modal-body" style="flex: 1; overflow: hidden; padding: 0; background: #f1f5f9; position: relative;">
                {{-- TEXT DIFF CONTAINER --}}
                <div id="diffTextContainer" style="height: 100%; overflow: auto; padding: 16px 20px; background: #fff;"></div>

                {{-- VISUAL DIFF CONTAINER --}}
                <div id="diffVisualContainer" style="display: none; height: 100%; flex-direction: column;">
                    <div id="visualDiffError"
                        style="display: none; color: #991b1b; padding: 16px 20px; text-align: center; background: #fef2f2; margin: 20px; border-radius: 8px; border: 1px solid #fecaca; font-size: 0.92rem;"></div>
                    <div id="visualDiffSplitPane" style="flex: 1; display: flex; gap: 2px; overflow: hidden; height: 100%; background: var(--border-color);">
                        <!-- Left Side: Old -->
                        <div style="flex: 1; display: flex; flex-direction: column; background: #fff; overflow: hidden;">
                            <div id="visualOldHeader"
                                style="background: #f8fafc; padding: 10px 14px; border-bottom: 1px solid var(--border-color); text-align: center; font-weight: 600; font-size: 0.85rem; color: var(--text-color); z-index: 10;">
                                {{ __('Eski Versiyon') }}
                            </div>
                            <div id="visualDiffOld" style="flex: 1; overflow: auto; padding: 20px; text-align: center; background: #e2e8f0;">
                                <div id="visualDiffOldContent" style="display: inline-block; position: relative; transition: width 0.15s ease;"></div>
                            </div>
                        </div>
                        <!-- Right Side: New -->
                        <div style="flex: 1; display: flex; flex-direction: column; background: #fff; overflow: hidden;">
                            <div id="visualNewHeader"
                                style="background: #f8fafc; padding: 10px 14px; border-bottom: 1px solid var(--border-color); text-align: center; font-weight: 600; font-size: 0.85rem; color: var(--success-color); z-index: 10;">
                                {{ __('Güncel Versiyon') }}
                            </div>
                            <div id="visualDiffNew" style="flex: 1; overflow: auto; padding: 20px; text-align: center; background: #e2e8f0;">
                                <div id="visualDiffNewContent" style="display: inline-block; position: relative; transition: width 0.15s ease;"></div>
                            </div>
                        </div>
                    </div>
                    <canvas id="pdfCanvasOld" style="display: none;"></canvas>
                    <canvas id="pdfCanvasNew" style="display: none;"></canvas>
                </div>
            </div>
        </div>
    </div>

    {{-- ISO 10013 Md. 4.3.4 — GÖZDEN GEÇİRİLDİ (DEĞİŞİKLİK YOK) ONAY MODALI --}}
    @can('update', $document)
        @if ($document->status !== 'archived')
            <div id="isoReviewConfirmModal" class="modal-overlay"
                style="display: none; position: fixed; inset: 0; background: rgba(15, 23, 42, 0.65); z-index: 10035; justify-content: center; align-items: center; padding: 18px; backdrop-filter: blur(3px);"
                onclick="if (event.target === this) this.style.display='none';">
                <div class="modal-content"
                    style="background: #fff; padding: 0; border-radius: 14px; width: 100%; max-width: 500px; overflow: hidden; box-shadow: 0 25px 50px -12px rgba(0,0,0,0.35);">
                    <div style="padding: 16px 22px; background: linear-gradient(135deg, #166534, #16a34a); color: #fff; display: flex; align-items: center; justify-content: space-between;">
                        <div>
                            <div style="font-weight: 800; font-size: 1rem;">✓ {{ __('Gözden Geçirildi — Değişiklik Yok') }}</div>
                            <div style="font-size: 0.76rem; opacity: 0.9;">{{ $document->document_number }} · v{{ $document->currentVersion?->version_number ?? '1.0' }}</div>
                        </div>
                        <button type="button" onclick="document.getElementById('isoReviewConfirmModal').style.display='none'"
                            style="background: rgba(255,255,255,0.18); border: none; color: #fff; width: 30px; height: 30px; border-radius: 8px; font-size: 1.25rem; cursor: pointer;">&times;</button>
                    </div>
                    <form action="{{ route('documents.iso10013.review-confirm', $document->id) }}" method="POST" style="padding: 20px 22px;">
                        @csrf
                        <p style="margin: 0 0 14px 0; font-size: 0.84rem; color: #334155; line-height: 1.5;">
                            {{ __('Bu belgenin güncel içeriğini gözden geçirdiğinizi ve revizyon gerekmediğini onaylıyorsunuz. Sistem denetim izine kanıt kaydı ekler ve bir sonraki gözden geçirme tarihini otomatik olarak ileri alır.') }}
                        </p>
                        <div style="margin-bottom: 14px;">
                            <label style="display: block; font-size: 0.8rem; font-weight: 700; color: #0f172a; margin-bottom: 5px;">
                                {{ __('Bir Sonraki Gözden Geçirme Periyodu') }}
                            </label>
                            <select name="next_review_months" class="form-control" style="width: 100%; padding: 9px 11px; border: 1px solid #cbd5e1; border-radius: 7px;">
                                @php $defMonths = (int) ($document->review_period_months ?: 12); @endphp
                                <option value="6" {{ $defMonths === 6 ? 'selected' : '' }}>6 {{ __('Ay Sonra') }} ({{ now()->addMonths(6)->format('d.m.Y') }})</option>
                                <option value="12" {{ $defMonths === 12 ? 'selected' : '' }}>12 {{ __('Ay Sonra (ISO Önerilen)') }} ({{ now()->addMonths(12)->format('d.m.Y') }})</option>
                                <option value="24" {{ $defMonths === 24 ? 'selected' : '' }}>24 {{ __('Ay Sonra') }} ({{ now()->addMonths(24)->format('d.m.Y') }})</option>
                                <option value="36" {{ $defMonths === 36 ? 'selected' : '' }}>36 {{ __('Ay Sonra') }} ({{ now()->addMonths(36)->format('d.m.Y') }})</option>
                            </select>
                        </div>
                        <div style="margin-bottom: 18px;">
                            <label style="display: block; font-size: 0.8rem; font-weight: 700; color: #0f172a; margin-bottom: 5px;">
                                {{ __('Gözden Geçirme Notu (Opsiyonel)') }}
                            </label>
                            <textarea name="review_note" rows="2" class="form-control"
                                placeholder="{{ __('Örn: Yıllık kalite gözden geçirmesi yapıldı, içerik yürürlükteki süreçlerle tam uyumludur.') }}"
                                style="width: 100%; padding: 9px 11px; border: 1px solid #cbd5e1; border-radius: 7px; font-size: 0.84rem;"></textarea>
                        </div>
                        <div style="display: flex; justify-content: flex-end; gap: 10px;">
                            <button type="button" onclick="document.getElementById('isoReviewConfirmModal').style.display='none'" class="btn btn-outline-secondary btn-sm">
                                {{ __('Vazgeç') }}
                            </button>
                            <button type="submit" class="btn btn-success btn-sm" style="font-weight: 700;">
                                ✓ {{ __('Gözden Geçirmeyi Onayla') }}
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        @endif
    @endcan

    {{-- ISO 10013:2021 CANLI BELGE UYUMLULUK DENETİM MODALI --}}
    <div id="iso10013AuditModal" class="modal-overlay"
        style="display: none; position: fixed; inset: 0; background: rgba(15, 23, 42, 0.72); z-index: 10030; justify-content: center; align-items: center; padding: 18px; backdrop-filter: blur(3px);"
        onclick="if (event.target === this) this.style.display='none';">
        <div class="modal-content"
            style="background: #fff; padding: 0; border-radius: 14px; width: 100%; max-width: 960px; max-height: 90vh; display: flex; flex-direction: column; overflow: hidden; box-shadow: 0 25px 50px -12px rgba(0,0,0,0.4);">

            <div style="padding: 18px 24px; background: #1e3a8a; color: #fff; display: flex; align-items: center; justify-content: space-between; gap: 12px;">
                <div>
                    <h3 style="margin: 0; font-size: 1.12rem; display: flex; align-items: center; gap: 8px;">
                        <i data-lucide="shield-check" style="width: 21px;"></i>
                        {{ __('Çoklu ISO Belge Uyumluluk Denetimi') }}
                    </h3>
                    <div style="font-size: 0.78rem; opacity: 0.88; margin-top: 3px;">
                        {{ $document->document_number }} · {{ \Illuminate\Support\Str::limit($document->title, 70) }}
                    </div>
                </div>
                <button type="button" onclick="document.getElementById('iso10013AuditModal').style.display='none'"
                    style="background: rgba(255,255,255,0.16); border: none; color: #fff; width: 32px; height: 32px; border-radius: 8px; font-size: 1.35rem; cursor: pointer;">&times;</button>
            </div>

            <div id="isoAuditLoading" style="display: none; padding: 55px 24px; text-align: center;">
                <i data-lucide="loader" class="spin" style="width: 40px; height: 40px; color: var(--primary-color); animation: spin 1s linear infinite;"></i>
                <div style="margin-top: 12px; font-weight: 600; color: var(--text-color);">
                    {{ __('Belge üst verileri, dosya içeriği ve eşleşen tüm ISO standartları denetleniyor...') }}
                </div>
            </div>

            <div id="isoAuditBody" style="display: none; padding: 20px 24px; overflow-y: auto; flex: 1; background: #f8fafc;"></div>

            <div style="padding: 12px 24px; background: #fff; border-top: 1px solid var(--border-color); display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 10px;">
                <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                    <a href="{{ route('documents.iso10013.report', $document->id) }}" class="btn btn-sm btn-outline-danger"
                        style="display: inline-flex; align-items: center; gap: 6px; font-weight: 600;">
                        <i data-lucide="file-text" style="width: 15px;"></i> {{ __('Denetim Raporunu PDF İndir') }}
                    </a>
                    @can('update', $document)
                        <a href="{{ route('documents.edit', $document->id) }}" class="btn btn-sm btn-outline-primary"
                            style="display: inline-flex; align-items: center; gap: 6px; font-weight: 600;">
                            <i data-lucide="edit-3" style="width: 15px;"></i> {{ __('Belge Bilgilerini Düzenle') }}
                        </a>
                    @endcan
                    @if (auth()->user()->hasAnyRole(['Super Admin', 'Admin']) && auth()->user()->can('menu.settings'))
                        <a href="{{ route('admin.iso-standards.index') }}" class="btn btn-sm btn-outline-secondary"
                            style="display: inline-flex; align-items: center; gap: 6px; font-weight: 600;">
                            <i data-lucide="sliders-horizontal" style="width: 14px;"></i> {{ __('ISO Standartlarını Yönet') }}
                        </a>
                    @endif
                </div>
                <div style="display: flex; align-items: center; gap: 8px;">
                    <button type="button" onclick="runIso10013DeepAudit()" class="btn btn-sm btn-outline-secondary">
                        {{ __('Tekrar Kontrol Et') }}
                    </button>
                    <button type="button" onclick="document.getElementById('iso10013AuditModal').style.display='none'" class="btn btn-sm btn-primary">
                        {{ __('Kapat') }}
                    </button>
                </div>
            </div>
        </div>
    </div>

    {{-- TEBLİĞ / OKUDUM-ANLADIM HEDEF KİTLE ATAMA MODALI --}}
    @if (!empty($canManageAck) && in_array($document->status, ['published', 'approved'], true) && $document->currentVersion)
        @php
            $existingCamp = $ackSummary['campaign'] ?? null;
            $existingCfg = is_array($existingCamp?->target_config) ? $existingCamp->target_config : [];
            $campAllCompany = !empty($existingCfg['all_company']);
            $campDeptIds = array_map('intval', (array) ($existingCfg['department_ids'] ?? []));
            $campGroupIds = array_map('intval', (array) ($existingCfg['group_ids'] ?? []));
            $campUserIds = array_map('intval', (array) ($existingCfg['user_ids'] ?? []));
        @endphp
        <div id="ackCampaignModal"
            style="display: none; position: fixed; inset: 0; background: rgba(15, 23, 42, 0.62); backdrop-filter: blur(3px); z-index: 2200; align-items: center; justify-content: center; padding: 16px;"
            onclick="if (event.target === this) closeAckCampaignModal();">
            <div style="background: #fff; border-radius: 14px; width: 100%; max-width: 780px; max-height: 90vh; display: flex; flex-direction: column; overflow: hidden; box-shadow: 0 24px 55px rgba(15, 23, 42, 0.28);">
                <div style="padding: 16px 22px; background: linear-gradient(135deg, #f5f3ff, #eff6ff); border-bottom: 1px solid #e2e8f0; display: flex; justify-content: space-between; align-items: center;">
                    <div>
                        <h3 style="margin: 0; font-size: 1.08rem; font-weight: 800; color: #1e3a8a; display: flex; align-items: center; gap: 8px;">
                            🎯 {{ __('Tebliğ / Okudum–Anladım Hedef Kitlesi Tanımla') }}
                        </h3>
                        <div style="font-size: 0.77rem; color: #475569; margin-top: 2px;">
                            <strong>{{ $document->document_number }}</strong> (v{{ $document->currentVersion->version_number }}) — {{ $document->title }}
                        </div>
                    </div>
                    <button type="button" onclick="closeAckCampaignModal()" style="background: none; border: none; font-size: 1.5rem; color: #64748b; cursor: pointer; line-height: 1;">&times;</button>
                </div>

                <form method="POST" action="{{ route('documents.acknowledge.campaign', $document->id) }}" style="padding: 18px 22px; overflow-y: auto;">
                    @csrf

                    {{-- 1. TÜM ŞİRKET KISAYOLU --}}
                    <div style="background: #eff6ff; border: 1.5px solid #93c5fd; border-radius: 10px; padding: 11px 14px; margin-bottom: 14px;">
                        <label style="display: flex; align-items: center; gap: 9px; font-weight: 800; font-size: 0.86rem; color: #1e3a8a; cursor: pointer; margin: 0;">
                            <input type="checkbox" name="all_company" id="ackAllCompanyCb" value="1" {{ $campAllCompany ? 'checked' : '' }}
                                onchange="toggleAckGranularTargets()"
                                style="width: 18px; height: 18px; accent-color: #2563eb;">
                            🌍 {{ __('Tüm Şirket (Sistemdeki Tüm Aktif Personellere Tebliğ Et)') }}
                        </label>
                        <div style="font-size: 0.74rem; color: #475569; margin: 4px 0 0 27px;">
                            {{ __('İK yönetmelikleri, KVKK politikaları ve genel şirket duyuruları için seçebilirsiniz.') }}
                        </div>
                    </div>

                    {{-- 2. ÇOKLU DEPARTMAN / KULLANICI GRUBU / BİREYSEL PERSONEL --}}
                    <div id="ackGranularTargetsWrap" style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-bottom: 14px; {{ $campAllCompany ? 'opacity: 0.45; pointer-events: none;' : '' }}">
                        {{-- Departmanlar --}}
                        <div style="border: 1px solid #cbd5e1; border-radius: 10px; padding: 10px 12px; background: #f8fafc;">
                            <div style="font-size: 0.78rem; font-weight: 800; color: #334155; margin-bottom: 6px;">
                                🏢 {{ __('Hedef Departmanlar (Çoklu)') }}
                            </div>
                            <input type="text" placeholder="{{ __('Departman ara...') }}" oninput="filterAckList(this, 'ackDeptList')"
                                style="width: 100%; padding: 5px 8px; font-size: 0.77rem; border: 1px solid #cbd5e1; border-radius: 6px; margin-bottom: 6px; background: #fff;">
                            <div id="ackDeptList" style="max-height: 135px; overflow-y: auto; display: flex; flex-direction: column; gap: 4px;">
                                @foreach ($ackDepartments ?? [] as $dept)
                                    <label class="ack-filter-row" data-text="{{ mb_strtolower($dept->name, 'UTF-8') }}"
                                        style="display: flex; align-items: center; gap: 6px; font-size: 0.78rem; padding: 3px 5px; background: #fff; border-radius: 5px; cursor: pointer; margin: 0;">
                                        <input type="checkbox" name="department_ids[]" value="{{ $dept->id }}" {{ in_array((int) $dept->id, $campDeptIds, true) ? 'checked' : '' }}>
                                        <span>{{ $dept->name }}</span>
                                    </label>
                                @endforeach
                            </div>
                        </div>

                        {{-- Kullanıcı Grupları --}}
                        <div style="border: 1px solid #cbd5e1; border-radius: 10px; padding: 10px 12px; background: #f8fafc;">
                            <div style="font-size: 0.78rem; font-weight: 800; color: #334155; margin-bottom: 6px;">
                                👥 {{ __('Hedef Kullanıcı Grupları') }}
                            </div>
                            <input type="text" placeholder="{{ __('Grup ara...') }}" oninput="filterAckList(this, 'ackGroupList')"
                                style="width: 100%; padding: 5px 8px; font-size: 0.77rem; border: 1px solid #cbd5e1; border-radius: 6px; margin-bottom: 6px; background: #fff;">
                            <div id="ackGroupList" style="max-height: 135px; overflow-y: auto; display: flex; flex-direction: column; gap: 4px;">
                                @forelse ($ackUserGroups ?? [] as $grp)
                                    <label class="ack-filter-row" data-text="{{ mb_strtolower($grp->name, 'UTF-8') }}"
                                        style="display: flex; align-items: center; justify-content: space-between; gap: 6px; font-size: 0.78rem; padding: 3px 6px; background: #fff; border-radius: 5px; cursor: pointer; margin: 0;">
                                        <span style="display: inline-flex; align-items: center; gap: 6px;">
                                            <input type="checkbox" name="group_ids[]" value="{{ $grp->id }}" {{ in_array((int) $grp->id, $campGroupIds, true) ? 'checked' : '' }}>
                                            <span>{{ $grp->name }}</span>
                                        </span>
                                        <span style="font-size: 0.7rem; color: #64748b;">({{ $grp->members_count ?? 0 }})</span>
                                    </label>
                                @empty
                                    <span style="font-size: 0.75rem; color: #64748b;">{{ __('Tanımlı aktif kullanıcı grubu yok.') }}</span>
                                @endforelse
                            </div>
                        </div>

                        {{-- Bireysel Personeller (Tam genişlik) --}}
                        <div style="grid-column: 1 / -1; border: 1px solid #cbd5e1; border-radius: 10px; padding: 10px 12px; background: #f8fafc;">
                            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 6px; margin-bottom: 6px;">
                                <span style="font-size: 0.78rem; font-weight: 800; color: #334155;">
                                    👤 {{ __('Bireysel Hedef Personeller (Kişiye Özel Tebliğ)') }}
                                </span>
                                @if ($document->subjectUser)
                                    <button type="button" class="btn btn-sm btn-outline-primary" style="font-size: 0.72rem; padding: 2px 8px; background: #fff;"
                                        onclick="selectAckSubjectUser({{ $document->subjectUser->id }})">
                                        ⚡ {{ __('İlgili Personeli Seç:') }} {{ $document->subjectUser->name }}
                                    </button>
                                @endif
                            </div>
                            <input type="text" placeholder="{{ __('Ad soyad, sicil no veya departman ile personel ara...') }}" oninput="filterAckList(this, 'ackUserList')"
                                style="width: 100%; padding: 6px 9px; font-size: 0.78rem; border: 1px solid #cbd5e1; border-radius: 6px; margin-bottom: 6px; background: #fff;">
                            <div id="ackUserList" style="max-height: 150px; overflow-y: auto; display: grid; grid-template-columns: repeat(auto-fill, minmax(220px, 1fr)); gap: 5px;">
                                @foreach ($ackEmployees ?? [] as $emp)
                                    <label class="ack-filter-row" data-text="{{ mb_strtolower($emp->display_label, 'UTF-8') }}"
                                        style="display: flex; align-items: center; gap: 6px; font-size: 0.76rem; padding: 4px 7px; background: #fff; border: 1px solid #e2e8f0; border-radius: 5px; cursor: pointer; margin: 0;">
                                        <input type="checkbox" name="user_ids[]" value="{{ $emp->id }}" class="ack-user-cb" {{ in_array((int) $emp->id, $campUserIds, true) ? 'checked' : '' }}>
                                        <span style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;" title="{{ $emp->display_label }}">{{ $emp->display_label }}</span>
                                    </label>
                                @endforeach
                            </div>
                        </div>
                    </div>

                    {{-- 3. ZAMANLAMA, OTOMATİK HATIRLATMA VE ESKALASYON --}}
                    <div style="display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 10px; margin-bottom: 12px;">
                        <div>
                            <label style="display: block; font-size: 0.78rem; font-weight: 700; color: #334155; margin-bottom: 4px;">
                                📅 {{ __('Son Onay Tarihi (Opsiyonel)') }}
                            </label>
                            <input type="date" name="due_date" class="form-control"
                                value="{{ $existingCamp?->due_date?->format('Y-m-d') ?? now()->addDays(7)->format('Y-m-d') }}"
                                style="width: 100%; padding: 7px 9px; border: 1px solid #cbd5e1; border-radius: 7px; font-size: 0.82rem;">
                        </div>
                        <div>
                            <label style="display: block; font-size: 0.78rem; font-weight: 700; color: #334155; margin-bottom: 4px;">
                                🔄 {{ __('Otomatik Hatırlatma') }}
                            </label>
                            <select name="auto_remind_days" class="form-control"
                                style="width: 100%; padding: 7px 9px; border: 1px solid #cbd5e1; border-radius: 7px; font-size: 0.82rem; background: #fff;">
                                @php $curRemind = (int) ($existingCamp?->auto_remind_days ?? 3); @endphp
                                <option value="0" {{ $curRemind === 0 ? 'selected' : '' }}>{{ __('Kapalı (Sadece Manuel)') }}</option>
                                <option value="2" {{ $curRemind === 2 ? 'selected' : '' }}>{{ __('2 Günde Bir') }}</option>
                                <option value="3" {{ $curRemind === 3 ? 'selected' : '' }}>{{ __('3 Günde Bir (Önerilen)') }}</option>
                                <option value="5" {{ $curRemind === 5 ? 'selected' : '' }}>{{ __('5 Günde Bir') }}</option>
                                <option value="7" {{ $curRemind === 7 ? 'selected' : '' }}>{{ __('7 Günde Bir') }}</option>
                            </select>
                        </div>
                        <div>
                            <label style="display: block; font-size: 0.78rem; font-weight: 700; color: #334155; margin-bottom: 4px;">
                                🏷️ {{ __('Tebliğ Başlığı (Opsiyonel)') }}
                            </label>
                            <input type="text" name="title" maxlength="255" class="form-control"
                                value="{{ $existingCamp?->title ?? '' }}"
                                placeholder="{{ __('Örn: 2026 Disiplin Yönetmeliği') }}"
                                style="width: 100%; padding: 7px 9px; border: 1px solid #cbd5e1; border-radius: 7px; font-size: 0.82rem;">
                        </div>
                    </div>

                    <div style="margin-bottom: 12px;">
                        <label style="display: block; font-size: 0.78rem; font-weight: 700; color: #334155; margin-bottom: 4px;">
                            📝 {{ __('Personele Gösterilecek Tebliğ Notu / Açıklaması (Opsiyonel)') }}
                        </label>
                        <textarea name="note" rows="2" maxlength="1500" class="form-control"
                            placeholder="{{ __('Örn: Lütfen güncellenen politikayı dikkatlice okuyup belirtilen tarihe kadar sistem üzerinden onaylayınız.') }}"
                            style="width: 100%; padding: 7px 10px; border: 1px solid #cbd5e1; border-radius: 7px; font-size: 0.82rem;">{{ $existingCamp?->note ?? '' }}</textarea>
                    </div>

                    <div style="display: flex; flex-wrap: wrap; gap: 14px; margin-bottom: 16px; background: #fff7ed; border: 1px solid #fed7aa; border-radius: 8px; padding: 10px 12px;">
                        <label style="display: inline-flex; align-items: center; gap: 7px; font-size: 0.8rem; font-weight: 700; color: #9a3412; cursor: pointer; margin: 0;">
                            <input type="checkbox" name="escalate_to_manager" value="1" {{ ($existingCamp?->escalate_to_manager ?? true) ? 'checked' : '' }} style="width: 16px; height: 16px; accent-color: #ea580c;">
                            ⚡ {{ __('Son onay tarihi geçerse birim yöneticisine otomatik eskalasyon gönder') }}
                        </label>
                        <label style="display: inline-flex; align-items: center; gap: 7px; font-size: 0.8rem; font-weight: 700; color: #1e3a8a; cursor: pointer; margin: 0;">
                            <input type="checkbox" name="send_notification" value="1" checked style="width: 16px; height: 16px; accent-color: #2563eb;">
                            📧 {{ __('Kaydedince bekleyen personele anında bildirim ve e-posta gönder') }}
                        </label>
                    </div>

                    <div style="display: flex; justify-content: flex-end; gap: 8px; border-top: 1px solid #e2e8f0; padding-top: 13px;">
                        <button type="button" onclick="closeAckCampaignModal()" class="btn btn-outline-secondary">{{ __('Vazgeç') }}</button>
                        <button type="submit" class="btn btn-primary" style="font-weight: 700;">
                            🎯 {{ __('Tebliğ Hedefini Kaydet ve Yayınla') }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
        <script>
            function openAckCampaignModal() {
                const m = document.getElementById('ackCampaignModal');
                if (m) m.style.display = 'flex';
            }
            function closeAckCampaignModal() {
                const m = document.getElementById('ackCampaignModal');
                if (m) m.style.display = 'none';
            }
            function toggleAckGranularTargets() {
                const cb = document.getElementById('ackAllCompanyCb');
                const wrap = document.getElementById('ackGranularTargetsWrap');
                if (!cb || !wrap) return;
                wrap.style.opacity = cb.checked ? '0.45' : '1';
                wrap.style.pointerEvents = cb.checked ? 'none' : 'auto';
            }
            function filterAckList(inputEl, listId) {
                const term = (inputEl.value || '').trim().toLocaleLowerCase('tr-TR');
                const container = document.getElementById(listId);
                if (!container) return;
                container.querySelectorAll('.ack-filter-row').forEach(row => {
                    const txt = row.getAttribute('data-text') || '';
                    row.style.display = (!term || txt.includes(term)) ? 'flex' : 'none';
                });
            }
            function selectAckSubjectUser(userId) {
                const allCb = document.getElementById('ackAllCompanyCb');
                if (allCb && allCb.checked) {
                    allCb.checked = false;
                    toggleAckGranularTargets();
                }
                const targetCb = document.querySelector(`#ackUserList input.ack-user-cb[value="${userId}"]`);
                if (targetCb) {
                    targetCb.checked = true;
                    targetCb.scrollIntoView({ behavior: 'smooth', block: 'center' });
                }
            }
        </script>
    @endif
@endsection

@push('scripts')
    <style>
        /* Text Diff (Side-by-Side) Metin Kaydırma (Wrap) Çözümü */
        .d2h-file-diff {
            overflow-y: hidden;
        }
        .d2h-code-line-ctn {
            white-space: pre-wrap !important;
            word-wrap: break-word !important;
        }
        .d2h-code-line {
            white-space: pre-wrap !important;
        }
        .dms-diff-focus-row td {
            outline: 2px solid #2563eb !important;
            outline-offset: -2px;
            background-color: rgba(37, 99, 235, 0.08) !important;
        }
        .dms-diff-pill {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            padding: 3px 10px;
            border-radius: 999px;
            font-size: 0.76rem;
            font-weight: 600;
            white-space: nowrap;
        }
    </style>
    <!-- Diff2Html CSS -->
    <link rel="stylesheet" type="text/css" href="https://cdn.jsdelivr.net/npm/diff2html/bundles/css/diff2html.min.css" />
    <!-- Diff2Html JS -->
    <script type="text/javascript" src="https://cdn.jsdelivr.net/npm/diff2html/bundles/js/diff2html-ui.min.js"></script>
    <!-- Resemble.js -->
    <script src="https://cdn.jsdelivr.net/npm/resemblejs@4.1.0/resemble.js"></script>
    <!-- PDF.js -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/2.16.105/pdf.min.js"></script>

    <script src="https://cdn.jsdelivr.net/npm/marked/marked.min.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // --- LUCIDE İKONLARI ---
            lucide.createIcons();

            // --- GELİŞMİŞ DIFF VIEWER SCRIPTS (100% YEREL) ---
            window.diffData = null;
            window.diffCurrentDocId = {{ (int) $document->id }};
            window.diffTextScope = 'changes'; // 'changes' | 'all'
            window.diffTextLayout = 'side-by-side'; // 'side-by-side' | 'line-by-line'
            window.diffChangeBlocks = [];
            window.diffActiveBlockIndex = -1;
            window.visualOverlayVisible = false;
            window.diffVisualState = {
                loaded: false,
                mode: 'none',
                oldPdf: null,
                newPdf: null,
                oldTotalPages: 0,
                newTotalPages: 0,
                totalPages: 0,
                currentPage: 1,
                zoom: 100,
                pageCache: {}
            };

            function escapeDiffHtml(str) {
                if (str === null || str === undefined) return '';
                return String(str)
                    .replace(/&/g, '&amp;')
                    .replace(/</g, '&lt;')
                    .replace(/>/g, '&gt;')
                    .replace(/"/g, '&quot;')
                    .replace(/'/g, '&#039;');
            }

            function resetVisualOverlayButton() {
                window.visualOverlayVisible = false;
                const overlay = document.getElementById('visualDiffOverlayImage');
                const btn = document.getElementById('btnToggleVisualDiff');
                const btnText = document.getElementById('toggleVisualText');
                if (overlay) overlay.style.display = 'none';
                if (btn) {
                    btn.classList.remove('btn-success');
                    btn.classList.add('btn-primary');
                }
                if (btnText) btnText.textContent = 'Farkları İşaretle';
            }

            function resetVisualState() {
                window.diffVisualState = {
                    loaded: false,
                    mode: 'none',
                    oldPdf: null,
                    newPdf: null,
                    oldTotalPages: 0,
                    newTotalPages: 0,
                    totalPages: 0,
                    currentPage: 1,
                    zoom: 100,
                    pageCache: {}
                };
                resetVisualOverlayButton();
                document.getElementById('visualDiffOldContent').innerHTML = '';
                document.getElementById('visualDiffNewContent').innerHTML = '';
                document.getElementById('visualDiffOldContent').style.width = '';
                document.getElementById('visualDiffNewContent').style.width = '';
                document.getElementById('visualDiffError').style.display = 'none';
                document.getElementById('visualDiffSplitPane').style.display = 'flex';
                document.getElementById('btnToggleVisualDiff').style.display = 'none';
                document.getElementById('visualPageControls').style.display = 'none';
                document.getElementById('visualPageMismatchBadge').style.display = 'none';
                document.getElementById('visualMismatchBadge').style.display = 'none';
                document.getElementById('visualZoomControls').style.display = 'none';
                document.getElementById('visualZoomLabel').textContent = '100%';
            }

            function renderDiffSummaryBar(data) {
                const bar = document.getElementById('diffSummaryBar');
                const metaEl = document.getElementById('diffVersionMetaSummary');
                const statsEl = document.getElementById('diffStatsSummary');
                if (!data || !data.versions) {
                    bar.style.display = 'none';
                    return;
                }

                const oldV = data.versions.old;
                const newV = data.versions.new;
                const stats = data.stats || {};

                // Modal içi dropdown'ları senkronize et
                const selOld = document.getElementById('diffModalSelectOld');
                const selNew = document.getElementById('diffModalSelectNew');
                if (selOld) selOld.value = String(oldV.id);
                if (selNew) selNew.value = String(newV.id);

                // Görsel panel başlıklarını gerçek sürüm bilgisiyle güncelle
                const oldHeaderEl = document.getElementById('visualOldHeader');
                const newHeaderEl = document.getElementById('visualNewHeader');
                if (oldHeaderEl) oldHeaderEl.textContent = `Eski: v${oldV.version_number} (${oldV.file_name})`;
                if (newHeaderEl) newHeaderEl.textContent = `Yeni: v${newV.version_number} (${newV.file_name})`;

                metaEl.innerHTML = `
                    <span class="dms-diff-pill" style="background: #f1f5f9; color: #334155; border: 1px solid #cbd5e1;">
                        Eski: v${escapeDiffHtml(oldV.version_number)} · ${escapeDiffHtml(oldV.extension)} · ${escapeDiffHtml(oldV.created_at)} (${escapeDiffHtml(oldV.uploader_name)})
                    </span>
                    <span style="color: var(--text-muted); font-weight: 700;">→</span>
                    <span class="dms-diff-pill" style="background: #ecfdf5; color: #065f46; border: 1px solid #a7f3d0;">
                        Yeni: v${escapeDiffHtml(newV.version_number)} · ${escapeDiffHtml(newV.extension)} · ${escapeDiffHtml(newV.created_at)} (${escapeDiffHtml(newV.uploader_name)})
                    </span>
                `;

                const pills = [];
                if (stats.is_cross_format) {
                    pills.push(`<span class="dms-diff-pill" style="background: #eff6ff; color: #1d4ed8; border: 1px solid #bfdbfe;">Çapraz Format: ${escapeDiffHtml(oldV.extension)} ↔ ${escapeDiffHtml(newV.extension)}</span>`);
                }
                if (stats.old_text_extracted || stats.new_text_extracted) {
                    pills.push(`<span class="dms-diff-pill" style="background: #dcfce7; color: #166534; border: 1px solid #bbf7d0;">+${Number(stats.added_lines || 0)} Eklenen</span>`);
                    pills.push(`<span class="dms-diff-pill" style="background: #fee2e2; color: #991b1b; border: 1px solid #fecaca;">-${Number(stats.removed_lines || 0)} Silinen</span>`);
                    pills.push(`<span class="dms-diff-pill" style="background: #fef3c7; color: #92400e; border: 1px solid #fde68a;">${Number(stats.changed_blocks || 0)} Değişiklik Bloğu</span>`);
                    if (stats.similarity_percent !== null && stats.similarity_percent !== undefined) {
                        pills.push(`<span class="dms-diff-pill" style="background: #e0f2fe; color: #0369a1; border: 1px solid #bae6fd;">Benzerlik: %${escapeDiffHtml(stats.similarity_percent)}</span>`);
                    }
                }
                statsEl.innerHTML = pills.join('');
                bar.style.display = 'flex';
            }

            window.applyModalVersionCompare = function() {
                const selOld = document.getElementById('diffModalSelectOld');
                const selNew = document.getElementById('diffModalSelectNew');
                if (!selOld || !selNew) return;
                if (selOld.value === selNew.value) {
                    const container = document.getElementById('diffTextContainer');
                    switchDiffMode('text');
                    container.innerHTML = '<div class="alert alert-warning" style="margin: 20px;">Karşılaştırma için lütfen birbirinden farklı iki sürüm seçin.</div>';
                    return;
                }
                window.openDiffModal(window.diffCurrentDocId, selOld.value, selNew.value);
            };

            window.openDiffModal = function(documentId, versionId, targetVersionId = null) {
                window.diffCurrentDocId = documentId;
                document.getElementById('diffViewerModal').style.display = 'flex';
                document.getElementById('diffTextContainer').innerHTML = '';
                document.getElementById('diffSummaryBar').style.display = 'none';
                document.getElementById('diffToolbarText').style.display = 'none';
                document.getElementById('diffNavControls').style.display = 'none';
                resetVisualState();

                document.getElementById('diffLoadingText').textContent = 'Karşılaştırma İşleniyor...';
                document.getElementById('diffLoadingSpinner').style.display = 'flex';
                switchDiffMode('text');

                let baseUrl = '{{ url('/documents') }}';
                let url = `${baseUrl}/${documentId}/compare/${versionId}`;
                if (targetVersionId) {
                    url += `?target_version=${encodeURIComponent(targetVersionId)}`;
                }

                fetch(url, { headers: { 'Accept': 'application/json' } })
                    .then(async response => {
                        if (!response.ok) {
                            let errMsg = `Sunucu hatası (HTTP ${response.status})`;
                            try {
                                const errJson = await response.json();
                                if (errJson && errJson.message) errMsg = errJson.message;
                            } catch (_) {}
                            throw new Error(errMsg);
                        }
                        return response.json();
                    })
                    .then(data => {
                        document.getElementById('diffLoadingSpinner').style.display = 'none';
                        if (data.success) {
                            window.diffData = data;
                            window.diffTextScope = (data.text_diff_changes && data.text_diff_changes.trim() !== '') ? 'changes' : 'all';
                            renderDiffSummaryBar(data);
                            updateTextScopeButtons();
                            updateTextLayoutButtons();

                            // Eğer iki dosya da görsel (PNG/JPG vb.) ise ve metin yoksa doğrudan Görsel Mod'a geç
                            const stats = data.stats || {};
                            if (!stats.old_text_extracted && !stats.new_text_extracted && data.visual_diff && data.visual_diff.supported && data.visual_diff.mode === 'image') {
                                switchDiffMode('visual');
                            } else {
                                renderCurrentTextDiff();
                            }
                            if (window.lucide) lucide.createIcons();
                        } else {
                            const container = document.getElementById('diffTextContainer');
                            container.innerHTML = '';
                            const alertDiv = document.createElement('div');
                            alertDiv.className = 'alert alert-danger';
                            alertDiv.style.margin = '20px';
                            alertDiv.textContent = data.message || 'Karşılaştırma sırasında bir hata oluştu.';
                            container.appendChild(alertDiv);
                        }
                    })
                    .catch(err => {
                        document.getElementById('diffLoadingSpinner').style.display = 'none';
                        const container = document.getElementById('diffTextContainer');
                        container.innerHTML = '';
                        const alertDiv = document.createElement('div');
                        alertDiv.className = 'alert alert-danger';
                        alertDiv.style.margin = '20px';
                        alertDiv.textContent = err.message || 'Sunucu ile iletişim kurulamadı.';
                        container.appendChild(alertDiv);
                        console.error(err);
                    });
            };

            window.closeDiffModal = function() {
                document.getElementById('diffViewerModal').style.display = 'none';
                window.diffData = null;
                window.diffChangeBlocks = [];
                window.diffActiveBlockIndex = -1;
                resetVisualState();
            };

            // ESC tuşu ile modalı kapatma
            document.addEventListener('keydown', function(e) {
                const modal = document.getElementById('diffViewerModal');
                if (e.key === 'Escape' && modal && modal.style.display === 'flex') {
                    window.closeDiffModal();
                }
            });

            function updateTextScopeButtons() {
                const btnChanges = document.getElementById('btnScopeChanges');
                const btnAll = document.getElementById('btnScopeAll');
                if (!btnChanges || !btnAll) return;
                const isChanges = window.diffTextScope === 'changes';
                btnChanges.className = isChanges ? 'btn btn-sm btn-primary' : 'btn btn-sm btn-outline-secondary';
                btnChanges.style.color = isChanges ? '#fff' : '#475569';
                btnChanges.style.background = isChanges ? 'var(--primary-color)' : 'transparent';

                btnAll.className = !isChanges ? 'btn btn-sm btn-primary' : 'btn btn-sm btn-outline-secondary';
                btnAll.style.color = !isChanges ? '#fff' : '#475569';
                btnAll.style.background = !isChanges ? 'var(--primary-color)' : 'transparent';
            }

            function updateTextLayoutButtons() {
                const btnSide = document.getElementById('btnLayoutSide');
                const btnLine = document.getElementById('btnLayoutLine');
                if (!btnSide || !btnLine) return;
                const isSide = window.diffTextLayout === 'side-by-side';
                btnSide.className = isSide ? 'btn btn-sm btn-primary' : 'btn btn-sm btn-outline-secondary';
                btnSide.style.color = isSide ? '#fff' : '#475569';
                btnSide.style.background = isSide ? 'var(--primary-color)' : 'transparent';

                btnLine.className = !isSide ? 'btn btn-sm btn-primary' : 'btn btn-sm btn-outline-secondary';
                btnLine.style.color = !isSide ? '#fff' : '#475569';
                btnLine.style.background = !isSide ? 'var(--primary-color)' : 'transparent';
            }

            window.setDiffTextScope = function(scope) {
                window.diffTextScope = scope;
                updateTextScopeButtons();
                renderCurrentTextDiff();
            };

            window.setDiffTextLayout = function(layout) {
                window.diffTextLayout = layout;
                updateTextLayoutButtons();
                renderCurrentTextDiff();
            };

            function indexDiffChangeBlocks() {
                const container = document.getElementById('diffTextContainer');
                const navControls = document.getElementById('diffNavControls');
                const counter = document.getElementById('diffNavCounter');
                window.diffChangeBlocks = [];
                window.diffActiveBlockIndex = -1;

                if (!container) return;

                // Side-by-side'da sol ve sağ paneller aynı satır sayısına sahip; tek taraftan ardışık değişen satır gruplarını topla
                const primaryTable = container.querySelector('.d2h-file-side-diff tbody') || container.querySelector('.d2h-diff-tbody');
                if (!primaryTable) {
                    navControls.style.display = 'none';
                    return;
                }

                const rows = Array.from(primaryTable.querySelectorAll('tr'));
                let inChangeBlock = false;
                rows.forEach((row) => {
                    const isChange = !!row.querySelector('.d2h-ins, .d2h-del, .d2h-change, .d2h-code-side-emptyplaceholder');
                    if (isChange && !inChangeBlock) {
                        window.diffChangeBlocks.push(row);
                        inChangeBlock = true;
                    } else if (!isChange) {
                        inChangeBlock = false;
                    }
                });

                if (window.diffChangeBlocks.length > 0) {
                    navControls.style.display = 'flex';
                    counter.textContent = `0 / ${window.diffChangeBlocks.length}`;
                } else {
                    navControls.style.display = 'none';
                }
            }

            window.navigateDiffBlock = function(delta) {
                if (!window.diffChangeBlocks.length) return;
                document.querySelectorAll('.dms-diff-focus-row').forEach(el => el.classList.remove('dms-diff-focus-row'));

                if (window.diffActiveBlockIndex === -1) {
                    window.diffActiveBlockIndex = delta >= 0 ? 0 : window.diffChangeBlocks.length - 1;
                } else {
                    window.diffActiveBlockIndex = (window.diffActiveBlockIndex + delta + window.diffChangeBlocks.length) % window.diffChangeBlocks.length;
                }

                const targetRow = window.diffChangeBlocks[window.diffActiveBlockIndex];
                if (targetRow) {
                    targetRow.classList.add('dms-diff-focus-row');
                    targetRow.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    document.getElementById('diffNavCounter').textContent = `${window.diffActiveBlockIndex + 1} / ${window.diffChangeBlocks.length}`;
                }
            };

            function renderCurrentTextDiff() {
                const container = document.getElementById('diffTextContainer');
                const toolbar = document.getElementById('diffToolbarText');
                const data = window.diffData;

                if (!data) return;

                const stats = data.stats || {};
                const visualSupported = !!(data.visual_diff && data.visual_diff.supported);

                if (stats.is_identical) {
                    toolbar.style.display = 'none';
                    container.innerHTML = `
                        <div style="max-width: 680px; margin: 40px auto; padding: 24px; border-radius: 10px; background: #f0fdf4; border: 1px solid #bbf7d0; text-align: center;">
                            <div style="font-size: 1.05rem; font-weight: 700; color: #166534; margin-bottom: 6px;">İki sürümün metin içeriği birebir aynı</div>
                            <p style="margin: 0; font-size: 0.88rem; color: #15803d;">
                                Sürümler arasında metinsel bir değişiklik tespit edilmedi.${visualSupported ? ' Görsel veya mizanpaj farklarını kontrol etmek için Görsel Modu kullanabilirsiniz.' : ''}
                            </p>
                            ${visualSupported ? '<button type="button" class="btn btn-sm btn-success" style="margin-top: 14px;" onclick="switchDiffMode(\'visual\')">Görsel Mod\'a Geç</button>' : ''}
                        </div>
                    `;
                    return;
                }

                if (!stats.old_text_extracted && !stats.new_text_extracted) {
                    toolbar.style.display = 'none';
                    container.innerHTML = `
                        <div style="max-width: 680px; margin: 40px auto; padding: 24px; border-radius: 10px; background: #fffbeb; border: 1px solid #fde68a; text-align: center;">
                            <div style="font-size: 1.05rem; font-weight: 700; color: #92400e; margin-bottom: 6px;">Metin katmanı bulunamadı</div>
                            <p style="margin: 0; font-size: 0.88rem; color: #b45309;">
                                Seçilen dosyalar tarayıcıdan çekilmiş (resim tabanlı) PDF, görsel dosya veya metin çıkarılamayan bir formatta olabilir.
                                ${visualSupported ? ' Farkları piksel bazında görmek için Görsel Modu kullanabilirsiniz.' : ''}
                            </p>
                            ${visualSupported ? '<button type="button" class="btn btn-sm btn-primary" style="margin-top: 14px;" onclick="switchDiffMode(\'visual\')">Görsel Mod\'a Geç</button>' : ''}
                        </div>
                    `;
                    return;
                }

                const diffString = window.diffTextScope === 'all'
                    ? (data.text_diff_all || data.text_diff || '')
                    : (data.text_diff_changes || data.text_diff || '');

                if (!diffString || diffString.trim() === '') {
                    toolbar.style.display = 'none';
                    container.innerHTML = '<div class="alert alert-info" style="margin: 20px;">Metin karşılaştırması için fark bulunamadı.</div>';
                    return;
                }

                toolbar.style.display = 'flex';
                container.innerHTML = '';

                // Taranmış tek taraf uyarısı (ör. eski sürüm Word metinli, yeni sürüm taranmış resim PDF ise)
                if (!stats.old_text_extracted || !stats.new_text_extracted) {
                    const warn = document.createElement('div');
                    warn.style.cssText = 'margin-bottom: 12px; padding: 10px 14px; border-radius: 8px; background: #fffbeb; border: 1px solid #fde68a; color: #92400e; font-size: 0.84rem;';
                    warn.textContent = !stats.old_text_extracted
                        ? 'Uyarı: Eski sürümde okunabilir metin katmanı bulunamadı (taranmış belge olabilir). Yeni sürümdeki metin tümüyle eklenmiş gibi görünebilir.'
                        : 'Uyarı: Yeni sürümde okunabilir metin katmanı bulunamadı (taranmış belge olabilir). Eski sürümdeki metin tümüyle silinmiş gibi görünebilir.';
                    container.appendChild(warn);
                }

                const diffHost = document.createElement('div');
                container.appendChild(diffHost);

                const configuration = {
                    drawFileList: false,
                    fileListToggle: false,
                    fileListStartVisible: false,
                    fileContentToggle: false,
                    matching: 'words',
                    outputFormat: window.diffTextLayout,
                    synchronisedScroll: true,
                    highlight: false,
                    renderNothingWhenEmpty: false,
                    diffStyle: 'word'
                };

                const diff2htmlUi = new Diff2HtmlUI(diffHost, diffString, configuration);
                diff2htmlUi.draw();
                indexDiffChangeBlocks();
            }

            window.switchDiffMode = function(mode) {
                const btnText = document.getElementById('btnDiffText');
                const btnVisual = document.getElementById('btnDiffVisual');
                if (mode === 'text') {
                    btnText.className = 'btn btn-sm btn-primary';
                    btnText.style.color = '#fff';
                    btnText.style.background = 'var(--primary-color)';
                    btnVisual.className = 'btn btn-sm btn-outline-secondary';
                    btnVisual.style.color = '#475569';
                    btnVisual.style.background = 'transparent';

                    document.getElementById('diffTextContainer').style.display = 'block';
                    document.getElementById('diffVisualContainer').style.display = 'none';
                    document.getElementById('diffToolbarVisual').style.display = 'none';
                    if (window.diffData && (window.diffData.text_diff_changes || window.diffData.text_diff_all)) {
                        document.getElementById('diffToolbarText').style.display = 'flex';
                    }
                } else {
                    btnText.className = 'btn btn-sm btn-outline-secondary';
                    btnText.style.color = '#475569';
                    btnText.style.background = 'transparent';
                    btnVisual.className = 'btn btn-sm btn-primary';
                    btnVisual.style.color = '#fff';
                    btnVisual.style.background = 'var(--primary-color)';

                    document.getElementById('diffTextContainer').style.display = 'none';
                    document.getElementById('diffToolbarText').style.display = 'none';
                    document.getElementById('diffVisualContainer').style.display = 'flex';
                    document.getElementById('diffToolbarVisual').style.display = 'flex';

                    if (window.diffData && !window.diffVisualState.loaded) {
                        initVisualDiff(window.diffData.visual_diff);
                    }
                }
            };

            // --- SENKRONİZE KAYDIRMA (GÖRSEL MOD) ---
            const oldScroll = document.getElementById('visualDiffOld');
            const newScroll = document.getElementById('visualDiffNew');

            let isSyncingLeft = false;
            let isSyncingRight = false;

            if (oldScroll && newScroll) {
                oldScroll.addEventListener('scroll', function() {
                    if (!isSyncingLeft) {
                        isSyncingRight = true;
                        const maxScrollY = oldScroll.scrollHeight - oldScroll.clientHeight;
                        const maxScrollX = oldScroll.scrollWidth - oldScroll.clientWidth;
                        if (maxScrollY > 0) {
                            newScroll.scrollTop = (oldScroll.scrollTop / maxScrollY) * (newScroll.scrollHeight - newScroll.clientHeight);
                        }
                        if (maxScrollX > 0) {
                            newScroll.scrollLeft = (oldScroll.scrollLeft / maxScrollX) * (newScroll.scrollWidth - newScroll.clientWidth);
                        }
                    }
                    isSyncingLeft = false;
                });

                newScroll.addEventListener('scroll', function() {
                    if (!isSyncingRight) {
                        isSyncingLeft = true;
                        const maxScrollY = newScroll.scrollHeight - newScroll.clientHeight;
                        const maxScrollX = newScroll.scrollWidth - newScroll.clientWidth;
                        if (maxScrollY > 0) {
                            oldScroll.scrollTop = (newScroll.scrollTop / maxScrollY) * (oldScroll.scrollHeight - oldScroll.clientHeight);
                        }
                        if (maxScrollX > 0) {
                            oldScroll.scrollLeft = (newScroll.scrollLeft / maxScrollX) * (oldScroll.scrollWidth - oldScroll.clientWidth);
                        }
                    }
                    isSyncingRight = false;
                });
            }

            window.toggleVisualOverlay = function() {
                window.visualOverlayVisible = !window.visualOverlayVisible;
                const overlay = document.getElementById('visualDiffOverlayImage');
                const btn = document.getElementById('btnToggleVisualDiff');
                const btnText = document.getElementById('toggleVisualText');
                if (overlay) {
                    if (window.visualOverlayVisible) {
                        overlay.style.display = 'block';
                        btn.classList.remove('btn-primary');
                        btn.classList.add('btn-success');
                        btnText.textContent = 'Farkları Gizle';
                    } else {
                        overlay.style.display = 'none';
                        btn.classList.remove('btn-success');
                        btn.classList.add('btn-primary');
                        btnText.textContent = 'Farkları İşaretle';
                    }
                }
            };

            function applyVisualZoom() {
                const zoom = window.diffVisualState.zoom;
                document.getElementById('visualZoomLabel').textContent = zoom + '%';
                const oldWrap = document.getElementById('visualDiffOldContent');
                const newWrap = document.getElementById('visualDiffNewContent');
                if (zoom === 100) {
                    oldWrap.style.width = '';
                    newWrap.style.width = '';
                } else {
                    oldWrap.style.width = zoom + '%';
                    newWrap.style.width = zoom + '%';
                }
            }

            window.adjustVisualZoom = function(delta) {
                window.diffVisualState.zoom = Math.max(40, Math.min(240, window.diffVisualState.zoom + delta));
                applyVisualZoom();
            };

            window.resetVisualZoom = function() {
                window.diffVisualState.zoom = 100;
                applyVisualZoom();
            };

            function updateVisualMismatchBadge(mismatchPct, missingPageMsg = null) {
                const badge = document.getElementById('visualMismatchBadge');
                if (missingPageMsg) {
                    badge.style.display = 'inline-flex';
                    badge.style.background = '#fef3c7';
                    badge.style.color = '#92400e';
                    badge.style.border = '1px solid #fde68a';
                    badge.textContent = missingPageMsg;
                    return;
                }
                const pct = parseFloat(mismatchPct || '0');
                badge.style.display = 'inline-flex';
                if (pct === 0) {
                    badge.style.background = '#dcfce7';
                    badge.style.color = '#166534';
                    badge.style.border = '1px solid #bbf7d0';
                    badge.textContent = 'Görsel Fark: %0 (Birebir Aynı)';
                } else {
                    badge.style.background = '#fce7f3';
                    badge.style.color = '#9d174d';
                    badge.style.border = '1px solid #fbcfe8';
                    badge.textContent = `Görsel Fark: %${pct.toFixed(2)}`;
                }
            }

            function runResembleComparison(newDataUrl, oldDataUrl) {
                return new Promise((resolve) => {
                    resemble.outputSettings({
                        errorColor: { red: 255, green: 0, blue: 255 },
                        errorType: 'flat',
                        transparency: 0,
                        useCrossOrigin: false
                    });
                    resemble(newDataUrl).compareTo(oldDataUrl).ignoreAntialiasing().onComplete(function(data) {
                        resolve({
                            overlayUrl: data.getImageDataUrl(),
                            mismatchPct: data.misMatchPercentage
                        });
                    });
                });
            }

            async function initVisualDiff(visualInfo) {
                const errorEl = document.getElementById('visualDiffError');
                const splitPane = document.getElementById('visualDiffSplitPane');

                if (!visualInfo || !visualInfo.supported) {
                    splitPane.style.display = 'none';
                    errorEl.style.display = 'block';
                    errorEl.textContent = (visualInfo && visualInfo.unsupported_reason)
                        ? visualInfo.unsupported_reason
                        : 'Bu dosya formatı için görsel karşılaştırma desteklenmiyor.';
                    window.diffVisualState.loaded = true;
                    return;
                }

                splitPane.style.display = 'flex';
                errorEl.style.display = 'none';
                document.getElementById('diffLoadingText').textContent = 'Görsel karşılaştırma hazırlanıyor...';
                document.getElementById('diffLoadingSpinner').style.display = 'flex';

                try {
                    window.diffVisualState.mode = visualInfo.mode;

                    if (visualInfo.mode === 'pdf') {
                        pdfjsLib.GlobalWorkerOptions.workerSrc = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/2.16.105/pdf.worker.min.js';

                        const [oldPdf, newPdf] = await Promise.all([
                            pdfjsLib.getDocument(visualInfo.old_file_url).promise,
                            pdfjsLib.getDocument(visualInfo.new_file_url).promise
                        ]);

                        window.diffVisualState.oldPdf = oldPdf;
                        window.diffVisualState.newPdf = newPdf;
                        window.diffVisualState.oldTotalPages = oldPdf.numPages;
                        window.diffVisualState.newTotalPages = newPdf.numPages;
                        window.diffVisualState.totalPages = Math.max(oldPdf.numPages, newPdf.numPages);
                        window.diffVisualState.currentPage = 1;
                        window.diffVisualState.loaded = true;

                        // Sayfa seçiciyi doldur
                        const pageSelect = document.getElementById('visualPageSelect');
                        pageSelect.innerHTML = '';
                        for (let p = 1; p <= window.diffVisualState.totalPages; p++) {
                            const opt = document.createElement('option');
                            opt.value = String(p);
                            opt.textContent = `Sayfa ${p} / ${window.diffVisualState.totalPages}`;
                            pageSelect.appendChild(opt);
                        }
                        document.getElementById('visualPageControls').style.display = 'flex';
                        document.getElementById('visualZoomControls').style.display = 'flex';

                        const mismatchPagesEl = document.getElementById('visualPageMismatchBadge');
                        if (oldPdf.numPages !== newPdf.numPages) {
                            mismatchPagesEl.style.display = 'inline-flex';
                            mismatchPagesEl.textContent = `Sayfa Farkı · Eski: ${oldPdf.numPages} sayfa, Yeni: ${newPdf.numPages} sayfa`;
                        } else {
                            mismatchPagesEl.style.display = 'none';
                        }

                        await renderPdfVisualPage(1);
                    } else if (visualInfo.mode === 'image') {
                        const loadImageToDataUrl = (url, canvasId) => new Promise((resolve, reject) => {
                            const img = new Image();
                            img.onload = () => {
                                const canvas = document.getElementById(canvasId);
                                canvas.width = img.naturalWidth;
                                canvas.height = img.naturalHeight;
                                const ctx = canvas.getContext('2d');
                                ctx.fillStyle = '#ffffff';
                                ctx.fillRect(0, 0, canvas.width, canvas.height);
                                ctx.drawImage(img, 0, 0);
                                resolve(canvas.toDataURL('image/png'));
                            };
                            img.onerror = () => reject(new Error('Görsel dosya yüklenemedi.'));
                            img.src = url;
                        });

                        const [oldDataUrl, newDataUrl] = await Promise.all([
                            loadImageToDataUrl(visualInfo.old_file_url, 'pdfCanvasOld'),
                            loadImageToDataUrl(visualInfo.new_file_url, 'pdfCanvasNew')
                        ]);

                        const comparison = await runResembleComparison(newDataUrl, oldDataUrl);
                        renderVisualImages(oldDataUrl, newDataUrl, comparison.overlayUrl, comparison.mismatchPct, false, false);
                        document.getElementById('visualZoomControls').style.display = 'flex';
                        window.diffVisualState.loaded = true;
                        document.getElementById('diffLoadingSpinner').style.display = 'none';
                    }
                } catch (error) {
                    document.getElementById('diffLoadingSpinner').style.display = 'none';
                    errorEl.style.display = 'block';
                    errorEl.textContent = 'Görsel işlenirken bir hata oluştu: ' + (error.message || 'Bilinmeyen hata');
                    console.error(error);
                }
            }

            async function renderPdfPageToDataUrl(pdfDoc, pageNum, canvasId) {
                const page = await pdfDoc.getPage(pageNum);
                const viewport = page.getViewport({ scale: 1.5 });
                const canvas = document.getElementById(canvasId);
                const context = canvas.getContext('2d');
                canvas.height = viewport.height;
                canvas.width = viewport.width;
                context.fillStyle = '#ffffff';
                context.fillRect(0, 0, canvas.width, canvas.height);
                await page.render({ canvasContext: context, viewport: viewport }).promise;
                return canvas.toDataURL('image/png');
            }

            function renderVisualImages(oldDataUrl, newDataUrl, overlayUrl, mismatchPct, oldMissing, newMissing) {
                const oldContent = document.getElementById('visualDiffOldContent');
                const newContent = document.getElementById('visualDiffNewContent');
                const paperStyle = 'width: 100%; max-width: 100%; display: block; box-shadow: 0 4px 6px -1px rgba(0,0,0,0.12); border-radius: 4px; background: #fff;';

                resetVisualOverlayButton();

                if (oldMissing) {
                    oldContent.innerHTML = `<div style="padding: 40px 24px; background: #fff; border: 1px dashed #cbd5e1; border-radius: 8px; color: #64748b; max-width: 420px; margin: 40px auto;">
                        <strong>Bu sayfa eski sürümde mevcut değil</strong><br>
                        <span style="font-size: 0.84rem;">Eski sürüm toplam ${window.diffVisualState.oldTotalPages} sayfadır.</span>
                    </div>`;
                } else {
                    oldContent.innerHTML = `<img src="${oldDataUrl}" style="${paperStyle}" alt="Eski sürüm" />`;
                }

                if (newMissing) {
                    newContent.innerHTML = `<div style="padding: 40px 24px; background: #fff; border: 1px dashed #cbd5e1; border-radius: 8px; color: #64748b; max-width: 420px; margin: 40px auto;">
                        <strong>Bu sayfa yeni sürümde kaldırılmış</strong><br>
                        <span style="font-size: 0.84rem;">Yeni sürüm toplam ${window.diffVisualState.newTotalPages} sayfadır.</span>
                    </div>`;
                } else {
                    newContent.innerHTML = `<img src="${newDataUrl}" style="${paperStyle}" alt="Yeni sürüm" />` +
                        (overlayUrl ? `<img id="visualDiffOverlayImage" src="${overlayUrl}" style="position: absolute; top: 0; left: 0; width: 100%; height: 100%; opacity: 0.7; display: none; pointer-events: none;" alt="Görsel fark katmanı" />` : '');
                }

                const toggleBtn = document.getElementById('btnToggleVisualDiff');
                if (oldMissing) {
                    toggleBtn.style.display = 'none';
                    updateVisualMismatchBadge(null, 'Yeni Eklenen Sayfa');
                } else if (newMissing) {
                    toggleBtn.style.display = 'none';
                    updateVisualMismatchBadge(null, 'Kaldırılan Sayfa');
                } else {
                    toggleBtn.style.display = 'inline-flex';
                    updateVisualMismatchBadge(mismatchPct);
                }

                applyVisualZoom();
                if (oldScroll) oldScroll.scrollTop = 0;
                if (newScroll) newScroll.scrollTop = 0;
            }

            async function renderPdfVisualPage(pageNum) {
                const state = window.diffVisualState;
                if (pageNum < 1 || pageNum > state.totalPages) return;

                state.currentPage = pageNum;
                document.getElementById('visualPageSelect').value = String(pageNum);
                document.getElementById('btnVisualPrevPage').disabled = (pageNum <= 1);
                document.getElementById('btnVisualNextPage').disabled = (pageNum >= state.totalPages);

                if (state.pageCache[pageNum]) {
                    const c = state.pageCache[pageNum];
                    renderVisualImages(c.oldDataUrl, c.newDataUrl, c.overlayUrl, c.mismatchPct, c.oldMissing, c.newMissing);
                    document.getElementById('diffLoadingSpinner').style.display = 'none';
                    return;
                }

                document.getElementById('diffLoadingText').textContent = `Sayfa ${pageNum} / ${state.totalPages} karşılaştırılıyor...`;
                document.getElementById('diffLoadingSpinner').style.display = 'flex';

                try {
                    const oldMissing = pageNum > state.oldTotalPages;
                    const newMissing = pageNum > state.newTotalPages;

                    const oldDataUrl = oldMissing ? null : await renderPdfPageToDataUrl(state.oldPdf, pageNum, 'pdfCanvasOld');
                    const newDataUrl = newMissing ? null : await renderPdfPageToDataUrl(state.newPdf, pageNum, 'pdfCanvasNew');

                    let overlayUrl = null;
                    let mismatchPct = null;
                    if (!oldMissing && !newMissing) {
                        const cmp = await runResembleComparison(newDataUrl, oldDataUrl);
                        overlayUrl = cmp.overlayUrl;
                        mismatchPct = cmp.mismatchPct;
                    }

                    state.pageCache[pageNum] = { oldDataUrl, newDataUrl, overlayUrl, mismatchPct, oldMissing, newMissing };
                    renderVisualImages(oldDataUrl, newDataUrl, overlayUrl, mismatchPct, oldMissing, newMissing);
                } catch (err) {
                    document.getElementById('visualDiffError').style.display = 'block';
                    document.getElementById('visualDiffError').textContent = 'Sayfa işlenirken hata oluştu: ' + (err.message || 'Bilinmeyen hata');
                    console.error(err);
                } finally {
                    document.getElementById('diffLoadingSpinner').style.display = 'none';
                }
            }

            window.changeVisualPage = function(delta) {
                const target = window.diffVisualState.currentPage + delta;
                if (target >= 1 && target <= window.diffVisualState.totalPages) {
                    renderPdfVisualPage(target);
                }
            };

            window.goToVisualPage = function(pageNum) {
                if (pageNum >= 1 && pageNum <= window.diffVisualState.totalPages) {
                    renderPdfVisualPage(pageNum);
                }
            };

            // --- TOM SELECT (AKILLI ARAMA) ENTEGRASYONU ---
            // Sayfadaki ilgili tüm select kutularını bul ve akıllı hale getir
            const selectSelectors =
                'select[name="user_id"], select[name="delivered_to_user_id"], select[name^="approvers"]';

            document.querySelectorAll(selectSelectors).forEach((el) => {
                new TomSelect(el, {
                    create: false,
                    sortField: {
                        field: "text",
                        direction: "asc"
                    },
                    placeholder: "-- Kullanıcı ara ve seç --",
                });
            });

            // --- TAB KONTROLÜ (SMART TABS) ---
            const tabs = document.querySelectorAll('.tab-item');
            const panes = document.querySelectorAll('.tab-pane');

            tabs.forEach(tab => {
                tab.addEventListener('click', function() {
                    tabs.forEach(t => {
                        t.classList.remove('active');
                        t.style.borderLeftColor = 'transparent';
                        t.style.background = 'transparent';
                        t.style.color = 'var(--text-muted)';
                        t.style.fontWeight = 'normal';
                    });

                    panes.forEach(p => {
                        p.style.display = 'none';
                        p.style.opacity = '0';
                    });

                    this.classList.add('active');
                    this.style.borderLeftColor = 'var(--accent-color)';
                    this.style.background = 'var(--bg-color)';
                    this.style.color = 'var(--accent-color)';
                    this.style.fontWeight = '500';

                    const targetId = this.getAttribute('data-target');
                    const targetPane = document.getElementById(targetId);

                    if (targetPane) {
                        targetPane.style.display = 'block';
                        setTimeout(() => {
                            targetPane.style.opacity = '1';
                        }, 10);
                    }
                });
            });

            if (tabs.length > 0) {
                if (window.location.hash === '#iso10013-compliance-card') {
                    const infoTabBtn = document.querySelector('.tab-item[data-target="tab-info"]');
                    if (infoTabBtn) {
                        infoTabBtn.click();
                    } else {
                        tabs[0].click();
                    }
                } else {
                    tabs[0].click(); // Sayfa yüklendiğinde ilk tabı aç
                }
            }

            // --- ISO 10013:2021 CANLI BELGE UYUMLULUK DENETİM MOTORU ---
            const CAN_EDIT_THIS_DOCUMENT = @json(auth()->user()->can('update', $document));
            const DOCUMENT_EDIT_BASE_URL = @json(route('documents.edit', $document->id));

            function escapeIsoHtml(val) {
                if (val === null || val === undefined) return '';
                return String(val)
                    .replace(/&/g, '&amp;')
                    .replace(/</g, '&lt;')
                    .replace(/>/g, '&gt;')
                    .replace(/"/g, '&quot;')
                    .replace(/'/g, '&#039;');
            }

            window.handleIsoFixAction = function (type, target, hintLabel) {
                if (!type || !target) return;

                if (type === 'edit') {
                    if (!CAN_EDIT_THIS_DOCUMENT) return;
                    const sep = DOCUMENT_EDIT_BASE_URL.includes('?') ? '&' : '?';
                    window.location.href = DOCUMENT_EDIT_BASE_URL + sep + 'iso_focus=' + encodeURIComponent(target) + '&iso_hint=' + encodeURIComponent(hintLabel || '');
                    return;
                }

                // Aynı sayfadaki bir sekmeye veya modala geçiş
                const auditModal = document.getElementById('iso10013AuditModal');
                if (auditModal) auditModal.style.display = 'none';

                if (type === 'modal') {
                    const targetModal = document.getElementById(target);
                    if (targetModal) targetModal.style.display = 'flex';
                    return;
                }

                if (type === 'tab') {
                    const tabBtn = document.querySelector(`.tab-item[data-target="${target}"]`);
                    if (tabBtn) {
                        tabBtn.click();
                    }
                    const pane = document.getElementById(target);
                    if (pane) {
                        setTimeout(() => {
                            // Eski uyarı bandını temizle
                            const oldBanner = pane.querySelector('.iso-inline-focus-banner');
                            if (oldBanner) oldBanner.remove();

                            const banner = document.createElement('div');
                            banner.className = 'iso-inline-focus-banner';
                            banner.style.cssText = 'display:flex; align-items:center; justify-content:space-between; gap:10px; background:linear-gradient(135deg,#fffbeb,#fef3c7); border:1.5px solid #f59e0b; border-left:5px solid #d97706; border-radius:10px; padding:11px 15px; margin-bottom:16px; color:#92400e; font-size:0.84rem; box-shadow:0 6px 20px rgba(245,158,11,0.18);';
                            const msgSpan = document.createElement('div');
                            const strongEl = document.createElement('strong');
                            strongEl.textContent = '🎯 ISO Düzeltme Hedefi: ';
                            msgSpan.appendChild(strongEl);
                            msgSpan.appendChild(document.createTextNode((hintLabel || 'Eksik madde') + ' — ilgili işlemi bu sekmeden tamamlayabilirsiniz.'));
                            const closeBtn = document.createElement('button');
                            closeBtn.type = 'button';
                            closeBtn.textContent = '×';
                            closeBtn.style.cssText = 'background:none; border:none; font-size:1.25rem; line-height:1; color:#92400e; cursor:pointer; font-weight:700;';
                            closeBtn.onclick = () => banner.remove();
                            banner.appendChild(msgSpan);
                            banner.appendChild(closeBtn);
                            pane.prepend(banner);

                            pane.classList.remove('iso-target-pulse');
                            void pane.offsetWidth;
                            pane.classList.add('iso-target-pulse');
                            pane.scrollIntoView({ behavior: 'smooth', block: 'start' });
                            setTimeout(() => pane.classList.remove('iso-target-pulse'), 5500);
                        }, 80);
                    }
                }
            };

            function canTriggerIsoAction(action) {
                if (!action || !action.type || !action.target) return false;
                if (action.type === 'edit' && !CAN_EDIT_THIS_DOCUMENT) return false;
                return true;
            }

            function renderIsoChecksList(checks) {
                return (checks || []).map(chk => {
                    const bg = chk.status === 'pass' ? '#f0fdf4' : (chk.status === 'info' ? '#f8fafc' : (chk.status === 'warn' ? '#fffbeb' : '#fef2f2'));
                    const border = chk.status === 'pass' ? '#bbf7d0' : (chk.status === 'info' ? '#cbd5e1' : (chk.status === 'warn' ? '#fde68a' : '#fecaca'));
                    const icon = chk.status === 'pass' ? '✅' : (chk.status === 'info' ? 'ℹ️' : (chk.status === 'warn' ? '⚠️' : '❌'));
                    const actionable = canTriggerIsoAction(chk.action);
                    const attrs = actionable
                        ? `role="button" tabindex="0" class="iso-check-actionable" data-iso-action-type="${escapeIsoHtml(chk.action.type)}" data-iso-action-target="${escapeIsoHtml(chk.action.target)}" data-iso-action-hint="${escapeIsoHtml(chk.label)}" onclick="handleIsoFixAction(this.dataset.isoActionType, this.dataset.isoActionTarget, this.dataset.isoActionHint)" onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();this.click();}" title="Düzeltmek için tıklayın"`
                        : '';
                    const fixPill = actionable
                        ? `<div style="margin-top: 8px; display: flex; justify-content: flex-end;"><span class="iso-fix-pill">${escapeIsoHtml(chk.action.label || 'Düzeltmeye Git')} →</span></div>`
                        : '';
                    return `
                        <div ${attrs} style="padding: 10px 12px; border-radius: 8px; background: ${bg}; border: 1px solid ${border}; ${actionable ? 'cursor: pointer;' : ''}">
                            <div style="display: flex; align-items: center; justify-content: space-between; gap: 8px; margin-bottom: 4px;">
                                <strong style="font-size: 0.84rem; color: #0f172a;">${icon} ${escapeIsoHtml(chk.label)}</strong>
                                <span style="font-size: 0.7rem; font-weight: 700; color: #1d4ed8; background: #fff; border: 1px solid #bfdbfe; padding: 1px 7px; border-radius: 999px; white-space: nowrap;">
                                    ${escapeIsoHtml(chk.clause)}
                                </span>
                            </div>
                            <div style="font-size: 0.78rem; color: #475569; line-height: 1.45;">${escapeIsoHtml(chk.detail)}</div>
                            ${fixPill}
                        </div>
                    `;
                }).join('');
            }

            window.runIso10013DeepAudit = async function () {
                const modal = document.getElementById('iso10013AuditModal');
                const loading = document.getElementById('isoAuditLoading');
                const body = document.getElementById('isoAuditBody');
                if (!modal || !loading || !body) return;

                modal.style.display = 'flex';
                loading.style.display = 'block';
                body.style.display = 'none';
                body.innerHTML = '';

                try {
                    const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '{{ csrf_token() }}';
                    const resp = await fetch('{{ route('documents.iso10013.check', $document->id) }}', {
                        method: 'POST',
                        headers: {
                            'X-CSRF-TOKEN': csrf,
                            'Accept': 'application/json',
                            'Content-Type': 'application/json'
                        }
                    });
                    const data = await resp.json();
                    if (!resp.ok || !data.success || !data.audit) {
                        throw new Error((data && data.message) ? data.message : 'Denetim servisi yanıt vermedi.');
                    }

                    const a = data.audit;
                    const fs = a.file_summary || {};
                    const scoreClr = a.readiness === 'ready' ? '#166534' : (a.readiness === 'attention' ? '#92400e' : '#991b1b');
                    const scoreBg = a.readiness === 'ready' ? '#dcfce7' : (a.readiness === 'attention' ? '#fef3c7' : '#fee2e2');
                    const scoreBorder = a.readiness === 'ready' ? '#86efac' : (a.readiness === 'attention' ? '#fcd34d' : '#fca5a5');

                    // Banner'daki skor rozetini de canlı güncelle
                    const pill = document.getElementById('bannerIsoScorePill');
                    if (pill) {
                        pill.style.background = scoreBg;
                        pill.style.color = scoreClr;
                        pill.innerHTML = `<i data-lucide="award" style="width: 13px;"></i> ISO 10013: %${Number(a.overall_score)}`;
                    }

                    const applicableBadgesHtml = (a.applicable_standards || []).map(function (s) {
                        const clr = /^#[0-9a-fA-F]{6}$/.test(String(s.badge_color || '')) ? s.badge_color : '#1d4ed8';
                        const reasons = (s.match_reasons || []).join(' · ');
                        return `<span title="${escapeIsoHtml(s.name + (reasons ? ' — ' + reasons : ''))}"
                            style="display:inline-flex; align-items:center; gap:5px; background:${clr}; color:#fff; padding:3px 10px; border-radius:999px; font-size:0.74rem; font-weight:800;">
                            ${escapeIsoHtml(s.code)}
                        </span>`;
                    }).join('');

                    const extraStandardsHtml = (a.extra_standards || []).map(function (std, idx) {
                        const letter = String.fromCharCode(67 + idx);
                        const clr = /^#[0-9a-fA-F]{6}$/.test(String(std.badge_color || '')) ? std.badge_color : '#1d4ed8';
                        const reasons = (std.match_reasons || []).join(' · ');
                        const stdScore = Number(std.score ?? 100);
                        const stdPillBg = std.failed_count === 0 && stdScore >= 85 ? '#dcfce7' : (std.failed_count === 0 ? '#fef3c7' : '#fee2e2');
                        const stdPillClr = std.failed_count === 0 && stdScore >= 85 ? '#166534' : (std.failed_count === 0 ? '#92400e' : '#991b1b');
                        const checksBlock = (std.checks && std.checks.length > 0)
                            ? `<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(340px, 1fr)); gap: 10px;">${renderIsoChecksList(std.checks)}</div>`
                            : `<div style="font-size:0.8rem; color:#64748b; font-style:italic;">Bu standart için özel kontrol kuralı tanımlanmamış.</div>`;
                        return `
                            <div style="margin-top: 18px; padding-top: 14px; border-top: 1px solid #e2e8f0;">
                                <div style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:8px; margin-bottom:10px;">
                                    <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
                                        <span style="background:${clr}; color:#fff; font-weight:800; font-size:0.74rem; padding:2px 9px; border-radius:999px;">
                                            ${escapeIsoHtml(letter)}) ${escapeIsoHtml(std.code)}
                                        </span>
                                        <span style="font-weight:800; font-size:0.9rem; color:#0f172a;">${escapeIsoHtml(std.name)}</span>
                                        ${reasons ? `<span style="font-size:0.73rem; color:#64748b; background:#fff; border:1px solid #e2e8f0; padding:1px 8px; border-radius:999px;">${escapeIsoHtml(reasons)}</span>` : ''}
                                    </div>
                                    <span style="background:${stdPillBg}; color:${stdPillClr}; font-weight:800; font-size:0.76rem; padding:3px 10px; border-radius:999px;">
                                        Skor: %${stdScore} (${Number(std.passed_count)}/${Number(std.total_count)})
                                    </span>
                                </div>
                                ${checksBlock}
                            </div>
                        `;
                    }).join('');

                    const recItemsList = (a.recommendation_items && a.recommendation_items.length > 0)
                        ? a.recommendation_items
                        : (a.recommendations || []).map(r => ({ text: r, label: '', action: null }));

                    const recsHtml = (recItemsList.length > 0)
                        ? `<div style="margin-top: 16px; background: #fffbeb; border: 1px solid #fde68a; border-left: 4px solid #d97706; border-radius: 10px; padding: 14px 16px;">
                               <div style="font-weight: 800; font-size: 0.88rem; color: #92400e; margin-bottom: 8px;">Denetim Öncesi İyileştirme Önerileri (${recItemsList.length}) <span style="font-weight:500; font-size:0.75rem; color:#b45309;">— Düzeltmek istediğiniz maddeye tıklayın</span></div>
                               <div style="display: flex; flex-direction: column; gap: 6px; font-size: 0.8rem; color: #78350f; line-height: 1.5;">
                                   ${recItemsList.map(item => {
                                       const act = item.action;
                                       const ok = canTriggerIsoAction(act);
                                       if (!ok) {
                                           return `<div style="padding: 6px 8px; border-radius: 6px; background: rgba(255,255,255,0.65);">• ${escapeIsoHtml(item.text)}</div>`;
                                       }
                                       return `<div role="button" tabindex="0" class="iso-rec-actionable"
                                           data-iso-action-type="${escapeIsoHtml(act.type)}"
                                           data-iso-action-target="${escapeIsoHtml(act.target)}"
                                           data-iso-action-hint="${escapeIsoHtml(item.label || act.label)}"
                                           onclick="handleIsoFixAction(this.dataset.isoActionType, this.dataset.isoActionTarget, this.dataset.isoActionHint)"
                                           onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();this.click();}"
                                           style="display:flex; align-items:center; justify-content:space-between; gap:10px; padding:7px 10px; border-radius:7px; background:#fff; border:1px solid #fde68a; cursor:pointer;">
                                           <span>• ${escapeIsoHtml(item.text)}</span>
                                           <span class="iso-fix-pill" style="flex-shrink:0;">${escapeIsoHtml(act.label || 'Düzelt')} →</span>
                                       </div>`;
                                   }).join('')}
                               </div>
                           </div>`
                        : `<div style="margin-top: 16px; background: #f0fdf4; border: 1px solid #bbf7d0; border-left: 4px solid #16a34a; border-radius: 10px; padding: 12px 16px; font-size: 0.84rem; color: #166534; font-weight: 600;">
                               ✅ Tebrikler! Bu belge eşleşen tüm ISO standartlarının sistem ve dosya kontrollerinden eksiksiz geçmiştir.
                           </div>`;

                    body.innerHTML = `
                        <div style="background: ${scoreBg}; border: 1px solid ${scoreBorder}; border-radius: 12px; padding: 16px 20px; margin-bottom: 16px;">
                            <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 14px;">
                                <div>
                                    <div style="font-size: 1.25rem; font-weight: 800; color: ${scoreClr};">
                                        Genel Uyumluluk Skoru: %${Number(a.overall_score)} — ${escapeIsoHtml(a.readiness_label)}
                                    </div>
                                    <div style="font-size: 0.82rem; color: #334155; margin-top: 4px;">
                                        ✅ Uygun: <strong>${Number(a.passed_count)}</strong> ·
                                        ⚠️ Öneri: <strong>${Number(a.warning_count)}</strong> ·
                                        ❌ Kritik Eksik: <strong>${Number(a.failed_count)}</strong> ·
                                        Kontrol Zamanı: <strong>${escapeIsoHtml(a.checked_at)}</strong>
                                    </div>
                                </div>
                                <div style="display: flex; flex-wrap: wrap; gap: 6px; font-size: 0.76rem;">
                                    <span style="background: #fff; border: 1px solid #cbd5e1; padding: 4px 9px; border-radius: 999px; font-weight: 700; color: #334155;">${escapeIsoHtml(fs.extension)} · ${escapeIsoHtml(fs.size_human)}</span>
                                    ${fs.page_count !== null && fs.page_count !== undefined ? `<span style="background: #fff; border: 1px solid #cbd5e1; padding: 4px 9px; border-radius: 999px; font-weight: 700; color: #334155;">${Number(fs.page_count)} Sayfa</span>` : ''}
                                    <span style="background: #fff; border: 1px solid #cbd5e1; padding: 4px 9px; border-radius: 999px; font-weight: 700; color: #334155;">${Number(fs.char_count || 0).toLocaleString('tr-TR')} Karakter</span>
                                </div>
                            </div>
                            ${applicableBadgesHtml ? `<div style="display:flex; align-items:center; flex-wrap:wrap; gap:6px; margin-top:12px; padding-top:10px; border-top:1px solid rgba(0,0,0,0.08);"><span style="font-size:0.75rem; font-weight:700; color:#334155; margin-right:4px;">Denetlenen Standartlar:</span>${applicableBadgesHtml}</div>` : ''}
                        </div>

                        <div style="margin-bottom: 16px;">
                            <div style="font-weight: 800; font-size: 0.9rem; color: #1e3a8a; margin-bottom: 10px;">A) ISO 10013:2021 — Sistem ve Üst Veri Kontrolleri (Md. 4.2 – 4.4.6)</div>
                            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(340px, 1fr)); gap: 10px;">
                                ${renderIsoChecksList(a.metadata_checks)}
                            </div>
                        </div>

                        <div>
                            <div style="font-weight: 800; font-size: 0.9rem; color: #1e3a8a; margin-bottom: 10px;">B) ISO 10013:2021 — Yüklenen Fiziksel Dosya ve İçerik Analizi (Md. 4.3.2 – 4.3.3)</div>
                            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(340px, 1fr)); gap: 10px;">
                                ${renderIsoChecksList(a.file_checks)}
                            </div>
                        </div>

                        ${extraStandardsHtml}

                        ${recsHtml}
                    `;

                    loading.style.display = 'none';
                    body.style.display = 'block';
                    if (window.lucide) window.lucide.createIcons();
                } catch (err) {
                    loading.style.display = 'none';
                    body.style.display = 'block';
                    body.innerHTML = '';
                    const alertBox = document.createElement('div');
                    alertBox.className = 'alert alert-danger';
                    alertBox.textContent = 'ISO uyumluluk denetimi çalıştırılırken hata oluştu: ' + (err.message || 'Bilinmeyen hata');
                    body.appendChild(alertBox);
                }
            };

            // --- MODAL YARDIMCI FONKSİYONU ---
            const setupModal = (btnId, modalId, closeBtnClass = '.close-modal') => {
                const btn = document.getElementById(btnId);
                const modal = document.getElementById(modalId);
                if (btn && modal) {
                    btn.addEventListener('click', () => {
                        modal.style.display = 'flex';
                    });
                    const closeBtn = modal.querySelector(closeBtnClass);
                    if (closeBtn) {
                        closeBtn.addEventListener('click', () => {
                            modal.style.display = 'none';
                        });
                    }
                    // Dışarı tıklayınca kapatma
                    modal.addEventListener('click', (e) => {
                        if (e.target === modal) modal.style.display = 'none';
                    });
                }
            };

            // Tüm modalları init et
            setupModal('openApprovalModal', 'approvalModal');
            setupModal('openCheckinModal', 'checkinModal', '.checkin-close');
            setupModal('openStartWorkflowModal', 'startWorkflowModal', '#closeStartWorkflowModal');
            setupModal('openAssignPhysicalModal', 'assignPhysicalModal', '#closeAssignModal');
            setupModal('openConfirmPhysicalModal', 'confirmPhysicalModal', '#closeConfirmModal');
            setupModal('openUploadAttachmentModal', 'uploadAttachmentModal', '.attachment-close');
            setupModal('openShareModal', 'shareExternalModal', '.share-close');
            // --- ONAY/RED SEBEBİ UI KONTROLÜ ---
            const radios = document.querySelectorAll('input[name="decision"]');
            const commentWrapper = document.getElementById('rejectCommentWrapper');
            const commentInput = document.getElementById('rejectComment');
            const approvalForm = document.getElementById('approvalForm');
            const decisionLabels = document.querySelectorAll('.decision-label');

            radios.forEach(radio => {
                radio.addEventListener('change', (e) => {
                    // UI sıfırlama
                    decisionLabels.forEach(label => {
                        label.style.borderColor = 'var(--border-color)';
                        label.style.background = '#fff';
                        label.querySelector('.decision-icon').style.color =
                            'var(--text-muted)';
                        label.querySelector('.decision-text').style.color =
                            'var(--text-muted)';
                    });

                    // Seçileni renklendirme
                    const selectedLabel = e.target.closest('label');
                    if (e.target.value === 'approve') {
                        selectedLabel.style.borderColor = 'var(--success-color)';
                        selectedLabel.style.background = '#f0fdf4';
                        selectedLabel.querySelector('.decision-icon').style.color =
                            'var(--success-color)';
                        selectedLabel.querySelector('.decision-text').style.color =
                            'var(--success-color)';

                        commentWrapper.style.display = 'none';
                        commentInput.required = false;
                        if (approvalForm) approvalForm.action =
                            '{{ route('documents.approve', $document->id ?? 0) }}';
                    } else {
                        selectedLabel.style.borderColor = 'var(--danger-color)';
                        selectedLabel.style.background = '#fef2f2';
                        selectedLabel.querySelector('.decision-icon').style.color =
                            'var(--danger-color)';
                        selectedLabel.querySelector('.decision-text').style.color =
                            'var(--danger-color)';

                        commentWrapper.style.display = 'block';
                        commentInput.required = true;
                        if (approvalForm) approvalForm.action =
                            '{{ route('documents.reject', $document->id ?? 0) }}';
                    }
                });
            });

            // --- CHECK-IN ÇOKLU / TEKLİ REVİZYON YÖNETİMİ ---
            const checkinFileInput = document.getElementById('checkinFile');
            const checkinFileName = document.getElementById('checkin-file-name');
            const checkinFilesListWrapper = document.getElementById('checkinFilesListWrapper');
            const checkinFilesRows = document.getElementById('checkinFilesRows');
            const checkinSelectedCount = document.getElementById('checkinSelectedCount');
            const checkinClearFilesBtn = document.getElementById('checkinClearFilesBtn');
            const checkinForm = document.getElementById('checkinForm');
            const checkinError = document.getElementById('checkinError');
            const checkinSubmitBtn = document.getElementById('checkinSubmitBtn');

            const existingDocVersions = @json($existingVersionNumbersList ?? []);
            let checkinNextSuggestedInt = {{ (int) ($nextSuggestedVersionInt ?? 2) }};
            let checkinEntries = [];

            function detectVersionFromFilename(filename) {
                const match = filename.match(/(?:^|[\s._-])(?:rev|v|r)[\s._-]*(\d+(?:\.\d+)?)(?=[\s._-]|$|\.[^.]+$)/i);
                return match ? match[1] : null;
            }

            function getNextUnusedVersionNumber() {
                const usedSet = new Set([
                    ...existingDocVersions.map(v => String(v).trim()),
                    ...checkinEntries.map(e => String(e.versionNumber).trim())
                ]);
                let candidate = checkinNextSuggestedInt;
                while (usedSet.has(String(candidate))) {
                    candidate++;
                }
                return String(candidate);
            }

            function escapeCheckinHtml(str) {
                return String(str ?? '')
                    .replace(/&/g, '&amp;')
                    .replace(/</g, '&lt;')
                    .replace(/>/g, '&gt;')
                    .replace(/"/g, '&quot;');
            }

            const checkinCurrentExt = @json(strtolower(pathinfo((string) ($document->currentVersion?->original_file_name ?: $document->currentVersion?->file_path ?? ''), PATHINFO_EXTENSION)));
            const checkinFormatNotice = document.getElementById('checkinFormatMismatchNotice');
            function normalizeExtForCheck(ext) {
                const e = String(ext || '').trim().toLowerCase().replace(/^\./, '');
                return e === 'jpeg' ? 'jpg' : e;
            }

            function renderCheckinEntries() {
                if (!checkinFilesRows || !checkinFilesListWrapper) return;

                if (checkinEntries.length === 0) {
                    checkinFilesListWrapper.style.display = 'none';
                    checkinFilesRows.innerHTML = '';
                    if (checkinFormatNotice) {
                        checkinFormatNotice.style.display = 'none';
                        checkinFormatNotice.innerHTML = '';
                    }
                    if (checkinFileName) {
                        checkinFileName.textContent = 'Dosya(ları) Seçin veya Buraya Sürükleyin';
                        checkinFileName.style.color = '';
                    }
                    return;
                }

                checkinFilesListWrapper.style.display = 'block';
                if (checkinSelectedCount) checkinSelectedCount.textContent = checkinEntries.length;
                if (checkinFileName) {
                    checkinFileName.textContent = checkinEntries.length + ' dosya seçildi (Daha fazla eklemek için tıklayın)';
                    checkinFileName.style.color = 'var(--success-color)';
                }

                const normCurr = normalizeExtForCheck(checkinCurrentExt);
                const mismatchedExts = [];

                checkinFilesRows.innerHTML = checkinEntries.map((entry, idx) => {
                    const sizeKB = (entry.file.size / 1024).toFixed(1);
                    const fileExtRaw = (entry.file.name.includes('.') ? entry.file.name.split('.').pop() : '').toLowerCase();
                    const isDiffFormat = normCurr !== '' && fileExtRaw !== '' && normalizeExtForCheck(fileExtRaw) !== normCurr;
                    if (isDiffFormat && !mismatchedExts.includes('.' + fileExtRaw.toUpperCase())) {
                        mismatchedExts.push('.' + fileExtRaw.toUpperCase());
                    }
                    const diffBadge = isDiffFormat
                        ? `<span style="font-size: 0.68rem; font-weight: 700; color: #92400e; background: #fef3c7; border: 1px solid #fcd34d; padding: 1px 6px; border-radius: 999px; margin-left: 5px;">⚠️ .${escapeCheckinHtml(fileExtRaw.toUpperCase())}</span>`
                        : '';
                    return `
                        <div class="checkin-entry-row" data-idx="${idx}"
                            style="background: ${isDiffFormat ? '#fffbeb' : '#f8fafc'}; border: 1px solid ${isDiffFormat ? '#fcd34d' : '#cbd5e1'}; border-radius: 8px; padding: 10px 12px; display: flex; flex-direction: column; gap: 8px;">
                            <div style="display: flex; justify-content: space-between; align-items: center; gap: 8px;">
                                <div style="font-size: 0.84rem; font-weight: 600; color: #1e293b; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;"
                                    title="${escapeCheckinHtml(entry.file.name)}">
                                    📄 ${escapeCheckinHtml(entry.file.name)}
                                    <span style="font-weight: 400; color: #64748b; font-size: 0.76rem;">(${sizeKB} KB)</span>${diffBadge}
                                </div>
                                <button type="button" class="btn-remove-checkin-entry" data-idx="${idx}"
                                    style="background: none; border: none; color: #dc2626; cursor: pointer; font-size: 1.1rem; line-height: 1; padding: 2px 6px;" title="Kaldır">&times;</button>
                            </div>
                            <div style="display: grid; grid-template-columns: 120px 1fr; gap: 8px; align-items: center;">
                                <div>
                                    <label style="display: block; font-size: 0.72rem; font-weight: 700; color: #475569; margin-bottom: 3px;">REVİZYON NO *</label>
                                    <input type="text" class="form-control checkin-ver-input" data-idx="${idx}"
                                        value="${escapeCheckinHtml(entry.versionNumber)}" placeholder="Örn: 2"
                                        style="width: 100%; padding: 6px 9px; font-size: 0.84rem; font-weight: 700; border: 1px solid #cbd5e1; border-radius: 6px; background: #fff;">
                                </div>
                                <div>
                                    <label style="display: block; font-size: 0.72rem; font-weight: 700; color: #475569; margin-bottom: 3px;">REVİZYON NOTU (OPSİYONEL)</label>
                                    <input type="text" class="form-control checkin-reason-input" data-idx="${idx}"
                                        value="${escapeCheckinHtml(entry.reason)}" placeholder="Bu revizyondaki değişiklik (opsiyonel)..."
                                        style="width: 100%; padding: 6px 9px; font-size: 0.83rem; border: 1px solid #cbd5e1; border-radius: 6px; background: #fff;">
                                </div>
                            </div>
                        </div>
                    `;
                }).join('');

                if (checkinFormatNotice) {
                    if (mismatchedExts.length > 0) {
                        checkinFormatNotice.innerHTML = `<strong>⚠️ Format Değişikliği Bilgisi:</strong> Mevcut aktif sürüm <strong>.${escapeCheckinHtml(checkinCurrentExt.toUpperCase())}</strong>, seçtiğiniz dosya(lar) <strong>${escapeCheckinHtml(mismatchedExts.join(', '))}</strong> formatında. Bilinçli bir geçiş (ör. Word → PDF) yapıyorsanız normal şekilde yükleyebilirsiniz; yanlış dosya seçmediğinizden emin olun.`;
                        checkinFormatNotice.style.display = 'block';
                    } else {
                        checkinFormatNotice.style.display = 'none';
                        checkinFormatNotice.innerHTML = '';
                    }
                }
            }

            if (checkinFileInput) {
                checkinFileInput.addEventListener('change', function(e) {
                    const selectedFiles = Array.from(e.target.files || []);
                    selectedFiles.forEach(file => {
                        const alreadyExists = checkinEntries.some(
                            item => item.file.name === file.name && item.file.size === file.size && item.file.lastModified === file.lastModified
                        );
                        if (alreadyExists) return;

                        const detected = detectVersionFromFilename(file.name);
                        const usedSet = new Set([
                            ...existingDocVersions.map(v => String(v).trim()),
                            ...checkinEntries.map(it => String(it.versionNumber).trim())
                        ]);
                        const versionNumber = (detected && !usedSet.has(detected))
                            ? detected
                            : getNextUnusedVersionNumber();

                        checkinEntries.push({
                            file: file,
                            versionNumber: versionNumber,
                            reason: ''
                        });
                    });
                    checkinFileInput.value = '';
                    renderCheckinEntries();
                });
            }

            if (checkinFilesRows) {
                checkinFilesRows.addEventListener('input', function(e) {
                    const idx = parseInt(e.target.getAttribute('data-idx'), 10);
                    if (Number.isNaN(idx) || !checkinEntries[idx]) return;
                    if (e.target.classList.contains('checkin-ver-input')) {
                        checkinEntries[idx].versionNumber = e.target.value.trim();
                    } else if (e.target.classList.contains('checkin-reason-input')) {
                        checkinEntries[idx].reason = e.target.value;
                    }
                });

                checkinFilesRows.addEventListener('click', function(e) {
                    const removeBtn = e.target.closest('.btn-remove-checkin-entry');
                    if (!removeBtn) return;
                    const idx = parseInt(removeBtn.getAttribute('data-idx'), 10);
                    if (!Number.isNaN(idx)) {
                        checkinEntries.splice(idx, 1);
                        renderCheckinEntries();
                    }
                });
            }

            if (checkinClearFilesBtn) {
                checkinClearFilesBtn.addEventListener('click', function() {
                    checkinEntries = [];
                    renderCheckinEntries();
                });
            }

            if (checkinForm) {
                checkinForm.addEventListener('submit', function(e) {
                    e.preventDefault();
                    checkinError.style.display = 'none';
                    checkinError.textContent = '';

                    if (checkinEntries.length === 0) {
                        checkinError.style.display = 'block';
                        checkinError.textContent = '⚠️ Lütfen yüklemek için en az bir revizyon dosyası seçin.';
                        return;
                    }

                    // İstemci tarafı hızlı revizyon no kontrolü
                    const batchSeen = new Set();
                    for (let i = 0; i < checkinEntries.length; i++) {
                        const cleanVer = String(checkinEntries[i].versionNumber || '').trim().replace(/^[vV]/, '');
                        if (!cleanVer || !/^[0-9]+(\.[0-9]+)?$/.test(cleanVer)) {
                            checkinError.style.display = 'block';
                            checkinError.textContent = `⚠️ "${checkinEntries[i].file.name}" için geçerli bir revizyon numarası girin (Örn: 2, 3, 1.1).`;
                            return;
                        }
                        if (existingDocVersions.includes(cleanVer)) {
                            checkinError.style.display = 'block';
                            checkinError.textContent = `⚠️ Bu belgede v${cleanVer} numaralı sürüm zaten kayıtlı. Lütfen farklı bir revizyon numarası girin.`;
                            return;
                        }
                        if (batchSeen.has(cleanVer)) {
                            checkinError.style.display = 'block';
                            checkinError.textContent = `⚠️ Listede v${cleanVer} revizyon numarası birden fazla kez girilmiş.`;
                            return;
                        }
                        batchSeen.add(cleanVer);
                    }

                    checkinSubmitBtn.disabled = true;
                    checkinSubmitBtn.innerHTML =
                        '<i data-lucide="loader" class="spin" style="width: 18px;"></i> ' +
                        (checkinEntries.length > 1 ? checkinEntries.length + ' Revizyon Yükleniyor...' : 'Yükleniyor...');
                    lucide.createIcons();

                    const formData = new FormData();
                    formData.append('_token', document.querySelector('input[name="_token"]').value);
                    checkinEntries.forEach(entry => {
                        formData.append('files[]', entry.file);
                        formData.append('version_numbers[]', String(entry.versionNumber || '').trim().replace(/^[vV]/, ''));
                        formData.append('revision_reasons[]', entry.reason || '');
                    });

                    fetch(this.action, {
                            method: 'POST',
                            headers: {
                                'X-Requested-With': 'XMLHttpRequest',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': document.querySelector('input[name="_token"]').value
                            },
                            body: formData
                        })
                        .then(async response => {
                            const data = await response.json();
                            if (!response.ok) {
                                let errorMsg = data.message || 'Bilinmeyen bir hata oluştu.';
                                if (response.status === 422 && data.errors) {
                                    errorMsg = Object.values(data.errors)[0][0];
                                }
                                throw new Error(errorMsg);
                            }
                            return data;
                        })
                        .then(data => {
                            window.location.reload();
                        })
                        .catch(error => {
                            checkinError.style.display = 'block';
                            checkinError.textContent = '⚠️ ' + error.message;
                            checkinSubmitBtn.disabled = false;
                            checkinSubmitBtn.innerHTML =
                                '<i data-lucide="unlock" style="width: 18px;"></i> Yükle ve Kilidi Kaldır';
                            lucide.createIcons();
                        });
                });
            }

            // --- İŞ AKIŞI DİNAMİK SATIR EKLEME VE HAZIR ŞABLON UYGULAMA (JS) ---
            let approverIndex = 1;
            const addApproverBtn = document.getElementById('addApproverBtn');
            const approversContainer = document.getElementById('approversContainer');
            const wfTemplatePicker = document.getElementById('wfTemplatePicker');
            const wfTemplateAppliedNote = document.getElementById('wfTemplateAppliedNote');
            const APPROVAL_WORKFLOW_TEMPLATES = @json($approvalTemplates ?? []);

            if (addApproverBtn && approversContainer) {
                // İlk select box'ın innerHTML'ini kopyalayalım (Tüm kullanıcılar)
                const firstSelect = approversContainer.querySelector('select');
                const selectOptions = firstSelect ? firstSelect.innerHTML : '';

                const appendWorkflowApproverRow = function (preset = null) {
                    const rowNumber = approversContainer.querySelectorAll('.approver-row').length + 1;
                    const stepVal = preset && preset.step_order ? Math.max(1, Number(preset.step_order)) : rowNumber;
                    const roleVal = preset && preset.role_type === 'reviewer' ? 'reviewer' : 'approver';
                    const idx = approverIndex++;
                    const newRow = document.createElement('div');
                    newRow.className = 'approver-row';
                    newRow.style.cssText =
                        'display: flex; gap: 10px; align-items: flex-end; background: #f8fafc; padding: 12px; border-radius: 8px; border: 1px solid #e2e8f0; flex-wrap: wrap;';
                    newRow.innerHTML = `
                        <div style="flex: 2; min-width: 210px;">
                            <label style="display: block; font-size: 0.8rem; font-weight: 600; margin-bottom: 4px;">${rowNumber}. Personel <span style="color: var(--danger-color);">*</span></label>
                            <select name="approvers[${idx}][user_id]" class="form-control wf-user-select" style="width: 100%; padding: 9px; border: 1px solid var(--border-color); border-radius: 6px;" required>
                                ${selectOptions}
                            </select>
                        </div>
                        <div style="flex: 1; min-width: 140px;">
                            <label style="display: block; font-size: 0.8rem; font-weight: 600; margin-bottom: 4px;">Görev / Rol</label>
                            <select name="approvers[${idx}][role_type]" class="form-control" style="width: 100%; padding: 9px; border: 1px solid var(--border-color); border-radius: 6px; font-size: 0.85rem;">
                                <option value="reviewer" ${roleVal === 'reviewer' ? 'selected' : ''}>Kontrol Eden</option>
                                <option value="approver" ${roleVal !== 'reviewer' ? 'selected' : ''}>Onaylayan</option>
                            </select>
                        </div>
                        <div style="width: 85px;">
                            <label style="display: block; font-size: 0.8rem; font-weight: 600; margin-bottom: 4px;">Adım <span style="color: var(--danger-color);">*</span></label>
                            <input type="number" name="approvers[${idx}][step_order]" value="${stepVal}" min="1" class="form-control" style="width: 100%; padding: 9px; border: 1px solid var(--border-color); border-radius: 6px; text-align: center;" required>
                        </div>
                        <button type="button" class="btn btn-sm btn-outline-danger remove-approver-btn" style="padding: 9px 12px; height: 40px;">
                            <i data-lucide="trash-2" style="width: 16px;"></i>
                        </button>
                    `;
                    approversContainer.appendChild(newRow);
                    if (window.lucide) lucide.createIcons();

                    const userSelectEl = newRow.querySelector('.wf-user-select');
                    const ts = new TomSelect(userSelectEl, {
                        create: false,
                        sortField: {
                            field: "text",
                            direction: "asc"
                        },
                        placeholder: "-- Kullanıcı ara ve seç --",
                    });
                    if (preset && preset.user_id) {
                        ts.setValue(String(preset.user_id), true);
                    }

                    newRow.querySelector('.remove-approver-btn').addEventListener('click', function() {
                        if (approversContainer.querySelectorAll('.approver-row').length > 1) {
                            newRow.remove();
                        }
                    });
                };

                addApproverBtn.addEventListener('click', function() {
                    appendWorkflowApproverRow(null);
                });

                if (wfTemplatePicker) {
                    wfTemplatePicker.addEventListener('change', function() {
                        const tplId = this.value;
                        if (!tplId) return;
                        const tpl = APPROVAL_WORKFLOW_TEMPLATES.find(t => String(t.id) === String(tplId));
                        if (!tpl || !Array.isArray(tpl.steps) || tpl.steps.length === 0) return;

                        // Mevcut TomSelect örneklerini temizleyip satırları şablondan kur
                        approversContainer.querySelectorAll('select').forEach(sel => {
                            if (sel.tomselect) {
                                try { sel.tomselect.destroy(); } catch (e) {}
                            }
                        });
                        approversContainer.innerHTML = '';
                        approverIndex = 0;

                        tpl.steps.forEach(st => {
                            appendWorkflowApproverRow({
                                user_id: st.user_id,
                                role_type: st.role_type,
                                step_order: st.step_order
                            });
                        });

                        const autoPubCb = document.querySelector('#startWorkflowModal input[type="checkbox"][name="auto_publish_on_approval"]');
                        if (autoPubCb) {
                            autoPubCb.checked = !!tpl.auto_publish_on_approval;
                        }

                        if (wfTemplateAppliedNote) {
                            let noteText = `✓ "${tpl.name}" şablonu uygulandı (${tpl.steps.length} kişi). Gerekirse aşağıdan düzenleyebilirsiniz.`;
                            if (tpl.skipped_self) {
                                noteText += ' (Kendi adınız otomatik hariç tutuldu.)';
                            }
                            wfTemplateAppliedNote.textContent = noteText;
                            wfTemplateAppliedNote.style.display = 'block';
                        }
                    });
                }
            }

            // --- SAYFADA KALMA SÜRESİ (BEACON API TRACKING) ---
            let entryTime = Date.now();
            let isTracking = true;

            const sendTimeLog = () => {
                if (!isTracking) return;
                const duration = Math.floor((Date.now() - entryTime) / 1000);

                if (duration > 2) {
                    const url = '{{ route('documents.log-time', $document->id) }}';
                    const data = JSON.stringify({
                        duration: duration,
                        _token: '{{ csrf_token() }}'
                    });

                    // Tarayıcı kapanırken verinin gitmesini garantilemek için sendBeacon kullanılır
                    if (navigator.sendBeacon) {
                        const blob = new Blob([data], {
                            type: 'application/json'
                        });
                        navigator.sendBeacon(url, blob);
                    } else {
                        fetch(url, {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json'
                            },
                            body: data,
                            keepalive: true
                        }).catch(console.error);
                    }
                }
                isTracking = false;
            };

            window.addEventListener('beforeunload', sendTimeLog);

            document.addEventListener('visibilitychange', () => {
                if (document.visibilityState === 'hidden') {
                    sendTimeLog();
                } else {
                    entryTime = Date.now();
                    isTracking = true;
                }
            });

            // --- EK BELGELER İÇİN UI VE MODAL FONKSİYONLARI ---
            window.toggleAttachmentHistory = function(id) {
                const historyDiv = document.getElementById('attHistory_' + id);
                if (historyDiv) {
                    historyDiv.style.display = historyDiv.style.display === 'none' ? 'block' : 'none';
                }
            };

            window.toggleAttDropdown = function(id) {
                event.stopPropagation();
                const dropdown = document.getElementById('attDropdown_' + id);
                document.querySelectorAll('[id^="attDropdown_"]').forEach(d => {
                    if (d.id !== 'attDropdown_' + id) d.style.display = 'none';
                });
                dropdown.style.display = dropdown.style.display === 'none' ? 'block' : 'none';
            };

            window.openEditAttachmentModalFromBtn = function(btn) {
                const id = btn.getAttribute('data-id');
                const title = btn.getAttribute('data-title') || '';
                const desc = btn.getAttribute('data-desc') || '';
                const ver = btn.getAttribute('data-version') || '';
                const filename = btn.getAttribute('data-filename') || '-';
                window.openEditAttachmentModal(id, title, desc, ver, filename);
            };

            window.openEditAttachmentModal = function(id, title, desc, versionNumber = '', filename = '-') {
                document.getElementById('editAttachmentForm').action = '{{ url('/documents/document-attachments') }}/' + id;
                document.getElementById('editAttTitle').value = title || '';
                document.getElementById('editAttDesc').value = desc || '';
                const verInput = document.getElementById('editAttVersion');
                if (verInput) verInput.value = versionNumber || '';
                const fileBox = document.getElementById('editAttCurrentFile');
                if (fileBox) fileBox.textContent = filename || '-';
                const fileInput = document.getElementById('editAttFileInput');
                if (fileInput) fileInput.value = '';
                document.querySelectorAll('[id^="attDropdown_"]').forEach(d => d.style.display = 'none');
                document.getElementById('editAttachmentModal').style.display = 'flex';
                if (typeof lucide !== 'undefined') lucide.createIcons();
            };

            let activeAttExistingVersions = [];
            let attCheckinEntries = [];

            window.openCheckinAttachmentModal = function(id, attTitle = '', existingVersions = []) {
                document.getElementById('checkinAttachmentForm').action = '{{ url('/documents/document-attachments') }}/' +
                    id + '/checkin';
                const subEl = document.getElementById('checkinAttachmentSubtitle');
                if (subEl) subEl.textContent = attTitle ? ('📎 ' + attTitle) : '';
                activeAttExistingVersions = Array.isArray(existingVersions) ? existingVersions.map(v => String(v)) : [];
                attCheckinEntries = [];
                if (typeof window.__renderAttCheckinEntries === 'function') window.__renderAttCheckinEntries();
                const errEl = document.getElementById('attCheckinError');
                if (errEl) errEl.style.display = 'none';
                document.getElementById('checkinAttachmentModal').style.display = 'flex';
                if (typeof lucide !== 'undefined') lucide.createIcons();
            };

            window.closeAttachmentModals = function() {
                document.getElementById('editAttachmentModal').style.display = 'none';
                document.getElementById('checkinAttachmentModal').style.display = 'none';
            };

            // Menü veya Modalların dışına tıklanırsa kapatma
            document.addEventListener('click', function(event) {
                // Dropdown Kapatma
                if (!event.target.closest('.dropdown-container')) {
                    document.querySelectorAll('[id^="attDropdown_"]').forEach(d => d.style.display =
                        'none');
                }

                // Modal Kapatma
                const editModal = document.getElementById('editAttachmentModal');
                const checkinModal = document.getElementById('checkinAttachmentModal');
                if (event.target === editModal) closeAttachmentModals();
                if (event.target === checkinModal) closeAttachmentModals();
            });

            function closePhysicalModal() {
                const modal = document.getElementById('dynamicPhysicalModal');
                if (modal) modal.style.display = 'none';
            }
            window.closePhysicalModal = closePhysicalModal;

            // --- DROPDOWN MENÜ KONTROLÜ (MODERN EVENT LISTENER) ---
            const docActionsBtn = document.getElementById('docActionsBtn');
            const docActionsMenu = document.getElementById('docActionsMenu');
            const dropdownContainer = document.querySelector('.dropdown-container');

            if (docActionsBtn && docActionsMenu) {
                docActionsBtn.addEventListener('click', function(event) {
                    event.stopPropagation(); // Tıklamanın sayfaya yayılmasını engelle

                    // Menü kapalıysa aç, açıksa kapat
                    if (docActionsMenu.style.display === 'none' || docActionsMenu.style.display === '') {
                        docActionsMenu.style.display = 'block';
                    } else {
                        docActionsMenu.style.display = 'none';
                    }
                });
            }
            // Menü dışına (sayfanın herhangi bir yerine) tıklanınca menüyü kapat
            document.addEventListener('click', function(event) {
                if (dropdownContainer && docActionsMenu && !dropdownContainer.contains(event.target)) {
                    docActionsMenu.style.display = 'none';
                }
            });
            // Modal dışına tıklandığında kapatma
            document.getElementById('dynamicPhysicalModal').addEventListener('click', (e) => {
                if (e.target === document.getElementById('dynamicPhysicalModal')) {
                    closePhysicalModal();
                }
            });
            // --- DİNAMİK FİZİKSEL MODAL KONTROLÜ (MODERN EVENT LISTENER) ---
            const physicalModal = document.getElementById('dynamicPhysicalModal');
            const physicalForm = document.getElementById('physicalForm');
            const physicalTitle = document.getElementById('physicalModalTitle');
            const physicalActionInput = document.getElementById('physicalAction');
            const physicalMethodInput = document.getElementById('physicalMethod');
            const physicalReceiverSection = document.getElementById('receiverSelection');
            const physicalSubmitBtn = document.getElementById('physicalSubmitBtn');
            const physicalLocationField = document.getElementById('locationField');

            // Modal Açma Fonksiyonu
            const openModal = (actionType, movementId = null) => {
                if (!physicalModal) return; // Modal yoksa işlem yapma

                physicalActionInput.value = actionType;

                if (actionType === 'initiate') {
                    physicalTitle.innerHTML =
                        '<i data-lucide="send" style="width: 20px; color: var(--accent-color);"></i> Evrak Devrini Başlat';
                    physicalForm.setAttribute('action', "{{ route('physical.store', $document->id) }}");
                    physicalMethodInput.value = 'POST';
                    physicalReceiverSection.style.display = 'block';
                    physicalLocationField.style.display = 'block';
                    physicalSubmitBtn.className = 'btn btn-primary';
                    physicalSubmitBtn.innerHTML = 'Zimmet İsteği Gönder';

                    // TomSelect varsa başlat (ÇOKLU SEÇİM VE SÜRÜKLE-BIRAK ÖZELLİĞİ İLE)
                    // --- TomSelect Ayarlarını Güncelle (openModal fonksiyonunun içindeki kısım) ---
                    const selectEl = document.getElementById('physicalReceiverSelect');

                    if (selectEl && !selectEl.tomselect) {
                        new TomSelect(selectEl, {
                            plugins: {
                                'remove_button': {
                                    title: 'Bu kişiyi kaldır',
                                },
                                'checkbox_options': {} // İsimlerin yanına tickbox ekleyen sihirli plugin
                            },
                            create: false,
                            placeholder: "-- Teslim edilecek kişi(leri) seçin --",
                            maxItems: null, // Sınırsız seçim hakkı
                            hideSelected: false, // Seçilenler listeden kaybolmasın (yanındaki tick kalksın/dolsun)
                            render: {
                                option: function(data, escape) {
                                    return `<div>
                    <span class="name">${escape(data.text)}</span>
                </div>`;
                                },
                                item: function(data, escape) {
                                    return `<div class="item">${escape(data.text)}</div>`;
                                }
                            }
                        });
                    }

                } else if (actionType === 'accept') {
                    physicalTitle.innerHTML =
                        '<i data-lucide="check-square" style="width: 20px; color: var(--success-color);"></i> Evrakı Teslim Al';
                    physicalForm.setAttribute('action', "{{ url('physical-movements') }}/" + movementId);
                    physicalMethodInput.value = 'PUT';
                    physicalReceiverSection.style.display = 'none';
                    physicalLocationField.style.display = 'block';
                    physicalSubmitBtn.className = 'btn btn-success';
                    physicalSubmitBtn.innerHTML = 'Teslim Aldım Onaylıyorum';
                } else if (actionType === 'reject') {
                    physicalTitle.innerHTML =
                        '<i data-lucide="x-circle" style="width: 20px; color: var(--danger-color);"></i> Evrakı Reddet';
                    physicalForm.setAttribute('action', "{{ url('physical-movements') }}/" + movementId);
                    physicalMethodInput.value = 'PUT';
                    physicalReceiverSection.style.display = 'none';
                    physicalLocationField.style.display = 'none';
                    physicalSubmitBtn.className = 'btn btn-danger';
                    physicalSubmitBtn.innerHTML = 'Reddet ve İade Et';
                }

                physicalModal.style.display = 'flex';
                lucide.createIcons();
            };
            window.openPhysicalModal = openModal;
            // --- VERSİYON DÜZENLEME MODAL FONKSİYONLARI ---
            window.openEditVersionModal = function(actionUrl, currentReason, versionNumber = '', fileName = '') {
                const form = document.getElementById('editVersionForm');
                const reasonEl = document.getElementById('editVersionReason');
                const verNumEl = document.getElementById('editVersionNumber');
                const titleEl = document.getElementById('editVersionModalTitle');
                const fileBox = document.getElementById('editVersionCurrentFileBox');
                const fileNameEl = document.getElementById('editVersionCurrentFileName');
                const fileInput = document.getElementById('editVersionFileInput');

                if (form) form.action = actionUrl;
                if (reasonEl) reasonEl.value = currentReason || '';
                if (verNumEl) verNumEl.value = versionNumber || '';
                if (fileInput) fileInput.value = '';
                if (titleEl) {
                    titleEl.textContent = versionNumber
                        ? 'Revizyonu Düzenle (v' + versionNumber + ')'
                        : 'Revizyonu Düzenle';
                }
                if (fileBox && fileNameEl) {
                    if (fileName) {
                        fileNameEl.textContent = fileName;
                        fileBox.style.display = 'block';
                    } else {
                        fileBox.style.display = 'none';
                    }
                }
                document.getElementById('editVersionModal').style.display = 'flex';
            };

            window.openEditVersionModalFromBtn = function(btn) {
                if (!btn) return;
                window.openEditVersionModal(
                    btn.getAttribute('data-action') || '',
                    btn.getAttribute('data-reason') || '',
                    btn.getAttribute('data-version-number') || '',
                    btn.getAttribute('data-filename') || ''
                );
            };

            window.closeVersionModal = function() {
                document.getElementById('editVersionModal').style.display = 'none';
            };

            window.openRollbackVersionModal = function(actionUrl, versionLabel) {
                const modal = document.getElementById('rollbackVersionModal');
                const form = document.getElementById('rollbackVersionForm');
                const label = document.getElementById('rollbackSourceVersionLabel');
                if (form) form.action = actionUrl;
                if (label) label.textContent = versionLabel;
                if (modal) modal.style.display = 'flex';
            };

            window.closeRollbackVersionModal = function() {
                const modal = document.getElementById('rollbackVersionModal');
                if (modal) modal.style.display = 'none';
            };

            const editVersionModal = document.getElementById('editVersionModal');
            if (editVersionModal) {
                editVersionModal.addEventListener('click', (e) => {
                    if (e.target === editVersionModal) closeVersionModal();
                });
            }
            // --- FİZİKSEL FORM AJAX GÖNDERİMİ ---
            const physicalErrorBox = document.getElementById('physicalErrorBox');

            if (physicalForm) {
                physicalForm.addEventListener('submit', function(e) {
                    e.preventDefault(); // Sayfanın klasik yolla yenilenmesini durdur

                    // Butonu yükleniyor moduna al
                    physicalSubmitBtn.disabled = true;
                    const originalBtnText = physicalSubmitBtn.innerHTML;
                    physicalSubmitBtn.innerHTML =
                        '<i data-lucide="loader" class="spin" style="width: 18px;"></i> Lütfen Bekleyin...';
                    lucide.createIcons();
                    if (physicalErrorBox) physicalErrorBox.style.display = 'none';

                    const formData = new FormData(this);
                    const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute(
                        'content');

                    fetch(this.getAttribute('action'), {
                            method: 'POST', // Form datasında _method=PUT var zaten
                            headers: {
                                'X-Requested-With': 'XMLHttpRequest', // Laravel'e AJAX olduğunu söyler
                                'Accept': 'application/json', // Hataları JSON olarak geri iste
                                'X-CSRF-TOKEN': csrfToken
                            },
                            body: formData
                        })
                        .then(async response => {
                            // Eğer Laravel'den hata dönerse (Örn: 422 Validation Hatası)
                            if (!response.ok) {
                                const data = await response.json();
                                let errorMsg = data.message || 'Bilinmeyen bir hata oluştu.';
                                if (response.status === 422 && data.errors) {
                                    errorMsg = Object.values(data.errors)[0][0]; // İlk hatayı al
                                }
                                throw new Error(errorMsg);
                            }

                            // Hata yoksa (Başarılıysa) sayfayı yenile ve güncel durumu göster
                            window.location.reload();
                        })
                        .catch(error => {
                            // Hatayı kutunun içine yaz ve göster
                            if (physicalErrorBox) {
                                physicalErrorBox.textContent = '⚠️ ' + error.message;
                                physicalErrorBox.style.display = 'block';
                            }
                            // Butonu eski haline getir
                            physicalSubmitBtn.disabled = false;
                            physicalSubmitBtn.innerHTML = originalBtnText;
                            lucide.createIcons();
                        });
                });
            }

            // Butonlara Tıklama Eventlerini Bağla
            const btnInitiate = document.getElementById('btnInitiatePhysical');
            if (btnInitiate) {
                btnInitiate.addEventListener('click', (e) => {
                    e.preventDefault();
                    openModal('initiate');
                });
            }
            const btnAssignPhysical = document.getElementById('openAssignPhysicalModal');
            if (btnAssignPhysical) {
                btnAssignPhysical.addEventListener('click', (e) => {
                    e.preventDefault();
                    openModal('initiate');
                });
            }

            // Tablo içindeki Accept/Reject butonları (Event Delegation mantığı)
            document.querySelectorAll('.btn-physical-action').forEach(btn => {
                btn.addEventListener('click', (e) => {
                    e.preventDefault();
                    const action = btn.getAttribute('data-action');
                    const id = btn.getAttribute('data-id');
                    openModal(action, id);
                });
            });
            // --- SAYFA YENİLENDİKTEN SONRA İLGİLİ SEKMİYE OTOMATİK DÖN ---
            const reopenTab = sessionStorage.getItem('dms_reopen_tab');
            if (reopenTab) {
                sessionStorage.removeItem('dms_reopen_tab');
                const tabLi = document.querySelector(`.tab-item[data-target="${reopenTab}"]`);
                if (tabLi) tabLi.click();
            }

            // --- TOPLU YENİ EK BELGE YÜKLEME MOTORU ---
            const attachmentFileInput = document.getElementById('attachmentFile');
            const attEntriesContainer = document.getElementById('attEntriesContainer');
            const uploadAttachmentForm = document.getElementById('uploadAttachmentForm');
            const attUploadError = document.getElementById('attUploadError');
            const attSubmitBtn = document.getElementById('attachmentSubmitBtn');
            const attSubmitText = document.getElementById('attachmentSubmitText');
            const attCommonDesc = document.getElementById('attCommonDescription');
            let attUploadEntries = [];

            function renderAttUploadEntries() {
                if (!attEntriesContainer) return;
                attEntriesContainer.innerHTML = '';

                if (attUploadEntries.length === 0) {
                    attEntriesContainer.style.display = 'none';
                    if (attSubmitText) attSubmitText.textContent = 'Ek Belgeleri Sisteme Yükle';
                    return;
                }

                attEntriesContainer.style.display = 'flex';
                if (attSubmitText) {
                    attSubmitText.textContent = attUploadEntries.length > 1
                        ? (attUploadEntries.length + ' Ek Belgeyi Sisteme Yükle')
                        : 'Ek Belgeyi Sisteme Yükle';
                }

                attUploadEntries.forEach((entry, idx) => {
                    const card = document.createElement('div');
                    card.style.cssText = 'border:1px solid #cbd5e1; border-radius:9px; padding:11px 13px; background:#f8fafc; display:flex; flex-direction:column; gap:8px;';

                    const header = document.createElement('div');
                    header.style.cssText = 'display:flex; justify-content:space-between; align-items:center; gap:8px;';

                    const fileMeta = document.createElement('div');
                    fileMeta.style.cssText = 'font-size:0.78rem; color:#475569; font-weight:600; overflow:hidden; text-overflow:ellipsis; white-space:nowrap;';
                    fileMeta.textContent = (idx + 1) + '. ' + entry.file.name + ' (' + (entry.file.size / (1024 * 1024)).toFixed(2) + ' MB)';

                    const removeBtn = document.createElement('button');
                    removeBtn.type = 'button';
                    removeBtn.textContent = '×';
                    removeBtn.title = 'Listeden çıkar';
                    removeBtn.style.cssText = 'background:#fee2e2; color:#b91c1c; border:none; border-radius:6px; width:24px; height:24px; font-weight:800; cursor:pointer; flex-shrink:0;';
                    removeBtn.addEventListener('click', () => {
                        attUploadEntries.splice(idx, 1);
                        renderAttUploadEntries();
                    });

                    header.appendChild(fileMeta);
                    header.appendChild(removeBtn);

                    const rowInputs = document.createElement('div');
                    rowInputs.style.cssText = 'display:grid; grid-template-columns:1fr 1fr; gap:8px;';

                    const titleInput = document.createElement('input');
                    titleInput.type = 'text';
                    titleInput.value = entry.title;
                    titleInput.placeholder = 'Ek Belge Başlığı *';
                    titleInput.required = true;
                    titleInput.style.cssText = 'width:100%; padding:7px 9px; border:1px solid #cbd5e1; border-radius:6px; font-size:0.82rem; font-weight:600; background:#fff;';
                    titleInput.addEventListener('input', e => { entry.title = e.target.value; });

                    const descInput = document.createElement('input');
                    descInput.type = 'text';
                    descInput.value = entry.description;
                    descInput.placeholder = 'Açıklama (Opsiyonel)';
                    descInput.style.cssText = 'width:100%; padding:7px 9px; border:1px solid #cbd5e1; border-radius:6px; font-size:0.82rem; background:#fff;';
                    descInput.addEventListener('input', e => { entry.description = e.target.value; });

                    rowInputs.appendChild(titleInput);
                    rowInputs.appendChild(descInput);

                    card.appendChild(header);
                    card.appendChild(rowInputs);
                    attEntriesContainer.appendChild(card);
                });
            }

            if (attachmentFileInput) {
                attachmentFileInput.addEventListener('change', function(e) {
                    const files = Array.from(e.target.files || []);
                    files.forEach(file => {
                        const dup = attUploadEntries.some(it => it.file.name === file.name && it.file.size === file.size && it.file.lastModified === file.lastModified);
                        if (dup) return;
                        if (attUploadEntries.length >= 30) return;
                        const defaultTitle = file.name.replace(/\.[^/.]+$/, '');
                        attUploadEntries.push({ file, title: defaultTitle, description: '' });
                    });
                    attachmentFileInput.value = '';
                    if (attUploadError) attUploadError.style.display = 'none';
                    renderAttUploadEntries();
                });
            }

            if (uploadAttachmentForm) {
                uploadAttachmentForm.addEventListener('submit', async function(e) {
                    e.preventDefault();
                    if (attUploadError) attUploadError.style.display = 'none';

                    if (attUploadEntries.length === 0) {
                        if (attUploadError) {
                            attUploadError.textContent = '⚠️ Lütfen yüklemek için en az bir ek dosya seçin.';
                            attUploadError.style.display = 'block';
                        }
                        return;
                    }

                    const fd = new FormData();
                    fd.append('_token', '{{ csrf_token() }}');
                    fd.append('description', attCommonDesc ? attCommonDesc.value.trim() : '');
                    attUploadEntries.forEach(entry => {
                        fd.append('files[]', entry.file);
                        fd.append('titles[]', (entry.title || '').trim());
                        fd.append('descriptions[]', (entry.description || '').trim());
                    });

                    const origBtnText = attSubmitText ? attSubmitText.textContent : '';
                    if (attSubmitBtn) attSubmitBtn.disabled = true;
                    if (attSubmitText) {
                        attSubmitText.textContent = attUploadEntries.length > 1
                            ? (attUploadEntries.length + ' Ek Belge Yükleniyor...')
                            : 'Yükleniyor...';
                    }

                    try {
                        const res = await fetch(uploadAttachmentForm.action, {
                            method: 'POST',
                            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                            body: fd
                        });
                        const data = await res.json().catch(() => ({}));
                        if (res.ok && data.success) {
                            sessionStorage.setItem('dms_reopen_tab', 'tab-attachments');
                            window.location.reload();
                        } else {
                            let errMsg = data.message || 'Ek belgeler yüklenirken hata oluştu.';
                            if (data.errors) {
                                const firstErr = Object.values(data.errors)[0];
                                if (Array.isArray(firstErr) && firstErr[0]) errMsg = firstErr[0];
                            }
                            if (attUploadError) {
                                attUploadError.textContent = '⚠️ ' + errMsg;
                                attUploadError.style.display = 'block';
                            }
                        }
                    } catch (err) {
                        if (attUploadError) {
                            attUploadError.textContent = '⚠️ Sunucuya bağlanırken ağ hatası oluştu.';
                            attUploadError.style.display = 'block';
                        }
                    } finally {
                        if (attSubmitBtn) attSubmitBtn.disabled = false;
                        if (attSubmitText) attSubmitText.textContent = origBtnText;
                    }
                });
            }

            // --- TOPLU EK BELGE REVİZYON (CHECK-IN) MOTORU ---
            const attCheckinFileInput = document.getElementById('attCheckinFileInput');
            const attCheckinEntriesContainer = document.getElementById('attCheckinEntriesContainer');
            const checkinAttachmentForm = document.getElementById('checkinAttachmentForm');
            const attCheckinError = document.getElementById('attCheckinError');
            const attCheckinSubmitBtn = document.getElementById('attCheckinSubmitBtn');
            const attCheckinSubmitText = document.getElementById('attCheckinSubmitText');
            const attCheckinCommonReason = document.getElementById('attCheckinCommonReason');

            function nextSuggestedAttVersion() {
                const nums = [...activeAttExistingVersions, ...attCheckinEntries.map(e => String(e.versionNumber || ''))]
                    .map(v => parseInt(String(v).replace(/^[vV]/, ''), 10))
                    .filter(n => !isNaN(n));
                const maxNum = nums.length > 0 ? Math.max(...nums) : 0;
                return String(maxNum + 1);
            }

            window.__renderAttCheckinEntries = function() {
                if (!attCheckinEntriesContainer) return;
                attCheckinEntriesContainer.innerHTML = '';

                if (attCheckinEntries.length === 0) {
                    attCheckinEntriesContainer.style.display = 'none';
                    if (attCheckinSubmitText) attCheckinSubmitText.textContent = 'Yeni Versiyon Olarak Yükle';
                    return;
                }

                attCheckinEntriesContainer.style.display = 'flex';
                if (attCheckinSubmitText) {
                    attCheckinSubmitText.textContent = attCheckinEntries.length > 1
                        ? (attCheckinEntries.length + ' Revizyonu Yükle')
                        : 'Yeni Versiyon Olarak Yükle';
                }

                attCheckinEntries.forEach((entry, idx) => {
                    const card = document.createElement('div');
                    card.style.cssText = 'border:1px solid #cbd5e1; border-radius:9px; padding:10px 12px; background:#f8fafc; display:flex; flex-direction:column; gap:7px;';

                    const head = document.createElement('div');
                    head.style.cssText = 'display:flex; justify-content:space-between; align-items:center; gap:8px;';

                    const nameEl = document.createElement('div');
                    nameEl.style.cssText = 'font-size:0.78rem; color:#334155; font-weight:600; overflow:hidden; text-overflow:ellipsis; white-space:nowrap;';
                    nameEl.textContent = entry.file.name + ' (' + (entry.file.size / (1024 * 1024)).toFixed(2) + ' MB)';

                    const rmBtn = document.createElement('button');
                    rmBtn.type = 'button';
                    rmBtn.textContent = '×';
                    rmBtn.style.cssText = 'background:#fee2e2; color:#b91c1c; border:none; border-radius:6px; width:24px; height:24px; font-weight:800; cursor:pointer; flex-shrink:0;';
                    rmBtn.addEventListener('click', () => {
                        attCheckinEntries.splice(idx, 1);
                        window.__renderAttCheckinEntries();
                    });

                    head.appendChild(nameEl);
                    head.appendChild(rmBtn);

                    const grid = document.createElement('div');
                    grid.style.cssText = 'display:grid; grid-template-columns:120px 1fr; gap:8px;';

                    const verInput = document.createElement('input');
                    verInput.type = 'text';
                    verInput.value = entry.versionNumber;
                    verInput.placeholder = 'Rev. No (Örn: 2)';
                    verInput.style.cssText = 'width:100%; padding:6px 8px; border:1px solid #cbd5e1; border-radius:6px; font-size:0.82rem; font-weight:700; background:#fff;';
                    verInput.addEventListener('input', e => { entry.versionNumber = e.target.value; });

                    const noteInput = document.createElement('input');
                    noteInput.type = 'text';
                    noteInput.value = entry.reason;
                    noteInput.placeholder = 'Revizyon Notu (Opsiyonel)';
                    noteInput.style.cssText = 'width:100%; padding:6px 8px; border:1px solid #cbd5e1; border-radius:6px; font-size:0.82rem; background:#fff;';
                    noteInput.addEventListener('input', e => { entry.reason = e.target.value; });

                    grid.appendChild(verInput);
                    grid.appendChild(noteInput);

                    card.appendChild(head);
                    card.appendChild(grid);
                    attCheckinEntriesContainer.appendChild(card);
                });
            };

            if (attCheckinFileInput) {
                attCheckinFileInput.addEventListener('change', function(e) {
                    Array.from(e.target.files || []).forEach(file => {
                        if (attCheckinEntries.length >= 30) return;
                        attCheckinEntries.push({
                            file,
                            versionNumber: nextSuggestedAttVersion(),
                            reason: ''
                        });
                    });
                    attCheckinFileInput.value = '';
                    if (attCheckinError) attCheckinError.style.display = 'none';
                    window.__renderAttCheckinEntries();
                });
            }

            if (checkinAttachmentForm) {
                checkinAttachmentForm.addEventListener('submit', async function(e) {
                    e.preventDefault();
                    if (attCheckinError) attCheckinError.style.display = 'none';

                    if (attCheckinEntries.length === 0) {
                        if (attCheckinError) {
                            attCheckinError.textContent = '⚠️ Lütfen yüklemek için en az bir revizyon dosyası seçin.';
                            attCheckinError.style.display = 'block';
                        }
                        return;
                    }

                    const seen = new Set();
                    for (const entry of attCheckinEntries) {
                        const cleanVer = String(entry.versionNumber || '').trim().replace(/^[vV]/, '');
                        if (!cleanVer || !/^[0-9]+(\.[0-9]+)?$/.test(cleanVer)) {
                            attCheckinError.textContent = `⚠️ "${entry.file.name}" için geçerli bir revizyon numarası girin (Örn: 2, 3, 1.1).`;
                            attCheckinError.style.display = 'block';
                            return;
                        }
                        if (activeAttExistingVersions.includes(cleanVer)) {
                            attCheckinError.textContent = `⚠️ Bu ek belgede v${cleanVer} numaralı sürüm zaten kayıtlı.`;
                            attCheckinError.style.display = 'block';
                            return;
                        }
                        if (seen.has(cleanVer)) {
                            attCheckinError.textContent = `⚠️ Listede v${cleanVer} revizyon numarası birden fazla kez girilmiş.`;
                            attCheckinError.style.display = 'block';
                            return;
                        }
                        seen.add(cleanVer);
                    }

                    const fd = new FormData();
                    fd.append('_token', '{{ csrf_token() }}');
                    fd.append('revision_reason', attCheckinCommonReason ? attCheckinCommonReason.value.trim() : '');
                    attCheckinEntries.forEach(entry => {
                        fd.append('files[]', entry.file);
                        fd.append('version_numbers[]', String(entry.versionNumber || '').trim().replace(/^[vV]/, ''));
                        fd.append('revision_reasons[]', (entry.reason || '').trim());
                    });

                    const origText = attCheckinSubmitText ? attCheckinSubmitText.textContent : '';
                    if (attCheckinSubmitBtn) attCheckinSubmitBtn.disabled = true;
                    if (attCheckinSubmitText) attCheckinSubmitText.textContent = 'Yükleniyor...';

                    try {
                        const res = await fetch(checkinAttachmentForm.action, {
                            method: 'POST',
                            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                            body: fd
                        });
                        const data = await res.json().catch(() => ({}));
                        if (res.ok && data.success) {
                            sessionStorage.setItem('dms_reopen_tab', 'tab-attachments');
                            window.location.reload();
                        } else {
                            let errMsg = data.message || 'Revizyonlar yüklenirken hata oluştu.';
                            if (data.errors) {
                                const firstErr = Object.values(data.errors)[0];
                                if (Array.isArray(firstErr) && firstErr[0]) errMsg = firstErr[0];
                            }
                            attCheckinError.textContent = '⚠️ ' + errMsg;
                            attCheckinError.style.display = 'block';
                        }
                    } catch (err) {
                        attCheckinError.textContent = '⚠️ Sunucuya bağlanırken ağ hatası oluştu.';
                        attCheckinError.style.display = 'block';
                    } finally {
                        if (attCheckinSubmitBtn) attCheckinSubmitBtn.disabled = false;
                        if (attCheckinSubmitText) attCheckinSubmitText.textContent = origText;
                    }
                });
            }
            // Modal Kapatma
            document.querySelectorAll('#dynamicPhysicalModal .close-modal').forEach(btn => {
                btn.addEventListener('click', () => {
                    physicalModal.style.display = 'none';
                });
            });

            if (physicalModal) {
                physicalModal.addEventListener('click', (e) => {
                    if (e.target === physicalModal) physicalModal.style.display = 'none';
                });
            }
            // TomSelect ile Serbest E-Posta Giriş Mekanizması ve Sık Kullanılanlar Önerisi
            const emailSelect = document.getElementById('externalEmailsSelect');
            if (emailSelect) {
                // Backend'den gelen düz array'i TomSelect'in anlayacağı {value: '...', text: '...'} formatına çeviriyoruz
                const frequentEmailsRaw = @json($frequentEmails ?? []);
                const suggestionOptions = frequentEmailsRaw.map(email => {
                    return {
                        value: email,
                        text: email
                    };
                });

                new TomSelect(emailSelect, {
                    plugins: ['remove_button'],
                    options: suggestionOptions,
                    valueField: 'value',
                    labelField: 'text',
                    searchField: ['text', 'value'],
                    openOnFocus: true,
                    maxOptions: 100,
                    selectOnTab: true,
                    createFilter: /^[^\s@]+@[^\s@]+\.[^\s@]+$/,
                    create: function(input) {
                        const trimmed = input.trim();
                        if (/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(trimmed)) {
                            return { value: trimmed, text: trimmed };
                        }
                        return false;
                    },
                    createOnBlur: true,
                    persist: false,
                    placeholder: "{{ __('E-posta yazın veya daha önce kullandıklarınızdan seçin...') }}",
                    render: {
                        option: function(data, escape) {
                            return `
                                <div style="display: flex; align-items: center; gap: 8px; padding: 8px 12px;">
                                    <i data-lucide="history" style="width: 14px; color: var(--text-muted); flex-shrink: 0;"></i>
                                    <span>${escape(data.text)}</span>
                                </div>`;
                        },
                        option_create: function(data, escape) {
                            return `<div class="create" style="padding: 8px 12px;">+ Yeni e-posta ekle: <strong>${escape(data.input)}</strong></div>`;
                        },
                        no_results: function() {
                            return `<div class="no-results" style="padding: 8px 12px; color: #64748b; font-size: 0.82rem;">Geçerli bir e-posta adresi yazıp Enter'a basın...</div>`;
                        }
                    },
                    onDropdownOpen: function() {
                        if (typeof lucide !== 'undefined') lucide.createIcons();
                    }
                });
            }
            class DocumentAssistantChat {
                constructor(documentId, csrfToken) {
                    this.documentId = documentId;
                    this.csrfToken = csrfToken;
                    this.chatBox = document.getElementById('chatBox');
                    this.chatInput = document.getElementById('chatInput');
                    this.sendBtn = document.getElementById('chatSendBtn');
                    this.tooltip = document.getElementById('aiWelcomeTooltip');
                    this.isProcessing = false;

                    this.init();
                }

                init() {
                    // Event Listener'lar
                    this.chatInput.addEventListener('keypress', (e) => {
                        if (e.key === 'Enter') this.sendMessage();
                    });
                    this.sendBtn.addEventListener('click', () => this.sendMessage());

                    // Dikkat çekici balonu (tooltip) 1.5 saniye sonra göster
                    setTimeout(() => {
                        if (this.tooltip) this.tooltip.classList.add('show');
                    }, 1500);

                    // Tab değiştiğinde balonu gizle
                    document.querySelectorAll('.tab-item').forEach(tab => {
                        tab.addEventListener('click', () => {
                            if (this.tooltip) this.tooltip.classList.remove('show');
                        });
                    });
                }

                async sendMessage() {
                    const message = this.chatInput.value.trim();
                    if (!message || this.isProcessing) return;

                    this.isProcessing = true;
                    this.toggleInputState(true);

                    // Kullanıcı mesajını ekle (Markdown parse edilmez, düz metin)
                    this.appendMessage(message, 'chat-user');

                    // Yükleniyor animasyonunu göster
                    const loaderId = this.showLoader();

                    try {
                        const response = await fetch('{{ route('documents.chat') }}', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': this.csrfToken
                            },
                            body: JSON.stringify({
                                document_id: this.documentId,
                                message: message
                            })
                        });

                        const data = await response.json();
                        this.removeLoader(loaderId);

                        if (response.ok && data.status === 'success') {
                            // Yapay zeka cevabını ekle (marked.js ile parse ederek)
                            const parsedHtml = marked.parse(data.answer);
                            this.appendMessage(parsedHtml, 'chat-ai', true);
                        } else {
                            this.appendMessage('⚠️ ' + (data.message || 'Sistemsel bir hata oluştu.'),
                                'chat-error', true);
                        }

                    } catch (error) {
                        this.removeLoader(loaderId);
                        this.appendMessage('⚠️ Sunucu ile bağlantı kurulamadı.', 'chat-error', true);
                    } finally {
                        this.isProcessing = false;
                        this.toggleInputState(false);
                        this.chatInput.focus();
                        lucide.createIcons(); // Yeni eklenen ikonları işle
                    }
                }

                appendMessage(content, typeClass, isHtml = false) {
                    const bubble = document.createElement('div');
                    bubble.className = `chat-bubble ${typeClass}`;

                    if (isHtml) {
                        bubble.innerHTML = content;
                    } else {
                        bubble.textContent = content;
                    }

                    this.chatBox.appendChild(bubble);
                    this.scrollToBottom();
                }

                showLoader() {
                    const loaderId = 'loader-' + Date.now();
                    const loaderHtml = `
                <div class="typing-indicator">
                    <span></span><span></span><span></span>
                </div>
            `;

                    const bubble = document.createElement('div');
                    bubble.id = loaderId;
                    bubble.className = 'chat-bubble chat-ai loading-bubble';
                    bubble.innerHTML = loaderHtml;

                    this.chatBox.appendChild(bubble);
                    this.scrollToBottom();
                    return loaderId;
                }

                removeLoader(loaderId) {
                    const loader = document.getElementById(loaderId);
                    if (loader) loader.remove();
                }

                toggleInputState(disabled) {
                    this.chatInput.disabled = disabled;
                    this.sendBtn.disabled = disabled;
                    if (disabled) {
                        this.chatInput.style.opacity = '0.7';
                        this.sendBtn.style.opacity = '0.7';
                    } else {
                        this.chatInput.style.opacity = '1';
                        this.chatInput.value = '';
                        this.sendBtn.style.opacity = '1';
                    }
                }

                scrollToBottom() {
                    this.chatBox.style.scrollBehavior = 'smooth';
                    this.chatBox.scrollTop = this.chatBox.scrollHeight;
                }
            }

            // Sınıfı başlat
            new DocumentAssistantChat({{ $document->id }}, '{{ csrf_token() }}');
            // --- DİNAMİK VERSİYON ÖNİZLEME MODALI KONTROLÜ ---
            const previewVersionModal = document.getElementById('previewVersionModal');
            const previewVersionContent = document.getElementById('previewVersionContent');
            const previewVersionTitle = document.getElementById('previewVersionTitle');

            // Modal Kapatma (Hem butondan hem dışarı tıklayarak)
            window.closePreviewVersionModal = function() {
                if(previewVersionModal) {
                    previewVersionModal.style.display = 'none';
                    previewVersionContent.innerHTML = ''; // İframe memory leak'i ve arkada ses çalmasını engeller
                }
            };

            if (previewVersionModal) {
                previewVersionModal.addEventListener('click', (e) => {
                    if (e.target === previewVersionModal) closePreviewVersionModal();
                });
            }

            // Tıklanan versiyona göre modalı doldur ve aç
            document.querySelectorAll('.btn-preview-version').forEach(btn => {
                btn.addEventListener('click', function(e) {
                    e.preventDefault();
                    
                    const url = this.getAttribute('data-url');
                    const mime = this.getAttribute('data-mime').toLowerCase();
                    const versionStr = this.getAttribute('data-version');

                    // Başlığı Güncelle
                    previewVersionTitle.textContent = `Versiyon v${versionStr} Önizlemesi`;

                    // İçeriği MIME Tipine Göre Oluştur (Mevcut tab-preview ile aynı mantık)
                    let contentHtml = '';

                    if (mime.includes('pdf')) {
                        contentHtml = `<iframe src="${url}#toolbar=0&navpanes=0&scrollbar=0&view=FitH" width="100%" height="100%" style="border: none; border-radius: 4px;"></iframe>`;
                    } else if (mime.startsWith('image/')) {
                        contentHtml = `<img src="${url}" alt="Versiyon v${versionStr}" style="max-width: 100%; max-height: 100%; object-fit: contain; box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1);">`;
                    } else {
                        // Önizlenemeyen formatlar için Fallback UI
                        contentHtml = `
                            <div style="display: flex; flex-direction: column; align-items: center; justify-content: center; height: 100%; color: var(--text-muted); text-align: center;">
                                <i data-lucide="file-x" style="width: 48px; height: 48px; margin-bottom: 15px; opacity: 0.5;"></i>
                                <p>{{ __('Bu dosya formatı') }} (${mime || 'Bilinmiyor'}) {{ __('tarayıcıda önizlenemez.') }}</p>
                                <a href="${url}&download=1" class="btn btn-primary mt-15">
                                    <i data-lucide="download" style="width: 16px; margin-right: 5px;"></i>
                                    {{ __('Dosyayı Bilgisayara İndir') }}
                                </a>
                            </div>
                        `;
                    }

                    // İçeriği Bas, Lucide İkonlarını Çiz ve Modalı Aç
                    previewVersionContent.innerHTML = contentHtml;
                    lucide.createIcons(); // Fallback HTML içindeki ikonları yükle
                    previewVersionModal.style.display = 'flex';
                });
            });
        });
    </script>

    <style>
        /* Spin animasyonu (Ajax yüklenirken) */
        @keyframes spin {
            from {
                transform: rotate(0deg);
            }

            to {
                transform: rotate(360deg);
            }
        }

        .spin {
            animation: spin 1s linear infinite;
        }

        /* Timeline Card Hover Animasyonu */
        .approval-card:hover {
            transform: translateX(4px);
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.05);
        }

        /* Timeline CSS */
        .timeline {
            border-left: 2px solid var(--border-color);
            padding-left: 20px;
            margin-left: 10px;
            margin-top: 10px;
        }

        .timeline-item {
            position: relative;
            margin-bottom: 20px;
        }

        .timeline-marker {
            position: absolute;
            width: 14px;
            height: 14px;
            border-radius: 50%;
            left: -28px;
            top: 15px;
            border: 3px solid #fff;
            box-shadow: 0 0 0 2px var(--border-color);
        }

        .bg-success {
            background-color: var(--success-color) !important;
        }

        .bg-warning {
            background-color: var(--warning-color) !important;
        }

        .bg-danger {
            background-color: var(--danger-color) !important;
        }

        /* TomSelect Tickbox Güzelleştirme */
        .ts-dropdown .option {
            display: flex;
            align-items: center;
            padding: 8px 12px;
        }

        .ts-dropdown .option input[type="checkbox"] {
            margin-right: 10px;
            cursor: pointer;
        }

        .ts-control .item {
            background-color: var(--primary-color) !important;
            color: white !important;
            border-radius: 4px !important;
            padding: 2px 8px !important;
        }

        /* Modern Dropdown Menü Stilleri */
        .dropdown-item {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 10px 16px;
            color: var(--text-color);
            text-decoration: none;
            background: transparent;
            border: none;
            font-size: 0.9rem;
            font-family: inherit;
            cursor: pointer;
            transition: background 0.2s;
        }

        .dropdown-item i {
            width: 16px;
            color: var(--text-muted);
        }

        .dropdown-item:hover {
            background: #f1f5f9;
            color: var(--primary-color);
        }

        .dropdown-item:hover i {
            color: var(--primary-color);
        }

        .dropdown-item.hover-danger:hover {
            background: #fef2f2;
            color: var(--danger-color);
        }

        .dropdown-item.hover-danger:hover i {
            color: var(--danger-color);
        }

        .w-100 {
            width: 100%;
        }

        .text-left {
            text-align: left;
        }

        .text-danger {
            color: var(--danger-color);
        }

        /* --- AI ASİSTAN GLASSMORPHISM UI --- */
        .rag-chat-container {
            display: flex;
            flex-direction: column;
            height: 650px;
            background: rgba(255, 255, 255, 0.4);
            backdrop-filter: blur(20px);
            -webkit-backdrop-filter: blur(20px);
            border: 1px solid rgba(255, 255, 255, 0.8);
            border-radius: 16px;
            box-shadow: 0 10px 40px -10px rgba(0, 0, 0, 0.08), inset 0 0 0 1px rgba(255, 255, 255, 0.5);
            overflow: hidden;
        }

        .rag-chat-header {
            padding: 16px 20px;
            background: rgba(255, 255, 255, 0.7);
            border-bottom: 1px solid rgba(226, 232, 240, 0.8);
        }

        .rag-chat-messages {
            flex: 1;
            padding: 24px;
            overflow-y: auto;
            display: flex;
            flex-direction: column;
            gap: 16px;
            scroll-behavior: smooth;
        }

        .chat-bubble {
            max-width: 85%;
            padding: 14px 18px;
            border-radius: 14px;
            font-size: 0.95rem;
            line-height: 1.6;
            word-wrap: break-word;
            box-shadow: 0 2px 5px rgba(0, 0, 0, 0.02);
        }

        /* Markdown İçi Düzenlemeler */
        .chat-bubble p {
            margin-bottom: 0.75rem;
        }

        .chat-bubble p:last-child {
            margin-bottom: 0;
        }

        .chat-bubble ul,
        .chat-bubble ol {
            padding-left: 1.5rem;
            margin-bottom: 0.75rem;
        }

        .chat-bubble li {
            margin-bottom: 0.25rem;
        }

        .chat-bubble strong {
            color: var(--primary-color);
            font-weight: 700;
        }

        .chat-user {
            align-self: flex-end;
            background: linear-gradient(135deg, #1e3a8a, #3b82f6);
            color: white;
            border-bottom-right-radius: 4px;
        }

        .chat-ai {
            align-self: flex-start;
            background: rgba(255, 255, 255, 0.95);
            color: #334155;
            border: 1px solid #e2e8f0;
            border-bottom-left-radius: 4px;
        }

        .chat-error {
            align-self: flex-start;
            background: #fef2f2;
            color: #991b1b;
            border: 1px solid #fecaca;
            border-bottom-left-radius: 4px;
        }

        .rag-chat-input-area {
            padding: 16px 20px;
            background: rgba(255, 255, 255, 0.7);
            border-top: 1px solid rgba(226, 232, 240, 0.8);
            display: flex;
            gap: 12px;
        }

        .rag-input {
            flex: 1;
            padding: 12px 16px;
            border-radius: 10px;
            border: 1px solid #cbd5e1;
            background: rgba(255, 255, 255, 0.9);
            outline: none;
            font-size: 0.95rem;
            transition: all 0.2s;
            box-shadow: inset 0 2px 4px rgba(0, 0, 0, 0.02);
        }

        .rag-input:focus {
            background: #ffffff;
            border-color: var(--primary-color);
            box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.1);
        }

        .rag-btn {
            padding: 0 20px;
            background: var(--primary-color);
            color: white;
            border: none;
            border-radius: 10px;
            cursor: pointer;
            transition: all 0.2s;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .rag-btn:hover:not(:disabled) {
            background: #1e3a8a;
            transform: translateY(-1px);
        }

        /* Yükleniyor Animasyonu */
        .typing-indicator {
            display: flex;
            gap: 4px;
            align-items: center;
            padding: 4px;
        }

        .typing-indicator span {
            width: 6px;
            height: 6px;
            background: #94a3b8;
            border-radius: 50%;
            animation: bounce 1.4s infinite ease-in-out both;
        }

        .typing-indicator span:nth-child(1) {
            animation-delay: -0.32s;
        }

        .typing-indicator span:nth-child(2) {
            animation-delay: -0.16s;
        }

        @keyframes bounce {

            0%,
            80%,
            100% {
                transform: scale(0);
            }

            40% {
                transform: scale(1);
            }
        }

        /* Tooltip Animasyonu */
        .ai-tooltip {
            position: absolute;
            left: 100%;
            top: 50%;
            transform: translateY(-50%) translateX(0px);
            background: var(--primary-color);
            color: white;
            padding: 6px 12px;
            border-radius: 6px;
            font-size: 0.75rem;
            font-weight: 600;
            white-space: nowrap;
            opacity: 0;
            pointer-events: none;
            transition: all 0.4s cubic-bezier(0.68, -0.55, 0.265, 1.55);
            z-index: 10;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1);
        }

        .ai-tooltip::before {
            content: '';
            position: absolute;
            left: -4px;
            top: 50%;
            transform: translateY(-50%);
            border-width: 5px 5px 5px 0;
            border-style: solid;
            border-color: transparent var(--primary-color) transparent transparent;
        }

        .ai-tooltip.show {
            opacity: 1;
            transform: translateY(-50%) translateX(15px);
        }

        /* --- YENİ EKLENEN KÜNYE (SHINY BADGE) CSS KODLARI --- */
        .shiny-doc-badge {
            display: inline-flex;
            align-items: center;
            /* Mavi, Lacivert ve Mor tonlarında yanardöner geçiş */
            background: linear-gradient(110deg, #1e3a8a, #4338ca, #6d28d9, #3b82f6, #1e3a8a);
            background-size: 300% 100%;
            animation: badgeShine 4s linear infinite;
            color: #ffffff;
            padding: 6px 16px;
            border-radius: 50px;
            /* Şık hap görünümü */
            font-size: 0.85rem;
            font-weight: 500;
            margin-bottom: 12px;
            /* Kurumsal yapıyı bozmayan ama derinlik katan gölge ve iç parlama (inset) */
            box-shadow: 0 4px 15px -3px rgba(79, 70, 229, 0.4), inset 0 1px 2px rgba(255, 255, 255, 0.3);
            border: 1px solid rgba(255, 255, 255, 0.15);
            letter-spacing: 0.3px;
        }

        .shiny-doc-badge .badge-item {
            display: flex;
            align-items: center;
            gap: 6px;
        }

        /* Versiyon numarasını özellikle vurguluyoruz */
        .shiny-doc-badge .badge-version {
            font-weight: 800;
            font-size: 0.95rem;
            color: #f8fafc;
            text-shadow: 0 1px 2px rgba(0, 0, 0, 0.3);
        }

        /* Bilgiler arası şık nokta ayırıcı */
        .shiny-doc-badge .badge-divider {
            width: 4px;
            height: 4px;
            background-color: rgba(255, 255, 255, 0.5);
            border-radius: 50%;
            margin: 0 12px;
        }

        /* Arkaplanın kayarak parlamasını sağlayan animasyon */
        @keyframes badgeShine {
            0% {
                background-position: 100% 0;
            }

            100% {
                background-position: -200% 0;
            }
        }

        /* --- ISO EKSİK MADDE TIKLA-DÜZELT VE YANAR-DÖNER VURGU --- */
        .iso-check-actionable {
            transition: transform 0.15s ease, box-shadow 0.15s ease, border-color 0.15s ease;
        }
        .iso-check-actionable:hover,
        .iso-check-actionable:focus {
            transform: translateY(-2px);
            box-shadow: 0 6px 16px rgba(37, 99, 235, 0.16);
            border-color: #2563eb !important;
            outline: none;
        }
        .iso-rec-actionable {
            transition: background 0.15s ease, border-color 0.15s ease, transform 0.15s ease;
        }
        .iso-rec-actionable:hover {
            background: #fef9c3 !important;
            border-color: #d97706 !important;
            transform: translateX(2px);
        }
        .iso-fix-pill {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            font-size: 0.72rem;
            font-weight: 800;
            color: #1d4ed8;
            background: #eff6ff;
            border: 1px solid #93c5fd;
            padding: 2px 9px;
            border-radius: 999px;
            white-space: nowrap;
        }
        .iso-check-actionable:hover .iso-fix-pill,
        .iso-rec-actionable:hover .iso-fix-pill {
            background: #2563eb;
            color: #ffffff;
            border-color: #2563eb;
        }
        @keyframes isoTargetPulse {
            0%, 100% {
                box-shadow: 0 0 0 0 rgba(245, 158, 11, 0.0), 0 0 0 2px #f59e0b;
            }
            50% {
                box-shadow: 0 0 0 8px rgba(245, 158, 11, 0.28), 0 0 22px 2px rgba(37, 99, 235, 0.35);
            }
        }
        .iso-target-pulse {
            border-radius: 10px;
            animation: isoTargetPulse 1.05s ease-in-out infinite;
        }
    </style>
@endpush
