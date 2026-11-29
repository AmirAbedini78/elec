<?php
declare(strict_types=1);

namespace Myar\Auth;

use Myar\Core\Config;
use Myar\Core\Session;
use Myar\Database\Connection;
use Myar\Models\AuditLog;
use PDO;

final class AuthService
{
    public static function register(string $email, string $password, string $fullName): array
    {
        $email = strtolower(trim($email));
        $fullName = trim($fullName);
        $min = (int) Config::get('security.password_min_length', 8);

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'error' => 'ایمیل نامعتبر است.'];
        }
        if (mb_strlen($password) < $min) {
            return ['ok' => false, 'error' => "رمز عبور حداقل {$min} کاراکتر باشد."];
        }
        if ($fullName === '' || mb_strlen($fullName) > 120) {
            return ['ok' => false, 'error' => 'نام کامل نامعتبر است.'];
        }

        $pdo = Connection::get();
        $check = $pdo->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
        $check->execute([$email]);
        if ($check->fetch()) {
            return ['ok' => false, 'error' => 'این ایمیل قبلاً ثبت شده است.'];
        }

        $hash = password_hash($password, PASSWORD_DEFAULT);
        $stmt = $pdo->prepare('INSERT INTO users (email, password_hash, full_name, role) VALUES (?, ?, ?, ?)');
        $stmt->execute([$email, $hash, $fullName, 'engineer']);
        $id = (int) $pdo->lastInsertId();

        AuditLog::write($id, 'user.register', 'user', $id);
        self::loginUser($id, $email, $fullName, 'engineer');
        return ['ok' => true, 'user_id' => $id];
    }

    public static function login(string $email, string $password): array
    {
        $email = strtolower(trim($email));
        $pdo = Connection::get();
        $stmt = $pdo->prepare('SELECT id, email, password_hash, full_name, role, is_active FROM users WHERE email = ? LIMIT 1');
        $stmt->execute([$email]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$user || !(int) $user['is_active']) {
            return ['ok' => false, 'error' => 'ایمیل یا رمز عبور نادرست است.'];
        }
        if (!password_verify($password, $user['password_hash'])) {
            return ['ok' => false, 'error' => 'ایمیل یا رمز عبور نادرست است.'];
        }

        $upd = $pdo->prepare('UPDATE users SET last_login_at = NOW() WHERE id = ?');
        $upd->execute([$user['id']]);

        self::loginUser((int) $user['id'], $user['email'], $user['full_name'], $user['role']);
        AuditLog::write((int) $user['id'], 'user.login', 'user', (int) $user['id']);
        return ['ok' => true];
    }

    public static function logout(): void
    {
        $uid = (int) Session::get('user_id', 0);
        if ($uid) {
            AuditLog::write($uid, 'user.logout', 'user', $uid);
        }
        Session::destroy();
    }

    public static function user(): ?array
    {
        $id = (int) Session::get('user_id', 0);
        if ($id <= 0) {
            return null;
        }
        return [
            'id' => $id,
            'email' => Session::get('user_email'),
            'full_name' => Session::get('user_name'),
            'role' => Session::get('user_role'),
        ];
    }

    private static function loginUser(int $id, string $email, string $name, string $role): void
    {
        session_regenerate_id(true);
        Session::set('user_id', $id);
        Session::set('user_email', $email);
        Session::set('user_name', $name);
        Session::set('user_role', $role);
    }
}
