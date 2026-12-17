<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExternalDocumentRequestSubmission extends Model
{
    protected $fillable = [
        'request_id',
        'document_id',
        'requested_item_label',
        'original_file_name',
        'uploader_name',
        'uploader_note',
        'ip_address',
        'user_agent',
    ];

    public function request(): BelongsTo
    {
        return $this->belongsTo(ExternalDocumentRequest::class, 'request_id');
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }
}
