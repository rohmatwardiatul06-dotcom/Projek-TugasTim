<?php
require_once __DIR__ . '/auth_helper.php';

// Proteksi halaman: Hanya Ketua Tim (leader) atau Admin yang bisa menambahkan user/anggota baru
protect_page(['leader', 'admin']);

$current_user = get_current_user_info();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim(htmlspecialchars($_POST['username'] ?? ''));

    // Tentukan URL redirect kembali
    $redirect_url = 'dashboard.php';
    if ($current_user['role'] === 'admin') {
        $redirect_url = 'admin.php';
    }

    if (empty($username)) {
        header("Location: $redirect_url?status=error&msg=" . urlencode("Username tidak boleh kosong."));
        exit;
    }

    if ($current_user['role'] === 'leader') {
        // Ambil kelompok dari leader
        $leader_group = get_user_group($pdo, $current_user['id']);
        if (!$leader_group) {
            header("Location: $redirect_url?status=error&msg=" . urlencode("Buatlah Kelompok terlebih dahulu sebelum menambahkan anggota."));
            exit;
        }

        // Cek apakah user sudah ada
        $stmt_check = $pdo->prepare("SELECT * FROM users WHERE username = ?");
        $stmt_check->execute([$username]);
        $existing_user = $stmt_check->fetch();

        if ($existing_user) {
            // Jika user ada:
            // 1. Validasi role
            if ($existing_user['role'] !== 'member') {
                header("Location: $redirect_url?status=error&msg=" . urlencode("User '{$username}' bukan ber-role Anggota (Member)."));
                exit;
            }
            // 2. Validasi group
            if ($existing_user['group_id'] == $leader_group['id']) {
                header("Location: $redirect_url?status=error&msg=" . urlencode("User '{$username}' sudah berada di kelompok Anda."));
                exit;
            }
            if ($existing_user['group_id'] !== null) {
                header("Location: $redirect_url?status=error&msg=" . urlencode("User '{$username}' sudah tergabung di kelompok lain."));
                exit;
            }

            // Kirim undangan kelompok ke user yang sudah terdaftar
            $invite_res = invite_member($pdo, $leader_group['id'], $existing_user['id']);
            if ($invite_res['status']) {
                header("Location: $redirect_url?status=success&msg=" . urlencode("Undangan berhasil dikirim ke '{$username}'!"));
                exit;
            } else {
                header("Location: $redirect_url?status=error&msg=" . urlencode($invite_res['message']));
                exit;
            }
        } else {
            // Jika user belum terdaftar, buat akun baru secara otomatis
            $default_password = $username . "123";
            $result = register_user($pdo, $username, $default_password, 'member');

            if ($result['status']) {
                // Ambil ID user yang baru didaftarkan
                $stmt_new_user = $pdo->prepare("SELECT id FROM users WHERE username = ?");
                $stmt_new_user->execute([$username]);
                $new_user_id = $stmt_new_user->fetchColumn();

                if ($new_user_id) {
                    // Masukkan anggota baru ini langsung ke kelompok leader
                    $stmt_update_user = $pdo->prepare("UPDATE users SET group_id = ? WHERE id = ?");
                    $stmt_update_user->execute([$leader_group['id'], $new_user_id]);
                }

                header("Location: $redirect_url?status=success&msg=" . urlencode("Anggota baru '{$username}' berhasil dibuat (Password: {$default_password}) dan langsung dimasukkan ke kelompok!"));
                exit;
            } else {
                header("Location: $redirect_url?status=error&msg=" . urlencode($result['message']));
                exit;
            }
        }
    } else {
        // Jika Admin (Alur standard admin panel)
        $password = $_POST['password'] ?? '';
        $role = $_POST['role'] ?? 'member';

        $result = register_user($pdo, $username, $password, $role);
        if ($result['status']) {
            header("Location: $redirect_url?status=success&msg=" . urlencode("User baru '{$username}' berhasil ditambahkan!"));
            exit;
        } else {
            header("Location: $redirect_url?status=error&msg=" . urlencode($result['message']));
            exit;
        }
    }
}

// Jika diakses langsung tanpa POST
header("Location: dashboard.php");
exit;
