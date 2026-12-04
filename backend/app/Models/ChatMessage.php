<?php

namespace App\Models;

use App\Models\Concerns\HasPublicUuid;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class ChatMessage extends Model
{
    use HasFactory, HasPublicUuid, SoftDeletes;

    public const TOPICS = [
        'general' => 'General Q&A',
        'logistics' => 'Logistics & Materials',
        'accreditation' => 'Accreditation / BVAS',
        'safety' => 'Safety & Escalation',
        'guidance' => 'Control Room Guidance',
    ];

    protected $fillable = [
        'public_id',
        'chat_channel_id',
        'user_id',
        'reply_to_message_id',
        'topic',
        'body',
        'is_pinned',
        'is_moderated_hidden',
        'moderated_by_user_id',
        'moderation_reason',
        'is_internal_non_official',
    ];

    protected function casts(): array
    {
        return [
            'is_pinned' => 'boolean',
            'is_moderated_hidden' => 'boolean',
            'is_internal_non_official' => 'boolean',
        ];
    }

    public function topicLabel(): string
    {
        return self::TOPICS[$this->topic] ?? ucfirst($this->topic);
    }

    public function channel(): BelongsTo
    {
        return $this->belongsTo(ChatChannel::class, 'chat_channel_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function replyTo(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reply_to_message_id');
    }

    public function moderatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'moderated_by_user_id');
    }
}
