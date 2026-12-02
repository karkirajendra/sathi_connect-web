<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Chat;

use App\Http\Controllers\Controller;
use App\Http\Requests\Chat\MessageHistoryRequest;
use App\Http\Requests\Chat\SendMessageRequest;
use App\Http\Resources\Chat\ConversationResource;
use App\Http\Resources\Chat\MessageResource;
use App\Models\Chat\Conversation;
use App\Models\Chat\Message;
use App\Services\Chat\ChatService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/**
 * No endpoint creates conversations or adds members: mutual acceptance and
 * activity approval are the only triggers (blueprint §21).
 */
final class ConversationController extends Controller
{
    public function __construct(private readonly ChatService $chat) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        return ConversationResource::collection($this->chat->conversationsFor($request->user()));
    }

    public function show(Request $request, Conversation $conversation): JsonResponse
    {
        [$member, $writable] = $this->chat->open($request->user(), $conversation);
        $conversation->load(['activity', 'connection.userLow', 'connection.userHigh']);

        return response()->json(['data' => [
            'id' => $conversation->id,
            'kind' => $conversation->kind->value,
            'title' => $this->chat->title($request->user(), $conversation),
            'activity_id' => $conversation->activity_id,
            'writable' => $writable,
            'joined_at' => $member->joined_at->toIso8601ZuluString(),
            'last_read_message_id' => $member->last_read_message_id,
            'unread_count' => $this->chat->unreadCount($request->user(), $member),
        ]]);
    }

    public function messages(MessageHistoryRequest $request, Conversation $conversation): JsonResponse
    {
        $result = $this->chat->history(
            $request->user(), $conversation,
            $request->validated('before_id') !== null ? (int) $request->validated('before_id') : null,
            $request->validated('after_id') !== null ? (int) $request->validated('after_id') : null,
            (int) ($request->validated('limit') ?? 30),
        );

        return response()->json([
            'data' => MessageResource::collection($result['messages'])->toArray($request),
            'meta' => ['next_before_id' => $result['next_before_id'], 'has_more_after' => $result['has_more_after']],
        ]);
    }

    public function send(SendMessageRequest $request, Conversation $conversation): JsonResponse
    {
        [$message, $created] = $this->chat->send($request->user(), $conversation, $request->toDto());

        return (new MessageResource($message->load('sender')))->response()->setStatusCode($created ? 201 : 200);
    }

    public function read(Request $request, Conversation $conversation): JsonResponse
    {
        $messageId = (int) $request->validate(['message_id' => ['required', 'integer', 'min:1']])['message_id'];
        $member = $this->chat->markRead($request->user(), $conversation, $messageId);

        return response()->json(['data' => ['last_read_message_id' => $member->last_read_message_id, 'unread_count' => $this->chat->unreadCount($request->user(), $member)]]);
    }

    public function destroy(Request $request, Conversation $conversation, int $message): Response
    {
        $this->chat->deleteOwn($request->user(), $conversation, Message::query()->findOrFail($message));

        return response()->noContent();
    }
}
