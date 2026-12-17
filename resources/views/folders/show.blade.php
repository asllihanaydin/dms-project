@extends('layouts.app')

@section('content')
    @include('folders.partials.share-folder-modal')

    <div class="explorer-breadcrumb flex-between mb-20"
        style="background: var(--surface-color); padding: 20px; border-radius: var(--border-radius); border: 1px solid var(--border-color); box-shadow: var(--card-shadow);">

        <div class="breadcrumb-path"
            style="display: flex; align-items: center; gap: 8px; font-size: 1.1rem; flex-wrap: wrap;">
            <a href="{{ route('folders.index') }}" class="crumb-link"
                style="display: flex; align-items: center; gap: 6px; color: var(--text-muted); text-decoration: none;">
                <i data-lucide="home" style="width: 18px;"></i> {{ __('Ana Dizin') }}
            </a>
            @foreach ($breadcrumbs as $crumb)
                <i data-lucide="chevron-right" style="width: 16px; color: #cbd5e1;"></i>
                @if ($loop->last)
                    <span class="crumb-current"
                        style="font-weight: 600; color: var(--primary-color);">{{ $crumb->name }}</span>
                @else
                    <a href="{{ route('folders.show', $crumb->id) }}" class="crumb-link"
                        style="color: var(--text-muted); text-decoration: none;">{{ $crumb->name }}</a>
                @endif
            @endforeach
        </div>

        <div class="explorer-actions" style="display: flex; gap: 10px; flex-wrap: wrap;">
            @php
                $dmsPinnedIds = app(\App\Services\UserWorkspaceService::class)->getWorkspaceData(auth()->user())['pinned_folder_ids'] ?? [];
                $isCurrentFolderPinned = in_array($folder->id, $dmsPinnedIds, true);
            @endphp
            <button type="button"
                class="btn dms-pin-folder-btn {{ $isCurrentFolderPinned ? 'is-pinned' : '' }}"
                data-folder-id="{{ $folder->id }}"
                data-folder-name="{{ $folder->name }}"
                title="{{ $isCurrentFolderPinned ? __('Sabitlemeyi Kaldır') : __('Sol Menüye ve Çalışma Masasına Sabitle') }}"
                style="padding: 10px 15px;">
                <i data-lucide="pin" style="width: 17px; height: 17px;"></i>
                <span class="dms-pin-label">{{ $isCurrentFolderPinned ? __('Sabitlendi') : __('Sabitle') }}</span>
            </button>

            @if (auth()->user()->hasAnyRole(['Super Admin', 'Admin']) || auth()->id() === 1)
                <a href="{{ route('folders.edit', $folder->id) }}" class="btn btn-outline-secondary"
                    style="display: flex; align-items: center; gap: 8px; padding: 10px 15px; background: #fff;">
                    <i data-lucide="settings" style="width: 18px; color: var(--text-muted);"></i> {{ __('Düzenle') }}
                </a>
            @endif

            @can('delete', $folder)
                <form action="{{ route('folders.destroy', $folder->id) }}" method="POST" class="inline-form"
                    onsubmit="return confirm('{{ __('Bu klasörü sistemden kaldırmak istediğinize emin misiniz?') }}');">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-outline-danger"
                        style="display: flex; align-items: center; gap: 8px; padding: 10px 15px; background: #fff; transition: all 0.2s;">
                        <i data-lucide="trash-2" style="width: 18px;"></i> {{ __('Klasörü Sil') }}
                    </button>
                </form>
            @endcan

            <button type="button" class="btn btn-outline-primary"
                onclick="window.openFolderShareModal(@js($folder->name), @js(route('folders.share', $folder->id)))"
                style="display: flex; align-items: center; gap: 8px; padding: 10px 15px; background: #fff;">
                <i data-lucide="share-2" style="width: 18px;"></i> {{ __('Bilgilendirmede Bulun') }}
            </button>

            @can('menu.documents')
                <a href="{{ route('external-requests.index', ['folder_id' => $folder->id, 'new' => 1]) }}"
                    class="btn btn-outline-success"
                    title="{{ __('Dış paydaşa bu klasöre doğrudan PIN korumalı belge yükleme bağlantısı gönder') }}"
                    style="display: flex; align-items: center; gap: 8px; padding: 10px 15px; background: #fff; font-weight: 600;">
                    <i data-lucide="inbox" style="width: 18px;"></i> {{ __('Dışarıdan Belge İste') }}
                </a>
            @endcan

            <button class="btn btn-outline-primary" onclick="document.getElementById('newFolderModal').style.display='flex'"
                style="display: flex; align-items: center; gap: 8px; padding: 10px 15px;">
                <i data-lucide="folder-plus" style="width: 18px;"></i> {{ __('Yeni Klasör') }}
            </button>

            <a href="{{ route('documents.create', ['folder_id' => $folder->id]) }}" class="btn btn-primary"
                style="display: flex; align-items: center; gap: 8px; padding: 10px 15px;">
                <i data-lucide="file-up" style="width: 18px;"></i> {{ __('Belge Yükle') }}
            </a>
        </div>
    </div>

    @if ($folder->departments->isNotEmpty())
        <div class="alert alert-info flex"
            style="align-items: center; gap: 10px; background: #f0fdfa; border: 1px solid #ccfbf1; color: #0f766e; padding: 15px; border-radius: 8px; margin-bottom: 20px;">
            <i data-lucide="shield-check" style="width: 20px;"></i>
            <span><strong>{{ __('İzole Klasör:') }}</strong> {{ __('Bu klasör ve içindekiler sadece') }}
                <strong>{{ $folder->departments->pluck('name')->join(', ') }}</strong> {{ __('departmanına aittir.') }}</span>
        </div>
    @endif

    @can('menu.documents')
        @php
            $dmsDropBreadcrumb = $breadcrumbs->pluck('name')->implode(' › ');
        @endphp
        <div class="dms-folder-drop-tip">
            <div style="display: flex; align-items: center; gap: 8px;">
                <i data-lucide="upload-cloud" style="width: 17px; height: 17px; flex-shrink: 0;"></i>
                <span>
                    {{ __('Hızlı Yükleme: Bilgisayarınızdan bir veya birden fazla dosyayı bu ekranın herhangi bir yerine sürükleyip bırakarak doğrudan') }}
                    <strong>{{ $folder->name }}</strong>
                    {{ __('klasörüne yükleyebilirsiniz.') }}
                </span>
            </div>
        </div>
        <script>
            window.DMS_DROP_CONTEXT = {
                folderId: @json($folder->id),
                folderName: @json($folder->name),
                breadcrumb: @json($dmsDropBreadcrumb)
            };
        </script>
    @endcan

    <div class="file-explorer-container mt-20 mb-30">
        @if ($subfolders->count() > 0)
            <div
                style="display: flex; align-items: center; gap: 8px; margin-bottom: 15px; padding-bottom: 10px; border-bottom: 2px solid #e2e8f0;">
                <i data-lucide="folders" style="color: var(--text-muted); width: 20px;"></i>
                <h3 class="explorer-section-title" style="margin: 0; font-size: 1.1rem; color: var(--secondary-color);">
                    {{ __('Alt Klasörler') }}</h3>
            </div>

            <div class="explorer-grid"
                style="display: grid; grid-template-columns: repeat(auto-fill, minmax(280px, 1fr)); gap: 15px; margin-bottom: 30px;">
                @foreach ($subfolders as $sub)
                    <a href="{{ route('folders.show', $sub->id) }}" class="explorer-item folder-item"
                        data-folder-id="{{ $sub->id }}"
                        style="background: var(--surface-color); border: 1px solid var(--border-color); border-radius: 10px; padding: 15px; display: flex; align-items: center; gap: 10px; text-decoration: none; transition: all 0.2s ease;">
                        <div class="item-icon"
                            style="background: #f1f5f9; padding: 12px; border-radius: 8px; color: var(--text-muted); flex-shrink: 0;">
                            <i data-lucide="folder"
                                style="width: 24px; height: 24px; fill: currentColor; opacity: 0.2;"></i>
                        </div>
                        <div class="item-details" style="flex: 1; min-width: 0;">
                            <div class="item-name" style="font-weight: 600; color: var(--text-color); margin-bottom: 4px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">
                                {{ $sub->name }}</div>
                            <div class="item-meta" style="font-size: 0.8rem; color: var(--text-muted);">
                                {{ $sub->children_count ?? $sub->children->count() }} {{ __('Alt Klasör') }}</div>
                        </div>
                        @php $isSubPinned = in_array($sub->id, $dmsPinnedIds, true); @endphp
                        <button type="button"
                            class="btn btn-sm dms-pin-folder-btn dms-pin-icon-only {{ $isSubPinned ? 'is-pinned' : '' }}"
                            data-folder-id="{{ $sub->id }}"
                            data-folder-name="{{ $sub->name }}"
                            title="{{ $isSubPinned ? __('Sabitlemeyi Kaldır') : __('Sabitle') }}"
                            onclick="event.preventDefault(); event.stopPropagation();"
                            style="padding: 5px 8px; border-radius: 7px; flex-shrink: 0;">
                            <i data-lucide="pin" style="width: 14px; height: 14px;"></i>
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-primary"
                            title="{{ __('Bu Alt Klasörü Dış Paydaş ile Paylaş') }}"
                            onclick="event.preventDefault(); event.stopPropagation(); window.openFolderShareModal(@js($sub->name), @js(route('folders.share', $sub->id)));"
                            style="padding: 5px 8px; border-radius: 7px; display: inline-flex; align-items: center; gap: 4px; background: #fff; font-size: 0.74rem; flex-shrink: 0;">
                            <i data-lucide="share-2" style="width: 14px;"></i>
                        </button>
                        <i data-lucide="chevron-right" style="color: #cbd5e1; width: 18px; flex-shrink: 0;"></i>
                    </a>
                @endforeach
            </div>
        @endif

        <div
            style="display: flex; align-items: center; justify-content: space-between; gap: 8px; margin-bottom: 15px; padding-bottom: 10px; border-bottom: 2px solid #e2e8f0; flex-wrap: wrap;">
            <div style="display: flex; align-items: center; gap: 8px;">
                <i data-lucide="files" style="color: var(--text-muted); width: 20px;"></i>
                <h3 class="explorer-section-title" style="margin: 0; font-size: 1.1rem; color: var(--secondary-color);">
                    {{ __('Belgeler') }}</h3>
            </div>
            @if ($documents->count() > 0)
                <label style="display: inline-flex; align-items: center; gap: 6px; font-size: 0.82rem; font-weight: 600; color: #475569; cursor: pointer; user-select: none; background: #f8fafc; padding: 5px 10px; border-radius: 8px; border: 1px solid #cbd5e1;">
                    <input type="checkbox" id="bulkSelectAllDocs" style="width: 15px; height: 15px; cursor: pointer; accent-color: var(--primary-color);">
                    {{ __('Bu Sayfadakilerin Tümünü Seç') }}
                </label>
            @endif
        </div>

        @if ($documents->count() > 0)
            @include('documents.partials.bulk-actions-bar', [
                'flatFolders' => $flatFolders ?? [],
                'tags' => $tags ?? collect(),
            ])
        @endif
        {{-- UX İyileştirmesi: Sürükle Bırak İpucu (Sadece hem alt klasör hem belge varsa gösterilir) --}}
        @if ($subfolders->count() > 0 && $documents->count() > 0)
            <div class="alert alert-secondary flex mb-15 drag-drop-hint"
                style="align-items: center; gap: 10px; background: #f8fafc; border: 1px dashed #94a3b8; color: #475569; padding: 12px 15px; border-radius: 8px; font-size: 0.9rem; transition: all 0.3s ease;">
                <i data-lucide="mouse-pointer-click" style="width: 20px; color: var(--primary-color); flex-shrink: 0;"></i>
                <span style="flex: 1;">
                    <strong>{{ __('İpucu:') }}</strong> 
                    {{ __('Bir belgeyi farenizle tutup yukarıdaki alt klasörlerin üzerine sürükleyerek hızlıca taşıyabilirsiniz.') }}
                </span>
                <button type="button" onclick="this.parentElement.style.display='none';" 
                    style="background: transparent; border: none; cursor: pointer; color: #94a3b8; padding: 0;">
                    <i data-lucide="x" style="width: 16px; height: 16px;"></i>
                </button>
            </div>
        @endif

        @if ($documents->count() > 0)
            <div class="explorer-grid"
                style="display: grid; grid-template-columns: repeat(auto-fill, minmax(320px, 1fr)); gap: 15px;">
                @foreach ($documents as $doc)
                    <a href="{{ route('documents.show', $doc->id) }}" class="explorer-item document-item" draggable="true"
                        data-document-id="{{ $doc->id }}"
                        style="background: var(--surface-color); border: 1px solid var(--border-color); border-radius: 10px; padding: 15px; display: flex; align-items: center; text-decoration: none; position: relative; transition: all 0.2s ease; box-shadow: 0 2px 4px rgba(0,0,0,0.02);">
                        <div class="bulk-checkbox-stop"
                            onclick="if (event.target.tagName !== 'INPUT') { event.preventDefault(); event.stopPropagation(); const cb = this.querySelector('input'); if (cb) { cb.checked = !cb.checked; cb.dispatchEvent(new Event('change', { bubbles: true })); } }"
                            style="margin-right: 12px; display: flex; align-items: center; align-self: flex-start; padding: 4px; margin-left: -4px; cursor: pointer;">
                            <input type="checkbox" class="bulk-doc-checkbox" value="{{ $doc->id }}"
                                aria-label="{{ __('Belgeyi seç') }}: {{ $doc->title }}"
                                onclick="event.stopPropagation();"
                                style="width: 17px; height: 17px; cursor: pointer; accent-color: var(--primary-color);">
                        </div>
                        <div class="item-icon"
                            style="background: #eef2ff; padding: 12px; border-radius: 8px; color: var(--accent-color); margin-right: 15px;">
                            @if ($doc->documentType?->name === 'Sözleşme')
                                <i data-lucide="scale" style="width: 24px; height: 24px;"></i>
                            @elseif($doc->documentType?->name === 'İpotek/Rehin')
                                <i data-lucide="landmark" style="width: 24px; height: 24px;"></i>
                            @else
                                <i data-lucide="file-text" style="width: 24px; height: 24px;"></i>
                            @endif
                        </div>
                        <div class="item-details" style="flex: 1;">
                            <div class="item-name"
                                style="font-weight: 600; color: var(--text-color); margin-bottom: 4px; font-size: 0.95rem; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">
                                {{ $doc->title }}</div>
                            <div class="item-meta"
                                style="font-size: 0.8rem; color: var(--text-muted); display: flex; flex-direction: column; gap: 2px;">
                                <span><strong
                                        style="color: var(--secondary-color);">{{ $doc->document_number }}</strong></span>
                                <span><i data-lucide="user" style="width: 10px; display: inline-block;"></i>
                                    {{ $doc->currentVersion?->createdBy?->name ?? __('Bilinmiyor') }}</span>
                            </div>
                        </div>

                        @if ($doc->created_at->diffInDays(now()) < 2)
                            <div class="item-badge"
                                style="position: absolute; top: -8px; right: -8px; background: var(--danger-color); color: #fff; font-size: 0.65rem; font-weight: bold; padding: 3px 8px; border-radius: 12px; border: 2px solid #fff;">
                                {{ __('YENİ') }}</div>
                        @endif
                    </a>
                @endforeach
            </div>

            @if (method_exists($documents, 'hasPages') && $documents->hasPages())
                <div style="margin-top: 20px; display: flex; justify-content: flex-end;">
                    {{ $documents->links() }}
                </div>
            @endif
        @else
            <div class="empty-state text-center"
                style="background: var(--surface-color); border: 1px dashed var(--border-color); border-radius: 12px; padding: 50px 20px;">
                <div style="display: flex; justify-content: center; margin-bottom: 15px;">
                    <i data-lucide="file-question"
                        style="width: 48px; height: 48px; color: var(--text-muted); opacity: 0.4;"></i>
                </div>
                <p class="text-muted" style="margin: 0; font-size: 1.05rem;">
                    {{ __('Bu klasörde henüz belge bulunmuyor.') }}</p>
            </div>
        @endif
    </div>

    @if (!empty($canViewFolderExternalShares) && isset($folderExternalShares) && $folderExternalShares->isNotEmpty())
        <div class="card glass-card mt-20 mb-25" style="border-top: 4px solid #2563eb; border-radius: 12px; overflow: hidden;">
            <div class="card-header"
                style="background: #f8fafc; font-weight: 700; display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 10px; padding: 14px 20px;">
                <span style="display: flex; align-items: center; gap: 8px; color: #0f172a;">
                    <i data-lucide="share-2" style="color: #2563eb; width: 18px;"></i>
                    {{ __('Bu Klasörün Dış Paylaşım Bağlantıları') }} ({{ $folderExternalShares->count() }})
                </span>
                <a href="{{ route('external-shares.index', ['q' => $folder->name, 'type' => 'folder']) }}" class="btn btn-sm btn-outline-primary">
                    {{ __('Kontrol Merkezinde Aç') }}
                </a>
            </div>
            <div style="overflow-x: auto;">
                <table class="table" style="margin: 0; width: 100%; border-collapse: collapse; font-size: 0.84rem;">
                    <thead style="background: #f8fafc; color: #475569; font-size: 0.74rem; text-transform: uppercase; border-bottom: 1px solid #e2e8f0;">
                        <tr>
                            <th style="padding: 11px 16px;">{{ __('Alıcı') }}</th>
                            <th style="padding: 11px 16px;">{{ __('Kapsam & Güvenlik') }}</th>
                            <th style="padding: 11px 16px;">{{ __('Erişim Sayacı & Son IP') }}</th>
                            <th style="padding: 11px 16px;">{{ __('Durum') }}</th>
                            <th style="padding: 11px 16px; text-align: right;">{{ __('İşlemler') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($folderExternalShares as $fShare)
                            @php
                                $fShareUrl = route('shared.folder.show', $fShare->token);
                                $fStMap = [
                                    'active' => ['#dcfce7', '#166534'],
                                    'revoked' => ['#fee2e2', '#b91c1c'],
                                    'expired' => ['#f1f5f9', '#475569'],
                                    'limit_reached' => ['#fef3c7', '#92400e'],
                                ];
                                [$fBg, $fFg] = $fStMap[$fShare->status_key] ?? ['#f1f5f9', '#475569'];
                            @endphp
                            <tr style="border-bottom: 1px solid #f1f5f9;">
                                <td style="padding: 11px 16px;">
                                    <div style="font-weight: 700; color: #0f172a;">{{ $fShare->email }}</div>
                                    <div style="font-size: 0.73rem; color: #64748b;">
                                        {{ $fShare->creator?->name ?? __('Sistem') }} · {{ $fShare->created_at->format('d.m.Y H:i') }}
                                    </div>
                                </td>
                                <td style="padding: 11px 16px;">
                                    <div style="display: flex; gap: 5px; flex-wrap: wrap; margin-bottom: 3px;">
                                        <span style="background: #eef2ff; color: #3730a3; padding: 1px 7px; border-radius: 999px; font-size: 0.7rem; font-weight: 700;">
                                            {{ $fShare->include_subfolders ? __('Alt Klasörler Dahil') : __('Sadece Bu Klasör') }}
                                        </span>
                                        @if ($fShare->hasPin())
                                            <span style="background: #eff6ff; color: #1d4ed8; border: 1px solid #bfdbfe; padding: 1px 7px; border-radius: 999px; font-size: 0.7rem; font-weight: 700;">
                                                🔒 PIN
                                            </span>
                                        @endif
                                    </div>
                                    <div style="font-size: 0.73rem; color: #475569;">
                                        {{ $fShare->expires_at ? __('Son: ') . $fShare->expires_at->format('d.m.Y H:i') : __('Süresiz') }}
                                        @if ($fShare->max_views)
                                            · Limit: {{ $fShare->view_count }}/{{ $fShare->max_views }}
                                        @endif
                                    </div>
                                </td>
                                <td style="padding: 11px 16px;">
                                    <div style="font-weight: 700; color: #0f172a;">{{ $fShare->view_count }} {{ __('görüntüleme') }} · {{ $fShare->download_count }} {{ __('indirme') }}</div>
                                    <div style="font-size: 0.72rem; color: #64748b;">
                                        @if ($fShare->last_accessed_at)
                                            {{ $fShare->last_accessed_at->format('d.m.Y H:i') }} ({{ $fShare->last_accessed_ip ?? '-' }})
                                        @else
                                            {{ __('Henüz erişilmedi') }}
                                        @endif
                                    </div>
                                </td>
                                <td style="padding: 11px 16px;">
                                    <span style="display: inline-block; padding: 2px 8px; border-radius: 999px; font-size: 0.72rem; font-weight: 700; background: {{ $fBg }}; color: {{ $fFg }};">
                                        {{ $fShare->status_label }}
                                    </span>
                                </td>
                                <td style="padding: 11px 16px; text-align: right;">
                                    <div style="display: inline-flex; gap: 5px; flex-wrap: wrap; justify-content: flex-end;">
                                        <button type="button" class="btn btn-sm btn-outline-secondary"
                                            onclick="navigator.clipboard?.writeText(@js($fShareUrl)); this.textContent='Kopyalandı!'; setTimeout(() => this.textContent='Link', 1400);"
                                            style="padding: 4px 8px; font-size: 0.74rem;">
                                            {{ __('Link') }}
                                        </button>
                                        @if ($fShare->hasPin())
                                            <button type="button" class="btn btn-sm btn-outline-primary folder-pin-reveal-btn"
                                                data-reveal-url="{{ route('external-shares.reveal-pin', $fShare->id) }}"
                                                data-regen-url="{{ route('external-shares.regenerate-pin', $fShare->id) }}"
                                                data-email="{{ $fShare->email }}"
                                                style="padding: 4px 8px; font-size: 0.74rem;">
                                                🔑 {{ __('PIN') }}
                                            </button>
                                        @endif
                                        @if (!$fShare->isRevoked())
                                            <form action="{{ route('external-shares.revoke', $fShare->id) }}" method="POST" style="margin: 0;"
                                                onsubmit="return confirm('Bu klasör paylaşım linkini iptal etmek istediğinize emin misiniz?');">
                                                @csrf
                                                <button type="submit" class="btn btn-sm btn-outline-danger" style="padding: 4px 8px; font-size: 0.74rem;">
                                                    {{ __('İptal Et') }}
                                                </button>
                                            </form>
                                        @else
                                            <form action="{{ route('external-shares.reactivate', $fShare->id) }}" method="POST" style="margin: 0;">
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
        </div>
        <script>
            document.addEventListener('DOMContentLoaded', function() {
                const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '{{ csrf_token() }}';
                document.querySelectorAll('.folder-pin-reveal-btn').forEach(btn => {
                    btn.addEventListener('click', async function() {
                        try {
                            const res = await fetch(this.dataset.revealUrl, {
                                method: 'POST',
                                headers: { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' }
                            });
                            const data = await res.json();
                            if (data.success && data.pin) {
                                navigator.clipboard?.writeText(data.pin);
                                if (confirm(this.dataset.email + ' için mevcut PIN Kodu: ' + data.pin + '\n(Panoya kopyalandı)\n\nYeni bir PIN üretmek ister misiniz?')) {
                                    const r2 = await fetch(this.dataset.regenUrl, {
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
                                if (confirm((data.message || 'Eski PIN okunamadı.') + '\n\nYeni 6 haneli PIN üretilsin mi?')) {
                                    const r2 = await fetch(this.dataset.regenUrl, {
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

    @if (auth()->user()->hasAnyRole(['Super Admin', 'Admin']) || auth()->user()->can_manage_acl)
        <div class="card glass-card mt-30 mb-30" style="border-top: 4px solid var(--danger-color);">
            <div class="card-header"
                style="background: #f8fafc; font-weight: 600; display: flex; align-items: center; gap: 8px;">
                <i data-lucide="shield" style="color: var(--danger-color);"></i>
                {{ __('Klasör Özel Yetki Matrisi') }}
            </div>
            <div class="card-body" style="padding: 25px;">
                <p class="text-muted" style="font-size: 0.9rem; margin-bottom: 20px;">
                    {{ __('Bu klasör için departman veya rol kısıtlamalarını ezerek belirli kullanıcılara özel erişim izni tanımlayabilirsiniz.') }}
                </p>

                <form action="{{ route('folders.permissions.store', $folder->id) }}" method="POST"
                    style="display: flex; gap: 15px; flex-wrap: wrap; margin-bottom: 25px; background: var(--bg-color); padding: 20px; border-radius: 8px; border: 1px dashed #cbd5e1;">
                    @csrf
                    <div style="flex: 2; min-width: 250px;">
                        <label
                            style="font-size: 0.85rem; font-weight: 600; margin-bottom: 5px; display: block;">{{ __('Kullanıcı Seçin') }}
                            <span class="text-danger">*</span></label>
                        <select name="user_id" class="form-control" required style="padding: 10px;">
                            <option value="">{{ __('-- Personel Seçiniz --') }}</option>
                            @foreach (\App\Models\User::where('is_active', true)->get() as $u)
                                <option value="{{ $u->id }}">{{ $u->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div style="flex: 1; min-width: 200px;">
                        <label
                            style="font-size: 0.85rem; font-weight: 600; margin-bottom: 5px; display: block;">{{ __('Yetki Seviyesi') }}
                            <span class="text-danger">*</span></label>
                        <select name="access_level" class="form-control" required style="padding: 10px;">
                            <option value="read">{{ __('Sadece Okuma') }}</option>
                            <option value="upload">{{ __('Belge Yükleme') }}</option>
                            <option value="manage">{{ __('Tam Yönetim') }}</option>
                        </select>
                    </div>
                    <div style="display: flex; align-items: flex-end;">
                        <button type="submit" class="btn btn-primary"
                            style="height: 44px; padding: 0 25px; display: flex; align-items: center; gap: 8px;">
                            <i data-lucide="plus" style="width: 16px;"></i> {{ __('Yetki Ekle') }}
                        </button>
                    </div>
                </form>

                <div style="border: 1px solid var(--border-color); border-radius: 8px; overflow: hidden;">
                    <table class="table" style="margin: 0;">
                        <thead
                            style="background: #f8fafc; font-size: 0.85rem; color: var(--text-muted); text-transform: uppercase;">
                            <tr>
                                <th style="padding: 15px;">{{ __('Kullanıcı Bilgisi') }}</th>
                                <th style="padding: 15px;">{{ __('Yetki Seviyesi') }}</th>
                                <th class="text-right" style="padding: 15px;">{{ __('İşlem') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($folder->specificUsers as $specUser)
                                <tr style="border-bottom: 1px solid var(--border-color);">
                                    <td style="padding: 15px; font-weight: 500; color: var(--text-color);">
                                        {{ $specUser->name }}</td>
                                    <td style="padding: 15px;">
                                        @if ($specUser->pivot->access_level === 'manage')
                                            <span class="badge badge-danger">{{ __('TAM YÖNETİM') }}</span>
                                        @elseif($specUser->pivot->access_level === 'upload')
                                            <span class="badge badge-warning">{{ __('YÜKLEME') }}</span>
                                        @else
                                            <span class="badge badge-secondary">{{ __('SADECE OKUMA') }}</span>
                                        @endif
                                    </td>
                                    <td class="text-right" style="padding: 15px;">
                                        <form
                                            action="{{ route('folders.permissions.destroy', [$folder->id, $specUser->id]) }}"
                                            method="POST"
                                            onsubmit="return confirm('{{ __('Bu kullanıcının yetkisini kaldırmak istediğinize emin misiniz?') }}');">
                                            @csrf @method('DELETE')
                                            <button type="submit" class="btn btn-sm btn-outline-danger"
                                                style="padding: 6px 12px; display: inline-flex; align-items: center; gap: 4px;">
                                                <i data-lucide="trash-2" style="width:14px;"></i> {{ __('Kaldır') }}
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="3" class="text-center text-muted" style="padding: 30px;">
                                        {{ __('Bu klasör için tanımlanmış özel bir istisna yetkisi bulunmuyor.') }}</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    @endif

    <div id="newFolderModal" class="modal-overlay"
        style="display: none; position: fixed; inset: 0; background: rgba(15, 23, 42, 0.6); z-index: 1000; justify-content: center; align-items: center; backdrop-filter: blur(4px);">
        <div class="modal-content"
            style="background: #fff; width: 100%; max-width: 480px; border-radius: 12px; box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.25); overflow: hidden;">
            <div class="modal-header"
                style="padding: 20px 25px; border-bottom: 1px solid var(--border-color); display: flex; justify-content: space-between; align-items: center; background: #f8fafc;">
                <h2
                    style="margin: 0; font-size: 1.2rem; display: flex; align-items: center; gap: 8px; color: var(--primary-color);">
                    <i data-lucide="corner-down-right" style="color: var(--accent-color);"></i>
                    {{ __('Alt Klasör Oluştur') }}
                </h2>
                <button type="button" class="close-modal"
                    onclick="document.getElementById('newFolderModal').style.display='none'"
                    style="background: none; border: none; font-size: 1.5rem; cursor: pointer; color: var(--text-muted);">&times;</button>
            </div>

            <div class="modal-body" style="padding: 25px;">
                <form action="{{ route('folders.store') }}" method="POST" class="modern-form">
                    @csrf
                    <input type="hidden" name="parent_id" value="{{ $folder->id }}">

                    <div class="form-group" style="margin-bottom: 20px;">
                        <label
                            style="display: block; font-size: 0.85rem; font-weight: 600; margin-bottom: 8px; color: var(--text-muted);">{{ __('Hedef Dizin (Üst Klasör)') }}</label>
                        <div
                            style="display: flex; align-items: center; gap: 10px; background: #f1f5f9; padding: 12px 15px; border-radius: 6px; border: 1px solid #e2e8f0; color: var(--text-color); font-weight: 500; user-select: none;">
                            <i data-lucide="folder-open" style="width: 18px; color: var(--accent-color);"></i>
                            {{ $folder->name }}
                        </div>
                    </div>

                    <div class="form-group" style="margin-bottom: 25px;">
                        <label
                            style="display: block; font-size: 0.9rem; font-weight: 600; margin-bottom: 8px; color: var(--secondary-color);">{{ __('Yeni Alt Klasör Adı') }}
                            <span class="text-danger">*</span></label>
                        <input type="text" name="name" class="form-control" required autofocus
                            placeholder="{{ __('Örn: 2026 Bütçe Raporları') }}"
                            style="width: 100%; padding: 12px; border: 1px solid var(--border-color); border-radius: 6px; font-size: 1rem;">
                    </div>

                    <div class="form-group" style="margin-top: 15px;">
                        <label
                            style="display: block; font-size: 0.9rem; font-weight: 600; margin-bottom: 8px; color: var(--secondary-color);">{{ __('Klasör Öneki (Opsiyonel)') }}</label>
                        <input type="text" name="prefix" class="form-control"
                            placeholder="{{ __('Örn: IK veya TL') }}"
                            style="width: 100%; padding: 12px; border: 1px solid var(--border-color); border-radius: 6px;">
                        <small
                            class="text-muted">{{ __('Ana klasöre IK, alt klasöre TL yazarsanız belge IK-TL-001 olur.') }}</small>
                    </div>

                    @if ($folder->departments->isNotEmpty())
                        <div class="alert alert-warning"
                            style="padding: 15px; background: #f0fdfa; border: 1px solid #ccfbf1; border-radius: 6px; font-size: 0.85rem; display: flex; gap: 10px; margin-bottom: 20px;">
                            <i data-lucide="shield" style="color: #0d9488; width: 24px; flex-shrink: 0;"></i>
                            <span style="color: #0f766e;">
                                <strong>{{ __('Güvenlik Mirası:') }}</strong>
                                {{ __('Bu alt klasör, üst klasörün yetki kurallarını miras alacak ve sadece') }}
                                <strong>{{ $folder->departments->pluck('name')->join(', ') }}</strong>
                                {{ __('departmanı tarafından erişilebilir olacaktır.') }}
                            </span>
                        </div>
                    @endif

                    <div class="form-actions"
                        style="display: flex; justify-content: flex-end; gap: 10px; padding-top: 15px; border-top: 1px solid var(--border-color);">
                        <button type="button" class="btn btn-outline-secondary"
                            onclick="document.getElementById('newFolderModal').style.display='none'"
                            style="padding: 10px 20px;">{{ __('İptal') }}</button>
                        <button type="submit" class="btn btn-primary"
                            style="padding: 10px 25px; display: flex; align-items: center; gap: 8px;">
                            <i data-lucide="folder-plus" style="width: 16px;"></i> {{ __('Alt Klasörü Oluştur') }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <style>
        /* Sürükleme anında hedef klasörlerin parlaması için şık CSS kuralımız */
        .folder-item.drag-over {
            border-color: var(--primary-color) !important;
            background-color: #f0fdfa !important;
            /* Tailwind Teal-50 */
            transform: scale(1.02);
            box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1);
            z-index: 10;
        }

        .document-item.dragging {
            opacity: 0.5;
            border: 2px dashed var(--text-muted) !important;
        }
    </style>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            lucide.createIcons();

            // 1. DOM Elemanlarını Seç
            const documents = document.querySelectorAll('.document-item[draggable="true"]');
            const folders = document.querySelectorAll('.folder-item');

            // 2. Belge Sürükleme (Drag) Olayları
            documents.forEach(doc => {
                doc.addEventListener('dragstart', function(e) {
                    // Sürüklenen belgenin ID'sini hafızaya al
                    e.dataTransfer.setData('text/plain', this.dataset.documentId);
                    e.dataTransfer.effectAllowed = 'move';
                    setTimeout(() => this.classList.add('dragging'), 0);
                });

                doc.addEventListener('dragend', function() {
                    this.classList.remove('dragging');
                });
            });

            // 3. Klasör Bırakma (Drop) Olayları
            folders.forEach(folder => {
                // Sürüklenen nesne klasörün üzerine gelince
                folder.addEventListener('dragover', function(e) {
                    e.preventDefault(); // Varsayılan drop kısıtlamasını kaldır
                    e.dataTransfer.dropEffect = 'move';
                    this.classList.add('drag-over'); // Parlat (Highlighter)
                });

                // Nesne klasörün üzerinden çıkınca
                folder.addEventListener('dragleave', function() {
                    this.classList.remove('drag-over');
                });

                // 4. Belge Klasöre Bırakıldığında (Drop)
                folder.addEventListener('drop', async function(e) {
                    e.preventDefault();
                    this.classList.remove('drag-over');

                    const documentId = e.dataTransfer.getData('text/plain');
                    const targetFolderId = this.dataset.folderId;

                    // Kendine bırakılma durumu kontrolü veya boş id koruması
                    if (!documentId || !targetFolderId) return;

                    // DOM'daki belge elementini bul (başarılı olursa sileceğiz)
                    const docElement = document.querySelector(
                        `.document-item[data-document-id="${documentId}"]`);

                    try {
                        // Sayfayı yenilemeden arka planda API isteği atıyoruz
                        const response = await fetch(`/documents/${documentId}/move`, {
                            method: 'PATCH',
                            headers: {
                                'Content-Type': 'application/json',
                                'X-CSRF-TOKEN': document.querySelector(
                                    'meta[name="csrf-token"]').content,
                                'Accept': 'application/json'
                            },
                            body: JSON.stringify({
                                target_folder_id: targetFolderId
                            })
                        });

                        const data = await response.json();

                        if (response.ok && data.success) {
                            // İşlem başarılı: Belgeyi ekrandan şık bir animasyonla uçur
                            docElement.style.transition = 'all 0.3s ease';
                            docElement.style.opacity = '0';
                            docElement.style.transform = 'scale(0.9)';

                            setTimeout(() => {
                                docElement.remove();
                                // Toast bildirimi göster (Sisteminde SweetAlert, Toastr vb. varsa buna entegre et)
                                alert('✅ ' + data.message);
                            }, 300);

                        } else {
                            throw new Error(data.message || 'Taşıma reddedildi.');
                        }
                    } catch (error) {
                        console.error(error);
                        // Hata durumunda kırmızı bir uyarı göster (Bunu da projedeki toast kütüphanen ile değiştirirsen harika olur)
                        alert('❌ Yetki Reddi veya Hata:\n' + error.message);
                    }
                });
            });

            // Modal Kapatma vs...
            const subModal = document.getElementById('newFolderModal');
            window.addEventListener('click', function(e) {
                if (e.target === subModal) subModal.style.display = 'none';
            });
        });
    </script>
@endpush
