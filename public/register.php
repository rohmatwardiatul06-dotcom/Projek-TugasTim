<?php
require_once __DIR__ . '/auth_helper.php';

// Jika sudah login, redirect langsung ke dashboard
if (is_logged_in()) {
    header("Location: dashboard.php");
    exit;
}

$error_msg = '';
$success_msg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = $_POST['username'] ?? '';
    $password = $_POST['password'] ?? '';
    $role = $_POST['role'] ?? 'member';
    
    $result = register_user($pdo, $username, $password, $role);
    if ($result['status']) {
        header("Location: login.php?registered=1");
        exit;
    } else {
        $error_msg = $result['message'];
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Daftar - WorkTim</title>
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
    <div class="absolute top-[10%] left-[-10%] w-[400px] h-[400px] rounded-full bg-indigo-600/10 blur-[100px] pointer-events-none"></div>
    <div class="absolute bottom-[10%] right-[-10%] w-[400px] h-[400px] rounded-full bg-violet-600/10 blur-[100px] pointer-events-none"></div>

    <!-- Header -->
    <header class="w-full max-w-7xl mx-auto px-6 py-5 flex items-center justify-between z-10 relative">
        <a href="index.php" class="flex items-center gap-3 group">
            <div class="w-10 h-10 rounded-xl bg-gradient-to-tr from-indigo-500 to-violet-500 flex items-center justify-center shadow-lg shadow-indigo-500/20 group-hover:scale-105 transition-transform duration-300">
                <svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4"></path>
                </svg>
            </div>
            <span class="text-2xl font-extrabold tracking-tight bg-gradient-to-r from-white to-indigo-300 bg-clip-text text-transparent">WorkTim</span>
        </a>
        <a href="login.php" class="text-sm font-semibold text-indigo-400 hover:text-indigo-300 transition-colors">Sudah punya akun? Masuk</a>
    </header>

    <!-- Form Section -->
    <main class="flex-grow flex items-center justify-center px-4 py-8 z-10 relative">
        <div class="w-full max-w-md">
            <!-- Glassmorphism Card -->
            <div class="glass p-8 rounded-3xl shadow-2xl shadow-indigo-950/20 border border-white/10">
                <h2 class="text-3xl font-extrabold mb-2 bg-gradient-to-r from-white via-indigo-100 to-indigo-300 bg-clip-text text-transparent">Daftar Akun Baru</h2>
                <p class="text-sm text-slate-400 mb-6">Bergabung dengan WorkTim dan mulailah berkolaborasi secara efisien.</p>

                <!-- Alert Message -->
                <?php if (!empty($error_msg)): ?>
                    <div class="mb-5 p-4 rounded-xl bg-rose-500/10 border border-rose-500/20 text-rose-300 text-sm flex items-start gap-2">
                        <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path></svg>
                        <span><?= htmlspecialchars($error_msg) ?></span>
                    </div>
                <?php endif; ?>

                <form method="POST" action="register.php" class="space-y-5">
                    <div>
                        <label for="username" class="block text-xs font-semibold text-slate-300 uppercase tracking-wider mb-2">Username</label>
                        <input type="text" name="username" id="username" required
                               class="w-full px-4 py-3.5 rounded-xl bg-slate-900/60 border border-slate-700/60 text-white placeholder-slate-500 focus:outline-none focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500 transition-all text-sm"
                               placeholder="Buat username unik">
                    </div>

                    <div>
                        <label for="password" class="block text-xs font-semibold text-slate-300 uppercase tracking-wider mb-2">Password</label>
                        <input type="password" name="password" id="password" required
                               class="w-full px-4 py-3.5 rounded-xl bg-slate-900/60 border border-slate-700/60 text-white placeholder-slate-500 focus:outline-none focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500 transition-all text-sm"
                               placeholder="Minimal 6 karakter">
                    </div>

                    <div>
                        <label for="role" class="block text-xs font-semibold text-slate-300 uppercase tracking-wider mb-2">Pilih Peran Akun</label>
                        <div class="relative">
                            <select name="role" id="role" required
                                    class="w-full px-4 py-3.5 rounded-xl bg-slate-900 border border-slate-700/60 text-white focus:outline-none focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500 transition-all text-sm appearance-none cursor-pointer">
                                <option value="member" selected>Anggota Tim (Member)</option>
                                <option value="leader">Ketua Tim (Team Leader)</option>
                            </select>
                            <div class="pointer-events-none absolute inset-y-0 right-0 flex items-center px-4 text-slate-400">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path></svg>
                            </div>
                        </div>
                        <p class="text-[11px] text-slate-500 mt-1.5">
                            * Ketua Tim dapat membuat dan mengedit tugas, sedangkan Anggota mengerjakan tugas yang diberikan.
                        </p>
                    </div>

                    <button type="submit"
                            class="w-full py-3.5 rounded-xl bg-indigo-600 hover:bg-indigo-500 active:scale-[0.98] text-white font-semibold transition-all shadow-lg shadow-indigo-600/30 text-sm">
                        Daftar Akun
                    </button>
                </form>
            </div>
        </div>
    </main>

    <!-- Footer -->
    <footer class="w-full max-w-7xl mx-auto px-6 py-6 border-t border-slate-800/60 text-center text-xs text-slate-500 z-10 relative">
        <p>&copy; <?= date('Y') ?> WorkTim. Dibuat dengan antarmuka PHP & Tailwind CSS modern.</p>
    </footer>

</body>
</html>
