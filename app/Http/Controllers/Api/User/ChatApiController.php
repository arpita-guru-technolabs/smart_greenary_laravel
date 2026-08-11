<?php

namespace App\Http\Controllers\Api\User;

use App\Http\Controllers\Controller;
use App\Models\Conversation;
use App\Models\Message;
use App\Enums\SpatieMediaCollectionName;
use App\Services\FirebaseChatService;
use App\Types\Api\ApiResponseType;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ChatApiController extends Controller
{
    protected FirebaseChatService $firebaseChatService;

    public function __construct(FirebaseChatService $firebaseChatService)
    {
        $this->firebaseChatService = $firebaseChatService;
    }

    /**
     * Get (or create) the logged-in customer's conversation, with message history.
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $user = auth()->user();

            $conversation = Conversation::firstOrCreate(
                ['customer_id' => $user->id],
            );

            $messages = $conversation->messages()
                ->with('media')
                ->get()
                ->map(fn (Message $message) => $this->formatMessage($message));

            return ApiResponseType::sendJsonResponse(
                success: true,
                message: __('labels.messages_retrieved_successfully'),
                data: [
                    'conversation_id' => $conversation->id,
                    'messages' => $messages,
                ]
            );
        } catch (\Throwable $e) {
            return ApiResponseType::sendJsonResponse(
                success: false,
                message: __('labels.something_went_wrong'),
                data: ['error' => $e->getMessage()]
            );
        }
    }

    /**
     * Send a message (text and/or image) from the customer to admin.
     */
    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'body' => 'nullable|string|max:2000',
            'image' => 'nullable|image|max:5120', // 5MB
        ]);

        if (empty($request->input('body')) && !$request->hasFile('image')) {
            return ApiResponseType::sendJsonResponse(
                success: false,
                message: __('labels.message_body_or_image_required'),
                data: []
            );
        }

        try {
            $user = auth()->user();

            $conversation = Conversation::firstOrCreate(
                ['customer_id' => $user->id],
            );

            $message = $conversation->messages()->create([
                'sender_type' => 'customer',
                'sender_id' => $user->id,
                'body' => $request->input('body'),
            ]);

            if ($request->hasFile('image')) {
                $message->addMedia($request->file('image'))
                    ->toMediaCollection(SpatieMediaCollectionName::MESSAGE_ATTACHMENT());
            }

            $conversation->update(['last_message_at' => now()]);

            $formatted = $this->formatMessage($message->fresh('media'));
            $this->firebaseChatService->pushMessage($conversation->id, $formatted);

            return ApiResponseType::sendJsonResponse(
                success: true,
                message: __('labels.message_sent_successfully'),
                data: $formatted
            );
        } catch (\Throwable $e) {
            return ApiResponseType::sendJsonResponse(
                success: false,
                message: __('labels.message_send_failed'),
                data: ['error' => $e->getMessage()]
            );
        }
    }

    /**
     * Mark all admin messages in the customer's conversation as read.
     */
    public function markRead(Request $request): JsonResponse
    {
        try {
            $user = auth()->user();

            $conversation = Conversation::where('customer_id', $user->id)->first();

            if ($conversation) {
                $conversation->messages()
                    ->where('sender_type', 'admin')
                    ->whereNull('read_at')
                    ->update(['read_at' => now()]);
            }

            return ApiResponseType::sendJsonResponse(
                success: true,
                message: __('labels.messages_marked_read'),
                data: []
            );
        } catch (\Throwable $e) {
            return ApiResponseType::sendJsonResponse(
                success: false,
                message: __('labels.something_went_wrong'),
                data: ['error' => $e->getMessage()]
            );
        }
    }

    private function formatMessage(Message $message): array
    {
        return [
            'id' => $message->id,
            'conversation_id' => $message->conversation_id,
            'sender_type' => $message->sender_type,
            'sender_id' => $message->sender_id,
            'body' => $message->body,
            'image_url' => $message->image_url,
            'read_at' => optional($message->read_at)->toIso8601String(),
            'created_at' => $message->created_at->toIso8601String(),
        ];
    }
}