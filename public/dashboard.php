<?php
require_once __DIR__ . '/auth_helper.php';

// Proteksi halaman: Izinkan Ketua Tim (leader) dan Anggota (member)
protect_page(['leader', 'member']);

$user = get_current_user_info();

// Jika admin tidak sengaja masuk ke sini, arahkan ke halaman admin
if ($user['role'] === 'admin') {
    header("Location: admin.php");
    exit;
}

// Ambil info kelompok milik pengguna saat ini
$my_group = get_user_group($pdo, $user['id']);
$is_leader = is_group_leader($pdo, $user['id']);

$team_members = [];
$all_tasks = [];
$unassigned_members = [];
$pending_invitations = [];

if ($my_group) {
    // Ambil data anggota kelompok untuk dropdown penugasan tugas
    try {
        $stmt_users = $pdo->prepare("SELECT id, username, role FROM users WHERE role IN ('leader', 'member') AND group_id = :group_id ORDER BY username ASC");
        $stmt_users->execute(['group_id' => $my_group['id']]);
        $team_members = $stmt_users->fetchAll();
    } catch (PDOException $e) {
        die("Gagal mengambil data anggota: " . $e->getMessage());
    }

    // Ambil semua tugas dari database untuk kelompok ini
    $filter_assigned = isset($_GET['my_tasks']) && $_GET['my_tasks'] == 1;

    try {
        $sql = "SELECT t.*, u.username as assignee_name, creator.username as creator_name 
                FROM tasks t 
                LEFT JOIN users u ON t.assigned_to = u.id
                LEFT JOIN users creator ON t.created_by = creator.id
                WHERE t.group_id = :group_id";

        if ($filter_assigned && !$is_leader) {
            $sql .= " AND t.assigned_to = :my_id";
        }

        $sql .= " ORDER BY t.created_at DESC";

        $stmt_tasks = $pdo->prepare($sql);
        $stmt_tasks->bindValue(':group_id', $my_group['id'], PDO::PARAM_INT);

        if ($filter_assigned && !$is_leader) {
            $stmt_tasks->bindValue(':my_id', $user['id'], PDO::PARAM_INT);
        }

        $stmt_tasks->execute();
        $all_tasks = $stmt_tasks->fetchAll();
    } catch (PDOException $e) {
        die("Gagal mengambil data tugas: " . $e->getMessage());
    }
}

// Ambil anggota terdaftar bebas jika user adalah leader
if ($is_leader && $my_group) {
    $unassigned_members = get_unassigned_members($pdo);
}

// Ambil undangan jika user belum berkelompok
if (!$my_group) {
    $pending_invitations = get_pending_invitations($pdo, $user['id']);
}

// Kelompokkan tugas berdasarkan status
$columns = [
    'belum_mulai' => [],
    'sedang_dikerjakan' => [],
    'uji_peninjauan' => [],
    'selesai' => []
];

foreach ($all_tasks as $task) {
    if (array_key_exists($task['status'], $columns)) {
        $columns[$task['status']][] = $task;
    }
}
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard WorkTim <?= $my_group ? '- ' . htmlspecialchars($my_group['name']) : '' ?></title>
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
    <div class="absolute top-[10%] left-[-15%] w-[500px] h-[500px] rounded-full bg-indigo-600/5 blur-[120px] pointer-events-none"></div>
    <div class="absolute bottom-[20%] right-[-10%] w-[500px] h-[500px] rounded-full bg-violet-600/5 blur-[120px] pointer-events-none"></div>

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
                    <span class="text-xl font-extrabold tracking-tight bg-gradient-to-r from-white to-indigo-300 bg-clip-text text-transparent">WorkTim <?= $my_group ? '<span class="text-xs font-normal text-indigo-400 px-2.5 py-0.5 rounded-lg bg-indigo-500/10 border border-indigo-500/20 ml-2">' . htmlspecialchars($my_group['name']) . '</span>' : '' ?></span>
                </a>

                <!-- Nav Menu -->
                <nav class="hidden md:flex items-center gap-1 text-sm text-slate-300">
                    <a href="dashboard.php" class="px-4 py-2 rounded-lg bg-white/5 text-white font-medium">Kanban Board</a>
                </nav>
            </div>

            <!-- Profile & Logout -->
            <div class="flex items-center gap-4">
                <div class="flex flex-col items-end text-right">
                    <span class="text-sm font-semibold text-white"><?= htmlspecialchars($user['username']) ?></span>
                    <span class="text-[11px] px-2 py-0.5 rounded bg-indigo-500/10 border border-indigo-500/20 text-indigo-300 font-medium capitalize mt-0.5"><?= $is_leader ? 'Ketua Kelompok' : ($my_group ? 'Anggota' : 'Pengguna') ?></span>
                </div>
                <?php if ($my_group): ?>
                    <div class="w-px h-8 bg-slate-800"></div>
                    <?php if (!$is_leader): ?>
                        <a href="group-action.php?action=leave_group"
                            onclick="return confirm('Apakah Anda yakin ingin keluar dari kelompok ini?')"
                            class="px-3 py-1.5 rounded-xl border border-rose-500/30 bg-rose-500/10 text-rose-400 hover:bg-rose-500 hover:text-white transition-all text-xs font-semibold"
                            title="Keluar dari Kelompok">
                            Keluar Kelompok
                        </a>
                    <?php else: ?>
                        <a href="group-action.php?action=leave_group"
                            onclick="return confirm('Apakah Anda yakin ingin membubarkan kelompok ini? Semua anggota akan dikeluarkan dan tugas akan terhapus.')"
                            class="px-3 py-1.5 rounded-xl border border-rose-500/30 bg-rose-500/10 text-rose-400 hover:bg-rose-500 hover:text-white transition-all text-xs font-semibold"
                            title="Bubarkan Kelompok">
                            Bubarkan Kelompok
                        </a>
                    <?php endif; ?>
                <?php endif; ?>
                <div class="w-px h-8 bg-slate-800"></div>
                <a href="logout.php" class="p-2.5 rounded-xl hover:bg-rose-500/10 text-slate-400 hover:text-rose-400 transition-all" title="Logout">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"></path>
                    </svg>
                </a>
            </div>
        </div>
    </header>

    <!-- Main Content -->
    <main class="max-w-7xl w-full mx-auto px-6 py-8 flex-grow z-10 relative">

        <!-- Alert Parameter Error/Success -->
        <?php if (isset($_GET['msg'])): ?>
            <?php
            $msg = htmlspecialchars($_GET['msg']);
            $status = $_GET['status'] ?? 'info';
            $color_class = 'bg-indigo-500/10 border-indigo-500/20 text-indigo-300';
            if ($status === 'success') $color_class = 'bg-emerald-500/10 border-emerald-500/20 text-emerald-300';
            if ($status === 'error') $color_class = 'bg-rose-500/10 border-rose-500/20 text-rose-300';
            ?>
            <div class="mb-6 p-4 rounded-xl border <?= $color_class ?> text-sm flex items-start justify-between gap-2">
                <div class="flex items-center gap-2">
                    <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                    </svg>
                    <span><?= $msg ?></span>
                </div>
                <button onclick="this.parentElement.remove()" class="text-slate-400 hover:text-white">&times;</button>
            </div>
        <?php endif; ?>

        <?php if (!$my_group): ?>
            <!-- JIKA BELUM MEMILIKI KELOMPOK -->
            <div class="max-w-4xl mx-auto py-12">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-8">
                    <!-- Form Membuat Kelompok Baru -->
                    <div class="glass p-8 rounded-3xl shadow-2xl border border-white/10 flex flex-col justify-between">
                        <div>
                            <div class="w-12 h-12 rounded-2xl bg-indigo-500/15 border border-indigo-500/35 flex items-center justify-center text-indigo-400 mb-6">
                                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"></path>
                                </svg>
                            </div>
                            <h2 class="text-2xl font-extrabold text-white mb-2">Buat Kelompok Baru</h2>
                            <p class="text-sm text-slate-400 mb-6">Mulai kelompok baru untuk mengelola tugas dan mengundang anggota tim Anda. Anda akan otomatis menjadi Ketua Kelompok.</p>
                        </div>

                        <form method="POST" action="group-action.php?action=create_group" class="space-y-5 mt-auto">
                            <div>
                                <label for="group_name" class="block text-xs font-semibold text-slate-300 uppercase tracking-wider mb-2">Nama Kelompok</label>
                                <input type="text" name="name" id="group_name" required
                                    class="w-full px-4 py-3.5 rounded-xl bg-slate-900/60 border border-slate-700/60 text-white placeholder-slate-500 focus:outline-none focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500 transition-all text-sm"
                                    placeholder="Contoh: Divisi Frontend, Tim Proyek A">
                            </div>

                            <button type="submit"
                                class="w-full py-3.5 rounded-xl bg-indigo-600 hover:bg-indigo-500 active:scale-[0.98] text-white font-semibold transition-all shadow-lg shadow-indigo-600/30 text-sm">
                                Buat Kelompok Sekarang
                            </button>
                        </form>
                    </div>

                    <!-- Daftar Undangan Kelompok -->
                    <div class="glass p-8 rounded-3xl shadow-2xl border border-white/10 flex flex-col justify-between">
                        <div>
                            <div class="w-12 h-12 rounded-2xl bg-indigo-500/15 border border-indigo-500/35 flex items-center justify-center text-indigo-400 mb-6">
                                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"></path>
                                </svg>
                            </div>
                            <h2 class="text-2xl font-extrabold text-white mb-2">Daftar Undangan</h2>
                            <p class="text-sm text-slate-400 mb-6">Daftar undangan kelompok yang dikirimkan kepada Anda. Terima undangan untuk bergabung sebagai Anggota kelompok.</p>
                        </div>

                        <div class="mt-auto">
                            <?php if (empty($pending_invitations)): ?>
                                <div class="p-6 rounded-2xl bg-slate-900/40 border border-slate-800/80 text-xs text-slate-500 border-dashed text-center">
                                    Belum ada undangan masuk. Hubungi Ketua Kelompok Anda untuk mengundang username <code class="text-white bg-slate-800 px-1.5 py-0.5 rounded font-mono"><?= htmlspecialchars($user['username']) ?></code>.
                                </div>
                            <?php else: ?>
                                <div class="space-y-4">
                                    <h4 class="text-xs font-semibold text-slate-300 uppercase tracking-wider mb-2">Undangan Masuk:</h4>
                                    <?php foreach ($pending_invitations as $invite): ?>
                                        <div class="p-4 rounded-2xl bg-slate-900/60 border border-slate-800/80 flex flex-col gap-3">
                                            <div>
                                                <span class="block text-sm font-bold text-white"><?= htmlspecialchars($invite['group_name']) ?></span>
                                                <span class="text-[10px] text-slate-400 font-semibold">Pengundang: <?= htmlspecialchars($invite['leader_name']) ?></span>
                                            </div>
                                            <div class="flex items-center gap-2">
                                                <a href="group-action.php?action=respond_invitation&invitation_id=<?= $invite['invitation_id'] ?>&response=reject"
                                                    class="w-1/2 text-center py-2 rounded-xl border border-slate-700/80 text-slate-300 hover:bg-slate-800/60 text-xs font-semibold transition-all">
                                                    Tolak
                                                </a>
                                                <a href="group-action.php?action=respond_invitation&invitation_id=<?= $invite['invitation_id'] ?>&response=accept"
                                                    class="w-1/2 text-center py-2 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white text-xs font-semibold transition-all shadow-md shadow-indigo-600/15">
                                                    Terima
                                                </a>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        <?php else: ?>

            <!-- Banner Header Info -->
            <div class="flex flex-col md:flex-row md:items-center justify-between gap-6 mb-8">
                <div>
                    <h1 class="text-3xl font-extrabold tracking-tight mb-2">Papan Tugas Kolaborasi</h1>
                    <p class="text-sm text-slate-400">Pantau, koordinasikan, dan unggah bukti hasil kerja tim secara terorganisir.</p>
                </div>

                <div class="flex flex-wrap items-center gap-3">
                    <!-- Filter Tugas (Untuk Anggota) -->
                    <?php if (!$is_leader): ?>
                        <a href="?my_tasks=<?= $filter_assigned ? '0' : '1' ?>"
                            class="px-4 py-2.5 rounded-xl border text-sm font-medium transition-all flex items-center gap-2 <?= $filter_assigned ? 'bg-indigo-600 text-white border-indigo-500 shadow-md shadow-indigo-600/15' : 'glass hover:bg-white/5 border-slate-700/80 text-slate-300' ?>">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"></path>
                            </svg>
                            <?= $filter_assigned ? 'Tampilkan Semua Tugas' : 'Hanya Tugas Saya' ?>
                        </a>
                    <?php endif; ?>

                    <!-- Tombol Aksi Tambah Anggota (Bisa untuk Leader & Admin) -->
                    <?php if ($is_leader): ?>
                        <button onclick="openModal('modal-add-member')"
                            class="px-4 py-2.5 rounded-xl glass hover:bg-white/5 border-slate-700/80 text-slate-300 text-sm font-medium transition-all flex items-center gap-2">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18 9v3m0 0v3m0-3h3m-3 0h-3m-2-5a4 4 0 11-8 0 4 4 0 018 0zM3 20a6 6 0 0112 0v1H3v-1z"></path>
                            </svg>
                            Tambah Anggota
                        </button>
                        <!-- Tombol Tambah Tugas -->
                        <button onclick="openModal('modal-add-task')"
                            class="px-5 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white text-sm font-semibold transition-all shadow-lg shadow-indigo-600/20 active:scale-98 flex items-center gap-2">
                            <svg class="w-4.5 h-4.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4"></path>
                            </svg>
                            Tambah Tugas
                        </button>
                    <?php endif; ?>
                </div>
            </div>

            <?php if ($is_leader && is_group_tasks_completed($pdo, $my_group['id'])): ?>
                <?php
                $other_members = [];
                foreach ($team_members as $m) {
                    if ($m['id'] != $user['id']) {
                        $other_members[] = $m;
                    }
                }
                ?>
                <!-- Panel Transfer Kepemimpinan -->
                <div class="mb-8 p-6 rounded-3xl border border-emerald-500/30 bg-emerald-950/15 backdrop-blur-md shadow-lg shadow-emerald-950/10">
                    <div class="flex flex-col md:flex-row md:items-center justify-between gap-6">
                        <div class="max-w-xl">
                            <div class="flex items-center gap-2 mb-2 text-emerald-400">
                                <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                                </svg>
                                <span class="text-xs font-bold uppercase tracking-wider">Seluruh Tugas Kelompok Selesai!</span>
                            </div>
                            <h3 class="text-lg font-extrabold text-white mb-1.5">Serahkan Jabatan Ketua Kelompok</h3>
                            <p class="text-xs text-slate-300 leading-relaxed">
                                Karena seluruh tugas kelompok <strong><?= htmlspecialchars($my_group['name']) ?></strong> telah selesai dikerjakan, Anda sekarang dapat turun jabatan menjadi Anggota biasa dengan mentransfer kepemimpinan kelompok ke anggota lain.
                            </p>
                        </div>

                        <?php if (empty($other_members)): ?>
                            <div class="text-xs text-slate-400 italic bg-slate-900/60 border border-slate-800 p-4 rounded-xl">
                                Tidak ada anggota lain di kelompok ini. Undang anggota baru terlebih dahulu untuk dapat mentransfer jabatan Ketua.
                            </div>
                        <?php else: ?>
                            <form method="POST" action="group-action.php?action=transfer_leadership" class="flex flex-col sm:flex-row items-stretch sm:items-center gap-3 shrink-0">
                                <div class="relative min-w-[200px]">
                                    <select name="new_leader_id" required
                                        class="w-full px-4 py-2.5 rounded-xl bg-slate-900 border border-slate-700 text-white text-xs focus:outline-none focus:border-emerald-500 appearance-none cursor-pointer">
                                        <option value="">-- Pilih Ketua Baru --</option>
                                        <?php foreach ($other_members as $m): ?>
                                            <option value="<?= $m['id'] ?>"><?= htmlspecialchars($m['username']) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <div class="pointer-events-none absolute inset-y-0 right-0 flex items-center px-3.5 text-slate-400">
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                                        </svg>
                                    </div>
                                </div>
                                <button type="submit" onclick="return confirm('Apakah Anda yakin ingin menyerahkan jabatan Ketua kepada pengguna ini? Aksi ini akan mengubah peran Anda menjadi Anggota biasa.')"
                                    class="px-5 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-semibold transition-all shadow-md shadow-emerald-600/20 active:scale-95 text-center">
                                    Serahkan Jabatan
                                </button>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>

            <!-- KANBAN BOARD -->
            <div class="grid grid-cols-1 md:grid-cols-4 gap-6 items-start">

                <!-- KOLOM: Belum Mulai -->
                <div class="glass-dark rounded-3xl p-5 flex flex-col max-h-[80vh]">
                    <div class="flex items-center justify-between mb-4 pb-2 border-b border-slate-800">
                        <div class="flex items-center gap-2">
                            <span class="w-2.5 h-2.5 rounded-full bg-slate-400"></span>
                            <h2 class="font-bold text-sm text-slate-200">Belum Mulai</h2>
                        </div>
                        <span class="text-xs px-2.5 py-0.5 rounded-full bg-slate-800 text-slate-400 font-bold"><?= count($columns['belum_mulai']) ?></span>
                    </div>

                    <div class="space-y-4 overflow-y-auto custom-scrollbar flex-grow pr-1">
                        <?php if (empty($columns['belum_mulai'])): ?>
                            <div class="text-center py-8 text-xs text-slate-500 border border-dashed border-slate-800/80 rounded-2xl">
                                Belum ada tugas
                            </div>
                        <?php else: ?>
                            <?php foreach ($columns['belum_mulai'] as $task): ?>
                                <?php render_task_card($task, $user); ?>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- KOLOM: Sedang Dikerjakan -->
                <div class="glass-dark rounded-3xl p-5 flex flex-col max-h-[80vh]">
                    <div class="flex items-center justify-between mb-4 pb-2 border-b border-slate-800">
                        <div class="flex items-center gap-2">
                            <span class="w-2.5 h-2.5 rounded-full bg-indigo-500"></span>
                            <h2 class="font-bold text-sm text-indigo-300">Sedang Dikerjakan</h2>
                        </div>
                        <span class="text-xs px-2.5 py-0.5 rounded-full bg-indigo-950/60 text-indigo-400 border border-indigo-500/10 font-bold"><?= count($columns['sedang_dikerjakan']) ?></span>
                    </div>

                    <div class="space-y-4 overflow-y-auto custom-scrollbar flex-grow pr-1">
                        <?php if (empty($columns['sedang_dikerjakan'])): ?>
                            <div class="text-center py-8 text-xs text-slate-500 border border-dashed border-slate-800/80 rounded-2xl">
                                Belum ada tugas
                            </div>
                        <?php else: ?>
                            <?php foreach ($columns['sedang_dikerjakan'] as $task): ?>
                                <?php render_task_card($task, $user); ?>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- KOLOM: Uji Peninjauan -->
                <div class="glass-dark rounded-3xl p-5 flex flex-col max-h-[80vh]">
                    <div class="flex items-center justify-between mb-4 pb-2 border-b border-slate-800">
                        <div class="flex items-center gap-2">
                            <span class="w-2.5 h-2.5 rounded-full bg-amber-500"></span>
                            <h2 class="font-bold text-sm text-amber-300">Uji Peninjauan</h2>
                        </div>
                        <span class="text-xs px-2.5 py-0.5 rounded-full bg-amber-950/60 text-amber-400 border border-amber-500/10 font-bold"><?= count($columns['uji_peninjauan']) ?></span>
                    </div>

                    <div class="space-y-4 overflow-y-auto custom-scrollbar flex-grow pr-1">
                        <?php if (empty($columns['uji_peninjauan'])): ?>
                            <div class="text-center py-8 text-xs text-slate-500 border border-dashed border-slate-800/80 rounded-2xl">
                                Belum ada tugas
                            </div>
                        <?php else: ?>
                            <?php foreach ($columns['uji_peninjauan'] as $task): ?>
                                <?php render_task_card($task, $user); ?>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- KOLOM: Selesai -->
                <div class="glass-dark rounded-3xl p-5 flex flex-col max-h-[80vh]">
                    <div class="flex items-center justify-between mb-4 pb-2 border-b border-slate-800">
                        <div class="flex items-center gap-2">
                            <span class="w-2.5 h-2.5 rounded-full bg-emerald-500"></span>
                            <h2 class="font-bold text-sm text-emerald-300">Selesai</h2>
                        </div>
                        <span class="text-xs px-2.5 py-0.5 rounded-full bg-emerald-950/60 text-emerald-400 border border-emerald-500/10 font-bold"><?= count($columns['selesai']) ?></span>
                    </div>

                    <div class="space-y-4 overflow-y-auto custom-scrollbar flex-grow pr-1">
                        <?php if (empty($columns['selesai'])): ?>
                            <div class="text-center py-8 text-xs text-slate-500 border border-dashed border-slate-800/80 rounded-2xl">
                                Belum ada tugas
                            </div>
                        <?php else: ?>
                            <?php foreach ($columns['selesai'] as $task): ?>
                                <?php render_task_card($task, $user); ?>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>

            </div>

    </main>

    <!-- MODAL: Tambah Tugas (Khusus Ketua Tim) -->
    <?php if ($is_leader): ?>
        <div id="modal-add-task" class="fixed inset-0 z-50 bg-slate-950/80 backdrop-blur-sm hidden flex items-center justify-center p-4">
            <div class="glass-dark max-w-lg w-full rounded-3xl border border-white/10 shadow-2xl p-6 sm:p-8 animate-fade-in relative max-h-[90vh] overflow-y-auto custom-scrollbar">

                <button onclick="closeModal('modal-add-task')" class="absolute top-6 right-6 text-slate-400 hover:text-white text-2xl font-semibold">&times;</button>

                <h3 class="text-2xl font-extrabold mb-2 bg-gradient-to-r from-white to-indigo-300 bg-clip-text text-transparent">Buat Tugas Baru</h3>
                <p class="text-xs text-slate-400 mb-6">Tambahkan detail tugas dan tetapkan personil tim yang bertanggung jawab.</p>

                <form method="POST" action="task-action.php?action=create" class="space-y-4">
                    <!-- Judul -->
                    <div>
                        <label for="title" class="block text-xs font-semibold text-slate-300 uppercase tracking-wider mb-2">Judul Tugas</label>
                        <input type="text" name="title" id="title" required
                            class="w-full px-4 py-3 rounded-xl bg-slate-900 border border-slate-700/80 text-white placeholder-slate-500 focus:outline-none focus:border-indigo-500 text-sm"
                            placeholder="Masukkan judul tugas...">
                    </div>

                    <!-- Deskripsi -->
                    <div>
                        <label for="description" class="block text-xs font-semibold text-slate-300 uppercase tracking-wider mb-2">Deskripsi Tugas</label>
                        <textarea name="description" id="description" rows="3" required
                            class="w-full px-4 py-3 rounded-xl bg-slate-900 border border-slate-700/80 text-white placeholder-slate-500 focus:outline-none focus:border-indigo-500 text-sm"
                            placeholder="Jelaskan detail pengerjaan..."></textarea>
                    </div>

                    <!-- Grid: Deadline & Prioritas -->
                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label for="deadline" class="block text-xs font-semibold text-slate-300 uppercase tracking-wider mb-2">Batas Waktu (Deadline)</label>
                            <input type="date" name="deadline" id="deadline" required
                                class="w-full px-4 py-3 rounded-xl bg-slate-900 border border-slate-700/80 text-white focus:outline-none focus:border-indigo-500 text-sm">
                        </div>

                        <div>
                            <label for="priority" class="block text-xs font-semibold text-slate-300 uppercase tracking-wider mb-2">Prioritas</label>
                            <div class="relative">
                                <select name="priority" id="priority" required
                                    class="w-full px-4 py-3 rounded-xl bg-slate-900 border border-slate-700/80 text-white focus:outline-none focus:border-indigo-500 text-sm appearance-none cursor-pointer">
                                    <option value="low">Rendah (Low)</option>
                                    <option value="medium" selected>Sedang (Medium)</option>
                                    <option value="high">Tinggi (High)</option>
                                </select>
                                <div class="pointer-events-none absolute inset-y-0 right-0 flex items-center px-4 text-slate-400">
                                    <svg class="w-4.5 h-4.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                                    </svg>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Peran pelaksana diatur otomatis secara dinamis -->
                    <input type="hidden" name="assigned_role" value="member">

                    <!-- Dropdown Anggota / Ketua Tim Penerima Tugas -->
                    <div>
                        <label for="assigned_to" class="block text-xs font-semibold text-slate-300 uppercase tracking-wider mb-2">Pilih Personil Tim</label>
                        <div class="relative">
                            <select name="assigned_to" id="assigned_to" required
                                class="w-full px-4 py-3 rounded-xl bg-slate-900 border border-slate-700/80 text-white focus:outline-none focus:border-indigo-500 text-sm appearance-none cursor-pointer">
                                <option value="">-- Pilih Anggota / Ketua Tim --</option>
                                <?php foreach ($team_members as $member): ?>
                                    <option value="<?= $member['id'] ?>" data-role="<?= $member['id'] == $my_group['leader_id'] ? 'leader' : 'member' ?>">
                                        <?= htmlspecialchars($member['username']) ?> (<?= $member['id'] == $my_group['leader_id'] ? 'Ketua Kelompok' : 'Anggota' ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <div class="pointer-events-none absolute inset-y-0 right-0 flex items-center px-4 text-slate-400">
                                <svg class="w-4.5 h-4.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                                </svg>
                            </div>
                        </div>
                    </div>

                    <!-- Hidden Input Status awal -->
                    <input type="hidden" name="status" value="belum_mulai">

                    <div class="pt-2 flex gap-3">
                        <button type="button" onclick="closeModal('modal-add-task')"
                            class="w-1/2 py-3 rounded-xl glass hover:bg-white/5 text-slate-300 font-semibold transition-all text-sm">
                            Batal
                        </button>
                        <button type="submit"
                            class="w-1/2 py-3 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white font-semibold transition-all shadow-lg shadow-indigo-600/20 text-sm">
                            Simpan Tugas
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- MODAL: Tambah Anggota (Oleh Ketua Tim) -->
        <div id="modal-add-member" class="fixed inset-0 z-50 bg-slate-950/80 backdrop-blur-sm hidden flex items-center justify-center p-4">
            <div class="glass-dark max-w-sm w-full rounded-3xl border border-white/10 shadow-2xl p-6 sm:p-8 animate-fade-in relative">

                <button onclick="closeModal('modal-add-member')" class="absolute top-6 right-6 text-slate-400 hover:text-white text-2xl font-semibold">&times;</button>

                <h3 class="text-xl font-extrabold mb-2 bg-gradient-to-r from-white to-indigo-300 bg-clip-text text-transparent">Tambah Anggota Tim</h3>
                <p class="text-xs text-slate-400 mb-6">Masukkan username untuk menambahkan anggota baru (akun otomatis dibuat) atau mengundang anggota terdaftar.</p>

                <form method="POST" action="add-member.php" class="space-y-4">
                    <div>
                        <label for="member_username" class="block text-xs font-semibold text-slate-300 uppercase tracking-wider mb-2">Username Anggota</label>
                        <input type="text" name="username" id="member_username" required
                            class="w-full px-4 py-3.5 rounded-xl bg-slate-900 border border-slate-700/80 text-white placeholder-slate-500 focus:outline-none focus:border-indigo-500 text-sm"
                            placeholder="Contoh: budi, ani_baru">
                    </div>

                    <div class="pt-2 flex gap-3">
                        <button type="button" onclick="closeModal('modal-add-member')"
                            class="w-1/2 py-3 rounded-xl glass hover:bg-white/5 text-slate-300 font-semibold transition-all text-sm">
                            Batal
                        </button>
                        <button type="submit"
                            class="w-1/2 py-3 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white font-semibold transition-all shadow-lg shadow-indigo-600/20 text-sm">
                            Proses Anggota
                        </button>
                    </div>
                </form>
            </div>
        </div>
    <?php endif; ?>
<?php endif; ?>

<!-- Footer -->
<footer class="w-full max-w-7xl mx-auto px-6 py-6 border-t border-slate-800/60 text-center text-xs text-slate-500 z-10 relative">
    <p>&copy; <?= date('Y') ?> WorkTim. Dibuat dengan antarmuka PHP & Tailwind CSS modern.</p>
</footer>

<!-- JS Scripts untuk Modal -->
<script>
    function openModal(id) {
        document.getElementById(id).classList.remove('hidden');
        document.getElementById(id).classList.add('flex');
    }

    function closeModal(id) {
        document.getElementById(id).classList.add('hidden');
        document.getElementById(id).classList.remove('flex');
    }
</script>
</body>

</html>

<?php
/**
 * Render Kartu Tugas untuk Kanban Board
 */
function render_task_card($task, $current_user)
{
    // Styling prioritas
    $priority_color = 'bg-slate-800 text-slate-300 border-slate-700';
    $priority_name = 'Low';
    if ($task['priority'] === 'medium') {
        $priority_color = 'bg-amber-500/10 text-amber-300 border-amber-500/20';
        $priority_name = 'Medium';
    } elseif ($task['priority'] === 'high') {
        $priority_color = 'bg-rose-500/10 text-rose-300 border-rose-500/20';
        $priority_name = 'High';
    }

    $is_assigned_to_me = ($task['assigned_to'] == $current_user['id']);

    // Format tanggal deadline
    $deadline_formatted = date('d M Y', strtotime($task['deadline']));
    $is_overdue = (strtotime($task['deadline']) < time() && $task['status'] !== 'selesai');
    $deadline_color = $is_overdue ? 'text-rose-400 font-bold' : 'text-slate-400';
?>
    <div class="glass-card p-5 rounded-2xl hover:border-slate-600/60 transition-all duration-300 relative group border <?= $is_assigned_to_me ? 'border-indigo-500/40 bg-indigo-950/20' : 'border-slate-800' ?>">

        <!-- Baris Atas: Badge Prioritas & Menu Edit/Hapus (Khusus Leader) -->
        <div class="flex items-center justify-between gap-2 mb-3">
            <span class="text-[10px] px-2 py-0.5 rounded-md border font-semibold uppercase tracking-wider <?= $priority_color ?>">
                <?= $priority_name ?>
            </span>

            <?php
            global $my_group;
            $is_current_user_leader = ($my_group && $my_group['leader_id'] == $current_user['id']);
            if ($is_current_user_leader):
            ?>
                <div class="flex items-center gap-1.5 opacity-0 group-hover:opacity-100 transition-opacity">
                    <!-- Hapus -->
                    <a href="task-action.php?action=delete&id=<?= $task['id'] ?>"
                        onclick="return confirm('Apakah Anda yakin ingin menghapus tugas ini?')"
                        class="p-1 rounded hover:bg-rose-500/20 text-slate-400 hover:text-rose-400 transition-colors" title="Hapus Tugas">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path>
                        </svg>
                    </a>
                </div>
            <?php endif; ?>
        </div>

        <!-- Judul Tugas -->
        <h4 class="font-bold text-sm text-white mb-2 leading-snug line-clamp-2">
            <?= htmlspecialchars($task['title']) ?>
        </h4>

        <!-- Deskripsi singkat (truncate) -->
        <p class="text-xs text-slate-400 mb-4 line-clamp-2 leading-relaxed">
            <?= htmlspecialchars($task['description']) ?>
        </p>

        <!-- Deadline & Info Personil -->
        <div class="space-y-2.5 pt-2 border-t border-slate-800/80">
            <!-- Deadline -->
            <div class="flex items-center gap-1.5 text-[11px] <?= $deadline_color ?>">
                <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path>
                </svg>
                <span>Batas: <?= $deadline_formatted ?></span>
                <?php if ($is_overdue): ?>
                    <span class="text-[9px] bg-rose-500/10 text-rose-300 border border-rose-500/20 px-1 rounded font-normal uppercase">Terlambat</span>
                <?php endif; ?>
            </div>

            <!-- Personil Tim -->
            <div class="flex items-center justify-between gap-2">
                <div class="flex items-center gap-1.5 min-w-0">
                    <!-- Avatar placeholder -->
                    <div class="w-5 h-5 rounded-full bg-indigo-500/20 text-indigo-300 flex items-center justify-center text-[10px] font-bold uppercase shrink-0">
                        <?= substr($task['assignee_name'] ?? 'U', 0, 1) ?>
                    </div>
                    <span class="text-xs text-slate-300 truncate min-w-0" title="<?= htmlspecialchars($task['assignee_name'] ?? 'Belum Ditugaskan') ?>">
                        <?= htmlspecialchars($task['assignee_name'] ?? 'Belum Ditugaskan') ?>
                    </span>
                </div>
                <!-- Badge Peran Tugas -->
                <span class="text-[9px] px-1.5 py-0.5 rounded bg-slate-900 border border-slate-800 text-slate-400 capitalize shrink-0 font-medium">
                    <?= ($my_group && $task['assigned_to'] == $my_group['leader_id']) ? 'Ketua' : 'Anggota' ?>
                </span>
            </div>
        </div>

        <!-- Tombol Aksi Detail / Progress -->
        <div class="mt-4 pt-1 flex gap-2">
            <a href="task-detail.php?id=<?= $task['id'] ?>"
                class="w-full text-center py-2 px-3 rounded-xl bg-slate-800/80 hover:bg-slate-700/80 border border-slate-700/50 text-[11px] font-bold text-slate-200 transition-colors flex items-center justify-center gap-1.5">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path>
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path>
                </svg>
                Detail & Bukti
            </a>
        </div>

    </div>
<?php
}
?>