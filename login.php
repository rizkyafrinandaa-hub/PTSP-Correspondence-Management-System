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
$login_attempts = 0;

// Enhanced login processing with comprehensive security - PHP 5 Compatible
if ($_POST && isset($_POST['action']) && $_POST['action'] == 'login') {
    try {
        $username = trim($_POST['username']);
        $password = $_POST['password'];
        $remember_me = isset($_POST['remember_me']);
        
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
        
        // Rate limiting check
        $ip_address = $_SERVER['REMOTE_ADDR'];
        
        // Check for too many failed attempts from same IP
        $attempts_sql = "SELECT COUNT(*) as attempt_count FROM login_attempts 
                       WHERE ip_address = '" . mysqli_real_escape_string($conn, $ip_address) . "' 
                       AND created_at >= DATE_SUB(NOW(), INTERVAL 15 MINUTE)
                       AND success = 0";
        $attempts_result = mysqli_query($conn, $attempts_sql);
        $attempts_row = mysqli_fetch_assoc($attempts_result);
        $login_attempts = intval($attempts_row['attempt_count']);
        
        if ($login_attempts >= MAX_LOGIN_ATTEMPTS) {
            throw new Exception('Terlalu banyak percobaan login gagal. Coba lagi dalam 15 menit.');
        }
        
        // User authentication query
        $sql = "SELECT u.*, 
                       COUNT(al.id) as activity_count,
                       MAX(al.created_at) as last_activity
                FROM users u
                LEFT JOIN activity_log al ON u.id = al.user_id AND al.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
                WHERE u.username = '" . mysqli_real_escape_string($conn, $username) . "' 
                AND u.status = 'aktif'
                GROUP BY u.id";
        
        $result = mysqli_query($conn, $sql);
        
        if (!$result || mysqli_num_rows($result) == 0) {
            // Log failed attempt
            $log_sql = "INSERT INTO login_attempts (username, ip_address, user_agent, success, failure_reason, created_at) 
                       VALUES ('" . mysqli_real_escape_string($conn, $username) . "', 
                               '" . mysqli_real_escape_string($conn, $ip_address) . "',
                               '" . mysqli_real_escape_string($conn, $_SERVER['HTTP_USER_AGENT']) . "',
                               0, 'User not found', NOW())";
            mysqli_query($conn, $log_sql);
            
            throw new Exception('Username tidak ditemukan atau akun tidak aktif');
        }
        
        $user = mysqli_fetch_assoc($result);
        
        // Password verification (plain text as requested)
        if ($password !== $user['password']) {
            // Log failed attempt
            $log_sql = "INSERT INTO login_attempts (username, ip_address, user_agent, success, failure_reason, created_at) 
                       VALUES ('" . mysqli_real_escape_string($conn, $username) . "', 
                               '" . mysqli_real_escape_string($conn, $ip_address) . "',
                               '" . mysqli_real_escape_string($conn, $_SERVER['HTTP_USER_AGENT']) . "',
                               0, 'Invalid password', NOW())";
            mysqli_query($conn, $log_sql);
            
            throw new Exception('Password salah');
        }
        
        // Generate session and security tokens
        $session_id = generateSecureToken();
        $csrf_token = generateSecureToken();
        
        // Set session variables
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['username'] = $user['username'];
        $_SESSION['nama'] = $user['nama'];
        $_SESSION['level'] = $user['level'];
        $_SESSION['bagian'] = $user['bagian'];
        $_SESSION['jabatan'] = $user['jabatan'];
        $_SESSION['email'] = $user['email'];
        $_SESSION['session_id'] = $session_id;
        $_SESSION['csrf_token'] = $csrf_token;
        $_SESSION['login_time'] = time();
        $_SESSION['ip_address'] = $ip_address;
        $_SESSION['user_agent'] = $_SERVER['HTTP_USER_AGENT'];
        
        // Update user's last login
        $update_sql = "UPDATE users SET 
                      last_login = NOW(),
                      login_count = login_count + 1,
                      last_ip = '" . mysqli_real_escape_string($conn, $ip_address) . "'
                      WHERE id = " . intval($user['id']);
        mysqli_query($conn, $update_sql);
        
        // Log successful login
        $success_log_sql = "INSERT INTO login_attempts (username, ip_address, user_agent, success, created_at) 
                           VALUES ('" . mysqli_real_escape_string($conn, $username) . "', 
                                   '" . mysqli_real_escape_string($conn, $ip_address) . "',
                                   '" . mysqli_real_escape_string($conn, $_SERVER['HTTP_USER_AGENT']) . "',
                                   1, NOW())";
        mysqli_query($conn, $success_log_sql);
        
        // Log activity
        logActivity($user['id'], 'LOGIN', 'users', $user['id'], array(
            'login_method' => 'web_form',
            'user_agent' => $_SERVER['HTTP_USER_AGENT'],
            'previous_login' => $user['last_login']
        ));
        
        // Handle remember me functionality
        if ($remember_me) {
            $remember_token = generateSecureToken(64);
            $remember_expiry = date('Y-m-d H:i:s', strtotime('+30 days'));
            
            // Store remember token in database
            $remember_sql = "INSERT INTO user_remember_tokens (user_id, token, expires_at, created_at) 
                           VALUES (" . intval($user['id']) . ", 
                                   '" . mysqli_real_escape_string($conn, hash('sha256', $remember_token)) . "',
                                   '" . $remember_expiry . "', NOW())
                           ON DUPLICATE KEY UPDATE 
                           token = '" . mysqli_real_escape_string($conn, hash('sha256', $remember_token)) . "',
                           expires_at = '" . $remember_expiry . "'";
            mysqli_query($conn, $remember_sql);
            
            // Set secure cookie
            setcookie('remember_token', $remember_token, strtotime('+30 days'), '/', '', isset($_SERVER['HTTPS']), true);
        }
        
        // Create user session record
        $session_sql = "INSERT INTO user_sessions (user_id, session_id, ip_address, user_agent, last_activity, expires_at, created_at)
                       VALUES (" . intval($user['id']) . ",
                               '" . mysqli_real_escape_string($conn, $session_id) . "',
                               '" . mysqli_real_escape_string($conn, $ip_address) . "',
                               '" . mysqli_real_escape_string($conn, $_SERVER['HTTP_USER_AGENT']) . "',
                               NOW(),
                               DATE_ADD(NOW(), INTERVAL 24 HOUR),
                               NOW())";
        mysqli_query($conn, $session_sql);
        
        // Set success message
        $_SESSION['login_success'] = array(
            'message' => 'Selamat datang kembali, ' . $user['nama'] . '!',
            'activity_count' => intval($user['activity_count']),
            'last_activity' => $user['last_activity']
        );
        
        // Redirect to dashboard
        header('Location: dashboard.php');
        exit;
        
    } catch (Exception $e) {
        $message = '<div class="alert alert-danger alert-dismissible fade show" role="alert">' .
                  '<i class="fas fa-exclamation-triangle me-2"></i>' . $e->getMessage() .
                  '<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>';
    }
}

// Check for remember me token
if (!isset($_SESSION['user_id']) && isset($_COOKIE['remember_token'])) {
    $remember_token = $_COOKIE['remember_token'];
    $token_hash = hash('sha256', $remember_token);
    
    $remember_sql = "SELECT u.* FROM users u
                    JOIN user_remember_tokens urt ON u.id = urt.user_id
                    WHERE urt.token = '" . mysqli_real_escape_string($conn, $token_hash) . "'
                    AND urt.expires_at > NOW()
                    AND u.status = 'aktif'";
    
    $remember_result = mysqli_query($conn, $remember_sql);
    
    if ($remember_result && mysqli_num_rows($remember_result) > 0) {
        $user = mysqli_fetch_assoc($remember_result);
        
        // Auto login user
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['username'] = $user['username'];
        $_SESSION['nama'] = $user['nama'];
        $_SESSION['level'] = $user['level'];
        $_SESSION['bagian'] = $user['bagian'];
        $_SESSION['jabatan'] = $user['jabatan'];
        $_SESSION['email'] = $user['email'];
        $_SESSION['login_time'] = time();
        $_SESSION['auto_login'] = true;
        
        logActivity($user['id'], 'AUTO_LOGIN', 'users', $user['id'], array('method' => 'remember_token'));
        
        header('Location: dashboard.php');
        exit;
    } else {
        // Invalid token, clear cookie
        setcookie('remember_token', '', time() - 3600, '/');
    }
}

// Get system statistics for display
$stats_sql = "SELECT 
    (SELECT COUNT(*) FROM users WHERE status = 'aktif') as active_users,
    (SELECT COUNT(*) FROM surat_masuk WHERE MONTH(tanggal_terima) = MONTH(CURDATE())) as surat_masuk_month,
    (SELECT COUNT(*) FROM surat_keluar WHERE MONTH(tanggal_surat) = MONTH(CURDATE())) as surat_keluar_month,
    (SELECT COUNT(*) FROM disposisi WHERE MONTH(tanggal_disposisi) = MONTH(CURDATE())) as disposisi_month";

$stats_result = mysqli_query($conn, $stats_sql);
$system_stats = $stats_result ? mysqli_fetch_assoc($stats_result) : array();

// Recent activities for showcase
$recent_sql = "SELECT al.action, al.created_at, u.nama
              FROM activity_log al
              LEFT JOIN users u ON al.user_id = u.id
              WHERE al.created_at >= DATE_SUB(NOW(), INTERVAL 1 HOUR)
              ORDER BY al.created_at DESC
              LIMIT 5";
$recent_result = mysqli_query($conn, $recent_sql);
$recent_activities = array();
while($recent_result && ($row = mysqli_fetch_assoc($recent_result))) {
    $recent_activities[] = $row;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <title>Login - <?php echo APP_NAME; ?></title>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="<?php echo APP_DESCRIPTION; ?> - Secure Login Portal">
    <meta name="keywords" content="PTSP, document management, login, secure access">
    <meta name="author" content="<?php echo APP_AUTHOR; ?>">
    
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">
    
    <style>
        /* Ultra Premium Dark Login Theme - PHP 5 Compatible */
        * { 
            font-family: 'Inter', sans-serif; 
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }
        
        :root {
            --primary-950: #0c0a0f;
            --primary-900: #1a1625;
            --primary-850: #2d2438;
            --primary-800: #3f334c;
            
            --login-primary: #6366f1;
            --login-secondary: #8b5cf6;
            --login-accent: #06b6d4;
            --login-success: #10b981;
            --login-warning: #f59e0b;
            --login-danger: #ef4444;
            
            --glass-bg: rgba(229, 231, 235, 0.08);
            --glass-bg-strong: rgba(229, 231, 235, 0.12);
            --glass-border: rgba(229, 231, 235, 0.18);
            --glass-shadow: 0 20px 50px rgba(12, 10, 15, 0.4);
            
            --text-primary: #f9fafb;
            --text-secondary: #e5e7eb;
            --text-muted: #9ca3af;
        }
        
        body {
            background: linear-gradient(135deg, 
                var(--primary-950) 0%, 
                var(--primary-900) 25%, 
                var(--primary-850) 50%, 
                var(--primary-900) 75%, 
                var(--primary-950) 100%);
            min-height: 100vh;
            color: var(--text-primary);
            position: relative;
            overflow-x: hidden;
        }
        
        body::before {
            content: '';
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: 
                radial-gradient(circle at 25% 25%, rgba(99, 102, 241, 0.15) 0%, transparent 60%),
                radial-gradient(circle at 75% 25%, rgba(139, 92, 246, 0.12) 0%, transparent 60%),
                radial-gradient(circle at 25% 75%, rgba(6, 182, 212, 0.1) 0%, transparent 60%),
                radial-gradient(circle at 75% 75%, rgba(16, 185, 129, 0.08) 0%, transparent 60%);
            pointer-events: none;
            z-index: -1;
        }
        
        .login-container {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }
        
        .login-card {
            background: var(--glass-bg-strong);
            backdrop-filter: blur(30px);
            border: 1px solid var(--glass-border);
            border-radius: 28px;
            box-shadow: var(--glass-shadow);
            padding: 60px 50px;
            width: 100%;
            max-width: 480px;
            position: relative;
            overflow: hidden;
        }
        
        .login-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: linear-gradient(90deg, var(--login-primary), var(--login-secondary), var(--login-accent));
            border-radius: 28px 28px 0 0;
        }
        
        .login-header {
            text-align: center;
            margin-bottom: 40px;
        }
        
        .login-logo {
            width: 100px;
            height: 100px;
            border-radius: 25px;
            background: linear-gradient(135deg, var(--login-primary), var(--login-secondary));
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 25px;
            box-shadow: 0 15px 40px rgba(99, 102, 241, 0.3);
        }
        
        .login-title {
            font-size: 2.2rem;
            font-weight: 900;
            background: linear-gradient(135deg, var(--login-primary), var(--login-secondary));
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
            padding: 18px 24px;
            font-size: 1.1rem;
            font-weight: 500;
            width: 100%;
            transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
        }
        
        .form-control-enhanced:focus {
            outline: none;
            background: rgba(229, 231, 235, 0.15);
            border-color: var(--login-primary);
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
            color: var(--login-primary);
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
            width: 22px;
            height: 22px;
            border: 2px solid var(--glass-border);
            border-radius: 8px;
            background: var(--glass-bg);
            margin-right: 12px;
            transition: all 0.3s ease;
            cursor: pointer;
            position: relative;
        }
        
        .checkbox-enhanced input[type="checkbox"]:checked {
            background: var(--login-primary);
            border-color: var(--login-primary);
            transform: scale(1.1);
        }
        
        .checkbox-enhanced input[type="checkbox"]:checked::before {
            content: '\f00c';
            font-family: 'Font Awesome 6 Free';
            font-weight: 900;
            color: white;
            font-size: 14px;
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
        }
        
        .checkbox-enhanced label {
            color: var(--text-secondary);
            font-weight: 500;
            cursor: pointer;
            user-select: none;
        }
        
        .btn-login {
            background: linear-gradient(135deg, var(--login-primary), var(--login-secondary));
            border: none;
            color: var(--text-primary);
            border-radius: 16px;
            padding: 18px 36px;
            font-size: 1.2rem;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 1px;
            width: 100%;
            transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
            box-shadow: 0 12px 30px rgba(99, 102, 241, 0.4);
            position: relative;
            overflow: hidden;
            margin-bottom: 20px;
        }
        
        .btn-login::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.2), transparent);
            transition: left 0.6s;
        }
        
        .btn-login:hover::before {
            left: 100%;
        }
        
        .btn-login:hover {
            transform: translateY(-4px);
            box-shadow: 0 20px 50px rgba(99, 102, 241, 0.5);
        }
        
        .btn-login:disabled {
            opacity: 0.7;
            cursor: not-allowed;
            transform: none;
        }
        
        .demo-section {
            background: var(--glass-bg);
            border-radius: 16px;
            padding: 20px;
            margin-top: 30px;
            border: 1px solid var(--glass-border);
        }
        
        .demo-title {
            color: var(--login-accent);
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
            border-color: var(--login-primary);
            transform: translateY(-2px);
        }
        
        .demo-level {
            font-weight: 700;
            font-size: 0.9rem;
            color: var(--text-primary);
        }
        
        .demo-credentials {
            font-size: 0.8rem;
            color: var(--text-muted);
            margin-top: 5px;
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
            padding: 15px;
        }
        
        .info-number {
            font-size: 1.8rem;
            font-weight: 900;
            color: var(--login-primary);
            margin-bottom: 5px;
        }
        
        .info-label {
            font-size: 0.8rem;
            color: var(--text-muted);
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        .alert {
            background: var(--glass-bg-strong);
            backdrop-filter: blur(25px);
            border: 1px solid var(--glass-border);
            border-radius: 16px;
            border-left: 4px solid var(--login-danger);
            margin-bottom: 25px;
        }
        
        .loading-spinner {
            width: 24px;
            height: 24px;
            border: 3px solid rgba(255, 255, 255, 0.3);
            border-radius: 50%;
            border-top-color: white;
            animation: spin 1s ease-in-out infinite;
            display: inline-block;
            margin-right: 10px;
        }
        
        @keyframes spin {
            to { transform: rotate(360deg); }
        }
        
        .security-notice {
            text-align: center;
            margin-top: 25px;
            padding: 15px;
            background: rgba(16, 185, 129, 0.1);
            border: 1px solid rgba(16, 185, 129, 0.3);
            border-radius: 12px;
            color: var(--login-success);
            font-size: 0.9rem;
        }
        
        .attempts-warning {
            background: rgba(245, 158, 11, 0.1);
            border: 1px solid rgba(245, 158, 11, 0.3);
            border-radius: 12px;
            color: var(--login-warning);
            padding: 15px;
            margin-bottom: 20px;
            text-align: center;
        }
        
        @media (max-width: 576px) {
            .login-card {
                padding: 40px 30px;
                border-radius: 20px;
            }
            
            .login-title {
                font-size: 1.8rem;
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
        <div class="login-card">
            <!-- Login Header -->
            <div class="login-header">
                <div class="login-logo">
                    <i class="fas fa-shield-alt fa-3x text-white"></i>
                </div>
                <h1 class="login-title"><?php echo APP_NAME; ?></h1>
                <p class="login-subtitle">Secure Access Portal | PHP 5 Compatible</p>
            </div>

            <!-- Login Attempts Warning -->
            <?php if ($login_attempts > 0): ?>
            <div class="attempts-warning">
                <i class="fas fa-exclamation-triangle me-2"></i>
                <strong>Peringatan:</strong> <?php echo $login_attempts; ?> percobaan login gagal dari IP Anda.
                <br><small><?php echo (MAX_LOGIN_ATTEMPTS - $login_attempts); ?> percobaan tersisa sebelum akun dikunci.</small>
            </div>
            <?php endif; ?>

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
                           minlength="3">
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
                               autocomplete="current-password"
                               minlength="6">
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
                    <div class="demo-account" onclick="fillDemo('staff', 'admin123')">
                        <div class="demo-level">Staff</div>
                        <div class="demo-credentials">staff / admin123</div>
                    </div>
                </div>
            </div>

            <!-- System Info -->
            <div class="system-info">
                <div class="info-grid">
                    <div class="info-item">
                        <div class="info-number"><?php echo intval($system_stats['active_users']); ?></div>
                        <div class="info-label">Active Users</div>
                    </div>
                    <div class="info-item">
                        <div class="info-number"><?php echo intval($system_stats['surat_masuk_month']); ?></div>
                        <div class="info-label">Surat Masuk</div>
                    </div>
                    <div class="info-item">
                        <div class="info-number"><?php echo intval($system_stats['surat_keluar_month']); ?></div>
                        <div class="info-label">Surat Keluar</div>
                    </div>
                    <div class="info-item">
                        <div class="info-number"><?php echo intval($system_stats['disposisi_month']); ?></div>
                        <div class="info-label">Disposisi</div>
                    </div>
                </div>
            </div>

            <!-- Security Notice -->
            <div class="security-notice">
                <i class="fas fa-shield-check me-2"></i>
                <strong>Sistem Keamanan Aktif:</strong> Login dilindungi rate limiting, session management, dan aktivitas monitoring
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
        });

        function initializeLogin() {
            var form = document.getElementById('loginForm');
            var loginButton = document.getElementById('loginButton');
            var loginText = document.getElementById('loginText');

            // Form submission handler
            form.addEventListener('submit', function(e) {
                // Validate fields
                var username = document.getElementById('username').value;
                var password = document.getElementById('password').value;
                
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
                field.style.borderColor = 'var(--login-success)';
                field.style.boxShadow = '0 0 15px rgba(16, 185, 129, 0.3)';
            } else {
                field.style.borderColor = 'var(--login-danger)';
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
            alerts.forEach(function(alert) {
                if (alert.classList.contains('show')) {
                    var closeBtn = alert.querySelector('.btn-close');
                    if (closeBtn) {
                        closeBtn.click();
                    }
                }
            });
        }, 5000);

        // Add entrance animation
        window.addEventListener('load', function() {
            document.querySelector('.login-card').style.animation = 'fadeInUp 0.8s ease forwards';
        });
    </script>
</body>
</html>