<?php
require_once __DIR__ . '/auth_helper.php';
$user = get_current_user_info();

$completed_tasks = [];
if ($user) {
    try {
        $is_leader = is_group_leader($pdo, $user['id']);
        if ($is_leader) {
            // Jika Ketua Kelompok: tampilkan semua tugas selesai di dalam kelompoknya
            $stmt = $pdo->prepare("
                SELECT t.*, u.username as assignee_name, g.name as group_name
                FROM tasks t
                LEFT JOIN users u ON t.assigned_to = u.id
                LEFT JOIN groups g ON t.group_id = g.id
                WHERE t.group_id = ? AND t.status = 'selesai'
                ORDER BY t.deadline DESC
            ");
            $stmt->execute([$user['group_id']]);
            $completed_tasks = $stmt->fetchAll();
        } else {
            // Jika Anggota: tampilkan tugas selesai yang ditugaskan ke dirinya
            $stmt = $pdo->prepare("
                SELECT t.*, u.username as assignee_name, g.name as group_name
                FROM tasks t
                LEFT JOIN users u ON t.assigned_to = u.id
                LEFT JOIN groups g ON t.group_id = g.id
                WHERE t.assigned_to = ? AND t.status = 'selesai'
                ORDER BY t.deadline DESC
            ");
            $stmt->execute([$user['id']]);
            $completed_tasks = $stmt->fetchAll();
        }
    } catch (PDOException $e) {
        // Abaikan
    }
}
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>WorkTim - Manajemen Tugas Tim Kanban Modern</title>
    <!-- Google Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700;800&family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <!-- Tailwind CSS -->
    <link rel="stylesheet" href="css/style.css">
    <link rel="icon" type="image/svg+xml" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='%236366f1'><path d='M19 3H5c-1.1 0-2 .9-2 2v14c0 1.1.9 2 2 2h14c1.1 0 2-.9 2-2V5c0-1.1-.9-2-2-2zm-9 14l-5-5 1.41-1.41L10 14.17l7.59-7.59L19 8l-9 9z'/></svg>">
</head>

<body class="bg-gradient-to-tr from-slate-950 via-slate-900 to-indigo-950 text-slate-100 min-h-screen font-sans flex flex-col justify-between overflow-x-hidden relative">

    <!-- Ornamen Latar Belakang (Glowing Circles) -->
    <div class="absolute top-[-20%] left-[-10%] w-[500px] h-[500px] rounded-full bg-indigo-600/10 blur-[120px] pointer-events-none"></div>
    <div class="absolute bottom-[-10%] right-[-5%] w-[600px] h-[600px] rounded-full bg-violet-600/10 blur-[130px] pointer-events-none"></div>

    <!-- Header / Navbar -->
    <header class="w-full max-w-7xl mx-auto px-6 py-5 flex items-center justify-between z-10 relative">
        <a href="index.php" class="flex items-center gap-3 group">
            <div class="w-10 h-10 rounded-xl bg-gradient-to-tr from-indigo-500 to-violet-500 flex items-center justify-center shadow-lg shadow-indigo-500/20 group-hover:scale-105 transition-transform duration-300">
                <svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4"></path>
                </svg>
            </div>
            <span class="text-2xl font-extrabold tracking-tight bg-gradient-to-r from-white via-indigo-200 to-indigo-400 bg-clip-text text-transparent">WorkTim</span>
        </a>

        <div class="flex items-center gap-4">
            <?php if ($user): ?>
                <?php
                $my_group = get_user_group($pdo, $user['id']);
                $is_leader = is_group_leader($pdo, $user['id']);
                $role_txt = $is_leader ? 'Ketua Kelompok' : ($my_group ? 'Anggota' : 'Pengguna');
                ?>
                <span class="text-sm text-slate-400 hidden sm:inline">Halo, <strong class="text-indigo-300"><?= htmlspecialchars($user['username']) ?></strong> (<?= $role_txt ?>)</span>
                <a href="dashboard.php" class="px-5 py-2.5 rounded-xl bg-indigo-600 text-white font-medium hover:bg-indigo-500 active:scale-95 transition-all shadow-md shadow-indigo-600/20 text-sm">Dashboard</a>
            <?php else: ?>
                <a href="login.php" class="px-5 py-2.5 rounded-xl text-slate-300 font-medium hover:text-white hover:bg-white/5 transition-all text-sm">Masuk</a>
                <a href="register.php" class="px-5 py-2.5 rounded-xl bg-indigo-600 text-white font-medium hover:bg-indigo-500 active:scale-95 transition-all shadow-md shadow-indigo-600/20 text-sm">Daftar</a>
            <?php endif; ?>
        </div>
    </header>

    <!-- Hero Section -->
    <main class="flex-grow flex items-center justify-center px-6 py-12 z-10 relative">
        <div class="max-w-4xl w-full text-center">

            <!-- Badge -->
            <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-indigo-500/10 border border-indigo-500/20 text-indigo-300 text-xs font-semibold uppercase tracking-wider mb-6 animate-pulse">
                <span>⚡ Baru: Fitur Bukti Dokumentasi Tugas</span>
            </div>

            <!-- Heading -->
            <h1 class="text-4xl sm:text-6xl font-extrabold tracking-tight leading-tight mb-6 max-w-3xl mx-auto">
                Kelola Tugas Tim Lebih Mudah dengan <span class="bg-gradient-to-r from-indigo-400 via-violet-400 to-indigo-300 bg-clip-text text-transparent">Papan Kanban</span>
            </h1>

            <p class="text-base sm:text-xl text-slate-400 mb-10 max-w-2xl mx-auto leading-relaxed">
                WorkTim membantu tim Anda melacak kemajuan tugas dari awal hingga selesai, lengkap dengan unggahan bukti kerja transparan untuk jaminan kualitas hasil kerja tim.
            </p>

            <!-- Buttons -->
            <div class="flex flex-col sm:flex-row gap-4 justify-center items-center mb-16">
                <?php if ($user): ?>
                    <a href="dashboard.php" class="w-full sm:w-auto px-8 py-4 rounded-2xl bg-indigo-600 hover:bg-indigo-500 text-white font-semibold transition-all shadow-xl shadow-indigo-600/30 active:scale-98 flex items-center justify-center gap-2">
                        Buka Dashboard Tim
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5l7 7m0 0l-7 7m7-7H3"></path>
                        </svg>
                    </a>
                <?php else: ?>
                    <a href="register.php" class="w-full sm:w-auto px-8 py-4 rounded-2xl bg-indigo-600 hover:bg-indigo-500 text-white font-semibold transition-all shadow-xl shadow-indigo-600/30 active:scale-98 flex items-center justify-center gap-2">
                        Mulai Sekarang - Gratis
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5l7 7m0 0l-7 7m7-7H3"></path>
                        </svg>
                    </a>
                    <a href="login.php" class="w-full sm:w-auto px-8 py-4 rounded-2xl glass hover:bg-white/10 text-slate-200 font-semibold transition-all active:scale-98">
                        Masuk ke Akun Anda
                    </a>
                <?php endif; ?>
            </div>

            <!-- Features Grid (Glassmorphism Cards) -->
            <div class="grid grid-cols-1 md:grid-cols-3 gap-6 text-left">
                <!-- Card 1 -->
                <div class="glass-card p-6 rounded-2xl hover:border-indigo-500/30 transition-all duration-300 hover:translate-y-[-4px]">
                    <div class="w-12 h-12 rounded-xl bg-indigo-500/10 text-indigo-400 flex items-center justify-center mb-4">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01"></path>
                        </svg>
                    </div>
                    <h3 class="text-lg font-bold mb-2">Papan Kanban Simpel</h3>
                    <p class="text-sm text-slate-400">Papan visual Trello-like yang dibagi ke dalam 4 alur kerja: Belum Mulai, Sedang Dikerjakan, Uji Peninjauan, dan Selesai.</p>
                </div>
                <!-- Card 2 -->
                <div class="glass-card p-6 rounded-2xl hover:border-indigo-500/30 transition-all duration-300 hover:translate-y-[-4px]">
                    <div class="w-12 h-12 rounded-xl bg-violet-500/10 text-violet-400 flex items-center justify-center mb-4">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"></path>
                        </svg>
                    </div>
                    <h3 class="text-lg font-bold mb-2">Pemisahan Peran Jelas</h3>
                    <p class="text-sm text-slate-400">Akses khusus terpisah untuk Admin (manajemen user), Ketua Tim (tambah/edit tugas), dan Anggota (eksekusi tugas).</p>
                </div>
                <!-- Card 3 -->
                <div class="glass-card p-6 rounded-2xl hover:border-indigo-500/30 transition-all duration-300 hover:translate-y-[-4px]">
                    <div class="w-12 h-12 rounded-xl bg-emerald-500/10 text-emerald-400 flex items-center justify-center mb-4">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"></path>
                        </svg>
                    </div>
                    <h3 class="text-lg font-bold mb-2">Bukti Dokumentasi</h3>
                    <p class="text-sm text-slate-400">Wajib menyertakan bukti screenshot/file serta catatan kerja pada setiap transisi status sebagai bentuk transparansi tim.</p>
                </div>
            </div>

            <?php if ($user && !empty($completed_tasks)): ?>
                <div class="mt-16 text-left">
                    <div class="flex items-center gap-3 mb-6">
                        <div class="w-8 h-8 rounded-lg bg-emerald-500/10 border border-emerald-500/20 flex items-center justify-center text-emerald-400">
                            <svg class="w-4.5 h-4.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                            </svg>
                        </div>
                        <h2 class="text-xl font-bold text-white">Bukti Portofolio Tugas Selesai</h2>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-6">
                        <?php foreach ($completed_tasks as $task): ?>
                            <div class="glass-card p-6 rounded-2xl border border-emerald-500/25 bg-emerald-950/5 relative group hover:border-emerald-500/40 transition-all duration-300">
                                <span class="absolute top-4 right-4 text-[9px] px-2 py-0.5 rounded bg-emerald-500/10 border border-emerald-500/20 text-emerald-300 font-semibold uppercase tracking-wider">
                                    Selesai
                                </span>
                                <span class="block text-[10px] text-slate-500 uppercase tracking-wider mb-1 font-semibold">
                                    Kelompok: <?= htmlspecialchars($task['group_name'] ?? 'Umum') ?>
                                </span>
                                <h4 class="font-bold text-base text-white mb-2 leading-snug">
                                    <?= htmlspecialchars($task['title']) ?>
                                </h4>
                                <p class="text-xs text-slate-400 mb-4 line-clamp-2 leading-relaxed">
                                    <?= htmlspecialchars($task['description']) ?>
                                </p>
                                <div class="flex items-center justify-between text-[11px] pt-3 border-t border-slate-800/80 text-slate-500">
                                    <span>Pelaksana: <strong class="text-slate-300"><?= htmlspecialchars($task['assignee_name'] ?? 'Belum Ditugaskan') ?></strong></span>
                                    <span>Batas Waktu: <strong class="text-slate-300"><?= date('d M Y', strtotime($task['deadline'])) ?></strong></span>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php elseif ($user): ?>
                <div class="mt-16 p-6 rounded-2xl bg-slate-900/40 border border-slate-800/80 text-sm text-slate-500 text-center">
                    Anda belum menyelesaikan tugas apa pun. Selesaikan tugas Anda di Papan Kanban untuk menampilkannya di sini sebagai bukti portofolio kerja!
                </div>
            <?php endif; ?>

        </div>
    </main>

    <!-- Footer -->
    <footer class="w-full max-w-7xl mx-auto px-6 py-6 border-t border-slate-800/60 text-center text-xs text-slate-500 z-10 relative">
        <p>&copy; <?= date('Y') ?> WorkTim. Dibuat dengan antarmuka PHP & Tailwind CSS modern.</p>
    </footer>

</body>

</html>