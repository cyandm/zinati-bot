<?php

/**
 * User Manager Class
 */

require_once __DIR__ . '/PhoneNormalizer.php';

class UserManager
{
    private $db;

    public function __construct()
    {
        $this->db = Database::getInstance()->getConnection();
    }

    public function getUser($chat_id)
    {
        $stmt = $this->db->prepare("SELECT * FROM users WHERE chat_id = ?");
        $stmt->execute([$chat_id]);
        return $stmt->fetch();
    }

    public function createUser($chat_id, $username = null, $first_name = null, $last_name = null)
    {
        $stmt = $this->db->prepare("
            INSERT INTO users (chat_id, username, first_name, last_name, current_step) 
            VALUES (?, ?, ?, ?, 'start')
            ON DUPLICATE KEY UPDATE 
                username = VALUES(username),
                first_name = VALUES(first_name),
                last_name = VALUES(last_name)
        ");
        return $stmt->execute([$chat_id, $username, $first_name, $last_name]);
    }

    public function updateUser($chat_id, $data)
    {
        $allowedFields = [
            'username',
            'first_name',
            'last_name',
            'phone',
            'full_name',
            'current_step',
            'selected_service',
            'employment_status',
            'monthly_income',
            'is_blocked',
        ];

        $fields = [];
        $values = [];

        foreach ($data as $key => $value) {
            if (!in_array($key, $allowedFields, true)) {
                continue;
            }

            $fields[] = "$key = ?";
            $values[] = $value;
        }

        if ($fields === []) {
            return false;
        }

        $values[] = $chat_id;
        $sql = 'UPDATE users SET ' . implode(', ', $fields) . ' WHERE chat_id = ?';

        $stmt = $this->db->prepare($sql);
        return $stmt->execute($values);
    }

    public function setStep($chat_id, $step)
    {
        return $this->updateUser($chat_id, ['current_step' => $step]);
    }

    public function setService($chat_id, $service)
    {
        return $this->updateUser($chat_id, ['selected_service' => $service]);
    }

    public function logInteraction($chat_id, $action, $data = null)
    {
        $stmt = $this->db->prepare("
            INSERT INTO interactions (chat_id, action, data) 
            VALUES (?, ?, ?)
        ");
        return $stmt->execute([$chat_id, $action, json_encode($data, JSON_UNESCAPED_UNICODE)]);
    }

    public function getAllUsers()
    {
        $stmt = $this->db->query("
            SELECT * FROM users 
            ORDER BY created_at DESC
        ");
        return $stmt->fetchAll();
    }

    public function getAdminUserList(): array
    {
        $users = $this->getAllUsers();

        if ($users === []) {
            return [];
        }

        $chatIds = array_column($users, 'chat_id');
        $placeholders = implode(',', array_fill(0, count($chatIds), '?'));

        $stmt = $this->db->prepare("
            SELECT chat_id, service_name, employment_status, monthly_income
            FROM user_services
            WHERE chat_id IN ({$placeholders}) AND status = 'completed'
            ORDER BY service_name ASC
        ");
        $stmt->execute($chatIds);

        $servicesByChat = [];
        foreach ($stmt->fetchAll() as $row) {
            $servicesByChat[$row['chat_id']][] = $row;
        }

        foreach ($users as &$user) {
            $completedServices = $servicesByChat[$user['chat_id']] ?? [];
            $serviceNames = array_column($completedServices, 'service_name');

            if ($serviceNames === [] && !empty($user['selected_service'])) {
                $serviceNames = [$user['selected_service']];
            }

            $user['completed_services'] = $serviceNames;
            $user['service_labels'] = array_map(
                fn(string $service): string => self::serviceLabel($service),
                $serviceNames
            );

            $employment = $user['employment_status'] ?? null;
            $income = $user['monthly_income'] ?? null;

            foreach ($completedServices as $serviceRow) {
                if ($employment === null || $employment === '') {
                    $employment = $serviceRow['employment_status'] ?? null;
                }
                if ($income === null || $income === '') {
                    $income = $serviceRow['monthly_income'] ?? null;
                }
            }

            foreach ($completedServices as $serviceRow) {
                if ($serviceRow['service_name'] === 'coaching') {
                    if (!empty($serviceRow['employment_status'])) {
                        $employment = $serviceRow['employment_status'];
                    }
                    if (!empty($serviceRow['monthly_income'])) {
                        $income = $serviceRow['monthly_income'];
                    }
                    break;
                }
            }

            $user['display_employment'] = self::employmentLabel($employment);
            $user['display_income'] = ($income !== null && $income !== '') ? $income : '—';
            $user['services_csv'] = implode('، ', $user['service_labels']);
        }
        unset($user);

        return $users;
    }

    public static function serviceLabel(string $service): string
    {
        $labels = [
            'webinar' => 'وبینار',
            'gift' => 'هدیه',
            'coaching' => 'کوچینگ',
        ];

        return $labels[$service] ?? $service;
    }

    public static function employmentLabel(?string $status): string
    {
        if ($status === null || $status === '') {
            return '—';
        }

        $labels = [
            'employee' => 'کارمند',
            'business' => 'صاحب کسب‌وکار',
            'jobseeker' => 'جویای کار',
        ];

        return $labels[$status] ?? $status;
    }

    public function getUsersForBroadcastPicker(): array
    {
        $stmt = $this->db->query("
            SELECT id, chat_id, full_name, phone, selected_service, created_at
            FROM users
            WHERE is_blocked = 0
            ORDER BY full_name ASC, created_at DESC
        ");
        return $stmt->fetchAll();
    }

    // -------- User services (multi-service registrations) --------

    public function getOrCreateUserService($chat_id, $service)
    {
        // Try to get existing record
        $stmt = $this->db->prepare("
            SELECT * FROM user_services 
            WHERE chat_id = ? AND service_name = ?
        ");
        $stmt->execute([$chat_id, $service]);
        $row = $stmt->fetch();

        if ($row) {
            return $row;
        }

        // Create new in_progress record
        $stmt = $this->db->prepare("
            INSERT INTO user_services (chat_id, service_name, status)
            VALUES (?, ?, 'in_progress')
        ");
        $stmt->execute([$chat_id, $service]);

        $id = $this->db->lastInsertId();

        $stmt = $this->db->prepare("SELECT * FROM user_services WHERE id = ?");
        $stmt->execute([$id]);
        return $stmt->fetch();
    }

    public function updateUserService($chat_id, $service, array $data)
    {
        $allowedFields = [
            'full_name',
            'phone',
            'employment_status',
            'monthly_income',
            'status',
        ];

        $fields = [];
        $values = [];

        foreach ($data as $key => $value) {
            if (!in_array($key, $allowedFields, true)) {
                continue;
            }

            $fields[] = "$key = ?";
            $values[] = $value;
        }

        if ($fields === []) {
            return false;
        }

        $values[] = $chat_id;
        $values[] = $service;

        $sql = 'UPDATE user_services SET ' . implode(', ', $fields) . ' 
                WHERE chat_id = ? AND service_name = ?';

        $stmt = $this->db->prepare($sql);
        return $stmt->execute($values);
    }

    public function completeUserService($chat_id, $service)
    {
        return $this->updateUserService($chat_id, $service, ['status' => 'completed']);
    }

    public function getUserService($chat_id, $service)
    {
        $stmt = $this->db->prepare("
        SELECT * FROM user_services 
        WHERE chat_id = ? AND service_name = ?
    ");
        $stmt->execute([$chat_id, $service]);
        return $stmt->fetch();
    }

    public function getUserStats()
    {
        $stmt = $this->db->query("
            SELECT 
                COUNT(DISTINCT chat_id) as total_users,
                COUNT(CASE WHEN service_name = 'webinar' THEN 1 END) as webinar_count,
                COUNT(CASE WHEN service_name = 'gift' THEN 1 END) as gift_count,
                COUNT(CASE WHEN service_name = 'coaching' THEN 1 END) as coaching_count
            FROM user_services
            WHERE status = 'completed'
        ");
        return $stmt->fetch();
    }

    public function persistCompletedRegistration(array $session): bool
    {
        $chatId = (int) $session['chat_id'];
        $service = $session['selected_service'];
        $phone = PhoneNormalizer::normalizeIran($session['phone'] ?? null);

        if (!$service || empty($session['full_name']) || !PhoneNormalizer::isValidIranMobile($phone)) {
            return false;
        }

        $this->db->beginTransaction();

        try {
            $existing = $this->getUser($chatId);

            if ($existing) {
                $userUpdate = [
                    'username' => $session['username'],
                    'first_name' => $session['first_name'],
                    'last_name' => $session['last_name'],
                    'phone' => $phone,
                    'full_name' => $session['full_name'],
                    'selected_service' => $service,
                    'current_step' => 'completed',
                ];

                if (!empty($session['employment_status'])) {
                    $userUpdate['employment_status'] = $session['employment_status'];
                }

                if (!empty($session['monthly_income'])) {
                    $userUpdate['monthly_income'] = $session['monthly_income'];
                }

                $this->updateUser($chatId, $userUpdate);
            } else {
                $stmt = $this->db->prepare("
                    INSERT INTO users (
                        chat_id, username, first_name, last_name, phone, full_name,
                        current_step, selected_service, employment_status, monthly_income
                    ) VALUES (?, ?, ?, ?, ?, ?, 'completed', ?, ?, ?)
                ");
                $stmt->execute([
                    $chatId,
                    $session['username'],
                    $session['first_name'],
                    $session['last_name'],
                    $phone,
                    $session['full_name'],
                    $service,
                    $session['employment_status'],
                    $session['monthly_income'],
                ]);
            }

            $existingService = $this->getUserService($chatId, $service);

            if ($existingService) {
                $this->updateUserService($chatId, $service, [
                    'full_name' => $session['full_name'],
                    'phone' => $phone,
                    'employment_status' => $session['employment_status'],
                    'monthly_income' => $session['monthly_income'],
                    'status' => 'completed',
                ]);
            } else {
                $stmt = $this->db->prepare("
                    INSERT INTO user_services (
                        chat_id, service_name, full_name, phone,
                        employment_status, monthly_income, status
                    ) VALUES (?, ?, ?, ?, ?, ?, 'completed')
                ");
                $stmt->execute([
                    $chatId,
                    $service,
                    $session['full_name'],
                    $phone,
                    $session['employment_status'],
                    $session['monthly_income'],
                ]);
            }

            $this->db->commit();
            return true;
        } catch (PDOException $e) {
            $this->db->rollBack();
            error_log('persistCompletedRegistration failed: ' . $e->getMessage());
            return false;
        }
    }

    public function normalizeAllPhonesInDatabase(): int
    {
        $updated = 0;

        $stmt = $this->db->query('SELECT id, phone FROM users WHERE phone IS NOT NULL AND phone != ""');
        foreach ($stmt->fetchAll() as $row) {
            $normalized = PhoneNormalizer::normalizeIran($row['phone']);
            if ($normalized && $normalized !== $row['phone']) {
                $this->db->prepare('UPDATE users SET phone = ? WHERE id = ?')->execute([$normalized, $row['id']]);
                $updated++;
            }
        }

        $stmt = $this->db->query('SELECT id, phone FROM user_services WHERE phone IS NOT NULL AND phone != ""');
        foreach ($stmt->fetchAll() as $row) {
            $normalized = PhoneNormalizer::normalizeIran($row['phone']);
            if ($normalized && $normalized !== $row['phone']) {
                $this->db->prepare('UPDATE user_services SET phone = ? WHERE id = ?')->execute([$normalized, $row['id']]);
                $updated++;
            }
        }

        return $updated;
    }

    public function deleteUserById(int $userId): bool
    {
        $stmt = $this->db->prepare('SELECT chat_id FROM users WHERE id = ?');
        $stmt->execute([$userId]);
        $user = $stmt->fetch();

        if (!$user) {
            return false;
        }

        return $this->deleteUserByChatId((int) $user['chat_id']);
    }

    public function deleteUserByChatId(int $chatId): bool
    {
        $this->db->beginTransaction();

        try {
            $this->db->prepare('DELETE FROM user_services WHERE chat_id = ?')->execute([$chatId]);
            $this->db->prepare('DELETE FROM interactions WHERE chat_id = ?')->execute([$chatId]);

            $stmt = $this->db->prepare('DELETE FROM users WHERE chat_id = ?');
            $stmt->execute([$chatId]);
            $deleted = $stmt->rowCount() > 0;

            $this->db->commit();

            if ($deleted) {
                require_once __DIR__ . '/SessionStore.php';
                (new SessionStore())->delete($chatId);
            }

            return $deleted;
        } catch (PDOException $e) {
            $this->db->rollBack();
            error_log('deleteUserByChatId failed: ' . $e->getMessage());
            return false;
        }
    }

    public function cleanupIncompleteRegistrations(): array
    {
        $deletedServices = $this->db->exec("DELETE FROM user_services WHERE status = 'in_progress'");

        $stmt = $this->db->query("
            DELETE FROM users
            WHERE chat_id NOT IN (
                SELECT DISTINCT chat_id FROM user_services WHERE status = 'completed'
            )
        ");
        $deletedUsers = $stmt ? $stmt->rowCount() : 0;

        return [
            'deleted_in_progress_services' => (int) $deletedServices,
            'deleted_incomplete_users' => (int) $deletedUsers,
        ];
    }
}
