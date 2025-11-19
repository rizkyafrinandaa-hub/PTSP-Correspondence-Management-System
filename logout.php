<?php
/**
 * ===============================================
 * Ultra PTSP System 100x - Enhanced Logout Handler
 * PHP 5 Compatible | Secure Session Management
 * Created: August 2025
 * ===============================================
 */

define('PTSP_ACCESS', true);
require_once 'config.php';

// Start session if not already started
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    // Already logged out, redirect to login
    header('Location: index.php');
    exit;
}

// Get connection
$conn = getConnection();

// Store user info before destroying session
$user_id = $_SESSION['user_id'];
$username = isset($_SESSION['username']) ? $_SESSION['username'] : 'Unknown';
$session_id = isset($_SESSION['session_id']) ? $_SESSION['session_id'] : '';
$ip_address = $_SERVER['REMOTE_ADDR'];
$user_agent = $_SERVER['HTTP_USER_AGENT'];
$login_time = isset($_SESSION['login_time']) ? $_SESSION['login_time'] : time();

// Calculate session duration
$session_duration = time() - $login_time;
$session_duration_formatted = gmdate('H:i:s', $session_duration);

try {
    // Start database transaction
    if (method_exists($conn, 'autocommit')) {
        $conn->autocommit(false);
    }
    
    // Log logout activity
    $logout_details = array(
        'logout_method' => 'manual',
        'session_duration' => $session_duration,
        'session_duration_formatted' => $session_duration_formatted,
        'ip_address' => $ip_address,
        'user_agent' => $user_agent,
        'logout_time' => date('Y-m-d H:i:s')
    );
    
    logActivity($user_id, 'LOGOUT', 'users', $user_id, $logout_details);
    
    // Update user session record
    if (!empty($session_id)) {
        $update_session_sql = "UPDATE user_sessions 
                              SET last_activity = NOW(), 
                                  expires_at = NOW() 
                              WHERE session_id = '" . mysqli_real_escape_string($conn, $session_id) . "'";
        mysqli_query($conn, $update_session_sql);
    }
    
    // Remove user's active sessions (security measure)
    $cleanup_sessions_sql = "DELETE FROM user_sessions 
                           WHERE user_id = " . intval($user_id) . " 
                           AND session_id = '" . mysqli_real_escape_string($conn, $session_id) . "'";
    mysqli_query($conn, $cleanup_sessions_sql);
    
    // Log successful logout attempt
    $logout_log_sql = "INSERT INTO login_attempts (username, ip_address, user_agent, success, created_at) 
                      VALUES ('" . mysqli_real_escape_string($conn, $username) . "', 
                              '" . mysqli_real_escape_string($conn, $ip_address) . "',
                              '" . mysqli_real_escape_string($conn, $user_agent) . "',
                              1, NOW())";
    mysqli_query($conn, $logout_log_sql);
    
    // Commit transaction
    if (method_exists($conn, 'commit')) {
        $conn->commit();
        $conn->autocommit(true);
    }
    
} catch (Exception $e) {
    // Rollback transaction on error
    if (method_exists($conn, 'rollback')) {
        $conn->rollback();
        $conn->autocommit(true);
    }
    
    // Log error but continue with logout
    error_log('Logout database error: ' . $e->getMessage());
}

// Clear remember me cookie if exists
if (isset($_COOKIE['remember_token'])) {
    try {
        $remember_token = $_COOKIE['remember_token'];
        $token_hash = hash('sha256', $remember_token);
        
        // Remove remember token from database
        $remove_token_sql = "DELETE FROM user_remember_tokens 
                           WHERE token = '" . mysqli_real_escape_string($conn, $token_hash) . "'";
        mysqli_query($conn, $remove_token_sql);
        
        // Clear cookie
        setcookie('remember_token', '', time() - 3600, '/', '', isset($_SERVER['HTTPS']), true);
        
    } catch (Exception $e) {
        error_log('Remember token cleanup error: ' . $e->getMessage());
    }
}

// Enhanced session cleanup - PHP 5 Compatible
function cleanupSession() {
    // Unset all session variables
    $_SESSION = array();
    
    // Delete session cookie
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000,
            $params['path'], $params['domain'],
            $params['secure'], $params['httponly']
        );
    }
    
    // Destroy the session
    session_destroy();
}

// Perform session cleanup
cleanupSession();

// Regenerate session ID for security
session_start();
session_regenerate_id(true);

// Set logout success message
$_SESSION['logout_message'] = array(
    'message' => 'Anda telah berhasil keluar dari sistem. Terima kasih!',
    'type' => 'success',
    'session_duration' => $session_duration_formatted,
    'timestamp' => time()
);

// Optional: Redirect with delay parameter for better UX
$redirect_delay = isset($_GET['delay']) && is_numeric($_GET['delay']) ? intval($_GET['delay']) : 0;

if ($redirect_delay > 0 && $redirect_delay <= 10) {
    // Show logout confirmation page with delay
    showLogoutPage($redirect_delay, $session_duration_formatted);
    exit;
} else {
    // Immediate redirect
    header('Location: index.php?logout=success');
    exit;
}

/**
 * Show enhanced logout confirmation page
 */
function showLogoutPage($delay, $session_duration) {
    ?>
    <!DOCTYPE html>
    <html lang="id">
    <head>
        <title>Logout - <?php echo APP_NAME; ?></title>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta http-equiv="refresh" content="<?php echo $delay; ?>;url=index.php?logout=success">
        
        <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
        <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
        <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">
        
        <style>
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
                
                --logout-primary: #10b981;
                --logout-secondary: #059669;
                --logout-accent: #34d399;
                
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
                    var(--primary-900) 50%, 
                    var(--primary-850) 100%);
                min-height: 100vh;
                color: var(--text-primary);
                display: flex;
                align-items: center;
                justify-content: center;
                position: relative;
            }
            
            body::before {
                content: '';
                position: fixed;
                top: 0;
                left: 0;
                right: 0;
                bottom: 0;
                background: 
                    radial-gradient(circle at 30% 30%, rgba(16, 185, 129, 0.12) 0%, transparent 60%),
                    radial-gradient(circle at 70% 70%, rgba(5, 150, 105, 0.08) 0%, transparent 60%);
                pointer-events: none;
                z-index: -1;
            }
            
            .logout-container {
                background: var(--glass-bg-strong);
                backdrop-filter: blur(30px);
                border: 1px solid var(--glass-border);
                border-radius: 24px;
                box-shadow: var(--glass-shadow);
                padding: 60px 50px;
                text-align: center;
                max-width: 500px;
                width: 100%;
                margin: 20px;
                position: relative;
                overflow: hidden;
            }
            
            .logout-container::before {
                content: '';
                position: absolute;
                top: 0;
                left: 0;
                right: 0;
                height: 4px;
                background: linear-gradient(90deg, var(--logout-primary), var(--logout-secondary), var(--logout-accent));
                border-radius: 24px 24px 0 0;
            }
            
            .logout-icon {
                width: 100px;
                height: 100px;
                border-radius: 25px;
                background: linear-gradient(135deg, var(--logout-primary), var(--logout-secondary));
                display: flex;
                align-items: center;
                justify-content: center;
                margin: 0 auto 30px;
                box-shadow: 0 15px 40px rgba(16, 185, 129, 0.3);
                animation: pulse 2s infinite;
            }
            
            .logout-title {
                font-size: 2.2rem;
                font-weight: 900;
                background: linear-gradient(135deg, var(--logout-primary), var(--logout-secondary));
                -webkit-background-clip: text;
                -webkit-text-fill-color: transparent;
                background-clip: text;
                margin-bottom: 20px;
            }
            
            .logout-message {
                color: var(--text-secondary);
                font-size: 1.1rem;
                margin-bottom: 30px;
                line-height: 1.6;
            }
            
            .session-info {
                background: var(--glass-bg);
                border-radius: 16px;
                padding: 20px;
                margin: 30px 0;
                border: 1px solid var(--glass-border);
            }
            
            .info-grid {
                display: grid;
                grid-template-columns: 1fr 1fr;
                gap: 20px;
                margin-top: 20px;
            }
            
            .info-item {
                text-align: center;
            }
            
            .info-value {
                font-size: 1.5rem;
                font-weight: 800;
                color: var(--logout-primary);
                margin-bottom: 5px;
            }
            
            .info-label {
                font-size: 0.9rem;
                color: var(--text-muted);
                text-transform: uppercase;
                letter-spacing: 0.5px;
            }
            
            .countdown {
                background: var(--glass-bg);
                border-radius: 12px;
                padding: 20px;
                margin: 20px 0;
                border: 1px solid var(--glass-border);
            }
            
            .countdown-number {
                font-size: 3rem;
                font-weight: 900;
                color: var(--logout-primary);
                margin-bottom: 10px;
                animation: countdownPulse 1s infinite;
            }
            
            .btn-immediate {
                background: linear-gradient(135deg, var(--logout-primary), var(--logout-secondary));
                border: none;
                color: white;
                border-radius: 12px;
                padding: 12px 24px;
                font-weight: 700;
                text-decoration: none;
                display: inline-block;
                transition: all 0.3s ease;
                box-shadow: 0 8px 25px rgba(16, 185, 129, 0.3);
            }
            
            .btn-immediate:hover {
                transform: translateY(-2px);
                box-shadow: 0 12px 35px rgba(16, 185, 129, 0.4);
                color: white;
                text-decoration: none;
            }
            
            @keyframes pulse {
                0%, 100% { transform: scale(1); }
                50% { transform: scale(1.05); }
            }
            
            @keyframes countdownPulse {
                0%, 100% { opacity: 1; transform: scale(1); }
                50% { opacity: 0.8; transform: scale(1.1); }
            }
            
            @media (max-width: 576px) {
                .logout-container {
                    padding: 40px 30px;
                }
                
                .logout-title {
                    font-size: 1.8rem;
                }
                
                .info-grid {
                    grid-template-columns: 1fr;
                }
            }
        </style>
    </head>
    <body>
        <div class="logout-container">
            <div class="logout-icon">
                <i class="fas fa-check fa-3x text-white"></i>
            </div>
            
            <h1 class="logout-title">Logout Berhasil!</h1>
            
            <p class="logout-message">
                Anda telah berhasil keluar dari sistem <?php echo APP_NAME; ?>. 
                Terima kasih telah menggunakan sistem kami.
            </p>
            
            <div class="session-info">
                <div class="text-white fw-bold mb-2">
                    <i class="fas fa-clock me-2"></i>Informasi Sesi
                </div>
                <div class="info-grid">
                    <div class="info-item">
                        <div class="info-value"><?php echo $session_duration; ?></div>
                        <div class="info-label">Durasi Sesi</div>
                    </div>
                    <div class="info-item">
                        <div class="info-value"><?php echo date('H:i'); ?></div>
                        <div class="info-label">Waktu Logout</div>
                    </div>
                </div>
            </div>
            
            <div class="countdown">
                <div class="text-white fw-bold mb-2">
                    <i class="fas fa-hourglass-half me-2"></i>Redirect Otomatis
                </div>
                <div class="countdown-number" id="countdown"><?php echo $delay; ?></div>
                <div class="text-muted">detik menuju halaman login</div>
            </div>
            
            <a href="index.php?logout=success" class="btn-immediate">
                <i class="fas fa-arrow-right me-2"></i>Login Sekarang
            </a>
        </div>
        
        <script>
            // Countdown functionality
            var countdownElement = document.getElementById('countdown');
            var timeLeft = <?php echo $delay; ?>;
            
            var countdownTimer = setInterval(function() {
                timeLeft--;
                countdownElement.textContent = timeLeft;
                
                if (timeLeft <= 0) {
                    clearInterval(countdownTimer);
                    countdownElement.textContent = '0';
                    window.location.href = 'index.php?logout=success';
                }
            }, 1000);
            
            // Add entrance animation
            window.addEventListener('load', function() {
                document.querySelector('.logout-container').style.animation = 'fadeInUp 0.8s ease forwards';
            });
        </script>
    </body>
    </html>
    <?php
}

/**
 * Enhanced session cleanup for security
 * This function ensures complete session termination
 */
function performSecurityCleanup($conn, $user_id) {
    try {
        // Remove all expired sessions
        $cleanup_sql = "DELETE FROM user_sessions WHERE expires_at < NOW()";
        mysqli_query($conn, $cleanup_sql);
        
        // Remove old remember tokens
        $token_cleanup_sql = "DELETE FROM user_remember_tokens WHERE expires_at < NOW()";
        mysqli_query($conn, $token_cleanup_sql);
        
        // Log security cleanup
        logActivity(null, 'SECURITY_CLEANUP', 'user_sessions', null, array(
            'cleanup_type' => 'logout_triggered',
            'cleaned_sessions' => mysqli_affected_rows($conn)
        ));
        
    } catch (Exception $e) {
        error_log('Security cleanup error: ' . $e->getMessage());
    }
}

// Perform additional security cleanup
if (isset($user_id)) {
    performSecurityCleanup($conn, $user_id);
}

?>