<?php
require_once __DIR__ . '/auth_helper.php';

// Proteksi halaman: Hanya peran 'admin' yang bisa masuk
protect_page(['admin']);

$user = get_current_user_info();
$error_msg = '';
$success_msg = '';

if (isset($_GET['status']) && $_GET['status'] === 'success') {
    $success_msg = htmlspecialchars($_GET['msg'] ?? 'Aksi berhasil dilakukan.');
}
if (isset($_GET['status']) && $_GET['status'] === 'error') {
    $error_msg = htmlspecialchars($_GET['msg'] ?? 'Terjadi kesalahan.');
}

// 1. Aksi Penghapusan User
if (isset($_GET['action']) && $_GET['action'] === 'delete_user') {
    $del_id = $_GET['id'] ?? '';
    
    // Jangan izinkan admin menghapus dirinya sendiri
    if ($del_id == $user['id']) {
        $error_msg = "Anda tidak dapat menghapus akun admin Anda sendiri.";
    } else {
        try {
            $stmt = $pdo->prepare("DELETE FROM users WHERE id = ?");
            $stmt->execute([$del_id]);
            header("Location: admin.php?status=success&msg=User berhasil dihapus.");
            exit;
        } catch (PDOException $e) {
            $error_msg = "Gagal menghapus user: " . $e->getMessage();
        }
    }
}

// 2. Aksi Pengeditan User (Simpan Perubahan)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['edit_user'])) {
    $edit_id = $_POST['edit_id'] ?? '';
    $username = trim(htmlspecialchars($_POST['username'] ?? ''));
    $role = $_POST['role'] ?? 'member';
    $password = $_POST['password'] ?? ''; // Jika kosong, jangan ganti password

    if (empty($username) || empty($edit_id)) {
        $error_msg = "Username tidak boleh kosong.";
    } else {
        try {
            // Cek apakah username dipakai user lain
            $stmt_check = $pdo->prepare("SELECT COUNT(*) FROM users WHERE username = ? AND id != ?");
            $stmt_check->execute([$username, $edit_id]);
            if ($stmt_check->fetchColumn() > 0) {
                $error_msg = "Username '{$username}' sudah digunakan oleh akun lain.";
            } else {
                $pdo->beginTransaction();
                
                // Update username dan role
                $stmt = $pdo->prepare("UPDATE users SET username = ?, role = ? WHERE id = ?");
                $stmt->execute([$username, $role, $edit_id]);

                // Jika password diisi, ganti passwordnya
                if (!empty($password)) {
                    if (strlen($password) < 6) {
                        throw new Exception("Password baru minimal harus 6 karakter.");
                    }
                    $hashed_password = password_hash($password, PASSWORD_BCRYPT);
                    $stmt_pass = $pdo->prepare("UPDATE users SET password = ? WHERE id = ?");
                    $stmt_pass->execute([$hashed_password, $edit_id]);
                }

                $pdo->commit();
                
                // Jika mengedit akun sendiri dan rolenya diubah, sesuaikan session
                if ($edit_id == $user['id']) {
                    $_SESSION['username'] = $username;
                    $_SESSION['role'] = $role;
                    if ($role !== 'admin') {
                        header("Location: dashboard.php");
                        exit;
                    }
                }

                header("Location: admin.php?status=success&msg=Data user berhasil diperbarui.");
                exit;
            }
        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $error_msg = $e->getMessage();
        }
    }
}

// 3. Aksi Penambahan User Baru
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_user'])) {
    $username = trim(htmlspecialchars($_POST['username'] ?? ''));
    $password = $_POST['password'] ?? '';
    $role = $_POST['role'] ?? 'member';

    $result = register_user($pdo, $username, $password, $role);
    if ($result['status']) {
        header("Location: admin.php?status=success&msg=" . urlencode("User baru '{$username}' berhasil ditambahkan!"));
        exit;
    } else {
        $error_msg = $result['message'];
    }
}

// Ambil data user yang sedang diedit jika ada
$editing_user = null;
if (isset($_GET['edit_id'])) {
    try {
        $stmt = $pdo->prepare("SELECT id, username, role FROM users WHERE id = ?");
        $stmt->execute([$_GET['edit_id']]);
        $editing_user = $stmt->fetch();
    } catch (PDOException $e) {
        $error_msg = "Gagal mengambil data user edit: " . $e->getMessage();
    }
}

// Ambil semua daftar user untuk ditampilkan di tabel
try {
    $stmt_all = $pdo->query("SELECT id, username, role, created_at FROM users ORDER BY role ASC, username ASC");
    $all_users = $stmt_all->fetchAll();

    // Hitung statistik user
    $stats = ['admin' => 0, 'leader' => 0, 'member' => 0, 'total' => 0];
    foreach ($all_users as $u) {
        $stats[$u['role']] = ($stats[$u['role']] ?? 0) + 1;
        $stats['total']++;
    }
} catch (PDOException $e) {
    die("Kesalahan database: " . $e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manajemen User - Admin WorkTim</title>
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
                <div class="flex items-center gap-3 group">
                    <div class="w-9 h-9 rounded-xl bg-gradient-to-tr from-indigo-500 to-violet-500 flex items-center justify-center shadow-lg shadow-indigo-500/20 group-hover:scale-105 transition-transform duration-300">
                        <svg class="w-4.5 h-4.5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4"></path>
                        </svg>
                    </div>
                    <span class="text-xl font-extrabold tracking-tight bg-gradient-to-r from-white to-indigo-300 bg-clip-text text-transparent">WorkTim <span class="text-xs font-semibold px-2 py-0.5 rounded bg-rose-500 text-white uppercase ml-1">Admin Panel</span></span>
                </div>
            </div>

            <!-- Profile Info & Logout -->
            <div class="flex items-center gap-4">
                <div class="flex flex-col items-end text-right">
                    <span class="text-sm font-semibold text-white"><?= htmlspecialchars($user['username']) ?></span>
                    <span class="text-[10px] text-rose-400 font-bold uppercase tracking-wider">Super Administrator</span>
                </div>
                <div class="w-px h-8 bg-slate-800"></div>
                <a href="logout.php" class="p-2.5 rounded-xl hover:bg-rose-500/10 text-slate-400 hover:text-rose-400 transition-all" title="Logout">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"></path></svg>
                </a>
            </div>
        </div>
    </header>

    <!-- Main Admin Area -->
    <main class="max-w-7xl w-full mx-auto px-6 py-8 flex-grow z-10 relative">
        
        <!-- Header Info -->
        <div class="mb-8">
            <h1 class="text-3xl font-extrabold tracking-tight mb-2">Manajemen Akun Pengguna</h1>
            <p class="text-sm text-slate-400">Tambah akun Ketua Tim atau Anggota, ganti password, ubah peran, atau hapus akses.</p>
        </div>

        <!-- Alert Notification -->
        <?php if (!empty($success_msg)): ?>
            <div class="mb-6 p-4 rounded-xl bg-emerald-500/10 border border-emerald-500/20 text-emerald-300 text-sm flex items-start gap-2">
                <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                <span><?= $success_msg ?></span>
            </div>
        <?php endif; ?>

        <?php if (!empty($error_msg)): ?>
            <div class="mb-6 p-4 rounded-xl bg-rose-500/10 border border-rose-500/20 text-rose-300 text-sm flex items-start gap-2">
                <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path></svg>
                <span><?= $error_msg ?></span>
            </div>
        <?php endif; ?>

        <!-- Statistik User -->
        <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-8">
            <div class="glass-card p-4 rounded-2xl border border-slate-800">
                <span class="block text-slate-500 text-[10px] font-bold uppercase mb-1">Total Pengguna</span>
                <span class="text-2xl font-bold text-white"><?= $stats['total'] ?></span>
            </div>
            <div class="glass-card p-4 rounded-2xl border border-slate-800">
                <span class="block text-slate-500 text-[10px] font-bold uppercase mb-1">Anggota Tim (Member)</span>
                <span class="text-2xl font-bold text-emerald-400"><?= $stats['member'] ?></span>
            </div>
            <div class="glass-card p-4 rounded-2xl border border-slate-800">
                <span class="block text-slate-500 text-[10px] font-bold uppercase mb-1">Ketua Tim (Leader)</span>
                <span class="text-2xl font-bold text-indigo-400"><?= $stats['leader'] ?></span>
            </div>
            <div class="glass-card p-4 rounded-2xl border border-slate-800">
                <span class="block text-slate-500 text-[10px] font-bold uppercase mb-1">Administrator</span>
                <span class="text-2xl font-bold text-rose-400"><?= $stats['admin'] ?></span>
            </div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-8 items-start">
            
            <!-- FORM TAMBAH / EDIT USER -->
            <div class="glass-dark p-6 rounded-3xl border border-white/10 shadow-xl">
                <?php if ($editing_user): ?>
                    <!-- Form Edit User -->
                    <h3 class="text-xl font-bold mb-1 text-white">Edit Akun Pengguna</h3>
                    <p class="text-xs text-slate-400 mb-6">Ubah data akun pengguna ID #<?= $editing_user['id'] ?></p>

                    <form method="POST" action="admin.php" class="space-y-4">
                        <input type="hidden" name="edit_id" value="<?= $editing_user['id'] ?>">

                        <div>
                            <label for="edit_username" class="block text-xs font-semibold text-slate-300 uppercase tracking-wider mb-2">Username</label>
                            <input type="text" name="username" id="edit_username" value="<?= htmlspecialchars($editing_user['username']) ?>" required
                                   class="w-full px-4 py-3 rounded-xl bg-slate-900 border border-slate-700 text-white text-sm focus:outline-none focus:border-indigo-500">
                        </div>

                        <div>
                            <label for="edit_password" class="block text-xs font-semibold text-slate-300 uppercase tracking-wider mb-2">Password Baru (Opsional)</label>
                            <input type="password" name="password" id="edit_password"
                                   class="w-full px-4 py-3 rounded-xl bg-slate-900 border border-slate-700 text-white text-sm focus:outline-none focus:border-indigo-500"
                                   placeholder="Kosongkan jika tidak diganti">
                        </div>

                        <div>
                            <label for="edit_role" class="block text-xs font-semibold text-slate-300 uppercase tracking-wider mb-2">Peran Akun (Role)</label>
                            <div class="relative">
                                <select name="role" id="edit_role" required
                                        class="w-full px-4 py-3 rounded-xl bg-slate-900 border border-slate-700 text-white text-sm focus:outline-none focus:border-indigo-500 appearance-none cursor-pointer">
                                    <option value="member" <?= $editing_user['role'] === 'member' ? 'selected' : '' ?>>Anggota (Member)</option>
                                    <option value="leader" <?= $editing_user['role'] === 'leader' ? 'selected' : '' ?>>Ketua Tim (Leader)</option>
                                    <option value="admin" <?= $editing_user['role'] === 'admin' ? 'selected' : '' ?>>Admin</option>
                                </select>
                                <div class="pointer-events-none absolute inset-y-0 right-0 flex items-center px-4 text-slate-400">
                                    <svg class="w-4.5 h-4.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path></svg>
                                </div>
                            </div>
                        </div>

                        <div class="pt-2 flex gap-3">
                            <a href="admin.php"
                               class="w-1/2 py-3 rounded-xl glass hover:bg-white/5 text-slate-300 font-semibold text-center text-sm transition-all">
                                Batal
                            </a>
                            <button type="submit" name="edit_user"
                                    class="w-1/2 py-3 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white font-semibold text-sm transition-all shadow-lg shadow-indigo-600/25">
                                Simpan
                            </button>
                        </div>
                    </form>
                <?php else: ?>
                    <!-- Form Tambah User -->
                    <h3 class="text-xl font-bold mb-1 text-white">Tambah User Baru</h3>
                    <p class="text-xs text-slate-400 mb-6">Daftarkan pengguna baru dengan peran yang ditentukan.</p>

                    <form method="POST" action="admin.php" class="space-y-4">
                        <div>
                            <label for="add_username" class="block text-xs font-semibold text-slate-300 uppercase tracking-wider mb-2">Username</label>
                            <input type="text" name="username" id="add_username" required
                                   class="w-full px-4 py-3 rounded-xl bg-slate-900 border border-slate-700 text-white text-sm focus:outline-none focus:border-indigo-500"
                                   placeholder="Username baru...">
                        </div>

                        <div>
                            <label for="add_password" class="block text-xs font-semibold text-slate-300 uppercase tracking-wider mb-2">Password</label>
                            <input type="password" name="password" id="add_password" required
                                   class="w-full px-4 py-3 rounded-xl bg-slate-900 border border-slate-700 text-white text-sm focus:outline-none focus:border-indigo-500"
                                   placeholder="Minimal 6 karakter...">
                        </div>

                        <div>
                            <label for="add_role" class="block text-xs font-semibold text-slate-300 uppercase tracking-wider mb-2">Peran Akun (Role)</label>
                            <div class="relative">
                                <select name="role" id="add_role" required
                                        class="w-full px-4 py-3 rounded-xl bg-slate-900 border border-slate-700 text-white text-sm focus:outline-none focus:border-indigo-500 appearance-none cursor-pointer">
                                    <option value="member" selected>Anggota (Member)</option>
                                    <option value="leader">Ketua Tim (Leader)</option>
                                    <option value="admin">Admin</option>
                                </select>
                                <div class="pointer-events-none absolute inset-y-0 right-0 flex items-center px-4 text-slate-400">
                                    <svg class="w-4.5 h-4.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path></svg>
                                </div>
                            </div>
                        </div>

                        <button type="submit" name="add_user"
                                class="w-full py-3.5 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white font-semibold text-sm transition-all shadow-lg shadow-indigo-600/25 active:scale-[0.98]">
                            Daftarkan Pengguna
                        </button>
                    </form>
                <?php endif; ?>
            </div>

            <!-- TABEL DAFTAR USER -->
            <div class="lg:col-span-2 glass-dark p-6 rounded-3xl border border-white/10 shadow-xl overflow-x-auto">
                <h3 class="text-xl font-bold mb-4 text-white">Daftar Akun Pengguna</h3>
                
                <table class="w-full text-left text-xs border-collapse">
                    <thead>
                        <tr class="border-b border-slate-800 text-slate-400">
                            <th class="py-3 px-4">ID</th>
                            <th class="py-3 px-4">Username</th>
                            <th class="py-3 px-4">Peran (Role)</th>
                            <th class="py-3 px-4">Terdaftar Pada</th>
                            <th class="py-3 px-4 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-800/60 text-slate-300">
                        <?php foreach ($all_users as $u): ?>
                            <?php 
                            $role_colors = [
                                'admin' => 'bg-rose-500/10 text-rose-300 border-rose-500/20',
                                'leader' => 'bg-indigo-500/10 text-indigo-300 border-indigo-500/20',
                                'member' => 'bg-emerald-500/10 text-emerald-300 border-emerald-500/20'
                            ];
                            $role_name = [
                                'admin' => 'Admin',
                                'leader' => 'Ketua Tim',
                                'member' => 'Anggota'
                            ];
                            $role_class = $role_colors[$u['role']] ?? 'bg-slate-800 text-slate-300 border-slate-700';
                            $role_txt = $role_name[$u['role']] ?? $u['role'];
                            ?>
                            <tr class="hover:bg-white/2 transition-colors">
                                <td class="py-3.5 px-4 font-semibold text-slate-500">#<?= $u['id'] ?></td>
                                <td class="py-3.5 px-4 font-bold text-white"><?= htmlspecialchars($u['username']) ?></td>
                                <td class="py-3.5 px-4">
                                    <span class="px-2.5 py-0.5 rounded border text-[10px] font-semibold tracking-wider capitalize <?= $role_class ?>">
                                        <?= $role_txt ?>
                                    </span>
                                </td>
                                <td class="py-3.5 px-4 text-slate-400"><?= date('d/m/Y H:i', strtotime($u['created_at'])) ?></td>
                                <td class="py-3.5 px-4 text-right flex justify-end gap-2">
                                    <!-- Edit -->
                                    <a href="admin.php?edit_id=<?= $u['id'] ?>" 
                                       class="p-2 rounded-xl bg-slate-850 hover:bg-indigo-600/20 border border-slate-800 hover:border-indigo-500/30 text-slate-300 hover:text-indigo-300 transition-all font-bold"
                                       title="Edit User">
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"></path></svg>
                                    </a>
                                    <!-- Hapus -->
                                    <?php if ($u['id'] != $user['id']): ?>
                                        <a href="admin.php?action=delete_user&id=<?= $u['id'] ?>" 
                                           onclick="return confirm('Apakah Anda yakin ingin menghapus user ini?')"
                                           class="p-2 rounded-xl bg-slate-850 hover:bg-rose-600/20 border border-slate-800 hover:border-rose-500/30 text-slate-300 hover:text-rose-300 transition-all font-bold"
                                           title="Hapus User">
                                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path></svg>
                                        </a>
                                    <?php else: ?>
                                        <span class="p-2 rounded-xl bg-slate-900 border border-slate-850 text-slate-600 cursor-not-allowed" title="Tidak dapat menghapus akun Anda sendiri">
                                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path></svg>
                                        </span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

        </div>

    </main>

    <!-- Footer -->
    <footer class="w-full max-w-7xl mx-auto px-6 py-6 border-t border-slate-800/60 text-center text-xs text-slate-500 z-10 relative">
        <p>&copy; <?= date('Y') ?> WorkTim. Dibuat dengan antarmuka PHP & Tailwind CSS modern.</p>
    </footer>

</body>
</html>
