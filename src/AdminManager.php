<?php

/**
 * Admin Manager Class - Single Admin
 */

class AdminManager
{
    private $db;

    public function __construct()
    {
        $this->db = Database::getInstance()->getConnection();
    }

    public function authenticate($username, $password)
    {
        $stmt = $this->db->prepare("SELECT * FROM admin WHERE username = ?");
        $stmt->execute([$username]);
        $admin = $stmt->fetch();

        if ($admin && password_verify($password, $admin['password'])) {
            $this->updateLastLogin();
            return $admin;
        }

        return false;
    }

    public function updateLastLogin()
    {
        $stmt = $this->db->prepare("UPDATE admin SET last_login = NOW()");
        return $stmt->execute();
    }

    public function logActivity($action, $details = null, $ipAddress = null)
    {
        $stmt = $this->db->prepare("
            INSERT INTO admin_logs (action, details, ip_address) 
            VALUES (?, ?, ?)
        ");
        return $stmt->execute([
            $action,
            json_encode($details, JSON_UNESCAPED_UNICODE),
            $ipAddress
        ]);
    }

    public function getAdmin()
    {
        $stmt = $this->db->query("SELECT * FROM admin LIMIT 1");
        return $stmt->fetch();
    }

    public function updateProfile($fullName)
    {
        $stmt = $this->db->prepare("UPDATE admin SET full_name = ?");
        return $stmt->execute([$fullName]);
    }

    public function changePassword($oldPassword, $newPassword)
    {
        $admin = $this->getAdmin();

        if (!$admin || !password_verify($oldPassword, $admin['password'])) {
            return false;
        }

        $hashedPassword = password_hash($newPassword, PASSWORD_BCRYPT);
        $stmt = $this->db->prepare("UPDATE admin SET password = ?");

        return $stmt->execute([$hashedPassword]);
    }

    public function getRecentLogs($limit = 50)
    {
        $stmt = $this->db->prepare("
            SELECT * FROM admin_logs 
            ORDER BY created_at DESC 
            LIMIT ?
        ");
        $stmt->execute([$limit]);
        return $stmt->fetchAll();
    }
}
