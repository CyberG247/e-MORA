<?php

namespace App\Domains\Communication;

use App\Domains\Audit\AuditService;
use App\Domains\Compliance\Enums\AccountStatus;
use App\Models\ChatChannel;
use App\Models\ChatMessage;
use App\Models\State;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ChatForumService
{
    public function __construct(private readonly AuditService $audit)
    {
    }

    public function defaultChannel(): ChatChannel
    {
        return ChatChannel::query()->firstOrCreate(
            ['slug' => 'jigawa-polling-agents-forum'],
            [
                'public_id' => (string) Str::uuid(),
                'name' => 'Jigawa State Polling Agents General Forum',
                'description' => 'Unified internal group chat forum for all authorised Jigawa polling agents, coordinators, and Control Room staff.',
                'state_id' => State::query()->where('code', 'JG')->value('id'),
                'is_active' => true,
            ]
        );
    }

    public function canPost(User $user): bool
    {
        return $user->isAccountActive()
            && ! $user->hasAnyRole(['auditor', 'management_viewer']);
    }

    public function canModerate(User $user): bool
    {
        return $user->isAccountActive()
            && $user->hasAnyRole([
                'super_admin',
                'state_director',
                'control_room_manager',
                'legal_compliance_officer',
            ]);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function listMessages(User $user, array $filters = []): array
    {
        $channel = $this->defaultChannel();
        $limit = max(1, min(100, (int) ($filters['limit'] ?? 60)));
        $afterId = isset($filters['after_id']) && is_numeric($filters['after_id']) ? (int) $filters['after_id'] : 0;
        $topic = ! empty($filters['topic']) ? (string) $filters['topic'] : null;

        $baseQuery = ChatMessage::query()
            ->with([
                'author:id,public_id,name,assigned_lga_id',
                'author.roles:id,name',
                'author.observerProfile:id,user_id,observer_code',
                'author.assignedLga:id,name',
                'replyTo:id,public_id,user_id,body,is_moderated_hidden',
                'replyTo.author:id,name',
            ])
            ->where('chat_channel_id', $channel->id);

        if ($topic && array_key_exists($topic, ChatMessage::TOPICS)) {
            $baseQuery->where('topic', $topic);
        }

        if ($afterId > 0) {
            $rows = (clone $baseQuery)
                ->where('id', '>', $afterId)
                ->orderBy('id')
                ->limit($limit)
                ->get();
        } else {
            $rows = (clone $baseQuery)
                ->orderByDesc('id')
                ->limit($limit)
                ->get()
                ->reverse()
                ->values();
        }

        $pinnedRows = ChatMessage::query()
            ->with([
                'author:id,public_id,name,assigned_lga_id',
                'author.roles:id,name',
                'author.observerProfile:id,user_id,observer_code',
                'author.assignedLga:id,name',
            ])
            ->where('chat_channel_id', $channel->id)
            ->where('is_pinned', true)
            ->where('is_moderated_hidden', false)
            ->latest('id')
            ->limit(5)
            ->get();

        $participantsCount = User::query()
            ->where('account_status', AccountStatus::ACTIVE->value)
            ->count();

        return [
            'channel' => [
                'public_id' => $channel->public_id,
                'slug' => $channel->slug,
                'name' => $channel->name,
                'description' => $channel->description,
            ],
            'topics' => ChatMessage::TOPICS,
            'can_post' => $this->canPost($user),
            'can_moderate' => $this->canModerate($user),
            'participants_count' => $participantsCount,
            'pinned' => $pinnedRows->map(fn (ChatMessage $m) => $this->formatMessage($m, $user))->values()->all(),
            'messages' => $rows->map(fn (ChatMessage $m) => $this->formatMessage($m, $user))->values()->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function postMessage(User $actor, array $data): array
    {
        if (! $this->canPost($actor)) {
            throw new AuthorizationException('Your role has read-only access and cannot post in the Polling Agents Forum.');
        }

        $channel = $this->defaultChannel();
        $replyToId = ! empty($data['reply_to_message_id']) ? (int) $data['reply_to_message_id'] : null;

        if ($replyToId !== null) {
            $belongsToChannel = ChatMessage::query()
                ->where('id', $replyToId)
                ->where('chat_channel_id', $channel->id)
                ->exists();

            if (! $belongsToChannel) {
                throw ValidationException::withMessages([
                    'reply_to_message_id' => ['Referenced reply message does not belong to this forum channel.'],
                ]);
            }
        }

        $topic = (string) ($data['topic'] ?? 'general');
        if (! array_key_exists($topic, ChatMessage::TOPICS)) {
            $topic = 'general';
        }

        $message = DB::transaction(function () use ($channel, $actor, $replyToId, $topic, $data): ChatMessage {
            return ChatMessage::query()->create([
                'public_id' => (string) Str::uuid(),
                'chat_channel_id' => $channel->id,
                'user_id' => $actor->id,
                'reply_to_message_id' => $replyToId,
                'topic' => $topic,
                'body' => trim((string) $data['body']),
                'is_internal_non_official' => true,
            ]);
        });

        $message->load([
            'author:id,public_id,name,assigned_lga_id',
            'author.roles:id,name',
            'author.observerProfile:id,user_id,observer_code',
            'author.assignedLga:id,name',
            'replyTo:id,public_id,user_id,body,is_moderated_hidden',
            'replyTo.author:id,name',
        ]);

        return $this->formatMessage($message, $actor);
    }

    /**
     * @return array<string, mixed>
     */
    public function togglePin(ChatMessage $message, User $actor): array
    {
        if (! $this->canModerate($actor)) {
            throw new AuthorizationException('Only authorised Control Room moderators may pin or unpin messages.');
        }

        $previous = $message->is_pinned;
        $message->update(['is_pinned' => ! $previous]);

        $this->audit->record(
            'chat.message_pinned',
            $actor,
            $message,
            ['is_pinned' => $previous],
            ['is_pinned' => $message->is_pinned]
        );

        $message->load([
            'author:id,public_id,name,assigned_lga_id',
            'author.roles:id,name',
            'author.observerProfile:id,user_id,observer_code',
            'author.assignedLga:id,name',
            'replyTo:id,public_id,user_id,body,is_moderated_hidden',
            'replyTo.author:id,name',
        ]);

        return $this->formatMessage($message, $actor);
    }

    /**
     * @return array<string, mixed>
     */
    public function moderateHide(ChatMessage $message, User $actor, string $reason): array
    {
        if (! $this->canModerate($actor)) {
            throw new AuthorizationException('Only authorised Control Room moderators may moderate messages.');
        }

        $message->update([
            'is_moderated_hidden' => true,
            'is_pinned' => false,
            'moderated_by_user_id' => $actor->id,
            'moderation_reason' => $reason,
        ]);

        $this->audit->record(
            'chat.message_moderated',
            $actor,
            $message,
            ['is_moderated_hidden' => false],
            ['is_moderated_hidden' => true, 'reason' => $reason]
        );

        $message->load([
            'author:id,public_id,name,assigned_lga_id',
            'author.roles:id,name',
            'author.observerProfile:id,user_id,observer_code',
            'author.assignedLga:id,name',
            'replyTo:id,public_id,user_id,body,is_moderated_hidden',
            'replyTo.author:id,name',
        ]);

        return $this->formatMessage($message, $actor);
    }

    /**
     * @return array<string, mixed>
     */
    private function formatMessage(ChatMessage $message, User $viewer): array
    {
        $author = $message->author;
        $role = $author?->getRoleNames()->first() ?? 'member';
        $reply = $message->replyTo;

        return [
            'id' => $message->id,
            'public_id' => $message->public_id,
            'topic' => $message->topic,
            'topic_label' => $message->topicLabel(),
            'body' => $message->is_moderated_hidden
                ? '[Message hidden by Control Room moderator]'
                : $message->body,
            'is_pinned' => (bool) $message->is_pinned,
            'is_moderated_hidden' => (bool) $message->is_moderated_hidden,
            'is_mine' => (int) $message->user_id === (int) $viewer->id,
            'author_id' => (int) $message->user_id,
            'author_name' => $author?->name ?? 'E-Mora Member',
            'author_role' => str_replace('_', ' ', ucwords($role, '_')),
            'author_observer_code' => $author?->observerProfile?->observer_code,
            'author_lga' => $author?->assignedLga?->name ?? 'State Control Room',
            'reply_to' => $reply ? [
                'id' => $reply->id,
                'public_id' => $reply->public_id,
                'author_name' => $reply->author?->name ?? 'Agent',
                'excerpt' => $reply->is_moderated_hidden
                    ? '[Hidden message]'
                    : Str::limit($reply->body, 90),
            ] : null,
            'created_at' => $message->created_at?->toIso8601String(),
            'created_ago' => $message->created_at?->diffForHumans(),
            'time_label' => $message->created_at?->format('H:i'),
            'date_label' => $message->created_at?->isToday()
                ? 'Today'
                : ($message->created_at?->isYesterday()
                    ? 'Yesterday'
                    : $message->created_at?->format('M j, Y')),
        ];
    }
}
