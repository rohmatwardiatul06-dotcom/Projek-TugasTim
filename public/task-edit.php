<?php
require_once __DIR__ . '/auth_helper.php';

// Proteksi halaman: Hanya Ketua Tim yang boleh mengedit tugas
protect_page(['leader']);

$user = get_current_user_info();
$id = $_GET['id'] ?? '';

if (empty($id)) {
    header("Location: dashboard.php?status=error&msg=ID tugas tidak ditentukan.");
    exit;
}

try {
    // Ambil kelompok leader
    $leader_group = get_user_group($pdo, $user['id']);
    if (!$leader_group) {
        header("Location: dashboard.php?status=error&msg=Anda harus membuat kelompok terlebih dahulu.");
        exit;
    }

    // Ambil data tugas terkait
    $stmt = $pdo->prepare("SELECT * FROM tasks WHERE id = ?");
    $stmt->execute([$id]);
    $task = $stmt->fetch();
    
    if (!$task) {
        header("Location: dashboard.php?status=error&msg=Tugas tidak ditemukan.");
        exit;
    }

    // Pastikan tugas ini milik kelompok leader
    if ($task['group_id'] != $leader_group['id']) {
        header("Location: dashboard.php?status=error&msg=Anda tidak memiliki wewenang untuk mengedit tugas ini.");
        exit;
    }

    // Ambil data anggota & ketua tim untuk kelompok yang sama untuk dropdown
    $stmt_users = $pdo->prepare("SELECT id, username, role FROM users WHERE role IN ('leader', 'member') AND group_id = ? ORDER BY username ASC");
    $stmt_users->execute([$leader_group['id']]);
    $team_members = $stmt_users->fetchAll();
} catch (PDOException $e) {
    die("Kesalahan database: " . $e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Tugas - WorkTim</title>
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
                <a href="dashboard.php" class="px-4 py-2 rounded-xl glass hover:bg-white/5 border-slate-700/80 text-xs font-semibold text-slate-300">Kembali ke Papan</a>
            </div>
        </div>
    </header>

    <!-- Main Form Section -->
    <main class="max-w-2xl w-full mx-auto px-6 py-12 flex-grow z-10 relative">
        <div class="glass-dark p-8 rounded-3xl border border-white/10 shadow-2xl">
            <h2 class="text-3xl font-extrabold mb-2 bg-gradient-to-r from-white to-indigo-300 bg-clip-text text-transparent">Edit Detail Tugas</h2>
            <p class="text-xs text-slate-400 mb-8">Ubah parameter tugas, status pengerjaan, atau personil yang bertanggung jawab.</p>

            <form method="POST" action="task-action.php?action=edit" class="space-y-6">
                <!-- ID Tugas (Hidden) -->
                <input type="hidden" name="id" value="<?= $task['id'] ?>">

                <!-- Judul -->
                <div>
                    <label for="title" class="block text-xs font-semibold text-slate-300 uppercase tracking-wider mb-2">Judul Tugas</label>
                    <input type="text" name="title" id="title" value="<?= htmlspecialchars($task['title']) ?>" required
                           class="w-full px-4 py-3.5 rounded-xl bg-slate-900 border border-slate-750 text-white placeholder-slate-500 focus:outline-none focus:border-indigo-500 text-sm"
                           placeholder="Masukkan judul tugas...">
                </div>

                <!-- Deskripsi -->
                <div>
                    <label for="description" class="block text-xs font-semibold text-slate-300 uppercase tracking-wider mb-2">Deskripsi Tugas</label>
                    <textarea name="description" id="description" rows="4" required
                              class="w-full px-4 py-3.5 rounded-xl bg-slate-900 border border-slate-750 text-white placeholder-slate-500 focus:outline-none focus:border-indigo-500 text-sm"
                              placeholder="Detail pengerjaan..."><?= htmlspecialchars($task['description']) ?></textarea>
                </div>

                <!-- Grid: Deadline, Prioritas, Status -->
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <!-- Deadline -->
                    <div>
                        <label for="deadline" class="block text-xs font-semibold text-slate-300 uppercase tracking-wider mb-2">Deadline</label>
                        <input type="date" name="deadline" id="deadline" value="<?= $task['deadline'] ?>" required
                               class="w-full px-4 py-3 rounded-xl bg-slate-900 border border-slate-750 text-white focus:outline-none focus:border-indigo-500 text-sm">
                    </div>

                    <!-- Prioritas -->
                    <div>
                        <label for="priority" class="block text-xs font-semibold text-slate-300 uppercase tracking-wider mb-2">Prioritas</label>
                        <div class="relative">
                            <select name="priority" id="priority" required
                                    class="w-full px-4 py-3 rounded-xl bg-slate-900 border border-slate-750 text-white focus:outline-none focus:border-indigo-500 text-sm appearance-none cursor-pointer">
                                <option value="low" <?= $task['priority'] === 'low' ? 'selected' : '' ?>>Rendah (Low)</option>
                                <option value="medium" <?= $task['priority'] === 'medium' ? 'selected' : '' ?>>Sedang (Medium)</option>
                                <option value="high" <?= $task['priority'] === 'high' ? 'selected' : '' ?>>Tinggi (High)</option>
                            </select>
                            <div class="pointer-events-none absolute inset-y-0 right-0 flex items-center px-4 text-slate-400">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path></svg>
                            </div>
                        </div>
                    </div>

                    <!-- Status -->
                    <div>
                        <label for="status" class="block text-xs font-semibold text-slate-300 uppercase tracking-wider mb-2">Status Tugas</label>
                        <div class="relative">
                            <select name="status" id="status" required
                                    class="w-full px-4 py-3 rounded-xl bg-slate-900 border border-slate-750 text-white focus:outline-none focus:border-indigo-500 text-sm appearance-none cursor-pointer">
                                <option value="belum_mulai" <?= $task['status'] === 'belum_mulai' ? 'selected' : '' ?>>Belum Mulai</option>
                                <option value="sedang_dikerjakan" <?= $task['status'] === 'sedang_dikerjakan' ? 'selected' : '' ?>>Sedang Dikerjakan</option>
                                <option value="uji_peninjauan" <?= $task['status'] === 'uji_peninjauan' ? 'selected' : '' ?>>Uji Peninjauan</option>
                                <option value="selesai" <?= $task['status'] === 'selesai' ? 'selected' : '' ?>>Selesai</option>
                            </select>
                            <div class="pointer-events-none absolute inset-y-0 right-0 flex items-center px-4 text-slate-400">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path></svg>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Peran Pelaksana Tugas -->
                <div>
                    <label class="block text-xs font-semibold text-slate-300 uppercase tracking-wider mb-2">Peran Pelaksana Tugas</label>
                    <div class="grid grid-cols-2 gap-3">
                        <label class="flex items-center gap-3 p-3.5 rounded-xl border cursor-pointer transition-colors <?= $task['assigned_role'] === 'leader' ? 'border-indigo-500/50 bg-slate-900' : 'border-slate-700 bg-slate-900/60' ?>">
                            <input type="radio" name="assigned_role" value="leader" <?= $task['assigned_role'] === 'leader' ? 'checked' : '' ?> required class="text-indigo-600 focus:ring-0">
                            <span class="text-xs font-bold text-slate-300">Ketua Tim</span>
                        </label>
                        <label class="flex items-center gap-3 p-3.5 rounded-xl border cursor-pointer transition-colors <?= $task['assigned_role'] === 'member' ? 'border-indigo-500/50 bg-slate-900' : 'border-slate-700 bg-slate-900/60' ?>">
                            <input type="radio" name="assigned_role" value="member" <?= $task['assigned_role'] === 'member' ? 'checked' : '' ?> required class="text-indigo-600 focus:ring-0">
                            <span class="text-xs font-bold text-slate-300">Anggota</span>
                        </label>
                    </div>
                </div>

                <!-- Penugasan Anggota -->
                <div>
                    <label for="assigned_to" class="block text-xs font-semibold text-slate-300 uppercase tracking-wider mb-2">Pilih Personil Tim</label>
                    <div class="relative">
                        <select name="assigned_to" id="assigned_to" required
                                class="w-full px-4 py-3.5 rounded-xl bg-slate-900 border border-slate-750 text-white focus:outline-none focus:border-indigo-500 text-sm appearance-none cursor-pointer">
                            <option value="">-- Pilih Anggota / Ketua Tim --</option>
                            <?php foreach ($team_members as $member): ?>
                                <option value="<?= $member['id'] ?>" <?= $task['assigned_to'] == $member['id'] ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($member['username']) ?> (<?= $member['role'] === 'leader' ? 'Ketua Tim' : 'Anggota' ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <div class="pointer-events-none absolute inset-y-0 right-0 flex items-center px-4 text-slate-400">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path></svg>
                        </div>
                    </div>
                </div>

                <!-- Tombol Submit -->
                <div class="pt-4 flex gap-4">
                    <a href="task-detail.php?id=<?= $task['id'] ?>"
                       class="w-1/2 py-3.5 rounded-xl glass hover:bg-white/5 text-slate-300 font-semibold transition-all text-center text-sm">
                        Batal
                    </a>
                    <button type="submit"
                            class="w-1/2 py-3.5 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white font-semibold transition-all shadow-lg shadow-indigo-600/20 text-sm">
                        Simpan Perubahan
                    </button>
                </div>
            </form>
        </div>
    </main>

    <!-- Footer -->
    <footer class="w-full max-w-7xl mx-auto px-6 py-6 border-t border-slate-800/60 text-center text-xs text-slate-500 z-10 relative">
        <p>&copy; <?= date('Y') ?> WorkTim. Dibuat dengan antarmuka PHP & Tailwind CSS modern.</p>
    </footer>

</body>
</html>
