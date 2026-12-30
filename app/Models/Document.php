<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Builder;
use Laravel\Scout\Searchable;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Spatie\Permission\Exceptions\PermissionDoesNotExist;
use App\Traits\Auditable;

class Document extends Model
{
    use SoftDeletes, Searchable, Auditable;

    protected $fillable = [
        'folder_id',
        'physical_location',
        'physical_route',
        'delivered_to_user_id',
        'physical_receipt_status',
        'title',
        'document_number',
        'privacy_level',
        'is_locked',
        'locked_by',
        'locked_at',
        'status',
        'auto_publish_on_approval',
        'document_type_id',
        'contract_party',
        'contract_amount',
        'contract_duration',
        'system_article_no',
        'related_department_id',
        'subject_user_id',
        'department_retention_years',
        'archive_retention_years',
        'metadata',
        'expire_at',
        'review_at',
        'review_period_months',
        'last_review_reminded_at',
        'validity_description',
        'ocr_text'
    ];

    protected $casts = [
        'is_locked' => 'boolean',
        'locked_at' => 'datetime',
        'auto_publish_on_approval' => 'boolean',
        'review_at' => 'date',
        'last_review_reminded_at' => 'datetime',
        'metadata' => 'array',
        'physical_route' => 'array',
    ];

    public function folder(): BelongsTo
    {
        return $this->belongsTo(Folder::class);
    }

    public function lockedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'locked_by');
    }

    // Tüm versiyon geçmişi
    public function versions(): HasMany
    {
        return $this->hasMany(DocumentVersion::class);
    }

    // Sadece aktif olan versiyonu getiren özel ilişki (Performans için)
    public function currentVersion(): HasOne
    {
        return $this->hasOne(DocumentVersion::class)->where('is_current', true);
    }

    public function approvals(): HasMany
    {
        return $this->hasMany(DocumentApproval::class);
    }

    /**
     * Bu belgeden başka belgelere tanımlanan ilişkiler (Üst/Alt/Referans)
     */
    public function outgoingRelations(): HasMany
    {
        return $this->hasMany(DocumentRelation::class, 'source_document_id');
    }

    /**
     * Başka belgelerden bu belgeye tanımlanan ilişkiler
     */
    public function incomingRelations(): HasMany
    {
        return $this->hasMany(DocumentRelation::class, 'target_document_id');
    }
    /**
     * SCOUT: Arama motoruna gönderilecek (indexlenecek) verilerin haritası.
     * Sadece arama yapılacak alanları buraya ekleyerek arama motorunun şişmesini engelliyoruz.
     */
    public function toSearchableArray(): array
    {
        // İlişkileri yükleyerek arama dizinine dahil ediyoruz
        $this->loadMissing(['currentVersion.createdBy', 'folder']);

        return [
            'id' => $this->id,
            'title' => $this->title,
            'document_number' => $this->document_number,
            'status' => $this->status,
            'privacy_level' => $this->privacy_level,
            // Belgeyi yükleyenin ismini de aramaya dahil ediyoruz
            'owner_name' => $this->currentVersion?->createdBy?->name,
            'folder_name' => $this->folder?->name,
            // 'tags' => $this->tags->pluck('name')->toArray(), // İleride etiket tablosu eklediğimizde
            'ocr_text' => $this->ocr_text,
        ];
    }

    // --- LİSTELEME GÜVENLİK ZIRHI (3D MATRİS VE VEKALET ENTEGRELİ) ---
    public function scopeAuthorizedForUser(Builder $query, User $user)
    {
        $delegatorIds = $user->getActiveDelegatorIds();
        $allUserIds = array_merge([$user->id], $delegatorIds);
        $delegators = User::with('roles')->whereIn('id', $delegatorIds)->get();

        // Kullanıcı ve vekillerinin dahil olduğu tüm departmanlar
        $allDeptIds = array_filter(array_merge([$user->department_id], $delegators->pluck('department_id')->toArray()));

        // 1. ADMİN VEYA GOD-MODE Mİ? (Hiçbir kurala takılmadan her şeyi görür)
        $isAdmin = $user->id === 1 || $user->hasAnyRole(['Super Admin', 'Admin']) ||
            $delegators->contains(function (User $d) {
                return $d->id === 1 || $d->hasAnyRole(['Super Admin', 'Admin']);
            });

        $hasViewAll = false;
        try {
            $hasViewAll = $user->hasPermissionTo('document.view_all');
        } catch (\Throwable $e) {
        }
        if (!$hasViewAll && $delegators->isNotEmpty()) {
            $hasViewAll = $delegators->contains(function (User $d) {
                try {
                    return $d->hasPermissionTo('document.view_all');
                } catch (\Throwable $e) {
                    return false;
                }
            });
        }

        if ($isAdmin || $hasViewAll) {
            return $query;
        }

        // Matris Rollere Vekilleri de Ekle
        $allRoleIds = array_merge($user->roles->pluck('id')->toArray(), $delegators->flatMap->roles->pluck('id')->toArray());
        $allowedDocumentTypeNames = \Illuminate\Support\Facades\DB::table('role_category_permissions')
            ->whereIn('role_id', $allRoleIds)
            ->where('can_view', 1)
            ->pluck('category')
            ->toArray();

        // Özel gizlilik seviyeleri için (strictly_confidential, board_only vb.) dinamik yetki listesi
        $configuredPrivacyLevels = array_keys((array) SystemSetting::getByKey('privacy_levels', [
            'public' => 'Herkese Açık',
            'confidential' => 'Departmana Özel',
            'strictly_confidential' => 'Çok Gizli',
        ]));
        $customPrivacyLevels = array_values(array_diff($configuredPrivacyLevels, ['public', 'confidential']));
        if (!in_array('strictly_confidential', $customPrivacyLevels, true)) {
            $customPrivacyLevels[] = 'strictly_confidential';
        }

        $allowedCustomPrivacyLevels = [];
        foreach ($customPrivacyLevels as $levelKey) {
            $permName = 'document.view_' . strtolower((string) $levelKey);
            $hasClearance = false;
            try {
                $hasClearance = $user->hasPermissionTo($permName);
            } catch (\Throwable $e) {
            }
            if (!$hasClearance && $delegators->isNotEmpty()) {
                $hasClearance = $delegators->contains(function (User $d) use ($permName) {
                    try {
                        return $d->hasPermissionTo($permName);
                    } catch (\Throwable $e) {
                        return false;
                    }
                });
            }
            if ($hasClearance) {
                $allowedCustomPrivacyLevels[] = (string) $levelKey;
            }
        }

        $allDeptIds = array_values(array_unique(array_filter(array_map('intval', $allDeptIds))));

        return $query->where(function ($q) use ($user, $allUserIds, $allDeptIds, $allowedDocumentTypeNames, $allowedCustomPrivacyLevels) {

            // KURAL A: DİREKT ERİŞİM HAKLARI (Taslak dahil her şeyi görür)
            $q->whereHas('versions', function ($versionQuery) use ($allUserIds) {
                $versionQuery->whereIn('created_by', $allUserIds); // Yükleyen
            })
                ->orWhereHas('approvals', function ($approvalQuery) use ($allUserIds) {
                    $approvalQuery->whereIn('user_id', $allUserIds); // Onaycı
                })
                ->orWhereHas('specificUsers', function ($s) use ($allUserIds) {
                    $s->whereIn('users.id', $allUserIds); // Granular (VIP)
                })
                ->orWhere(function ($ackQ) use ($user) {
                    // Tebliğ / Okudum-Anladım hedefi olarak atanmış aktif belgeler
                    $ackQ->whereIn('status', ['published', 'approved'])
                        ->whereHas('acknowledgments', function ($aq) use ($user) {
                            $aq->where('user_id', $user->id);
                        });
                })

                // KURAL B: YAYINLANMIŞ BELGELER İÇİN "DEPARTMAN İZOLASYONU" VE "GİZLİLİK/MATRİS" KESİŞİMİ (AND)
                ->orWhere(function ($subQ) use ($allUserIds, $allDeptIds, $allowedDocumentTypeNames, $allowedCustomPrivacyLevels) {

                    // Sadece onaylanmış/yayınlanmış/arşivlenmiş belgeler bu genel kurala girer
                    $subQ->whereIn('status', ['published', 'approved', 'archived'])

                        // 1. ŞART: KESİN KLASÖR / DEPARTMAN İZOLASYONU
                        ->where(function ($deptQ) use ($allUserIds, $allDeptIds) {
                            // Klasörü varsa Klasörün Departmanına Bak
                            $deptQ->whereHas('folder', function ($folderQ) use ($allUserIds, $allDeptIds) {
                                $folderQ->where(function ($fq) use ($allUserIds, $allDeptIds) {
                                    $fq->doesntHave('departments') // Global Klasör
                                        ->orWhereHas('specificUsers', function ($sq) use ($allUserIds) {
                                            $sq->whereIn('users.id', $allUserIds); // Klasör düzeyinde VIP erişim
                                        });
                                    if (!empty($allDeptIds)) {
                                        $fq->orWhereHas('departments', function ($dq) use ($allDeptIds) {
                                            $dq->whereIn('departments.id', $allDeptIds); // Kullanıcının Departmanı
                                        });
                                    }
                                });
                            })
                                // Klasörü yoksa Belgenin Kendi Departmanına Bak
                                ->orWhere(function ($noFolderQ) use ($allDeptIds) {
                                    $noFolderQ->whereNull('folder_id')
                                        ->where(function ($rq) use ($allDeptIds) {
                                            $rq->whereNull('related_department_id'); // Global Belge
                                            if (!empty($allDeptIds)) {
                                                $rq->orWhereIn('related_department_id', $allDeptIds); // Kullanıcının Departmanı
                                            }
                                        });
                                });
                        })

                        // 2. ŞART: GİZLİLİK VE MATRİS (DocumentPolicy::view ile %100 Senkronize — Dallar Birbirinden İzole!)
                        ->where(function ($privacyQ) use ($allowedDocumentTypeNames, $allowedCustomPrivacyLevels, $allDeptIds) {

                            // DAL 1: HERKESE AÇIK (public) -> Klasör duvarını geçen herkes görür
                            $privacyQ->where('privacy_level', 'public')

                                // DAL 2: DEPARTMANA ÖZEL (confidential) -> YALNIZCA belgenin kendi departmanı (Fail-Closed)
                                ->orWhere(function ($confQ) use ($allDeptIds) {
                                    $confQ->where('privacy_level', 'confidential');
                                    if (empty($allDeptIds)) {
                                        $confQ->whereRaw('1 = 0');
                                        return;
                                    }
                                    $confQ->where(function ($deptCheck) use ($allDeptIds) {
                                        // Belgenin departmanı tanımlıysa KESİNLİKLE kullanıcının departmanı eşleşmeli
                                        $deptCheck->whereIn('related_department_id', $allDeptIds)
                                            // Geriye dönük uyumluluk: related_department_id NULL kalmış eski kayıtlar
                                            ->orWhere(function ($legacyNullDept) use ($allDeptIds) {
                                                $legacyNullDept->whereNull('related_department_id')
                                                    ->where(function ($legacyCheck) use ($allDeptIds) {
                                                        $legacyCheck->whereHas('folder.departments', function ($q) use ($allDeptIds) {
                                                            $q->whereIn('departments.id', $allDeptIds);
                                                        })->orWhere(function ($globalLegacy) use ($allDeptIds) {
                                                            $globalLegacy->whereDoesntHave('folder.departments')
                                                                ->whereHas('versions.createdBy', function ($uq) use ($allDeptIds) {
                                                                    $uq->whereIn('department_id', $allDeptIds);
                                                                });
                                                        });
                                                    });
                                            });
                                    });
                                })

                                // DAL 3: ÖZEL GİZLİLİK SEVİYELERİ (strictly_confidential, board_only vb.) -> Dinamik Yetki + 3D Matris
                                ->orWhere(function ($customPrivQ) use ($allowedDocumentTypeNames, $allowedCustomPrivacyLevels) {
                                    $customPrivQ->whereNotIn('privacy_level', ['public', 'confidential']);
                                    if (empty($allowedCustomPrivacyLevels)) {
                                        $customPrivQ->whereRaw('1 = 0');
                                        return;
                                    }
                                    $customPrivQ->whereIn('privacy_level', $allowedCustomPrivacyLevels)
                                        ->where(function ($typeMatrixQ) use ($allowedDocumentTypeNames) {
                                            $typeMatrixQ->whereNull('document_type_id');
                                            if (!empty($allowedDocumentTypeNames)) {
                                                $typeMatrixQ->orWhereHas('documentType', function ($typeQ) use ($allowedDocumentTypeNames) {
                                                    $typeQ->whereIn('name', $allowedDocumentTypeNames);
                                                });
                                            }
                                        });
                                });
                        });
                });
        });
    }
    /**
     * Zeki Arama Motoru (İlişkisel Tablolar ve Türkçe Çeviri Dahil)
     */
    // public function scopeAdvancedSearch($query, $term)
    // {
    //     if (empty($term)) {
    //         return $query;
    //     }

    //     $searchTerm = "%{$term}%";
    //     $termLower = mb_strtolower($term, 'UTF-8');

    //     // --- TÜRKÇE STATÜ / GİZLİLİK ÇEVİRMENİ ---
    //     $mappedTerms = [];

    //     // Statü Çevirileri
    //     if (str_contains($termLower, 'onay')) array_push($mappedTerms, 'pending_approval', 'approved', 'pending');
    //     if (str_contains($termLower, 'red')) array_push($mappedTerms, 'rejected');
    //     if (str_contains($termLower, 'taslak')) array_push($mappedTerms, 'draft');
    //     if (str_contains($termLower, 'yay')) array_push($mappedTerms, 'published');
    //     if (str_contains($termLower, 'arşiv')) array_push($mappedTerms, 'archived');

    //     // Gizlilik Çevirileri
    //     if (str_contains($termLower, 'genel')) array_push($mappedTerms, 'public');
    //     if (str_contains($termLower, 'özel') || str_contains($termLower, 'gizli')) array_push($mappedTerms, 'confidential', 'strictly_confidential');

    //     return $query->where(function ($q) use ($searchTerm, $mappedTerms) {

    //         // 1. FİZİKSEL KOLONLARDA ARAMA (Başlık, Numara vb.)
    //         $q->where('title', 'like', $searchTerm)
    //             ->orWhere('document_number', 'like', $searchTerm)
    //             ->orWhere('category', 'like', $searchTerm)
    //             ->orWhere('contract_party', 'like', $searchTerm);

    //         // 2. ÇEVİRİLMİŞ STATÜ/GİZLİLİK ARAMASI
    //         if (!empty($mappedTerms)) {
    //             $q->orWhereIn('status', $mappedTerms)
    //                 ->orWhereIn('privacy_level', $mappedTerms);
    //         } else {
    //             $q->orWhere('status', 'like', $searchTerm)
    //                 ->orWhere('privacy_level', 'like', $searchTerm);
    //         }

    //         // 3. İLİŞKİSEL TABLOLARDA (KLASÖR ADI) ARAMA
    //         $q->orWhereHas('folder', function ($subQ) use ($searchTerm) {
    //             $subQ->where('name', 'like', $searchTerm);
    //         })

    //             // 4. İLİŞKİSEL TABLOLARDA (BELGE SAHİBİ/YÜKLEYEN) ARAMA
    //             ->orWhereHas('versions', function ($vQ) use ($searchTerm) {
    //                 $vQ->where('is_current', true)
    //                     ->whereHas('createdBy', function ($uQ) use ($searchTerm) {
    //                         $uQ->where('name', 'like', $searchTerm);
    //                     });
    //             });
    //     });
    // }
    /**
     * SADECE metinsel verilerde arama yapar.
     * KULLANIM: $query->advancedSearch($keyword);
     * Not: document_number (örn. PR-OPX-001) ve title aramaları FULLTEXT'in minimum kelime uzunluğu ve '-' operatörü
     * kısıtına takılmaması için LIKE + B-Tree indeks kullanır; FULLTEXT yalnızca ocr_text üzerinde kullanılır.
     */
    public function scopeAdvancedSearch(Builder $query, ?string $term)
    {
        $rawTerm = trim((string) $term);
        if ($rawTerm === '') {
            return $query;
        }

        $likeTerm = '%' . $rawTerm . '%';

        // FULLTEXT BOOLEAN MODE için özel operatör karakterlerini temizle ve >= 3 karakterli kelimeleri hazırla
        $sanitizedForFullText = preg_replace('/[+\-><\(\)~*\"@]+/u', ' ', $rawTerm);
        $words = array_filter(preg_split('/\s+/u', trim((string) $sanitizedForFullText)), fn($w) => mb_strlen($w, 'UTF-8') >= 3);
        $fullTextBooleanQuery = !empty($words)
            ? implode(' ', array_map(fn($w) => '+' . $w . '*', $words))
            : null;

        return $query->where(function ($q) use ($likeTerm, $fullTextBooleanQuery) {
            $q->where('title', 'LIKE', $likeTerm)
                ->orWhere('document_number', 'LIKE', $likeTerm)
                ->orWhere('metadata', 'LIKE', $likeTerm)
                ->orWhere('validity_description', 'LIKE', $likeTerm)
                ->orWhere('ocr_text', 'LIKE', $likeTerm);

            if ($fullTextBooleanQuery !== null) {
                $q->orWhereRaw('MATCH(ocr_text) AGAINST(? IN BOOLEAN MODE)', [$fullTextBooleanQuery]);
            }

            // Doküman Tipi adında arama
            $q->orWhereHas('documentType', function ($typeQuery) use ($likeTerm) {
                $typeQuery->where('name', 'LIKE', $likeTerm);
            })
                // Etiket adında arama
                ->orWhereHas('tags', function ($tagQuery) use ($likeTerm) {
                    $tagQuery->where('name', 'LIKE', $likeTerm);
                })
                // Klasör adında arama
                ->orWhereHas('folder', function ($folderQuery) use ($likeTerm) {
                    $folderQuery->where('name', 'LIKE', $likeTerm);
                })
                // Belgeyi yükleyen KİŞİNİN adında arama
                ->orWhereHas('currentVersion.createdBy', function ($userQuery) use ($likeTerm) {
                    $userQuery->where('name', 'LIKE', $likeTerm);
                })
                // İlgili Personel (Özlük Sahibi) adı veya sicil numarasında arama
                ->orWhereHas('subjectUser', function ($subjectQuery) use ($likeTerm) {
                    $subjectQuery->where('name', 'LIKE', $likeTerm)
                        ->orWhere('registration_no', 'LIKE', $likeTerm);
                });
        });
    }
    /**
     * Belgeye ait etiketleri getirir.
     */
    public function tags(): MorphToMany
    {
        return $this->morphToMany(Tag::class, 'taggable');
    }
    /**
     * Teslim alan kişinin ismini ekrana basabilmek için ilişki
     * @return BelongsTo<User, Document>
     */
    public function deliveredToUser()
    {
        return $this->belongsTo(User::class, 'delivered_to_user_id');
    }
    /**
     * Belgeye özel istisnai yetki verilmiş kullanıcılar (Granular Access)
     */
    public function specificUsers()
    {
        return $this->belongsToMany(User::class, 'document_user_permissions')
            ->withPivot('access_level')
            ->withTimestamps();
    }
    /**
     * SANAL NİTELİK: Belgenin durumunu (status) Türkçe ve okunaklı hale getirir.
     * Kullanımı: $document->status_text
     */
    public function getStatusTextAttribute(): string
    {
        return match ($this->status) {
            'draft' => 'Taslak',
            'pending', 'pending_approval', 'in_review' => 'İncelemede (Onay Bekliyor)',
            'approved' => 'Onaylandı (Yayın Bekliyor)',
            'published' => 'Yayında',
            'rejected' => 'Reddedildi',
            'archived', 'obsolete' => 'İptal / Arşiv',
            default => 'Bilinmiyor (' . $this->status . ')',
        };
    }

    /**
     * SANAL NİTELİK: Gizlilik seviyesini (privacy_level) Türkçe ve okunaklı hale getirir.
     * Kullanımı: $document->privacy_level_text
     */
    public function getPrivacyLevelTextAttribute(): string
    {
        // Sabit match yerine, controller'da yaptığın gibi veritabanından çekiyoruz
        $privacyLevels = \App\Models\SystemSetting::getByKey('privacy_levels', [
            'public' => 'Herkese Açık',
            'confidential' => 'Departmana Özel',
            'strictly_confidential' => 'Çok Gizli'
        ]);

        // Key eşleşiyorsa veritabanındaki adını al, eşleşmiyorsa Bilinmiyor de
        return $privacyLevels[$this->privacy_level] ?? 'Bilinmiyor (' . $this->privacy_level . ')';
    }
    /**
     * SANAL NİTELİK: Bu belge Kasa (Vault) şifresi gerektiriyor mu?
     * SADECE 'Çok Gizli' ve 'Yönetim Kurulu' seviyeleri kasaya girer.
     */
    public function getRequiresVaultAttribute(): bool
    {
        return in_array($this->privacy_level, ['strictly_confidential', 'board_only']);
    }
    public function relatedDepartment()
    {
        return $this->belongsTo(Department::class, 'related_department_id');
    }

    /**
     * Belgenin ait olduğu ilgili personel / özlük sahibi (İK & Personel Modülü)
     */
    public function subjectUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'subject_user_id');
    }

    /**
     * Belgeye ait Tebliğ / Okudum-Anladım dağıtım kampanyaları
     */
    public function acknowledgmentCampaigns(): HasMany
    {
        return $this->hasMany(DocumentAcknowledgmentCampaign::class);
    }

    /**
     * Belgeye ait bireysel Okudum-Anladım / Tebellüğ kayıtları
     */
    public function acknowledgments(): HasMany
    {
        return $this->hasMany(DocumentAcknowledgment::class);
    }
    /**
     * Dinamik Statü Rengi Accessor'ı
     */
    public function getStatusColorAttribute(): string
    {
        return match ($this->status) {
            'published', 'approved' => 'theme-success',
            'rejected' => 'theme-danger',
            'pending', 'pending_approval' => 'theme-warning',
            'draft', 'archived' => 'theme-secondary',
            default => 'theme-secondary',
        };
    }

    /**
     * Dinamik Gizlilik Rengi Accessor'ı
     */
    public function getPrivacyColorAttribute(): string
    {
        return match ($this->privacy_level) {
            'public' => 'theme-info',
            'department' => 'theme-primary',
            'confidential', 'strictly_confidential' => 'theme-warning',
            default => 'theme-secondary',
        };
    }
    public function documentType(): BelongsTo
    {
        return $this->belongsTo(DocumentType::class);
    }

    /**
     * Bu belgenin orijinal PDF yapısı (e-imza, banka dekontu, GÇB vb.) korunup
     * otomatik ISO 10013 anteti basılmamalı mı?
     */
    public function shouldSkipIsoStamp(): bool
    {
        if (!$this->document_type_id) {
            return false;
        }
        $this->loadMissing('documentType');
        return (bool) ($this->documentType?->skip_iso_stamp ?? false);
    }
    public function favoritedBy()
    {
        return $this->belongsToMany(User::class, 'document_user_favorites')
            ->withPivot('note')
            ->withTimestamps();
    }
    public function scopeSearchInFavorites(Builder $query, ?string $keyword)
    {
        if (empty($keyword)) return $query;

        return $query->where(function ($q) use ($keyword) {
            $q->where('title', 'like', "%{$keyword}%")
                ->orWhere('document_number', 'like', "%{$keyword}%");
        });
    }
    // Fiziksel Hareket Geçmişi
    public function physicalMovements()
    {
        return $this->hasMany(DocumentPhysicalMovement::class)->latest('action_at');
    }

    // En Güncel Fiziksel Hareket
    public function latestPhysicalMovement()
    {
        return $this->hasOne(DocumentPhysicalMovement::class)->latestOfMany('action_at');
    }

    // Fiziksel Durum Özelliği (Sanal Kolon)
    public function getCurrentPhysicalStatusAttribute()
    {
        return $this->latestPhysicalMovement ? $this->latestPhysicalMovement->status : 'none';
    }
    /**
     * Belge yüklenirken manuel olarak bilgilendirilen yöneticiler (Audit Log)
     */
    public function notifiedUsers()
    {
        return $this->belongsToMany(User::class, 'document_notified_users')
            ->withTimestamps();
    }
    public function externalShares(): HasMany
    {
        return $this->hasMany(DocumentExternalShare::class);
    }
    /**
     * Dokümana ait tüm ek belgeler
     */
    public function attachments()
    {
        return $this->hasMany(DocumentAttachment::class)->orderBy('created_at', 'desc');
    }
    /**
     * SANAL NİTELİK: Metadata içeriğini, belge tipinin (DocumentType)
     * custom_fields şablonundaki Türkçe etiketlerle (label) eşleştirip döndürür.
     * Kullanımı: $document->mapped_metadata
     */
    public function getMappedMetadataAttribute(): array
    {
        if (empty($this->metadata)) {
            return [];
        }

        $mappedData = [];
        $customFieldsMap = [];
        $customFieldTypes = [];

        // Belge tipi ve form şablonu (custom_fields) varsa etiket ve tip haritasını çıkar
        if ($this->documentType && !empty($this->documentType->custom_fields)) {
            $fields = $this->documentType->custom_fields;

            if (is_array($fields)) {
                foreach ($fields as $field) {
                    if (isset($field['name'])) {
                        $customFieldsMap[$field['name']] = $field['label'] ?? $field['name'];
                        $customFieldTypes[$field['name']] = strtolower((string) ($field['type'] ?? 'text'));
                    }
                }
            }
        }

        // 'user' tipindeki özel alanların kullanıcı ID'lerini tek sorguda çözümle (N+1 önlemi)
        $userIdsToResolve = [];
        foreach ($this->metadata as $key => $value) {
            if (($customFieldTypes[$key] ?? '') === 'user' && is_numeric($value)) {
                $userIdsToResolve[] = (int) $value;
            }
        }
        $resolvedUsers = !empty($userIdsToResolve)
            ? User::withTrashed()->with('department:id,name')->whereIn('id', array_unique($userIdsToResolve))->get()->keyBy('id')
            : collect();

        $internalKeys = ['iso_origin', 'iso_external_source', 'iso_standards', 'iso_standards_excluded'];

        // Değerleri haritadaki etiketlerle eşleştir (Eşleşmezse key'i düzgün formata çevir)
        foreach ($this->metadata as $key => $value) {
            if (in_array((string) $key, $internalKeys, true)) {
                continue;
            }
            $fieldType = $customFieldTypes[$key] ?? 'text';
            if ($fieldType === 'user' && is_numeric($value)) {
                /** @var User|null $resolvedUser */
                $resolvedUser = $resolvedUsers->get((int) $value);
                $displayValue = $resolvedUser ? $resolvedUser->display_label : ('Kullanıcı #' . $value);
            } else {
                $displayValue = is_array($value) ? implode(', ', $value) : ($value ?: '-');
            }
            $displayLabel = $customFieldsMap[$key] ?? ucfirst(str_replace('_', ' ', $key));

            $mappedData[] = [
                'label' => $displayLabel,
                'value' => $displayValue
            ];
        }

        return $mappedData;
    }
}
