<?php

/**
 * Temporary in-memory/file storage for in-progress registrations.
 * Data is persisted to the database only after completion.
 */

class SessionStore
{
    private string $storageDir;

    public function __construct()
    {
        $this->storageDir = __DIR__ . '/../storage/sessions';

        if (!is_dir($this->storageDir)) {
            mkdir($this->storageDir, 0755, true);
        }
    }

    public function get(int $chatId): ?array
    {
        $path = $this->getPath($chatId);

        if (!file_exists($path)) {
            return null;
        }

        $data = json_decode((string) file_get_contents($path), true);

        return is_array($data) ? $data : null;
    }

    public function save(int $chatId, array $data): void
    {
        $data['chat_id'] = $chatId;
        $data['updated_at'] = date('c');

        file_put_contents(
            $this->getPath($chatId),
            json_encode($data, JSON_UNESCAPED_UNICODE),
            LOCK_EX
        );
    }

    public function delete(int $chatId): void
    {
        $path = $this->getPath($chatId);

        if (file_exists($path)) {
            unlink($path);
        }
    }

    public function create(
        int $chatId,
        ?string $username = null,
        ?string $firstName = null,
        ?string $lastName = null
    ): array {
        $session = [
            'chat_id' => $chatId,
            'username' => $username,
            'first_name' => $firstName,
            'last_name' => $lastName,
            'selected_service' => null,
            'current_step' => 'start',
            'full_name' => null,
            'phone' => null,
            'employment_status' => null,
            'monthly_income' => null,
        ];

        $this->save($chatId, $session);

        return $session;
    }

    private function getPath(int $chatId): string
    {
        return $this->storageDir . '/' . $chatId . '.json';
    }
}
