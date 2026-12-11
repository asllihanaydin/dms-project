@extends('layouts.app')

@section('content')
    <div style="display: flex; justify-content: space-between; align-items: center; gap: 14px; flex-wrap: wrap; margin-bottom: 22px;">
        <div>
            <h1 class="page-title" style="font-size: 1.65rem; color: var(--primary-color); display: flex; align-items: center; gap: 10px; margin: 0;">
                <i data-lucide="lock" style="width: 26px;"></i> {{ __('Sistem ve Gizlilik Seviyeleri') }}
            </h1>
            <p class="text-muted" style="margin: 6px 0 0 0; font-size: 0.9rem;">
                {{ __('Kurumsal gizlilik seviyelerini tanımlayın; eklenen her yeni seviye otomatik olarak Roller ve Yetkiler matrisine yansır.') }}
            </p>
        </div>
        <a href="{{ route('admin.roles.index') }}" class="btn btn-outline-primary"
            style="display: inline-flex; align-items: center; gap: 8px; font-weight: 600; text-decoration: none;">
            <i data-lucide="shield" style="width: 17px;"></i> {{ __('Roller ve Yetki Matrisleri') }}
        </a>
    </div>

    @include('partials.alerts')

    <div class="card" style="background: var(--surface-color); border: 1px solid var(--border-color); border-top: 4px solid var(--primary-color); border-radius: 12px; padding: 24px;">
        <h3 style="margin-top: 0; margin-bottom: 6px; color: var(--primary-color); font-size: 1.1rem;">
            {{ __('Dinamik Gizlilik Seviyeleri') }}
        </h3>
        <p style="margin: 0 0 18px 0; font-size: 0.84rem; color: #64748b;">
            {{ __('Yeni bir gizlilik seviyesi eklediğinizde ilgili görüntüleme yetkisi otomatik oluşturulur ve Roller ve Yetkiler ekranından rollere atanabilir.') }}
        </p>

        <form action="{{ route('admin.privacy-levels.store') }}" method="POST"
            style="display: flex; gap: 12px; align-items: flex-end; margin-bottom: 24px; flex-wrap: wrap; background: #f8fafc; padding: 16px; border-radius: 10px; border: 1px solid #e2e8f0;">
            @csrf
            <div style="flex: 2; min-width: 230px;">
                <label for="privacyLabelInput" style="display: block; font-size: 0.82rem; font-weight: 700; color: #334155; margin-bottom: 6px;">
                    {{ __('Görünen Etiket *') }}
                </label>
                <input type="text" id="privacyLabelInput" name="label" class="form-control" value="{{ old('label') }}"
                    placeholder="{{ __('Örn: Yönetim Kurulu Özel') }}" required
                    style="width: 100%; border-radius: 8px; padding: 10px 12px; border: 1px solid #cbd5e1;">
            </div>
            <div style="flex: 1.2; min-width: 200px;">
                <label for="privacyKeyInput" style="display: block; font-size: 0.82rem; font-weight: 700; color: #334155; margin-bottom: 6px;">
                    {{ __('Sistem Anahtar Kodu *') }}
                </label>
                <input type="text" id="privacyKeyInput" name="key" class="form-control" value="{{ old('key') }}"
                    placeholder="{{ __('Örn: yonetim_kurulu_ozel') }}" required data-auto="true"
                    style="width: 100%; border-radius: 8px; padding: 10px 12px; border: 1px solid #cbd5e1; font-family: monospace;">
            </div>
            <button type="submit" class="btn btn-primary" style="height: 42px; font-weight: 700; padding: 0 18px;">
                + {{ __('Gizlilik Seviyesi Ekle') }}
            </button>
        </form>

        <div style="overflow-x: auto;">
            <table style="width: 100%; border-collapse: collapse; font-size: 0.92rem;">
                <thead>
                    <tr style="border-bottom: 2px solid var(--border-color); background: #f8fafc; text-align: left;">
                        <th style="padding: 12px 14px; font-size: 0.8rem; text-transform: uppercase; color: #475569;">{{ __('Sistem Kodu') }}</th>
                        <th style="padding: 12px 14px; font-size: 0.8rem; text-transform: uppercase; color: #475569;">{{ __('Görünen Etiket') }}</th>
                        <th style="padding: 12px 14px; font-size: 0.8rem; text-transform: uppercase; color: #475569; text-align: center; width: 130px;">{{ __('Belge Sayısı') }}</th>
                        <th style="padding: 12px 14px; font-size: 0.8rem; text-transform: uppercase; color: #475569; text-align: right; width: 170px;">{{ __('İşlem') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($privacyLevels ?? [] as $key => $label)
                        @php
                            $isCore = in_array($key, $corePrivacyLevels ?? ['public', 'confidential', 'strictly_confidential'], true);
                            $docCount = (int) ($usageCounts[$key] ?? 0);
                        @endphp
                        <tr style="border-bottom: 1px solid #f1f5f9;">
                            <td style="padding: 12px 14px;">
                                <code style="background: #f1f5f9; padding: 3px 8px; border-radius: 5px; font-size: 0.82rem; color: #0f172a;">{{ $key }}</code>
                            </td>
                            <td style="padding: 12px 14px; font-weight: 600; color: #0f172a;">{{ $label }}</td>
                            <td style="padding: 12px 14px; text-align: center;">
                                <span style="display: inline-block; padding: 3px 10px; border-radius: 999px; font-size: 0.8rem; font-weight: 600; background: {{ $docCount > 0 ? '#eff6ff' : '#f1f5f9' }}; color: {{ $docCount > 0 ? '#1d4ed8' : '#64748b' }};">
                                    {{ number_format($docCount, 0, ',', '.') }}
                                </span>
                            </td>
                            <td style="padding: 12px 14px; text-align: right;">
                                @if ($isCore)
                                    <span style="display: inline-block; background: #fef08a; color: #854d0e; font-size: 0.74rem; font-weight: 700; padding: 3px 10px; border-radius: 999px;">
                                        🔒 {{ __('Çekirdek Seviye') }}
                                    </span>
                                @elseif ($docCount > 0)
                                    <button type="button" class="btn btn-sm btn-outline-secondary" disabled
                                        title="{{ __('Bu seviyeyi kullanan :count belge bulunduğu için silinemez.', ['count' => $docCount]) }}"
                                        style="opacity: 0.5; cursor: not-allowed;">
                                        {{ __('Kullanımda') }}
                                    </button>
                                @else
                                    <form action="{{ route('admin.privacy-levels.destroy', $key) }}" method="POST" style="display: inline; margin: 0;"
                                        onsubmit="return confirm('{{ __('Bu gizlilik seviyesini ve bağlı yetkisini silmek istediğinize emin misiniz?') }}');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-outline-danger">{{ __('Sil') }}</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endsection

@push('scripts')
<script>
    document.addEventListener('DOMContentLoaded', function () {
        if (window.lucide) lucide.createIcons();

        const labelInp = document.getElementById('privacyLabelInput');
        const keyInp = document.getElementById('privacyKeyInput');
        if (labelInp && keyInp) {
            if (keyInp.value.trim() !== '') {
                keyInp.setAttribute('data-auto', 'false');
            }
            labelInp.addEventListener('input', function () {
                if (keyInp.getAttribute('data-auto') === 'true') {
                    keyInp.value = this.value.toLocaleLowerCase('tr-TR')
                        .replace(/ğ/g, 'g').replace(/ü/g, 'u').replace(/ş/g, 's')
                        .replace(/ı/g, 'i').replace(/ö/g, 'o').replace(/ç/g, 'c')
                        .replace(/[^a-z0-9]/g, '_').replace(/_+/g, '_').replace(/^_|_$/g, '');
                }
            });
            keyInp.addEventListener('input', () => keyInp.setAttribute('data-auto', 'false'));
        }
    });
</script>
@endpush
