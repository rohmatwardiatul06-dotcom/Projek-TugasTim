<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/db.php';

/**
 * Cek apakah user sudah login
 */
function is_logged_in()
{
    return isset($_SESSION['user_id']);
}

/**
 * Mendapatkan info user yang sedang login
 */
function get_current_user_info()
{
    if (!is_logged_in()) return null;
    return [
        'id' => $_SESSION['user_id'],
        'username' => $_SESSION['username'],
        'role' => $_SESSION['role'],
        'group_id' => $_SESSION['group_id'] ?? null
    ];
}

/**
 * Proteksi halaman - redirect jika belum login atau role tidak sesuai
 * @param array|string $allowed_roles
 */
function protect_page($allowed_roles = [])
{
    if (!is_logged_in()) {
        header("Location: login.php");
        exit;
    }

    if (!empty($allowed_roles)) {
        if (is_string($allowed_roles)) {
            $allowed_roles = [$allowed_roles];
        }

        $user = get_current_user_info();
        if (!in_array($user['role'], $allowed_roles)) {
            // Jika role tidak diizinkan, redirect ke halaman utama masing-masing agar tidak terjadi loop
            if ($user['role'] === 'admin') {
                header("Location: admin.php?error=unauthorized");
            } else {
                header("Location: dashboard.php?error=unauthorized");
            }
            exit;
        }
    }
}

/**
 * Proses Registrasi User baru
 */
function register_user($pdo, $username, $password, $role)
{
    // Validasi
    $username = trim(htmlspecialchars($username));
    if (empty($username) || empty($password)) {
        return ['status' => false, 'message' => 'Username dan password tidak boleh kosong.'];
    }

    if (strlen($password) < 6) {
        return ['status' => false, 'message' => 'Password minimal harus 6 karakter.'];
    }

    if (!in_array($role, ['admin', 'leader', 'member'])) {
        $role = 'member'; // Default ke member
    }

    try {
        // Cek username unik
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM users WHERE username = ?");
        $stmt->execute([$username]);
        if ($stmt->fetchColumn() > 0) {
            return ['status' => false, 'message' => 'Username sudah digunakan.'];
        }

        // Simpan user baru
        $hashed_password = password_hash($password, PASSWORD_BCRYPT);
        $stmt = $pdo->prepare("INSERT INTO users (username, password, role) VALUES (?, ?, ?)");
        $stmt->execute([$username, $hashed_password, $role]);

        return ['status' => true, 'message' => 'Registrasi berhasil! Silakan login.'];
    } catch (PDOException $e) {
        return ['status' => false, 'message' => 'Gagal mendaftarkan user: ' . $e->getMessage()];
    }
}

/**
 * Proses Login
 */
function login_user($pdo, $username, $password)
{
    $username = trim($username);

    if (empty($username) || empty($password)) {
        return ['status' => false, 'message' => 'Username dan password tidak boleh kosong.'];
    }

    try {
        $stmt = $pdo->prepare("SELECT * FROM users WHERE username = ?");
        $stmt->execute([$username]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password'])) {
            // Set session
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['username'] = $user['username'];
            $_SESSION['role'] = $user['role'];
            $_SESSION['group_id'] = $user['group_id'] ?? null;
            return ['status' => true, 'message' => 'Login sukses.'];
        } else {
            return ['status' => false, 'message' => 'Username atau password salah.'];
        }
    } catch (PDOException $e) {
        return ['status' => false, 'message' => 'Terjadi kesalahan sistem: ' . $e->getMessage()];
    }
}

/**
 * Membuat kelompok baru
 */
function create_group($pdo, $name, $leader_id)
{
    $name = trim(htmlspecialchars($name));
    if (empty($name)) {
        return ['status' => false, 'message' => 'Nama kelompok tidak boleh kosong.'];
    }

    try {
        $pdo->beginTransaction();

        // Simpan kelompok baru
        $stmt = $pdo->prepare("INSERT INTO groups (name, leader_id) VALUES (?, ?)");
        $stmt->execute([$name, $leader_id]);
        $group_id = $pdo->lastInsertId();

        // Kaitkan ketua kelompok ke kelompok ini
        $stmt_update = $pdo->prepare("UPDATE users SET group_id = ? WHERE id = ?");
        $stmt_update->execute([$group_id, $leader_id]);

        // Update session juga agar langsung tersinkron
        if (isset($_SESSION['user_id']) && $_SESSION['user_id'] == $leader_id) {
            $_SESSION['group_id'] = $group_id;
        }

        $pdo->commit();
        return ['status' => true, 'message' => 'Kelompok baru berhasil dibuat!', 'group_id' => $group_id];
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return ['status' => false, 'message' => 'Gagal membuat kelompok: ' . $e->getMessage()];
    }
}

/**
 * Mendapatkan informasi kelompok milik user
 */
function get_user_group($pdo, $user_id)
{
    try {
        $stmt = $pdo->prepare("SELECT g.* FROM groups g JOIN users u ON u.group_id = g.id WHERE u.id = ?");
        $stmt->execute([$user_id]);
        return $stmt->fetch();
    } catch (PDOException $e) {
        return null;
    }
}

/**
 * Mendapatkan daftar undangan tertunda
 */
function get_pending_invitations($pdo, $user_id)
{
    try {
        $stmt = $pdo->prepare("
            SELECT i.id as invitation_id, g.name as group_name, leader.username as leader_name, i.created_at 
            FROM invitations i 
            JOIN groups g ON i.group_id = g.id 
            JOIN users leader ON g.leader_id = leader.id 
            WHERE i.user_id = ? AND i.status = 'pending'
            ORDER BY i.created_at DESC
        ");
        $stmt->execute([$user_id]);
        return $stmt->fetchAll();
    } catch (PDOException $e) {
        return [];
    }
}

/**
 * Merespon undangan kelompok
 */
function respond_to_invitation($pdo, $invitation_id, $user_id, $action)
{
    if (!in_array($action, ['accept', 'reject'])) {
        return ['status' => false, 'message' => 'Aksi tidak valid.'];
    }

    try {
        $pdo->beginTransaction();

        // Ambil info undangan untuk divalidasi kepemilikannya
        $stmt = $pdo->prepare("SELECT * FROM invitations WHERE id = ? AND user_id = ? AND status = 'pending'");
        $stmt->execute([$invitation_id, $user_id]);
        $invitation = $stmt->fetch();

        if (!$invitation) {
            throw new Exception("Undangan tidak ditemukan atau sudah diproses.");
        }

        if ($action === 'accept') {
            // Update status undangan
            $stmt_update = $pdo->prepare("UPDATE invitations SET status = 'accepted' WHERE id = ?");
            $stmt_update->execute([$invitation_id]);

            // Set group_id user
            $stmt_user = $pdo->prepare("UPDATE users SET group_id = ? WHERE id = ?");
            $stmt_user->execute([$invitation['group_id'], $user_id]);

            // Hapus undangan tertunda lainnya dari user ini
            $stmt_cleanup = $pdo->prepare("UPDATE invitations SET status = 'rejected' WHERE user_id = ? AND id != ? AND status = 'pending'");
            $stmt_cleanup->execute([$user_id, $invitation_id]);

            if (isset($_SESSION['user_id']) && $_SESSION['user_id'] == $user_id) {
                $_SESSION['group_id'] = $invitation['group_id'];
            }

            $msg = 'Berhasil bergabung dengan kelompok!';
        } else {
            // Update status undangan menjadi ditolak
            $stmt_update = $pdo->prepare("UPDATE invitations SET status = 'rejected' WHERE id = ?");
            $stmt_update->execute([$invitation_id]);
            $msg = 'Undangan berhasil ditolak.';
        }

        $pdo->commit();
        return ['status' => true, 'message' => $msg];
    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return ['status' => false, 'message' => $e->getMessage()];
    }
}

/**
 * Mengundang anggota ke kelompok
 */
function invite_member($pdo, $group_id, $user_id)
{
    try {
        // Cek apakah user sudah diundang dan statusnya pending
        $stmt_check = $pdo->prepare("SELECT COUNT(*) FROM invitations WHERE group_id = ? AND user_id = ? AND status = 'pending'");
        $stmt_check->execute([$group_id, $user_id]);
        if ($stmt_check->fetchColumn() > 0) {
            return ['status' => false, 'message' => 'Anggota ini sudah diundang sebelumnya.'];
        }

        // Cek apakah user sudah bergabung dengan kelompok lain
        $stmt_user = $pdo->prepare("SELECT group_id FROM users WHERE id = ?");
        $stmt_user->execute([$user_id]);
        $user_group = $stmt_user->fetchColumn();
        if ($user_group) {
            return ['status' => false, 'message' => 'Anggota ini sudah bergabung dengan kelompok lain.'];
        }

        $stmt_invite = $pdo->prepare("INSERT INTO invitations (group_id, user_id, status) VALUES (?, ?, 'pending')");
        $stmt_invite->execute([$group_id, $user_id]);
        return ['status' => true, 'message' => 'Undangan berhasil dikirim.'];
    } catch (PDOException $e) {
        return ['status' => false, 'message' => 'Gagal mengirim undangan: ' . $e->getMessage()];
    }
}

/**
 * Mendapatkan semua anggota terdaftar yang belum memiliki kelompok
 */
function get_unassigned_members($pdo)
{
    try {
        $stmt = $pdo->query("SELECT id, username, role FROM users WHERE role != 'admin' AND group_id IS NULL ORDER BY username ASC");
        return $stmt->fetchAll();
    } catch (PDOException $e) {
        return [];
    }
}

/**
 * Cek apakah user adalah leader dari kelompoknya secara dinamis
 */
function is_group_leader($pdo, $user_id)
{
    $group = get_user_group($pdo, $user_id);
    return ($group && $group['leader_id'] == $user_id);
}

/**
 * Cek apakah semua tugas di kelompok tertentu sudah selesai
 */
function is_group_tasks_completed($pdo, $group_id)
{
    try {
        // Hitung total tugas kelompok
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM tasks WHERE group_id = ?");
        $stmt->execute([$group_id]);
        $total = $stmt->fetchColumn();
        if ($total == 0) {
            return false; // Jika belum ada tugas, dianggap belum selesai proyeknya
        }

        // Hitung tugas yang belum selesai
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM tasks WHERE group_id = ? AND status != 'selesai'");
        $stmt->execute([$group_id]);
        $incomplete = $stmt->fetchColumn();

        return ($incomplete == 0);
    } catch (PDOException $e) {
        return false;
    }
}
