<?php
require_once __DIR__ . '/auth_helper.php';

// Proteksi halaman: Izinkan Ketua Tim (leader) dan Anggota (member)
protect_page(['leader', 'member']);

$user = get_current_user_info();

// Cek kepemimpinan secara dinamis
if (!is_group_leader($pdo, $user['id'])) {
    header("Location: dashboard.php?status=error&msg=" . urlencode("Akses ditolak. Anda bukan Ketua Kelompok."));
    exit;
}

$action = $_GET['action'] ?? '';

if ($action === 'create') {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $title = trim(htmlspecialchars($_POST['title'] ?? ''));
        $description = trim(htmlspecialchars($_POST['description'] ?? ''));
        $deadline = $_POST['deadline'] ?? '';
        $priority = $_POST['priority'] ?? 'medium';
        $assigned_role = $_POST['assigned_role'] ?? 'member';
        $assigned_to = $_POST['assigned_to'] ?? '';
        $status = $_POST['status'] ?? 'belum_mulai';

        if (empty($title) || empty($deadline) || empty($assigned_to)) {
            header("Location: dashboard.php?status=error&msg=Judul, deadline, dan personil harus diisi.");
            exit;
        }

        // Ambil kelompok leader
        $leader_group = get_user_group($pdo, $user['id']);
        if (!$leader_group) {
            header("Location: dashboard.php?status=error&msg=Anda harus membuat kelompok terlebih dahulu.");
            exit;
        }

        try {
            // Masukkan tugas baru dengan group_id
            $stmt = $pdo->prepare("INSERT INTO tasks (title, description, deadline, priority, status, assigned_to, assigned_role, created_by, group_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->execute([
                $title,
                $description,
                $deadline,
                $priority,
                $status,
                $assigned_to,
                $assigned_role,
                $user['id'],
                $leader_group['id']
            ]);

            header("Location: dashboard.php?status=success&msg=Tugas baru berhasil dibuat!");
            exit;
        } catch (PDOException $e) {
            header("Location: dashboard.php?status=error&msg=Gagal membuat tugas: " . urlencode($e->getMessage()));
            exit;
        }
    }
}

if ($action === 'edit') {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $id = $_POST['id'] ?? '';
        $title = trim(htmlspecialchars($_POST['title'] ?? ''));
        $description = trim(htmlspecialchars($_POST['description'] ?? ''));
        $deadline = $_POST['deadline'] ?? '';
        $priority = $_POST['priority'] ?? 'medium';
        $assigned_role = $_POST['assigned_role'] ?? 'member';
        $assigned_to = $_POST['assigned_to'] ?? '';
        $status = $_POST['status'] ?? 'belum_mulai';

        if (empty($id) || empty($title) || empty($deadline) || empty($assigned_to)) {
            header("Location: dashboard.php?status=error&msg=Parameter edit tugas tidak lengkap.");
            exit;
        }

        $leader_group = get_user_group($pdo, $user['id']);
        if (!$leader_group) {
            header("Location: dashboard.php?status=error&msg=Akses ditolak.");
            exit;
        }

        // Cek kepemilikan kelompok untuk tugas ini
        $stmt_check = $pdo->prepare("SELECT group_id FROM tasks WHERE id = ?");
        $stmt_check->execute([$id]);
        $task_group_id = $stmt_check->fetchColumn();

        if ($task_group_id != $leader_group['id']) {
            header("Location: dashboard.php?status=error&msg=Anda tidak memiliki wewenang untuk mengedit tugas ini.");
            exit;
        }

        try {
            $stmt = $pdo->prepare("UPDATE tasks SET title = ?, description = ?, deadline = ?, priority = ?, status = ?, assigned_to = ?, assigned_role = ? WHERE id = ?");
            $stmt->execute([
                $title,
                $description,
                $deadline,
                $priority,
                $status,
                $assigned_to,
                $assigned_role,
                $id
            ]);

            header("Location: task-detail.php?id=$id&status=success&msg=Tugas berhasil diperbarui!");
            exit;
        } catch (PDOException $e) {
            header("Location: task-detail.php?id=$id&status=error&msg=Gagal memperbarui tugas: " . urlencode($e->getMessage()));
            exit;
        }
    }
}

if ($action === 'delete') {
    $id = $_GET['id'] ?? '';

    if (empty($id)) {
        header("Location: dashboard.php?status=error&msg=ID tugas tidak valid.");
        exit;
    }

    $leader_group = get_user_group($pdo, $user['id']);
    if (!$leader_group) {
        header("Location: dashboard.php?status=error&msg=Akses ditolak.");
        exit;
    }

    // Cek kepemilikan kelompok untuk tugas ini
    $stmt_check = $pdo->prepare("SELECT group_id FROM tasks WHERE id = ?");
    $stmt_check->execute([$id]);
    $task_group_id = $stmt_check->fetchColumn();

    if ($task_group_id != $leader_group['id']) {
        header("Location: dashboard.php?status=error&msg=Anda tidak memiliki wewenang untuk menghapus tugas ini.");
        exit;
    }

    try {
        // Hapus tugas
        $stmt = $pdo->prepare("DELETE FROM tasks WHERE id = ?");
        $stmt->execute([$id]);

        header("Location: dashboard.php?status=success&msg=Tugas berhasil dihapus.");
        exit;
    } catch (PDOException $e) {
        header("Location: dashboard.php?status=error&msg=Gagal menghapus tugas: " . urlencode($e->getMessage()));
        exit;
    }
}

// Jika tidak ada aksi yang cocok, kembalikan ke dashboard
header("Location: dashboard.php");
exit;
