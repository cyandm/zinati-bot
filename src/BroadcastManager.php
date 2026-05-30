<?php

/**
 * Broadcast Manager Class
 */

class BroadcastManager
{
    private $db;
    private $userManager;

    public function __construct()
    {
        $this->db = Database::getInstance()->getConnection();
        $this->userManager = new UserManager();
    }

    public function createBroadcast(
        string $message,
        string $targetFilter = 'all',
        string $mediaType = 'text',
        ?string $mediaPath = null,
        array $selectedChatIds = []
    ) {
        if ($targetFilter === 'selected') {
            $users = $this->getUsersByChatIds($selectedChatIds);
        } else {
            $users = $this->getTargetUsers($targetFilter);
        }

        $totalUsers = count($users);
        $mediaType = in_array($mediaType, ['text', 'photo', 'video'], true) ? $mediaType : 'text';
        $targetChatIdsJson = $targetFilter === 'selected'
            ? json_encode(array_column($users, 'chat_id'), JSON_UNESCAPED_UNICODE)
            : null;

        $stmt = $this->db->prepare("
            INSERT INTO broadcasts (message, media_type, media_path, target_filter, target_chat_ids, total_users, status) 
            VALUES (?, ?, ?, ?, ?, ?, 'pending')
        ");

        $stmt->execute([
            $message,
            $mediaType,
            $mediaType === 'text' ? null : $mediaPath,
            $targetFilter,
            $targetChatIdsJson,
            $totalUsers,
        ]);

        return [
            'broadcast_id' => $this->db->lastInsertId(),
            'total_users' => $totalUsers,
        ];
    }

    public function processBroadcast($broadcastId)
    {
        $broadcast = $this->getBroadcast($broadcastId);

        if (!$broadcast || $broadcast['status'] !== 'pending') {
            return false;
        }

        if (in_array($broadcast['media_type'], ['photo', 'video'], true)) {
            $path = $broadcast['media_path'] ?? '';
            if ($path === '' || !is_readable($path)) {
                $this->updateBroadcastStatus($broadcastId, 'failed');
                return false;
            }
        }

        $this->updateBroadcastStatus($broadcastId, 'processing');
        $this->db->prepare('UPDATE broadcasts SET started_at = NOW() WHERE id = ?')
            ->execute([$broadcastId]);

        $users = $this->resolveBroadcastRecipients($broadcast);
        $sentCount = 0;
        $failedCount = 0;

        foreach ($users as $user) {
            if ($this->sendToChat((int) $user['chat_id'], $broadcast)) {
                $sentCount++;
            } else {
                $failedCount++;
            }

            if (($sentCount + $failedCount) % 10 === 0) {
                $this->updateBroadcastProgress($broadcastId, $sentCount, $failedCount);
            }

            usleep(100000);
        }

        $this->updateBroadcastProgress($broadcastId, $sentCount, $failedCount);
        $this->updateBroadcastStatus($broadcastId, 'completed');
        $this->db->prepare('UPDATE broadcasts SET completed_at = NOW() WHERE id = ?')
            ->execute([$broadcastId]);

        return [
            'sent' => $sentCount,
            'failed' => $failedCount,
            'total' => count($users),
        ];
    }

    public static function formatTargetFilterLabel(array $broadcast, array $filterLabels): string
    {
        $filter = $broadcast['target_filter'] ?? 'all';

        if ($filter === 'selected') {
            $ids = json_decode($broadcast['target_chat_ids'] ?? '[]', true);
            $count = is_array($ids) ? count($ids) : 0;

            return "کاربران انتخابی ({$count} نفر)";
        }

        return $filterLabels[$filter] ?? $filter;
    }

    private function resolveBroadcastRecipients(array $broadcast): array
    {
        if (($broadcast['target_filter'] ?? '') === 'selected') {
            $ids = json_decode($broadcast['target_chat_ids'] ?? '[]', true);

            return $this->getUsersByChatIds(is_array($ids) ? $ids : []);
        }

        return $this->getTargetUsers($broadcast['target_filter']);
    }

    private function getUsersByChatIds(array $chatIds): array
    {
        $chatIds = array_values(array_unique(array_filter(array_map('intval', $chatIds))));

        if ($chatIds === []) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($chatIds), '?'));
        $stmt = $this->db->prepare("
            SELECT chat_id
            FROM users
            WHERE is_blocked = 0 AND chat_id IN ({$placeholders})
        ");
        $stmt->execute($chatIds);

        return $stmt->fetchAll();
    }

    private function getTargetUsers($filter)
    {
        $params = [];

        switch ($filter) {
            case 'webinar':
            case 'gift':
            case 'coaching':
                $sql = "
                    SELECT DISTINCT u.chat_id
                    FROM users u
                    INNER JOIN user_services us ON u.chat_id = us.chat_id
                    WHERE u.is_blocked = 0
                      AND us.status = 'completed'
                      AND us.service_name = ?
                ";
                $params[] = $filter;
                break;

            case 'today':
                $sql = "
                    SELECT DISTINCT u.chat_id
                    FROM users u
                    INNER JOIN user_services us ON u.chat_id = us.chat_id
                    WHERE u.is_blocked = 0
                      AND us.status = 'completed'
                      AND DATE(us.created_at) = CURDATE()
                ";
                break;

            case 'week':
                $sql = "
                    SELECT DISTINCT u.chat_id
                    FROM users u
                    INNER JOIN user_services us ON u.chat_id = us.chat_id
                    WHERE u.is_blocked = 0
                      AND us.status = 'completed'
                      AND us.created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
                ";
                break;

            case 'month':
                $sql = "
                    SELECT DISTINCT u.chat_id
                    FROM users u
                    INNER JOIN user_services us ON u.chat_id = us.chat_id
                    WHERE u.is_blocked = 0
                      AND us.status = 'completed'
                      AND us.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
                ";
                break;

            default:
                $sql = "
                    SELECT DISTINCT chat_id
                    FROM users
                    WHERE is_blocked = 0
                ";
                break;
        }

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    private function sendToChat(int $chatId, array $broadcast): bool
    {
        $caption = $broadcast['message'] ?? '';
        $mediaType = $broadcast['media_type'] ?? 'text';

        switch ($mediaType) {
            case 'photo':
                return $this->sendPhoto($chatId, $broadcast['media_path'], $caption);
            case 'video':
                return $this->sendVideo($chatId, $broadcast['media_path'], $caption);
            default:
                return $this->sendMessage($chatId, $caption);
        }
    }

    private function sendMessage(int $chatId, string $message): bool
    {
        if ($message === '') {
            return false;
        }

        return $this->apiRequest('sendMessage', [
            'chat_id' => $chatId,
            'text' => $message,
            'parse_mode' => 'Markdown',
        ]);
    }

    private function sendPhoto(int $chatId, string $filePath, string $caption): bool
    {
        $fields = [
            'chat_id' => (string) $chatId,
            'photo' => new CURLFile(realpath($filePath)),
        ];

        if ($caption !== '') {
            $fields['caption'] = $caption;
            $fields['parse_mode'] = 'Markdown';
        }

        return $this->apiMultipartRequest('sendPhoto', $fields);
    }

    private function sendVideo(int $chatId, string $filePath, string $caption): bool
    {
        $fields = [
            'chat_id' => (string) $chatId,
            'video' => new CURLFile(realpath($filePath)),
        ];

        if ($caption !== '') {
            $fields['caption'] = $caption;
            $fields['parse_mode'] = 'Markdown';
        }

        return $this->apiMultipartRequest('sendVideo', $fields);
    }

    private function apiRequest(string $method, array $data): bool
    {
        $ch = curl_init(API_URL . $method);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);

        $result = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        return $this->isApiSuccess($result, $httpCode);
    }

    private function apiMultipartRequest(string $method, array $fields): bool
    {
        $ch = curl_init(API_URL . $method);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $fields);
        curl_setopt($ch, CURLOPT_TIMEOUT, 120);

        $result = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        return $this->isApiSuccess($result, $httpCode);
    }

    private function isApiSuccess($result, int $httpCode): bool
    {
        if ($httpCode !== 200 || $result === false) {
            return false;
        }

        $json = json_decode((string) $result, true);

        return isset($json['ok']) && $json['ok'] === true;
    }

    private function updateBroadcastProgress($broadcastId, $sentCount, $failedCount)
    {
        $stmt = $this->db->prepare("
            UPDATE broadcasts 
            SET sent_count = ?, failed_count = ? 
            WHERE id = ?
        ");
        return $stmt->execute([$sentCount, $failedCount, $broadcastId]);
    }

    private function updateBroadcastStatus($broadcastId, $status)
    {
        $stmt = $this->db->prepare('UPDATE broadcasts SET status = ? WHERE id = ?');
        return $stmt->execute([$status, $broadcastId]);
    }

    public function getBroadcast($id)
    {
        $stmt = $this->db->prepare('SELECT * FROM broadcasts WHERE id = ?');
        $stmt->execute([$id]);
        return $stmt->fetch();
    }

    public function getAllBroadcasts($limit = 50)
    {
        $stmt = $this->db->prepare('
            SELECT * FROM broadcasts 
            ORDER BY created_at DESC 
            LIMIT ?
        ');
        $stmt->execute([$limit]);
        return $stmt->fetchAll();
    }

    public function getBroadcastStats()
    {
        $stmt = $this->db->query("
            SELECT 
                COUNT(*) as total_broadcasts,
                SUM(sent_count) as total_sent,
                SUM(failed_count) as total_failed,
                COUNT(CASE WHEN status = 'completed' THEN 1 END) as completed_count
            FROM broadcasts
        ");
        return $stmt->fetch();
    }
}
