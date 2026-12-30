<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DocumentAcknowledgmentCampaign extends Model
{
    protected $fillable = [
        'document_id',
        'document_version_id',
        'title',
        'target_type',
        'target_config',
        'note',
        'due_date',
        'auto_remind_days',
        'escalate_to_manager',
        'created_by',
        'is_active',
    ];

    protected $casts = [
        'target_config' => 'array',
        'due_date' => 'date',
        'auto_remind_days' => 'integer',
        'escalate_to_manager' => 'boolean',
        'is_active' => 'boolean',
    ];

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    public function documentVersion(): BelongsTo
    {
        return $this->belongsTo(DocumentVersion::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function acknowledgments(): HasMany
    {
        return $this->hasMany(DocumentAcknowledgment::class, 'campaign_id');
    }

    /**
     * Hedef kitleyi okunaklı Türkçe özet metin olarak döndürür.
     */
    public function getScopeSummaryAttribute(): string
    {
        $cfg = is_array($this->target_config) ? $this->target_config : [];
        if (!empty($cfg['all_company']) || $this->target_type === 'all_company') {
            return 'Tüm Şirket (Aktif Personel)';
        }

        $parts = [];
        $deptCount = count((array) ($cfg['department_ids'] ?? []));
        $groupCount = count((array) ($cfg['group_ids'] ?? []));
        $userCount = count((array) ($cfg['user_ids'] ?? []));

        if ($deptCount > 0) {
            $parts[] = "{$deptCount} Departman";
        }
        if ($groupCount > 0) {
            $parts[] = "{$groupCount} Kullanıcı Grubu";
        }
        if ($userCount > 0) {
            $parts[] = "{$userCount} Seçili Personel";
        }

        return !empty($parts) ? implode(' + ', $parts) : 'Özel Dağıtım';
    }
}
