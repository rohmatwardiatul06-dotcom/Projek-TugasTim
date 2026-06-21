<?php
require_once __DIR__ . '/auth_helper.php';

// Proteksi: Semua pengguna harus login
protect_page();

$user = get_current_user_info();
$action = $_GET['action'] ?? '';

if ($action === 'create_group') {
    // Siapa saja yang tidak memiliki kelompok bisa membuat kelompok baru (akan otomatis menjadi Ketua)
    $my_group = get_user_group($pdo, $user['id']);
    if ($my_group) {
        header("Location: dashboard.php?status=error&msg=" . urlencode("Anda sudah memiliki kelompok."));
        exit;
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $group_name = trim($_POST['name'] ?? '');
        if (empty($group_name)) {
            header("Location: dashboard.php?status=error&msg=" . urlencode("Nama kelompok tidak boleh kosong."));
            exit;
        }

        $result = create_group($pdo, $group_name, $user['id']);
        if ($result['status']) {
            header("Location: dashboard.php?status=success&msg=" . urlencode("Kelompok '{$group_name}' berhasil dibuat!"));
            exit;
        } else {
            header("Location: dashboard.php?status=error&msg=" . urlencode($result['message']));
            exit;
        }
    }
}

if ($action === 'invite_member') {
    // Hanya Ketua Kelompok yang dapat mengundang anggota
    if (!is_group_leader($pdo, $user['id'])) {
        header("Location: dashboard.php?status=error&msg=" . urlencode("Hanya Ketua Kelompok yang dapat mengundang anggota."));
        exit;
    }

    // Pastikan Ketua Tim sudah memiliki kelompok
    $group = get_user_group($pdo, $user['id']);
    if (!$group) {
        header("Location: dashboard.php?status=error&msg=" . urlencode("Anda harus membuat kelompok terlebih dahulu."));
        exit;
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $member_id = $_POST['member_id'] ?? '';
        if (empty($member_id)) {
            header("Location: dashboard.php?status=error&msg=" . urlencode("Anggota tidak boleh kosong."));
            exit;
        }

        $result = invite_member($pdo, $group['id'], $member_id);
        if ($result['status']) {
            header("Location: dashboard.php?status=success&msg=" . urlencode("Undangan berhasil dikirim!"));
            exit;
        } else {
            header("Location: dashboard.php?status=error&msg=" . urlencode($result['message']));
            exit;
        }
    }
}

if ($action === 'respond_invitation') {
    // Pengguna yang sudah tergabung dalam kelompok tidak dapat merespon undangan
    $my_group = get_user_group($pdo, $user['id']);
    if ($my_group) {
        header("Location: dashboard.php?status=error&msg=" . urlencode("Anda sudah memiliki kelompok."));
        exit;
    }

    $invitation_id = $_GET['invitation_id'] ?? '';
    $response = $_GET['response'] ?? '';

    if (empty($invitation_id) || !in_array($response, ['accept', 'reject'])) {
        header("Location: dashboard.php?status=error&msg=" . urlencode("Undangan atau aksi tidak valid."));
        exit;
    }

    $result = respond_to_invitation($pdo, $invitation_id, $user['id'], $response);
    if ($result['status']) {
        header("Location: dashboard.php?status=success&msg=" . urlencode($result['message']));
        exit;
    } else {
        header("Location: dashboard.php?status=error&msg=" . urlencode($result['message']));
        exit;
    }
}

if ($action === 'leave_group') {
    // Cari kelompok user
    $group = get_user_group($pdo, $user['id']);
    if (!$group) {
        header("Location: dashboard.php?status=error&msg=" . urlencode("Anda tidak memiliki kelompok."));
        exit;
    }

    try {
        $pdo->beginTransaction();

        if (is_group_leader($pdo, $user['id'])) {
            // Jika leader: hapus kelompok (karena leader keluar, kelompok dibubarkan)
            // Relasi foreign key ON DELETE CASCADE/SET NULL akan membersihkan relasi di database
            $stmt = $pdo->prepare("DELETE FROM groups WHERE id = ?");
            $stmt->execute([$group['id']]);

            // Bersihkan group_id di session leader
            $_SESSION['group_id'] = null;
            $msg = "Kelompok '{$group['name']}' berhasil dibubarkan.";
        } else {
            // Jika member: set group_id menjadi NULL di tabel users
            $stmt = $pdo->prepare("UPDATE users SET group_id = NULL WHERE id = ?");
            $stmt->execute([$user['id']]);

            // Bersihkan group_id di session member
            $_SESSION['group_id'] = null;
            $msg = "Anda berhasil keluar dari kelompok '{$group['name']}'.";
        }

        $pdo->commit();
        header("Location: dashboard.php?status=success&msg=" . urlencode($msg));
        exit;
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        header("Location: dashboard.php?status=error&msg=" . urlencode("Gagal memproses permintaan keluar kelompok: " . $e->getMessage()));
        exit;
    }
}

if ($action === 'transfer_leadership') {
    // Hanya Ketua Kelompok yang dapat memindahkan kepemimpinan
    if (!is_group_leader($pdo, $user['id'])) {
        header("Location: dashboard.php?status=error&msg=" . urlencode("Akses ditolak. Anda bukan Ketua Kelompok."));
        exit;
    }

    $group = get_user_group($pdo, $user['id']);
    if (!$group) {
        header("Location: dashboard.php?status=error&msg=" . urlencode("Kelompok tidak ditemukan."));
        exit;
    }

    // Pastikan semua tugas kelompok sudah selesai
    if (!is_group_tasks_completed($pdo, $group['id'])) {
        header("Location: dashboard.php?status=error&msg=" . urlencode("Anda tidak dapat mentransfer kepemimpinan karena belum semua tugas diselesaikan."));
        exit;
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $new_leader_id = $_POST['new_leader_id'] ?? '';
        if (empty($new_leader_id)) {
            header("Location: dashboard.php?status=error&msg=" . urlencode("Calon Ketua baru tidak boleh kosong."));
            exit;
        }

        // Pastikan calon ketua baru adalah anggota dari kelompok ini
        $stmt_check = $pdo->prepare("SELECT group_id FROM users WHERE id = ?");
        $stmt_check->execute([$new_leader_id]);
        $member_group_id = $stmt_check->fetchColumn();

        if ($member_group_id != $group['id']) {
            header("Location: dashboard.php?status=error&msg=" . urlencode("Calon Ketua baru harus merupakan anggota kelompok Anda."));
            exit;
        }

        try {
            $pdo->beginTransaction();

            // Update kelompok set leader_id
            $stmt_update = $pdo->prepare("UPDATE groups SET leader_id = ? WHERE id = ?");
            $stmt_update->execute([$new_leader_id, $group['id']]);

            $pdo->commit();
            header("Location: dashboard.php?status=success&msg=" . urlencode("Jabatan Ketua berhasil diserahkan. Anda sekarang menjadi Anggota kelompok!"));
            exit;
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            header("Location: dashboard.php?status=error&msg=" . urlencode("Gagal mentransfer kepemimpinan: " . $e->getMessage()));
            exit;
        }
    }
}

// Default redirect jika tidak ada aksi yang cocok
header("Location: dashboard.php");
exit;
