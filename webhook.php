<?php
/**
 * Bale Bot Webhook Handler
 */

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/bot.php';
require_once __DIR__ . '/src/Database.php';
require_once __DIR__ . '/src/UserManager.php';
require_once __DIR__ . '/src/MessageBuilder.php';
require_once __DIR__ . '/src/PhoneNormalizer.php';
require_once __DIR__ . '/src/SessionStore.php';
require_once __DIR__ . '/src/BotHandler.php';

// Get incoming update
$content = file_get_contents('php://input');
$update = json_decode($content, true);

// Log for debugging (optional)
// file_put_contents(
//     'bot_log.txt',
//     date('Y-m-d H:i:s') .
//     "\nCONTENT:\n" . ($content ?: 'EMPTY') .
//     "\nSERVER:\n" . print_r($_SERVER, true) .
//     "\n====================\n",
//     FILE_APPEND
// );


if (!$update) {
    exit;
}

try {
    // Handle message
    if (isset($update['message'])) {
        $message = $update['message'];
        $chatId = $message['chat']['id'];

        $bot = new BotHandler($chatId);
        $bot->handleMessage($message);
    }

    // Handle callback query
    if (isset($update['callback_query'])) {
        $callback = $update['callback_query'];
        $chatId = $callback['message']['chat']['id'];

        $bot = new BotHandler($chatId);
        $bot->handleCallback($callback);
    }
} catch (Exception $e) {
    error_log("Bot error: " . $e->getMessage());
}
