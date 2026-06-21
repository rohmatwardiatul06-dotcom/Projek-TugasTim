<?php
require_once __DIR__ . '/auth_helper.php';

// Proteksi halaman: Harus login
protect_page();

$user = get_current_user_info();
$task_id = $_GET['id'] ?? '';

if (empty($task_id)) {
    header("Location: dashboard.php?status=error&msg=ID tugas tidak valid.");
    exit;
}

$error_msg = '';
$success_msg = '';

if (isset($_GET['status']) && $_GET['status'] === 'success') {
    $success_msg = htmlspecialchars($_GET['msg'] ?? 'Aksi berhasil dilakukan.');
}
if (isset($_GET['status']) && $_GET['status'] === 'error') {
    $error_msg = htmlspecialchars($_GET['msg'] ?? 'Terjadi kesalahan.');
}

// Ambil data tugas
try {
    $stmt = $pdo->prepare("SELECT t.*, u.username as assignee_name, creator.username as creator_name, g.leader_id as group_leader_id
                            FROM tasks t 
                            LEFT JOIN users u ON t.assigned_to = u.id
                            LEFT JOIN users creator ON t.created_by = creator.id
                            LEFT JOIN groups g ON t.group_id = g.id
                            WHERE t.id = ?");
    $stmt->execute([$task_id]);
    $task = $stmt->fetch();

    if (!$task) {
        header("Location: dashboard.php?status=error&msg=Tugas tidak ditemukan.");
        exit;
    }

    // Cek hak akses kelompok (kecuali untuk admin)
    if ($user['role'] !== 'admin') {
        $user_group = get_user_group($pdo, $user['id']);
        if (!$user_group || $task['group_id'] != $user_group['id']) {
            header("Location: dashboard.php?status=error&msg=Anda tidak memiliki wewenang untuk melihat detail tugas dari kelompok lain.");
            exit;
        }
    }

    // Ambil histori dokumentasi/bukti tugas
    $stmt_docs = $pdo->prepare("SELECT d.*, u.username, u.role FROM task_docs d 
                                 JOIN users u ON d.user_id = u.id 
                                 WHERE d.task_id = ? 
                                 ORDER BY d.created_at DESC");
    $stmt_docs->execute([$task_id]);
    $task_docs = $stmt_docs->fetchAll();
} catch (PDOException $e) {
    die("Kesalahan database: " . $e->getMessage());
}

// Cek hak akses untuk perbarui status tugas
// Anggota yang ditugaskan ATAU Ketua Tim boleh memperbarui
$is_assigned = ($task['assigned_to'] == $user['id']);
$is_leader = is_group_leader($pdo, $user['id']);
$can_update_status = ($is_assigned || $is_leader);

// Proses Update Status & Unggah Bukti
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_status'])) {
    if (!$can_update_status) {
        $error_msg = "Anda tidak memiliki wewenang untuk memperbarui tugas ini.";
    } else {
        $new_status = $_POST['status'] ?? '';
        $notes = trim(htmlspecialchars($_POST['notes'] ?? ''));

        if (empty($new_status) || empty($notes)) {
            $error_msg = "Status baru dan catatan kemajuan/bukti pengerjaan wajib diisi.";
        } else {
            $file_path = null;

            // Proses Upload File
            if (isset($_FILES['proof_file']) && $_FILES['proof_file']['error'] === UPLOAD_ERR_OK) {
                $file_tmp = $_FILES['proof_file']['tmp_name'];
                $file_name = basename($_FILES['proof_file']['name']);
                $file_size = $_FILES['proof_file']['size'];
                $file_ext = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));

                $allowed_ext = ['png', 'jpg', 'jpeg', 'pdf', 'zip', 'doc', 'docx', 'txt'];

                if (in_array($file_ext, $allowed_ext)) {
                    if ($file_size <= 5 * 1024 * 1024) { // Limit 5MB
                        $new_file_name = uniqid('proof_', true) . '.' . $file_ext;
                        $dest_dir = __DIR__ . '/uploads';

                        // Buat folder jika belum ada
                        if (!file_exists($dest_dir)) {
                            mkdir($dest_dir, 0777, true);
                        }

                        $dest = $dest_dir . '/' . $new_file_name;

                        if (move_uploaded_file($file_tmp, $dest)) {
                            $file_path = 'uploads/' . $new_file_name;
                        } else {
                            $error_msg = "Gagal mengunggah file bukti ke server.";
                        }
                    } else {
                        $error_msg = "Ukuran file terlalu besar. Maksimum adalah 5MB.";
                    }
                } else {
                    $error_msg = "Format file tidak didukung. Gunakan JPG, PNG, PDF, atau ZIP.";
                }
            }

            // Jika tidak ada error upload, lakukan update
            if (empty($error_msg)) {
                try {
                    $pdo->beginTransaction();

                    // 1. Update status tugas
                    $stmt_update = $pdo->prepare("UPDATE tasks SET status = ? WHERE id = ?");
                    $stmt_update->execute([$new_status, $task_id]);

                    // 2. Tambahkan riwayat dokumentasi
                    $stmt_insert_doc = $pdo->prepare("INSERT INTO task_docs (task_id, user_id, status_at, notes, file_path) VALUES (?, ?, ?, ?, ?)");
                    $stmt_insert_doc->execute([
                        $task_id,
                        $user['id'],
                        $new_status,
                        $notes,
                        $file_path
                    ]);

                    $pdo->commit();
                    header("Location: task-detail.php?id=$task_id&status=success&msg=Progres dan bukti kerja berhasil diperbarui!");
                    exit;
                } catch (PDOException $e) {
                    $pdo->rollBack();
                    $error_msg = "Gagal memperbarui progres tugas: " . $e->getMessage();
                }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Detail Tugas - WorkTim</title>
    <!-- Google Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700;800&family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <!-- Tailwind CSS -->
    <link rel="stylesheet" href="css/style.css">
    <link rel="icon" type="image/svg+xml" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='%236366f1'><path d='M19 3H5c-1.1 0-2 .9-2 2v14c0 1.1.9 2 2 2h14c1.1 0 2-.9 2-2V5c0-1.1-.9-2-2-2zm-9 14l-5-5 1.41-1.41L10 14.17l7.59-7.59L19 8l-9 9z'/></svg>">
</head>

<body class="bg-gradient-to-tr from-slate-950 via-slate-900 to-indigo-950 text-slate-100 min-h-screen font-sans flex flex-col justify-between overflow-x-hidden relative">

    <!-- Ornamen Latar Belakang -->
    <div class="absolute top-[10%] left-[-15%] w-[400px] h-[400px] rounded-full bg-indigo-600/5 blur-[100px] pointer-events-none"></div>
    <div class="absolute bottom-[20%] right-[-10%] w-[400px] h-[400px] rounded-full bg-violet-600/5 blur-[100px] pointer-events-none"></div>

    <!-- Header Navbar -->
    <header class="w-full border-b border-slate-800/80 bg-slate-900/50 backdrop-blur-md sticky top-0 z-40">
        <div class="max-w-7xl mx-auto px-6 py-4 flex items-center justify-between">
            <div class="flex items-center gap-8">
                <a href="index.php" class="flex items-center gap-3 group">
                    <div class="w-9 h-9 rounded-xl bg-gradient-to-tr from-indigo-500 to-violet-500 flex items-center justify-center shadow-lg shadow-indigo-500/20 group-hover:scale-105 transition-transform duration-300">
                        <svg class="w-4.5 h-4.5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4"></path>
                        </svg>
                    </div>
                    <span class="text-xl font-extrabold tracking-tight bg-gradient-to-r from-white to-indigo-300 bg-clip-text text-transparent">WorkTim</span>
                </a>
            </div>

            <!-- Profile Info -->
            <div class="flex items-center gap-4">
                <span class="text-sm text-slate-300 font-medium">Masuk sebagai: <strong class="text-indigo-400"><?= htmlspecialchars($user['username']) ?></strong></span>
                <a href="dashboard.php" class="px-4 py-2 rounded-xl glass hover:bg-white/5 border-slate-700/80 text-xs font-semibold text-slate-300 flex items-center gap-1.5">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"></path>
                    </svg>
                    Papan Kanban
                </a>
            </div>
        </div>
    </header>

    <!-- Main Container -->
    <main class="max-w-7xl w-full mx-auto px-6 py-8 flex-grow z-10 relative">

        <!-- Back Link & Action Buttons -->
        <div class="flex flex-wrap items-center justify-between gap-4 mb-6">
            <a href="dashboard.php" class="text-xs font-bold text-slate-400 hover:text-white transition-colors flex items-center gap-1.5 uppercase tracking-wider">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M15 19l-7-7 7-7"></path>
                </svg>
                Kembali ke Papan
            </a>

            <!-- Tombol Edit/Delete Khusus Ketua Tim -->
            <?php if ($is_leader): ?>
                <div class="flex items-center gap-3">
                    <a href="task-edit.php?id=<?= $task['id'] ?>"
                        class="px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white text-xs font-semibold transition-all flex items-center gap-1.5">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"></path>
                        </svg>
                        Edit Tugas
                    </a>
                    <a href="task-action.php?action=delete&id=<?= $task['id'] ?>"
                        onclick="return confirm('Apakah Anda yakin ingin menghapus tugas ini?')"
                        class="px-4 py-2 rounded-xl bg-rose-500/10 hover:bg-rose-500/25 border border-rose-500/30 text-rose-300 text-xs font-semibold transition-all flex items-center gap-1.5">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path>
                        </svg>
                        Hapus Tugas
                    </a>
                </div>
            <?php endif; ?>
        </div>

        <!-- Alert Notification -->
        <?php if (!empty($success_msg)): ?>
            <div class="mb-6 p-4 rounded-xl bg-emerald-500/10 border border-emerald-500/20 text-emerald-300 text-sm flex items-start gap-2">
                <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                </svg>
                <span><?= $success_msg ?></span>
            </div>
        <?php endif; ?>

        <?php if (!empty($error_msg)): ?>
            <div class="mb-6 p-4 rounded-xl bg-rose-500/10 border border-rose-500/20 text-rose-300 text-sm flex items-start gap-2">
                <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path>
                </svg>
                <span><?= $error_msg ?></span>
            </div>
        <?php endif; ?>

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-8 items-start">

            <!-- KOLOM KIRI: Detail Tugas -->
            <div class="lg:col-span-2 space-y-6">

                <!-- Detail Card -->
                <div class="glass-dark p-6 sm:p-8 rounded-3xl border border-white/10 shadow-xl">
                    <div class="flex flex-wrap items-center justify-between gap-4 mb-6">
                        <!-- Prioritas Badge -->
                        <?php
                        $priority_color = 'bg-slate-800 text-slate-300 border-slate-700';
                        if ($task['priority'] === 'medium') $priority_color = 'bg-amber-500/10 text-amber-300 border-amber-500/20';
                        if ($task['priority'] === 'high') $priority_color = 'bg-rose-500/10 text-rose-300 border-rose-500/20';
                        ?>
                        <span class="text-xs px-3 py-1 rounded-md border font-semibold uppercase tracking-wider <?= $priority_color ?>">
                            Prioritas: <?= ucfirst($task['priority']) ?>
                        </span>

                        <!-- Status Badge -->
                        <?php
                        $status_colors = [
                            'belum_mulai' => 'bg-slate-800 text-slate-400 border-slate-700',
                            'sedang_dikerjakan' => 'bg-indigo-500/10 text-indigo-300 border-indigo-500/20',
                            'uji_peninjauan' => 'bg-amber-500/10 text-amber-300 border-amber-500/20',
                            'selesai' => 'bg-emerald-500/10 text-emerald-300 border-emerald-500/20'
                        ];
                        $status_names = [
                            'belum_mulai' => 'Belum Mulai',
                            'sedang_dikerjakan' => 'Sedang Dikerjakan',
                            'uji_peninjauan' => 'Uji Peninjauan',
                            'selesai' => 'Selesai'
                        ];
                        $status_class = $status_colors[$task['status']] ?? 'bg-slate-800 text-slate-400 border-slate-700';
                        $status_text = $status_names[$task['status']] ?? 'Unknown';
                        ?>
                        <span class="text-xs px-3 py-1 rounded-md border font-semibold uppercase tracking-wider <?= $status_class ?>">
                            Status: <?= $status_text ?>
                        </span>
                    </div>

                    <!-- Judul Tugas -->
                    <h2 class="text-2xl sm:text-3xl font-extrabold text-white mb-4 leading-tight">
                        <?= htmlspecialchars($task['title']) ?>
                    </h2>

                    <!-- Deskripsi -->
                    <div class="mb-8">
                        <h4 class="text-xs font-semibold text-slate-400 uppercase tracking-wider mb-2">Deskripsi Tugas</h4>
                        <div class="text-sm text-slate-300 leading-relaxed bg-slate-900/50 p-4 rounded-2xl border border-slate-800">
                            <?= nl2br(htmlspecialchars($task['description'])) ?>
                        </div>
                    </div>

                    <!-- Detail Metadata (Assignee, Creator, Deadline) -->
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-6 pt-6 border-t border-slate-800/80 text-xs">
                        <div>
                            <span class="block text-slate-500 mb-1">DITUGASKAN KEPADA</span>
                            <div class="flex items-center gap-2">
                                <div class="w-6 h-6 rounded-full bg-indigo-500/20 text-indigo-300 flex items-center justify-center font-bold uppercase">
                                    <?= substr($task['assignee_name'] ?? 'U', 0, 1) ?>
                                </div>
                                <div>
                                    <span class="block font-semibold text-white"><?= htmlspecialchars($task['assignee_name'] ?? 'Belum Ditugaskan') ?></span>
                                    <span class="text-[10px] text-slate-400 capitalize"><?= $task['assigned_to'] == $task['group_leader_id'] ? 'Ketua Kelompok' : 'Anggota' ?></span>
                                </div>
                            </div>
                        </div>

                        <div>
                            <span class="block text-slate-500 mb-1">BATAS WAKTU (DEADLINE)</span>
                            <div class="flex items-center gap-2">
                                <svg class="w-5 h-5 text-indigo-400" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path>
                                </svg>
                                <span class="font-semibold text-white"><?= date('d F Y', strtotime($task['deadline'])) ?></span>
                            </div>
                        </div>

                        <div>
                            <span class="block text-slate-500 mb-1">DIBUAT OLEH</span>
                            <div class="flex items-center gap-2">
                                <div class="w-6 h-6 rounded-full bg-slate-800 text-slate-400 flex items-center justify-center font-bold uppercase">
                                    <?= substr($task['creator_name'] ?? 'S', 0, 1) ?>
                                </div>
                                <div>
                                    <span class="block font-semibold text-white"><?= htmlspecialchars($task['creator_name'] ?? 'Sistem') ?></span>
                                    <span class="text-[10px] text-slate-400"><?= date('d/m/Y H:i', strtotime($task['created_at'])) ?></span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Histori / Timeline Dokumentasi & Bukti Pengerjaan -->
                <div class="glass-dark p-6 sm:p-8 rounded-3xl border border-white/10 shadow-xl">
                    <h3 class="text-lg font-bold mb-6 text-white flex items-center gap-2">
                        <svg class="w-5 h-5 text-indigo-400" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                        </svg>
                        Riwayat Kemajuan & Bukti Kerja
                    </h3>

                    <?php if (empty($task_docs)): ?>
                        <div class="text-center py-12 text-sm text-slate-500 border border-dashed border-slate-800 rounded-2xl">
                            Belum ada bukti dokumentasi atau catatan kemajuan yang diunggah untuk tugas ini.
                        </div>
                    <?php else: ?>
                        <!-- Timeline Container -->
                        <div class="relative pl-6 border-l border-slate-800 space-y-8 ml-3">
                            <?php foreach ($task_docs as $doc): ?>
                                <div class="relative">
                                    <!-- Bulatan Dot Status -->
                                    <?php
                                    $dot_colors = [
                                        'belum_mulai' => 'bg-slate-500 ring-slate-900',
                                        'sedang_dikerjakan' => 'bg-indigo-500 ring-indigo-950',
                                        'uji_peninjauan' => 'bg-amber-500 ring-amber-950',
                                        'selesai' => 'bg-emerald-500 ring-emerald-950'
                                    ];
                                    $dot_color = $dot_colors[$doc['status_at']] ?? 'bg-slate-500 ring-slate-900';
                                    ?>
                                    <span class="absolute left-[-31px] top-1.5 w-3 h-3 rounded-full ring-4 <?= $dot_color ?>"></span>

                                    <!-- Konten Histori -->
                                    <div class="glass-card p-4 sm:p-5 rounded-2xl border border-slate-800">
                                        <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
                                            <div class="flex items-center gap-2">
                                                <span class="text-xs font-semibold text-white"><?= htmlspecialchars($doc['username']) ?></span>
                                                <span class="text-[10px] px-1.5 py-0.5 rounded bg-slate-900 border border-slate-800 text-slate-400 capitalize">
                                                    <?= $doc['user_id'] == $task['group_leader_id'] ? 'Ketua Kelompok' : 'Anggota' ?>
                                                </span>
                                            </div>
                                            <span class="text-[10px] text-slate-500"><?= date('d M Y - H:i', strtotime($doc['created_at'])) ?></span>
                                        </div>

                                        <!-- Badge Perubahan Status -->
                                        <div class="mb-3">
                                            <span class="text-[10px] px-2.5 py-0.5 rounded-md border font-semibold uppercase tracking-wide <?= $status_colors[$doc['status_at']] ?? 'bg-slate-800' ?>">
                                                Ke: <?= $status_names[$doc['status_at']] ?? $doc['status_at'] ?>
                                            </span>
                                        </div>

                                        <!-- Catatan -->
                                        <p class="text-xs text-slate-300 leading-relaxed mb-4">
                                            <?= nl2br(htmlspecialchars($doc['notes'])) ?>
                                        </p>

                                        <!-- File Lampiran Bukti jika ada -->
                                        <?php if (!empty($doc['file_path'])): ?>
                                            <div class="pt-3 border-t border-slate-800/80">
                                                <h5 class="text-[10px] font-semibold text-slate-500 uppercase tracking-wider mb-2">Lampiran Bukti</h5>

                                                <?php
                                                $ext = strtolower(pathinfo($doc['file_path'], PATHINFO_EXTENSION));
                                                if (in_array($ext, ['png', 'jpg', 'jpeg'])):
                                                ?>
                                                    <!-- Thumbnail Gambar Bukti -->
                                                    <div class="max-w-xs rounded-xl overflow-hidden border border-slate-800 bg-slate-950 p-1 mb-2">
                                                        <img src="<?= htmlspecialchars($doc['file_path']) ?>" alt="Bukti Kerja" class="w-full h-auto rounded-lg object-cover max-h-48 hover:opacity-90 transition-opacity cursor-pointer" onclick="window.open(this.src)">
                                                    </div>
                                                <?php endif; ?>

                                                <a href="<?= htmlspecialchars($doc['file_path']) ?>" target="_blank"
                                                    class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-slate-850 hover:bg-slate-800 border border-slate-750 text-[10px] font-bold text-slate-200 transition-colors">
                                                    <svg class="w-3.5 h-3.5 text-indigo-400" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"></path>
                                                    </svg>
                                                    Unduh / Lihat Berkas (<?= strtoupper($ext) ?>)
                                                </a>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>

            </div>

            <!-- KOLOM KANAN: Update Status & Unggah Bukti -->
            <div class="space-y-6">

                <?php if ($can_update_status): ?>
                    <div class="glass-dark p-6 rounded-3xl border border-white/10 shadow-xl sticky top-24">
                        <h3 class="text-lg font-bold mb-2 text-white">Perbarui Progres Tugas</h3>
                        <p class="text-xs text-slate-400 mb-6">Laporkan progres terbaru pengerjaan tugas ini dengan menyertakan bukti pengerjaan.</p>

                        <form method="POST" action="task-detail.php?id=<?= $task['id'] ?>" enctype="multipart/form-data" class="space-y-4">
                            <!-- Dropdown Status Baru -->
                            <div>
                                <label for="status" class="block text-xs font-semibold text-slate-300 uppercase tracking-wider mb-2">Pilih Status Baru</label>
                                <div class="relative">
                                    <select name="status" id="status" required
                                        class="w-full px-4 py-3 rounded-xl bg-slate-900 border border-slate-700 text-white focus:outline-none focus:border-indigo-500 text-sm appearance-none cursor-pointer">
                                        <option value="belum_mulai" <?= $task['status'] === 'belum_mulai' ? 'selected' : '' ?>>Belum Mulai</option>
                                        <option value="sedang_dikerjakan" <?= $task['status'] === 'sedang_dikerjakan' ? 'selected' : '' ?>>Sedang Dikerjakan</option>
                                        <option value="uji_peninjauan" <?= $task['status'] === 'uji_peninjauan' ? 'selected' : '' ?>>Uji Peninjauan</option>
                                        <option value="selesai" <?= $task['status'] === 'selesai' ? 'selected' : '' ?>>Selesai</option>
                                    </select>
                                    <div class="pointer-events-none absolute inset-y-0 right-0 flex items-center px-4 text-slate-400">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                                        </svg>
                                    </div>
                                </div>
                            </div>

                            <!-- Catatan Kemajuan / Keterangan Bukti -->
                            <div>
                                <label for="notes" class="block text-xs font-semibold text-slate-300 uppercase tracking-wider mb-2">Catatan Kemajuan / Dokumentasi</label>
                                <textarea name="notes" id="notes" rows="4" required
                                    class="w-full px-4 py-3 rounded-xl bg-slate-900 border border-slate-700 text-white placeholder-slate-500 focus:outline-none focus:border-indigo-500 text-xs leading-relaxed"
                                    placeholder="Jelaskan apa saja yang telah dikerjakan pada progres ini..."></textarea>
                            </div>

                            <!-- Berkas Bukti (Screenshot / ZIP / PDF) -->
                            <div>
                                <label for="proof_file" class="block text-xs font-semibold text-slate-300 uppercase tracking-wider mb-2">Unggah File Bukti (Opsional)</label>
                                <input type="file" name="proof_file" id="proof_file"
                                    class="w-full text-xs text-slate-400 file:mr-4 file:py-2.5 file:px-4 file:rounded-xl file:border-0 file:text-xs file:font-semibold file:bg-indigo-600 file:text-white hover:file:bg-indigo-500 file:cursor-pointer cursor-pointer bg-slate-900 border border-slate-700 p-2 rounded-xl">
                                <p class="text-[10px] text-slate-500 mt-1.5">Mendukung format gambar (JPG/PNG), PDF, atau ZIP. Maksimal 5MB.</p>
                            </div>

                            <button type="submit" name="update_status"
                                class="w-full py-3.5 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white font-semibold transition-all shadow-lg shadow-indigo-600/20 text-xs active:scale-[0.98]">
                                Simpan Progres & Unggah Bukti
                            </button>
                        </form>
                    </div>
                <?php else: ?>
                    <div class="glass-dark p-6 rounded-3xl border border-white/10 shadow-xl text-center">
                        <svg class="w-12 h-12 text-slate-600 mx-auto mb-3" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"></path>
                        </svg>
                        <h4 class="text-sm font-semibold text-slate-300 mb-1">Akses Terkunci</h4>
                        <p class="text-xs text-slate-500">Hanya Ketua Tim atau anggota yang ditugaskan ke tugas ini yang dapat memperbarui progres dan mengunggah bukti.</p>
                    </div>
                <?php endif; ?>

            </div>

        </div>

    </main>

    <!-- Footer -->
    <footer class="w-full max-w-7xl mx-auto px-6 py-6 border-t border-slate-800/60 text-center text-xs text-slate-500 z-10 relative">
        <p>&copy; <?= date('Y') ?> WorkTim. Dibuat dengan antarmuka PHP & Tailwind CSS modern.</p>
    </footer>

</body>

</html>