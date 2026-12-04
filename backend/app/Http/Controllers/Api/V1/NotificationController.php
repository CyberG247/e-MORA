<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\OperationalAnnouncement;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController extends ApiController
{
    public function index(Request $request): JsonResponse
    {
        return $this->respond($request->user()->notifications()->latest()->paginate(25));
    }

    public function markRead(Request $request, string $id): JsonResponse
    {
        $notification = $request->user()->notifications()->where('id', $id)->firstOrFail();
        $notification->markAsRead();

        return $this->respond($notification->fresh());
    }

    public function announcements(Request $request): JsonResponse
    {
        $user = $request->user();
        $announcements = OperationalAnnouncement::query()
            ->whereNotNull('published_at')
            ->where('published_at', '<=', now())
            ->where(function ($q) {
                $q->whereNull('expires_at')->orWhere('expires_at', '>', now());
            })
            ->where(function ($q) use ($user) {
                $q->whereNull('target_state_id')->orWhere('target_state_id', $user->assigned_state_id);
            })
            ->latest('published_at')
            ->limit(25)
            ->get();

        return $this->respond($announcements);
    }
}
