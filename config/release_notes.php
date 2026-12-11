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
                'title'        => 'Koyu Tema, Kompakt Tablo ve Tam Mobil Uyum',
                'description'  => 'Üst menüdeki ay/güneş ikonuyla Koyu Tema’ya, satır ikonuyla Kompakt Tablo moduna geçebilirsiniz; tüm ekranlar telefon ve tabletle uyumlu hale getirildi.',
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
