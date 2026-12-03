<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>KÖKSAN DMS - Güvenli Erişim PIN Doğrulaması</title>
    <script src="https://unpkg.com/lucide@latest"></script>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            min-height: 100vh;
            font-family: Inter, "Segoe UI", sans-serif;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
            color: #111827;
            background:
                radial-gradient(circle at top left, rgba(206, 17, 38, 0.14), transparent 32%),
                radial-gradient(circle at bottom right, rgba(37, 99, 235, 0.12), transparent 30%),
                linear-gradient(135deg, #f8fafc, #e2e8f0);
        }
        .pin-card {
            width: 100%;
            max-width: 440px;
            background: rgba(255, 255, 255, 0.92);
            backdrop-filter: blur(18px);
            border: 1px solid rgba(255, 255, 255, 0.65);
            border-radius: 22px;
            padding: 36px 32px;
            box-shadow: 0 24px 55px rgba(15, 23, 42, 0.14);
            text-align: center;
        }
        .pin-icon {
            width: 64px;
            height: 64px;
            margin: 0 auto 18px;
            border-radius: 18px;
            background: linear-gradient(135deg, #ce1126, #e11d48);
            color: #fff;
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 12px 26px rgba(206, 17, 38, 0.25);
        }
        h1 {
            font-size: 1.3rem;
            font-weight: 800;
            margin-bottom: 8px;
            color: #0f172a;
        }
        .subtitle {
            font-size: 0.88rem;
            color: #475569;
            line-height: 1.5;
            margin-bottom: 22px;
        }
        .doc-pill {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            padding: 12px 14px;
            margin-bottom: 22px;
            text-align: left;
            font-size: 0.82rem;
            color: #334155;
        }
        .doc-pill strong {
            display: block;
            font-size: 0.9rem;
            color: #0f172a;
            margin-bottom: 3px;
        }
        .pin-input {
            width: 100%;
            padding: 14px 16px;
            font-size: 1.2rem;
            font-weight: 700;
            letter-spacing: 0.22em;
            text-align: center;
            border: 2px solid #cbd5e1;
            border-radius: 12px;
            outline: none;
            transition: border-color 0.2s, box-shadow 0.2s;
            margin-bottom: 14px;
        }
        .pin-input:focus {
            border-color: #ce1126;
            box-shadow: 0 0 0 4px rgba(206, 17, 38, 0.12);
        }
        .error-box {
            background: #fef2f2;
            border: 1px solid #fecaca;
            color: #b91c1c;
            border-radius: 10px;
            padding: 10px 12px;
            font-size: 0.82rem;
            font-weight: 600;
            margin-bottom: 14px;
        }
        .submit-btn {
            width: 100%;
            padding: 13px 18px;
            border: none;
            border-radius: 12px;
            background: linear-gradient(135deg, #ce1126, #e11d48);
            color: #fff;
            font-size: 0.95rem;
            font-weight: 700;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            box-shadow: 0 10px 22px rgba(206, 17, 38, 0.24);
            transition: transform 0.15s, box-shadow 0.15s;
        }
        .submit-btn:hover {
            transform: translateY(-1px);
            box-shadow: 0 14px 28px rgba(206, 17, 38, 0.32);
        }
        .footer-note {
            margin-top: 18px;
            font-size: 0.76rem;
            color: #64748b;
        }
    </style>
</head>
<body>
    <div class="pin-card">
        <div class="pin-icon">
            <i data-lucide="shield-check" style="width: 30px; height: 30px;"></i>
        </div>
        <h1>PIN Kodu Korumalı Belge</h1>
        <p class="subtitle">
            Bu doküman ek güvenlik için PIN kodu ile korunmaktadır. Devam etmek için belgeyi paylaşan yetkilinin ilettiği erişim kodunu girin.
        </p>

        <div class="doc-pill">
            <strong>{{ $document->title }}</strong>
            <span>Doküman No: {{ $document->document_number }} • Alıcı: {{ $share->email }}</span>
        </div>

        @if ($errors->any())
            <div class="error-box">
                {{ $errors->first() }}
            </div>
        @endif

        <form method="POST" action="{{ route('shared.document.verify-pin', $token) }}">
            @csrf
            <input type="password" name="pin" class="pin-input" placeholder="••••••" autocomplete="off" autofocus required>
            <button type="submit" class="submit-btn">
                <i data-lucide="unlock" style="width: 18px; height: 18px;"></i>
                Doğrula ve Belgeyi Aç
            </button>
        </form>

        <div class="footer-note">
            KÖKSAN DMS Güvenli Dış Paylaşım Tüneli • Tüm erişim denemeleri kayıt altına alınır.
        </div>
    </div>

    <script>
        if (typeof lucide !== 'undefined') lucide.createIcons();
    </script>
</body>
</html>
