<?php
// Cek kelengkapan ekstensi PDO MySQL
if (!extension_loaded('pdo_mysql') && !class_exists('PDO')) {
    die("Error: Ekstensi PDO MySQL tidak terpasang di server PHP Anda. Pastikan driver php_pdo_mysql aktif di php.ini.");
}

$host = 'localhost';
$db_user = 'root';
$db_pass = '';
$db_name = 'worktim';

try {
    // Koneksi awal tanpa nama database untuk membuat database jika belum ada
    $pdo = new PDO("mysql:host=$host", $db_user, $db_pass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    // Buat database jika belum ada
    $pdo->exec("CREATE DATABASE IF NOT EXISTS `$db_name` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;");
    
    // Koneksi ke database utama
    $pdo = new PDO("mysql:host=$host;dbname=$db_name;charset=utf8mb4", $db_user, $db_pass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

    // Buat tabel-tabel jika belum ada (Skema MySQL/phpMyAdmin)
    
    // 1. Tabel users
    $pdo->exec("CREATE TABLE IF NOT EXISTS users (
        id INT AUTO_INCREMENT PRIMARY KEY,
        username VARCHAR(50) UNIQUE NOT NULL,
        password VARCHAR(255) NOT NULL,
        role ENUM('admin', 'leader', 'member') NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

    // 2. Tabel tasks
    $pdo->exec("CREATE TABLE IF NOT EXISTS tasks (
        id INT AUTO_INCREMENT PRIMARY KEY,
        title VARCHAR(255) NOT NULL,
        description TEXT,
        deadline DATE,
        priority ENUM('high', 'medium', 'low') NOT NULL,
        status ENUM('belum_mulai', 'sedang_dikerjakan', 'uji_peninjauan', 'selesai') NOT NULL,
        assigned_to INT NULL,
        assigned_role ENUM('leader', 'member') NULL,
        created_by INT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (assigned_to) REFERENCES users(id) ON DELETE SET NULL,
        FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

    // 3. Tabel task_docs (Bukti Dokumentasi)
    $pdo->exec("CREATE TABLE IF NOT EXISTS task_docs (
        id INT AUTO_INCREMENT PRIMARY KEY,
        task_id INT NOT NULL,
        user_id INT NOT NULL,
        status_at VARCHAR(50) NOT NULL,
        notes TEXT,
        file_path VARCHAR(255) NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (task_id) REFERENCES tasks(id) ON DELETE CASCADE,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

    // 4. Tabel groups (Kelompok)
    $pdo->exec("CREATE TABLE IF NOT EXISTS groups (
        id INT AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(100) NOT NULL,
        leader_id INT NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (leader_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

    // 5. Tabel invitations (Undangan Kelompok)
    $pdo->exec("CREATE TABLE IF NOT EXISTS invitations (
        id INT AUTO_INCREMENT PRIMARY KEY,
        group_id INT NOT NULL,
        user_id INT NOT NULL,
        status ENUM('pending', 'accepted', 'rejected') DEFAULT 'pending',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (group_id) REFERENCES groups(id) ON DELETE CASCADE,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

    // Tambah kolom group_id ke tabel users jika belum ada
    $check_users_group = $pdo->query("SHOW COLUMNS FROM users LIKE 'group_id'");
    if (!$check_users_group->fetch()) {
        $pdo->exec("ALTER TABLE users ADD COLUMN group_id INT NULL, ADD CONSTRAINT fk_users_group_id FOREIGN KEY (group_id) REFERENCES groups(id) ON DELETE SET NULL;");
    }

    // Tambah kolom group_id ke tabel tasks jika belum ada
    $check_tasks_group = $pdo->query("SHOW COLUMNS FROM tasks LIKE 'group_id'");
    if (!$check_tasks_group->fetch()) {
        $pdo->exec("ALTER TABLE tasks ADD COLUMN group_id INT NULL, ADD CONSTRAINT fk_tasks_group_id FOREIGN KEY (group_id) REFERENCES groups(id) ON DELETE CASCADE;");
    }

    // Buat folder uploads jika belum ada
    $uploads_dir = __DIR__ . '/uploads';
    if (!file_exists($uploads_dir)) {
        mkdir($uploads_dir, 0777, true);
    }

    // Cek dan buat data default jika tabel kosong
    $stmt = $pdo->query("SELECT COUNT(*) as count FROM users");
    $user_count = $stmt->fetch()['count'];

    if ($user_count == 0) {
        // Seed akun default (password default: username123)
        $users = [
            ['admin', password_hash('admin123', PASSWORD_BCRYPT), 'admin'],
            ['leader', password_hash('leader123', PASSWORD_BCRYPT), 'leader'],
            ['member', password_hash('member123', PASSWORD_BCRYPT), 'member'],
            ['budi', password_hash('budi123', PASSWORD_BCRYPT), 'member'],
            ['ani', password_hash('ani123', PASSWORD_BCRYPT), 'member']
        ];

        $insert = $pdo->prepare("INSERT INTO users (username, password, role) VALUES (?, ?, ?)");
        foreach ($users as $u) {
            $insert->execute($u);
        }

        // Seed tugas awal untuk demo
        $insert_task = $pdo->prepare("INSERT INTO tasks (title, description, deadline, priority, status, assigned_to, assigned_role, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
        
        $insert_task->execute([
            'Membuat Wireframe UI WorkTim',
            'Buat desain wireframe halaman login, dashboard, dan detail tugas dengan gaya glassmorphism.',
            date('Y-m-d', strtotime('+3 days')),
            'medium',
            'belum_mulai',
            4, // Budi (member)
            'member',
            2  // Leader
        ]);

        $insert_task->execute([
            'Slicing HTML & Tailwind CSS',
            'Lakukan slicing halaman login & register menggunakan Tailwind CSS versi 3. Tambahkan efek blur dan rounded card.',
            date('Y-m-d', strtotime('+5 days')),
            'high',
            'sedang_dikerjakan',
            5, // Ani (member)
            'member',
            2  // Leader
        ]);

        $last_id = $pdo->lastInsertId();
        $insert_doc = $pdo->prepare("INSERT INTO task_docs (task_id, user_id, status_at, notes, file_path) VALUES (?, ?, ?, ?, ?)");
        $insert_doc->execute([
            $last_id,
            5, // Ani
            'sedang_dikerjakan',
            'Memulai slicing halaman login dan setup framework Tailwind. Selesai layout dasar.',
            null
        ]);

        $insert_task->execute([
            'Inisialisasi Database MySQL',
            'Buat database dan integrasikan ke website WorkTim menggunakan PDO MySQL.',
            date('Y-m-d', strtotime('-1 days')),
            'low',
            'uji_peninjauan',
            2, // Leader
            'leader',
            2  // Leader
        ]);

        $last_id2 = $pdo->lastInsertId();
        $insert_doc->execute([
            $last_id2,
            2, // Leader
            'sedang_dikerjakan',
            'Menulis skema tabel database MySQL dan script inisiasi otomatis.',
            null
        ]);
        $insert_doc->execute([
            $last_id2,
            2, // Leader
            'uji_peninjauan',
            'Database teruji dan bisa berjalan. Mengajukan untuk ditinjau oleh tim pengembang.',
            null
        ]);
    }
} catch (PDOException $e) {
    die("Koneksi database MySQL gagal: " . $e->getMessage() . ". Pastikan server MySQL (seperti XAMPP) Anda sudah diaktifkan.");
}
