@extends('layouts.app')

@section('content')
    <div class="page-header flex-between" style="margin-bottom: 20px;">
        <div>
            <h1 class="page-title">{{ __('Otomatik Rapor Motoru') }}</h1>
            <p class="text-muted">{{ __('Periyodik olarak üretilip e-posta ile gönderilecek kurumsal Excel/CSV ve PDF raporlarını yönetin.') }}</p>
        </div>
    </div>

    @include('partials.alerts')

    <div style="display: grid; grid-template-columns: minmax(290px, 1fr) 2.2fr; gap: 24px; align-items: start;">
        {{-- SOL: YENİ RAPOR FORMU --}}
        <div class="card" style="background: var(--surface-color); border: 1px solid var(--border-color); border-radius: 12px; padding: 20px;">
            <h3 style="margin-top: 0; margin-bottom: 16px; color: var(--primary-color); font-size: 1.05rem; display: flex; align-items: center; gap: 8px;">
                <i data-lucide="calendar-plus" style="width: 18px;"></i> {{ __('Yeni Zamanlanmış Rapor Oluştur') }}
            </h3>
            <form action="{{ route('reports.store') }}" method="POST">
                @csrf
                <div class="form-group" style="margin-bottom: 14px;">
                    <label style="display: block; font-size: 0.84rem; font-weight: 600; margin-bottom: 6px;">{{ __('Rapor Adı') }}</label>
                    <input type="text" name="report_name" value="{{ old('report_name') }}" class="form-control"
                        placeholder="{{ __('Örn: Haftalık Belge & Onay Özeti') }}" required>
                </div>

                <div class="form-group" style="margin-bottom: 14px;">
                    <label style="display: block; font-size: 0.84rem; font-weight: 600; margin-bottom: 6px;">{{ __('Modül') }}</label>
                    <select name="module" class="form-control" required>
                        @foreach ($moduleLabels as $key => $label)
                            <option value="{{ $key }}" {{ old('module') === $key ? 'selected' : '' }}>{{ __($label) }}</option>
                        @endforeach
                    </select>
                </div>

                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-bottom: 14px;">
                    <div class="form-group" style="margin: 0;">
                        <label style="display: block; font-size: 0.84rem; font-weight: 600; margin-bottom: 6px;">{{ __('Gönderim Sıklığı') }}</label>
                        <select name="frequency" class="form-control" required>
                            @foreach ($frequencyLabels as $key => $label)
                                <option value="{{ $key }}" {{ old('frequency') === $key ? 'selected' : '' }}>{{ __($label) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="form-group" style="margin: 0;">
                        <label style="display: block; font-size: 0.84rem; font-weight: 600; margin-bottom: 6px;">{{ __('Format') }}</label>
                        <select name="format" class="form-control" required>
                            <option value="excel" {{ old('format', 'excel') === 'excel' ? 'selected' : '' }}>Excel / CSV</option>
                            <option value="pdf" {{ old('format') === 'pdf' ? 'selected' : '' }}>PDF</option>
                        </select>
                    </div>
                </div>

                <div class="form-group" style="margin-bottom: 14px;">
                    <label style="display: block; font-size: 0.84rem; font-weight: 600; margin-bottom: 6px;">{{ __('Veri Aralığı') }}</label>
                    <select name="date_range" class="form-control" required>
                        @foreach ($dateRangeLabels as $key => $label)
                            <option value="{{ $key }}" {{ old('date_range') === $key ? 'selected' : '' }}>{{ __($label) }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="form-group" style="margin-bottom: 18px;">
                    <label style="display: block; font-size: 0.84rem; font-weight: 600; margin-bottom: 6px;">{{ __('Alıcı E-Posta Adresleri (Virgülle Ayırın)') }}</label>
                    <input type="text" name="recipients" value="{{ old('recipients') }}" class="form-control"
                        placeholder="kalite@koksan.com, yonetim@koksan.com" required>
                </div>

                <button type="submit" class="btn btn-primary" style="width: 100%; display: inline-flex; justify-content: center; align-items: center; gap: 6px; font-weight: 600;">
                    <i data-lucide="clock" style="width: 16px;"></i> {{ __('Raporu Zamanla') }}
                </button>
            </form>
        </div>

        {{-- SAĞ: KAYITLI ZAMANLANMIŞ RAPORLAR --}}
        <div class="card" style="background: var(--surface-color); border: 1px solid var(--border-color); border-radius: 12px; padding: 20px;">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px;">
                <h3 style="margin: 0; color: var(--primary-color); font-size: 1.05rem; display: flex; align-items: center; gap: 8px;">
                    <i data-lucide="file-bar-chart-2" style="width: 18px;"></i> {{ __('Kayıtlı Zamanlanmış Raporlar') }}
                </h3>
                <span class="badge" style="background: #eff6ff; color: #1e40af; border: 1px solid #bfdbfe; padding: 4px 10px; border-radius: 999px; font-size: 0.78rem; font-weight: 600;">
                    {{ $reports->count() }} {{ __('Kayıt') }}
                </span>
            </div>

            @if (($reports ?? collect())->isEmpty())
                <div style="padding: 36px 20px; text-align: center; color: var(--text-muted); border: 1px dashed var(--border-color); border-radius: 8px;">
                    {{ __('Henüz tanımlanmış otomatik rapor bulunmuyor. Soldaki formdan yeni bir periyodik rapor oluşturabilirsiniz.') }}
                </div>
            @else
                <div class="table-responsive">
                    <table class="table" style="width: 100%; border-collapse: collapse; font-size: 0.86rem;">
                        <thead>
                            <tr style="border-bottom: 2px solid var(--border-color); text-align: left; color: var(--text-muted);">
                                <th style="padding: 10px 8px;">{{ __('Rapor & Modül') }}</th>
                                <th style="padding: 10px 8px;">{{ __('Periyot / Format') }}</th>
                                <th style="padding: 10px 8px;">{{ __('Alıcılar') }}</th>
                                <th style="padding: 10px 8px;">{{ __('Durum & Son Gönderim') }}</th>
                                <th style="padding: 10px 8px; text-align: right;">{{ __('İşlemler') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($reports as $rep)
                                @php
                                    $lastSent = $rep->last_sent_at ?? $rep->last_run_at;
                                    $isPdf = strtolower((string) $rep->format) === 'pdf';
                                @endphp
                                <tr style="border-bottom: 1px solid #f1f5f9; opacity: {{ $rep->is_active ? '1' : '0.68' }};">
                                    <td style="padding: 12px 8px;">
                                        <div style="font-weight: 700; color: var(--text-color);">{{ $rep->report_name }}</div>
                                        <div style="font-size: 0.76rem; color: var(--text-muted); margin-top: 2px;">
                                            {{ __($moduleLabels[$rep->module] ?? $rep->module) }} · {{ __($dateRangeLabels[$rep->date_range] ?? $rep->date_range) }}
                                        </div>
                                    </td>
                                    <td style="padding: 12px 8px; white-space: nowrap;">
                                        <span class="badge" style="background: #f1f5f9; color: #334155; border: 1px solid #cbd5e1; padding: 3px 8px; border-radius: 6px; font-size: 0.74rem; font-weight: 600;">
                                            {{ __($frequencyLabels[$rep->frequency] ?? $rep->frequency) }}
                                        </span>
                                        <span class="badge" style="background: {{ $isPdf ? '#fef2f2' : '#ecfdf5' }}; color: {{ $isPdf ? '#b91c1c' : '#065f46' }}; border: 1px solid {{ $isPdf ? '#fecaca' : '#a7f3d0' }}; padding: 3px 8px; border-radius: 6px; font-size: 0.74rem; font-weight: 700; margin-left: 4px;">
                                            {{ $isPdf ? 'PDF' : 'CSV' }}
                                        </span>
                                    </td>
                                    <td style="padding: 12px 8px; font-size: 0.8rem; max-width: 210px; word-break: break-word;">
                                        {{ $rep->recipients }}
                                    </td>
                                    <td style="padding: 12px 8px; font-size: 0.8rem; white-space: nowrap;">
                                        @if ($rep->is_active)
                                            <span class="badge badge-success" style="font-size: 0.72rem;">{{ __('Aktif') }}</span>
                                        @else
                                            <span class="badge badge-secondary" style="font-size: 0.72rem;">{{ __('Duraklatıldı') }}</span>
                                        @endif
                                        <div style="font-size: 0.74rem; color: var(--text-muted); margin-top: 4px;">
                                            {{ $lastSent ? \Carbon\Carbon::parse($lastSent)->format('d.m.Y H:i') : __('Henüz Gönderilmedi') }}
                                        </div>
                                    </td>
                                    <td style="padding: 12px 8px; text-align: right; white-space: nowrap;">
                                        <div style="display: inline-flex; gap: 6px; align-items: center;">
                                            {{-- Anlık İndir --}}
                                            <a href="{{ route('reports.download', $rep->id) }}" class="btn btn-sm btn-outline-primary"
                                                title="{{ __('Raporu Şimdi İndir') }}" style="padding: 5px 8px;">
                                                <i data-lucide="download" style="width: 14px;"></i>
                                            </a>

                                            {{-- Şimdi Gönder --}}
                                            <form action="{{ route('reports.run-now', $rep->id) }}" method="POST" style="margin: 0;"
                                                onsubmit="return confirm('{{ __('Bu raporu hemen şimdi oluşturup alıcılara e-posta ile göndermek istiyor musunuz?') }}');">
                                                @csrf
                                                <button type="submit" class="btn btn-sm btn-outline-success"
                                                    title="{{ __('Şimdi E-Posta Gönder') }}" style="padding: 5px 8px;">
                                                    <i data-lucide="send" style="width: 14px;"></i>
                                                </button>
                                            </form>

                                            {{-- Duraklat / Aktifleştir --}}
                                            <form action="{{ route('reports.toggle', $rep->id) }}" method="POST" style="margin: 0;">
                                                @csrf
                                                @method('PATCH')
                                                <button type="submit" class="btn btn-sm btn-outline-warning"
                                                    title="{{ $rep->is_active ? __('Duraklat') : __('Aktifleştir') }}" style="padding: 5px 8px;">
                                                    <i data-lucide="{{ $rep->is_active ? 'pause' : 'play' }}" style="width: 14px;"></i>
                                                </button>
                                            </form>

                                            {{-- Sil --}}
                                            <form action="{{ route('reports.destroy', $rep->id) }}" method="POST" style="margin: 0;"
                                                onsubmit="return confirm('{{ __('Bu zamanlanmış raporu kalıcı olarak silmek istediğinize emin misiniz?') }}');">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="btn btn-sm btn-outline-danger"
                                                    title="{{ __('Sil') }}" style="padding: 5px 8px;">
                                                    <i data-lucide="trash-2" style="width: 14px;"></i>
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            if (window.lucide) window.lucide.createIcons();
        });
    </script>
@endpush
