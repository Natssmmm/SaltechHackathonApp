<?php
require_once 'config/database.php';

$database = new Database();
$db = $database->getConnection();

echo "Creating admin user...\n";

// Check if admin exists
$existing = $database->getOne("SELECT id FROM users WHERE role = 'admin'");

if ($existing) {
    echo "Admin user already exists!\n";
    echo "Email: admin@edu.com\n";
    echo "Password: admin123\n";
} else {
    $password = password_hash('admin123', PASSWORD_DEFAULT);
    $result = $database->insert(
        "INSERT INTO users (name, email, password, role) VALUES (?, ?, ?, ?)",
        ['System Administrator', 'admin@edu.com', $password, 'admin']
    );
    
    if ($result['success']) {
        echo "Admin user created successfully!\n";
        echo "Email: admin@edu.com\n";
        echo "Password: admin123\n";
    } else {
        echo "Failed to create admin user\n";
    }
}

$db->close();
?>
