@extends('layouts.app')

@section('title', __('Dış Paylaşım Kontrol Merkezi'))

@section('content')
    <style>
        .es-kpi-grid {
            display: grid;
            grid-template-columns: repeat(5, minmax(0, 1fr));
            gap: 14px;
            margin-bottom: 20px;
        }
        @media (max-width: 1120px) {
            .es-kpi-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        }
        .es-kpi-card {
            background: #fff;
            border: 1px solid var(--border-color);
            border-radius: 12px;
            padding: 14px 16px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            box-shadow: 0 2px 6px rgba(15, 23, 42, 0.03);
        }
        .es-status-badge {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 3px 9px;
            border-radius: 999px;
            font-size: 0.72rem;
            font-weight: 700;
            white-space: nowrap;
        }
        .es-status-active { background: #dcfce7; color: #166534; border: 1px solid #86efac; }
        .es-status-revoked { background: #fee2e2; color: #b91c1c; border: 1px solid #fecaca; }
        .es-status-expired { background: #f1f5f9; color: #475569; border: 1px solid #cbd5e1; }
        .es-status-limit_reached { background: #fef3c7; color: #92400e; border: 1px solid #fde68a; }

        .es-modal-backdrop {
            display: none;
            position: fixed;
            inset: 0;
            background: rgba(15, 23, 42, 0.55);
            backdrop-filter: blur(2px);
            z-index: 2250;
            align-items: center;
            justify-content: center;
            padding: 16px;
        }
        .es-modal-card {
            background: #fff;
            border-radius: 14px;
            width: 100%;
            max-width: 480px;
            box-shadow: 0 20px 45px rgba(15, 23, 42, 0.3);
            overflow: hidden;
        }
    </style>

    {{-- ÜST BAŞLIK --}}
    <div class="flex-between mb-20" style="flex-wrap: wrap; gap: 12px;">
        <div>
            <h1 style="font-size: 1.55rem; font-weight: 800; margin: 0; display: flex; align-items: center; flex-wrap: wrap; gap: 10px; color: var(--text-color);">
                <i data-lucide="share-2" style="color: var(--primary-color); width: 26px; height: 26px;"></i>
                {{ __('Dış Paylaşım Kontrol Merkezi') }}
                @include('partials.iso10013-tip', ['tip' => 'external_share'])
            </h1>
            <p class="text-muted" style="margin: 4px 0 0 0; font-size: 0.88rem;">
                {{ __('Kurum dışına açılmış tüm güvenli belge bağlantılarını, erişim sayaçlarını, PIN korumasını ve anlık iptal işlemlerini tek merkezden yönetin.') }}
            </p>
        </div>

        <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
            <a href="{{ route('external-requests.index') }}" class="btn btn-primary" style="display: inline-flex; align-items: center; gap: 6px; font-weight: 700;">
                <i data-lucide="inbox" style="width: 16px;"></i> {{ __('Dışarıdan Belge İste (Talep Merkezi)') }}
            </a>
            <a href="{{ route('documents.index') }}" class="btn btn-outline-secondary" style="display: inline-flex; align-items: center; gap: 6px;">
                <i data-lucide="folder-search" style="width: 16px;"></i> {{ __('Tüm Belgeler') }}
            </a>
        </div>
    </div>

    {{-- KPI KARTLARI --}}
    <div class="es-kpi-grid">
        <div class="es-kpi-card" style="border-left: 4px solid #0f172a;">
            <div>
                <div style="font-size: 0.72rem; font-weight: 700; color: #475569; text-transform: uppercase;">{{ __('Toplam Bağlantı') }}</div>
                <div style="font-size: 1.5rem; font-weight: 800; color: #0f172a;">{{ $stats->total }}</div>
            </div>
            <div style="background: #f1f5f9; color: #334155; padding: 9px; border-radius: 10px;">
                <i data-lucide="link-2" style="width: 20px; height: 20px;"></i>
            </div>
        </div>

        <div class="es-kpi-card" style="border-left: 4px solid #16a34a;">
            <div>
                <div style="font-size: 0.72rem; font-weight: 700; color: #166534; text-transform: uppercase;">{{ __('Aktif Link') }}</div>
                <div style="font-size: 1.5rem; font-weight: 800; color: #16a34a;">{{ $stats->active }}</div>
            </div>
            <div style="background: #dcfce7; color: #16a34a; padding: 9px; border-radius: 10px;">
                <i data-lucide="check-circle-2" style="width: 20px; height: 20px;"></i>
            </div>
        </div>

        <div class="es-kpi-card" style="border-left: 4px solid #2563eb;">
            <div>
                <div style="font-size: 0.72rem; font-weight: 700; color: #1e40af; text-transform: uppercase;">{{ __('PIN Korumalı') }}</div>
                <div style="font-size: 1.5rem; font-weight: 800; color: #2563eb;">{{ $stats->pin_protected }}</div>
            </div>
            <div style="background: #eff6ff; color: #2563eb; padding: 9px; border-radius: 10px;">
                <i data-lucide="key-round" style="width: 20px; height: 20px;"></i>
            </div>
        </div>

        <div class="es-kpi-card" style="border-left: 4px solid #dc2626;">
            <div>
                <div style="font-size: 0.72rem; font-weight: 700; color: #991b1b; text-transform: uppercase;">{{ __('İptal Edilen') }}</div>
                <div style="font-size: 1.5rem; font-weight: 800; color: #dc2626;">{{ $stats->revoked }}</div>
            </div>
            <div style="background: #fef2f2; color: #dc2626; padding: 9px; border-radius: 10px;">
                <i data-lucide="ban" style="width: 20px; height: 20px;"></i>
            </div>
        </div>

        <div class="es-kpi-card" style="border-left: 4px solid #7c3aed;">
            <div>
                <div style="font-size: 0.72rem; font-weight: 700; color: #5b21b6; text-transform: uppercase;">{{ __('Görüntüleme / İndirme') }}</div>
                <div style="font-size: 1.35rem; font-weight: 800; color: #7c3aed;">{{ $stats->total_views }} / {{ $stats->total_downloads }}</div>
            </div>
            <div style="background: #f5f3ff; color: #7c3aed; padding: 9px; border-radius: 10px;">
                <i data-lucide="activity" style="width: 20px; height: 20px;"></i>
            </div>
        </div>
    </div>

    {{-- FİLTRE ÇUBUĞU --}}
    <div class="card glass-card mb-20" style="padding: 14px 18px; border-radius: 12px;">
        <form method="GET" action="{{ route('external-shares.index') }}"
            style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
            <div style="flex: 1; min-width: 240px; position: relative;">
                <i data-lucide="search" style="width: 16px; position: absolute; left: 11px; top: 50%; transform: translateY(-50%); color: #94a3b8;"></i>
                <input type="text" name="q" value="{{ $keyword }}" placeholder="{{ __('Alıcı e-posta, doküman no, başlık veya IP ara...') }}"
                    class="form-control" style="width: 100%; height: 38px; padding: 6px 12px 6px 34px; border-radius: 8px; border: 1px solid #cbd5e1; font-size: 0.86rem;">
            </div>

            <select name="type" onchange="this.form.submit()" class="form-control"
                style="height: 38px; padding: 6px 10px; border-radius: 8px; border: 1px solid #cbd5e1; font-size: 0.85rem;">
                <option value="all" {{ ($shareType ?? 'all') === 'all' ? 'selected' : '' }}>{{ __('Tür: Tümü') }}</option>
                <option value="document" {{ ($shareType ?? 'all') === 'document' ? 'selected' : '' }}>{{ __('Belge Paylaşımları') }}</option>
                <option value="folder" {{ ($shareType ?? 'all') === 'folder' ? 'selected' : '' }}>{{ __('Klasör Paylaşımları') }}</option>
            </select>

            <select name="status" onchange="this.form.submit()" class="form-control"
                style="height: 38px; padding: 6px 10px; border-radius: 8px; border: 1px solid #cbd5e1; font-size: 0.85rem;">
                <option value="all" {{ $status === 'all' ? 'selected' : '' }}>{{ __('Tüm Durumlar') }}</option>
                <option value="active" {{ $status === 'active' ? 'selected' : '' }}>{{ __('Sadece Aktif') }}</option>
                <option value="revoked" {{ $status === 'revoked' ? 'selected' : '' }}>{{ __('İptal Edilenler') }}</option>
                <option value="expired" {{ $status === 'expired' ? 'selected' : '' }}>{{ __('Süresi Dolanlar') }}</option>
                <option value="limit_reached" {{ $status === 'limit_reached' ? 'selected' : '' }}>{{ __('Limiti Dolanlar') }}</option>
            </select>

            <select name="pin" onchange="this.form.submit()" class="form-control"
                style="height: 38px; padding: 6px 10px; border-radius: 8px; border: 1px solid #cbd5e1; font-size: 0.85rem;">
                <option value="all" {{ $pinFilter === 'all' ? 'selected' : '' }}>{{ __('PIN: Tümü') }}</option>
                <option value="protected" {{ $pinFilter === 'protected' ? 'selected' : '' }}>{{ __('PIN Korumalı') }}</option>
                <option value="unprotected" {{ $pinFilter === 'unprotected' ? 'selected' : '' }}>{{ __('PIN Korumasız') }}</option>
            </select>

            <button type="submit" class="btn btn-primary" style="height: 38px; padding: 0 16px;">
                {{ __('Filtrele') }}
            </button>

            @if ($keyword !== '' || $status !== 'all' || $pinFilter !== 'all' || ($shareType ?? 'all') !== 'all')
                <a href="{{ route('external-shares.index') }}" class="btn btn-outline-secondary" style="height: 38px; display: inline-flex; align-items: center;">
                    {{ __('Temizle') }}
                </a>
            @endif
        </form>
    </div>

    {{-- PAYLAŞIM TABLOSU --}}
    <div class="card" style="border-radius: 12px; overflow: hidden; border: 1px solid var(--border-color); background: #fff;">
        <div class="table-responsive">
            <table class="table modern-table" style="margin: 0; width: 100%; border-collapse: collapse; text-align: left;">
                <thead style="background: #f8fafc; color: var(--text-muted); font-size: 0.78rem; text-transform: uppercase; border-bottom: 2px solid var(--border-color);">
                    <tr>
                        <th style="padding: 14px 16px;">{{ __('Belge / Klasör') }}</th>
                        <th style="padding: 14px 16px;">{{ __('Alıcı & Paylaşan') }}</th>
                        <th style="padding: 14px 16px;">{{ __('Güvenlik & Geçerlilik') }}</th>
                        <th style="padding: 14px 16px;">{{ __('İzlenebilirlik') }}</th>
                        <th style="padding: 14px 16px;">{{ __('Durum') }}</th>
                        <th style="padding: 14px 16px; text-align: right;">{{ __('İşlemler') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($shares as $share)
                        @php
                            $shareUrl = $share->share_url;
                            $statusKey = $share->status_key;
                        @endphp
                        <tr style="border-bottom: 1px solid var(--border-color);">
                            {{-- 1. Belge / Klasör --}}
                            <td style="padding: 14px 16px; vertical-align: top;">
                                @if ($share->isFolderShare())
                                    <span style="display: inline-flex; align-items: center; gap: 4px; background: #eef2ff; color: #3730a3; border: 1px solid #c7d2fe; padding: 1px 7px; border-radius: 999px; font-size: 0.68rem; font-weight: 800; margin-bottom: 4px;">
                                        📁 {{ __('KLASÖR') }}
                                    </span>
                                    @if ($share->folder)
                                        <div>
                                            <a href="{{ route('folders.show', $share->folder_id) }}"
                                                style="font-weight: 700; color: #0f172a; text-decoration: none; font-size: 0.92rem;">
                                                {{ $share->folder->name }}
                                            </a>
                                        </div>
                                        <div style="font-size: 0.74rem; color: #64748b; margin-top: 2px;">
                                            {{ $share->include_subfolders ? __('Tüm alt klasör ağacı dahil') : __('Yalnızca bu klasör') }}
                                        </div>
                                    @else
                                        <div style="color: #94a3b8; font-style: italic;">{{ __('Silinmiş Klasör') }}</div>
                                    @endif
                                @elseif ($share->document)
                                    <div style="font-size: 0.76rem; font-weight: 700; color: var(--primary-color);">
                                        {{ $share->document->document_number }}
                                    </div>
                                    <a href="{{ route('documents.show', $share->document_id) }}"
                                        style="font-weight: 700; color: #0f172a; text-decoration: none; font-size: 0.92rem;">
                                        {{ $share->document->title }}
                                    </a>
                                    <div style="font-size: 0.74rem; color: #64748b; margin-top: 2px;">
                                        {{ $share->document->folder?->name ?? __('Ana Dizin') }}
                                    </div>
                                @else
                                    <span style="color: #94a3b8; font-style: italic;">{{ __('Silinmiş Belge') }}</span>
                                @endif
                            </td>

                            {{-- 2. Alıcı & Paylaşan --}}
                            <td style="padding: 14px 16px; vertical-align: top;">
                                <div style="font-weight: 700; color: #0f172a; font-size: 0.88rem; display: flex; align-items: center; gap: 5px;">
                                    <i data-lucide="mail" style="width: 14px; color: #2563eb;"></i>
                                    {{ $share->email }}
                                </div>
                                <div style="font-size: 0.75rem; color: #64748b; margin-top: 3px;">
                                    {{ __('Paylaşan:') }} <strong>{{ $share->creator?->name ?? __('Sistem') }}</strong> · {{ $share->created_at->format('d.m.Y H:i') }}
                                </div>
                                @if ($share->personal_note)
                                    <div style="font-size: 0.74rem; color: #475569; margin-top: 4px; background: #f8fafc; padding: 4px 8px; border-radius: 6px; border: 1px solid #e2e8f0; max-width: 280px;">
                                        {{ \Illuminate\Support\Str::limit($share->personal_note, 90) }}
                                    </div>
                                @endif
                            </td>

                            {{-- 3. Güvenlik & Geçerlilik --}}
                            <td style="padding: 14px 16px; vertical-align: top; font-size: 0.8rem;">
                                <div style="display: flex; flex-wrap: wrap; gap: 5px; margin-bottom: 5px;">
                                    @if ($share->hasPin())
                                        <span style="display: inline-flex; align-items: center; gap: 4px; background: #eff6ff; color: #1d4ed8; border: 1px solid #bfdbfe; padding: 2px 7px; border-radius: 999px; font-size: 0.7rem; font-weight: 700;">
                                            <i data-lucide="lock" style="width: 11px;"></i> {{ __('PIN Korumalı') }}
                                        </span>
                                    @else
                                        <span style="display: inline-flex; align-items: center; gap: 4px; background: #f8fafc; color: #64748b; border: 1px solid #e2e8f0; padding: 2px 7px; border-radius: 999px; font-size: 0.7rem; font-weight: 600;">
                                            {{ __('PIN Yok') }}
                                        </span>
                                    @endif

                                    @if ($share->max_views)
                                        <span style="display: inline-flex; align-items: center; gap: 4px; background: #fffbeb; color: #b45309; border: 1px solid #fde68a; padding: 2px 7px; border-radius: 999px; font-size: 0.7rem; font-weight: 700;">
                                            {{ __('Limit:') }} {{ $share->view_count }}/{{ $share->max_views }}
                                        </span>
                                    @endif
                                </div>
                                <div style="font-size: 0.76rem; color: #475569;">
                                    <i data-lucide="calendar" style="width: 12px; vertical-align: middle;"></i>
                                    @if ($share->expires_at)
                                        {{ __('Son:') }} <strong>{{ $share->expires_at->format('d.m.Y H:i') }}</strong>
                                    @else
                                        {{ __('Süresiz') }}
                                    @endif
                                </div>
                            </td>

                            {{-- 4. İzlenebilirlik --}}
                            <td style="padding: 14px 16px; vertical-align: top; font-size: 0.8rem;">
                                <div style="display: flex; align-items: center; gap: 10px; font-weight: 700; color: #0f172a; margin-bottom: 4px;">
                                    <span title="{{ __('Toplam Görüntüleme') }}" style="display: inline-flex; align-items: center; gap: 4px; color: #2563eb;">
                                        <i data-lucide="eye" style="width: 14px;"></i> {{ $share->view_count }}
                                    </span>
                                    <span title="{{ __('Toplam İndirme') }}" style="display: inline-flex; align-items: center; gap: 4px; color: #7c3aed;">
                                        <i data-lucide="download" style="width: 14px;"></i> {{ $share->download_count }}
                                    </span>
                                </div>
                                @if ($share->last_accessed_at)
                                    <div style="font-size: 0.73rem; color: #475569;">
                                        {{ __('Son:') }} {{ $share->last_accessed_at->format('d.m.Y H:i') }}
                                    </div>
                                    <div style="font-size: 0.71rem; color: #64748b; font-family: monospace;">
                                        IP: {{ $share->last_accessed_ip ?? '-' }}
                                    </div>
                                @else
                                    <span style="font-size: 0.74rem; color: #94a3b8;">{{ __('Henüz açılmadı') }}</span>
                                @endif
                            </td>

                            {{-- 5. Durum --}}
                            <td style="padding: 14px 16px; vertical-align: top;">
                                <span class="es-status-badge es-status-{{ $statusKey }}">
                                    {{ $share->status_label }}
                                </span>
                                @if ($share->isRevoked())
                                    <div style="font-size: 0.71rem; color: #991b1b; margin-top: 4px; max-width: 180px;">
                                        {{ $share->revokedBy?->name ?? __('Yetkili') }} · {{ $share->revoked_at->format('d.m.Y H:i') }}
                                        @if ($share->revoke_reason)
                                            <div style="color: #64748b; margin-top: 2px;">{{ $share->revoke_reason }}</div>
                                        @endif
                                    </div>
                                @endif
                            </td>

                            {{-- 6. İşlemler --}}
                            <td style="padding: 14px 16px; vertical-align: top; text-align: right;">
                                <div style="display: flex; justify-content: flex-end; gap: 6px; flex-wrap: wrap;">
                                    <button type="button" class="btn btn-sm btn-outline-secondary es-copy-btn"
                                        data-url="{{ $shareUrl }}" title="{{ __('Paylaşım Linkini Kopyala') }}" style="padding: 5px 8px;">
                                        <i data-lucide="copy" style="width: 14px;"></i>
                                    </button>

                                    @if ($share->hasPin())
                                        <button type="button" class="btn btn-sm btn-outline-primary es-pin-btn"
                                            data-reveal-url="{{ route('external-shares.reveal-pin', $share->id) }}"
                                            data-regen-url="{{ route('external-shares.regenerate-pin', $share->id) }}"
                                            data-email="{{ $share->email }}"
                                            data-doc-title="{{ $share->target_title }}"
                                            title="{{ __('PIN Kodunu Göster / Yenile') }}" style="padding: 5px 9px; display: inline-flex; align-items: center; gap: 4px;">
                                            <i data-lucide="key-round" style="width: 14px;"></i> {{ __('PIN') }}
                                        </button>
                                    @endif

                                    <button type="button" class="btn btn-sm btn-outline-primary es-edit-btn"
                                        data-action="{{ route('external-shares.update', $share->id) }}"
                                        data-email="{{ $share->email }}"
                                        data-expires="{{ $share->expires_at ? $share->expires_at->format('Y-m-d\TH:i') : '' }}"
                                        data-max-views="{{ $share->max_views ?? '' }}"
                                        data-has-pin="{{ $share->hasPin() ? '1' : '0' }}"
                                        title="{{ __('Güvenlik Ayarlarını Düzenle (PIN / Süre / Limit)') }}" style="padding: 5px 8px;">
                                        <i data-lucide="sliders-horizontal" style="width: 14px;"></i>
                                    </button>

                                    @if (!$share->isRevoked())
                                        <button type="button" class="btn btn-sm btn-outline-danger es-revoke-btn"
                                            data-action="{{ route('external-shares.revoke', $share->id) }}"
                                            data-email="{{ $share->email }}"
                                            title="{{ __('Bağlantıyı Anında İptal Et') }}" style="padding: 5px 9px; display: inline-flex; align-items: center; gap: 4px;">
                                            <i data-lucide="ban" style="width: 14px;"></i> {{ __('İptal Et') }}
                                        </button>
                                    @else
                                        <form action="{{ route('external-shares.reactivate', $share->id) }}" method="POST" style="margin: 0;"
                                            onsubmit="return confirm('Bu paylaşım bağlantısını yeniden aktifleştirmek istiyor musunuz?');">
                                            @csrf
                                            <button type="submit" class="btn btn-sm btn-outline-success"
                                                title="{{ __('Bağlantıyı Yeniden Aktifleştir') }}" style="padding: 5px 9px; display: inline-flex; align-items: center; gap: 4px;">
                                                <i data-lucide="rotate-ccw" style="width: 14px;"></i> {{ __('Aktifleştir') }}
                                            </button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" style="padding: 50px 20px; text-align: center; color: #64748b;">
                                <i data-lucide="share-2" style="width: 40px; height: 40px; opacity: 0.4; margin-bottom: 10px;"></i>
                                <div style="font-weight: 700; font-size: 1rem; color: #334155;">{{ __('Henüz Dış Paylaşım Kaydı Bulunmuyor') }}</div>
                                <p style="font-size: 0.85rem; margin-top: 4px;">
                                    {{ __('Bir belgenin detay sayfasından "İşlemler → Bilgilendirmede Bulun" ile dış paydaş bağlantısı oluşturduğunuzda tüm kayıtlar burada izlenebilir.') }}
                                </p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="mt-20" style="display: flex; justify-content: flex-end;">
        {{ $shares->links() }}
    </div>

    {{-- MODAL 1: LİNK İPTAL ET --}}
    <div id="esRevokeModal" class="es-modal-backdrop">
        <div class="es-modal-card">
            <div style="display: flex; justify-content: space-between; align-items: center; padding: 15px 18px; border-bottom: 1px solid #fecaca; background: #fef2f2;">
                <h3 style="margin: 0; font-size: 1rem; font-weight: 700; color: #991b1b; display: flex; align-items: center; gap: 7px;">
                    <i data-lucide="ban" style="width: 18px;"></i> {{ __('Dış Paylaşım Linkini İptal Et') }}
                </h3>
                <button type="button" class="es-modal-close" style="background: none; border: none; cursor: pointer; color: #991b1b;">
                    <i data-lucide="x" style="width: 18px;"></i>
                </button>
            </div>
            <form id="esRevokeForm" method="POST" style="padding: 20px;">
                @csrf
                <p style="font-size: 0.86rem; color: #475569; margin: 0 0 14px 0;">
                    <strong id="esRevokeEmail"></strong> {{ __('adresine gönderilen erişim bağlantısı anında geçersiz kılınacaktır. Alıcı bağlantıyı tekrar açamayacaktır.') }}
                </p>
                <div style="margin-bottom: 18px;">
                    <label style="display: block; font-size: 0.82rem; font-weight: 700; color: #334155; margin-bottom: 6px;">
                        {{ __('İptal Gerekçesi (Opsiyonel)') }}
                    </label>
                    <input type="text" name="revoke_reason" class="form-control" placeholder="{{ __('Örn: Yanlış alıcıya gönderildi / Belge revize edildi') }}"
                        style="width: 100%; height: 40px; border-radius: 8px; border: 1px solid #cbd5e1; padding: 8px 12px;">
                </div>
                <div style="display: flex; justify-content: flex-end; gap: 8px;">
                    <button type="button" class="btn btn-outline-secondary es-modal-close">{{ __('Vazgeç') }}</button>
                    <button type="submit" class="btn btn-danger">{{ __('Bağlantıyı İptal Et') }}</button>
                </div>
            </form>
        </div>
    </div>

    {{-- MODAL 2: GÜVENLİK AYARLARINI DÜZENLE (PIN / SÜRE / LİMİT) --}}
    <div id="esEditModal" class="es-modal-backdrop">
        <div class="es-modal-card">
            <div style="display: flex; justify-content: space-between; align-items: center; padding: 15px 18px; border-bottom: 1px solid #e2e8f0; background: #f8fafc;">
                <h3 style="margin: 0; font-size: 1rem; font-weight: 700; color: #0f172a; display: flex; align-items: center; gap: 7px;">
                    <i data-lucide="sliders-horizontal" style="width: 18px; color: var(--primary-color);"></i> {{ __('Paylaşım Güvenlik Ayarları') }}
                </h3>
                <button type="button" class="es-modal-close" style="background: none; border: none; cursor: pointer; color: #64748b;">
                    <i data-lucide="x" style="width: 18px;"></i>
                </button>
            </div>
            <form id="esEditForm" method="POST" style="padding: 20px;">
                @csrf
                @method('PATCH')

                <div style="font-size: 0.84rem; color: #475569; margin-bottom: 16px;">
                    {{ __('Alıcı:') }} <strong id="esEditEmail" style="color: #0f172a;"></strong>
                </div>

                <div style="margin-bottom: 14px;">
                    <label style="display: block; font-size: 0.82rem; font-weight: 700; color: #334155; margin-bottom: 5px;">
                        {{ __('Geçerlilik Bitiş Tarihi (Boş = Süresiz)') }}
                    </label>
                    <input type="datetime-local" name="expires_at" id="esEditExpires" class="form-control"
                        style="width: 100%; height: 40px; border-radius: 8px; border: 1px solid #cbd5e1; padding: 8px 12px;">
                </div>

                <div style="margin-bottom: 14px;">
                    <label style="display: block; font-size: 0.82rem; font-weight: 700; color: #334155; margin-bottom: 5px;">
                        {{ __('Maksimum Görüntüleme Limiti (Boş = Sınırsız)') }}
                    </label>
                    <input type="number" name="max_views" id="esEditMaxViews" min="1" max="1000" placeholder="{{ __('Örn: 5') }}" class="form-control"
                        style="width: 100%; height: 40px; border-radius: 8px; border: 1px solid #cbd5e1; padding: 8px 12px;">
                </div>

                <div style="margin-bottom: 14px; padding: 12px; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 10px;">
                    <label style="display: block; font-size: 0.82rem; font-weight: 700; color: #334155; margin-bottom: 6px;">
                        {{ __('Yeni Erişim PIN Kodu (4-12 karakter)') }}
                    </label>
                    <div style="display: flex; gap: 6px;">
                        <input type="text" name="new_pin" id="esEditNewPin" minlength="4" maxlength="12" placeholder="{{ __('Değiştirmek istemiyorsanız boş bırakın') }}"
                            class="form-control" style="flex: 1; height: 38px; border-radius: 8px; border: 1px solid #cbd5e1; padding: 6px 10px;">
                        <button type="button" id="esGenPinBtn" class="btn btn-sm btn-outline-primary" style="white-space: nowrap;">
                            {{ __('Rastgele 6 Hane') }}
                        </button>
                    </div>
                    <label id="esClearPinWrap" style="display: none; align-items: center; gap: 6px; margin-top: 10px; font-size: 0.8rem; color: #b91c1c; font-weight: 600; cursor: pointer;">
                        <input type="checkbox" name="clear_pin" value="1" id="esEditClearPin">
                        {{ __('Mevcut PIN korumasını kaldır') }}
                    </label>
                </div>

                <div style="display: flex; justify-content: flex-end; gap: 8px;">
                    <button type="button" class="btn btn-outline-secondary es-modal-close">{{ __('Vazgeç') }}</button>
                    <button type="submit" class="btn btn-primary">{{ __('Ayarları Kaydet') }}</button>
                </div>
            </form>
        </div>
    </div>

    {{-- MODAL 3: PIN GÖSTER / KOPYALA / YENİLE --}}
    <div id="esPinModal" class="es-modal-backdrop">
        <div class="es-modal-card">
            <div style="display: flex; justify-content: space-between; align-items: center; padding: 15px 18px; border-bottom: 1px solid #bfdbfe; background: #eff6ff;">
                <h3 style="margin: 0; font-size: 1rem; font-weight: 700; color: #1e40af; display: flex; align-items: center; gap: 7px;">
                    <i data-lucide="key-round" style="width: 18px;"></i> {{ __('Erişim PIN Kodu') }}
                </h3>
                <button type="button" class="es-modal-close" style="background: none; border: none; cursor: pointer; color: #1e40af;">
                    <i data-lucide="x" style="width: 18px;"></i>
                </button>
            </div>
            <div style="padding: 22px; text-align: center;">
                <div style="font-size: 0.84rem; color: #475569; margin-bottom: 12px;">
                    {{ __('Alıcı:') }} <strong id="esPinEmail" style="color: #0f172a;"></strong>
                </div>

                <div id="esPinDisplayBox" style="background: #0f172a; color: #fff; font-family: monospace; font-size: 1.75rem; font-weight: 800; letter-spacing: 0.25em; padding: 14px 18px; border-radius: 12px; margin-bottom: 14px;">
                    ••••••
                </div>

                <div id="esPinInfoMsg" style="font-size: 0.82rem; color: #475569; margin-bottom: 18px; line-height: 1.5;"></div>

                <div style="display: flex; justify-content: center; gap: 8px; flex-wrap: wrap;">
                    <button type="button" id="esPinCopyBtn" class="btn btn-primary" style="display: inline-flex; align-items: center; gap: 5px;">
                        <i data-lucide="copy" style="width: 15px;"></i> {{ __('PIN Kopyala') }}
                    </button>
                    <button type="button" id="esPinCopyMsgBtn" class="btn btn-outline-primary" style="display: inline-flex; align-items: center; gap: 5px;">
                        <i data-lucide="message-square" style="width: 15px;"></i> {{ __('Hazır Mesajı Kopyala') }}
                    </button>
                    <button type="button" id="esPinRegenBtn" class="btn btn-outline-danger" style="display: inline-flex; align-items: center; gap: 5px;">
                        <i data-lucide="refresh-cw" style="width: 15px;"></i> {{ __('Yeni PIN Üret') }}
                    </button>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function() {
    if (typeof lucide !== 'undefined') lucide.createIcons();

    function closeModals() {
        document.querySelectorAll('.es-modal-backdrop').forEach(m => m.style.display = 'none');
    }

    document.addEventListener('click', function(e) {
        if (e.target.closest('.es-modal-close') || e.target.classList.contains('es-modal-backdrop')) {
            closeModals();
        }
    });

    // Kopyala
    document.querySelectorAll('.es-copy-btn').forEach(btn => {
        btn.addEventListener('click', function() {
            const url = this.dataset.url;
            if (navigator.clipboard && url) {
                navigator.clipboard.writeText(url).then(() => {
                    const orig = this.innerHTML;
                    this.innerHTML = '<span style="font-size:0.72rem;font-weight:700;color:#16a34a;">Kopyalandı!</span>';
                    setTimeout(() => { this.innerHTML = orig; if (typeof lucide !== 'undefined') lucide.createIcons(); }, 1600);
                });
            }
        });
    });

    // İptal Modalı
    const revokeModal = document.getElementById('esRevokeModal');
    const revokeForm = document.getElementById('esRevokeForm');
    const revokeEmail = document.getElementById('esRevokeEmail');
    document.querySelectorAll('.es-revoke-btn').forEach(btn => {
        btn.addEventListener('click', function() {
            revokeForm.action = this.dataset.action;
            revokeEmail.textContent = this.dataset.email;
            revokeModal.style.display = 'flex';
        });
    });

    // Düzenle Modalı
    const editModal = document.getElementById('esEditModal');
    const editForm = document.getElementById('esEditForm');
    const editEmail = document.getElementById('esEditEmail');
    const editExpires = document.getElementById('esEditExpires');
    const editMaxViews = document.getElementById('esEditMaxViews');
    const editNewPin = document.getElementById('esEditNewPin');
    const editClearPin = document.getElementById('esEditClearPin');
    const clearPinWrap = document.getElementById('esClearPinWrap');
    const genPinBtn = document.getElementById('esGenPinBtn');

    document.querySelectorAll('.es-edit-btn').forEach(btn => {
        btn.addEventListener('click', function() {
            editForm.action = this.dataset.action;
            editEmail.textContent = this.dataset.email;
            editExpires.value = this.dataset.expires || '';
            editMaxViews.value = this.dataset.maxViews || '';
            editNewPin.value = '';
            editClearPin.checked = false;
            clearPinWrap.style.display = this.dataset.hasPin === '1' ? 'flex' : 'none';
            editModal.style.display = 'flex';
        });
    });

    if (genPinBtn) {
        genPinBtn.addEventListener('click', function() {
            const pin = String(Math.floor(100000 + Math.random() * 900000));
            editNewPin.value = pin;
            editClearPin.checked = false;
        });
    }

    // PIN Göster / Kopyala / Yenile Modalı
    const pinModal = document.getElementById('esPinModal');
    const pinEmailEl = document.getElementById('esPinEmail');
    const pinDisplayBox = document.getElementById('esPinDisplayBox');
    const pinInfoMsg = document.getElementById('esPinInfoMsg');
    const pinCopyBtn = document.getElementById('esPinCopyBtn');
    const pinCopyMsgBtn = document.getElementById('esPinCopyMsgBtn');
    const pinRegenBtn = document.getElementById('esPinRegenBtn');
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '{{ csrf_token() }}';

    let activePinValue = '';
    let activePinDocTitle = '';
    let activeRegenUrl = '';

    function setPinState(pin, msg) {
        activePinValue = pin || '';
        if (activePinValue) {
            pinDisplayBox.textContent = activePinValue;
            pinDisplayBox.style.background = '#0f172a';
            pinDisplayBox.style.color = '#ffffff';
            pinCopyBtn.style.display = 'inline-flex';
            pinCopyMsgBtn.style.display = 'inline-flex';
        } else {
            pinDisplayBox.textContent = 'GÖRÜNTÜLENEMEDİ';
            pinDisplayBox.style.background = '#fef2f2';
            pinDisplayBox.style.color = '#b91c1c';
            pinDisplayBox.style.fontSize = '1rem';
            pinCopyBtn.style.display = 'none';
            pinCopyMsgBtn.style.display = 'none';
        }
        pinInfoMsg.textContent = msg || '';
    }

    document.querySelectorAll('.es-pin-btn').forEach(btn => {
        btn.addEventListener('click', async function() {
            pinEmailEl.textContent = this.dataset.email || '';
            activePinDocTitle = this.dataset.docTitle || 'Doküman';
            activeRegenUrl = this.dataset.regenUrl || '';
            pinDisplayBox.style.fontSize = '1.75rem';
            pinDisplayBox.textContent = '...';
            pinInfoMsg.textContent = 'PIN kodu güvenli kasadan çözülüyor...';
            pinModal.style.display = 'flex';
            if (typeof lucide !== 'undefined') lucide.createIcons();

            try {
                const res = await fetch(this.dataset.revealUrl, {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' }
                });
                const data = await res.json();
                if (data.success && data.pin) {
                    setPinState(data.pin, 'Bu PIN görüntüleme işlemi denetim kayıtlarına işlendi. Alıcıya telefon/WhatsApp üzerinden iletebilirsiniz.');
                } else {
                    setPinState('', data.message || 'Eski PIN okunamadı. "Yeni PIN Üret" butonuna tıklayarak anında yeni 6 haneli PIN oluşturabilirsiniz.');
                }
            } catch (e) {
                setPinState('', 'PIN bilgisi alınırken ağ hatası oluştu.');
            }
        });
    });

    if (pinCopyBtn) {
        pinCopyBtn.addEventListener('click', function() {
            if (!activePinValue) return;
            navigator.clipboard?.writeText(activePinValue);
            const old = this.innerHTML;
            this.textContent = 'Kopyalandı!';
            setTimeout(() => { this.innerHTML = old; if (typeof lucide !== 'undefined') lucide.createIcons(); }, 1500);
        });
    }

    if (pinCopyMsgBtn) {
        pinCopyMsgBtn.addEventListener('click', function() {
            if (!activePinValue) return;
            const msg = 'Merhaba, "' + activePinDocTitle + '" belgesine erişim için PIN kodunuz: ' + activePinValue;
            navigator.clipboard?.writeText(msg);
            const old = this.innerHTML;
            this.textContent = 'Mesaj Kopyalandı!';
            setTimeout(() => { this.innerHTML = old; if (typeof lucide !== 'undefined') lucide.createIcons(); }, 1500);
        });
    }

    if (pinRegenBtn) {
        pinRegenBtn.addEventListener('click', async function() {
            if (!activeRegenUrl) return;
            if (!confirm('Mevcut PIN geçersiz kılınacak ve yeni 6 haneli PIN üretilecektir. Devam edilsin mi?')) return;
            try {
                const res = await fetch(activeRegenUrl, {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' }
                });
                const data = await res.json();
                if (data.success && data.pin) {
                    pinDisplayBox.style.fontSize = '1.75rem';
                    setPinState(data.pin, 'Yeni 6 haneli PIN kodu oluşturuldu ve kaydedildi. Alıcıya yeni kodu iletebilirsiniz.');
                } else {
                    alert(data.message || 'Yeni PIN üretilemedi.');
                }
            } catch (e) {
                alert('Yeni PIN üretilirken hata oluştu.');
            }
        });
    }
});
</script>
@endpush
