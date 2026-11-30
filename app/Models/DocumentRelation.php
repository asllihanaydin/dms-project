<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DocumentRelation extends Model
{
    protected $fillable = [
        'source_document_id',
        'target_document_id',
        'relation_type',
        'note',
        'created_by',
    ];

    public function sourceDocument(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'source_document_id');
    }

    public function targetDocument(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'target_document_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function getRelationTypeTextAttribute(): string
    {
        return match ($this->relation_type) {
            'parent' => 'Üst Belge (Ana Prosedür/Doküman)',
            'child' => 'Alt Belge (Bağlı Talimat/Form)',
            'reference' => 'Referans / Atıf Yapılan Belge',
            default => 'İlişkili / İlgili Belge',
        };
    }
}
