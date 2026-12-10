<?php

namespace LaundryKu\Backend\Services;

use PDO;

/** Proses autentikasi dan migrasi password akun lama. */
final class AuthService
{
    public static function authenticate(PDO $pdo, string $username, string $password): ?array
    {
        $stmt = $pdo->prepare('SELECT * FROM users WHERE username = ? LIMIT 1');
        $stmt->execute([$username]);
        $user = $stmt->fetch();
        if (!$user) {
            return null;
        }

        $validPassword = password_verify($password, $user['password']);
        if (!$validPassword && empty(password_get_info($user['password'])['algo'])) {
            $validPassword = hash_equals((string) $user['password'], $password);
            if ($validPassword) {
                $upgrade = $pdo->prepare('UPDATE users SET password = ? WHERE id_user = ?');
                $upgrade->execute([password_hash($password, PASSWORD_DEFAULT), $user['id_user']]);
            }
        }

        return $validPassword ? $user : null;
    }
}
