<?php
define('PTSP_ACCESS', true);
require_once 'config.php';

// Start session if not already started
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

// Redirect if already logged in
if (isset($_SESSION['user_id'])) {
    header('Location: dashboard.php');
    exit;
}

$conn = getConnection();
$message = '';

// ===============================================
// LOGIN PROCESSING - PHP 5 Compatible
// ===============================================

if ($_POST && isset($_POST['action']) && $_POST['action'] == 'login') {
    try {
        $username = trim($_POST['username']);
        $password = $_POST['password'];
        $remember_me = isset($_POST['remember_me']);
        
        // Debug: Log login attempt
        error_log("Login attempt for username: " . $username);
        
        // Enhanced validation
        if (empty($username) || empty($password)) {
            throw new Exception('Username dan password harus diisi');
        }
        
        if (strlen($username) < 3) {
            throw new Exception('Username minimal 3 karakter');
        }
        
        if (strlen($password) < 6) {
            throw new Exception('Password minimal 6 karakter');
        }
        
        // Rate limiting check (simple implementation)
        $ip_address = $_SERVER['REMOTE_ADDR'];
        
        // Check if login_attempts table exists
        $table_check = mysqli_query($conn, "SHOW TABLES LIKE 'login_attempts'");
        $attempts_count = 0;
        
        if ($table_check && mysqli_num_rows($table_check) > 0) {
            $attempts_sql = "SELECT COUNT(*) as attempt_count FROM login_attempts 
                           WHERE ip_address = '" . mysqli_real_escape_string($conn, $ip_address) . "' 
                           AND created_at >= DATE_SUB(NOW(), INTERVAL 15 MINUTE)
                           AND success = 0";
            $attempts_result = mysqli_query($conn, $attempts_sql);
            
            if ($attempts_result) {
                $attempts_row = mysqli_fetch_assoc($attempts_result);
                $attempts_count = intval($attempts_row['attempt_count']);
                
                if ($attempts_count >= 5) {
                    throw new Exception('Terlalu banyak percobaan login gagal. Coba lagi dalam 15 menit.');
                }
            }
        }
        
        // User authentication query - Simplified for PHP 5
        $sql = "SELECT * FROM users 
                WHERE username = '" . mysqli_real_escape_string($conn, $username) . "' 
                AND status = 'aktif' 
                LIMIT 1";
        
        $result = mysqli_query($conn, $sql);
        
        // Debug: Check query result
        error_log("Login query executed. Rows found: " . ($result ? mysqli_num_rows($result) : 0));
        
        if (!$result || mysqli_num_rows($result) == 0) {
            // Log failed attempt if table exists
            if ($table_check && mysqli_num_rows($table_check) > 0) {
                $log_sql = "INSERT INTO login_attempts (username, ip_address, user_agent, success, created_at) 
                           VALUES ('" . mysqli_real_escape_string($conn, $username) . "', 
                                   '" . mysqli_real_escape_string($conn, $ip_address) . "',
                                   '" . mysqli_real_escape_string($conn, $_SERVER['HTTP_USER_AGENT']) . "',
                                   0, NOW())";
                mysqli_query($conn, $log_sql);
            }
            
            throw new Exception('Username tidak ditemukan atau akun tidak aktif');
        }
        
        $user = mysqli_fetch_assoc($result);
        
        // Debug: Log user found
        error_log("User found: " . $user['username'] . ", stored password: " . $user['password']);
        
        // Password verification (plain text comparison)
        $password_valid = ($password === $user['password']);
        
        // Debug: Log password comparison
        error_log("Password comparison - Input: '$password', Stored: '" . $user['password'] . "', Valid: " . ($password_valid ? 'YES' : 'NO'));
        
        if (!$password_valid) {
            // Log failed attempt if table exists
            if ($table_check && mysqli_num_rows($table_check) > 0) {
                $log_sql = "INSERT INTO login_attempts (username, ip_address, user_agent, success, created_at) 
                           VALUES ('" . mysqli_real_escape_string($conn, $username) . "', 
                                   '" . mysqli_real_escape_string($conn, $ip_address) . "',
                                   '" . mysqli_real_escape_string($conn, $_SERVER['HTTP_USER_AGENT']) . "',
                                   0, NOW())";
                mysqli_query($conn, $log_sql);
            }
            
            throw new Exception('Password salah');
        }
        
        // Generate session token using the renamed function
        $session_id = generateToken(32);
        $csrf_token = generateToken(32);
        
        // Set session variables
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['username'] = $user['username'];
        $_SESSION['nama'] = $user['nama'];
        $_SESSION['level'] = $user['level'];
        $_SESSION['bagian'] = isset($user['bagian']) ? $user['bagian'] : '';
        $_SESSION['jabatan'] = isset($user['jabatan']) ? $user['jabatan'] : '';
        $_SESSION['session_id'] = $session_id;
        $_SESSION['csrf_token'] = $csrf_token;
        $_SESSION['login_time'] = time();
        $_SESSION['ip_address'] = $ip_address;
        $_SESSION['user_agent'] = $_SERVER['HTTP_USER_AGENT'];
        
        // Update user's last login - check if columns exist
        $update_fields = array();
        $columns_result = mysqli_query($conn, "SHOW COLUMNS FROM users LIKE 'last_login'");
        if ($columns_result && mysqli_num_rows($columns_result) > 0) {
            $update_fields[] = "last_login = NOW()";
        }
        
        $columns_result = mysqli_query($conn, "SHOW COLUMNS FROM users LIKE 'login_count'");
        if ($columns_result && mysqli_num_rows($columns_result) > 0) {
            $update_fields[] = "login_count = IFNULL(login_count, 0) + 1";
        }
        
        $columns_result = mysqli_query($conn, "SHOW COLUMNS FROM users LIKE 'last_ip'");
        if ($columns_result && mysqli_num_rows($columns_result) > 0) {
            $update_fields[] = "last_ip = '" . mysqli_real_escape_string($conn, $ip_address) . "'";
        }
        
        if (!empty($update_fields)) {
            $update_sql = "UPDATE users SET " . implode(', ', $update_fields) . " WHERE id = " . intval($user['id']);
            mysqli_query($conn, $update_sql);
        }
        
        // Log successful login if table exists
        if ($table_check && mysqli_num_rows($table_check) > 0) {
            $success_log_sql = "INSERT INTO login_attempts (username, ip_address, user_agent, success, created_at) 
                               VALUES ('" . mysqli_real_escape_string($conn, $username) . "', 
                                       '" . mysqli_real_escape_string($conn, $ip_address) . "',
                                       '" . mysqli_real_escape_string($conn, $_SERVER['HTTP_USER_AGENT']) . "',
                                       1, NOW())";
            mysqli_query($conn, $success_log_sql);
        }
        
        // Log activity if function exists
        if (function_exists('logActivity')) {
            logActivity($user['id'], 'LOGIN', 'users', $user['id'], array(
                'login_method' => 'web',
                'user_agent' => $_SERVER['HTTP_USER_AGENT'],
                'ip_address' => $ip_address
            ));
        }
        
        // Handle remember me functionality if table exists
        if ($remember_me) {
            $remember_table_check = mysqli_query($conn, "SHOW TABLES LIKE 'user_remember_tokens'");
            if ($remember_table_check && mysqli_num_rows($remember_table_check) > 0) {
                $remember_token = generateToken(64);
                $remember_expiry = date('Y-m-d H:i:s', strtotime('+30 days'));
                
                $token_hash = sha1($remember_token);
                $remember_sql = "INSERT INTO user_remember_tokens (user_id, token, expires_at, created_at) 
                               VALUES (" . intval($user['id']) . ", 
                                       '" . mysqli_real_escape_string($conn, $token_hash) . "',
                                       '" . $remember_expiry . "', NOW())
                               ON DUPLICATE KEY UPDATE 
                               token = '" . mysqli_real_escape_string($conn, $token_hash) . "',
                               expires_at = '" . $remember_expiry . "'";
                mysqli_query($conn, $remember_sql);
                
                // Set secure cookie
                $secure = isset($_SERVER['HTTPS']) ? true : false;
                setcookie('remember_token', $remember_token, strtotime('+30 days'), '/', '', $secure, true);
            }
        }
        
        // Set success message
        $_SESSION['login_success'] = array(
            'message' => 'Selamat datang kembali, ' . $user['nama'] . '!',
            'timestamp' => time()
        );
        
        // Debug: Log successful login
        error_log("Login successful for user: " . $user['username']);
        
        // Redirect to dashboard
        header('Location: dashboard.php');
        exit;
        
    } catch (Exception $e) {
        // Debug: Log error
        error_log("Login error: " . $e->getMessage());
        
        $message = '<div class="alert alert-danger alert-dismissible fade show" role="alert">' .
                  '<i class="fas fa-exclamation-triangle me-2"></i>' . htmlspecialchars($e->getMessage()) .
                  '<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>';
    }
}

// ===============================================
// GET SYSTEM STATISTICS - PHP 5 Compatible
// ===============================================

$system_stats = array(
    'active_users' => 0,
    'surat_masuk_month' => 0,
    'surat_keluar_month' => 0,
    'disposisi_month' => 0,
    'active_today' => 0
);

// Get active users count
$stats_sql = "SELECT COUNT(*) as count FROM users WHERE status = 'aktif'";
$stats_result = mysqli_query($conn, $stats_sql);
if ($stats_result) {
    $stats_row = mysqli_fetch_assoc($stats_result);
    $system_stats['active_users'] = intval($stats_row['count']);
}

// Check optional tables and get their counts
$optional_tables = array(
    'surat_masuk' => array('surat_masuk_month', "SELECT COUNT(*) as count FROM surat_masuk WHERE MONTH(tanggal_terima) = MONTH(CURDATE())"),
    'surat_keluar' => array('surat_keluar_month', "SELECT COUNT(*) as count FROM surat_keluar WHERE MONTH(tanggal_surat) = MONTH(CURDATE())"),
    'disposisi' => array('disposisi_month', "SELECT COUNT(*) as count FROM disposisi WHERE MONTH(tanggal_disposisi) = MONTH(CURDATE())"),
    'activity_log' => array('active_today', "SELECT COUNT(DISTINCT user_id) as count FROM activity_log WHERE DATE(created_at) = CURDATE()")
);

foreach ($optional_tables as $table => $config) {
    $table_check = mysqli_query($conn, "SHOW TABLES LIKE '$table'");
    if ($table_check && mysqli_num_rows($table_check) > 0) {
        $result = mysqli_query($conn, $config[1]);
        if ($result) {
            $row = mysqli_fetch_assoc($result);
            $system_stats[$config[0]] = intval($row['count']);
        }
    }
}

// Get recent activities if table exists
$recent_activities = array();
$activity_table_check = mysqli_query($conn, "SHOW TABLES LIKE 'activity_log'");
if ($activity_table_check && mysqli_num_rows($activity_table_check) > 0) {
    $recent_sql = "SELECT al.action, al.created_at, u.nama
                  FROM activity_log al
                  LEFT JOIN users u ON al.user_id = u.id
                  ORDER BY al.created_at DESC
                  LIMIT 5";
    $recent_result = mysqli_query($conn, $recent_sql);
    while($recent_result && ($row = mysqli_fetch_assoc($recent_result))) {
        $recent_activities[] = $row;
    }
}

?>
<!DOCTYPE html>
<html lang="id">
<head>
    <title>Log in</title>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">
    
    <style>
        /* Ultra Premium Dark Theme - Simplified for PHP 5 */
        * { 
            font-family: 'Inter', sans-serif; 
            box-sizing: border-box;
        }
        
        :root {
            --primary-950: #0c0a0f;
            --primary-900: #1a1625;
            --primary-850: #2d2438;
            --hero-primary: #6366f1;
            --hero-secondary: #8b5cf6;
            --hero-accent: #06b6d4;
            --hero-success: #10b981;
            --hero-danger: #ef4444;
            --glass-bg: rgba(229, 231, 235, 0.08);
            --glass-bg-strong: rgba(229, 231, 235, 0.12);
            --glass-border: rgba(229, 231, 235, 0.18);
            --glass-shadow: 0 20px 50px rgba(12, 10, 15, 0.4);
            --text-primary: #f9fafb;
            --text-secondary: #e5e7eb;
            --text-muted: #9ca3af;
        }
        
        body {
            background: linear-gradient(135deg, var(--primary-950) 0%, var(--primary-900) 50%, var(--primary-850) 100%);
            min-height: 100vh;
            color: var(--text-primary);
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0;
            padding: 20px;
        }
        
        .login-container {
            background: var(--glass-bg-strong);
            backdrop-filter: blur(30px);
            border: 1px solid var(--glass-border);
            border-radius: 24px;
            box-shadow: var(--glass-shadow);
            padding: 50px 40px;
            width: 100%;
            max-width: 450px;
            position: relative;
        }
        
        .login-container::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: linear-gradient(90deg, var(--hero-primary), var(--hero-secondary), var(--hero-accent));
            border-radius: 24px 24px 0 0;
        }
        
        .login-header {
            text-align: center;
            margin-bottom: 40px;
        }
        
        .login-logo {
            width: 90px;
            height: 90px;
            border-radius: 20px;
            background: linear-gradient(135deg, var(--hero-primary), var(--hero-secondary));
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 25px;
            box-shadow: 0 15px 40px rgba(99, 102, 241, 0.3);
        }
        
        .login-title {
            font-size: 2rem;
            font-weight: 900;
            background: linear-gradient(135deg, var(--hero-primary), var(--hero-secondary));
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            margin-bottom: 12px;
        }
        
        .login-subtitle {
            color: var(--text-muted);
            font-size: 1rem;
            font-weight: 500;
        }
        
        .form-group {
            margin-bottom: 25px;
        }
        
        .form-label-enhanced {
            color: var(--text-secondary);
            font-weight: 700;
            font-size: 0.9rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 10px;
            display: block;
        }
        
        .form-control-enhanced {
            background: var(--glass-bg);
            backdrop-filter: blur(20px);
            border: 2px solid var(--glass-border);
            border-radius: 16px;
            color: var(--text-primary);
            padding: 16px 20px;
            font-size: 1rem;
            font-weight: 500;
            width: 100%;
            transition: all 0.3s ease;
        }
        
        .form-control-enhanced:focus {
            outline: none;
            background: rgba(229, 231, 235, 0.15);
            border-color: var(--hero-primary);
            box-shadow: 0 0 25px rgba(99, 102, 241, 0.3);
            transform: translateY(-2px);
        }
        
        .form-control-enhanced::placeholder {
            color: var(--text-muted);
            font-weight: 400;
        }
        
        .password-toggle {
            position: absolute;
            right: 20px;
            top: 50%;
            transform: translateY(-50%);
            background: none;
            border: none;
            color: var(--text-muted);
            cursor: pointer;
            transition: color 0.3s ease;
        }
        
        .password-toggle:hover {
            color: var(--hero-primary);
        }
        
        .password-group {
            position: relative;
        }
        
        .checkbox-enhanced {
            display: flex;
            align-items: center;
            margin: 25px 0;
        }
        
        .checkbox-enhanced input[type="checkbox"] {
            appearance: none;
            -webkit-appearance: none;
            width: 20px;
            height: 20px;
            border: 2px solid var(--glass-border);
            border-radius: 6px;
            background: var(--glass-bg);
            margin-right: 12px;
            transition: all 0.3s ease;
            cursor: pointer;
            position: relative;
        }
        
        .checkbox-enhanced input[type="checkbox"]:checked {
            background: var(--hero-primary);
            border-color: var(--hero-primary);
        }
        
        .checkbox-enhanced input[type="checkbox"]:checked::before {
            content: '✓';
            color: white;
            font-size: 14px;
            font-weight: bold;
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
        }
        
        .checkbox-enhanced label {
            color: var(--text-secondary);
            font-weight: 500;
            cursor: pointer;
        }
        
        .btn-login {
            background: linear-gradient(135deg, var(--hero-primary), var(--hero-secondary));
            border: none;
            color: var(--text-primary);
            border-radius: 16px;
            padding: 16px 32px;
            font-size: 1.1rem;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 1px;
            width: 100%;
            transition: all 0.3s ease;
            box-shadow: 0 12px 30px rgba(99, 102, 241, 0.4);
            margin-bottom: 20px;
        }
        
        .btn-login:hover {
            transform: translateY(-3px);
            box-shadow: 0 18px 40px rgba(99, 102, 241, 0.5);
        }
        
        .btn-login:disabled {
            opacity: 0.7;
            cursor: not-allowed;
        }
        
        .demo-section {
            background: var(--glass-bg);
            border-radius: 16px;
            padding: 20px;
            margin-top: 25px;
            border: 1px solid var(--glass-border);
        }
        
        .demo-title {
            color: var(--hero-accent);
            font-weight: 700;
            margin-bottom: 15px;
            text-align: center;
        }
        
        .demo-accounts {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
        }
        
        .demo-account {
            background: rgba(229, 231, 235, 0.05);
            border-radius: 12px;
            padding: 12px;
            text-align: center;
            cursor: pointer;
            transition: all 0.3s ease;
            border: 1px solid transparent;
        }
        
        .demo-account:hover {
            background: rgba(229, 231, 235, 0.1);
            border-color: var(--hero-primary);
            transform: translateY(-2px);
        }
        
        .demo-level {
            font-weight: 700;
            font-size: 0.85rem;
            color: var(--text-primary);
        }
        
        .demo-credentials {
            font-size: 0.75rem;
            color: var(--text-muted);
            margin-top: 5px;
        }
        
        .alert {
            background: var(--glass-bg-strong);
            backdrop-filter: blur(25px);
            border: 1px solid var(--glass-border);
            border-radius: 16px;
            border-left: 4px solid var(--hero-danger);
            margin-bottom: 25px;
            padding: 15px;
        }
        
        .loading-spinner {
            width: 20px;
            height: 20px;
            border: 2px solid rgba(255, 255, 255, 0.3);
            border-radius: 50%;
            border-top-color: white;
            animation: spin 1s ease-in-out infinite;
            display: inline-block;
            margin-right: 8px;
        }
        
        @keyframes spin {
            to { transform: rotate(360deg); }
        }
        
        .system-info {
            background: var(--glass-bg);
            border-radius: 16px;
            padding: 20px;
            margin-top: 20px;
            border: 1px solid var(--glass-border);
        }
        
        .info-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 15px;
            text-align: center;
        }
        
        .info-item {
            background: rgba(229, 231, 235, 0.05);
            border-radius: 12px;
            padding: 15px 10px;
        }
        
        .info-number {
            font-size: 1.5rem;
            font-weight: 900;
            color: var(--hero-primary);
            margin-bottom: 5px;
        }
        
        .info-label {
            font-size: 0.75rem;
            color: var(--text-muted);
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        @media (max-width: 576px) {
            .login-container {
                padding: 30px 25px;
                border-radius: 20px;
            }
            
            .demo-accounts {
                grid-template-columns: 1fr;
            }
            
            .info-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
    <div class="login-container">
        <!-- Login Header -->
        <div class="login-header">
            <div class="login-logo">
                <i class="fas fa-shield-alt fa-2x text-white"></i>
            </div>
            <h1 class="login-title">Log in</h1>
           
        </div>

        <!-- Alert Messages -->
        <?php echo $message; ?>

        <!-- Login Form -->
        <form method="POST" id="loginForm" autocomplete="on">
            <input type="hidden" name="action" value="login">
            
            <div class="form-group">
                <label class="form-label-enhanced" for="username">
                    <i class="fas fa-user me-1"></i> Username
                </label>
                <input type="text" 
                       class="form-control-enhanced" 
                       name="username" 
                       id="username" 
                       placeholder="Masukkan username Anda" 
                       required 
                       autocomplete="username"
                       value="<?php echo isset($_POST['username']) ? htmlspecialchars($_POST['username']) : ''; ?>">
            </div>

            <div class="form-group">
                <label class="form-label-enhanced" for="password">
                    <i class="fas fa-lock me-1"></i> Password
                </label>
                <div class="password-group">
                    <input type="password" 
                           class="form-control-enhanced" 
                           name="password" 
                           id="password" 
                           placeholder="Masukkan password Anda" 
                           required 
                           autocomplete="current-password">
                    <button type="button" class="password-toggle" onclick="togglePassword()">
                        <i class="fas fa-eye" id="passwordToggle"></i>
                    </button>
                </div>
            </div>

            <div class="checkbox-enhanced">
                <input type="checkbox" name="remember_me" id="rememberMe">
                <label for="rememberMe">Ingat saya selama 30 hari</label>
            </div>

            <button type="submit" class="btn-login" id="loginButton">
                <i class="fas fa-sign-in-alt me-2"></i>
                <span id="loginText">Masuk ke Dashboard</span>
            </button>
        </form>

        <!-- Demo Accounts -->
        <div class="demo-section">
            <div class="demo-title">
                <i class="fas fa-users me-2"></i>Akun Demo
            </div>
            <div class="demo-accounts">
                <div class="demo-account" onclick="fillDemo('admin', 'admin123')">
                    <div class="demo-level">Administrator</div>
                    <div class="demo-credentials">admin / admin123</div>
                </div>
                <div class="demo-account" onclick="fillDemo('kepsek', 'admin123')">
                    <div class="demo-level">Kepala Sekolah</div>
                    <div class="demo-credentials">kepsek / admin123</div>
                </div>
                <div class="demo-account" onclick="fillDemo('petugas', 'admin123')">
                    <div class="demo-level">Petugas</div>
                    <div class="demo-credentials">petugas / admin123</div>
                </div>
                <div class="demo-account" onclick="fillDemo('demo', 'demo123')">
                    <div class="demo-level">Demo User</div>
                    <div class="demo-credentials">demo / demo123</div>
                </div>
            </div>
        </div>

        <!-- System Info -->
        <div class="system-info">
            <div class="info-grid">
                <div class="info-item">
                    <div class="info-number"><?php echo $system_stats['active_users']; ?></div>
                    <div class="info-label">Active Users</div>
                </div>
                <div class="info-item">
                    <div class="info-number"><?php echo $system_stats['surat_masuk_month']; ?></div>
                    <div class="info-label">Surat Masuk</div>
                </div>
                <div class="info-item">
                    <div class="info-number"><?php echo $system_stats['surat_keluar_month']; ?></div>
                    <div class="info-label">Surat Keluar</div>
                </div>
                <div class="info-item">
                    <div class="info-number"><?php echo $system_stats['active_today']; ?></div>
                    <div class="info-label">Active Today</div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Enhanced login functionality - PHP 5 Compatible
        document.addEventListener('DOMContentLoaded', function() {
            initializeLogin();
            
            // Focus username field
            document.getElementById('username').focus();
            
            // Debug info
            console.log('Login page loaded successfully');
        });

        function initializeLogin() {
            var form = document.getElementById('loginForm');
            var loginButton = document.getElementById('loginButton');
            var loginText = document.getElementById('loginText');

            // Form submission handler
            form.addEventListener('submit', function(e) {
                var username = document.getElementById('username').value.trim();
                var password = document.getElementById('password').value;
                
                console.log('Form submitted - Username:', username, 'Password length:', password.length);
                
                if (username.length < 3) {
                    alert('Username minimal 3 karakter');
                    e.preventDefault();
                    return false;
                }
                
                if (password.length < 6) {
                    alert('Password minimal 6 karakter');
                    e.preventDefault();
                    return false;
                }
                
                // Show loading state
                loginButton.disabled = true;
                loginText.innerHTML = '<div class="loading-spinner"></div>Memproses...';
                
                // Allow form to submit
                return true;
            });

            // Real-time validation
            var usernameField = document.getElementById('username');
            var passwordField = document.getElementById('password');

            usernameField.addEventListener('input', function() {
                validateField(this, this.value.length >= 3);
            });

            passwordField.addEventListener('input', function() {
                validateField(this, this.value.length >= 6);
            });

            // Enter key navigation
            usernameField.addEventListener('keypress', function(e) {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    passwordField.focus();
                }
            });

            passwordField.addEventListener('keypress', function(e) {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    form.submit();
                }
            });
        }

        function validateField(field, isValid) {
            if (field.value.length === 0) {
                field.style.borderColor = 'var(--glass-border)';
                field.style.boxShadow = 'none';
                return;
            }
            
            if (isValid) {
                field.style.borderColor = 'var(--hero-success)';
                field.style.boxShadow = '0 0 15px rgba(16, 185, 129, 0.3)';
            } else {
                field.style.borderColor = 'var(--hero-danger)';
                field.style.boxShadow = '0 0 15px rgba(239, 68, 68, 0.3)';
            }
        }

        function togglePassword() {
            var passwordField = document.getElementById('password');
            var toggleIcon = document.getElementById('passwordToggle');
            
            if (passwordField.type === 'password') {
                passwordField.type = 'text';
                toggleIcon.classList.remove('fa-eye');
                toggleIcon.classList.add('fa-eye-slash');
            } else {
                passwordField.type = 'password';
                toggleIcon.classList.remove('fa-eye-slash');
                toggleIcon.classList.add('fa-eye');
            }
        }

        function fillDemo(username, password) {
            console.log('Filling demo credentials:', username);
            
            document.getElementById('username').value = username;
            document.getElementById('password').value = password;
            
            // Trigger validation
            validateField(document.getElementById('username'), true);
            validateField(document.getElementById('password'), true);
            
            // Focus submit button
            document.getElementById('loginButton').focus();
        }

        // Auto-hide alerts after 5 seconds
        setTimeout(function() {
            var alerts = document.querySelectorAll('.alert');
            for (var i = 0; i < alerts.length; i++) {
                var alert = alerts[i];
                if (alert.classList.contains('show')) {
                    var closeBtn = alert.querySelector('.btn-close');
                    if (closeBtn) {
                        closeBtn.click();
                    }
                }
            }
        }, 8000);
    </script>
</body>
</html>