<?php

return [
    /*
    |--------------------------------------------------------------------------
    | ISO 10013:2021 — Dokümante Edilmiş Bilgi İçin Kılavuz (Madde Referansı)
    |--------------------------------------------------------------------------
    | ISO 9001:2015 Madde 7.5 ile birebir uyumlu ve KÖKSAN DMS'in gerçek
    | klasörleme, belge türü, onay, saklama ve arşiv akışlarıyla %100 örtüşür.
    */
    'clauses' => [
        '4.2' => [
            'clause'      => 'Md. 4.2',
            'title'       => 'Dokümante Edilmiş Bilginin Yapılandırılması',
            'summary'     => 'ISO 10013:2021 sabit bir piramit dayatmaz; kurumun dokümanlarını kendi departman ve süreç yapısına uygun tutarlı bir klasör ağacı, belge türleri ve belge ilişkileriyle yapılandırmasını ister.',
            'dms_mapping' => 'Klasör / Alt Klasör ağacı, Doküman Tipleri (Genel Dokümanlar, Ticari Sözleşmeler vb.) ve Belge İlişkileri (Üst/Alt/Referans/İlgili).',
        ],
        '4.3.2' => [
            'clause'      => 'Md. 4.3.2',
            'title'       => 'Tanımlama ve Açıklama (Kimliklendirme)',
            'summary'     => 'Her doküman benzersiz doküman kodu, açık başlık, yayın/revizyon tarihi, revizyon numarası, sayfa numarası ve yükleyen bilgisi ile tekil olarak tanımlanmalıdır.',
            'dms_mapping' => 'Klasör önekli otomatik Doküman No motoru, PDF ISO Anteti ve her sayfada "Kontrolsüz Kopya" altbilgisi.',
        ],
        '4.3.3' => [
            'clause'      => 'Md. 4.3.3',
            'title'       => 'Format ve Ortam Kontrolü',
            'summary'     => 'Dokümanlar okunabilir ve standart formatlarda (PDF, DOCX, XLSX, UDF, görsel vb.) tutulmalı; elektronik kopyalar ile ıslak imzalı fiziksel evrakların nerede olduğu izlenebilmelidir.',
            'dms_mapping' => 'Güvenli dosya formatı doğrulaması, tarayıcı içi canlı önizleme ve Fiziksel Evrak Zimmet takibi.',
        ],
        '4.3.4' => [
            'clause'      => 'Md. 4.3.4',
            'title'       => 'Gözden Geçirme, Onay ve Yürürlük',
            'summary'     => 'Onay gerektiren dokümanlar yürürlüğe girmeden önce yetkili kişilerin onayından geçmeli; ayrıca yürürlükteki dokümanların güncelliği periyodik gözden geçirme tarihleriyle takip edilmelidir.',
            'dms_mapping' => 'Sıralı Onay Akışı, Aktif Sürüm İzolasyonu, Periyodik Gözden Geçirme (review_at) + Belge Takvimi ve Taslak/Onay Bekliyor PDF damgası.',
        ],
        '4.4.2' => [
            'clause'      => 'Md. 4.4.2',
            'title'       => 'Dağıtım, Erişim, Bulma ve Kullanım',
            'summary'     => 'Yetkili personel yalnızca güncel ve yürürlükteki sürüme erişebilmeli; hassas belgeler gizlilik sınıfı, rol/departman matrisi ve kontrollü dış paylaşımla korunmalıdır.',
            'dms_mapping' => '3D Yetki Matrisi, Çok Gizli Kasa (Vault), PIN + Süre Korumalı Dış Paylaşım Merkezi ve OCR Tam Metin Arama.',
        ],
        '4.4.3' => [
            'clause'      => 'Md. 4.4.3',
            'title'       => 'Saklama, Muhafaza ve Okunabilirlik',
            'summary'     => 'Dokümanlar kayıp ve yetkisiz değişikliğe karşı korunmalı; bölüm ve arşiv saklama yılları ile geçerlilik bitiş tarihleri açıkça belirlenmelidir.',
            'dms_mapping' => 'Bölüm/Arşiv saklama yılları, Check-out/Check-in kilitleme mekanizması ve otomatik saklama/bitiş hatırlatmaları.',
        ],
        '4.4.4' => [
            'clause'      => 'Md. 4.4.4',
            'title'       => 'Değişikliklerin ve Revizyonların Kontrolü',
            'summary'     => 'Dokümanda yapılan her revizyonun gerekçesi kaydedilmeli, sürüm numarası izlenmeli ve iki sürüm arasındaki metin/görsel farklar denetlenebilir olmalıdır.',
            'dms_mapping' => 'Revizyon Notu, Metin + Çok Sayfalı Görsel Sürüm Karşılaştırma (Diff Viewer) ve yeni sürüm olarak geri dönme (Rollback).',
        ],
        '4.4.5' => [
            'clause'      => 'Md. 4.4.5',
            'title'       => 'Geçersiz (Obsolete) Dokümanlar ve İmha',
            'summary'     => 'Yürürlükten kalkan dokümanların yanlışlıkla kullanılması engellenmeli; tarihsel kayıt olarak saklanıyorsa açıkça "Yürürlükten Kaldırıldı" şeklinde işaretlenmeli, kalıcı imhalar gerekçeli loglanmalıdır.',
            'dms_mapping' => 'Salt-okunur Arşiv statüsü, geçersiz belge üst uyarısı, PDF "YÜRÜRLÜKTEN KALDIRILDI" damgası, Çöp Kutusu gerekçeli imha ve değiştirilemez AuditLog.',
        ],
        '4.4.6' => [
            'clause'      => 'Md. 4.4.6',
            'title'       => 'Dış Kaynaklı Dokümanların Kontrolü',
            'summary'     => 'Mevzuat, TSE/ISO standardı, müşteri teknik şartnamesi veya tedarikçi belgesi gibi kurum dışından gelen dokümanlar "Dış Kaynaklı" olarak tanımlanıp kaynak kurum bilgisiyle takip edilmelidir.',
            'dms_mapping' => 'Yükleme ve Düzenleme ekranlarında "İç / Dış Kaynaklı" seçimi, kaynak kurum bilgisi ve ISO 10013 Ana Liste filtresi.',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Bağlamsal Ekran İpuçları (Her ekranın gerçek alanlarıyla birebir uyumlu)
    |--------------------------------------------------------------------------
    */
    'tips' => [
        'folder_hierarchy' => [
            'clause'  => 'Md. 4.2',
            'title'   => 'Klasör Yapısı ve Doküman Organizasyonu',
            'body'    => 'ISO 10013:2021 Md. 4.2, dokümanların kurumun departman ve süreç yapısına uygun tutarlı bir klasör ağacında tutulmasını ister. Seçtiğiniz klasör otomatik doküman kodunu (önek) ve miras alınan erişim yetkilerini belirler; belge içi üst/alt ilişkileri yükleme sonrası "Doküman İlişkileri" sekmesinden bağlayabilirsiniz.',
        ],
        'document_identification' => [
            'clause'  => 'Md. 4.3.2',
            'title'   => 'Benzersiz Kimliklendirme ve Başlık',
            'body'    => 'ISO 10013 Md. 4.3.2 uyarınca her doküman benzersiz kod, anlaşılır başlık ve doğru doküman tipiyle tanımlanmalıdır. Doküman numarası ve sürüm bilgisi sistem tarafından otomatik yönetildiği için başlığa tarih veya "v2 / son" gibi ifadeler yazmanıza gerek yoktur.',
        ],
        'privacy_access' => [
            'clause'  => 'Md. 4.4.2',
            'title'   => 'Erişim Kontrolü ve Gizlilik Sınıflandırması',
            'body'    => 'ISO 10013 Md. 4.4.2 dokümante edilmiş bilginin yetkisiz erişime karşı korunmasını ister. Tüm personele açık belgeler için "Herkese Açık", yalnızca ilgili birim için "Departmana Özel", kasa şifresi gerektiren hassas belgeler için "Çok Gizli" seviyesini seçin.',
        ],
        'periodic_review' => [
            'clause'  => 'Md. 4.3.4',
            'title'   => 'Periyodik Gözden Geçirme Tarihi',
            'body'    => 'ISO 10013 Md. 4.3.4 gereği yürürlükteki dokümanların güncelliği düzenli aralıklarla kontrol edilmelidir. Buraya bir gözden geçirme tarihi girdiğinizde tarih yaklaştığında sistem otomatik hatırlatma gönderir ve Belge Takvimi ile ISO 10013 Ana Listesinde takip edilir.',
        ],
        'approval_workflow' => [
            'clause'  => 'Md. 4.3.4',
            'title'   => 'Yayın Öncesi Gözden Geçirme ve Onay Akışı',
            'body'    => 'ISO 10013 Md. 4.3.4 uyarınca onay gerektiren belgeler yürürlüğe girmeden önce yetkili kontrolünden geçmelidir. Onaycı eklediğinizde belge sırayla onaycılara düşer ve onay tamamlanana kadar PDF çıktısında "ONAY BEKLİYOR" damgası taşır.',
        ],
        'review_approval' => [
            'clause'  => 'Md. 4.3.4',
            'title'   => 'Gözden Geçirme ve Onay Kontrolü',
            'body'    => 'ISO 10013 Md. 4.3.4 gereği dokümanlar yürürlüğe girmeden önce yetkili onayından geçmeli ve güncelliğini korumak için bir "Periyodik Gözden Geçirme Tarihi" ile takip edilmelidir.',
        ],
        'retention_preservation' => [
            'clause'  => 'Md. 4.4.3 / 4.4.5',
            'title'   => 'Saklama Süresi ve Otomatik Arşivleme',
            'body'    => 'ISO 10013 Md. 4.4.3 ve 4.4.5 gereği belgenin bölümde ve arşivde kaç yıl saklanacağı tanımlanmalıdır. Bölüm saklama yılı veya geçerlilik bitiş tarihi (expire_at) dolan belgeler sistem tarafından otomatik olarak salt-okunur arşive alınır ve sorumlulara bildirim gider.',
        ],
        'change_control' => [
            'clause'  => 'Md. 4.4.4',
            'title'   => 'Değişikliklerin ve Revizyonların Kontrolü',
            'body'    => 'ISO 10013 Md. 4.4.4 her revizyonda neyin ve neden değiştiğinin kayıt altına alınmasını ister. Check-in sırasında net bir revizyon açıklaması girin; önceki sürümlerle farkları "Karşılaştır" (Diff Viewer) ekranından inceleyin ve gerekirse yeni sürüm olarak geri dönün (Rollback).',
        ],
        'obsolete_disposition' => [
            'clause'  => 'Md. 4.4.5',
            'title'   => 'Geçersiz (Obsolete) Doküman Koruması',
            'body'    => 'ISO 10013 Md. 4.4.5 yürürlükten kaldırılan dokümanların yanlışlıkla operasyonlarda kullanılmasını engellemeyi zorunlu kılar. Arşivlenen veya reddedilen belgeler salt-okunur hale gelir ve PDF çıktılarında "YÜRÜRLÜKTEN KALDIRILDI" damgası taşır.',
        ],
        'external_origin' => [
            'clause'  => 'Md. 4.4.6',
            'title'   => 'Dış Kaynaklı Doküman Tanımlama',
            'body'    => 'ISO 10013 Md. 4.4.6 gereği dış kurumlardan gelen standart, mevzuat, müşteri şartnamesi veya tedarikçi belgesi gibi dokümanları "Dış Kaynaklı" olarak işaretleyip kaynak kurum adını belirtin; böylece ISO 10013 Ana Listesinde ayrı filtrelenebilir.',
        ],
        'uncontrolled_copy' => [
            'clause'  => 'Md. 4.3.2 / 4.4.2',
            'title'   => 'Kontrollü Elektronik Kopya & Kontrolsüz Çıktı',
            'body'    => 'ISO 10013 gereği yalnızca DMS içindeki güncel elektronik sürüm "Kontrollü Kopya"dır. Yazdırılan/indirilen PDF kopyalarının altbilgisine sistem otomatik olarak "Basılı kopyalar KONTROLSÜZ KOPYADIR" uyarısı ve çıktı tarihi basar.',
        ],
        'external_share' => [
            'clause'  => 'Md. 4.4.2',
            'title'   => 'Kontrollü Dış Dağıtım ve İzlenebilirlik',
            'body'    => 'ISO 10013 Md. 4.4.2 kurum dışına yapılan doküman dağıtımlarının kontrollü ve izlenebilir olmasını ister. Dış paylaşımlarda son geçerlilik tarihi, görüntüleme limiti ve PIN koruması tanımlayın; ihtiyaç bitince bağlantıyı tek tıkla iptal edin.',
        ],
        'trash_disposition' => [
            'clause'  => 'Md. 4.4.5',
            'title'   => 'Kontrollü Elden Çıkarma (İmha) ve Denetim İzi',
            'body'    => 'ISO 10013 Md. 4.4.5 uyarınca kalıcı imha yalnızca yetkili kişilerce ve yazılı imha gerekçesiyle yapılmalıdır. Fiziksel dosyalar silinse dahi ISO 27001/10013 gereği denetim izi (AuditLog) değiştirilemez biçimde saklanır.',
        ],
        'master_list' => [
            'clause'  => 'Md. 4.3.2 / 4.4.5',
            'title'   => 'ISO 10013 Doküman Ana Listesi (Master List)',
            'body'    => 'Denetimlerde yürürlükteki, gözden geçirme bekleyen, dış kaynaklı ve yürürlükten kaldırılmış tüm dokümanların güncel revizyon no, revizyon tarihi, saklama süresi ve ISO 10013 uyum durumunu tek listede sunar ve PDF/Excel olarak dışa aktarır.',
        ],
        'document_preview' => [
            'clause'  => 'Md. 4.3.3 / 4.4.2',
            'title'   => 'Kontrollü Elektronik Önizleme (Aktif Sürüm)',
            'body'    => 'ISO 10013 Md. 4.3.3 ve 4.4.2 gereği yetkili kullanıcılar daima yürürlükteki güncel sürümü okunabilir formatta (PDF, Word, Excel, UYAP, görsel) görüntüler. Onay bekleyen taslak sürümler standart okuyuculardan izole edilir.',
        ],
        'attachments_control' => [
            'clause'  => 'Md. 4.2 / 4.4.4',
            'title'   => 'Ek Belgeler ve Bağımsız Revizyon Takibi',
            'body'    => 'ISO 10013 Md. 4.2 ve 4.4.4 uyarınca ana dokümana bağlı ek formlar, sözleşme ekleri ve kanıt belgeleri ana dokümanla birlikte bütünlük içinde saklanır. Her ek dosyanın kendi revizyon geçmişi ve açıklaması ayrıca izlenir.',
        ],
        'document_relations' => [
            'clause'  => 'Md. 4.2',
            'title'   => 'Dokümanlar Arası Yapısal İlişkiler ve Etki Analizi',
            'body'    => 'ISO 10013 Md. 4.2 gereği birbiriyle bağlantılı dokümanlar (Üst Doküman, Alt Doküman, Atıf Yapılan, İlgili) ilişkilendirilmelidir. Böylece ana doküman revize edildiğinde güncellenmesi gereken bağlı dokümanlar tek ekrandan görülür.',
        ],
        'physical_custody' => [
            'clause'  => 'Md. 4.3.3 / 4.4.3',
            'title'   => 'Fiziksel Ortam ve Islak İmzalı Kopya Zimmeti',
            'body'    => 'ISO 10013 Md. 4.3.3 ve 4.4.3 yalnızca dijital değil, fiziksel ortamdaki dokümanların da korunmasını ve izlenebilir olmasını ister. Islak imzalı nüshaların konumu, zimmetli olduğu kişi ve teslim onayları bu sekmede kayıt altına alınır.',
        ],
        'audit_traceability' => [
            'clause'  => 'Md. 4.4.4 / 4.4.5',
            'title'   => 'Değiştirilemez Denetim İzi (AuditLog) ve Okuma Kayıtları',
            'body'    => 'ISO 10013 Md. 4.4.4 ve 4.4.5 kapsamında belge üzerindeki tüm görüntüleme, indirme, kilitleme, revizyon, onay, arşivleme ve yetki değişiklikleri kullanıcı, tarih/saat ve IP bilgisiyle değiştirilemez biçimde saklanır.',
        ],
    ],
];
