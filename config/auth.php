<?php
// JWT Authentication Configuration
class Auth {
    private $db;
    private $secretKey = 'teacher_eval_secret_key_2024';
    private $algorithm = 'HS256';
    
    public function __construct($db) {
        $this->db = $db;
    }
    
    // Generate JWT token
    public function generateToken($userId, $role) {
        $header = base64_encode(json_encode(['alg' => $this->algorithm, 'typ' => 'JWT']));
        $payload = base64_encode(json_encode([
            'user_id' => $userId,
            'role' => $role,
            'iat' => time(),
            'exp' => time() + (24 * 60 * 60) // 24 hours
        ]));
        
        $signature = hash_hmac('sha256', "$header.$payload", $this->secretKey);
        $token = "$header.$payload.$signature";
        
        // Store token in database
        $expiresAt = date('Y-m-d H:i:s', time() + (24 * 60 * 60));
        $this->db->insert(
            "INSERT INTO sessions (user_id, token, expires_at) VALUES (?, ?, ?)",
            [$userId, $token, $expiresAt]
        );
        
        return $token;
    }
    
    // Verify JWT token
    public function verifyToken($token) {
        $parts = explode('.', $token);
        
        if (count($parts) !== 3) {
            return null;
        }
        
        [$header, $payload, $signature] = $parts;
        
        $expectedSignature = hash_hmac('sha256', "$header.$payload", $this->secretKey);
        
        if ($signature !== $expectedSignature) {
            return null;
        }
        
        $payloadData = json_decode(base64_decode($payload), true);
        
        if (!$payloadData || $payloadData['exp'] < time()) {
            return null;
        }
        
        // Check if token exists in database and not expired
        $result = $this->db->getOne(
            "SELECT * FROM sessions WHERE token = ? AND expires_at > NOW()",
            [$token]
        );
        
        if (!$result) {
            return null;
        }
        
        return $payloadData;
    }
    
    // User login
    public function login($email, $password) {
        $user = $this->db->getOne(
            "SELECT * FROM users WHERE email = ?",
            [$email]
        );
        
        if (!$user) {
            return ['success' => false, 'message' => 'Invalid credentials'];
        }
        
        if (!password_verify($password, $user['password'])) {
            return ['success' => false, 'message' => 'Invalid credentials'];
        }
        
        $token = $this->generateToken($user['id'], $user['role']);
        
        // Log the login action
        $this->logAction($user['id'], 'LOGIN', 'User logged in');
        
        return [
            'success' => true,
            'token' => $token,
            'user' => [
                'id' => $user['id'],
                'name' => $user['name'],
                'email' => $user['email'],
                'role' => $user['role']
            ]
        ];
    }
    
    // Logout
    public function logout($token) {
        $this->db->delete("DELETE FROM sessions WHERE token = ?", [$token]);
        return ['success' => true];
    }
    
    // Get user by ID
    public function getUser($userId) {
        return $this->db->getOne("SELECT * FROM users WHERE id = ?", [$userId]);
    }
    
    // Log action to audit trail
    public function logAction($userId, $action, $description = '') {
        $ipAddress = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
        $userAgent = $_SERVER['HTTP_USER_AGENT'] ?? 'unknown';
        
        $this->db->insert(
            "INSERT INTO audit_logs (user_id, action, description, ip_address, user_agent) VALUES (?, ?, ?, ?, ?)",
            [$userId, $action, $description, $ipAddress, $userAgent]
        );
    }
    
    // Check role permission
    public function hasPermission($userRole, $requiredRole) {
        $roles = ['student' => 1, 'program_head' => 2, 'dean' => 3, 'admin' => 4];
        
        if (!isset($roles[$userRole]) || !isset($roles[$requiredRole])) {
            return false;
        }
        
        return $roles[$userRole] >= $roles[$requiredRole];
    }
}
?>
