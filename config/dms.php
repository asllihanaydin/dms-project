<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Sistem ve Güvenlik Yetkileri (Permissions)
    |--------------------------------------------------------------------------
    | Arayüzden dinamik olarak eklenemeyen, sistemin çekirdeğine (koda) 
    | gömülü olan özel yetkilerdir.
    */
    'core_permissions' => [
        'document.view_all',          // Tüm belgeleri (gizlilik hariç) görme
        'document.manage_all',        // Tüm belgeleri yönetme
        'document.delete',            // Belge silme (Çöp kutusuna taşıma)
        'document.manage_versions',   // YENİ: Versiyon Yönetimi (Edit/Delete)
        'document.force_unlock',      // Kilitli belgeleri zorla açma
        'notify.global',              // Tüm departmanlara bildirim gönderebilme
        'document.manage_attachments', // Ek belgeleri ve versiyonlarını yönetme
        'document.restore',           // Çöp kutusundan belge/klasör geri yükleme
        'document.force_delete',      // Çöp kutusundan kalıcı imha etme
        'document.view_financial_summary', // Filtrelenen belgelerde döviz bazlı finansal özet görme

        // --- BPM (SÜREÇ/GÖREV) YETKİLERİ ---
        'task' => [
            'label' => 'Süreç Yönetimi (BPM)',
            'permissions' => [
                'task.view_all' => 'Tüm Şirket Süreçlerini Görüntüleme (Global Departman Kalkanı Bypass Yetkisi)',
                'task.create'   => 'Yeni Süreç Başlatma Yetkisi',
                'task.edit'     => 'Proje Bilgilerini Düzenleme Yetkisi',
                'task.delete'   => 'Süreç Silme / Kalıcı Arşivleme Yetkisi',
                'task.restrict_department' => 'Süreçleri SADECE kendi departmanıyla sınırlandırma',
            ]
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Kritik Sistem Rolleri (Protected Roles)
    |--------------------------------------------------------------------------
    | Sistemden asla silinmemesi ve adı değiştirilmemesi gereken kök roller.
    */
    'security' => [
        'protected_roles' => [
            'Super Admin',
            'Admin',
        ],

        'core_privacy_levels' => [
            'public',
            'confidential',
            'strictly_confidential'
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Dosya Yükleme Limitleri ve Ayarları (Uploads)
    |--------------------------------------------------------------------------
    | Çoklu belge yükleme (Batch Upload) ve tekil yüklemeler için sistem sınırları.
    | Değerler Megabayt (MB) cinsindendir.
    */
    'uploads' => [
        'max_single_file_size' => (int) env('DMS_MAX_FILE_MB', 20),   // Standart tekil belge boyutu (MB)
        'max_video_file_size'  => (int) env('DMS_MAX_VIDEO_MB', 200), // Video dosyası maksimum boyutu (MB)
        'max_guest_video_file_size' => (int) env('DMS_MAX_GUEST_VIDEO_MB', 50), // Dış paydaş (misafir) portalı video sınırı (MB; 0 = dış portalda video kapalı)
        'max_batch_total_size' => 40, // Çoklu yüklemede toplam paket boyutu (MB)
        'allowed_extensions' => [
            'pdf',
            'doc',
            'docx',
            'docm',
            'dot',
            'dotx',
            'rtf',
            'odt',
            'txt',
            'xls',
            'xlsx',
            'xlsm',
            'ods',
            'csv',
            'ppt',
            'pptx',
            'odp',
            'png',
            'jpg',
            'jpeg',
            'webp',
            'tif',
            'tiff',
            'mp4',
            'webm',
            'mov',
            'm4v',
            'avi',
            'mkv',
            'zip',
            'rar',
            '7z',
            'udf',
            'html',
            'xml',
            'eml',
            'msg',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Diskte Dosya Şifreleme (Encryption at Rest — AES-256-GCM)
    |--------------------------------------------------------------------------
    | Tüm dokümanlar, ek belgeler ve görev ekleri diske yazılırken parçalı
    | (chunked) AES-256-GCM ile şifrelenir. Mevcut şifresiz (legacy) dosyalar
    | magic header tespiti ile kesintisiz okunmaya devam eder.
    */
    'encryption' => [
        // true: yeni yüklenen tüm belgeler diskte şifreli saklanır
        'enabled' => filter_var(env('DMS_FILE_ENCRYPTION_ENABLED', true), FILTER_VALIDATE_BOOLEAN),

        // Aktif anahtar sürüm kimliği (1..65535 — anahtar rotasyonunda artırılır)
        'key_id' => max(1, min(65535, (int) env('DMS_FILE_ENCRYPTION_KEY_ID', 1))),

        // 256-bit (32 bayt) anahtar (örn: "base64:..." — "php artisan dms:generate-encryption-key")
        'key' => env('DMS_FILE_ENCRYPTION_KEY'),

        // Anahtar rotasyonu için eski anahtarlar: JSON {"1":"base64:..."} veya "1:base64:...,2:base64:..."
        'previous_keys' => env('DMS_FILE_ENCRYPTION_PREVIOUS_KEYS', ''),

        // Parçalı şifreleme blok boyutu (varsayılan 1 MiB — büyük videolarda HTTP 206 Range + düşük RAM)
        'chunk_size' => (int) env('DMS_FILE_ENCRYPTION_CHUNK_SIZE', 1024 * 1024),

        // Şifresi çözülen geçici dosyalar için dizin (boş bırakılırsa Linux'ta otomatik /dev/shm/koksan_dms_tmp)
        'temp_dir' => env('DMS_FILE_ENCRYPTION_TEMP_DIR'),

        // Kullanılan Laravel filesystem diski
        'disk' => env('DMS_STORAGE_DISK', 'local'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Audit Log (İz Sürme) Ayarları
    |--------------------------------------------------------------------------
    | Logların veritabanında ne kadar süre tutulacağını belirler.
    */
    'audit' => [
        'retention_days' => 365, // Loglar kaç gün saklanacak?
    ],

    /*
    |--------------------------------------------------------------------------
    | Yetki Arayüzü (UI Metadata)
    |--------------------------------------------------------------------------
    | Blade dosyalarında spagetti kod oluşmasını engellemek için, 
    | sistemdeki çekirdek yetkilerin renk, ikon ve etiket tanımları burada tutulur.
    */
    'permissions_ui' => [
        // DOKÜMAN YETKİLERİ
        'document.view_strictly_confidential' => ['icon' => '🕵️', 'color' => '#b91c1c', 'label' => '"ÇOK GİZLİ" ERİŞİMİ'],
        'document.view_all'                   => ['icon' => '🌍', 'color' => '#1d4ed8', 'label' => 'TÜM BELGELERİ GÖRÜNTÜLEME'],
        'document.manage_all'                 => ['icon' => '👑', 'color' => '#047857', 'label' => 'TÜM BELGELERİ YÖNETME'],
        'document.manage_versions'            => ['icon' => '⏳', 'color' => '#d97706', 'label' => 'VERSİYON YÖNETİMİ'], // YENİ EKLENDİ
        'document.force_unlock'               => ['icon' => '⚠️', 'color' => '#b45309', 'label' => 'KİLİT AÇMA YETKİSİ'],
        'notify.global'                       => ['icon' => '🌐', 'color' => '#0284c7', 'label' => 'KÜRESEL BİLDİRİM YETKİSİ'],
        'document.manage_attachments' => ['icon' => '📎', 'color' => '#059669', 'label' => 'EK BELGE YÖNETİMİ'],
        'document.restore'            => ['icon' => '♻️', 'color' => '#16a34a', 'label' => 'ÇÖP KUTUSU GERİ YÜKLEME'],
        'document.force_delete'       => ['icon' => '🔥', 'color' => '#dc2626', 'label' => 'KALICI İMHA YETKİSİ'],
        'document.view_financial_summary' => ['icon' => '💰', 'color' => '#047857', 'label' => 'FİNANSAL ÖZET GÖRÜNTÜLEME'],

        // SÜREÇ (BPM) YETKİLERİ
        'task.view_all'                       => ['icon' => '👁️', 'color' => '#6366f1', 'label' => 'TÜM SÜREÇLERİ GÖRME (GOD MODE)'],
        'task.create'                         => ['icon' => '✨', 'color' => '#10b981', 'label' => 'YENİ SÜREÇ BAŞLATMA'],
        'task.edit'                           => ['icon' => '✏️', 'color' => '#f59e0b', 'label' => 'SÜREÇLERİ DÜZENLEME'],
        'task.delete'                         => ['icon' => '🗑️', 'color' => '#ef4444', 'label' => 'SÜREÇ SİLME / İPTAL'],
        'task.restrict_department'            => ['icon' => '🏢', 'color' => '#475569', 'label' => 'SADECE KENDİ DEPARTMANI'],
    ],

];
