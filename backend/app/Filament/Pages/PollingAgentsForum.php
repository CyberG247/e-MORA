<?php

namespace App\Filament\Pages;

use App\Domains\Communication\ChatForumService;
use Filament\Pages\Page;

class PollingAgentsForum extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-chat-bubble-left-right';

    protected static ?string $navigationGroup = 'Command & Monitoring';

    protected static ?string $navigationLabel = 'Agents Group Forum';

    protected static ?string $title = 'Polling Agents Group Chat Forum';

    protected static ?int $navigationSort = 2;

    protected static string $view = 'filament.pages.polling-agents-forum';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return (bool) $user?->isAccountActive();
    }

    public function canPost(): bool
    {
        $user = auth()->user();

        return $user ? app(ChatForumService::class)->canPost($user) : false;
    }

    public function canModerate(): bool
    {
        $user = auth()->user();

        return $user ? app(ChatForumService::class)->canModerate($user) : false;
    }
}
