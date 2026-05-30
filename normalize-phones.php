<?php

/**
 * One-time: normalize existing phone numbers to 09xxxxxxxxx format.
 */

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/src/Database.php';
require_once __DIR__ . '/src/UserManager.php';

$userManager = new UserManager();
$updated = $userManager->normalizeAllPhonesInDatabase();

echo "✅ نرمال‌سازی انجام شد.\n";
echo "   تعداد رکوردهای به‌روزرسانی‌شده: {$updated}\n";
