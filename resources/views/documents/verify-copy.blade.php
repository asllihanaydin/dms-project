<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>KÖKSAN DMS — Sürüm Doğrulama ({{ $document->document_number }})</title>
    <style>
        * { box-sizing: border-box; }
        body {
            margin: 0;
            padding: 20px 14px;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
            background: #f1f5f9;
            color: #0f172a;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .card {
            width: 100%;
            max-width: 520px;
            background: #ffffff;
            border-radius: 16px;
            box-shadow: 0 20px 50px rgba(15, 23, 42, 0.14);
            overflow: hidden;
            border: 1px solid #e2e8f0;
        }
        .top {
            padding: 18px 22px;
            border-bottom: 1px solid #e2e8f0;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            background: #fff;
        }
        .verdict {
            padding: 22px;
            text-align: center;
        }
        .verdict-valid { background: #dcfce7; color: #14532d; border-bottom: 2px solid #16a34a; }
        .verdict-danger { background: #fee2e2; color: #7f1d1d; border-bottom: 2px solid #dc2626; }
        .verdict-warn { background: #fef3c7; color: #78350f; border-bottom: 2px solid #d97706; }
        .verdict-icon { font-size: 2.6rem; line-height: 1; margin-bottom: 8px; }
        .verdict-title { font-size: 1.15rem; font-weight: 800; margin: 0 0 6px 0; }
        .verdict-msg { font-size: 0.88rem; margin: 0; line-height: 1.5; }
        .body { padding: 20px 22px; }
        .row {
            display: flex;
            justify-content: space-between;
            gap: 12px;
            padding: 9px 0;
            border-bottom: 1px solid #f1f5f9;
            font-size: 0.88rem;
        }
        .row:last-child { border-bottom: none; }
        .lbl { color: #64748b; font-weight: 600; flex-shrink: 0; }
        .val { color: #0f172a; font-weight: 700; text-align: right; word-break: break-word; }
        .footer {
            padding: 14px 22px;
            background: #f8fafc;
            border-top: 1px solid #e2e8f0;
            text-align: center;
        }
        .btn {
            display: inline-block;
            background: #1e3a8a;
            color: #fff;
            text-decoration: none;
            font-weight: 700;
            font-size: 0.86rem;
            padding: 10px 20px;
            border-radius: 9px;
        }
        .stamp {
            margin-top: 10px;
            font-size: 0.72rem;
            color: #64748b;
        }
    </style>
</head>
<body>
    @php
        $verdictClass = $verdict === 'valid' ? 'verdict-valid' : ($verdict === 'draft' ? 'verdict-warn' : 'verdict-danger');
        $verdictIcon = $verdict === 'valid' ? '✅' : ($verdict === 'draft' ? '⚠️' : '⛔');
    @endphp
    <div class="card">
        <div class="top">
            @if (file_exists(public_path('assets/images/koksan-logo.jpg')))
                <img src="{{ asset('assets/images/koksan-logo.jpg') }}" alt="KÖKSAN" style="height: 36px; object-fit: contain;">
            @else
                <strong style="color: #1e3a8a; font-size: 1.15rem;">KÖKSAN DMS</strong>
            @endif
            <span style="font-size: 0.72rem; font-weight: 800; color: #1d4ed8; background: #eff6ff; border: 1px solid #bfdbfe; padding: 3px 10px; border-radius: 999px;">
                ISO 10013 Sürüm Doğrulama
            </span>
        </div>

        <div class="verdict {{ $verdictClass }}">
            <div class="verdict-icon">{{ $verdictIcon }}</div>
            <h1 class="verdict-title">{{ $verdictTitle }}</h1>
            <p class="verdict-msg">{{ $verdictMessage }}</p>
        </div>

        <div class="body">
            <div class="row">
                <span class="lbl">Doküman Kodu</span>
                <span class="val" style="color: #1e3a8a;">{{ $document->document_number }}</span>
            </div>
            <div class="row">
                <span class="lbl">Doküman Adı</span>
                <span class="val">{{ $hideSensitiveTitle ? 'Çok Gizli Doküman (Başlık Korumalı)' : $document->title }}</span>
            </div>
            <div class="row">
                <span class="lbl">Okutulan Kopya Sürümü</span>
                <span class="val">v{{ $version->version_number }} ({{ $version->created_at?->format('d.m.Y') ?? '-' }})</span>
            </div>
            <div class="row">
                <span class="lbl">Sistemdeki Güncel Sürüm</span>
                <span class="val" style="color: {{ $verdict === 'valid' ? '#166534' : '#dc2626' }};">
                    v{{ $currentVer?->version_number ?? '-' }} ({{ $currentVer?->created_at?->format('d.m.Y') ?? '-' }})
                </span>
            </div>
            <div class="row">
                <span class="lbl">Yürürlük Durumu</span>
                <span class="val">{{ $document->status_text }}</span>
            </div>
            @if ($document->relatedDepartment)
                <div class="row">
                    <span class="lbl">Sorumlu Departman</span>
                    <span class="val">{{ $document->relatedDepartment->name }}</span>
                </div>
            @endif
        </div>

        <div class="footer">
            <a href="{{ route('documents.show', $document->id) }}" class="btn">
                KÖKSAN DMS'te Güncel Belgeyi Aç
            </a>
            <div class="stamp">
                Doğrulama Zamanı: {{ now()->format('d.m.Y H:i:s') }} · KÖKSAN Kurumsal Doküman Yönetimi
            </div>
        </div>
    </div>
</body>
</html>
