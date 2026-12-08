@extends('layouts.app')

@section('content')
    <div class="page-header flex-between" style="margin-bottom: 24px;">
        <div>
            <h1 class="page-title">{{ __('Sistem ve Gizlilik Ayarları') }}</h1>
            <p class="text-muted">{{ __('Kurumsal gizlilik seviyelerini ve genel sistem yapılandırmasını yönetin.') }}</p>
        </div>
        <a href="{{ route('settings.permissions') }}" class="btn btn-outline-primary" style="display: inline-flex; align-items: center; gap: 8px;">
            <i data-lucide="shield" style="width: 18px;"></i> {{ __('Yetki Matrisi & Rol Ayarları') }}
        </a>
    </div>

    @include('partials.alerts')

    <div class="card" style="background: var(--surface-color); border: 1px solid var(--border-color); border-radius: 10px; padding: 24px;">
        <h3 style="margin-top: 0; margin-bottom: 16px; color: var(--primary-color);">
            {{ __('Dinamik Gizlilik Seviyeleri') }}
        </h3>

        <form action="{{ route('admin.privacy-levels.store') }}" method="POST" style="display: flex; gap: 12px; align-items: flex-end; margin-bottom: 24px; flex-wrap: wrap;">
            @csrf
            <div style="flex: 1; min-width: 200px;">
                <label style="display: block; font-size: 0.85rem; font-weight: 600; margin-bottom: 6px;">{{ __('Anahtar Kod (İngilizce)') }}</label>
                <input type="text" name="key" class="form-control" placeholder="orn: board_only" required>
            </div>
            <div style="flex: 2; min-width: 240px;">
                <label style="display: block; font-size: 0.85rem; font-weight: 600; margin-bottom: 6px;">{{ __('Görünen Etiket (Türkçe)') }}</label>
                <input type="text" name="label" class="form-control" placeholder="Örn: Yönetim Kurulu Özel" required>
            </div>
            <button type="submit" class="btn btn-primary" style="height: 42px;">
                {{ __('Gizlilik Seviyesi Ekle') }}
            </button>
        </form>

        <table class="table" style="width: 100%; border-collapse: collapse;">
            <thead>
                <tr style="border-bottom: 2px solid var(--border-color); text-align: left;">
                    <th style="padding: 10px;">{{ __('Kod') }}</th>
                    <th style="padding: 10px;">{{ __('Etiket') }}</th>
                    <th style="padding: 10px; text-align: right;">{{ __('İşlem') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($privacyLevels ?? [] as $key => $label)
                    <tr style="border-bottom: 1px solid var(--border-color);">
                        <td style="padding: 10px;"><code>{{ $key }}</code></td>
                        <td style="padding: 10px;">{{ $label }}</td>
                        <td style="padding: 10px; text-align: right;">
                            @if (!in_array($key, ['public', 'confidential', 'strictly_confidential']))
                                <form action="{{ route('admin.privacy-levels.destroy', $key) }}" method="POST" style="display: inline;" onsubmit="return confirm('{{ __('Bu gizlilik seviyesini silmek istediğinize emin misiniz?') }}');">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-outline-danger">{{ __('Sil') }}</button>
                                </form>
                            @else
                                <span class="badge badge-secondary">{{ __('Çekirdek Seviye') }}</span>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endsection
