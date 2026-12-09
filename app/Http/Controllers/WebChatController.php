<?php

namespace App\Http\Controllers;

use App\Enums\SettingTypeEnum;
use App\Services\SettingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Kreait\Laravel\Firebase\Facades\Firebase;

/**
 * Issues Firebase custom tokens for the web chat.
 *
 * Chat document id (Firestore "chats/{chatId}") is:
 *   - seller: seller_{seller id}   (the seller's Firebase uid is the same value)
 *   - user:   user_{user id}       (the admin picks this from the user list)
 * Admin tokens carry role=admin and can read/write every chat.
 */
class WebChatController extends Controller
{
    public function __construct(private SettingService $settingService)
    {
    }

    public function adminToken(Request $request): JsonResponse
    {
        return $this->issue('admin_' . $request->user()->id, 'admin', null);
    }

    public function sellerToken(Request $request): JsonResponse
    {
        $seller = $request->user()->seller();
        abort_unless($seller, 403);

        $chatId = 'seller_' . $seller->id;

        return $this->issue($chatId, 'seller', $chatId);
    }

    private function issue(string $uid, string $role, ?string $chatId): JsonResponse
    {
        $token = Firebase::auth()->createCustomToken($uid, ['role' => $role]);

        return response()->json([
            'token' => $token->toString(),
            'chatId' => $chatId,
            'config' => $this->webConfig(),
        ]);
    }

    /**
     * Firebase web app config, taken from the Authentication settings (same source as the API).
     */
    private function webConfig(): array
    {
        $resource = $this->settingService->getSettingByVariable(SettingTypeEnum::AUTHENTICATION());
        $v = $resource?->value ?? [];

        return [
            'apiKey' => $v['fireBaseApiKey'] ?? '',
            'authDomain' => $v['fireBaseAuthDomain'] ?? '',
            'projectId' => $v['fireBaseProjectId'] ?? '',
            'storageBucket' => $v['fireBaseStorageBucket'] ?? '',
            'messagingSenderId' => $v['fireBaseMessagingSenderId'] ?? '',
            'appId' => $v['fireBaseAppId'] ?? '',
        ];
    }
}
