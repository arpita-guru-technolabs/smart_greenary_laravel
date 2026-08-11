<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;
use Kreait\Firebase\Contract\Database;
use Kreait\Firebase\Factory;

class FirebaseChatService
{
    protected ?Database $database = null;

    public function __construct()
    {
        $path = storage_path('app/private/settings/service-account-file.json');

        if (!file_exists($path)) {
            Log::warning('Firebase service account file not found', [
                'path' => $path,
            ]);
            return;
        }

        try {
            $json = json_decode(file_get_contents($path), true);

            if (json_last_error() !== JSON_ERROR_NONE) {
                throw new \Exception('Invalid Firebase service account JSON');
            }

            $firebase = (new Factory)
                ->withServiceAccount($json)
                ->withDatabaseUri(config('services.firebase.database_url'));

            $this->database = $firebase->createDatabase();
        } catch (\Throwable $e) {
            Log::error('FirebaseChatService initialization failed', [
                'error' => $e->getMessage(),
            ]);

            $this->database = null;
        }
    }

    /**
     * Push a message to Firebase Realtime DB so listening clients (web/mobile)
     * receive it instantly. This is a fire-and-forget notify — MySQL remains
     * the source of truth; a Firebase write failure should never block the
     * API response, since the message is already safely saved.
     */
    public function pushMessage(int $conversationId, array $messagePayload): void
    {
        if ($this->database === null) {
            Log::warning('FirebaseChatService push skipped: not configured');
            return;
        }

        try {
            $this->database
                ->getReference("chats/{$conversationId}/" . $messagePayload['id'])
                ->set($messagePayload);
        } catch (\Throwable $e) {
            Log::error('FirebaseChatService pushMessage failed', [
                'conversation_id' => $conversationId,
                'error' => $e->getMessage(),
            ]);
        }
    }
}