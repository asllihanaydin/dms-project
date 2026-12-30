@extends('layouts.app')

@section('content')
    <div class="page-header flex-between mb-20" style="flex-wrap: wrap; gap: 16px;">
        <div>
            <h1 class="page-title" style="font-size: 1.65rem; color: var(--primary-color); display: flex; align-items: center; gap: 10px; margin: 0;">
                <i data-lucide="inbox" style="width: 26px;"></i> {{ __('Dış Paydaştan Belge Talep Merkezi') }}
            </h1>
            <p class="text-muted" style="margin: 6px 0 0 0; font-size: 0.9rem;">
                {{ __('Tedarikçi, müşteri, banka, dış avukat, gümrük müşaviri veya adaylara PIN korumalı güvenli yükleme bağlantısı gönderin; yüklenen dosyalar hedef klasöre "Onay Bekleyen" olarak düşsün.') }}
            </p>
        </div>

        <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
            <a href="{{ route('external-shares.index') }}" class="btn btn-outline-secondary"
                style="display: inline-flex; align-items: center; gap: 6px; font-weight: 600;">
                <i data-lucide="share-2" style="width: 16px;"></i> {{ __('Dış Paylaşım Merkezi') }}
            </a>
            <a href="{{ route('approvals.index') }}" class="btn btn-outline-primary"
                style="display: inline-flex; align-items: center; gap: 6px; font-weight: 600;">
                <i data-lucide="check-square" style="width: 16px;"></i> {{ __('Onay Merkezim') }}
            </a>
            <button type="button" class="btn btn-primary" onclick="openCreateRequestModal()"
                style="display: inline-flex; align-items: center; gap: 7px; font-weight: 700; box-shadow: 0 4px 10px rgba(37, 99, 235, 0.22);">
                <i data-lucide="plus-circle" style="width: 17px;"></i> {{ __('Yeni Belge Talebi Oluştur') }}
            </button>
        </div>
    </div>

    @include('partials.alerts')

    {{-- YENİ OLUŞTURULAN TALEP HIZLI KOPYALAMA KARTI --}}
    @if (session('created_request_flash'))
        @php $cf = session('created_request_flash'); @endphp
        <div class="card mb-20" style="padding: 18px 20px; border-radius: 12px; background: linear-gradient(135deg, #ecfdf5 0%, #eff6ff 100%); border: 1.5px solid #6ee7b7;">
            <div style="display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: 12px;">
                <div>
                    <div style="font-size: 0.78rem; font-weight: 800; color: #047857; text-transform: uppercase; letter-spacing: 0.4px;">
                        ✅ {{ __('Güvenli Yükleme Portalı Hazır') }}
                    </div>
                    <div style="font-size: 1.05rem; font-weight: 800; color: #0f172a; margin-top: 2px;">
                        {{ $cf['title'] }} <span style="font-weight: 500; font-size: 0.85rem; color: #475569;">({{ $cf['recipient_email'] }})</span>
                    </div>
                </div>
                <a href="{{ $cf['portal_url'] }}" target="_blank" rel="noopener" class="btn btn-sm btn-outline-primary"
                    style="display: inline-flex; align-items: center; gap: 5px; font-weight: 700; background: #fff;">
                    <i data-lucide="external-link" style="width: 14px;"></i> {{ __('Portalı Önizle') }}
                </a>
            </div>

            <div style="display: grid; grid-template-columns: 1fr auto; gap: 10px; margin-top: 12px; align-items: center;">
                <div style="display: flex; align-items: center; gap: 8px; background: #fff; border: 1px solid #cbd5e1; border-radius: 8px; padding: 8px 12px;">
                    <i data-lucide="link-2" style="width: 16px; color: #2563eb; flex-shrink: 0;"></i>
                    <input type="text" readonly value="{{ $cf['portal_url'] }}" id="newReqPortalUrl"
                        style="border: none; outline: none; width: 100%; font-size: 0.84rem; font-family: monospace; color: #0f172a; background: transparent;">
                    <button type="button" class="btn btn-sm btn-primary" onclick="copyTextValue(@js($cf['portal_url']), this)" style="white-space: nowrap; font-weight: 700;">
                        {{ __('Linki Kopyala') }}
                    </button>
                </div>

                @if (!empty($cf['plain_pin']))
                    <div style="display: flex; align-items: center; gap: 8px; background: #fffbeb; border: 1px solid #fcd34d; border-radius: 8px; padding: 8px 12px;">
                        <span style="font-size: 0.78rem; font-weight: 700; color: #92400e;">PIN:</span>
                        <strong style="font-size: 1rem; letter-spacing: 0.14em; color: #b45309; font-family: monospace;">{{ $cf['plain_pin'] }}</strong>
                        <button type="button" class="btn btn-sm btn-outline-secondary" onclick="copyTextValue(@js($cf['plain_pin']), this)" style="background: #fff; font-weight: 700;">
                            {{ __('Kopyala') }}
                        </button>
                    </div>
                @endif
            </div>
        </div>
    @endif

    {{-- KPI KARTLARI --}}
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(185px, 1fr)); gap: 14px; margin-bottom: 20px;">
        <div class="card" style="padding: 15px 18px; border-radius: 12px; border: 1px solid var(--border-color); border-left: 4px solid #2563eb; background: #fff;">
            <div style="font-size: 0.74rem; font-weight: 700; color: #64748b; text-transform: uppercase;">{{ __('Toplam Talep') }}</div>
            <div style="font-size: 1.55rem; font-weight: 800; color: #0f172a; margin-top: 2px;">{{ $stats->total }}</div>
        </div>
        <div class="card" style="padding: 15px 18px; border-radius: 12px; border: 1px solid var(--border-color); border-left: 4px solid #059669; background: #fff;">
            <div style="font-size: 0.74rem; font-weight: 700; color: #065f46; text-transform: uppercase;">{{ __('Aktif Link') }}</div>
            <div style="font-size: 1.55rem; font-weight: 800; color: #059669; margin-top: 2px;">{{ $stats->active }}</div>
        </div>
        <div class="card" style="padding: 15px 18px; border-radius: 12px; border: 1px solid var(--border-color); border-left: 4px solid #7c3aed; background: #fff;">
            <div style="font-size: 0.74rem; font-weight: 700; color: #5b21b6; text-transform: uppercase;">{{ __('Gelen Belge') }}</div>
            <div style="font-size: 1.55rem; font-weight: 800; color: #7c3aed; margin-top: 2px;">{{ $stats->uploaded_files }}</div>
        </div>
        <div class="card" style="padding: 15px 18px; border-radius: 12px; border: 1px solid var(--border-color); border-left: 4px solid #d97706; background: #fff;">
            <div style="font-size: 0.74rem; font-weight: 700; color: #92400e; text-transform: uppercase;">{{ __('Onay Bekleyen') }}</div>
            <div style="font-size: 1.55rem; font-weight: 800; color: #d97706; margin-top: 2px;">{{ $stats->pending_approvals }}</div>
        </div>
        <div class="card" style="padding: 15px 18px; border-radius: 12px; border: 1px solid var(--border-color); border-left: 4px solid #0f766e; background: #fff;">
            <div style="font-size: 0.74rem; font-weight: 700; color: #115e59; text-transform: uppercase;">{{ __('PIN Korumalı') }}</div>
            <div style="font-size: 1.55rem; font-weight: 800; color: #0f766e; margin-top: 2px;">{{ $stats->pin_protected }}</div>
        </div>
    </div>

    {{-- ARAMA VE FİLTRE ÇUBUĞU --}}
    <div class="card mb-20" style="padding: 14px 18px; border-radius: 12px; border: 1px solid var(--border-color); background: #fff;">
        <form method="GET" action="{{ route('external-requests.index') }}" style="display: flex; gap: 10px; flex-wrap: wrap; align-items: center;">
            <div style="position: relative; flex: 1; min-width: 240px;">
                <i data-lucide="search" style="position: absolute; left: 11px; top: 50%; transform: translateY(-50%); width: 16px; color: #94a3b8;"></i>
                <input type="text" name="q" value="{{ $keyword }}" class="form-control"
                    placeholder="{{ __('Talep başlığı, firma/kişi, e-posta veya klasör ara...') }}"
                    style="width: 100%; height: 38px; padding: 6px 12px 6px 34px; border-radius: 8px; border: 1px solid #cbd5e1;">
            </div>

            <select name="status" onchange="this.form.submit()" class="form-control"
                style="height: 38px; padding: 6px 12px; border-radius: 8px; border: 1px solid #cbd5e1; width: auto;">
                <option value="all" {{ $status === 'all' ? 'selected' : '' }}>{{ __('Tüm Durumlar') }}</option>
                <option value="active" {{ $status === 'active' ? 'selected' : '' }}>{{ __('Aktif') }}</option>
                <option value="completed" {{ $status === 'completed' ? 'selected' : '' }}>{{ __('Limit Doldu / Tamamlandı') }}</option>
                <option value="expired" {{ $status === 'expired' ? 'selected' : '' }}>{{ __('Süresi Doldu') }}</option>
                <option value="revoked" {{ $status === 'revoked' ? 'selected' : '' }}>{{ __('İptal Edildi') }}</option>
            </select>

            <button type="submit" class="btn btn-primary" style="height: 38px; font-weight: 600;">{{ __('Filtrele') }}</button>
            @if ($keyword !== '' || $status !== 'all')
                <a href="{{ route('external-requests.index') }}" class="btn btn-outline-secondary" style="height: 38px; display: inline-flex; align-items: center;">{{ __('Temizle') }}</a>
            @endif
        </form>
    </div>

    {{-- TALEPLER TABLOSU --}}
    <div class="card" style="border-radius: 12px; overflow: hidden; border: 1px solid var(--border-color); background: #fff;">
        <div class="table-responsive">
            <table class="table" style="width: 100%; border-collapse: collapse; margin: 0;">
                <thead style="background: #f8fafc; border-bottom: 2px solid #e2e8f0; font-size: 0.76rem; text-transform: uppercase; color: #475569;">
                    <tr>
                        <th style="padding: 13px 16px;">{{ __('Talep & Hedef Klasör') }}</th>
                        <th style="padding: 13px 12px;">{{ __('Dış Paydaş') }}</th>
                        <th style="padding: 13px 12px;">{{ __('Gelen Evraklar') }}</th>
                        <th style="padding: 13px 12px;">{{ __('Durum & Geçerlilik') }}</th>
                        <th style="padding: 13px 12px;">{{ __('PIN Güvenliği') }}</th>
                        <th style="padding: 13px 16px; text-align: right;">{{ __('İşlemler') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($requests as $req)
                        @php
                            $statusStyle = match ($req->status_key) {
                                'active' => ['bg' => '#dcfce7', 'color' => '#166534'],
                                'revoked' => ['bg' => '#fee2e2', 'color' => '#991b1b'],
                                'expired' => ['bg' => '#fef3c7', 'color' => '#92400e'],
                                default => ['bg' => '#ede9fe', 'color' => '#5b21b6'],
                            };
                            $requestedList = is_array($req->requested_items) ? $req->requested_items : [];
                            $submittedLabels = $req->submissions->pluck('requested_item_label')->filter()->unique()->all();
                            $completedChecklistCount = count(array_intersect($requestedList, $submittedLabels));
                        @endphp
                        <tr style="border-bottom: 1px solid #f1f5f9;">
                            <td style="padding: 14px 16px; vertical-align: top; max-width: 340px;">
                                <div style="font-weight: 800; color: #0f172a; font-size: 0.94rem;">{{ $req->title }}</div>
                                <div style="margin-top: 4px; display: flex; flex-wrap: wrap; gap: 6px; align-items: center; font-size: 0.76rem;">
                                    @if ($req->folder)
                                        <a href="{{ route('folders.show', $req->folder_id) }}"
                                            style="display: inline-flex; align-items: center; gap: 4px; background: #eef2ff; color: #4338ca; padding: 2px 8px; border-radius: 999px; font-weight: 600; text-decoration: none;">
                                            <i data-lucide="folder" style="width: 12px; height: 12px;"></i> {{ $req->folder->name }}
                                        </a>
                                    @endif
                                    @if ($req->documentType)
                                        <span style="background: #f1f5f9; color: #475569; padding: 2px 8px; border-radius: 999px; font-weight: 600;">
                                            {{ $req->documentType->name }}
                                        </span>
                                    @endif
                                    @if ($req->subjectUser)
                                        <a href="{{ route('documents.index', ['subject_user_id' => $req->subjectUser->id]) }}"
                                            style="background: #f5f3ff; color: #5b21b6; border: 1px solid #ddd6fe; padding: 2px 8px; border-radius: 999px; font-weight: 700; text-decoration: none;">
                                            👤 {{ $req->subjectUser->name }}{{ $req->subjectUser->registration_no ? ' · ' . $req->subjectUser->registration_no : '' }}
                                        </a>
                                    @endif
                                    @if ($req->require_kvkk_consent)
                                        @php
                                            $kvkkSubCount = $req->submissions->whereNotNull('kvkk_consented_at')->count();
                                        @endphp
                                        <span style="background: #ecfdf5; color: #047857; border: 1px solid #6ee7b7; padding: 2px 8px; border-radius: 999px; font-weight: 700;"
                                            title="{{ $kvkkSubCount > 0 ? $kvkkSubCount . ' gönderimde 6698 KVKK onayı kayıtlı' : 'Yükleme öncesi 6698 KVKK aydınlatma onayı zorunlu' }}">
                                            🛡️ {{ $kvkkSubCount > 0 ? __('KVKK Onaylı') . " ({$kvkkSubCount})" : __('KVKK Zorunlu') }}
                                        </span>
                                    @endif
                                </div>
                                @if (!empty($requestedList))
                                    <div style="margin-top: 6px; font-size: 0.74rem; color: #475569;">
                                        <strong>{{ __('İstenenler') }} ({{ $completedChecklistCount }}/{{ count($requestedList) }}):</strong>
                                        {{ implode(', ', array_slice($requestedList, 0, 4)) }}{{ count($requestedList) > 4 ? ' +' . (count($requestedList) - 4) : '' }}
                                    </div>
                                @endif
                                <div style="margin-top: 4px; font-size: 0.72rem; color: #94a3b8;">
                                    {{ __('Oluşturan:') }} {{ $req->creator?->name ?? '-' }} · {{ $req->created_at?->format('d.m.Y H:i') }}
                                </div>
                            </td>

                            <td style="padding: 14px 12px; vertical-align: top;">
                                @if ($req->recipient_name)
                                    <div style="font-weight: 700; color: #0f172a; font-size: 0.88rem;">{{ $req->recipient_name }}</div>
                                @endif
                                <div style="font-size: 0.82rem; color: #2563eb; word-break: break-all;">{{ $req->recipient_email }}</div>
                                @if ($req->last_accessed_at)
                                    <div style="font-size: 0.72rem; color: #64748b; margin-top: 4px;">
                                        {{ __('Son giriş:') }} {{ $req->last_accessed_at->format('d.m.Y H:i') }}
                                        @if ($req->last_accessed_ip)
                                            ({{ $req->last_accessed_ip }})
                                        @endif
                                    </div>
                                @endif
                            </td>

                            <td style="padding: 14px 12px; vertical-align: top; min-width: 200px;">
                                <div style="font-weight: 800; font-size: 0.88rem; color: {{ $req->uploaded_count > 0 ? '#059669' : '#64748b' }};">
                                    {{ $req->uploaded_count }} / {{ $req->max_files }} {{ __('dosya') }}
                                </div>
                                @if ($req->submissions->isNotEmpty())
                                    <div style="margin-top: 6px; display: flex; flex-direction: column; gap: 4px;">
                                        @foreach ($req->submissions->take(4) as $sub)
                                            @if ($sub->document)
                                                <a href="{{ route('documents.show', $sub->document->id) }}"
                                                    style="display: inline-flex; align-items: center; gap: 5px; font-size: 0.75rem; color: #1e40af; text-decoration: none; background: #eff6ff; padding: 3px 7px; border-radius: 6px; border: 1px solid #dbeafe;">
                                                    <span style="flex-shrink: 0;">{{ $sub->document->status === 'published' ? '✅' : ($sub->document->status === 'rejected' ? '❌' : '⏳') }}</span>
                                                    <span style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap; max-width: 190px;" title="{{ $sub->document->title }}">
                                                        {{ $sub->document->document_number }} · {{ $sub->original_file_name }}
                                                    </span>
                                                </a>
                                            @endif
                                        @endforeach
                                        @if ($req->submissions->count() > 4)
                                            <span style="font-size: 0.72rem; color: #64748b;">+{{ $req->submissions->count() - 4 }} {{ __('dosya daha') }}</span>
                                        @endif
                                    </div>
                                @else
                                    <div style="font-size: 0.75rem; color: #94a3b8; margin-top: 3px;">{{ __('Henüz yükleme yapılmadı') }}</div>
                                @endif
                            </td>

                            <td style="padding: 14px 12px; vertical-align: top; white-space: nowrap;">
                                <span style="display: inline-block; padding: 3px 9px; border-radius: 999px; font-size: 0.74rem; font-weight: 700; background: {{ $statusStyle['bg'] }}; color: {{ $statusStyle['color'] }};">
                                    {{ $req->status_label }}
                                </span>
                                <div style="font-size: 0.75rem; color: #475569; margin-top: 5px;">
                                    {{ $req->expires_at ? __('Bitiş: ') . $req->expires_at->format('d.m.Y H:i') : __('Süresiz') }}
                                </div>
                            </td>

                            <td style="padding: 14px 12px; vertical-align: top; white-space: nowrap;">
                                @if ($req->hasPin())
                                    <div style="display: inline-flex; align-items: center; gap: 5px;">
                                        <span style="background: #f0fdfa; color: #0f766e; border: 1px solid #99f6e4; padding: 2px 8px; border-radius: 6px; font-size: 0.74rem; font-weight: 700;">
                                            🔒 PIN Aktif
                                        </span>
                                        @if ($req->canRevealPin())
                                            <button type="button" class="btn btn-sm btn-outline-secondary"
                                                onclick="revealRequestPin({{ $req->id }}, this)"
                                                style="padding: 2px 7px; font-size: 0.72rem;" title="{{ __('PIN Kodunu Göster') }}">
                                                {{ __('Göster') }}
                                            </button>
                                        @endif
                                        <button type="button" class="btn btn-sm btn-outline-secondary"
                                            onclick="regenerateRequestPin({{ $req->id }}, this)"
                                            style="padding: 2px 7px; font-size: 0.72rem;" title="{{ __('Yeni 6 Haneli PIN Üret') }}">
                                            ↻
                                        </button>
                                    </div>
                                    <div id="pin-display-{{ $req->id }}" style="margin-top: 4px; font-family: monospace; font-weight: 800; font-size: 0.85rem; color: #b45309; display: none;"></div>
                                @else
                                    <span style="font-size: 0.75rem; color: #94a3b8;">{{ __('PIN Yok') }}</span>
                                @endif
                            </td>

                            <td style="padding: 14px 16px; vertical-align: top; text-align: right; white-space: nowrap;">
                                <div style="display: inline-flex; gap: 6px; align-items: center;">
                                    <button type="button" class="btn btn-sm btn-outline-primary"
                                        onclick="copyTextValue(@js($req->portal_url), this)"
                                        title="{{ __('Yükleme Portalı Bağlantısını Kopyala') }}" style="font-size: 0.75rem; font-weight: 600;">
                                        <i data-lucide="copy" style="width: 13px;"></i> {{ __('Link') }}
                                    </button>
                                    <a href="{{ $req->portal_url }}" target="_blank" rel="noopener" class="btn btn-sm btn-outline-secondary"
                                        title="{{ __('Portalı Yeni Sekmede Aç') }}" style="padding: 4px 7px;">
                                        <i data-lucide="external-link" style="width: 13px;"></i>
                                    </a>
                                    @if (!$req->isRevoked())
                                        <form method="POST" action="{{ route('external-requests.revoke', $req->id) }}" style="margin: 0;"
                                            onsubmit="return confirm('Bu belge yükleme bağlantısını iptal etmek istediğinize emin misiniz?');">
                                            @csrf
                                            <button type="submit" class="btn btn-sm btn-outline-danger" title="{{ __('Bağlantıyı İptal Et') }}" style="padding: 4px 8px; font-size: 0.74rem;">
                                                {{ __('İptal') }}
                                            </button>
                                        </form>
                                    @else
                                        <form method="POST" action="{{ route('external-requests.reactivate', $req->id) }}" style="margin: 0;">
                                            @csrf
                                            <button type="submit" class="btn btn-sm btn-outline-success" title="{{ __('Bağlantıyı Yeniden Aktifleştir') }}" style="padding: 4px 8px; font-size: 0.74rem;">
                                                {{ __('Aç') }}
                                            </button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" style="text-align: center; padding: 48px 20px; color: #64748b;">
                                <i data-lucide="inbox" style="width: 40px; height: 40px; opacity: 0.35; margin-bottom: 10px;"></i>
                                <div style="font-weight: 700; font-size: 0.95rem; color: #334155;">{{ __('Henüz dış paydaştan belge talebi oluşturulmamış.') }}</div>
                                <div style="font-size: 0.84rem; margin-top: 4px;">
                                    {{ __('Finans, Hukuk, İK, Satınalma veya Dış Ticaret için dış paydaşlardan güvenli şekilde evrak toplamak üzere yeni bir talep oluşturabilirsiniz.') }}
                                </div>
                                <button type="button" class="btn btn-primary mt-15" onclick="openCreateRequestModal()" style="margin-top: 14px; font-weight: 700;">
                                    + {{ __('İlk Belge Talebini Oluştur') }}
                                </button>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($requests->hasPages())
            <div style="padding: 14px 18px; border-top: 1px solid #f1f5f9;">
                {{ $requests->links() }}
            </div>
        @endif
    </div>

    {{-- YENİ BELGE TALEBİ OLUŞTUR MODALI --}}
    <div id="createRequestModal"
        style="display: none; position: fixed; inset: 0; background: rgba(15, 23, 42, 0.6); backdrop-filter: blur(3px); z-index: 2100; align-items: center; justify-content: center; padding: 16px;"
        onclick="if (event.target === this) closeCreateRequestModal();">
        <div style="background: #fff; border-radius: 14px; width: 100%; max-width: 720px; max-height: 90vh; display: flex; flex-direction: column; overflow: hidden; box-shadow: 0 24px 55px rgba(15, 23, 42, 0.28);">
            <div style="padding: 16px 22px; background: #f8fafc; border-bottom: 1px solid #e2e8f0; display: flex; justify-content: space-between; align-items: center;">
                <h3 style="margin: 0; font-size: 1.1rem; font-weight: 800; color: #0f172a; display: flex; align-items: center; gap: 8px;">
                    <i data-lucide="upload-cloud" style="width: 20px; color: var(--primary-color);"></i>
                    {{ __('Dış Paydaştan Güvenli Belge Talebi Oluştur') }}
                </h3>
                <button type="button" onclick="closeCreateRequestModal()" style="background: none; border: none; font-size: 1.5rem; color: #64748b; cursor: pointer; line-height: 1;">&times;</button>
            </div>

            <form method="POST" action="{{ route('external-requests.store') }}" style="padding: 20px 22px; overflow-y: auto;">
                @csrf

                <div style="margin-bottom: 14px;">
                    <label style="display: block; font-size: 0.82rem; font-weight: 700; color: #334155; margin-bottom: 5px;">
                        {{ __('Talep Başlığı') }} <span style="color: #dc2626;">*</span>
                    </label>
                    <input type="text" name="title" required value="{{ old('title') }}" class="form-control"
                        placeholder="{{ __('Örn: ABC Lojistik — Cari Açılış Evrakları / 2026-412 E. Dava Delilleri') }}"
                        style="width: 100%; padding: 9px 12px; border: 1px solid #cbd5e1; border-radius: 8px;">
                </div>

                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-bottom: 14px;">
                    <div>
                        <label style="display: block; font-size: 0.82rem; font-weight: 700; color: #334155; margin-bottom: 5px;">
                            {{ __('Dış Paydaş Adı / Firma') }}
                        </label>
                        <input type="text" name="recipient_name" value="{{ old('recipient_name') }}" class="form-control"
                            placeholder="{{ __('Örn: Garanti BBVA / Av. Mehmet Kaya') }}"
                            style="width: 100%; padding: 9px 12px; border: 1px solid #cbd5e1; border-radius: 8px;">
                    </div>
                    <div>
                        <label style="display: block; font-size: 0.82rem; font-weight: 700; color: #334155; margin-bottom: 5px;">
                            {{ __('Dış Paydaş E-Posta') }} <span style="color: #dc2626;">*</span>
                        </label>
                        <input type="email" name="recipient_email" required value="{{ old('recipient_email') }}" class="form-control"
                            placeholder="ornek@firma.com"
                            style="width: 100%; padding: 9px 12px; border: 1px solid #cbd5e1; border-radius: 8px;">
                    </div>
                </div>

                <div style="display: grid; grid-template-columns: 1.2fr 1fr; gap: 12px; margin-bottom: 14px;">
                    <div>
                        <label style="display: block; font-size: 0.82rem; font-weight: 700; color: #334155; margin-bottom: 5px;">
                            {{ __('Belgelerin Düşeceği Hedef Klasör') }} <span style="color: #dc2626;">*</span>
                        </label>
                        <select name="folder_id" required class="form-control"
                            style="width: 100%; padding: 9px 12px; border: 1px solid #cbd5e1; border-radius: 8px; background: #fff;">
                            <option value="">{{ __('-- Klasör Seçiniz --') }}</option>
                            @foreach ($flatFolders as $fId => $fPath)
                                <option value="{{ $fId }}" {{ (string) old('folder_id', $preselectFolderId) === (string) $fId ? 'selected' : '' }}>
                                    {{ $fPath }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label style="display: block; font-size: 0.82rem; font-weight: 700; color: #334155; margin-bottom: 5px;">
                            {{ __('Doküman Tipi (Opsiyonel)') }}
                        </label>
                        <select name="document_type_id" class="form-control"
                            style="width: 100%; padding: 9px 12px; border: 1px solid #cbd5e1; border-radius: 8px; background: #fff;">
                            <option value="">{{ __('-- Genel Doküman --') }}</option>
                            @foreach ($documentTypes as $dt)
                                <option value="{{ $dt->id }}" {{ (string) old('document_type_id') === (string) $dt->id ? 'selected' : '' }}>
                                    {{ $dt->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div style="margin-bottom: 14px;">
                    <label style="display: block; font-size: 0.82rem; font-weight: 700; color: #334155; margin-bottom: 5px;">
                        👤 {{ __('İlgili Personel / Özlük Sahibi (Mevcut Çalışan İçin — Opsiyonel)') }}
                    </label>
                    <select name="subject_user_id" class="form-control"
                        style="width: 100%; padding: 9px 12px; border: 1px solid #cbd5e1; border-radius: 8px; background: #fff;">
                        <option value="">{{ __('-- Bağlı Personel Yok (Yeni Aday / Tedarikçi / Genel) --') }}</option>
                        @foreach ($allEmployees ?? [] as $emp)
                            <option value="{{ $emp->id }}" {{ (string) old('subject_user_id') === (string) $emp->id ? 'selected' : '' }}>
                                {{ $emp->display_label }}
                            </option>
                        @endforeach
                    </select>
                    <div style="font-size: 0.72rem; color: #64748b; margin-top: 3px;">
                        {{ __('Mevcut bir çalışandan eksik/yenilenen özlük veya sertifika belgesi istiyorsanız seçebilirsiniz; gelen tüm belgeler otomatik bu personelle eşleşir.') }}
                    </div>
                </div>

                {{-- İSTENEN EVRAK LİSTESİ + HAZIR DEPARTMAN ŞABLON ÇİPLERİ --}}
                <div style="background: #f8fafc; border: 1px dashed #93c5fd; border-radius: 10px; padding: 13px 15px; margin-bottom: 14px;">
                    <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 6px; margin-bottom: 5px;">
                        <label for="reqItemsTextarea" style="font-size: 0.85rem; font-weight: 800; color: #1e40af; margin: 0;">
                            📋 {{ __('Karşı Taraftan Hangi Belgeleri İstiyorsunuz?') }}
                        </label>
                        <span style="font-size: 0.72rem; font-weight: 700; color: #475569; background: #e2e8f0; padding: 2px 8px; border-radius: 999px;">
                            {{ __('İsteğe Bağlı') }}
                        </span>
                    </div>
                    <p style="margin: 0 0 10px 0; font-size: 0.78rem; color: #475569; line-height: 1.45;">
                        {{ __('İstediğiniz belgeleri her satıra bir belge gelecek şekilde yazarsanız karşı tarafın ekranında takip edilebilir bir evrak listesi (⬜ → ✅) görünür ve yüklenen dosyalar otomatik bu başlıklarla kaydedilir. Boş bırakırsanız karşı taraf istediği dosyaları serbestçe yükler.') }}
                    </p>
                    <div style="display: flex; flex-wrap: wrap; align-items: center; gap: 6px; margin-bottom: 8px;">
                        <span style="font-size: 0.73rem; font-weight: 700; color: #64748b;">{{ __('Hazır paket doldur:') }}</span>
                        <button type="button" class="btn btn-sm btn-outline-primary" style="font-size: 0.72rem; background: #f5f3ff; border-color: #c4b5fd; color: #5b21b6; font-weight: 700;"
                            onclick="applyRequestTemplate('hr_onboarding')">👥 {{ __('İK: İşe Giriş Özlük (Tam Paket)') }}</button>
                        <button type="button" class="btn btn-sm btn-outline-primary" style="font-size: 0.72rem; background: #f5f3ff; border-color: #c4b5fd; color: #5b21b6; font-weight: 700;"
                            onclick="applyRequestTemplate('hr_intern')">🎓 {{ __('İK: Stajyer Paketi') }}</button>
                        <button type="button" class="btn btn-sm btn-outline-primary" style="font-size: 0.72rem; background: #fff7ed; border-color: #fdba74; color: #9a3412; font-weight: 700;"
                            onclick="applyRequestTemplate('hr_subcontractor')">🦺 {{ __('İSG / Alt İşveren') }}</button>
                        <button type="button" class="btn btn-sm btn-outline-primary" style="font-size: 0.72rem; background: #fff;"
                            onclick="applyRequestTemplate('finance')">💰 {{ __('Finans / Cari Açılış') }}</button>
                        <button type="button" class="btn btn-sm btn-outline-primary" style="font-size: 0.72rem; background: #fff;"
                            onclick="applyRequestTemplate('trade')">🌍 {{ __('İhracat / Gümrük') }}</button>
                        <button type="button" class="btn btn-sm btn-outline-primary" style="font-size: 0.72rem; background: #fff;"
                            onclick="applyRequestTemplate('legal')">⚖️ {{ __('Hukuk / Dava') }}</button>
                        <button type="button" class="btn btn-sm btn-outline-secondary" style="font-size: 0.72rem; background: #fff;"
                            onclick="clearRequestTemplate()">{{ __('Temizle') }}</button>
                    </div>
                    <textarea name="requested_items_text" id="reqItemsTextarea" rows="3" class="form-control"
                        placeholder="{{ __("Örnek (her satıra 1 belge yazın):\nVergi Levhası\nİmza Sirküleri\nIBAN Teyit Yazısı") }}"
                        style="width: 100%; padding: 8px 10px; border: 1px solid #cbd5e1; border-radius: 8px; font-size: 0.84rem; background: #fff;">{{ old('requested_items_text') }}</textarea>
                    <div id="reqItemsCountHint" style="margin-top: 5px; font-size: 0.74rem; font-weight: 600; color: #64748b;">
                        {{ __('Liste boş — karşı taraf dosyalarını serbestçe yükleyebilir.') }}
                    </div>
                </div>

                <div style="display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 12px; margin-bottom: 14px;">
                    <div>
                        <label style="display: block; font-size: 0.8rem; font-weight: 700; color: #334155; margin-bottom: 5px;">
                            {{ __('Gizlilik Seviyesi') }}
                        </label>
                        <select name="privacy_level" class="form-control"
                            style="width: 100%; padding: 8px 10px; border: 1px solid #cbd5e1; border-radius: 8px; background: #fff;">
                            @foreach ($privacyLevels as $pKey => $pLabel)
                                <option value="{{ $pKey }}" {{ old('privacy_level', 'confidential') === $pKey ? 'selected' : '' }}>
                                    {{ __($pLabel) }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label style="display: block; font-size: 0.8rem; font-weight: 700; color: #334155; margin-bottom: 5px;">
                            {{ __('Son Geçerlilik Tarihi') }}
                        </label>
                        <input type="date" name="expires_at" value="{{ old('expires_at', now()->addDays(7)->toDateString()) }}"
                            min="{{ now()->addDay()->toDateString() }}" class="form-control"
                            style="width: 100%; padding: 8px 10px; border: 1px solid #cbd5e1; border-radius: 8px;">
                    </div>
                    <div>
                        <label style="display: block; font-size: 0.8rem; font-weight: 700; color: #334155; margin-bottom: 5px;">
                            {{ __('Maks. Dosya Adedi') }}
                        </label>
                        <input type="number" name="max_files" min="1" max="100" value="{{ old('max_files', 20) }}" class="form-control"
                            style="width: 100%; padding: 8px 10px; border: 1px solid #cbd5e1; border-radius: 8px;">
                    </div>
                </div>

                <div style="background: #f0fdfa; border: 1px solid #99f6e4; border-radius: 9px; padding: 12px 14px; margin-bottom: 14px;">
                    <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 10px;">
                        <label style="display: inline-flex; align-items: center; gap: 7px; font-weight: 700; font-size: 0.84rem; color: #0f766e; cursor: pointer; margin: 0;">
                            <input type="checkbox" name="use_pin" id="reqUsePin" value="1" checked style="width: 17px; height: 17px; accent-color: #0d9488;">
                            🔒 {{ __('Erişim PIN Kodu Zorunlu Olsun (Önerilen)') }}
                        </label>
                        <input type="text" name="access_pin" id="reqCustomPin" maxlength="20"
                            placeholder="{{ __('Boş bırakılırsa 6 haneli otomatik üretilir') }}"
                            style="padding: 6px 10px; border: 1px solid #99f6e4; border-radius: 7px; font-size: 0.8rem; width: 255px; background: #fff;">
                    </div>
                </div>

                {{-- 6698 SAYILI KVKK AYDINLATMA METNİ ONAYI --}}
                <div style="background: #f5f3ff; border: 1px solid #ddd6fe; border-radius: 9px; padding: 12px 14px; margin-bottom: 14px;">
                    <label style="display: inline-flex; align-items: center; gap: 8px; font-weight: 700; font-size: 0.84rem; color: #5b21b6; cursor: pointer; margin: 0;">
                        <input type="checkbox" name="require_kvkk_consent" id="reqRequireKvkk" value="1"
                            {{ old('require_kvkk_consent') ? 'checked' : '' }}
                            style="width: 17px; height: 17px; accent-color: #7c3aed;">
                        🛡️ {{ __('Yükleme Öncesi 6698 Sayılı KVKK Aydınlatma Metni Onayı Zorunlu Olsun (İK & Özlük İçin Önerilen)') }}
                    </label>
                    <div id="reqKvkkTextWrap" style="margin-top: 10px; display: {{ old('require_kvkk_consent') ? 'block' : 'none' }};">
                        <label style="display: block; font-size: 0.76rem; font-weight: 700; color: #4c1d95; margin-bottom: 4px;">
                            {{ __('Aday / Paydaş Ekranında Gösterilecek KVKK Aydınlatma Metni (İsterseniz Özelleştirebilirsiniz)') }}
                        </label>
                        <textarea name="kvkk_consent_text" id="reqKvkkTextarea" rows="4" class="form-control"
                            style="width: 100%; padding: 8px 10px; border: 1px solid #c4b5fd; border-radius: 7px; font-size: 0.78rem; background: #fff; line-height: 1.45;">{{ old('kvkk_consent_text', $defaultKvkkText ?? '') }}</textarea>
                        <div style="font-size: 0.71rem; color: #6d28d9; margin-top: 4px;">
                            ✓ {{ __('Karşı taraf onay verdiğinde tarih/saat, IP adresi ve metnin SHA-256 sürüm kodu denetim kayıtlarına otomatik işlenir.') }}
                        </div>
                    </div>
                </div>

                <div style="margin-bottom: 14px;">
                    <label style="display: block; font-size: 0.82rem; font-weight: 700; color: #334155; margin-bottom: 5px;">
                        {{ __('Dış Paydaşa Not / Talimat (Opsiyonel)') }}
                    </label>
                    <textarea name="note" rows="2" class="form-control"
                        placeholder="{{ __('Örn: Lütfen tüm belgeleri PDF formatında ve güncel tarihli olarak yükleyiniz.') }}"
                        style="width: 100%; padding: 8px 10px; border: 1px solid #cbd5e1; border-radius: 8px;">{{ old('note') }}</textarea>
                </div>

                <div style="margin-bottom: 18px;">
                    <label style="display: inline-flex; align-items: center; gap: 7px; font-size: 0.84rem; font-weight: 600; color: #1e293b; cursor: pointer;">
                        <input type="checkbox" name="send_email" value="1" checked style="width: 17px; height: 17px;">
                        📧 {{ __('Oluşturduktan sonra dış paydaşa otomatik davet e-postası gönder') }}
                    </label>
                </div>

                <div style="display: flex; justify-content: flex-end; gap: 8px; border-top: 1px solid #e2e8f0; padding-top: 14px;">
                    <button type="button" onclick="closeCreateRequestModal()" class="btn btn-outline-secondary">{{ __('Vazgeç') }}</button>
                    <button type="submit" class="btn btn-primary" style="font-weight: 700;">
                        {{ __('Güvenli Talep Linki Oluştur') }}
                    </button>
                </div>
            </form>
        </div>
    </div>
@endsection

@push('scripts')
<script>
    const REQ_CSRF = @json(csrf_token());
    const REQ_BASE_URL = @json(url('/external-requests'));

    window.openCreateRequestModal = function () {
        const m = document.getElementById('createRequestModal');
        if (m) m.style.display = 'flex';
        if (typeof lucide !== 'undefined') lucide.createIcons();
    };

    window.closeCreateRequestModal = function () {
        const m = document.getElementById('createRequestModal');
        if (m) m.style.display = 'none';
    };

    function updateReqItemsCountHint() {
        const ta = document.getElementById('reqItemsTextarea');
        const hint = document.getElementById('reqItemsCountHint');
        if (!ta || !hint) return;
        const items = ta.value.split(/[\r\n,;]+/).map(s => s.trim()).filter(Boolean);
        if (items.length === 0) {
            hint.style.color = '#64748b';
            hint.textContent = 'Liste boş — karşı taraf dosyalarını serbestçe yükleyebilir.';
        } else {
            hint.style.color = '#047857';
            hint.textContent = `✓ ${items.length} evrak kalemi tanımlandı — karşı tarafta işaretlenebilir kontrol listesi olarak görünecek.`;
        }
    }

    window.applyRequestTemplate = function (kind) {
        const map = {
            hr_onboarding: {
                items: [
                    'Nüfus Cüzdanı / Kimlik Fotokopisi',
                    'Yerleşim Yeri (İkametgah) Belgesi',
                    'Adli Sicil Kaydı (e-Devlet)',
                    'Diploma / Mezuniyet Belgesi',
                    'İşe Giriş Sağlık Raporu',
                    'Askerlik Durum Belgesi',
                    'SGK Hizmet Dökümü',
                    'Biyometrik / Vesikalık Fotoğraf',
                    'IBAN / Banka Hesap Bilgisi'
                ],
                kvkk: true,
                note: 'Lütfen tüm işe giriş özlük evraklarınızı okunaklı PDF veya görsel formatında ilgili başlıkları seçerek yükleyiniz. (Adli sicil ve ikametgah belgeleri e-Devlet barkodlu olmalıdır.)'
            },
            hr_intern: {
                items: [
                    'Okul Zorunlu Staj Belgesi',
                    'SGK İşe Giriş Bildirgesi (Okul)',
                    'Kimlik Fotokopisi',
                    'Sağlık Raporu',
                    'Öğrenci Belgesi',
                    'Vesikalık Fotoğraf'
                ],
                kvkk: true,
                note: 'Lütfen staj başlangıç tarihinizden önce tüm staj evraklarınızı okunaklı şekilde yükleyiniz.'
            },
            hr_subcontractor: {
                items: [
                    'SGK İşe Giriş Bildirgesi',
                    'İSG Temel Eğitim Sertifikası',
                    'Periyodik Sağlık Muayene Raporu',
                    'Mesleki Yeterlilik (MYK) Belgesi',
                    'KKD Zimmet Tutanağı',
                    'Kimlik Fotokopisi'
                ],
                kvkk: true,
                note: 'Tesis girişinden önce alt işveren personelinizin güncel İSG ve SGK belgelerini eksiksiz yükleyiniz.'
            },
            finance: { items: ['Vergi Levhası', 'İmza Sirküleri', 'Ticaret Sicil Gazetesi', 'IBAN Teyit Yazısı'], kvkk: false },
            trade: { items: ['Gümrük Beyannamesi (GÇB)', 'Konşimento (B/L) / CMR', 'Ticari Fatura', 'Çeki Listesi (Packing List)'], kvkk: false },
            legal: { items: ['Vekaletname', 'Dava / Cevap Dilekçesi', 'Delil Listesi ve Ekleri', 'İhtarname / Tebligat'], kvkk: false }
        };
        const tpl = map[kind];
        const ta = document.getElementById('reqItemsTextarea');
        if (ta && tpl) {
            ta.value = tpl.items.join('\n');
            updateReqItemsCountHint();

            const kvkkCb = document.getElementById('reqRequireKvkk');
            const kvkkWrap = document.getElementById('reqKvkkTextWrap');
            if (kvkkCb && kvkkWrap && tpl.kvkk) {
                kvkkCb.checked = true;
                kvkkWrap.style.display = 'block';
            }
            const noteEl = document.querySelector('#createRequestModal textarea[name="note"]');
            if (noteEl && tpl.note && noteEl.value.trim() === '') {
                noteEl.value = tpl.note;
            }
        }
    };

    window.clearRequestTemplate = function () {
        const ta = document.getElementById('reqItemsTextarea');
        if (ta) {
            ta.value = '';
            updateReqItemsCountHint();
        }
    };

    window.copyTextValue = function (val, btn) {
        if (!navigator.clipboard) {
            window.prompt('Kopyalamak için Ctrl+C kullanın:', val);
            return;
        }
        navigator.clipboard.writeText(val).then(() => {
            if (!btn) return;
            const orig = btn.innerHTML;
            btn.innerHTML = '✓ Kopyalandı';
            setTimeout(() => { btn.innerHTML = orig; }, 1600);
        });
    };

    window.revealRequestPin = async function (id, btn) {
        try {
            const resp = await fetch(`${REQ_BASE_URL}/${id}/reveal-pin`, {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': REQ_CSRF, 'Accept': 'application/json' }
            });
            const data = await resp.json();
            if (!resp.ok || !data.pin) throw new Error(data.message || 'PIN alınamadı');
            const box = document.getElementById(`pin-display-${id}`);
            if (box) {
                box.textContent = 'PIN: ' + data.pin;
                box.style.display = 'block';
            }
        } catch (err) {
            alert(err.message || 'PIN gösterilemedi.');
        }
    };

    window.regenerateRequestPin = async function (id) {
        if (!confirm('Bu bağlantı için yeni bir 6 haneli PIN üretilsin mi? Eski PIN geçersiz olacaktır.')) return;
        try {
            const resp = await fetch(`${REQ_BASE_URL}/${id}/regenerate-pin`, {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': REQ_CSRF, 'Accept': 'application/json' }
            });
            const data = await resp.json();
            if (!resp.ok || !data.pin) throw new Error(data.message || 'PIN üretilemedi');
            const box = document.getElementById(`pin-display-${id}`);
            if (box) {
                box.textContent = 'Yeni PIN: ' + data.pin;
                box.style.display = 'block';
            }
        } catch (err) {
            alert(err.message || 'PIN yenilenemedi.');
        }
    };

    document.addEventListener('DOMContentLoaded', function () {
        if (typeof lucide !== 'undefined') lucide.createIcons();

        const reqTa = document.getElementById('reqItemsTextarea');
        if (reqTa) {
            reqTa.addEventListener('input', updateReqItemsCountHint);
            updateReqItemsCountHint();
        }

        const usePin = document.getElementById('reqUsePin');
        const customPin = document.getElementById('reqCustomPin');
        if (usePin && customPin) {
            usePin.addEventListener('change', function () {
                customPin.disabled = !this.checked;
                customPin.style.opacity = this.checked ? '1' : '0.5';
            });
        }

        const kvkkCb = document.getElementById('reqRequireKvkk');
        const kvkkWrap = document.getElementById('reqKvkkTextWrap');
        if (kvkkCb && kvkkWrap) {
            kvkkCb.addEventListener('change', function () {
                kvkkWrap.style.display = this.checked ? 'block' : 'none';
            });
        }

        @if (!empty($openCreateModal) || $errors->any())
            window.openCreateRequestModal();
        @endif
    });
</script>
@endpush
