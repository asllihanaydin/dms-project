@extends('layouts.app')

@section('content')
    @php
        $initialTab = session('active_tab', 'tab-given');
        $allowedTabs = !empty($isAdmin) ? ['tab-given', 'tab-received', 'tab-admin-all'] : ['tab-given', 'tab-received'];
        if (!in_array($initialTab, $allowedTabs, true)) {
            $initialTab = 'tab-given';
        }
        $now = now();
        $activeGivenCount = $given->filter(fn ($d) => $d->is_active && $d->end_date && $now->lte($d->end_date))->count();
        $activeReceivedCount = $received->filter(fn ($d) => $d->is_active && $d->start_date && $d->end_date && $now->gte($d->start_date) && $now->lte($d->end_date))->count();
    @endphp

    <div class="page-header" style="margin-bottom: 18px;">
        <h1 class="page-title" style="margin: 0 0 6px 0; font-size: 1.65rem; color: var(--primary-color);">
            🤝 {{ __('Vekalet Yönetimi') }}
        </h1>
        <p class="text-muted" style="margin: 0; font-size: 0.9rem;">
            {{ __('İzinli veya raporlu olduğunuz dönemlerde iş akışlarının ve belge onaylarının durmaması için yetkilerinizi güvenle devredin.') }}
        </p>
    </div>

    @include('partials.alerts')

    <div class="doc-detail-layout mt-20">
        <aside class="doc-tabs-sidebar card glass-card">
            <ul class="vertical-tabs" id="delegationTabs">
                <li class="tab-item {{ $initialTab === 'tab-given' ? 'active' : '' }}" data-target="tab-given">
                    <span>📤 {{ __('Verdiğim Vekaletler') }}</span>
                    @if ($activeGivenCount > 0)
                        <span class="del-tab-pill">{{ $activeGivenCount }}</span>
                    @endif
                </li>
                <li class="tab-item {{ $initialTab === 'tab-received' ? 'active' : '' }}" data-target="tab-received">
                    <span>📥 {{ __('Bana Verilen Vekaletler') }}</span>
                    @if ($activeReceivedCount > 0)
                        <span class="del-tab-pill pill-warn">{{ $activeReceivedCount }}</span>
                    @endif
                </li>
                @if (!empty($isAdmin))
                    <li class="tab-item {{ $initialTab === 'tab-admin-all' ? 'active' : '' }}" data-target="tab-admin-all">
                        <span>🛡️ {{ __('Tüm Aktif Vekaletler') }}</span>
                        <span class="del-tab-pill">{{ $allActiveDelegations->count() }}</span>
                    </li>
                @endif
            </ul>
        </aside>

        <main class="doc-tab-content card glass-card">
            {{-- SEKME 1: VERDİĞİM VEKALETLER --}}
            <div id="tab-given" class="tab-pane {{ $initialTab === 'tab-given' ? 'active' : '' }}"
                style="display: {{ $initialTab === 'tab-given' ? 'block' : 'none' }};">
                <h2 style="color: var(--primary-color); margin: 0 0 16px 0; font-size: 1.2rem;">{{ __('Yeni Vekalet Tanımla') }}</h2>

                <form action="{{ route('profile.delegations.store') }}" method="POST" class="modern-form"
                    style="background: #f8fafc; padding: 20px; border-radius: 12px; border: 1px dashed #cbd5e1; margin-bottom: 26px;">
                    @csrf
                    <div class="del-form-grid">
                        <div class="form-group">
                            <label for="proxySelect" class="del-label">{{ __('Vekil Tayin Edilecek Personel') }} <span class="text-danger">*</span></label>
                            <select name="proxy_id" id="proxySelect" class="form-control" required>
                                <option value="">{{ __('-- Personel Seçin --') }}</option>
                                @foreach ($users as $u)
                                    <option value="{{ $u->id }}" {{ (string) old('proxy_id') === (string) $u->id ? 'selected' : '' }}>
                                        {{ $u->name }}{{ $u->department ? ' — ' . $u->department->name : '' }}
                                    </option>
                                @endforeach
                            </select>
                            @error('proxy_id')
                                <span class="del-field-err">⚠️ {{ $message }}</span>
                            @enderror
                        </div>

                        <div class="form-group">
                            <label for="delReason" class="del-label">{{ __('Vekalet Sebebi') }} <span class="text-danger">*</span></label>
                            <input type="text" id="delReason" name="reason" value="{{ old('reason') }}" class="form-control"
                                placeholder="{{ __('Örn: Yıllık İzin, Sağlık Raporu, Seyahat') }}" required maxlength="255">
                            @error('reason')
                                <span class="del-field-err">⚠️ {{ $message }}</span>
                            @enderror
                        </div>

                        <div class="form-group">
                            <label for="delStartDate" class="del-label">{{ __('Başlangıç Tarihi ve Saati') }} <span class="text-danger">*</span></label>
                            <input type="datetime-local" id="delStartDate" name="start_date"
                                value="{{ old('start_date', now()->format('Y-m-d\TH:i')) }}" class="form-control" required>
                            @error('start_date')
                                <span class="del-field-err">⚠️ {{ $message }}</span>
                            @enderror
                        </div>

                        <div class="form-group">
                            <div style="display: flex; justify-content: space-between; align-items: center; gap: 6px; margin-bottom: 6px;">
                                <label for="delEndDate" class="del-label" style="margin: 0;">{{ __('Bitiş Tarihi ve Saati') }} <span class="text-danger">*</span></label>
                                <div style="display: flex; gap: 4px;">
                                    <button type="button" class="del-preset-btn" onclick="setDelegationDuration(1)">+1 Gün</button>
                                    <button type="button" class="del-preset-btn" onclick="setDelegationDuration(3)">+3 Gün</button>
                                    <button type="button" class="del-preset-btn" onclick="setDelegationDuration(7)">+1 Hafta</button>
                                    <button type="button" class="del-preset-btn" onclick="setDelegationDuration(14)">+2 Hafta</button>
                                </div>
                            </div>
                            <input type="datetime-local" id="delEndDate" name="end_date"
                                value="{{ old('end_date', now()->addDay()->setTime(18, 0)->format('Y-m-d\TH:i')) }}" class="form-control" required>
                            @error('end_date')
                                <span class="del-field-err">⚠️ {{ $message }}</span>
                            @enderror
                        </div>
                    </div>

                    <div style="margin-top: 14px; padding: 12px 14px; border-radius: 10px; background: #fff7ed; border: 1px solid #fed7aa;">
                        <label style="display: flex; align-items: flex-start; gap: 10px; cursor: pointer; margin: 0;">
                            <input type="checkbox" name="include_strictly_confidential" value="1"
                                {{ old('include_strictly_confidential') ? 'checked' : '' }}
                                style="margin-top: 3px; width: 16px; height: 16px; accent-color: #b91c1c; flex-shrink: 0;">
                            <div>
                                <div style="font-weight: 700; font-size: 0.88rem; color: #9a3412;">
                                    🔐 {{ __('Çok Gizli (Kasa Korumalı) belgelere erişim ve onay yetkisini de dahil et') }}
                                </div>
                                <div style="font-size: 0.78rem; color: #7c2d12; margin-top: 3px; line-height: 1.45;">
                                    {{ __('Varsayılan olarak kapalıdır. İşaretlenmezse vekiliniz Çok Gizli / Yönetim Kurulu belgelerinizi göremez ve onaylayamaz. İşaretlerseniz vekiliniz kendi kasa şifresiyle bu belgelere erişebilir (tüm erişimler vekilin kendi adıyla loglanır ve filigranlanır; kendi kasa şifreniz asla paylaşılmaz).') }}
                                </div>
                            </div>
                        </label>
                    </div>

                    <div style="display: flex; justify-content: flex-end; margin-top: 16px;">
                        <button type="submit" class="btn btn-primary" style="font-weight: 700; padding: 10px 20px;">
                            ➕ {{ __('Vekaleti Başlat') }}
                        </button>
                    </div>
                </form>

                <h3 style="margin: 0 0 12px 0; font-size: 1.08rem; color: #0f172a;">{{ __('Geçmiş ve Aktif Vekaletlerim') }}</h3>
                <div style="overflow-x: auto;">
                    <table class="table modern-table" style="width: 100%; border-collapse: collapse;">
                        <thead>
                            <tr>
                                <th>{{ __('Vekil Personel') }}</th>
                                <th>{{ __('Tarih Aralığı') }}</th>
                                <th>{{ __('Sebep') }}</th>
                                <th>{{ __('Kapsam') }}</th>
                                <th>{{ __('Durum') }}</th>
                                <th style="text-align: right;">{{ __('İşlem') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($given as $del)
                                @php
                                    $isCancelled = !$del->is_active;
                                    $isActiveNow = $del->is_active && $now->gte($del->start_date) && $now->lte($del->end_date);
                                    $isPending = $del->is_active && $now->lt($del->start_date);
                                    $canCancel = $isActiveNow || $isPending;
                                @endphp
                                <tr>
                                    <td>
                                        <strong>{{ $del->proxy?->name ?? __('Silinmiş Personel') }}</strong>
                                        @if ($del->proxy?->department)
                                            <div style="font-size: 0.76rem; color: #64748b;">{{ $del->proxy->department->name }}</div>
                                        @endif
                                    </td>
                                    <td style="font-size: 0.84rem; white-space: nowrap;">
                                        <div>{{ $del->start_date->format('d.m.Y H:i') }}</div>
                                        <div style="color: #64748b; font-size: 0.76rem;">→ {{ $del->end_date->format('d.m.Y H:i') }}</div>
                                    </td>
                                    <td>{{ $del->reason ?: '-' }}</td>
                                    <td style="white-space: nowrap;">
                                        @if ($del->include_strictly_confidential)
                                            <span class="badge" style="background: #fef2f2; color: #b91c1c; border: 1px solid #fecaca;">🔐 {{ __('Çok Gizli Dahil') }}</span>
                                        @else
                                            <span class="badge" style="background: #f1f5f9; color: #334155; border: 1px solid #cbd5e1;">🛡️ {{ __('Standart (Kasa Hariç)') }}</span>
                                        @endif
                                    </td>
                                    <td>
                                        @if ($isCancelled)
                                            <span class="badge" style="background: #fee2e2; color: #991b1b; border: 1px solid #fecaca;">⛔ {{ __('İptal Edildi') }}</span>
                                        @elseif ($isActiveNow)
                                            <span class="badge badge-success">🟢 {{ __('Aktif') }}</span>
                                        @elseif ($isPending)
                                            <span class="badge badge-warning">⏳ {{ __('Bekliyor') }}</span>
                                        @else
                                            <span class="badge badge-secondary">⚪ {{ __('Süresi Doldu') }}</span>
                                        @endif
                                    </td>
                                    <td style="text-align: right;">
                                        @if ($canCancel)
                                            <form action="{{ route('profile.delegations.destroy', $del->id) }}" method="POST" style="margin: 0;"
                                                onsubmit="return confirm('{{ __('Bu vekaleti iptal etmek istediğinize emin misiniz?') }}');">
                                                @csrf
                                                @method('DELETE')
                                                <input type="hidden" name="active_tab" value="tab-given">
                                                <button type="submit" class="btn btn-sm btn-danger">{{ __('İptal Et') }}</button>
                                            </form>
                                        @else
                                            <span style="font-size: 0.78rem; color: #94a3b8;">—</span>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" style="text-align: center; color: #64748b; padding: 28px;">
                                        {{ __('Henüz kimseye vekalet vermediniz.') }}
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            {{-- SEKME 2: BANA VERİLEN VEKALETLER --}}
            <div id="tab-received" class="tab-pane {{ $initialTab === 'tab-received' ? 'active' : '' }}"
                style="display: {{ $initialTab === 'tab-received' ? 'block' : 'none' }};">
                <h2 style="color: var(--warning-color); margin: 0 0 14px 0; font-size: 1.2rem;">{{ __('Bana Devredilen Yetkiler') }}</h2>
                <div class="alert alert-warning" style="margin-bottom: 18px; border-radius: 8px; padding: 12px 15px; font-size: 0.88rem;">
                    💡 {!! __('Aşağıdaki listede durumu <strong>"Aktif"</strong> olan kişilere ait iş akışlarını ve belge onaylarını, kendi hesabınız üzerinden <strong>vekaleten</strong> gerçekleştirebilirsiniz.') !!}
                </div>

                <div style="overflow-x: auto;">
                    <table class="table modern-table" style="width: 100%; border-collapse: collapse;">
                        <thead>
                            <tr>
                                <th>{{ __('Yetkiyi Devreden (Asıl Sahip)') }}</th>
                                <th>{{ __('Tarih Aralığı') }}</th>
                                <th>{{ __('Sebep') }}</th>
                                <th>{{ __('Kapsam') }}</th>
                                <th>{{ __('Durum') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($received as $rec)
                                @php
                                    $recCancelled = !$rec->is_active;
                                    $recActiveNow = $rec->is_active && $now->gte($rec->start_date) && $now->lte($rec->end_date);
                                    $recPending = $rec->is_active && $now->lt($rec->start_date);
                                @endphp
                                <tr>
                                    <td>
                                        <strong>{{ $rec->delegator?->name ?? __('Silinmiş Personel') }}</strong>
                                        @if ($rec->delegator?->department)
                                            <div style="font-size: 0.76rem; color: #64748b;">{{ $rec->delegator->department->name }}</div>
                                        @endif
                                    </td>
                                    <td style="font-size: 0.84rem; white-space: nowrap;">
                                        <div>{{ $rec->start_date->format('d.m.Y H:i') }}</div>
                                        <div style="color: #64748b; font-size: 0.76rem;">→ {{ $rec->end_date->format('d.m.Y H:i') }}</div>
                                    </td>
                                    <td>{{ $rec->reason ?: '-' }}</td>
                                    <td style="white-space: nowrap;">
                                        @if ($rec->include_strictly_confidential)
                                            <span class="badge" style="background: #fef2f2; color: #b91c1c; border: 1px solid #fecaca;">🔐 {{ __('Çok Gizli Dahil') }}</span>
                                        @else
                                            <span class="badge" style="background: #f1f5f9; color: #334155; border: 1px solid #cbd5e1;">🛡️ {{ __('Standart (Kasa Hariç)') }}</span>
                                        @endif
                                    </td>
                                    <td>
                                        @if ($recCancelled)
                                            <span class="badge" style="background: #fee2e2; color: #991b1b; border: 1px solid #fecaca;">⛔ {{ __('İptal Edildi') }}</span>
                                        @elseif ($recActiveNow)
                                            <span class="badge badge-success">🟢 {{ __('Aktif') }}</span>
                                        @elseif ($recPending)
                                            <span class="badge badge-warning">⏳ {{ __('Bekliyor') }}</span>
                                        @else
                                            <span class="badge badge-secondary">⚪ {{ __('Süresi Doldu') }}</span>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" style="text-align: center; color: #64748b; padding: 28px;">
                                        {{ __('Şu anda kimsenin vekili değilsiniz.') }}
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            {{-- SEKME 3: YÖNETİCİ DENETİMİ (TÜM AKTİF VEKALETLER) --}}
            @if (!empty($isAdmin))
                <div id="tab-admin-all" class="tab-pane {{ $initialTab === 'tab-admin-all' ? 'active' : '' }}"
                    style="display: {{ $initialTab === 'tab-admin-all' ? 'block' : 'none' }};">
                    <h2 style="color: var(--primary-color); margin: 0 0 10px 0; font-size: 1.2rem;">🛡️ {{ __('Sistemdeki Tüm Aktif ve Bekleyen Vekaletler') }}</h2>
                    <p class="text-muted" style="margin: 0 0 18px 0; font-size: 0.88rem;">
                        {{ __('Yönetici yetkisiyle kurum genelindeki aktif veya ileri tarihli vekaletleri denetleyebilir, gerekirse sonlandırabilirsiniz.') }}
                    </p>
                    <div style="overflow-x: auto;">
                        <table class="table modern-table" style="width: 100%; border-collapse: collapse;">
                            <thead>
                                <tr>
                                    <th>{{ __('Yetkiyi Devreden') }}</th>
                                    <th>{{ __('Vekil Personel') }}</th>
                                    <th>{{ __('Tarih Aralığı') }}</th>
                                    <th>{{ __('Sebep') }}</th>
                                    <th>{{ __('Kapsam') }}</th>
                                    <th>{{ __('Durum') }}</th>
                                    <th style="text-align: right;">{{ __('İşlem') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($allActiveDelegations as $admDel)
                                    <tr>
                                        <td>
                                            <strong>{{ $admDel->delegator?->name ?? __('Silinmiş Personel') }}</strong>
                                            @if ($admDel->delegator?->department)
                                                <div style="font-size: 0.75rem; color: #64748b;">{{ $admDel->delegator->department->name }}</div>
                                            @endif
                                        </td>
                                        <td>
                                            <strong>{{ $admDel->proxy?->name ?? __('Silinmiş Personel') }}</strong>
                                            @if ($admDel->proxy?->department)
                                                <div style="font-size: 0.75rem; color: #64748b;">{{ $admDel->proxy->department->name }}</div>
                                            @endif
                                        </td>
                                        <td style="font-size: 0.84rem; white-space: nowrap;">
                                            <div>{{ $admDel->start_date->format('d.m.Y H:i') }}</div>
                                            <div style="color: #64748b; font-size: 0.76rem;">→ {{ $admDel->end_date->format('d.m.Y H:i') }}</div>
                                        </td>
                                        <td>{{ $admDel->reason ?: '-' }}</td>
                                        <td style="white-space: nowrap;">
                                            @if ($admDel->include_strictly_confidential)
                                                <span class="badge" style="background: #fef2f2; color: #b91c1c; border: 1px solid #fecaca;">🔐 {{ __('Çok Gizli Dahil') }}</span>
                                            @else
                                                <span class="badge" style="background: #f1f5f9; color: #334155; border: 1px solid #cbd5e1;">🛡️ {{ __('Standart (Kasa Hariç)') }}</span>
                                            @endif
                                        </td>
                                        <td>
                                            @if ($now->gte($admDel->start_date))
                                                <span class="badge badge-success">🟢 {{ __('Aktif') }}</span>
                                            @else
                                                <span class="badge badge-warning">⏳ {{ __('Bekliyor') }}</span>
                                            @endif
                                        </td>
                                        <td style="text-align: right;">
                                            @if (!$admDel->delegator?->hasRole('Super Admin') || auth()->user()->hasRole('Super Admin'))
                                                <form action="{{ route('profile.delegations.destroy', $admDel->id) }}" method="POST" style="margin: 0;"
                                                    onsubmit="return confirm('{{ __('Bu kullanıcıya ait vekaleti yönetici yetkisiyle sonlandırmak istediğinize emin misiniz?') }}');">
                                                    @csrf
                                                    @method('DELETE')
                                                    <input type="hidden" name="active_tab" value="tab-admin-all">
                                                    <button type="submit" class="btn btn-sm btn-danger">{{ __('Sonlandır') }}</button>
                                                </form>
                                            @else
                                                <span style="font-size: 0.76rem; color: #64748b; font-weight: 600;">🔒 {{ __('Super Admin Korumalı') }}</span>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="7" style="text-align: center; color: #64748b; padding: 28px;">
                                            {{ __('Sistemde aktif veya ileri tarihli vekalet bulunmuyor.') }}
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif
        </main>
    </div>
@endsection

@push('scripts')
    <script>
        function fmtDateTimeLocal(d) {
            const pad = n => String(n).padStart(2, '0');
            return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`;
        }

        window.setDelegationDuration = function (days) {
            const startEl = document.getElementById('delStartDate');
            const endEl = document.getElementById('delEndDate');
            if (!startEl || !endEl) return;

            const base = startEl.value ? new Date(startEl.value) : new Date();
            if (isNaN(base.getTime())) return;

            const target = new Date(base.getTime());
            target.setDate(target.getDate() + Number(days));
            target.setHours(18, 0, 0, 0);
            endEl.value = fmtDateTimeLocal(target);
        };

        document.addEventListener('DOMContentLoaded', function () {
            const tabs = document.querySelectorAll('#delegationTabs .tab-item');
            const panes = document.querySelectorAll('.tab-pane');

            tabs.forEach(tab => {
                tab.addEventListener('click', function () {
                    tabs.forEach(t => t.classList.remove('active'));
                    panes.forEach(p => {
                        p.classList.remove('active');
                        p.style.display = 'none';
                    });

                    this.classList.add('active');
                    const target = document.getElementById(this.getAttribute('data-target'));
                    if (target) {
                        target.classList.add('active');
                        target.style.display = 'block';
                    }
                });
            });

            if (typeof TomSelect !== 'undefined' && document.getElementById('proxySelect')) {
                new TomSelect('#proxySelect', {
                    create: false,
                    maxOptions: 100,
                    sortField: { field: 'text', direction: 'asc' },
                    placeholder: 'Kime vekalet vereceğinizi ad veya departmanla arayın...'
                });
            }
        });
    </script>

    <style>
        .del-form-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 16px;
        }
        @media (max-width: 780px) {
            .del-form-grid {
                grid-template-columns: 1fr;
            }
        }
        .del-label {
            display: block;
            font-weight: 700;
            font-size: 0.84rem;
            color: #334155;
            margin-bottom: 6px;
        }
        .del-field-err {
            display: block;
            color: #dc2626;
            font-size: 0.8rem;
            font-weight: 600;
            margin-top: 4px;
        }
        .del-preset-btn {
            background: #e2e8f0;
            color: #334155;
            border: none;
            border-radius: 5px;
            padding: 2px 7px;
            font-size: 0.7rem;
            font-weight: 700;
            cursor: pointer;
        }
        .del-preset-btn:hover {
            background: #cbd5e1;
        }
        .del-tab-pill {
            background: #eff6ff;
            color: #1d4ed8;
            font-size: 0.72rem;
            font-weight: 700;
            padding: 1px 7px;
            border-radius: 999px;
            margin-left: 6px;
        }
        .del-tab-pill.pill-warn {
            background: #fef3c7;
            color: #92400e;
        }
    </style>
@endpush
