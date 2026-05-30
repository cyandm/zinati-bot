<?php

/**
 * Admin Authentication Handler - Single Admin
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../src/Database.php';
require_once __DIR__ . '/../src/AdminManager.php';

class Auth
{
    private $adminManager;

    public function __construct()
    {
        $this->adminManager = new AdminManager();
    }

    public function check()
    {
        return isset($_SESSION['admin_logged_in']) && $_SESSION['admin_logged_in'] === true;
    }

    public function user()
    {
        if (!$this->check()) {
            return null;
        }

        if (!isset($_SESSION['admin_data'])) {
            $_SESSION['admin_data'] = $this->adminManager->getAdmin();
        }

        return $_SESSION['admin_data'];
    }

    public function login($username, $password)
    {
        $admin = $this->adminManager->authenticate($username, $password);

        if ($admin) {
            $_SESSION['admin_logged_in'] = true;
            $_SESSION['admin_data'] = $admin;

            $this->adminManager->logActivity(
                'login',
                ['username' => $username],
                $this->getIpAddress()
            );

            return true;
        }

        return false;
    }

    public function logout()
    {
        if ($this->check()) {
            $this->adminManager->logActivity(
                'logout',
                null,
                $this->getIpAddress()
            );
        }

        session_destroy();
    }

    public function requireAuth()
    {
        if (!$this->check()) {
            header('Location: login.php');
            exit;
        }
    }

    private function getIpAddress()
    {
        if (!empty($_SERVER['HTTP_CLIENT_IP'])) {
            return $_SERVER['HTTP_CLIENT_IP'];
        } elseif (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            return $_SERVER['HTTP_X_FORWARDED_FOR'];
        } else {
            return $_SERVER['REMOTE_ADDR'] ?? 'unknown';
        }
    }
}

$auth = new Auth();
