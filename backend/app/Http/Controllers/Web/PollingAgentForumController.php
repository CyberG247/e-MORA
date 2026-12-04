<?php

namespace App\Http\Controllers\Web;

use App\Domains\Communication\ChatForumService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreChatMessageRequest;
use App\Models\ChatMessage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class PollingAgentForumController extends Controller
{
    public function index(Request $request, ChatForumService $forum): View|RedirectResponse
    {
        if (! Auth::check()) {
            return redirect()->route('emergency.login');
        }

        $user = $request->user();
        $user->load(['observerProfile.lga', 'observerProfile.ward', 'observerProfile.pollingUnit', 'assignedLga']);

        return view('forum.index', [
            'user' => $user,
            'profile' => $user->observerProfile,
            'canPost' => $forum->canPost($user),
            'canModerate' => $forum->canModerate($user),
        ]);
    }

    public function messages(Request $request, ChatForumService $forum): JsonResponse
    {
        return response()->json([
            'data' => $forum->listMessages(
                $request->user(),
                $request->only(['after_id', 'topic', 'limit'])
            ),
            'meta' => [
                'is_internal_non_official' => true,
                'disclaimer' => config('emora.disclaimer'),
            ],
        ]);
    }

    public function store(StoreChatMessageRequest $request, ChatForumService $forum): JsonResponse
    {
        $message = $forum->postMessage($request->user(), $request->validated());

        return response()->json([
            'data' => $message,
            'meta' => [
                'is_internal_non_official' => true,
                'disclaimer' => config('emora.disclaimer'),
            ],
        ], 201);
    }

    public function togglePin(Request $request, ChatMessage $message, ChatForumService $forum): JsonResponse
    {
        return response()->json([
            'data' => $forum->togglePin($message, $request->user()),
        ]);
    }

    public function moderate(Request $request, ChatMessage $message, ChatForumService $forum): JsonResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:255'],
        ]);

        return response()->json([
            'data' => $forum->moderateHide($message, $request->user(), $validated['reason']),
        ]);
    }
}
