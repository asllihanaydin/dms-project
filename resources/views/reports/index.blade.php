@extends('layouts.app')

@section('content')
    <div class="page-header flex-between" style="margin-bottom: 24px;">
        <div>
            <h1 class="page-title">{{ __('Otomatik Rapor Motoru') }}</h1>
            <p class="text-muted">{{ __('Periyodik olarak üretilip e-posta ile gönderilecek kurumsal raporları yönetin.') }}</p>
        </div>
    </div>

    <div style="display: grid; grid-template-columns: 1fr 2fr; gap: 24px; align-items: start;">
        <div class="card" style="background: var(--surface-color); border: 1px solid var(--border-color); border-radius: 10px; padding: 20px;">
            <h3 style="margin-top: 0; margin-bottom: 16px; color: var(--primary-color); font-size: 1.1rem;">
                {{ __('Yeni Zamanlanmış Rapor Oluştur') }}
            </h3>
            <form action="{{ route('reports.store') }}" method="POST">
                @csrf
                <div class="form-group" style="margin-bottom: 14px;">
                    <label style="display: block; font-size: 0.85rem; font-weight: 600; margin-bottom: 6px;">{{ __('Rapor Adı') }}</label>
                    <input type="text" name="report_name" class="form-control" placeholder="Örn: Haftalık Belge & Onay Özeti" required>
                </div>

                <div class="form-group" style="margin-bottom: 14px;">
                    <label style="display: block; font-size: 0.85rem; font-weight: 600; margin-bottom: 6px;">{{ __('Modül') }}</label>
                    <select name="module" class="form-control" required>
                        <option value="documents">{{ __('Belgeler ve Revizyonlar') }}</option>
                        <option value="workflows">{{ __('Onay Akışları') }}</option>
                        <option value="audit_logs">{{ __('Denetim İzi (Audit Log)') }}</option>
                        <option value="users">{{ __('Kullanıcılar') }}</option>
                    </select>
                </div>

                <div class="form-group" style="margin-bottom: 14px;">
                    <label style="display: block; font-size: 0.85rem; font-weight: 600; margin-bottom: 6px;">{{ __('Gönderim Sıklığı') }}</label>
                    <select name="frequency" class="form-control" required>
                        <option value="daily">{{ __('Günlük') }}</option>
                        <option value="weekly">{{ __('Haftalık') }}</option>
                        <option value="monthly">{{ __('Aylık') }}</option>
                    </select>
                </div>

                <div class="form-group" style="margin-bottom: 14px;">
                    <label style="display: block; font-size: 0.85rem; font-weight: 600; margin-bottom: 6px;">{{ __('Veri Aralığı') }}</label>
                    <select name="date_range" class="form-control" required>
                        <option value="last_24_hours">{{ __('Son 24 Saat') }}</option>
                        <option value="last_7_days">{{ __('Son 7 Gün') }}</option>
                        <option value="last_30_days">{{ __('Son 30 Gün') }}</option>
                        <option value="all_time">{{ __('Tüm Zamanlar') }}</option>
                    </select>
                </div>

                <div class="form-group" style="margin-bottom: 14px;">
                    <label style="display: block; font-size: 0.85rem; font-weight: 600; margin-bottom: 6px;">{{ __('Format') }}</label>
                    <select name="format" class="form-control" required>
                        <option value="excel">Excel / CSV</option>
                        <option value="pdf">PDF</option>
                    </select>
                </div>

                <div class="form-group" style="margin-bottom: 18px;">
                    <label style="display: block; font-size: 0.85rem; font-weight: 600; margin-bottom: 6px;">{{ __('Alıcı E-Posta Adresleri (Virgülle Ayırın)') }}</label>
                    <input type="text" name="recipients" class="form-control" placeholder="kalite@koksan.com, yonetim@koksan.com" required>
                </div>

                <button type="submit" class="btn btn-primary" style="width: 100%;">
                    {{ __('Raporu Zamanla') }}
                </button>
            </form>
        </div>

        <div class="card" style="background: var(--surface-color); border: 1px solid var(--border-color); border-radius: 10px; padding: 20px;">
            <h3 style="margin-top: 0; margin-bottom: 16px; color: var(--primary-color); font-size: 1.1rem;">
                {{ __('Kayıtlı Zamanlanmış Raporlar') }}
            </h3>
            @if (($reports ?? collect())->isEmpty())
                <p class="text-muted">{{ __('Henüz tanımlanmış otomatik rapor bulunmuyor.') }}</p>
            @else
                <table class="table" style="width: 100%; border-collapse: collapse;">
                    <thead>
                        <tr style="border-bottom: 2px solid var(--border-color); text-align: left;">
                            <th style="padding: 10px;">{{ __('Rapor Adı') }}</th>
                            <th style="padding: 10px;">{{ __('Modül') }}</th>
                            <th style="padding: 10px;">{{ __('Periyot') }}</th>
                            <th style="padding: 10px;">{{ __('Alıcılar') }}</th>
                            <th style="padding: 10px;">{{ __('Son Çalışma') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($reports as $rep)
                            <tr style="border-bottom: 1px solid var(--border-color);">
                                <td style="padding: 10px; font-weight: 600;">{{ $rep->report_name }}</td>
                                <td style="padding: 10px;"><code>{{ $rep->module }}</code></td>
                                <td style="padding: 10px;">{{ $rep->frequency }}</td>
                                <td style="padding: 10px; font-size: 0.85rem;">{{ $rep->recipients }}</td>
                                <td style="padding: 10px; font-size: 0.85rem;">{{ $rep->last_run_at ?? __('Henüz Çalışmadı') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>
    </div>
@endsection
