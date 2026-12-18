# KÖKSAN DMS — Siber Güvenlik Mimarisi ve Sızma Testi (Pentest) Hazırlık Rehberi

Bu doküman, **KÖKSAN Doküman Yönetim Sistemi (DMS)** bünyesinde uygulanan uygulama güvenliği kontrollerini, kod karşılıklarını ve siber güvenlik denetimi / sızma testi (pentest) süreçlerinde verilecek teknik yanıtları özetler.

---

## 1. Dosya ve Video Yükleme Güvenliği (8 Katmanlı Savunma)

Sistemdeki tüm dosya giriş noktaları (tekli/toplu belge yükleme, revizyon/check-in, ek belgeler, dış paydaş yükleme portalı, BPM görev ekleri ve görev kapanış evrakı) tek bir merkezi doğrulama motorundan geçer: **`app/Services/UploadFileSecurityService.php`**.

| # | Güvenlik Katmanı | Uygulama Detayı | İlgili Kod |
|---|---|---|---|
| 1 | **Web Kökü Dışında İzole Depolama (RCE Engeli)** | Yüklenen hiçbir dosya `public/` klasörüne yazılmaz. Tüm dosyalar web sunucusunun doğrudan erişemediği `storage/app/private/secure_documents/YYYY/MM/` dizininde tutulur. | `config/filesystems.php`, `app/Services/DocumentService.php` |
| 2 | **Rastgele UUID İsimlendirme (Path Traversal Engeli)** | Kullanıcının gönderdiği orijinal dosya adı yalnızca veritabanında meta veri olarak saklanır; diskte `Str::uuid() . '.' . $storedExt` biçiminde rastgele adla kaydedilir. | `app/Services/DocumentService.php`, `app/Services/DocumentAttachmentService.php` |
| 3 | **Uzantı Allow-List + Çift Uzantı Engeli** | Yalnızca `config/dms.php` içindeki izinli uzantılar kabul edilir. Kontrol/null-byte karakterleri ile `egitim.php.mp4`, `dosya.exe.pdf`, `script.js.mp4`, `test.svg.mp4` gibi tehlikeli ara uzantılı dosyalar reddedilir. | `config/dms.php`, `app/Services/UploadFileSecurityService.php` |
| 4 | **Gerçek MIME ve Yasaklı Tür Kalkanı** | PHP `fileinfo` ile gerçek MIME tipi okunur; `php`, `exe`, `dll`, `msi`, `bat`, `elf`, `sh`, `js`, `svg`, `jar`, `swf` gibi çalıştırılabilir/betik MIME tipleri uzantı değiştirilse dahi engellenir. | `UploadFileSecurityService::BLOCKED_MIMES` |
| 5 | **Magic-Byte ve İkili Konteyner Doğrulaması** | PDF (`%PDF-`), Office/ZIP (`PK\x03\x04`), UYAP (`.udf`), XML (XXE `<!ENTITY` koruması) ve videolarda (MP4/MOV ISOBMFF atom boyutu + `ftyp` major brand, WebM/MKV EBML + DocType, AVI RIFF + boyut) gerçek ikili başlık yapısı doğrulanır. | `UploadFileSecurityService::validateUploadedFile()`, `validateVideoBinaryIntegrity()` |
| 6 | **Polyglot & Betik Taraması (Video/Metin)** | Metin tabanlı dosyalarda (`html`, `xml`, `txt`, `csv`, `rtf`, `eml`) PHP/XXE taraması; video dosyalarının ilk **16 KB** ve son **4 KB** bölümlerinde `<?php`, `<script`, `<html`, `<!doctype html`, `<svg`, `<iframe`, `#EXTM3U` polyglot taraması uygulanır. | `app/Services/UploadFileSecurityService.php` |
| 7 | **Sunucu Tarafı Video Decoder / FFmpeg Yok** | Videolar sunucuda FFmpeg veya native C çözücüden geçirilmez; bu sayede FFmpeg tabanlı SSRF (HLS/M3U8) ve bellek taşması (RCE/DoS) zafiyet yüzeyi tamamen ortadan kaldırılmıştır. | `DocumentController::download()`, `ProcessDocumentOcr`, `ProcessDocumentForRAGJob` |
| 8 | **Güvenli Sunum Başlıkları & DoS Sınırları** | `html`, `xml`, `eml`, `msg` dosyaları tarayıcıda çalıştırılmaz (`Content-Disposition: attachment` + `nosniff`). Inline video akışlarında `Content-Security-Policy: default-src 'none'; media-src 'self'; script-src 'none'; object-src 'none'`, `X-Content-Type-Options: nosniff` ve `Cross-Origin-Resource-Policy: same-origin` basılır. Dış paydaş portalı için ayrı video limiti (`DMS_MAX_GUEST_VIDEO_MB`, varsayılan 50 MB, `0` = kapalı) bulunur. | `DocumentController.php`, `SharedDocumentController.php`, `SharedFolderController.php`, `GuestDocumentRequestController.php` |

---

## 2. SQL Enjeksiyon (SQLi) Koruması

- Sistemin tamamı **Laravel Eloquent ORM** ve **PDO Prepared Statements** kullanır.
- Tam metin arama (`MATCH(ocr_text) AGAINST(? IN BOOLEAN MODE)`), JSON özel alan filtreleri (`JSON_EXTRACT`) ve mükerrer belge kontrollerinde tüm kullanıcı girdileri **`?` parametre bağlama** ile sorguya verilir; string birleştirme yapılmaz (`app/Models/Document.php`, `app/Services/DocumentService.php`, `app/Services/FinancialMetadataService.php`).
- Dinamik raporlama/analitik sorgularındaki sütun ve gruplama adları kullanıcıdan doğrudan alınmaz; yalnızca sunucu tarafında sabit tanımlı **allow-list** sözlüklerinden eşleştirilir (`app/Services/UniversalAnalyticsService.php`).

---

## 3. Yetkilendirme, IDOR Koruması ve Zero-Trust Kasa

- **RBAC (Rol & Yetki Yönetimi):** `spatie/laravel-permission` tabanlı rol/izin matrisi kullanılır; kritik yetkiler (`document.view_strictly_confidential`, `document.view_all`, `document.manage_all`, `document.view_financial_summary` vb.) `config/dms.php` altında çekirdek yetki olarak yönetilir.
- **IDOR (Yetkisiz Kayıt Erişimi) Koruması:**
  - Tüm belge, klasör, görev ve fiziksel arşiv uç noktaları `Gate::authorize(...)` ile Laravel Policy sınıflarından geçer (`app/Policies/DocumentPolicy.php`, `FolderPolicy.php`, `TaskPolicy.php`, `DocumentPhysicalMovementPolicy.php`).
  - Liste ve arama sorguları `Document::authorizedForUser($user)` kapsamıyla veritabanı seviyesinde filtrelenir; yetkisiz belgeler listelere, aramaya (Ctrl+K) ve dışa aktarımlara hiç girmez.
- **Zero-Trust Kasa (Sudo Doğrulaması):** Çok gizli / kasa korumalı (`requires_vault`) belgelerde oturum açık olsa dahi `EnsureSensitiveAccess` middleware'i ikincil Kasa şifresi doğrulanmadan erişime, indirmeye ve toplu ZIP'e izin vermez (`app/Http/Middleware/EnsureSensitiveAccess.php`, `app/Services/VaultService.php`).

---

## 4. XSS, CSRF, Clickjacking ve HTTP Güvenlik Başlıkları

- **Global Güvenlik Başlıkları (`app/Http/Middleware/SecurityHeaders.php`):** Her HTTP yanıtına otomatik olarak şu başlıklar eklenir:
  - `X-Frame-Options: SAMEORIGIN` (Clickjacking koruması)
  - `X-Content-Type-Options: nosniff` (MIME sniffing koruması)
  - `Referrer-Policy: strict-origin-when-cross-origin` (Token/link sızıntı engeli)
  - `Permissions-Policy: camera=(), microphone=(), geolocation=()`
  - `Strict-Transport-Security: max-age=31536000; includeSubDomains` (Canlı HTTPS ortamında HSTS)
- **XSS Koruması:** Blade şablon motoru varsayılan olarak tüm çıktıları `htmlspecialchars` (`{{ ... }}`) ile kaçırır; istemci tarafı dinamik JS bileşenlerinde `escapeHtml()` uygulanır; tehlikeli dosya türleri (`html`, `xml`, `eml`, `msg`) inline açılmaz.
- **CSRF Koruması ve SSO İstisnası Notu (`bootstrap/app.php`):**
  - Sistemdeki tüm form gönderimleri Laravel CSRF token koruması altındadır.
  - `validateCsrfTokens(except: ['/', '/login', 'sso/login'])` istisnası **yalnızca kurumsal KYS portalından gelen çapraz-alan (cross-site) POST SSO devir yönlendirmesi** içindir (`routes/web.php`). Canlı ortamda (`APP_ENV=production`) `/login` rotası kullanıcı adı/şifre doğrulaması yapmaz; yalnızca KYS SSO'ya yönlendirir. Lokal geliştirme ortamındaki giriş formu (`resources/views/auth/login.blade.php`) `@csrf` içerir.
- **Çerez Güvenliği (`config/session.php`):** `HttpOnly=true`, `SameSite=lax`, canlı HTTPS ortamında `SESSION_SECURE_COOKIE=true`.

---

## 5. Brute-Force (Rate Limiting), Dış Paylaşım ve DLP / Denetim İzi

### Hız Sınırlaması (Rate Limiting — `routes/web.php`)

| Uç Nokta | Limit | Amaç |
|---|---|---|
| `POST /login` (lokal) | `10 istek / dk` | Parola deneme (brute-force) engeli |
| `POST /documents/{document}/vault` | `5 istek / dk` | Kasa şifresi brute-force engeli |
| `POST /shared-document/{token}/verify-pin` | `10 istek / dk` | Harici belge PIN deneme engeli |
| `POST /shared-folder/{token}/verify-pin` | `10 istek / dk` | Harici klasör PIN deneme engeli |
| `POST /upload-request/{token}/verify-pin` | `10 istek / dk` | Dış belge talep PIN deneme engeli |
| `POST /upload-request/{token}/upload` | `20 istek / dk` | Misafir yükleme flood/DoS engeli |
| `GET /verify-document/{doc}/{ver}/{sig}` | `30 istek / dk` | QR doğrulama tarama engeli |

### DLP ve Denetim İzi (Audit Trail)
- **Dinamik Filigran:** `strictly_confidential` PDF ve görsellerde indirme/görüntüleme anında kullanıcı adı, IP ve tarih/saat içeren sunucu taraflı filigran basılır (`app/Services/SecurityWatermarkService.php`). Çok gizli videolarda oynatıcı üzerinde filigran katmanı ve indirme kısıtlaması uygulanır.
- **Bütünlük (Integrity) ve Mükerrer Kalkanı:** Her yüklenen belge sürümünün **SHA-256** özeti (`document_versions.file_hash`) akışla hesaplanır ve saklanır.
- **Basılı Kopya Doğrulama:** ISO 10013 QR kodları **HMAC** imzalıdır; URL parametreleri değiştirilemez.
- **Denetim Kayıtları (`audit_logs`):** Tüm görüntüleme, indirme, sürüm güncelleme, yetki değişikliği, dış paylaşım ve harici yükleme işlemleri kullanıcı/misafir bilgisi, IP adresi ve User-Agent ile kayıt altına alınır.

---

## 6. Sık Sorulan Pentest Sorularına Kısa Cevaplar

| Denetçi Sorusu | Net Cevap |
|---|---|
| *"Web shell (`.php`) yüklenip çalıştırılabilir mi?"* | Hayır. 3 bağımsız kalkan var: (1) Uzantı allow-list + çift uzantı engeli + magic-byte/MIME doğrulaması, (2) dosyaların `public/` dışındaki `storage/app/private` dizinine UUID adıyla yazılması, (3) tüm erişimlerin Laravel yetki akışından geçmesi. |
| *"Video içine XSS/HTML/PHP gömülüp tarayıcıda çalıştırılabilir mi?"* | Hayır. Videoların konteyner ikili başlığı doğrulanır, baş/son bölgeleri polyglot betiklere karşı taranır ve video akışı `X-Content-Type-Options: nosniff` + `Content-Security-Policy: script-src 'none'` başlıklarıyla döner. |
| *"Dış paydaş yükleme linkinden zararlı belge doğrudan yayınlanır mı?"* | Hayır. Yüklenen dosya tüm güvenlik kontrollerinden geçtikten sonra dahi yayınlanmaz; talep sahibinin **Onay Merkezine** `pending_approval` statüsüyle düşer. |
| *"ID değiştirerek başka departmanın belgesine erişilebilir mi?"* | Hayır. Her rota Policy + `authorizedForUser` kapsam kontrolü yapar; çok gizli belgelerde ayrıca Kasa (`EnsureSensitiveAccess`) kilidi devrededir. |
| *"SQL Injection riski olan ham sorgu var mı?"* | Hayır. Tüm özel sorgular `?` prepared statement parametre bağlaması veya sunucu tarafı sabit allow-list sütun adları kullanır. |

---

## 7. Canlı Sunucu ve Pentest Öncesi Kontrol Listesi

Sızma testi öncesinde canlı ortamda aşağıdaki altyapı ayarlarının doğrulandığından emin olunmalıdır:

- [ ] **`.env` Canlı Güvenlik Ayarları:**
  - `APP_ENV=production`
  - `APP_DEBUG=false`
  - `SESSION_SECURE_COOKIE=true` (HTTPS aktifken)
  - `SESSION_HTTP_ONLY=true`
  - `SESSION_SAME_SITE=lax`
- [ ] **Video Yükleme Sunucu Limitleri (200 MB Video İçin):**
  - `php.ini`: `upload_max_filesize = 256M`, `post_max_size = 260M`, `max_execution_time = 300`
  - Nginx: `client_max_body_size 260M;` (Apache'de `LimitRequestBody` ≥ 260 MB)
  - Dış misafir yükleme portalında video kapalı isteniyorsa `.env` içine `DMS_MAX_GUEST_VIDEO_MB=0` eklenmesi
- [ ] **Bağımlılık Güvenliği (`composer audit`):**
  - Periyodik bakım penceresinde test ortamında `composer update` çalıştırılıp `composer audit` çıktısındaki 3. parti kütüphane (ör. `dompdf`, `tcpdf` vb.) güvenlik yamalarının güncellenmesi ve regresyon testi sonrası canlıya alınması
- [ ] **Sunucu / İşletim Sistemi Katmanı:**
  - PHP sürümünün güncel güvenlik yamalarına sahip olması
  - Mümkünse sunucu üzerinde `storage/app/private/secure_documents` dizini için EDR veya `ClamAV` anlık dosya taramasının aktif edilmesi
