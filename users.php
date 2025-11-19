<?php
define('PTSP_ACCESS', true);
require_once 'config.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Check if user is logged in and has admin permission
if (!isset($_SESSION['user_id']) || !hasPermission('admin')) {
    header('Location: index.php');
    exit;
}

// Enhanced AJAX handlers for users management - PHP 5 Compatible
if ($_POST && isset($_POST['action'])) {
    header('Content-Type: application/json');
    
    switch($_POST['action']) {
        case 'get_users':
            try {
                $page = isset($_POST['page']) ? max(1, intval($_POST['page'])) : 1;
                $limit = isset($_POST['limit']) ? min(100, max(10, intval($_POST['limit']))) : 20;
                $offset = ($page - 1) * $limit;
                $search = isset($_POST['search']) ? trim($_POST['search']) : '';
                $level_filter = isset($_POST['level_filter']) ? $_POST['level_filter'] : '';
                $status_filter = isset($_POST['status_filter']) ? $_POST['status_filter'] : '';
                
                // Build WHERE clause
                $where_conditions = array();
                if (!empty($search)) {
                    $search_escaped = mysqli_real_escape_string($conn, $search);
                    $where_conditions[] = "(nama LIKE '%$search_escaped%' OR username LIKE '%$search_escaped%' OR email LIKE '%$search_escaped%')";
                }
                if (!empty($level_filter)) {
                    $where_conditions[] = "level = '" . mysqli_real_escape_string($conn, $level_filter) . "'";
                }
                if (!empty($status_filter)) {
                    $where_conditions[] = "status = '" . mysqli_real_escape_string($conn, $status_filter) . "'";
                }
                
                $where_clause = !empty($where_conditions) ? 'WHERE ' . implode(' AND ', $where_conditions) : '';
                
                // Get total count
                $conn = getConnection();
                $count_sql = "SELECT COUNT(*) as total FROM users $where_clause";
                $count_result = mysqli_query($conn, $count_sql);
                $total_records = $count_result ? intval(mysqli_fetch_assoc($count_result)['total']) : 0;
                
                // Get users data with login stats
                $conn = getConnection();
                $sql = "SELECT u.*, 
                           COUNT(la.id) as login_count_total,
                           MAX(la.created_at) as last_login_attempt,
                           SUM(CASE WHEN la.success = 1 THEN 1 ELSE 0 END) as successful_logins,
                           SUM(CASE WHEN DATE(la.created_at) = CURDATE() AND la.success = 1 THEN 1 ELSE 0 END) as today_logins
                    FROM users u
                    LEFT JOIN login_attempts la ON u.username = la.username
                    $where_clause
                    GROUP BY u.id
                    ORDER BY u.created_at DESC
                    LIMIT $limit OFFSET $offset";
                
                $result = mysqli_query($conn, $sql);
                $users = array();
                
                while($result && ($row = mysqli_fetch_assoc($result))) {
                    $users[] = array(
                        'id' => intval($row['id']),
                        'username' => $row['username'],
                        'nama' => $row['nama'],
                        'email' => $row['email'],
                        'level' => $row['level'],
                        'status' => $row['status'],
                        'jabatan' => $row['jabatan'],
                        'bagian' => $row['bagian'],
                        'phone' => $row['phone'],
                        'address' => $row['address'],
                        'created_at' => $row['created_at'],
                        'updated_at' => $row['updated_at'],
                        'last_login' => $row['last_login'],
                        'login_count' => intval($row['login_count']),
                        'last_ip' => $row['last_ip'],
                        'login_count_total' => intval($row['login_count_total']),
                        'successful_logins' => intval($row['successful_logins']),
                        'today_logins' => intval($row['today_logins']),
                        'last_login_attempt' => $row['last_login_attempt']
                    );
                }
                
                echo json_encode(array(
                    'success' => true,
                    'data' => $users,
                    'pagination' => array(
                        'current_page' => $page,
                        'total_pages' => ceil($total_records / $limit),
                        'total_records' => $total_records,
                        'per_page' => $limit
                    )
                ));
                
            } catch (Exception $e) {
                echo json_encode(array('success' => false, 'error' => $e->getMessage()));
            }
            break;
            
        case 'create_user':
            try {
                $username = trim($_POST['username']);
                $password = $_POST['password'];
                $nama = trim($_POST['nama']);
                $email = trim($_POST['email']);
                $level = $_POST['level'];
                $status = isset($_POST['status']) ? $_POST['status'] : 'aktif';
                $jabatan = trim($_POST['jabatan']);
                $bagian = trim($_POST['bagian']);
                $phone = trim($_POST['phone']);
                $address = trim($_POST['address']);
                
                // Enhanced validation
                if (empty($username) || empty($password) || empty($nama) || empty($level)) {
                    throw new Exception('Username, password, nama, dan level harus diisi');
                }
                
                if (strlen($username) < 3) {
                    throw new Exception('Username minimal 3 karakter');
                }
                
                if (strlen($password) < 6) {
                    throw new Exception('Password minimal 6 karakter');
                }
                
                if (!preg_match('/^[a-zA-Z0-9_]+$/', $username)) {
                    throw new Exception('Username hanya boleh mengandung huruf, angka, dan underscore');
                }
                
                if (!empty($email) && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    throw new Exception('Format email tidak valid');
                }
                
                // Check if username exists
                $conn = getConnection();
                $check_sql = "SELECT id FROM users WHERE username = '" . mysqli_real_escape_string($conn, $username) . "'";
                $check_result = mysqli_query($conn, $check_sql);
                if ($check_result && mysqli_num_rows($check_result) > 0) {
                    throw new Exception('Username sudah ada');
                }
                
                // Check if email exists (if provided)
                $conn = getConnection();
                if (!empty($email)) {
                    $email_check_sql = "SELECT id FROM users WHERE email = '" . mysqli_real_escape_string($conn, $email) . "'";
                    $email_check_result = mysqli_query($conn, $email_check_sql);
                    if ($email_check_result && mysqli_num_rows($email_check_result) > 0) {
                        throw new Exception('Email sudah digunakan');
                    }
                }
                
                // Insert new user
                $insert_sql = "INSERT INTO users (
                    username, password, nama, email, level, status, 
                    jabatan, bagian, phone, address, 
                    created_by, created_at
                ) VALUES (
                    '" . mysqli_real_escape_string($conn, $username) . "',
                    '" . mysqli_real_escape_string($conn, $password) . "',
                    '" . mysqli_real_escape_string($conn, $nama) . "',
                    '" . mysqli_real_escape_string($conn, $email) . "',
                    '" . mysqli_real_escape_string($conn, $level) . "',
                    '" . mysqli_real_escape_string($conn, $status) . "',
                    '" . mysqli_real_escape_string($conn, $jabatan) . "',
                    '" . mysqli_real_escape_string($conn, $bagian) . "',
                    '" . mysqli_real_escape_string($conn, $phone) . "',
                    '" . mysqli_real_escape_string($conn, $address) . "',
                    " . intval($_SESSION['user_id']) . ",
                    NOW()
                )";
                
                if (!mysqli_query($conn, $insert_sql)) {
                    throw new Exception('Gagal menyimpan data user: ' . mysqli_error($conn));
                }
                
                $new_id = mysqli_insert_id($conn);
                
                // Log activity
                if (function_exists('logActivity')) {
                    logActivity($_SESSION['user_id'], 'CREATE_USER', 'users', $new_id, array(
                        'username' => $username,
                        'nama' => $nama,
                        'level' => $level,
                        'status' => $status
                    ));
                }
                
                echo json_encode(array(
                    'success' => true, 
                    'message' => 'User berhasil dibuat',
                    'id' => $new_id
                ));
                
            } catch (Exception $e) {
                echo json_encode(array('success' => false, 'error' => $e->getMessage()));
            }
            break;
            
        case 'update_user':
            try {
                $id = intval($_POST['id']);
                $username = trim($_POST['username']);
                $nama = trim($_POST['nama']);
                $email = trim($_POST['email']);
                $level = $_POST['level'];
                $status = $_POST['status'];
                $jabatan = trim($_POST['jabatan']);
                $bagian = trim($_POST['bagian']);
                $phone = trim($_POST['phone']);
                $address = trim($_POST['address']);
                $new_password = isset($_POST['new_password']) ? $_POST['new_password'] : '';
                
                // Validation
                if (empty($username) || empty($nama) || empty($level)) {
                    throw new Exception('Username, nama, dan level harus diisi');
                }
                
                if (strlen($username) < 3) {
                    throw new Exception('Username minimal 3 karakter');
                }
                
                if (!empty($new_password) && strlen($new_password) < 6) {
                    throw new Exception('Password baru minimal 6 karakter');
                }
                
                if (!empty($email) && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    throw new Exception('Format email tidak valid');
                }
                
                // Get current data
                $conn = getConnection();
                $current_sql = "SELECT * FROM users WHERE id = $id";
                $current_result = mysqli_query($conn, $current_sql);
                if (!$current_result || mysqli_num_rows($current_result) == 0) {
                    throw new Exception('User tidak ditemukan');
                }
                $current_data = mysqli_fetch_assoc($current_result);
                
                // Check if username exists (excluding current user)
                $conn = getConnection();
                $check_sql = "SELECT id FROM users WHERE username = '" . mysqli_real_escape_string($conn, $username) . "' AND id != $id";
                $check_result = mysqli_query($conn, $check_sql);
                if ($check_result && mysqli_num_rows($check_result) > 0) {
                    throw new Exception('Username sudah ada');
                }
                
                // Check if email exists (excluding current user, if email provided)
                $conn = getConnection();
                if (!empty($email)) {
                    $email_check_sql = "SELECT id FROM users WHERE email = '" . mysqli_real_escape_string($conn, $email) . "' AND id != $id";
                    $email_check_result = mysqli_query($conn, $email_check_sql);
                    if ($email_check_result && mysqli_num_rows($email_check_result) > 0) {
                        throw new Exception('Email sudah digunakan');
                    }
                }
                
                // Prevent self-demotion
                if ($id == $_SESSION['user_id'] && $level != 'admin') {
                    throw new Exception('Anda tidak dapat mengubah level admin Anda sendiri');
                }
                
                // Prevent self-deactivation
                if ($id == $_SESSION['user_id'] && $status != 'aktif') {
                    throw new Exception('Anda tidak dapat menonaktifkan akun Anda sendiri');
                }
                
                // Build update query
                $update_fields = array(
                    "username = '" . mysqli_real_escape_string($conn, $username) . "'",
                    "nama = '" . mysqli_real_escape_string($conn, $nama) . "'",
                    "email = '" . mysqli_real_escape_string($conn, $email) . "'",
                    "level = '" . mysqli_real_escape_string($conn, $level) . "'",
                    "status = '" . mysqli_real_escape_string($conn, $status) . "'",
                    "jabatan = '" . mysqli_real_escape_string($conn, $jabatan) . "'",
                    "bagian = '" . mysqli_real_escape_string($conn, $bagian) . "'",
                    "phone = '" . mysqli_real_escape_string($conn, $phone) . "'",
                    "address = '" . mysqli_real_escape_string($conn, $address) . "'",
                    "updated_at = NOW()"
                );
                
                // Add password to update if provided
                if (!empty($new_password)) {
                    $update_fields[] = "password = '" . mysqli_real_escape_string($conn, $new_password) . "'";
                }
                
                $update_sql = "UPDATE users SET " . implode(', ', $update_fields) . " WHERE id = $id";
                
                if (!mysqli_query($conn, $update_sql)) {
                    throw new Exception('Gagal mengupdate data user: ' . mysqli_error($conn));
                }
                
                // Log activity
                if (function_exists('logActivity')) {
                    logActivity($_SESSION['user_id'], 'UPDATE_USER', 'users', $id, array(
                        'username' => $username,
                        'changes' => array(
                            'old_level' => $current_data['level'],
                            'new_level' => $level,
                            'old_status' => $current_data['status'],
                            'new_status' => $status,
                            'password_changed' => !empty($new_password)
                        )
                    ));
                }
                
                echo json_encode(array('success' => true, 'message' => 'User berhasil diupdate'));
                
            } catch (Exception $e) {
                echo json_encode(array('success' => false, 'error' => $e->getMessage()));
            }
            break;
            
        case 'delete_user':
            try {
                $id = intval($_POST['id']);
                
                // Get current data
                $conn = getConnection();
                $current_sql = "SELECT * FROM users WHERE id = $id";
                $current_result = mysqli_query($conn, $current_sql);
                if (!$current_result || mysqli_num_rows($current_result) == 0) {
                    throw new Exception('User tidak ditemukan');
                }
                $current_data = mysqli_fetch_assoc($current_result);
                
                // Prevent self-deletion
                if ($id == $_SESSION['user_id']) {
                    throw new Exception('Anda tidak dapat menghapus akun Anda sendiri');
                }
                
                // Check for related data
                $conn = getConnection();
                $related_checks = array(
                    'surat_masuk' => "SELECT COUNT(*) as count FROM surat_masuk WHERE user_input = $id",
                    'surat_keluar' => "SELECT COUNT(*) as count FROM surat_keluar WHERE user_input = $id",
                    'disposisi' => "SELECT COUNT(*) as count FROM disposisi WHERE dari_user = $id OR kepada_user = $id"
                );
                
                $has_related_data = false;
                $related_counts = array();
                
                foreach ($related_checks as $table => $query) {
                    $table_check = mysqli_query($conn, "SHOW TABLES LIKE '$table'");
                    if ($table_check && mysqli_num_rows($table_check) > 0) {
                        $result = mysqli_query($conn, $query);
                        if ($result) {
                            $count = intval(mysqli_fetch_assoc($result)['count']);
                            $related_counts[$table] = $count;
                            if ($count > 0) {
                                $has_related_data = true;
                            }
                        }
                    }
                }
                
                if ($has_related_data) {
                    $message = 'User tidak dapat dihapus karena memiliki data terkait: ';
                    $related_messages = array();
                    foreach ($related_counts as $table => $count) {
                        if ($count > 0) {
                            $related_messages[] = "$count $table";
                        }
                    }
                    throw new Exception($message . implode(', ', $related_messages));
                }
                
                // Instead of deleting, we can deactivate
                $deactivate_sql = "UPDATE users SET status = 'nonaktif', updated_at = NOW() WHERE id = $id";
                if (!mysqli_query($conn, $deactivate_sql)) {
                    throw new Exception('Gagal menonaktifkan user: ' . mysqli_error($conn));
                }
                
                // Log activity
                if (function_exists('logActivity')) {
                    logActivity($_SESSION['user_id'], 'DEACTIVATE_USER', 'users', $id, array(
                        'username' => $current_data['username'],
                        'nama' => $current_data['nama'],
                        'reason' => 'Deactivated instead of delete due to related data'
                    ));
                }
                
                echo json_encode(array('success' => true, 'message' => 'User berhasil dinonaktifkan'));
                
            } catch (Exception $e) {
                echo json_encode(array('success' => false, 'error' => $e->getMessage()));
            }
            break;
            
        case 'get_user_detail':
            try {
                $id = intval($_POST['id']);
                $conn = getConnection();
                $sql = "SELECT u.*, 
                           COUNT(la.id) as total_login_attempts,
                           SUM(CASE WHEN la.success = 1 THEN 1 ELSE 0 END) as successful_logins,
                           MAX(CASE WHEN la.success = 1 THEN la.created_at END) as last_successful_login
                        FROM users u
                        LEFT JOIN login_attempts la ON u.username = la.username
                        WHERE u.id = $id
                        GROUP BY u.id";
                
                $result = mysqli_query($conn, $sql);
                if (!$result || mysqli_num_rows($result) == 0) {
                    throw new Exception('User tidak ditemukan');
                }
                
                $data = mysqli_fetch_assoc($result);
                
                // Remove password from response
                unset($data['password']);
                
                echo json_encode(array('success' => true, 'data' => $data));
                
            } catch (Exception $e) {
                echo json_encode(array('success' => false, 'error' => $e->getMessage()));
            }
            break;
            
        case 'reset_password':
            try {
                $id = intval($_POST['id']);
                $new_password = $_POST['new_password'];
                
                if (empty($new_password)) {
                    throw new Exception('Password baru harus diisi');
                }
                
                if (strlen($new_password) < 6) {
                    throw new Exception('Password minimal 6 karakter');
                }
                
                // Get current data
                $conn = getConnection();
                $current_sql = "SELECT username, nama FROM users WHERE id = $id";
                $current_result = mysqli_query($conn, $current_sql);
                if (!$current_result || mysqli_num_rows($current_result) == 0) {
                    throw new Exception('User tidak ditemukan');
                }
                $current_data = mysqli_fetch_assoc($current_result);
                
                // Update password
                $update_sql = "UPDATE users SET 
                    password = '" . mysqli_real_escape_string($conn, $new_password) . "',
                    updated_at = NOW()
                    WHERE id = $id";
                
                if (!mysqli_query($conn, $update_sql)) {
                    throw new Exception('Gagal mereset password: ' . mysqli_error($conn));
                }
                
                // Log activity
                if (function_exists('logActivity')) {
                    logActivity($_SESSION['user_id'], 'RESET_PASSWORD', 'users', $id, array(
                        'username' => $current_data['username'],
                        'target_user' => $current_data['nama']
                    ));
                }
                
                echo json_encode(array('success' => true, 'message' => 'Password berhasil direset'));
                
            } catch (Exception $e) {
                echo json_encode(array('success' => false, 'error' => $e->getMessage()));
            }
            break;
    }
    exit;
}

// Ambil koneksi database dari helper function
$conn = getConnection();

// Get dashboard statistics
$conn = getConnection();
$stats_sql = "SELECT 
    COUNT(*) as total_users,
    SUM(CASE WHEN status = 'aktif' THEN 1 ELSE 0 END) as active_users,
    SUM(CASE WHEN status = 'nonaktif' THEN 1 ELSE 0 END) as inactive_users,
    SUM(CASE WHEN level = 'admin' THEN 1 ELSE 0 END) as admin_count,
    SUM(CASE WHEN level = 'kepsek' THEN 1 ELSE 0 END) as kepsek_count,
    SUM(CASE WHEN level = 'petugas' THEN 1 ELSE 0 END) as petugas_count,
    SUM(CASE WHEN level = 'staff' THEN 1 ELSE 0 END) as staff_count,
    SUM(CASE WHEN DATE(created_at) = CURDATE() THEN 1 ELSE 0 END) as today_count
    FROM users";

$stats_result = mysqli_query($conn, $stats_sql);
if ($stats_result) {
    $stats = mysqli_fetch_assoc($stats_result);
} else {
    // Default jika query gagal
    $stats = array(
        'total_users'   => 0,
        'active_users'  => 0,
        'inactive_users'=> 0,
        'admin_count'   => 0,
        'kepsek_count'  => 0,
        'petugas_count' => 0,
        'staff_count'   => 0,
        'today_count'   => 0
    );
}

// Pastikan semua nilai integer valid
foreach ($stats as $key => $value) {
    $stats[$key] = max(0, intval($value));
}

// Helper function untuk format waktu - PHP 5 Compatible
function timeAgo($datetime) {
    $time = time() - strtotime($datetime);
    
    if($time < 60) return 'baru saja';
    if($time < 3600) return floor($time/60) . ' menit yang lalu';
    if($time < 86400) return floor($time/3600) . ' jam yang lalu';
    if($time < 2592000) return floor($time/86400) . ' hari yang lalu';
    if($time < 31536000) return floor($time/2592000) . ' bulan yang lalu';
    
    return floor($time/31536000) . ' tahun yang lalu';
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>Manajemen Pengguna</title>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">
    <style>
        /* Ultra Premium Dark Graphite Theme - Dashboard Enhanced */
        * { 
            font-family: 'Inter', sans-serif; 
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }
        
        :root {
            /* Premium Dark Graphite Palette */
            --primary-950: #0c0a0f;
            --primary-900: #1a1625;
            --primary-850: #2d2438;
            --primary-800: #3f334c;
            
            /* Dashboard Specific Colors */
            --dashboard-primary: #059669;
            --dashboard-secondary: #047857;
            --dashboard-success: #10b981;
            --dashboard-warning: #f59e0b;
            --dashboard-danger: #ef4444;
            --dashboard-info: #3b82f6;
            --dashboard-purple: #8b5cf6;
            
            /* Premium Glass Effects */
            --glass-bg: rgba(229, 231, 235, 0.08);
            --glass-bg-strong: rgba(229, 231, 235, 0.12);
            --glass-border: rgba(229, 231, 235, 0.18);
            --glass-shadow: 0 20px 50px rgba(12, 10, 15, 0.4);
            --glass-shadow-strong: 0 25px 70px rgba(12, 10, 15, 0.5);
            
            /* Premium Text Colors */
            --text-primary: #f9fafb;
            --text-secondary: #e5e7eb;
            --text-muted: #9ca3af;
            --text-accent: #60a5fa;
        }
        
        body {
            background: linear-gradient(135deg, 
                var(--primary-950) 0%, 
                var(--primary-900) 20%, 
                var(--primary-850) 40%, 
                var(--primary-900) 60%, 
                var(--primary-950) 100%);
            min-height: 100vh;
            color: var(--text-primary);
            overflow-x: hidden;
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
                radial-gradient(circle at 25% 25%, rgba(5, 150, 105, 0.15) 0%, transparent 50%),
                radial-gradient(circle at 75% 25%, rgba(4, 120, 87, 0.1) 0%, transparent 50%),
                radial-gradient(circle at 25% 75%, rgba(16, 185, 129, 0.08) 0%, transparent 50%),
                radial-gradient(circle at 75% 75%, rgba(52, 211, 153, 0.1) 0%, transparent 50%);
            pointer-events: none;
            z-index: -1;
            animation: backgroundShift 25s ease-in-out infinite;
        }
        
        @keyframes backgroundShift {
            0%, 100% { opacity: 1; transform: scale(1) rotate(0deg); }
            33% { opacity: 0.8; transform: scale(1.03) rotate(1deg); }
            66% { opacity: 0.9; transform: scale(0.97) rotate(-1deg); }
        }
        
        /* Premium Sidebar */
        .sidebar { 
            min-height: 100vh; 
            background: var(--glass-bg-strong);
            backdrop-filter: blur(25px);
            border-right: 1px solid var(--glass-border);
            box-shadow: var(--glass-shadow);
            position: relative;
            z-index: 100;
        }
        
        .sidebar::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: linear-gradient(180deg, 
                rgba(255, 255, 255, 0.05) 0%, 
                rgba(255, 255, 255, 0.02) 50%, 
                rgba(255, 255, 255, 0.05) 100%);
            pointer-events: none;
            z-index: -1;
        }
        
        .sidebar-brand {
            background: linear-gradient(135deg, var(--dashboard-primary), var(--dashboard-secondary));
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            font-weight: 900;
            font-size: 1.5rem;
            position: relative;
            z-index: 2;
        }
        
        .sidebar .nav-link { 
            color: var(--text-secondary); 
            border-radius: 16px; 
            margin: 8px 12px; 
            padding: 16px 20px;
            transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
            text-decoration: none;
            font-weight: 600;
            position: relative;
            overflow: hidden;
            z-index: 2;
            backdrop-filter: blur(20px);
            border: 1px solid rgba(229, 231, 235, 0.05);
            background: rgba(255, 255, 255, 0.03);
        }
        
        .sidebar .nav-link::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.15), transparent);
            transition: left 0.6s ease;
        }
        
        .sidebar .nav-link i {
            margin-right: 12px;
            font-size: 16px;
            width: 20px;
            text-align: center;
        }
        
        .sidebar .nav-link:hover { 
            background: rgba(229, 231, 235, 0.1); 
            color: var(--text-primary); 
            transform: translateX(8px) translateY(-2px);
            box-shadow: 0 8px 25px rgba(12, 10, 15, 0.3);
            border-color: rgba(255, 255, 255, 0.2);
        }
        
        .sidebar .nav-link:hover::before {
            left: 100%;
        }
        
        .sidebar .nav-link.active { 
            background: linear-gradient(135deg, var(--dashboard-primary), var(--dashboard-secondary));
            color: var(--text-primary);
            font-weight: 800;
            transform: translateX(6px) scale(1.02);
            box-shadow: 0 12px 35px rgba(5, 150, 105, 0.4);
            border-color: rgba(5, 150, 105, 0.4);
        }
        
        /* Premium Cards */
        .premium-card {
            background: var(--glass-bg);
            backdrop-filter: blur(25px);
            border: 1px solid var(--glass-border);
            border-radius: 24px;
            box-shadow: var(--glass-shadow);
            transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
            position: relative;
            overflow: hidden;
            animation: slideInUp 0.6s ease-out;
        }

        @keyframes slideInUp {
            0% {
                opacity: 0;
                transform: translateY(30px);
            }
            100% {
                opacity: 1;
                transform: translateY(0);
            }
        }
        
        .premium-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 2px;
            background: linear-gradient(90deg, 
                transparent 0%, 
                rgba(5, 150, 105, 0.6) 25%, 
                rgba(4, 120, 87, 0.8) 50%, 
                rgba(16, 185, 129, 0.6) 75%, 
                transparent 100%);
        }
        
        .premium-card:hover {
            transform: translateY(-8px) scale(1.02);
            box-shadow: var(--glass-shadow-strong);
            border-color: rgba(229, 231, 235, 0.3);
        }
        
        /* NEW: Enhanced Ultra Premium Statistics Cards with Gorgeous Gradients */
        .stats-card {
            background: var(--glass-bg);
            backdrop-filter: blur(30px);
            border: 1px solid transparent;
            border-radius: 24px;
            padding: 25px;
            transition: all 0.5s cubic-bezier(0.4, 0, 0.2, 1);
            position: relative;
            overflow: hidden;
            min-height: 160px;
            cursor: pointer;
            transform-style: preserve-3d;
        }
        
        .stats-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            border-radius: 24px;
            padding: 2px;
            background: linear-gradient(135deg, transparent, rgba(255,255,255,0.1), transparent);
            -webkit-mask: linear-gradient(#fff 0 0) content-box, linear-gradient(#fff 0 0);
            -webkit-mask-composite: exclude;
            z-index: 1;
        }
        
        .stats-card::after {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: linear-gradient(135deg, rgba(255,255,255,0.05), transparent, rgba(255,255,255,0.02));
            border-radius: 24px;
            z-index: 2;
            opacity: 0;
            transition: opacity 0.3s ease;
        }
        
        .stats-card:hover::after {
            opacity: 1;
        }
        
        .stats-card:hover {
            transform: translateY(-12px) scale(1.03) rotateX(5deg);
            box-shadow: 
                0 30px 80px rgba(0,0,0,0.3),
                0 0 50px rgba(255,255,255,0.1),
                inset 0 1px 0 rgba(255,255,255,0.2);
        }
        
        /* Unique gradient backgrounds for each stat card */
        .stats-card.total-users {
            background: linear-gradient(135deg, 
                rgba(6, 182, 212, 0.15) 0%,
                rgba(59, 130, 246, 0.12) 25%,
                rgba(147, 51, 234, 0.10) 50%,
                rgba(219, 39, 119, 0.12) 100%);
            border: 1px solid rgba(6, 182, 212, 0.3);
        }
        
        .stats-card.active-users {
            background: linear-gradient(135deg, 
                rgba(16, 185, 129, 0.15) 0%,
                rgba(52, 211, 153, 0.12) 25%,
                rgba(34, 197, 94, 0.10) 50%,
                rgba(132, 204, 22, 0.12) 100%);
            border: 1px solid rgba(16, 185, 129, 0.3);
        }
        
        .stats-card.inactive-users {
            background: linear-gradient(135deg, 
                rgba(245, 158, 11, 0.15) 0%,
                rgba(251, 191, 36, 0.12) 25%,
                rgba(252, 176, 64, 0.10) 50%,
                rgba(251, 146, 60, 0.12) 100%);
            border: 1px solid rgba(245, 158, 11, 0.3);
        }
        
        .stats-card.admin-users {
            background: linear-gradient(135deg, 
                rgba(239, 68, 68, 0.15) 0%,
                rgba(248, 113, 113, 0.12) 25%,
                rgba(252, 165, 165, 0.10) 50%,
                rgba(254, 202, 202, 0.12) 100%);
            border: 1px solid rgba(239, 68, 68, 0.3);
        }
        
        .stats-card.kepsek-users {
            background: linear-gradient(135deg, 
                rgba(139, 92, 246, 0.15) 0%,
                rgba(167, 139, 250, 0.12) 25%,
                rgba(196, 181, 253, 0.10) 50%,
                rgba(221, 214, 254, 0.12) 100%);
            border: 1px solid rgba(139, 92, 246, 0.3);
        }
        
        .stats-card.new-today {
            background: linear-gradient(135deg, 
                rgba(236, 72, 153, 0.15) 0%,
                rgba(244, 114, 182, 0.12) 25%,
                rgba(251, 207, 232, 0.10) 50%,
                rgba(253, 230, 138, 0.12) 100%);
            border: 1px solid rgba(236, 72, 153, 0.3);
        }
        
        .stats-icon {
            width: 75px;
            height: 75px;
            border-radius: 20px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 2rem;
            margin-bottom: 20px;
            position: relative;
            z-index: 10;
            transition: all 0.4s ease;
        }
        
        .stats-card:hover .stats-icon {
            transform: scale(1.1) rotateY(10deg);
        }
        
        .stats-card.total-users .stats-icon {
            background: linear-gradient(135deg, #06b6d4, #3b82f6);
            color: #ffffff;
            box-shadow: 0 15px 35px rgba(6, 182, 212, 0.4);
        }
        
        .stats-card.active-users .stats-icon {
            background: linear-gradient(135deg, #10b981, #34d399);
            color: #ffffff;
            box-shadow: 0 15px 35px rgba(16, 185, 129, 0.4);
        }
        
        .stats-card.inactive-users .stats-icon {
            background: linear-gradient(135deg, #f59e0b, #fbbf24);
            color: #ffffff;
            box-shadow: 0 15px 35px rgba(245, 158, 11, 0.4);
        }
        
        .stats-card.admin-users .stats-icon {
            background: linear-gradient(135deg, #ef4444, #f87171);
            color: #ffffff;
            box-shadow: 0 15px 35px rgba(239, 68, 68, 0.4);
        }
        
        .stats-card.kepsek-users .stats-icon {
            background: linear-gradient(135deg, #8b5cf6, #a78bfa);
            color: #ffffff;
            box-shadow: 0 15px 35px rgba(139, 92, 246, 0.4);
        }
        
        .stats-card.new-today .stats-icon {
            background: linear-gradient(135deg, #ec4899, #f472b6);
            color: #ffffff;
            box-shadow: 0 15px 35px rgba(236, 72, 153, 0.4);
        }
        
        .stats-number {
            font-size: 2.8rem;
            font-weight: 900;
            color: var(--text-primary);
            margin-bottom: 12px;
            line-height: 1;
            text-shadow: 0 4px 8px rgba(0,0,0,0.3);
            position: relative;
            z-index: 10;
            transition: all 0.3s ease;
        }
        
        .stats-card:hover .stats-number {
            transform: scale(1.05);
            text-shadow: 0 6px 12px rgba(0,0,0,0.4);
        }
        
        .stats-label {
            font-size: 0.95rem;
            color: var(--text-secondary);
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 1px;
            position: relative;
            z-index: 10;
            opacity: 0.9;
        }
        
        .stats-card:hover .stats-label {
            opacity: 1;
            color: var(--text-primary);
        }
        
        /* Floating animation for stats cards */
        @keyframes floatStats {
            0%, 100% { transform: translateY(0px); }
            50% { transform: translateY(-10px); }
        }
        
        .stats-card:nth-child(odd) {
            animation: floatStats 6s ease-in-out infinite;
            animation-delay: 0s;
        }
        
        .stats-card:nth-child(even) {
            animation: floatStats 6s ease-in-out infinite;
            animation-delay: 3s;
        }
        
        /* Enhanced Table */
        .users-table {
            background: var(--glass-bg);
            backdrop-filter: blur(25px);
            border-radius: 20px;
            overflow: hidden;
            border: 1px solid var(--glass-border);
            box-shadow: var(--glass-shadow);
        }
        
        .users-table .table {
            margin-bottom: 0;
            color: var(--text-primary);
        }
        
        .users-table .table thead th {
            background: linear-gradient(135deg, rgba(229, 231, 235, 0.15), rgba(229, 231, 235, 0.1));
            border-bottom: 1px solid var(--glass-border);
            color: var(--text-primary);
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.8px;
            font-size: 0.85rem;
            padding: 20px;
        }
        
        .users-table tbody tr {
            background: rgba(229, 231, 235, 0.02);
            border-bottom: 1px solid rgba(229, 231, 235, 0.06);
            transition: all 0.3s ease;
        }
        
        .users-table tbody tr:hover {
            background: rgba(229, 231, 235, 0.08);
            transform: translateX(4px);
        }
        
        .users-table tbody td {
            padding: 18px 20px;
            vertical-align: middle;
            border-bottom: 1px solid rgba(229, 231, 235, 0.06);
        }
        
        /* Status Badges */
        .status-badge {
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            border: 1px solid transparent;
        }
        
        .status-badge.aktif {
            background: rgba(16, 185, 129, 0.2);
            color: #6ee7b7;
            border-color: rgba(16, 185, 129, 0.3);
        }
        
        .status-badge.nonaktif {
            background: rgba(107, 114, 128, 0.2);
            color: #d1d5db;
            border-color: rgba(107, 114, 128, 0.3);
        }
        
        /* Level Badges */
        .level-badge {
            padding: 4px 8px;
            border-radius: 12px;
            font-size: 0.7rem;
            font-weight: 600;
            text-transform: uppercase;
            border: 1px solid transparent;
        }
        
        .level-badge.admin {
            background: rgba(239, 68, 68, 0.2);
            color: #fca5a5;
            border-color: rgba(239, 68, 68, 0.3);
        }
        
        .level-badge.kepsek {
            background: rgba(139, 92, 246, 0.2);
            color: #c4b5fd;
            border-color: rgba(139, 92, 246, 0.3);
        }
        
        .level-badge.petugas {
            background: rgba(59, 130, 246, 0.2);
            color: #60a5fa;
            border-color: rgba(59, 130, 246, 0.3);
        }
        
        .level-badge.staff {
            background: rgba(107, 114, 128, 0.2);
            color: #d1d5db;
            border-color: rgba(107, 114, 128, 0.3);
        }
        
        /* Enhanced Buttons - Same as Dashboard */
        .btn-dashboard-primary {
            background: linear-gradient(135deg, var(--dashboard-primary), var(--dashboard-secondary));
            border: none;
            color: var(--text-primary);
            border-radius: 12px;
            padding: 12px 24px;
            font-weight: 800;
            transition: all 0.4s ease;
            box-shadow: 0 6px 20px rgba(5, 150, 105, 0.3);
            position: relative;
            overflow: hidden;
        }
        
        .btn-dashboard-primary::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.2), transparent);
            transition: left 0.5s ease;
        }
        
        .btn-dashboard-primary:hover::before {
            left: 100%;
        }
        
        .btn-dashboard-primary:hover {
            transform: translateY(-3px) scale(1.02);
            box-shadow: 0 12px 30px rgba(5, 150, 105, 0.4);
            color: var(--text-primary);
        }
        
        .btn-glass {
            background: var(--glass-bg);
            backdrop-filter: blur(20px);
            border: 1px solid var(--glass-border);
            color: var(--text-primary);
            border-radius: 8px;
            padding: 8px 16px;
            transition: all 0.3s ease;
            font-weight: 600;
            font-size: 0.85rem;
        }
        
        .btn-glass:hover {
            background: rgba(229, 231, 235, 0.12);
            color: var(--text-primary);
            transform: translateY(-2px);
        }
        
        /* Enhanced Form Controls */
        .form-control-enhanced {
            background: var(--glass-bg);
            backdrop-filter: blur(20px);
            border: 2px solid var(--glass-border);
            border-radius: 12px;
            color: var(--text-primary);
            padding: 14px 18px;
            transition: all 0.4s ease;
        }
        
        .form-control-enhanced:focus {
            background: rgba(229, 231, 235, 0.12);
            border-color: var(--dashboard-primary);
            box-shadow: 0 0 25px rgba(5, 150, 105, 0.25);
             color: #6c757d;
        }
        
        .form-control-enhanced::placeholder {
            color: var(--text-muted);
        }
        
        /* Modal Enhancements */
        .modal-content {
            background: var(--glass-bg-strong);
            backdrop-filter: blur(30px);
            border: 1px solid var(--glass-border);
            border-radius: 24px;
            color: var(--text-primary);
            box-shadow: var(--glass-shadow-strong);
        }
        
        .modal-header {
            border-bottom: 1px solid var(--glass-border);
            background: linear-gradient(135deg, rgba(5, 150, 105, 0.1), rgba(5, 150, 105, 0.05));
        }
        
        .modal-footer {
            border-top: 1px solid var(--glass-border);
        }
        
        /* User Avatar */
        .user-avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: linear-gradient(135deg, var(--dashboard-primary), var(--dashboard-secondary));
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 800;
            color: white;
            font-size: 1rem;
            border: 2px solid rgba(5, 150, 105, 0.3);
        }
        
        /* Loading and animations */
        .loading-spinner {
            width: 24px;
            height: 24px;
            border: 3px solid rgba(229, 231, 235, 0.3);
            border-radius: 50%;
            border-top-color: var(--dashboard-primary);
            animation: spin 1s ease-in-out infinite;
        }
        
        @keyframes spin {
            to { transform: rotate(360deg); }
        }
        
        .fade-in-up {
            animation: fadeInUp 0.8s ease;
        }
        
        @keyframes fadeInUp {
            from { opacity: 0; transform: translateY(40px); }
            to { opacity: 1; transform: translateY(0); }
        }
        
        .scale-in {
            animation: scaleIn 0.6s ease;
        }
        
        @keyframes scaleIn {
            from { opacity: 0; transform: scale(0.8); }
            to { opacity: 1; transform: scale(1); }
        }
        
        /* Responsive */
        @media (max-width: 768px) {
            .sidebar {
                position: fixed;
                top: 0;
                left: -320px;
                width: 320px;
                z-index: 1050;
                transition: left 0.4s ease;
            }
            
            .sidebar.show { left: 0; }
            .main-content { margin-left: 0; }
            .stats-card { margin-bottom: 20px; min-height: 140px; }
            .stats-number { font-size: 2.2rem; }
            .stats-icon { width: 60px; height: 60px; font-size: 1.5rem; }
        }
        
        /* Custom Scrollbar */
        ::-webkit-scrollbar {
            width: 10px;
        }
        
        ::-webkit-scrollbar-track {
            background: rgba(229, 231, 235, 0.05);
            border-radius: 10px;
        }
        
        ::-webkit-scrollbar-thumb {
            background: linear-gradient(135deg, var(--dashboard-primary), var(--dashboard-secondary));
            border-radius: 10px;
        }
        
        /* Toast Notifications */
        .toast-container {
            position: fixed;
            top: 20px;
            right: 20px;
            z-index: 9999;
        }
        
        .toast-custom {
            background: var(--glass-bg-strong);
            backdrop-filter: blur(25px);
            border: 1px solid var(--glass-border);
            border-radius: 16px;
            color: var(--text-primary);
            box-shadow: var(--glass-shadow);
            min-width: 350px;
        }
    </style>
</head>
<body>
    <div class="container-fluid">
        <div class="row">
            <!-- Premium Sidebar -->
            <div class="col-md-3 col-lg-2 sidebar p-3">
                <div class="text-center mb-4">
                    <h4 class="sidebar-brand mb-2">
                        <i class="fas fa-users me-2"></i> Pengguna
                    </h4>
                  
                </div>
                <nav class="nav flex-column">
                    <a class="nav-link" href="dashboard.php">
                        <i class="fas fa-tachometer-alt"></i>Dashboard
                    </a>
                    <a class="nav-link" href="surat_masuk.php">
                        <i class="fas fa-inbox"></i>Surat Masuk
                    </a>
                    <a class="nav-link" href="disposisi.php">
                        <i class="fas fa-share-alt"></i>Disposisi
                    </a>
                    <a class="nav-link" href="surat_keluar.php">
                        <i class="fas fa-paper-plane"></i>Surat Keluar
                    </a>
                    <a class="nav-link" href="monitoring.php">
                        <i class="fas fa-chart-line"></i>Monitoring
                    </a>
                    <a class="nav-link" href="laporan.php">
                        <i class="fas fa-file-alt"></i>Laporan
                    </a>
                    <a class="nav-link active" href="users.php">
                        <i class="fas fa-users"></i>Pengguna
                    </a>
                    <hr style="border-color: rgba(229, 231, 235, 0.3); margin: 24px 8px;">
                    <a class="nav-link" href="logout.php">
                        <i class="fas fa-sign-out-alt"></i>Keluar
                    </a>
                </nav>
            </div>

            <!-- Main Content -->
            <div class="col-md-9 col-lg-10 main-content p-4">
                <!-- Header -->
                <div class="premium-card p-4 mb-4 fade-in-up">
                    <div class="row align-items-center">
                        <div class="col-md-8">
                            <h1 class="text-white fw-bold mb-2" style="font-size: 2.2rem;">
                                <i class="fas fa-users me-3" style="color: var(--dashboard-primary);"></i>Manajemen Pengguna
                            </h1>
                            <p class="text-secondary mb-0" style="font-size: 1rem;">
                                <i class="fas fa-shield-alt me-2" style="color: var(--dashboard-success);"></i>
                                Kelola data pengguna
                            </p>
                        </div>
                        <div class="col-md-4 text-end">
                            <button class="btn btn-dashboard-primary" onclick="showCreateModal()">
                                <i class="fas fa-plus me-2"></i>Tambah User
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Enhanced Statistics Cards -->
                <div class="row mb-4">
                    <div class="col-lg-2 col-md-4 col-sm-6 mb-3">
                        <div class="stats-card total-users fade-in-up scale-in" style="animation-delay: 0.1s;">
                            <div class="stats-icon">
                                <i class="fas fa-users"></i>
                            </div>
                            <div class="stats-number"><?php echo $stats['total_users']; ?></div>
                            <div class="stats-label">Total Pengguna</div>
                        </div>
                    </div>
                    <div class="col-lg-2 col-md-4 col-sm-6 mb-3">
                        <div class="stats-card active-users fade-in-up scale-in" style="animation-delay: 0.2s;">
                            <div class="stats-icon">
                                <i class="fas fa-user-check"></i>
                            </div>
                            <div class="stats-number"><?php echo $stats['active_users']; ?></div>
                            <div class="stats-label">Aktif</div>
                        </div>
                    </div>
                    <div class="col-lg-2 col-md-4 col-sm-6 mb-3">
                        <div class="stats-card inactive-users fade-in-up scale-in" style="animation-delay: 0.3s;">
                            <div class="stats-icon">
                                <i class="fas fa-user-times"></i>
                            </div>
                            <div class="stats-number"><?php echo $stats['inactive_users']; ?></div>
                            <div class="stats-label">TIdak Aktif</div>
                        </div>
                    </div>
                    <div class="col-lg-2 col-md-4 col-sm-6 mb-3">
                        <div class="stats-card admin-users fade-in-up scale-in" style="animation-delay: 0.4s;">
                            <div class="stats-icon">
                                <i class="fas fa-user-shield"></i>
                            </div>
                            <div class="stats-number"><?php echo $stats['admin_count']; ?></div>
                            <div class="stats-label">Admin</div>
                        </div>
                    </div>
                    <div class="col-lg-2 col-md-4 col-sm-6 mb-3">
                        <div class="stats-card kepsek-users fade-in-up scale-in" style="animation-delay: 0.5s;">
                            <div class="stats-icon">
                                <i class="fas fa-user-tie"></i>
                            </div>
                            <div class="stats-number"><?php echo $stats['kepsek_count']; ?></div>
                            <div class="stats-label">Kepsek</div>
                        </div>
                    </div>
                    <div class="col-lg-2 col-md-4 col-sm-6 mb-3">
                        <div class="stats-card new-today fade-in-up scale-in" style="animation-delay: 0.6s;">
                            <div class="stats-icon">
                                <i class="fas fa-user-plus"></i>
                            </div>
                            <div class="stats-number"><?php echo $stats['today_count']; ?></div>
                            <div class="stats-label">Baru Hari Ini</div>
                        </div>
                    </div>
                </div>

                <!-- Filters -->
                <div class="premium-card p-4 mb-4">
                    <div class="row">
                        <div class="col-md-4 mb-3">
                            <label class="form-label text-white fw-semibold">
                                <i class="fas fa-search me-2"></i>Cari Pengguna
                            </label>
                            <input type="text" class="form-control form-control-enhanced" id="searchInput" 
                                   placeholder="Cari berdasarkan nama, username, atau email...">
                        </div>
                        <div class="col-md-3 mb-3">
                            <label class="form-label text-white fw-semibold">
                                <i class="fas fa-user-tag me-2"></i>Filter Level
                            </label>
                            <select class="form-select form-control-enhanced" id="levelFilter">
                                <option value="">Semua Level</option>
                                <option value="admin">Admin</option>
                                <option value="kepsek">Kepala Sekolah</option>
                                <option value="petugas">Petugas</option>
                                <option value="staff">Staff</option>
                            </select>
                        </div>
                        <div class="col-md-3 mb-3">
                            <label class="form-label text-white fw-semibold">
                                <i class="fas fa-toggle-on me-2"></i>Filter Status
                            </label>
                            <select class="form-select form-control-enhanced" id="statusFilter">
                                <option value="">Semua Status</option>
                                <option value="aktif">Aktif</option>
                                <option value="nonaktif">Non-Aktif</option>
                            </select>
                        </div>
                        <div class="col-md-2 mb-3">
                            <label class="form-label text-white fw-semibold">
                                <i class="fas fa-cogs me-2"></i>Aksi
                            </label>
                            <div>
                                <button class="btn btn-glass w-100" onclick="refreshUsers()">
                                    <i class="fas fa-sync-alt me-1"></i>Segarkan
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Users Table -->
                <div class="users-table">
                    <div class="table-responsive">
                        <table class="table table-hover">
                            <thead>
                                <tr>
                                    <th><i class="fas fa-user me-2"></i>Info Pengguna</th>
                                    <th><i class="fas fa-address-card me-2"></i>Kontak</th>
                                    <th><i class="fas fa-user-tag me-2"></i>Level & Status</th>
                                    <th><i class="fas fa-chart-line me-2"></i>Aktivitas Masuk</th>
                                    <th><i class="fas fa-cogs me-2"></i>Aksi</th>
                                </tr>
                            </thead>
                            <tbody id="usersTableBody">
                                <!-- Users data will be loaded here -->
                                <tr>
                                    <td colspan="5" class="text-center py-5">
                                        <div class="loading-spinner mb-3"></div>
                                        <p class="text-muted">Loading users data...</p>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Pagination -->
                <div class="d-flex justify-content-between align-items-center mt-4">
                    <div class="text-muted">
                        <span id="paginationInfo">Loading...</span>
                    </div>
                    <div id="paginationControls">
                        <!-- Pagination buttons will be loaded here -->
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Create/Edit User Modal -->  
    <div class="modal fade" id="userModal" tabindex="-1">
        <div class="modal-dialog modal-xl">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="modalTitle">
                        <i class="fas fa-user-plus me-2"></i>Tambah User Baru
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <form id="userForm">
                        <input type="hidden" id="userId" name="id">
                        
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label text-white fw-semibold">
                                    <i class="fas fa-user me-2"></i>Username *
                                </label>
                                <input type="text" class="form-control form-control-enhanced" id="username" name="username" required>
                                <small class="text-muted">Minimal 3 karakter, hanya huruf, angka, dan underscore</small>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label text-white fw-semibold">
                                    <i class="fas fa-id-card me-2"></i>Nama Lengkap *
                                </label>
                                <input type="text" class="form-control form-control-enhanced" id="nama" name="nama" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label text-white fw-semibold">
                                    <i class="fas fa-lock me-2"></i>Password *
                                </label>
                                <input type="password" class="form-control form-control-enhanced" id="password" name="password" required>
                                <small class="text-muted">Minimal 6 karakter</small>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label text-white fw-semibold">
                                    <i class="fas fa-envelope me-2"></i>Email
                                </label>
                                <input type="email" class="form-control form-control-enhanced" id="email" name="email">
                            </div>
                            <div class="col-md-4 mb-3">
                                <label class="form-label text-white fw-semibold">
                                    <i class="fas fa-user-tag me-2"></i>Level *
                                </label>
                                <select class="form-select form-control-enhanced" id="level" name="level" required>
                                    <option value="">Pilih Level</option>
                                    <option value="admin">Administrator</option>
                                    <option value="kepsek">Kepala Sekolah</option>
                                    <option value="petugas">Petugas</option>
                                    <option value="staff">Staff</option>
                                </select>
                            </div>
                            <div class="col-md-4 mb-3">
                                <label class="form-label text-white fw-semibold">
                                    <i class="fas fa-toggle-on me-2"></i>Status
                                </label>
                                <select class="form-select form-control-enhanced" id="status" name="status">
                                    <option value="aktif">Aktif</option>
                                    <option value="nonaktif">Non-Aktif</option>
                                </select>
                            </div>
                            <div class="col-md-4 mb-3">
                                <label class="form-label text-white fw-semibold">
                                    <i class="fas fa-phone me-2"></i>Phone
                                </label>
                                <input type="tel" class="form-control form-control-enhanced" id="phone" name="phone">
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label text-white fw-semibold">
                                    <i class="fas fa-briefcase me-2"></i>Jabatan
                                </label>
                                <input type="text" class="form-control form-control-enhanced" id="jabatan" name="jabatan">
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label text-white fw-semibold">
                                    <i class="fas fa-building me-2"></i>Bagian
                                </label>
                                <input type="text" class="form-control form-control-enhanced" id="bagian" name="bagian">
                            </div>
                            <div class="col-12 mb-3">
                                <label class="form-label text-white fw-semibold">
                                    <i class="fas fa-map-marker-alt me-2"></i>Alamat
                                </label>
                                <textarea class="form-control form-control-enhanced" id="address" name="address" rows="3"></textarea>
                            </div>
                        </div>
                        
                        <!-- Edit mode additional fields -->
                        <div id="editModeFields" style="display: none;">
                            <hr class="my-4">
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label class="form-label text-white fw-semibold">
                                        <i class="fas fa-key me-2"></i>Password Baru
                                    </label>
                                    <input type="password" class="form-control form-control-enhanced" id="newPassword" name="new_password">
                                    <small class="text-muted">Kosongkan jika tidak ingin mengubah password</small>
                                </div>
                            </div>
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-glass" data-bs-dismiss="modal">
                        <i class="fas fa-times me-2"></i>Cancel
                    </button>
                    <button type="button" class="btn btn-dashboard-primary" onclick="saveUser()">
                        <i class="fas fa-save me-2"></i>Simpan User
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Reset Password Modal -->
    <div class="modal fade" id="resetPasswordModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="fas fa-key me-2"></i>Reset Password User
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <form id="resetPasswordForm">
                        <input type="hidden" id="resetUserId">
                        <div class="mb-3">
                            <label class="form-label text-white fw-semibold">
                                <i class="fas fa-lock me-2"></i>Password Baru *
                            </label>
                            <input type="password" class="form-control form-control-enhanced" id="resetNewPassword" required>
                            <small class="text-muted">Minimal 6 karakter</small>
                        </div>
                        <div class="mb-3">
                            <label class="form-label text-white fw-semibold">
                                <i class="fas fa-lock me-2"></i>Konfirmasi Password *
                            </label>
                            <input type="password" class="form-control form-control-enhanced" id="resetConfirmPassword" required>
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-glass" data-bs-dismiss="modal">
                        <i class="fas fa-times me-2"></i>Cancel
                    </button>
                    <button type="button" class="btn btn-dashboard-primary" onclick="resetPassword()">
                        <i class="fas fa-key me-2"></i>Reset Password
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Toast Container -->
    <div class="toast-container"></div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Global variables - PHP 5 Compatible
        var currentPage = 1;
        var currentSearch = '';
        var currentLevelFilter = '';
        var currentStatusFilter = '';
        var isEditMode = false;

        // Initialize on page load
        document.addEventListener('DOMContentLoaded', function() {
            loadUsers();
            setupEventListeners();
        });

        function setupEventListeners() {
            // Search functionality
            document.getElementById('searchInput').addEventListener('input', debounce(function() {
                currentSearch = this.value;
                currentPage = 1;
                loadUsers();
            }, 300));

            // Filter functionality
            document.getElementById('levelFilter').addEventListener('change', function() {
                currentLevelFilter = this.value;
                currentPage = 1;
                loadUsers();
            });

            document.getElementById('statusFilter').addEventListener('change', function() {
                currentStatusFilter = this.value;
                currentPage = 1;
                loadUsers();
            });
        }

        function loadUsers(page) {
            if (page) currentPage = page;
            
            var xhr = new XMLHttpRequest();
            xhr.open('POST', '', true);
            xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
            
            xhr.onreadystatechange = function() {
                if (xhr.readyState === 4 && xhr.status === 200) {
                    try {
                        var result = JSON.parse(xhr.responseText);
                        if (result.success) {
                            displayUsers(result.data);
                            updatePagination(result.pagination);
                        } else {
                            showToast('Error loading users: ' + result.error, 'error');
                        }
                    } catch (error) {
                        showToast('Error processing users data', 'error');
                        console.error('Error:', error);
                    }
                }
            };
            
            var params = 'action=get_users' +
                        '&page=' + currentPage +
                        '&search=' + encodeURIComponent(currentSearch) +
                        '&level_filter=' + encodeURIComponent(currentLevelFilter) +
                        '&status_filter=' + encodeURIComponent(currentStatusFilter);
            
            xhr.send(params);
        }

        function displayUsers(usersList) {
            var tbody = document.getElementById('usersTableBody');
            var html = '';
            
            if (usersList.length === 0) {
                html = '<tr><td colspan="5" class="text-center py-5">' +
                    '<i class="fas fa-users fa-4x mb-3" style="opacity: 0.3;"></i>' +
                    '<p class="text-muted">Tidak ada users ditemukan</p></td></tr>';
            } else {
                for (var i = 0; i < usersList.length; i++) {
                    var user = usersList[i];
                    var initials = user.nama.split(' ').map(function(n) { return n[0]; }).join('').substring(0, 2).toUpperCase();
                    
                    html += '<tr>' +
                        '<td>' +
                            '<div class="d-flex align-items-center">' +
                                '<div class="user-avatar me-3">' + initials + '</div>' +
                                '<div>' +
                                    '<div class="fw-bold text-white">' + user.nama + '</div>' +
                                    '<div class="text-muted small">@' + user.username + '</div>' +
                                    '<div class="text-muted small">ID: ' + user.id + '</div>' +
                                '</div>' +
                            '</div>' +
                        '</td>' +
                        '<td>' +
                            '<div>' +
                                (user.email ? '<div class="text-white small"><i class="fas fa-envelope me-1"></i>' + user.email + '</div>' : '') +
                                (user.phone ? '<div class="text-muted small"><i class="fas fa-phone me-1"></i>' + user.phone + '</div>' : '') +
                                (user.jabatan ? '<div class="text-info small"><i class="fas fa-briefcase me-1"></i>' + user.jabatan + '</div>' : '') +
                                (user.bagian ? '<div class="text-secondary small"><i class="fas fa-building me-1"></i>' + user.bagian + '</div>' : '') +
                            '</div>' +
                        '</td>' +
                        '<td>' +
                            '<span class="level-badge ' + user.level + '">' + user.level + '</span><br>' +
                            '<span class="status-badge ' + user.status + ' mt-1 d-inline-block">' + user.status + '</span><br>' +
                            '<small class="text-muted">Created: ' + formatDate(user.created_at) + '</small>' +
                        '</td>' +
                        '<td>' +
                            '<div class="small">' +
                                '<div class="text-white">Total Logins: <strong>' + user.login_count_total + '</strong></div>' +
                                '<div class="text-success">Success: ' + user.successful_logins + '</div>' +
                                (user.today_logins > 0 ? '<div class="text-info">Today: ' + user.today_logins + '</div>' : '') +
                                (user.last_login_attempt ? '<div class="text-muted">Last: ' + formatDate(user.last_login_attempt) + '</div>' : '') +
                                (user.last_ip ? '<div class="text-muted small">IP: ' + user.last_ip + '</div>' : '') +
                            '</div>' +
                        '</td>' +
                        '<td>' +
                            '<div class="btn-group-vertical" role="group">' +
                                '<button class="btn btn-glass btn-sm mb-1" onclick="editUser(' + user.id + ')" title="Edit">' +
                                    '<i class="fas fa-edit"></i> Edit' +
                                '</button>' +
                                '<button class="btn btn-glass btn-sm mb-1" onclick="resetPasswordModal(' + user.id + ')" title="Reset Password">' +
                                    '<i class="fas fa-key"></i> Reset' +
                                '</button>' +
                                '<button class="btn btn-glass btn-sm text-danger" onclick="deleteUser(' + user.id + ')" title="Delete/Deactivate">' +
                                    '<i class="fas fa-trash"></i> Delete' +
                                '</button>' +
                            '</div>' +
                        '</td>' +
                    '</tr>';
                }
            }
            
            tbody.innerHTML = html;
        }

        function updatePagination(pagination) {
            var info = document.getElementById('paginationInfo');
            var controls = document.getElementById('paginationControls');
            
            info.textContent = 'Showing ' + ((pagination.current_page - 1) * pagination.per_page + 1) + 
                              ' to ' + Math.min(pagination.current_page * pagination.per_page, pagination.total_records) + 
                              ' of ' + pagination.total_records + ' users';
            
            var html = '';
            
            if (pagination.total_pages > 1) {
                html += '<nav><ul class="pagination">';
                
                // Previous
                if (pagination.current_page > 1) {
                    html += '<li class="page-item"><button class="btn btn-glass btn-sm me-1" onclick="loadUsers(' + (pagination.current_page - 1) + ')">Previous</button></li>';
                }
                
                // Page numbers
                var startPage = Math.max(1, pagination.current_page - 2);
                var endPage = Math.min(pagination.total_pages, pagination.current_page + 2);
                
                for (var i = startPage; i <= endPage; i++) {
                    var activeClass = i === pagination.current_page ? ' btn-dashboard-primary' : ' btn-glass';
                    html += '<li class="page-item"><button class="btn' + activeClass + ' btn-sm me-1" onclick="loadUsers(' + i + ')">' + i + '</button></li>';
                }
                
                // Next
                if (pagination.current_page < pagination.total_pages) {
                    html += '<li class="page-item"><button class="btn btn-glass btn-sm" onclick="loadUsers(' + (pagination.current_page + 1) + ')">Next</button></li>';
                }
                
                html += '</ul></nav>';
            }
            
            controls.innerHTML = html;
        }

        function showCreateModal() {
            isEditMode = false;
            document.getElementById('modalTitle').innerHTML = '<i class="fas fa-user-plus me-2"></i>Tambah User Baru';
            document.getElementById('userForm').reset();
            document.getElementById('userId').value = '';
            document.getElementById('editModeFields').style.display = 'none';
            document.getElementById('password').required = true;
            
            new bootstrap.Modal(document.getElementById('userModal')).show();
        }

        function editUser(id) {
            isEditMode = true;
            document.getElementById('modalTitle').innerHTML = '<i class="fas fa-user-edit me-2"></i>Edit User';
            document.getElementById('userId').value = id;
            document.getElementById('editModeFields').style.display = 'block';
            document.getElementById('password').required = false;
            
            // Load user data
            var xhr = new XMLHttpRequest();
            xhr.open('POST', '', true);
            xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
            
            xhr.onreadystatechange = function() {
                if (xhr.readyState === 4 && xhr.status === 200) {
                    try {
                        var result = JSON.parse(xhr.responseText);
                        if (result.success) {
                            var data = result.data;
                            document.getElementById('username').value = data.username;
                            document.getElementById('nama').value = data.nama;
                            document.getElementById('email').value = data.email || '';
                            document.getElementById('level').value = data.level;
                            document.getElementById('status').value = data.status;
                            document.getElementById('jabatan').value = data.jabatan || '';
                            document.getElementById('bagian').value = data.bagian || '';
                            document.getElementById('phone').value = data.phone || '';
                            document.getElementById('address').value = data.address || '';
                            
                            new bootstrap.Modal(document.getElementById('userModal')).show();
                        } else {
                            showToast('Error loading user data: ' + result.error, 'error');
                        }
                    } catch (error) {
                        showToast('Error processing user data', 'error');
                    }
                }
            };
            
            xhr.send('action=get_user_detail&id=' + id);
        }

        function saveUser() {
            var form = document.getElementById('userForm');
            var formData = new FormData(form);
            
            var action = isEditMode ? 'update_user' : 'create_user';
            formData.append('action', action);
            
            var xhr = new XMLHttpRequest();
            xhr.open('POST', '', true);
            
            xhr.onreadystatechange = function() {
                if (xhr.readyState === 4 && xhr.status === 200) {
                    try {
                        var result = JSON.parse(xhr.responseText);
                        if (result.success) {
                            showToast(result.message, 'success');
                            bootstrap.Modal.getInstance(document.getElementById('userModal')).hide();
                            loadUsers();
                        } else {
                            showToast(result.error, 'error');
                        }
                    } catch (error) {
                        showToast('Error saving user', 'error');
                    }
                }
            };
            
            // Convert FormData to URLSearchParams for PHP 5 compatibility
            var params = new URLSearchParams();
            for (var pair of formData.entries()) {
                params.append(pair[0], pair[1]);
            }
            
            xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
            xhr.send(params.toString());
        }

        function deleteUser(id) {
            if (confirm('Apakah Anda yakin ingin menghapus/menonaktifkan user ini?')) {
                var xhr = new XMLHttpRequest();
                xhr.open('POST', '', true);
                xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
                
                xhr.onreadystatechange = function() {
                    if (xhr.readyState === 4 && xhr.status === 200) {
                        try {
                            var result = JSON.parse(xhr.responseText);
                            if (result.success) {
                                showToast(result.message, 'success');
                                loadUsers();
                            } else {
                                showToast(result.error, 'error');
                            }
                        } catch (error) {
                            showToast('Error deleting user', 'error');
                        }
                    }
                };
                
                xhr.send('action=delete_user&id=' + id);
            }
        }

        function resetPasswordModal(id) {
            document.getElementById('resetUserId').value = id;
            document.getElementById('resetPasswordForm').reset();
            new bootstrap.Modal(document.getElementById('resetPasswordModal')).show();
        }

        function resetPassword() {
            var id = document.getElementById('resetUserId').value;
            var newPassword = document.getElementById('resetNewPassword').value;
            var confirmPassword = document.getElementById('resetConfirmPassword').value;
            
            if (!newPassword || !confirmPassword) {
                showToast('Password dan konfirmasi password harus diisi', 'error');
                return;
            }
            
            if (newPassword !== confirmPassword) {
                showToast('Password dan konfirmasi password tidak sama', 'error');
                return;
            }
            
            if (newPassword.length < 6) {
                showToast('Password minimal 6 karakter', 'error');
                return;
            }
            
            var xhr = new XMLHttpRequest();
            xhr.open('POST', '', true);
            xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
            
            xhr.onreadystatechange = function() {
                if (xhr.readyState === 4 && xhr.status === 200) {
                    try {
                        var result = JSON.parse(xhr.responseText);
                        if (result.success) {
                            showToast(result.message, 'success');
                            bootstrap.Modal.getInstance(document.getElementById('resetPasswordModal')).hide();
                        } else {
                            showToast(result.error, 'error');
                        }
                    } catch (error) {
                        showToast('Error resetting password', 'error');
                    }
                }
            };
            
            xhr.send('action=reset_password&id=' + id + '&new_password=' + encodeURIComponent(newPassword));
        }

        function refreshUsers() {
            currentPage = 1;
            currentSearch = '';
            currentLevelFilter = '';
            currentStatusFilter = '';
            
            document.getElementById('searchInput').value = '';
            document.getElementById('levelFilter').value = '';
            document.getElementById('statusFilter').value = '';
            
            loadUsers();
            showToast('Data users refreshed', 'info');
        }

        // Utility functions
        function debounce(func, delay) {
            var timeoutId;
            return function() {
                var context = this;
                var args = arguments;
                clearTimeout(timeoutId);
                timeoutId = setTimeout(function() {
                    func.apply(context, args);
                }, delay);
            };
        }

        function formatDate(dateString) {
            if (!dateString) return '-';
            var date = new Date(dateString);
            return date.toLocaleDateString('id-ID');
        }

        function showToast(message, type) {
            var toastContainer = document.querySelector('.toast-container');
            var toast = document.createElement('div');
            toast.className = 'toast show toast-custom fade-in-up';
            toast.setAttribute('role', 'alert');
            
            var iconMap = {
                'success': 'fas fa-check-circle',
                'error': 'fas fa-exclamation-triangle',
                'warning': 'fas fa-exclamation-circle',
                'info': 'fas fa-info-circle'
            };
            
            var colorMap = {
                'success': 'var(--dashboard-success)',
                'error': 'var(--dashboard-danger)',
                'warning': 'var(--dashboard-warning)',
                'info': 'var(--dashboard-primary)'
            };
            
            toast.innerHTML = 
                '<div class="toast-body p-3">' +
                    '<div class="d-flex align-items-center">' +
                        '<i class="' + (iconMap[type] || iconMap['info']) + ' me-3" style="color: ' + (colorMap[type] || colorMap['info']) + '; font-size: 1.2rem;"></i>' +
                        '<div class="flex-grow-1">' + message + '</div>' +
                        '<button type="button" class="btn-close btn-close-white ms-3" onclick="this.parentElement.parentElement.parentElement.remove()"></button>' +
                    '</div>' +
                '</div>';
            
            toastContainer.appendChild(toast);
            
            // Auto remove after 5 seconds
            setTimeout(function() {
                if (toast.parentElement) {
                    toast.remove();
                }
            }, 5000);
        }

        // Mobile sidebar toggle
        if (window.innerWidth < 768) {
            var toggleBtn = document.createElement('button');
            toggleBtn.className = 'btn btn-glass position-fixed';
            toggleBtn.style.cssText = 'top: 20px; left: 20px; z-index: 1051; width: 50px; height: 50px; border-radius: 50%; display: flex; align-items: center; justify-content: center;';
            toggleBtn.innerHTML = '<i class="fas fa-bars"></i>';
            toggleBtn.onclick = function() {
                document.querySelector('.sidebar').classList.toggle('show');
            };
            document.body.appendChild(toggleBtn);
        }
    </script>
</body>
</html>
