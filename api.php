<?php
// Teacher Evaluation System API
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once 'config/database.php';
require_once 'config/auth.php';

$database = new Database();
$db = $database->getConnection();
$auth = new Auth($database);

// Get request method and endpoint
$method = $_SERVER['REQUEST_METHOD'];
$request = explode('/', trim($_SERVER['PATH_INFO'] ?? '', '/'));

// Helper function to get JSON input
function getJsonInput() {
    $input = file_get_contents('php://input');
    return json_decode($input, true);
}

// Helper function to send JSON response
function jsonResponse($data, $statusCode = 200) {
    http_response_code($statusCode);
    echo json_encode($data);
    exit;
}

// Extract token from header
$headers = getallheaders();
$token = $headers['Authorization'] ?? $headers['Authorization'] ?? null;

if ($token) {
    $token = str_replace('Bearer ', '', $token);
    $userData = $auth->verifyToken($token);
} else {
    $userData = null;
}

// Route handling
$endpoint = $request[0] ?? '';

// Also support query parameter ?action=endpoint
if (empty($endpoint) && isset($_GET['action'])) {
    $actionParam = $_GET['action'];
    // Extract just the endpoint name (before any &)
    $endpoint = explode('&', $actionParam)[0];
}

// Simple test endpoint
if ($endpoint === 'test' || $endpoint === 'ai-analysis-debug') {
    jsonResponse(['success' => true, 'message' => 'API is working!', 'debug' => ['endpoint' => $endpoint, 'method' => $method, 'role' => $userData['role'] ?? 'not logged in']]);
}

switch ($endpoint) {
    // Authentication endpoints
    case 'login':
        if ($method === 'POST') {
            $data = getJsonInput();
            $result = $auth->login($data['email'] ?? '', $data['password'] ?? '');
            jsonResponse($result, $result['success'] ? 200 : 401);
        }
        break;

    case 'register':
        if ($method === 'POST') {
            $data = getJsonInput();
            
            // Check if email already exists
            $existing = $database->getOne("SELECT id FROM users WHERE email = ?", [$data['email'] ?? '']);
            if ($existing) {
                jsonResponse(['success' => false, 'message' => 'Email already registered'], 400);
            }
            
            $password = password_hash($data['password'] ?? 'password123', PASSWORD_DEFAULT);
            $role = $data['role'] ?? 'student';
            $name = $data['name'] ?? '';
            $email = $data['email'] ?? '';
            
            try {
                $result = $database->insert(
                    "INSERT INTO users (name, email, password, role, program_id) VALUES (?, ?, ?, ?, ?)",
                    [$name, $email, $password, $role, $data['program_id'] ?? null]
                );
                
                if ($result['success']) {
                    $userId = $result['insert_id'];
                    
                    // If registering as teacher, also add to teachers table
                    if ($role === 'teacher') {
                        $programId = $data['program_id'] ?? 1;
                        $teacherResult = $database->insert(
                            "INSERT INTO teachers (user_id, program_id, employee_id) VALUES (?, ?, ?)",
                            [$userId, $programId, 'EMP' . str_pad($userId, 4, '0', STR_PAD_LEFT)]
                        );
                        if (!$teacherResult['success']) {
                            // Rollback user creation
                            $database->delete("DELETE FROM users WHERE id = ?", [$userId]);
                            jsonResponse(['success' => false, 'message' => 'Failed to create teacher record: ' . ($teacherResult['error'] ?? 'Unknown error')], 500);
                        }
                    }
                    
                    $auth->logAction($userId, 'USER_REGISTERED', 'New user registered');
                    jsonResponse(['success' => true, 'message' => 'Registration successful!']);
                } else {
                    jsonResponse(['success' => false, 'message' => 'Registration failed: ' . ($result['error'] ?? 'Unknown error')], 500);
                }
            } catch (Exception $e) {
                jsonResponse(['success' => false, 'message' => 'Error: ' . $e->getMessage()], 500);
            }
        }
        break;
    
    // Forgot password
    case 'forgot-password':
        if ($method === 'POST') {
            $data = getJsonInput();
            $email = $data['email'] ?? '';
            
            if (empty($email)) {
                jsonResponse(['success' => false, 'message' => 'Email is required'], 400);
            }
            
            // Check if user exists
            $user = $database->getOne("SELECT id, name FROM users WHERE email = ?", [$email]);
            
            if (!$user) {
                // Don't reveal whether the email exists or not
                jsonResponse(['success' => true, 'message' => 'If the email exists, a password reset link will be sent.']);
            }
            
            // Generate reset token
            $resetToken = bin2hex(random_bytes(32));
            $tokenExpiry = date('Y-m-d H:i:s', strtotime('+1 hour'));
            
            // Store reset token in database
            $database->update(
                "UPDATE users SET reset_token = ?, reset_token_expiry = ? WHERE id = ?",
                [$resetToken, $tokenExpiry, $user['id']]
            );
            
            // In a production system, you would send an email here
            // For this demo, we'll return the reset link
            $resetLink = "http://" . $_SERVER['HTTP_HOST'] . dirname($_SERVER['REQUEST_URI']) . "/reset-password.php?token=" . $resetToken;
            
            // Log the reset request
            $auth->logAction($user['id'], 'PASSWORD_RESET_REQUESTED', 'Password reset requested');
            
            jsonResponse([
                'success' => true, 
                'message' => 'If the email exists, a password reset link will be sent.',
                'debug' => 'Reset link: ' . $resetLink // Remove in production
            ]);
        }
        break;
        
    case 'logout':
        if ($method === 'POST' && $userData) {
            $result = $auth->logout($token);
            jsonResponse($result);
        }
        break;
        
    case 'me':
        if ($method === 'GET' && $userData) {
            $user = $auth->getUser($userData['user_id']);
            jsonResponse([
                'success' => true,
                'user' => [
                    'id' => $user['id'],
                    'name' => $user['name'],
                    'email' => $user['email'],
                    'role' => $user['role']
                ]
            ]);
        }
        break;
    
    // Evaluation forms
    case 'evaluation-forms':
        if ($method === 'GET') {
            $forms = $database->query("SELECT * FROM evaluation_forms WHERE is_active = 1");
            jsonResponse(['success' => true, 'data' => $forms['data']]);
        }
        break;
    
    // Teachers
    case 'teachers':
        if ($method === 'GET') {
            $query = "
                SELECT t.*, u.name, u.email, p.name as program_name 
                FROM teachers t 
                JOIN users u ON t.user_id = u.id 
                LEFT JOIN programs p ON t.program_id = p.id
            ";
            
            if ($userData && $userData['role'] === 'program_head') {
                $user = $auth->getUser($userData['user_id']);
                $programId = $user['program_id'] ?? 0;
                if ($programId) {
                    $query .= " WHERE t.program_id = " . intval($programId);
                }
            }
            
            $result = $database->query($query);
            jsonResponse(['success' => true, 'data' => $result['data']]);
        } elseif (($method === 'PUT' || $method === 'POST') && $userData && $userData['role'] === 'admin') {
            $data = getJsonInput();
            $teacherId = $data['id'] ?? 0;
            $name = $data['name'] ?? '';
            $email = $data['email'] ?? '';
            $programId = $data['program_id'] ?? 1;
            
            if (!$teacherId || !$name || !$email) {
                jsonResponse(['success' => false, 'message' => 'Teacher ID, name, and email are required'], 400);
            }
            
            try {
                // Get the user_id from teachers table
                $teacher = $database->getOne("SELECT user_id FROM teachers WHERE id = ?", [$teacherId]);
                if (!$teacher) {
                    jsonResponse(['success' => false, 'message' => 'Teacher not found'], 404);
                }
                
                // Update user table
                $database->update(
                    "UPDATE users SET name = ?, email = ? WHERE id = ?",
                    [$name, $email, $teacher['user_id']]
                );
                
                // Update teachers table
                $database->update(
                    "UPDATE teachers SET program_id = ? WHERE id = ?",
                    [$programId, $teacherId]
                );
                
                jsonResponse(['success' => true, 'message' => 'Teacher updated successfully']);
            } catch (Exception $e) {
                jsonResponse(['success' => false, 'message' => 'Error updating teacher: ' . $e->getMessage()], 500);
            }
        } elseif ($method === 'DELETE' && $userData && $userData['role'] === 'admin') {
            $data = getJsonInput();
            $teacherId = $data['id'] ?? $_GET['id'] ?? 0;
            
            if (!$teacherId) {
                jsonResponse(['success' => false, 'message' => 'Teacher ID required'], 400);
            }
            
            try {
                // Get the user_id from teachers table
                $teacher = $database->getOne("SELECT user_id FROM teachers WHERE id = ?", [$teacherId]);
                if (!$teacher) {
                    jsonResponse(['success' => false, 'message' => 'Teacher not found'], 404);
                }
                
                $userId = $teacher['user_id'];
                
                // Delete evaluations first
                $database->delete("DELETE FROM evaluations WHERE teacher_id = ?", [$teacherId]);
                
                // Delete teacher assignments
                $database->delete("DELETE FROM teacher_assignments WHERE teacher_id = ?", [$teacherId]);
                
                // Delete from teachers table
                $database->delete("DELETE FROM teachers WHERE id = ?", [$teacherId]);
                
                // Delete from users table
                $database->delete("DELETE FROM users WHERE id = ?", [$userId]);
                
                jsonResponse(['success' => true, 'message' => 'Teacher deleted successfully']);
            } catch (Exception $e) {
                jsonResponse(['success' => false, 'message' => 'Error deleting teacher: ' . $e->getMessage()], 500);
            }
        }
        break;
    
    // Student assigned teachers
    case 'my-teachers':
        if ($method === 'GET' && $userData && $userData['role'] === 'student') {
            $result = $database->query("
                SELECT t.*, u.name, u.email, p.name as program_name 
                FROM teachers t 
                JOIN users u ON t.user_id = u.id 
                LEFT JOIN programs p ON t.program_id = p.id
                JOIN teacher_assignments ta ON t.id = ta.teacher_id
                WHERE ta.student_id = ?
            ", [$userData['user_id']]);
            jsonResponse(['success' => true, 'data' => $result['data']]);
        }
        break;
    
    // Submit evaluation
    case 'evaluations':
        if ($method === 'POST' && $userData) {
            $data = getJsonInput();
            
            $teacherId = $data['teacher_id'] ?? 0;
            $scores = $data['scores'] ?? [];
            $comments = $data['comments'] ?? '';
            $roleType = $userData['role'];
            
            // Validate role type
            if (!in_array($roleType, ['student', 'program_head', 'dean'])) {
                jsonResponse(['success' => false, 'message' => 'Invalid role for evaluation'], 400);
            }
            
            // Calculate total score
            $totalScore = array_sum($scores) / count($scores);
            
            // Insert evaluation
            $result = $database->insert(
                "INSERT INTO evaluations (evaluator_id, teacher_id, role_type, scores, total_score, comments, is_anonymous, academic_year, semester) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)",
                [
                    $userData['user_id'],
                    $teacherId,
                    $roleType,
                    json_encode($scores),
                    $totalScore,
                    $comments,
                    $roleType === 'student' ? 1 : 0,
                    date('Y') . '-' . (date('Y') + 1),
                    '1st Semester'
                ]
            );
            
            if ($result['success']) {
                $auth->logAction($userData['user_id'], 'EVALUATION_SUBMITTED', "Evaluation submitted for teacher ID: $teacherId");
                jsonResponse(['success' => true, 'message' => 'Evaluation submitted successfully']);
            } else {
                jsonResponse(['success' => false, 'message' => 'Failed to submit evaluation'], 500);
            }
        }
        break;
    
    // Get evaluation results for a teacher
    case 'evaluation-results':
        if ($method === 'GET' && $userData) {
            $teacherId = $_GET['teacher_id'] ?? 0;
            
            // Get weighted scores
            $result = $database->query("
                SELECT 
                    role_type,
                    AVG(total_score) as avg_score,
                    COUNT(*) as count
                FROM evaluations 
                WHERE teacher_id = ?
                GROUP BY role_type
            ", [$teacherId]);
            
            $scores = [
                'student' => ['avg' => 0, 'count' => 0, 'weight' => 0.50],
                'program_head' => ['avg' => 0, 'count' => 0, 'weight' => 0.30],
                'dean' => ['avg' => 0, 'count' => 0, 'weight' => 0.20]
            ];
            
            foreach ($result['data'] as $row) {
                $scores[$row['role_type']]['avg'] = floatval($row['avg_score']);
                $scores[$row['role_type']]['count'] = intval($row['count']);
            }
            
            // Calculate composite score
            $compositeScore = 
                ($scores['student']['avg'] * $scores['student']['weight']) +
                ($scores['program_head']['avg'] * $scores['program_head']['weight']) +
                ($scores['dean']['avg'] * $scores['dean']['weight']);
            
            jsonResponse([
                'success' => true,
                'data' => [
                    'scores' => $scores,
                    'composite_score' => round($compositeScore, 2),
                    'total_evaluations' => array_sum(array_column($result['data'], 'count'))
                ]
            ]);
        }
        break;
    
    // Dashboard data
    case 'dashboard':
        if ($method === 'GET' && $userData) {
            $role = $userData['role'];
            
            if ($role === 'admin') {
                // Admin dashboard
                $totalEvaluations = $database->getOne("SELECT COUNT(*) as count FROM evaluations");
                $totalUsers = $database->getOne("SELECT COUNT(*) as count FROM users");
                $totalTeachers = $database->getOne("SELECT COUNT(*) as count FROM teachers");
                
                // Recent activity
                $recentEvaluations = $database->query("
                    SELECT e.*, u.name as evaluator_name, t.user_id as teacher_user_id
                    FROM evaluations e
                    JOIN users u ON e.evaluator_id = u.id
                    JOIN teachers t ON e.teacher_id = t.id
                    ORDER BY e.created_at DESC LIMIT 10
                ");
                
                // Evaluations by role
                $byRole = $database->query("
                    SELECT role_type, COUNT(*) as count FROM evaluations GROUP BY role_type
                ");
                
                jsonResponse([
                    'success' => true,
                    'data' => [
                        'total_evaluations' => $totalEvaluations['count'],
                        'total_users' => $totalUsers['count'],
                        'total_teachers' => $totalTeachers['count'],
                        'recent_evaluations' => $recentEvaluations['data'],
                        'by_role' => $byRole['data']
                    ]
                ]);
            } elseif ($role === 'dean') {
                // Dean dashboard - all programs
                $programs = $database->query("
                    SELECT p.*, 
                        COUNT(DISTINCT t.id) as teacher_count,
                        AVG(e.total_score) as avg_score
                    FROM programs p
                    LEFT JOIN teachers t ON p.id = t.program_id
                    LEFT JOIN evaluations e ON t.id = e.teacher_id
                    GROUP BY p.id
                ");
                
                // Teacher rankings
                $teachers = $database->query("
                    SELECT t.id, u.name, p.name as program, 
                        AVG(e.total_score) as composite_score,
                        COUNT(e.id) as evaluation_count
                    FROM teachers t
                    JOIN users u ON t.user_id = u.id
                    LEFT JOIN programs p ON t.program_id = p.id
                    LEFT JOIN evaluations e ON t.id = e.teacher_id
                    GROUP BY t.id
                    ORDER BY composite_score DESC
                    LIMIT 10
                ");
                
                jsonResponse([
                    'success' => true,
                    'data' => [
                        'programs' => $programs['data'],
                        'teacher_rankings' => $teachers['data']
                    ]
                ]);
            } elseif ($role === 'program_head') {
                // Program head dashboard
                $user = $auth->getUser($userData['user_id']);
                $programId = $user['program_id'] ?? 0;
                
                if (!$programId) {
                    jsonResponse(['success' => false, 'message' => 'Program not assigned to this user. Please contact admin.'], 400);
                }
                
                $teachers = $database->query("
                    SELECT t.id, u.name, 
                        AVG(e.total_score) as composite_score,
                        COUNT(e.id) as evaluation_count
                    FROM teachers t
                    JOIN users u ON t.user_id = u.id
                    LEFT JOIN evaluations e ON t.id = e.teacher_id
                    WHERE t.program_id = ?
                    GROUP BY t.id
                    ORDER BY composite_score DESC
                ", [$programId]);
                
                $programAvg = $database->getOne("
                    SELECT AVG(e.total_score) as avg_score
                    FROM evaluations e
                    JOIN teachers t ON e.teacher_id = t.id
                    WHERE t.program_id = ?
                ", [$programId]);
                
                jsonResponse([
                    'success' => true,
                    'data' => [
                        'teachers' => $teachers['data'],
                        'program_average' => $programAvg['avg_score'] ?? 0
                    ]
                ]);
            } elseif ($role === 'teacher') {
                // Teacher dashboard - get teacher's evaluations
                $teacher = $database->getOne("SELECT id FROM teachers WHERE user_id = ?", [$userData['user_id']]);
                
                if ($teacher) {
                    $teacherId = $teacher['id'];
                    
                    // Get scores by role
                    $scoresResult = $database->query("
                        SELECT 
                            role_type,
                            AVG(total_score) as avg_score,
                            COUNT(*) as count
                        FROM evaluations 
                        WHERE teacher_id = ?
                        GROUP BY role_type
                    ", [$teacherId]);
                    
                    $scores = [
                        'student' => ['avg' => 0, 'count' => 0],
                        'program_head' => ['avg' => 0, 'count' => 0],
                        'dean' => ['avg' => 0, 'count' => 0]
                    ];
                    
                    $totalScore = 0;
                    $totalCount = 0;
                    
                    foreach ($scoresResult['data'] as $row) {
                        $scores[$row['role_type']]['avg'] = floatval($row['avg_score']);
                        $scores[$row['role_type']]['count'] = intval($row['count']);
                        $totalScore += floatval($row['avg_score']) * intval($row['count']);
                        $totalCount += intval($row['count']);
                    }
                    
                    $compositeScore = $totalCount > 0 ? ($totalScore / $totalCount) : 0;
                    
                    jsonResponse([
                        'success' => true,
                        'data' => [
                            'composite_score' => round($compositeScore, 2),
                            'total_evaluations' => $totalCount,
                            'scores' => $scores
                        ]
                    ]);
                } else {
                    jsonResponse([
                        'success' => true,
                        'data' => [
                            'composite_score' => 0,
                            'total_evaluations' => 0,
                            'scores' => [
                                'student' => ['avg' => 0, 'count' => 0],
                                'program_head' => ['avg' => 0, 'count' => 0],
                                'dean' => ['avg' => 0, 'count' => 0]
                            ]
                        ]
                    ]);
                }
            } elseif ($role === 'student') {
                // Student dashboard - pending evaluations
                $pending = $database->query("
                    SELECT t.id, u.name, p.name as program
                    FROM teachers t
                    JOIN users u ON t.user_id = u.id
                    LEFT JOIN programs p ON t.program_id = p.id
                    JOIN teacher_assignments ta ON t.id = ta.teacher_id
                    WHERE ta.student_id = ?
                    AND t.id NOT IN (
                        SELECT teacher_id FROM evaluations 
                        WHERE evaluator_id = ? AND role_type = 'student'
                    )
                ", [$userData['user_id'], $userData['user_id']]);
                
                $completed = $database->query("
                    SELECT e.id, e.teacher_id, u.name as teacher_name, e.created_at
                    FROM evaluations e
                    JOIN teachers t ON e.teacher_id = t.id
                    JOIN users u ON t.user_id = u.id
                    WHERE e.evaluator_id = ? AND e.role_type = 'student'
                    ORDER BY e.created_at DESC
                ", [$userData['user_id']]);
                
                jsonResponse([
                    'success' => true,
                    'data' => [
                        'pending_evaluations' => $pending['data'],
                        'completed_count' => count($completed['data']),
                        'completed_evaluations' => $completed['data']
                    ]
                ]);
            }
        }
        break;
    
    // Reports
    case 'reports':
        if ($method === 'GET' && $userData && in_array($userData['role'], ['admin', 'dean', 'program_head'])) {
            $format = $_GET['format'] ?? 'json';
            $teacherId = $_GET['teacher_id'] ?? null;
            $role = $userData['role'];
            $userProgramId = null;
            
            // Get program_id for program_head
            if ($role === 'program_head') {
                $user = $auth->getUser($userData['user_id']);
                $userProgramId = $user['program_id'] ?? 0;
                // Don't block - just show all if no program assigned
            }
            
            if ($teacherId) {
                // Single teacher report
                $result = $database->query("
                    SELECT t.id, u.name, p.name as program,
                        AVG(CASE WHEN e.role_type = 'student' THEN e.total_score END) as student_avg,
                        AVG(CASE WHEN e.role_type = 'program_head' THEN e.total_score END) as program_head_avg,
                        AVG(CASE WHEN e.role_type = 'dean' THEN e.total_score END) as dean_avg,
                        COUNT(e.id) as total_evaluations
                    FROM teachers t
                    JOIN users u ON t.user_id = u.id
                    LEFT JOIN programs p ON t.program_id = p.id
                    LEFT JOIN evaluations e ON t.id = e.teacher_id
                    WHERE t.id = ?
                    GROUP BY t.id
                ", [$teacherId]);
                
                if (!empty($result['data'])) {
                    $row = $result['data'][0];
                    $finalScore = 
                        (($row['student_avg'] ?? 0) * 0.50) +
                        (($row['program_head_avg'] ?? 0) * 0.30) +
                        (($row['dean_avg'] ?? 0) * 0.20);
                    
                    $row['final_score'] = round($finalScore, 2);
                    $row['student_avg'] = round($row['student_avg'] ?? 0, 2);
                    $row['program_head_avg'] = round($row['program_head_avg'] ?? 0, 2);
                    $row['dean_avg'] = round($row['dean_avg'] ?? 0, 2);
                }
                
                jsonResponse(['success' => true, 'data' => $result['data']]);
            } else {
                // All teachers report
                $query = "
                    SELECT t.id, u.name, p.name as program,
                        AVG(CASE WHEN e.role_type = 'student' THEN e.total_score END) as student_avg,
                        AVG(CASE WHEN e.role_type = 'program_head' THEN e.total_score END) as program_head_avg,
                        AVG(CASE WHEN e.role_type = 'dean' THEN e.total_score END) as dean_avg,
                        COUNT(e.id) as total_evaluations
                    FROM teachers t
                    JOIN users u ON t.user_id = u.id
                    LEFT JOIN programs p ON t.program_id = p.id
                    LEFT JOIN evaluations e ON t.id = e.teacher_id
                ";
                
                // Add WHERE clause for program_head
                if ($role === 'program_head' && $userProgramId) {
                    $query .= " WHERE t.program_id = " . intval($userProgramId);
                }
                
                $query .= " GROUP BY t.id";
                
                try {
                    $result = $database->query($query);
                    
                    $data = [];
                    foreach ($result['data'] as $row) {
                        $finalScore = 
                            (($row['student_avg'] ?? 0) * 0.50) +
                            (($row['program_head_avg'] ?? 0) * 0.30) +
                            (($row['dean_avg'] ?? 0) * 0.20);
                        
                        $row['final_score'] = round($finalScore, 2);
                        $row['student_avg'] = round($row['student_avg'] ?? 0, 2);
                        $row['program_head_avg'] = round($row['program_head_avg'] ?? 0, 2);
                        $row['dean_avg'] = round($row['dean_avg'] ?? 0, 2);
                        $data[] = $row;
                    }
                    
                    // Sort by final_score in PHP
                    usort($data, function($a, $b) {
                        return $b['final_score'] - $a['final_score'];
                    });
                    
                    jsonResponse(['success' => true, 'data' => $data]);
                } catch (Exception $e) {
                    jsonResponse(['success' => false, 'message' => 'Database error: ' . $e->getMessage()], 500);
                }
            }
        }
        break;
    
    // AI Analysis
    case 'ai-analysis':
        if ($method === 'GET' && $userData && in_array($userData['role'], ['admin', 'dean', 'program_head'])) {
            
            // Simple AI analysis - just return sample insights for now
            jsonResponse([
                'success' => true,
                'insights' => [
                    'overall' => 'AI Analysis is working. This feature analyzes teacher evaluation data to provide insights.',
                    'topPerformers' => [],
                    'needsImprovement' => [],
                    'detailedInsights' => [],
                    'recommendations' => [
                        'This is a placeholder. Complete the implementation with actual evaluation data.',
                        'Ensure teachers have been evaluated before running analysis.'
                    ]
                ]
            ]);
        }
        break;
    
    // Audit logs (admin only)
    case 'audit-logs':
        if ($method === 'GET' && $userData && $userData['role'] === 'admin') {
            $limit = $_GET['limit'] ?? 50;
            $result = $database->query("
                SELECT al.*, u.name as user_name
                FROM audit_logs al
                LEFT JOIN users u ON al.user_id = u.id
                ORDER BY al.created_at DESC
                LIMIT ?
            ", [$limit]);
            
            jsonResponse(['success' => true, 'data' => $result['data']]);
        }
        break;
    
    // Users management (admin only)
    case 'users':
        if ($method === 'GET' && $userData && $userData['role'] === 'admin') {
            $result = $database->query("SELECT id, name, email, role, program_id, created_at FROM users");
            jsonResponse(['success' => true, 'data' => $result['data']]);
        } elseif ($method === 'POST' && $userData && $userData['role'] === 'admin') {
            $data = getJsonInput();
            $password = password_hash($data['password'] ?? 'password123', PASSWORD_DEFAULT);
            
            $result = $database->insert(
                "INSERT INTO users (name, email, password, role, program_id) VALUES (?, ?, ?, ?, ?)",
                [$data['name'], $data['email'], $password, $data['role'], $data['program_id'] ?? null]
            );
            
            if ($result['success']) {
                $auth->logAction($userData['user_id'], 'USER_CREATED', "Created user: " . $data['email']);
                jsonResponse(['success' => true, 'message' => 'User created successfully']);
            } else {
                jsonResponse(['success' => false, 'message' => 'Failed to create user'], 500);
            }
        }
        break;
    
    // Programs
    case 'programs':
        if ($method === 'GET') {
            $result = $database->query("SELECT * FROM programs");
            jsonResponse(['success' => true, 'data' => $result['data']]);
        } elseif ($method === 'POST' && $userData && $userData['role'] === 'admin') {
            $data = getJsonInput();
            $result = $database->insert(
                "INSERT INTO programs (name, code, dean_id) VALUES (?, ?, ?)",
                [$data['name'], $data['code'], $data['dean_id'] ?? null]
            );
            jsonResponse(['success' => $result['success'], 'message' => $result['success'] ? 'Program created' : ($result['error'] ?? 'Failed to create program')]);
        } elseif ($method === 'DELETE' && $userData && $userData['role'] === 'admin') {
            $id = $_GET['id'] ?? 0;
            $result = $database->delete("DELETE FROM programs WHERE id = ?", [$id]);
            jsonResponse(['success' => $result['success']]);
        }
        break;
    
    // Teacher assignments
    case 'assignments':
        if ($method === 'GET' && $userData && $userData['role'] === 'admin') {
            $result = $database->query("
                SELECT ta.*, u_student.name as student_name, u_teacher.name as teacher_name
                FROM teacher_assignments ta
                JOIN users u_student ON ta.student_id = u_student.id
                JOIN teachers t ON ta.teacher_id = t.id
                JOIN users u_teacher ON t.user_id = u_teacher.id
            ");
            jsonResponse(['success' => true, 'data' => $result['data']]);
        } elseif ($method === 'POST' && $userData && $userData['role'] === 'admin') {
            $data = getJsonInput();
            $result = $database->insert(
                "INSERT INTO teacher_assignments (teacher_id, student_id, academic_year, semester) VALUES (?, ?, ?, ?)",
                [$data['teacher_id'], $data['student_id'], $data['academic_year'] ?? date('Y'), $data['semester'] ?? 'Fall']
            );
            jsonResponse(['success' => $result['success']]);
        } elseif ($method === 'DELETE' && $userData && $userData['role'] === 'admin') {
            // Support ID in both query string and request body
            $id = $_GET['id'] ?? 0;
            if (!$id && isset($_GET['action'])) {
                // Extract ID from action parameter if present (e.g., assignments&id=123)
                $parts = explode('&', $_GET['action']);
                foreach ($parts as $part) {
                    if (strpos($part, 'id=') === 0) {
                        $id = substr($part, 3);
                        break;
                    }
                }
            }
            if (!$id) {
                // Try to get from request body
                $body = getJsonInput();
                $id = $body['id'] ?? 0;
            }
            if (!$id) {
                jsonResponse(['success' => false, 'message' => 'Assignment ID required'], 400);
            }
            try {
                $result = $database->delete("DELETE FROM teacher_assignments WHERE id = ?", [$id]);
                jsonResponse(['success' => $result['success'], 'message' => $result['success'] ? 'Assignment deleted' : 'Failed to delete']);
            } catch (Exception $e) {
                jsonResponse(['success' => false, 'message' => 'Error: ' . $e->getMessage()], 500);
            }
        } else {
            // Debug info for debugging the issue
            $debugMsg = 'Method: ' . $method . ', UserData: ' . ($userData ? json_encode($userData) : 'null');
            jsonResponse(['success' => false, 'message' => 'Invalid request. ' . $debugMsg], 400);
        }
        break;
    
    
    // Teacher responses
    case 'teacher-responses':
        header('Content-Type: application/json');
        
        // Debug: log userData
        error_log("teacher-responses called. userData: " . json_encode($userData));
        
        // Must be logged in
        if (!$userData) {
            jsonResponse(['success' => false, 'message' => 'Authentication required'], 401);
        }
        
        // Must be a teacher
        if ($userData['role'] !== 'teacher') {
            jsonResponse(['success' => false, 'message' => 'Only teachers can view this. Your role is: ' . $userData['role']], 403);
        }
        
        try {
            // Get teacher by user_id
            $teacherUserId = $userData['user_id'];
            
            // Check if user exists in users table
            $userCheck = $database->getOne("SELECT id, name FROM users WHERE id = ?", [$teacherUserId]);
            if (!$userCheck) {
                jsonResponse(['success' => false, 'message' => 'User not found: ' . $teacherUserId], 404);
            }
            
            $sql = "SELECT id, name FROM teachers WHERE user_id = ?";
            $result = $database->query($sql, [$teacherUserId]);
            
            if (empty($result['data'])) {
                jsonResponse(['success' => true, 'data' => [], 'debug' => ['error' => 'No teacher record for user_id: ' . $teacherUserId, 'user' => $userCheck]]);
            }
            
            $teacher = $result['data'][0];
            $teacherId = $teacher['id'];
            
            // Check if evaluations table exists and has data
            $evalSql = "SELECT e.*, u.name as evaluator_name FROM evaluations e LEFT JOIN users u ON e.evaluator_id = u.id WHERE e.teacher_id = ? ORDER BY e.created_at DESC";
            $evalResult = $database->query($evalSql, [$teacherId]);
            
            jsonResponse(['success' => true, 'data' => $evalResult['data'], 'debug' => ['teacher_id' => $teacherId, 'count' => count($evalResult['data'])]]);
        } catch (Exception $e) {
            jsonResponse(['success' => false, 'message' => 'Error: ' . $e->getMessage()], 500);
        }
        break;

    // Reminders
    case 'reminders':
        if ($method === 'GET' && $userData && $userData['role'] === 'admin') {
            $result = $database->query("
                SELECT r.*, u.name as user_name, u.email
                FROM email_reminders r
                JOIN users u ON r.user_id = u.id
                ORDER BY r.scheduled_at DESC
            ");
            jsonResponse(['success' => true, 'data' => $result['data']]);
        } elseif ($method === 'POST' && $userData && $userData['role'] === 'admin') {
            $data = getJsonInput();
            $result = $database->insert(
                "INSERT INTO email_reminders (user_id, reminder_type, message, scheduled_at) VALUES (?, ?, ?, ?)",
                [$data['user_id'], $data['type'], $data['message'], $data['scheduled_at']]
            );
            jsonResponse(['success' => $result['success']]);
        }
        break;
    
    default:
        jsonResponse(['success' => false, 'message' => 'Endpoint not found: ' . $endpoint], 404);
}

// Close database connection
$db->close();
?>
