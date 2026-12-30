<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DocumentAcknowledgment extends Model
{
    protected $fillable = [
        'campaign_id',
        'document_id',
        'document_version_id',
        'user_id',
        'status',
        'due_date',
        'assigned_by',
        'assigned_at',
        'acknowledged_at',
        'acknowledgment_ip',
        'acknowledgment_user_agent',
        'acknowledgment_note',
        'reminder_count',
        'last_reminded_at',
        'escalated_at',
    ];

    protected $casts = [
        'due_date' => 'date',
        'assigned_at' => 'datetime',
        'acknowledged_at' => 'datetime',
        'last_reminded_at' => 'datetime',
        'escalated_at' => 'datetime',
        'reminder_count' => 'integer',
    ];

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(DocumentAcknowledgmentCampaign::class, 'campaign_id');
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    public function documentVersion(): BelongsTo
    {
        return $this->belongsTo(DocumentVersion::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function assignedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by');
    }

    public function isAcknowledged(): bool
    {
        return $this->status === 'acknowledged';
    }

    public function isOverdue(): bool
    {
        return $this->status === 'pending'
            && $this->due_date !== null
            && $this->due_date->copy()->endOfDay()->isPast();
    }
}
