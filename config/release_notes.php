<?php

/**
 * KÖKSAN DMS — Git Tabanlı Sürüm Duyuruları Kataloğu (Hibrit Yapı)
 *
 * Nasıl çalışır?
 * - Normal hata düzeltmeleri / ufak değişikliklerde bu dosyaya DOKUNMAZSINIZ → kullanıcıya hiçbir pop-up çıkmaz.
 * - Kullanıcılara duyurmak istediğiniz yeni bir özellik olduğunda aşağıya benzersiz bir `id` ile yeni bir dizi ekleyin,
 *   `git push` yapıp sunucuda `git pull` çektiğiniz anda canlı sistem bunu otomatik olarak içeri alır.
 * - Canlı sunucudaki Admin Panel (/admin/release-notes) üzerinden eklenen, düzenlenen veya silinen duyurularla
 *   ASLA çakışmaz (silinen bir Git duyurusu bir daha geri gelmez; düzenlenen duyuru ezilmez).
 *
 * Alanlar:
 * - id           : Benzersiz anahtar (Örn: 'v2_6_yeni_ozellik')
 * - version      : Sürüm etiketi (Örn: 'v2.6')
 * - title        : Duyuru başlığı
 * - summary      : 1 cümlelik kısa özet (opsiyonel)
 * - published_at : Yayın tarihi ('YYYY-AA-GG')
 * - is_active    : true = yayında, false = taslak (canlıda Admin Panel'den açılabilir)
 * - show_popup   : true = ilk girişte 1 kez otomatik pencere açılır, false = sadece üst menüdeki ✨ listesine eklenir
 * - target_roles : Rol adları dizisi (Örn: ['Admin'] veya boş [] = tüm kullanıcılar). Sunucu rol ID'lerini kendi DB'sinden çözer.
 * - items        : Maddeler -> badge: 'new' | 'improved' | 'fix' | 'security', title, description, action_label, action_url
 */

return [
    [
        'id'           => 'rel_v2_6_portal_pdf_calendar',
        'version'      => 'v2.6',
        'title'        => 'Dış Belge Talep Portalı, Tek PDF Birleştirme, Özel Alan Analizi ve Outlook Takvim İhracı',
        'summary'      => 'Tüm departmanlar için dış paydaşlardan güvenli belge toplama, kurum içi PDF birleştirme, döviz/özel alan filtreleri ve mükerrer belge koruması kullanıma alındı.',
        'published_at' => '2026-12-17',
        'is_active'    => true,
        'show_popup'   => true,
        'target_roles' => [],
        'items'        => [
            [
                'badge'        => 'new',
                'title'        => 'Dış Paydaştan Güvenli Belge Talep Merkezi',
                'description'  => 'Tedarikçi, müşteri, banka, dış avukat, gümrük müşaviri veya adaylara PIN korumalı güvenli yükleme linki gönderin. İstenen evrak listesi (⬜ → ✅) ile takip edin; yüklenen dosyalar seçtiğiniz klasöre "Onay Bekleyen" olarak düşsün.',
                'action_label' => 'Belge Talep Merkezini Aç',
                'action_url'   => '/external-requests',
            ],
            [
                'badge'        => 'new',
                'title'        => 'Seçili Belgeleri Kurum İçinde Tek PDF Birleştirme',
                'description'  => 'Tüm Belgeler ve Klasörler ekranında seçtiğiniz PDF, görsel, Word, Excel ve UYAP dosyalarını dış sitelere yüklemeden kurum içinde güvenle tek PDF paketi olarak birleştirip indirebilirsiniz.',
                'action_label' => 'Belgeleri Gör',
                'action_url'   => '/documents',
            ],
            [
                'badge'        => 'new',
                'title'        => 'Özel Alan Filtreleri, Döviz Bazlı Toplam ve Zengin Excel/CSV',
                'description'  => 'Doküman tipine özel alanlarda metin, tarih ve Min–Max sayısal aralık filtrelemesi yapabilir, döviz bazlı toplam tutar özetini anlık görebilir ve özel alanları ayrı sütunlar halinde Excel/CSV olarak aktarabilirsiniz.',
                'action_label' => 'Tüm Belgelere Git',
                'action_url'   => '/documents',
            ],
            [
                'badge'        => 'new',
                'title'        => 'Outlook Takvimine Aktarım (.ics)',
                'description'  => 'Belge Takvimi ve belge detay sayfalarından sözleşme, teminat, vekalet ve gözden geçirme tarihlerini 7 gün ve 1 gün öncesi otomatik hatırlatmalı olarak tek tıkla Outlook takviminize (.ics) ekleyebilirsiniz.',
                'action_label' => 'Belge Takvimini Aç',
                'action_url'   => '/documents/calendar',
            ],
            [
                'badge'        => 'security',
                'title'        => 'Mükerrer Belge Kalkanı (SHA-256 ve Referans No Kontrolü)',
                'description'  => 'Aynı dosya içeriği veya aynı fatura, teminat mektubu, esas ya da referans numarası sistemde zaten kayıtlıysa yükleme sırasında mevcut belge bağlantısıyla anında uyarı verilir.',
                'action_label' => 'Belge Yükle',
                'action_url'   => '/documents/create',
            ],
            [
                'badge'        => 'new',
                'title'        => 'Video Yükleme ve Tarayıcı İçi Oynatıcı Desteği (MP4, WebM, MOV vb.)',
                'description'  => 'Eğitim, oryantasyon, İK duyuru ve İSG videolarınızı (MP4, WebM, MOV, M4V, AVI, MKV — 200 MB\'a kadar) doğrudan sisteme yükleyip indirmeden belge detayında, hızlı önizlemede ve harici paylaşımlarda ileri/geri sararak izleyebilirsiniz.',
                'action_label' => 'Video / Belge Yükle',
                'action_url'   => '/documents/create',
            ],
            [
                'badge'        => 'improved',
                'title'        => 'e-Fatura (.xml) ve Outlook E-Posta (.eml / .msg) Desteği',
                'description'  => 'UBL-TR e-Fatura/e-İrsaliye (.xml) ve resmi yazışma e-postaları (.eml, .msg) güvenlik taramasıyla arşivlenebilir; metin içerikleri otomatik okunarak Ctrl+K aramasına dahil edilir.',
                'action_label' => 'Belge Yükle',
                'action_url'   => '/documents/create',
            ],
        ],
    ],
    [
        'id'           => 'rel_v2_6_admin_updates',
        'version'      => 'v2.6 · Yönetici',
        'title'        => 'Orijinal Belge Koruma ve Gelişmiş Vade Bildirim Grubu Ayarları',
        'summary'      => 'Resmi/e-imzalı PDF belgeler için ISO antet kontrolü ve grup bazlı süre sonu bildirim yönetimi eklendi.',
        'published_at' => '2026-12-17',
        'is_active'    => true,
        'show_popup'   => false,
        'target_roles' => ['Super Admin', 'Admin'],
        'items'        => [
            [
                'badge'        => 'new',
                'title'        => 'Doküman Tipinde "Orijinal PDF Koruma (ISO Antetsiz)" Seçeneği',
                'description'  => 'Banka dekontu, GÇB, teminat mektubu, mahkeme kararı ve e-imzalı PDF gibi resmi dış evraklarda e-imza bütünlüğünü ve orijinal görünümü korumak için otomatik ISO antet basımı kapatılabilir.',
                'action_label' => 'Doküman Tiplerini Yönet',
                'action_url'   => '/admin/document-types',
            ],
            [
                'badge'        => 'improved',
                'title'        => 'Grup, Yönetici ve Vekil Kapsamlı Vade / Gözden Geçirme Uyarıları',
                'description'  => 'Süre sonu ve periyodik gözden geçirme hatırlatmaları artık yalnızca yükleyen kişiye değil; doküman tipine atanabilen Kullanıcı Grubuna, departman yöneticilerine, bilgilendirilenlere ve aktif vekillere de iletilir.',
                'action_label' => 'Doküman Tiplerini Aç',
                'action_url'   => '/admin/document-types',
            ],
            [
                'badge'        => 'security',
                'title'        => 'Rol Bazlı "Finansal Özet Görüntüleme" Yetkisi',
                'description'  => 'Döviz bazlı finansal özet şeridi yalnızca Doküman Tipi veya Klasör filtrelendiğinde ve Roller ve Yetkiler matrisinden "Finansal Özet Görüntüleme" izni verilen rollerde görünür.',
                'action_label' => 'Roller ve Yetkileri Aç',
                'action_url'   => '/admin/roles',
            ],
        ],
    ],
    [
        'id'           => 'rel_v2_5_initial',
        'version'      => 'v2.5',
        'title'        => 'Hızlı Arama, Yan Önizleme, Onay Şablonları ve Yeni Arayüz',
        'summary'      => 'Günlük belge, onay ve takip işlemlerinizi hızlandıran yeni araçlar kullanıma alındı.',
        'published_at' => '2026-12-11',
        'is_active'    => true,
        'show_popup'   => true,
        'target_roles' => [],
        'items'        => [
            [
                'badge'        => 'new',
                'title'        => 'Global Hızlı Arama ve Komut Paleti (Ctrl+K)',
                'description'  => 'Hangi ekranda olursanız olun Ctrl+K tuşuna basarak veya üst arama çubuğuna tıklayarak belge kodu, başlık, klasör ve sayfalara saniyeler içinde ulaşabilirsiniz.',
                'action_label' => 'Tüm Belgelere Git',
                'action_url'   => '/documents',
            ],
            [
                'badge'        => 'new',
                'title'        => 'Belge Listesinde Hızlı Yan Önizleme',
                'description'  => 'Tüm Belgeler tablosunda her satırdaki yan önizleme butonuna tıklayarak sayfadan ayrılmadan PDF/görsel ve temel belge bilgilerine göz atabilirsiniz.',
                'action_label' => 'Belgeleri İncele',
                'action_url'   => '/documents',
            ],
            [
                'badge'        => 'new',
                'title'        => 'Hazır Onay Akışı Şablonları',
                'description'  => 'Belge yüklerken veya onay süreci başlatırken önceden tanımlı sıralı/paralel onay rotalarını tek tıkla doldurabilirsiniz.',
                'action_label' => 'Belge Yükle',
                'action_url'   => '/documents/create',
            ],
            [
                'badge'        => 'improved',
                'title'        => 'ISO Kontrollü Kopya Çıktısı ve Sayfa Numaralandırma',
                'description'  => 'PDF ve Word belgeleri için A4 uyumlu kurumsal üst bilgi, otomatik sayfa numarası (Sayfa X / Y) ve revizyon format değişikliği uyarıları eklendi.',
                'action_label' => 'Belgeleri Gör',
                'action_url'   => '/documents',
            ],
            [
                'badge'        => 'improved',
                'title'        => 'Gelişmiş Vekalet Yönetimi ve Üst Hatırlatma Şeridi',
                'description'  => 'Bugün / 3 Gün / 1 Hafta kısayolları ile saniyeler içinde vekalet tanımlayın; adınıza aktif vekalet varken ekran üstündeki bilgi şeridinden kolayca takip edin.',
                'action_label' => 'Vekaletlerim',
                'action_url'   => '/profile/delegations',
            ],
            [
                'badge'        => 'improved',
                'title'        => 'Koyu Tema ve Tam Mobil Uyum',
                'description'  => 'Üst menüdeki ay/güneş ikonuyla Koyu Tema’ya geçebilirsiniz; tüm ekranlar telefon ve tabletle uyumlu hale getirildi.',
                'action_label' => '',
                'action_url'   => '',
            ],
        ],
    ],
    [
        'id'           => 'rel_v2_5_admin_updates',
        'version'      => 'v2.5 · Yönetici',
        'title'        => 'Yönetici Paneli, Analitik ve Sürüm Duyuruları Güncellemesi',
        'summary'      => 'Yalnızca sistem yöneticilerine özel yeni yönetim araçları ve denetim iyileştirmeleri eklendi.',
        'published_at' => '2026-12-11',
        'is_active'    => true,
        'show_popup'   => false,
        'target_roles' => ['Super Admin', 'Admin'],
        'items'        => [
            [
                'badge'        => 'new',
                'title'        => 'Sürüm Duyuruları Yönetimi ("Neler Yeni?")',
                'description'  => 'Kullanıcılara rol bazlı hedefleyerek yenilik duyuruları yayınlayabilir, taslağa alabilir veya Git üzerinden otomatik aktarabilirsiniz.',
                'action_label' => 'Sürüm Duyurularını Aç',
                'action_url'   => '/admin/release-notes',
            ],
            [
                'badge'        => 'new',
                'title'        => 'Onay Akışı Şablonları ve Menü Yetki Kontrolü',
                'description'  => 'Departman ve belge türü bazlı hazır onay rotaları tanımlayın; Roller ve Yetkiler matrisinden hangi rollerin bu ekrana erişebileceğini yönetin.',
                'action_label' => 'Onay Şablonlarını Yönet',
                'action_url'   => '/admin/approval-templates',
            ],
            [
                'badge'        => 'improved',
                'title'        => 'Sistem Analitiği, Kanıt/Log Merkezi ve Yetki Röntgeni',
                'description'  => 'Analitik ekranına yeni kırılımlar, CSV/PDF dışa aktarım ve yönetici görünümü eklendi; Log Merkezi değişiklik farkı (eski/yeni) ve deterministik bütünlük kanıtıyla güçlendirildi.',
                'action_label' => 'Sistem Analitiğini Aç',
                'action_url'   => '/analytics',
            ],
        ],
    ],
];
