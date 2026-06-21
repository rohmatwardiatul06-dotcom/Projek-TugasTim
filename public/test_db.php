<?php
header("Content-Type: text/plain");
echo "=== WORKTIM DATABASE DIAGNOSTIC ===\n\n";

echo "1. Checking PDO MySQL Extension...\n";
if (extension_loaded('pdo_mysql')) {
    echo "✔ PDO MySQL extension is INSTALLED and ACTIVE.\n\n";
} else {
    echo "✘ PDO MySQL extension is MISSING. Please enable 'extension=pdo_mysql' in your php.ini.\n\n";
    exit;
}

$host = 'localhost';
$db_user = 'root';
$db_pass = '';
$db_name = 'worktim';

echo "2. Testing Connection to MySQL Host ($host) with user '$db_user'...\n";
try {
    $pdo = new PDO("mysql:host=$host", $db_user, $db_pass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    echo "✔ Successfully connected to MySQL server.\n\n";
    
    echo "3. Checking database '$db_name'...\n";
    $stmt = $pdo->query("SHOW DATABASES LIKE '$db_name'");
    $db_exists = $stmt->fetch();
    
    if ($db_exists) {
        echo "✔ Database '$db_name' EXISTS.\n\n";
        
        // Connect to it
        $pdo = new PDO("mysql:host=$host;dbname=$db_name;charset=utf8mb4", $db_user, $db_pass);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        
        echo "4. Checking tables in '$db_name'...\n";
        $tables = ['users', 'tasks', 'task_docs'];
        foreach ($tables as $t) {
            $stmt = $pdo->query("SHOW TABLES LIKE '$t'");
            if ($stmt->fetch()) {
                echo "  ✔ Table '$t' EXISTS.\n";
            } else {
                echo "  ✘ Table '$t' is MISSING.\n";
            }
        }
        
        echo "\n5. Fetching users count...\n";
        $stmt = $pdo->query("SELECT role, COUNT(*) as count FROM users GROUP BY role");
        $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if ($results) {
            foreach ($results as $row) {
                echo "  - Role '{$row['role']}': {$row['count']} user(s)\n";
            }
        } else {
            echo "  ⚠ No users found in 'users' table.\n";
        }
        
    } else {
        echo "✘ Database '$db_name' does NOT exist. Accessing index.php or db.php will attempt to create it automatically.\n";
    }

} catch (PDOException $e) {
    echo "✘ CONNECTION FAILED!\n";
    echo "Error Message: " . $e->getMessage() . "\n\n";
    echo "Troubleshooting Tips:\n";
    echo "- Check if your XAMPP / Laragon MySQL service is started and running.\n";
    echo "- Verify if you use 'root' as the username and '' (empty) as the password.\n";
    echo "- If you use a different password, edit the database credentials in 'public/db.php'.\n";
}
