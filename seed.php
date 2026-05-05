<?php
// Database Seeder - Run this file once to populate sample data

require_once 'config/database.php';

$database = new Database();
$db = $database->getConnection();

echo "Seeding database...\n";

// Check if data already exists
$check = $database->getOne("SELECT COUNT(*) as count FROM programs");
if ($check && $check['count'] > 0) {
    echo "Database already contains data. To reseed, drop all tables and re-import database.sql\n";
    echo "Current data:\n";
    
    $users = $database->query("SELECT COUNT(*) as count FROM users");
    echo "- Users: " . $users['data'][0]['count'] . "\n";
    
    $teachers = $database->query("SELECT COUNT(*) as count FROM teachers");
    echo "- Teachers: " . $teachers['data'][0]['count'] . "\n";
    
    exit;
}

// Create programs
$programs = [
    ['name' => 'Computer Science', 'code' => 'CS'],
    ['name' => 'Business Administration', 'code' => 'BA'],
    ['name' => 'Engineering', 'code' => 'ENG']
];

foreach ($programs as $program) {
    $database->insert("INSERT INTO programs (name, code) VALUES (?, ?)", [$program['name'], $program['code']]);
}
echo "Created programs\n";

// Get program IDs
$cs = $database->getOne("SELECT id FROM programs WHERE code = 'CS'");
$ba = $database->getOne("SELECT id FROM programs WHERE code = 'BA'");
$eng = $database->getOne("SELECT id FROM programs WHERE code = 'ENG'");

// Create admin user
$password = password_hash('admin123', PASSWORD_DEFAULT);
$database->insert(
    "INSERT INTO users (name, email, password, role) VALUES (?, ?, ?, ?)",
    ['System Administrator', 'admin@edu.com', $password, 'admin']
);
echo "Created admin user: admin@edu.com / admin123\n";

// Create program heads
$ph_password = password_hash('ph123', PASSWORD_DEFAULT);
$database->insert(
    "INSERT INTO users (name, email, password, role, program_id) VALUES (?, ?, ?, ?, ?)",
    ['Dr. Sarah Johnson', 'sarah@edu.com', $ph_password, 'program_head', $cs['id']]
);
echo "Created program head: sarah@edu.com / ph123\n";

$database->insert(
    "INSERT INTO users (name, email, password, role, program_id) VALUES (?, ?, ?, ?, ?)",
    ['Dr. Michael Chen', 'michael@edu.com', $ph_password, 'program_head', $ba['id']]
);
echo "Created program head: michael@edu.com / ph123\n";

// Create dean
$dean_password = password_hash('dean123', PASSWORD_DEFAULT);
$database->insert(
    "INSERT INTO users (name, email, password, role) VALUES (?, ?, ?, ?)",
    ['Dr. Robert Williams', 'robert@edu.com', $dean_password, 'dean']
);
echo "Created dean: robert@edu.com / dean123\n";

// Create teachers
$teacher_password = password_hash('teacher123', PASSWORD_DEFAULT);

$teachers = [
    ['name' => 'Prof. John Smith', 'email' => 'john@edu.com', 'program_id' => $cs['id']],
    ['name' => 'Prof. Emily Davis', 'email' => 'emily@edu.com', 'program_id' => $cs['id']],
    ['name' => 'Prof. Mark Wilson', 'email' => 'mark@edu.com', 'program_id' => $ba['id']],
    ['name' => 'Prof. Lisa Brown', 'email' => 'lisa@edu.com', 'program_id' => $ba['id']],
    ['name' => 'Prof. David Lee', 'email' => 'david@edu.com', 'program_id' => $eng['id']],
];

foreach ($teachers as $teacher) {
    // Create user
    $database->insert(
        "INSERT INTO users (name, email, password, role, program_id) VALUES (?, ?, ?, ?, ?)",
        [$teacher['name'], $teacher['email'], $teacher_password, 'teacher', $teacher['program_id']]
    );
    
    // Get user ID
    $user = $database->getOne("SELECT id FROM users WHERE email = ?", [$teacher['email']]);
    
    // Create teacher record
    $database->insert(
        "INSERT INTO teachers (user_id, name, email, program_id) VALUES (?, ?, ?, ?)",
        [$user['id'], $teacher['name'], $teacher['email'], $teacher['program_id']]
    );
    echo "Created teacher: " . $teacher['email'] . " / teacher123\n";
}

// Create students
$student_password = password_hash('student123', PASSWORD_DEFAULT);

$students = [
    ['name' => 'Alice Anderson', 'email' => 'alice@student.edu', 'program_id' => $cs['id']],
    ['name' => 'Bob Baker', 'email' => 'bob@student.edu', 'program_id' => $cs['id']],
    ['name' => 'Carol Clark', 'email' => 'carol@student.edu', 'program_id' => $cs['id']],
    ['name' => 'David Davis', 'email' => 'david@student.edu', 'program_id' => $ba['id']],
    ['name' => 'Eve Evans', 'email' => 'eve@student.edu', 'program_id' => $ba['id']],
    ['name' => 'Frank Foster', 'email' => 'frank@student.edu', 'program_id' => $eng['id']],
    ['name' => 'Grace Garcia', 'email' => 'grace@student.edu', 'program_id' => $eng['id']],
    ['name' => 'Henry Harris', 'email' => 'henry@student.edu', 'program_id' => $cs['id']],
];

foreach ($students as $student) {
    $database->insert(
        "INSERT INTO users (name, email, password, role, program_id) VALUES (?, ?, ?, ?, ?)",
        [$student['name'], $student['email'], $student_password, 'student', $student['program_id']]
    );
    echo "Created student: " . $student['email'] . " / student123\n";
}

// Get all teachers for assignments
$all_teachers = $database->query("SELECT id FROM teachers");
$all_students = $database->query("SELECT id FROM users WHERE role = 'student'");

// Create teacher assignments for students
foreach ($all_students['data'] as $student) {
    // Assign 2-3 teachers to each student
    $teacher_count = rand(2, 3);
    $assigned_teachers = array_rand(array_flip(array_column($all_teachers['data'], 'id')), $teacher_count);
    
    if (!is_array($assigned_teachers)) {
        $assigned_teachers = [$assigned_teachers];
    }
    
    foreach ($assigned_teachers as $teacher_id) {
        $database->insert(
            "INSERT INTO teacher_assignments (teacher_id, student_id, semester, academic_year) VALUES (?, ?, ?, ?)",
            [$teacher_id, $student['id'], '1st Semester', '2025-2026']
        );
    }
}
echo "Created teacher assignments\n";

echo "\n========================================\n";
echo "Database seeded successfully!\n";
echo "========================================\n";
echo "\n=== Login Credentials ===\n";
echo "Admin: admin@edu.com / admin123\n";
echo "Program Head: sarah@edu.com / ph123\n";
echo "Dean: robert@edu.com / dean123\n";
echo "Teacher: john@edu.com / teacher123\n";
echo "Student: alice@student.edu / student123\n";

$db->close();
?>
