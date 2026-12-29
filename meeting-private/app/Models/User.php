<?php
final class User {
    public function __construct(private PDO $db) {}
    public function authenticate(string $username, string $password): ?array {
        $q=$this->db->prepare("SELECT id, username, full_name, password_hash FROM users WHERE username=? AND role='admin' AND is_active=1");
        $q->execute([$username]); $u=$q->fetch(PDO::FETCH_ASSOC);
        if (!$u || !password_verify($password,$u['password_hash'])) return null;
        $this->db->prepare('UPDATE users SET last_login=NOW() WHERE id=?')->execute([$u['id']]);
        return $u;
    }
    public function activeAdmin(int $id): bool {
        $q=$this->db->prepare("SELECT 1 FROM users WHERE id=? AND role='admin' AND is_active=1");
        $q->execute([$id]); return (bool)$q->fetchColumn();
    }
}
