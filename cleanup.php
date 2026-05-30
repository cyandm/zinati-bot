<?php

/**
 * One-time cleanup: remove incomplete registrations from the database.
 * Run once after deploying the session-based flow.
 */

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/src/Database.php';
require_once __DIR__ . '/src/UserManager.php';

$userManager = new UserManager();
$result = $userManager->cleanupIncompleteRegistrations();

echo "✅ پاکسازی انجام شد.\n";
echo "   رکوردهای in_progress حذف‌شده: {$result['deleted_in_progress_services']}\n";
echo "   کاربران ناقص حذف‌شده: {$result['deleted_incomplete_users']}\n";
