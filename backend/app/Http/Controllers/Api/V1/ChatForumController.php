<?php

namespace App\Http\Controllers\Api\V1;

use App\Domains\Communication\ChatForumService;
use App\Http\Requests\Api\V1\StoreChatMessageRequest;
use App\Models\ChatMessage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ChatForumController extends ApiController
{
    public function __construct(private readonly ChatForumService $forum)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $payload = $this->forum->listMessages(
            $request->user(),
            $request->only(['after_id', 'topic', 'limit'])
        );

        return $this->respond($payload);
    }

    public function store(StoreChatMessageRequest $request): JsonResponse
    {
        $message = $this->forum->postMessage($request->user(), $request->validated());

        return $this->respond($message, 201);
    }

    public function togglePin(Request $request, ChatMessage $message): JsonResponse
    {
        $updated = $this->forum->togglePin($message, $request->user());

        return $this->respond($updated);
    }

    public function moderate(Request $request, ChatMessage $message): JsonResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:255'],
        ]);

        $updated = $this->forum->moderateHide($message, $request->user(), $validated['reason']);

        return $this->respond($updated);
    }
}
