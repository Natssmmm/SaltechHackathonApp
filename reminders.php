<?php
// Automated Email Reminders - Run via cron job
// Setup: Add to crontab: 0 9 * * * /path/to/php /path/to/reminders.php

require_once 'config/database.php';
require_once 'config/auth.php';

$database = new Database();
$db = $database->getConnection();
$auth = new Auth($database);

echo "Checking for pending evaluations and sending reminders...\n";

$academicYear = date('Y');
$semester = 'Fall';

// Get students who haven't completed all evaluations
$studentsResult = $db->query("
    SELECT u.id, u.name, u.email, COUNT(DISTINCT ta.teacher_id) as total_teachers,
           COUNT(DISTINCT e.teacher_id) as evaluated
    FROM users u
    JOIN teacher_assignments ta ON u.id = ta.student_id
    LEFT JOIN evaluations e ON u.id = e.evaluator_id AND e.role_type = 'student'
    WHERE u.role = 'student' AND ta.academic_year = '$academicYear' AND ta.semester = '$semester'
    GROUP BY u.id
    HAVING evaluated < total_teachers
");

echo "Found " . $studentsResult->num_rows . " students with pending evaluations\n";

while ($student = $studentsResult->fetch_assoc()) {
    $pending = $student['total_teachers'] - $student['evaluated'];
    $message = "Reminder: Please complete your teacher evaluations before the deadline. You have $pending evaluation(s) remaining.";
    
    // Log reminder (in production, send actual email here)
    $db->query("
        INSERT INTO email_reminders (user_id, reminder_type, message, scheduled_at, sent_at, is_sent)
        VALUES ({$student['id']}, 'student_reminder', '$message', NOW(), NOW(), 1)
    ");
    
    echo "Reminder sent to {$student['email']}: $message\n";
}

// Get program heads who haven't completed evaluations
$phResult = $db->query("
    SELECT u.id, u.name, u.email, COUNT(DISTINCT t.id) as total_teachers,
           COUNT(DISTINCT e.teacher_id) as evaluated
    FROM users u
    JOIN teachers t ON t.program_id = u.program_id
    LEFT JOIN evaluations e ON e.evaluator_id = u.id AND e.role_type = 'program_head'
    WHERE u.role = 'program_head'
    GROUP BY u.id
    HAVING evaluated < total_teachers OR evaluated IS NULL
");

echo "Found " . $phResult->num_rows . " program heads with pending evaluations\n";

while ($ph = $phResult->fetch_assoc()) {
    $message = "Program head evaluation for faculty is pending. Please complete your evaluations.";
    
    $db->query("
        INSERT INTO email_reminders (user_id, reminder_type, message, scheduled_at, sent_at, is_sent)
        VALUES ({$ph['id']}, 'program_head_reminder', '$message', NOW(), NOW(), 1)
    ");
    
    echo "Reminder sent to {$ph['email']}: $message\n";
}

// Log cron execution
$auth->logAction(null, 'CRON_REMINDERS', 'Automated reminder cron job executed');

echo "\nReminder job completed!\n";

$db->close();
?>
