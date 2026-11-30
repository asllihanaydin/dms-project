<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DocumentRelation extends Model
{
    public const RELATION_TYPES = [
        'parent' => 'Üst Doküman (Ana Prosedür)',
        'child' => 'Alt Doküman (Bağlı Talimat / Form)',
        'reference' => 'Atıf Yapılan / Referans Doküman',
        'related' => 'İlgili / İlişkili Doküman',
    ];

    public const INVERSE_RELATION_TYPES = [
        'parent' => 'Alt Doküman (Bu Dokümana Bağlı)',
        'child' => 'Üst Doküman (Ana Prosedür)',
        'reference' => 'Bu Dokümana Atıf Yapan',
        'related' => 'İlgili / İlişkili Doküman',
    ];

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

    public function getRelationTypeLabelAttribute(): string
    {
        return self::RELATION_TYPES[$this->relation_type] ?? 'İlgili / İlişkili Doküman';
    }

    public function getRelationTypeTextAttribute(): string
    {
        return $this->getRelationTypeLabelAttribute();
    }

    public function getInverseRelationTypeLabelAttribute(): string
    {
        return self::INVERSE_RELATION_TYPES[$this->relation_type] ?? 'İlgili / İlişkili Doküman';
    }
}
