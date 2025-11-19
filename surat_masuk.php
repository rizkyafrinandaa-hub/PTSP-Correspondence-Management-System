<?php
define('PTSP_ACCESS', true);
require_once 'config.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: index.php');
    exit;
}

$conn = getConnection();

// Enhanced AJAX handlers for surat masuk - PHP 5 Compatible
if ($_POST && isset($_POST['action'])) {
    header('Content-Type: application/json');
    
    switch($_POST['action']) {
        case 'get_surat_masuk':
            try {
                $page = isset($_POST['page']) ? max(1, intval($_POST['page'])) : 1;
                $limit = 10; // Fixed to 10 records per page
                $offset = ($page - 1) * $limit;
                $search = isset($_POST['search']) ? trim($_POST['search']) : '';
                $status_filter = isset($_POST['status_filter']) ? $_POST['status_filter'] : '';
                $kategori_filter = isset($_POST['kategori_filter']) ? $_POST['kategori_filter'] : '';
                
                // Build WHERE clause
                $where_conditions = array();
                if (!empty($search)) {
                    $search_escaped = mysqli_real_escape_string($conn, $search);
                    $where_conditions[] = "(nomor_surat LIKE '%$search_escaped%' OR dari LIKE '%$search_escaped%' OR perihal LIKE '%$search_escaped%')";
                }
                if (!empty($status_filter)) {
                    $where_conditions[] = "status = '" . mysqli_real_escape_string($conn, $status_filter) . "'";
                }
                if (!empty($kategori_filter)) {
                    $where_conditions[] = "kategori = '" . mysqli_real_escape_string($conn, $kategori_filter) . "'";
                }
                
                $where_clause = !empty($where_conditions) ? 'WHERE ' . implode(' AND ', $where_conditions) : '';
                
                // Get total count
                $count_sql = "SELECT COUNT(*) as total FROM surat_masuk $where_clause";
                $count_result = mysqli_query($conn, $count_sql);
                $total_records = $count_result ? intval(mysqli_fetch_assoc($count_result)['total']) : 0;
                
                // Get surat masuk data
                $sql = "SELECT sm.*, 
                           u.nama as user_input_nama,
                           COUNT(d.id) as disposisi_count,
                           MAX(d.tanggal_disposisi) as last_disposisi
                    FROM surat_masuk sm
                    LEFT JOIN users u ON sm.user_input = u.id
                    LEFT JOIN disposisi d ON sm.id = d.surat_masuk_id
                    $where_clause
                    GROUP BY sm.id
                    ORDER BY sm.created_at DESC, sm.tanggal_terima DESC
                    LIMIT $limit OFFSET $offset";
                
                $result = mysqli_query($conn, $sql);
                $surat_masuk = array();
                
                while($result && ($row = mysqli_fetch_assoc($result))) {
                    $surat_masuk[] = array(
                        'id' => intval($row['id']),
                        'nomor_surat' => $row['nomor_surat'],
                        'tanggal_surat' => $row['tanggal_surat'],
                        'tanggal_terima' => $row['tanggal_terima'],
                        'dari' => $row['dari'],
                        'kepada' => $row['kepada'],
                        'perihal' => $row['perihal'],
                        'kategori' => $row['kategori'],
                        'prioritas' => $row['prioritas'],
                        'status' => $row['status'],
                        'keterangan' => $row['keterangan'],
                        'file_surat' => $row['file_surat'],
                        'user_input_nama' => $row['user_input_nama'],
                        'created_at' => $row['created_at'],
                        'disposisi_count' => intval($row['disposisi_count']),
                        'last_disposisi' => $row['last_disposisi']
                    );
                }
                
                echo json_encode(array(
                    'success' => true,
                    'data' => $surat_masuk,
                    'pagination' => array(
                        'current_page' => $page,
                        'total_pages' => ceil($total_records / $limit),
                        'total_records' => $total_records,
                        'per_page' => $limit,
                        'showing_from' => $total_records > 0 ? (($page - 1) * $limit + 1) : 0,
                        'showing_to' => min($page * $limit, $total_records)
                    )
                ));
                
            } catch (Exception $e) {
                echo json_encode(array('success' => false, 'error' => $e->getMessage()));
            }
            break;
            
        case 'create_surat_masuk':
            try {
                $nomor_surat = trim($_POST['nomor_surat']);
                $tanggal_surat = $_POST['tanggal_surat'];
                $tanggal_terima = $_POST['tanggal_terima'];
                $dari = trim($_POST['dari']);
                $kepada = trim($_POST['kepada']);
                $perihal = trim($_POST['perihal']);
                $kategori = $_POST['kategori'];
                $prioritas = $_POST['prioritas'];
                $status = isset($_POST['status']) ? $_POST['status'] : 'baru';
                $keterangan = trim($_POST['keterangan']);
                
                // Validation
                if (empty($nomor_surat) || empty($tanggal_surat) || empty($tanggal_terima) || empty($dari) || empty($perihal)) {
                    throw new Exception('Nomor surat, tanggal surat, tanggal terima, dari, dan perihal harus diisi');
                }
                
                // Check if nomor_surat exists
                $check_sql = "SELECT id FROM surat_masuk WHERE nomor_surat = '" . mysqli_real_escape_string($conn, $nomor_surat) . "'";
                $check_result = mysqli_query($conn, $check_sql);
                if ($check_result && mysqli_num_rows($check_result) > 0) {
                    throw new Exception('Nomor surat sudah ada');
                }
                
                // Handle file upload if exists
                $file_name = null;
                $file_size = null;
                $file_type = null;
                
                if (isset($_FILES['file_surat']) && $_FILES['file_surat']['error'] == UPLOAD_ERR_OK) {
                    $upload_dir = 'uploads/surat_masuk/';
                    if (!is_dir($upload_dir)) {
                        mkdir($upload_dir, 0755, true);
                    }
                    
                    $file_name = time() . '_' . basename($_FILES['file_surat']['name']);
                    $file_path = $upload_dir . $file_name;
                    
                    if (move_uploaded_file($_FILES['file_surat']['tmp_name'], $file_path)) {
                        $file_size = $_FILES['file_surat']['size'];
                        $file_type = $_FILES['file_surat']['type'];
                    }
                }
                
                // Insert new surat masuk
                $insert_sql = "INSERT INTO surat_masuk (
                    nomor_surat, tanggal_surat, tanggal_terima, dari, kepada, perihal, 
                    kategori, prioritas, status, keterangan, file_surat, file_size, file_type, 
                    user_input, ip_address, user_agent, created_at
                ) VALUES (
                    '" . mysqli_real_escape_string($conn, $nomor_surat) . "',
                    '" . mysqli_real_escape_string($conn, $tanggal_surat) . "',
                    '" . mysqli_real_escape_string($conn, $tanggal_terima) . "',
                    '" . mysqli_real_escape_string($conn, $dari) . "',
                    '" . mysqli_real_escape_string($conn, $kepada) . "',
                    '" . mysqli_real_escape_string($conn, $perihal) . "',
                    '" . mysqli_real_escape_string($conn, $kategori) . "',
                    '" . mysqli_real_escape_string($conn, $prioritas) . "',
                    '" . mysqli_real_escape_string($conn, $status) . "',
                    '" . mysqli_real_escape_string($conn, $keterangan) . "',
                    " . ($file_name ? "'" . mysqli_real_escape_string($conn, $file_name) . "'" : "NULL") . ",
                    " . ($file_size ? intval($file_size) : "NULL") . ",
                    " . ($file_type ? "'" . mysqli_real_escape_string($conn, $file_type) . "'" : "NULL") . ",
                    " . intval($_SESSION['user_id']) . ",
                    '" . mysqli_real_escape_string($conn, $_SERVER['REMOTE_ADDR']) . "',
                    '" . mysqli_real_escape_string($conn, $_SERVER['HTTP_USER_AGENT']) . "',
                    NOW()
                )";
                
                if (!mysqli_query($conn, $insert_sql)) {
                    throw new Exception('Gagal menyimpan data surat masuk: ' . mysqli_error($conn));
                }
                
                $new_id = mysqli_insert_id($conn);
                
                // Log activity
                if (function_exists('logActivity')) {
                    logActivity($_SESSION['user_id'], 'CREATE_SURAT_MASUK', 'surat_masuk', $new_id, array(
                        'nomor_surat' => $nomor_surat,
                        'dari' => $dari,
                        'perihal' => $perihal,
                        'has_file' => !empty($file_name)
                    ));
                }
                
                echo json_encode(array(
                    'success' => true, 
                    'message' => 'Surat masuk berhasil disimpan',
                    'id' => $new_id
                ));
                
            } catch (Exception $e) {
                echo json_encode(array('success' => false, 'error' => $e->getMessage()));
            }
            break;
            
        case 'update_surat_masuk':
            try {
                $id = intval($_POST['id']);
                $nomor_surat = trim($_POST['nomor_surat']);
                $tanggal_surat = $_POST['tanggal_surat'];
                $tanggal_terima = $_POST['tanggal_terima'];
                $dari = trim($_POST['dari']);
                $kepada = trim($_POST['kepada']);
                $perihal = trim($_POST['perihal']);
                $kategori = $_POST['kategori'];
                $prioritas = $_POST['prioritas'];
                $status = $_POST['status'];
                $keterangan = trim($_POST['keterangan']);
                
                // Validation
                if (empty($nomor_surat) || empty($tanggal_surat) || empty($tanggal_terima) || empty($dari) || empty($perihal)) {
                    throw new Exception('Nomor surat, tanggal surat, tanggal terima, dari, dan perihal harus diisi');
                }
                
                // Get current data
                $current_sql = "SELECT * FROM surat_masuk WHERE id = $id";
                $current_result = mysqli_query($conn, $current_sql);
                if (!$current_result || mysqli_num_rows($current_result) == 0) {
                    throw new Exception('Surat masuk tidak ditemukan');
                }
                $current_data = mysqli_fetch_assoc($current_result);
                
                // Check if nomor_surat exists (excluding current record)
                $check_sql = "SELECT id FROM surat_masuk WHERE nomor_surat = '" . mysqli_real_escape_string($conn, $nomor_surat) . "' AND id != $id";
                $check_result = mysqli_query($conn, $check_sql);
                if ($check_result && mysqli_num_rows($check_result) > 0) {
                    throw new Exception('Nomor surat sudah ada');
                }
                
                // Handle file upload if exists
                $file_name = $current_data['file_surat'];
                $file_size = $current_data['file_size'];
                $file_type = $current_data['file_type'];
                
                if (isset($_FILES['file_surat']) && $_FILES['file_surat']['error'] == UPLOAD_ERR_OK) {
                    $upload_dir = 'uploads/surat_masuk/';
                    if (!is_dir($upload_dir)) {
                        mkdir($upload_dir, 0755, true);
                    }
                    
                    // Delete old file if exists
                    if ($file_name && file_exists($upload_dir . $file_name)) {
                        unlink($upload_dir . $file_name);
                    }
                    
                    $file_name = time() . '_' . basename($_FILES['file_surat']['name']);
                    $file_path = $upload_dir . $file_name;
                    
                    if (move_uploaded_file($_FILES['file_surat']['tmp_name'], $file_path)) {
                        $file_size = $_FILES['file_surat']['size'];
                        $file_type = $_FILES['file_surat']['type'];
                    }
                }
                
                // Update surat masuk
                $update_sql = "UPDATE surat_masuk SET 
                    nomor_surat = '" . mysqli_real_escape_string($conn, $nomor_surat) . "',
                    tanggal_surat = '" . mysqli_real_escape_string($conn, $tanggal_surat) . "',
                    tanggal_terima = '" . mysqli_real_escape_string($conn, $tanggal_terima) . "',
                    dari = '" . mysqli_real_escape_string($conn, $dari) . "',
                    kepada = '" . mysqli_real_escape_string($conn, $kepada) . "',
                    perihal = '" . mysqli_real_escape_string($conn, $perihal) . "',
                    kategori = '" . mysqli_real_escape_string($conn, $kategori) . "',
                    prioritas = '" . mysqli_real_escape_string($conn, $prioritas) . "',
                    status = '" . mysqli_real_escape_string($conn, $status) . "',
                    keterangan = '" . mysqli_real_escape_string($conn, $keterangan) . "',
                    file_surat = " . ($file_name ? "'" . mysqli_real_escape_string($conn, $file_name) . "'" : "NULL") . ",
                    file_size = " . ($file_size ? intval($file_size) : "NULL") . ",
                    file_type = " . ($file_type ? "'" . mysqli_real_escape_string($conn, $file_type) . "'" : "NULL") . ",
                    updated_at = NOW()
                WHERE id = $id";
                
                if (!mysqli_query($conn, $update_sql)) {
                    throw new Exception('Gagal mengupdate data surat masuk: ' . mysqli_error($conn));
                }
                
                // Log activity
                if (function_exists('logActivity')) {
                    logActivity($_SESSION['user_id'], 'UPDATE_SURAT_MASUK', 'surat_masuk', $id, array(
                        'nomor_surat' => $nomor_surat,
                        'changes' => array(
                            'old_status' => $current_data['status'],
                            'new_status' => $status
                        )
                    ));
                }
                
                echo json_encode(array('success' => true, 'message' => 'Surat masuk berhasil diperbarui'));
                
            } catch (Exception $e) {
                echo json_encode(array('success' => false, 'error' => $e->getMessage()));
            }
            break;
            
        case 'delete_surat_masuk':
            try {
                $id = intval($_POST['id']);
                
                // Get current data
                $current_sql = "SELECT * FROM surat_masuk WHERE id = $id";
                $current_result = mysqli_query($conn, $current_sql);
                if (!$current_result || mysqli_num_rows($current_result) == 0) {
                    throw new Exception('Surat masuk tidak ditemukan');
                }
                $current_data = mysqli_fetch_assoc($current_result);
                
                // Check if has related disposisi
                $disposisi_check = mysqli_query($conn, "SELECT COUNT(*) as count FROM disposisi WHERE surat_masuk_id = $id");
                if ($disposisi_check) {
                    $disposisi_count = intval(mysqli_fetch_assoc($disposisi_check)['count']);
                    if ($disposisi_count > 0) {
                        throw new Exception('Surat masuk tidak dapat dihapus karena sudah memiliki disposisi');
                    }
                }
                
                // Delete file if exists
                if ($current_data['file_surat']) {
                    $file_path = 'uploads/surat_masuk/' . $current_data['file_surat'];
                    if (file_exists($file_path)) {
                        unlink($file_path);
                    }
                }
                
                // Delete surat masuk
                $delete_sql = "DELETE FROM surat_masuk WHERE id = $id";
                if (!mysqli_query($conn, $delete_sql)) {
                    throw new Exception('Gagal menghapus surat masuk: ' . mysqli_error($conn));
                }
                
                // Log activity
                if (function_exists('logActivity')) {
                    logActivity($_SESSION['user_id'], 'DELETE_SURAT_MASUK', 'surat_masuk', $id, array(
                        'nomor_surat' => $current_data['nomor_surat'],
                        'dari' => $current_data['dari']
                    ));
                }
                
                echo json_encode(array('success' => true, 'message' => 'Surat masuk berhasil dihapus'));
                
            } catch (Exception $e) {
                echo json_encode(array('success' => false, 'error' => $e->getMessage()));
            }
            break;
            
        case 'get_surat_detail':
            try {
                $id = intval($_POST['id']);
                
                $sql = "SELECT sm.*, u.nama as user_input_nama
                        FROM surat_masuk sm
                        LEFT JOIN users u ON sm.user_input = u.id
                        WHERE sm.id = $id";
                
                $result = mysqli_query($conn, $sql);
                if (!$result || mysqli_num_rows($result) == 0) {
                    throw new Exception('Surat masuk tidak ditemukan');
                }
                
                $data = mysqli_fetch_assoc($result);
                
                echo json_encode(array('success' => true, 'data' => $data));
                
            } catch (Exception $e) {
                echo json_encode(array('success' => false, 'error' => $e->getMessage()));
            }
            break;
    }
    exit;
}

// Get dashboard statistics
$stats_sql = "SELECT 
    COUNT(*) as total_surat_masuk,
    SUM(CASE WHEN status = 'baru' THEN 1 ELSE 0 END) as surat_baru,
    SUM(CASE WHEN status = 'disposisi' THEN 1 ELSE 0 END) as surat_disposisi,
    SUM(CASE WHEN status = 'selesai' THEN 1 ELSE 0 END) as surat_selesai,
    SUM(CASE WHEN DATE(created_at) = CURDATE() THEN 1 ELSE 0 END) as today_count,
    SUM(CASE WHEN WEEK(created_at) = WEEK(CURDATE()) THEN 1 ELSE 0 END) as week_count
    FROM surat_masuk";

$stats_result = mysqli_query($conn, $stats_sql);
$stats = $stats_result ? mysqli_fetch_assoc($stats_result) : array();
?>
<!DOCTYPE html>
<html>
<head>
    <title> Surat Masuk</title>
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
            
            /* Surat Masuk Colors */
            --masuk-primary: #059669;
            --masuk-secondary: #047857;
            --masuk-accent: #10b981;
            --masuk-success: #34d399;
            --masuk-warning: #fbbf24;
            --masuk-danger: #f87171;
            --masuk-info: #60a5fa;
            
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
            background: linear-gradient(135deg, var(--masuk-primary), var(--masuk-secondary));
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
            background: linear-gradient(135deg, var(--masuk-primary), var(--masuk-secondary));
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
        
        /* Statistics Cards */
        .stat-card {
            background: var(--glass-bg);
            backdrop-filter: blur(25px);
            border: 1px solid var(--glass-border);
            border-radius: 20px;
            transition: all 0.4s ease;
            border-left: 4px solid transparent;
            position: relative;
            overflow: hidden;
            min-height: 140px;
        }
        
        .stat-card:hover {
            transform: translateY(-8px) scale(1.05);
            box-shadow: var(--glass-shadow-strong);
        }
        
        .stat-card.primary { 
            border-left-color: var(--masuk-primary);
            background: linear-gradient(135deg, rgba(5, 150, 105, 0.08), rgba(5, 150, 105, 0.02));
        }
        .stat-card.success { 
            border-left-color: var(--masuk-success);
            background: linear-gradient(135deg, rgba(52, 211, 153, 0.08), rgba(52, 211, 153, 0.02));
        }
        .stat-card.warning { 
            border-left-color: var(--masuk-warning);
            background: linear-gradient(135deg, rgba(251, 191, 36, 0.08), rgba(251, 191, 36, 0.02));
        }
        .stat-card.info { 
            border-left-color: var(--masuk-info);
            background: linear-gradient(135deg, rgba(96, 165, 250, 0.08), rgba(96, 165, 250, 0.02));
        }
        
        .stat-icon {
            width: 70px;
            height: 70px;
            border-radius: 20px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.8rem;
            margin-bottom: 18px;
            border: 1px solid rgba(229, 231, 235, 0.12);
            position: relative;
            z-index: 2;
        }
        
        .stat-icon.primary {
            background: linear-gradient(135deg, rgba(5, 150, 105, 0.25), rgba(5, 150, 105, 0.1));
            color: #6ee7b7;
            box-shadow: 0 8px 25px rgba(5, 150, 105, 0.2);
        }
        .stat-icon.success {
            background: linear-gradient(135deg, rgba(52, 211, 153, 0.25), rgba(52, 211, 153, 0.1));
            color: #a7f3d0;
            box-shadow: 0 8px 25px rgba(52, 211, 153, 0.2);
        }
        .stat-icon.warning {
            background: linear-gradient(135deg, rgba(251, 191, 36, 0.25), rgba(251, 191, 36, 0.1));
            color: #fde047;
            box-shadow: 0 8px 25px rgba(251, 191, 36, 0.2);
        }
        .stat-icon.info {
            background: linear-gradient(135deg, rgba(96, 165, 250, 0.25), rgba(96, 165, 250, 0.1));
            color: #bfdbfe;
            box-shadow: 0 8px 25px rgba(96, 165, 250, 0.2);
        }
        
        .stat-number {
            font-size: 2.5rem;
            font-weight: 900;
            color: var(--text-primary);
            margin-bottom: 10px;
            line-height: 1;
            text-shadow: 0 2px 4px rgba(12, 10, 15, 0.3);
        }
        
        .stat-label {
            font-size: 0.9rem;
            color: var(--text-secondary);
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.8px;
        }
        
        /* Enhanced Table */
        .surat-table {
            background: var(--glass-bg);
            backdrop-filter: blur(25px);
            border-radius: 20px;
            overflow: hidden;
            border: 1px solid var(--glass-border);
        }
        
        .surat-table .table {
            margin-bottom: 0;
            color: var(--text-primary);
        }
        
        .surat-table .table thead th {
            background: linear-gradient(135deg, rgba(229, 231, 235, 0.15), rgba(229, 231, 235, 0.1));
            border-bottom: 1px solid var(--glass-border);
            color: var(--text-primary);
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.8px;
            font-size: 0.85rem;
            padding: 20px;
        }
        
        .surat-table tbody tr {
            background: rgba(229, 231, 235, 0.02);
            border-bottom: 1px solid rgba(229, 231, 235, 0.06);
            transition: all 0.3s ease;
        }
        
        .surat-table tbody tr:hover {
            background: rgba(229, 231, 235, 0.08);
            transform: translateX(4px);
        }
        
        .surat-table tbody td {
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
        }
        
        .status-badge.baru {
            background: rgba(96, 165, 250, 0.2);
            color: #bfdbfe;
            border: 1px solid rgba(96, 165, 250, 0.3);
        }
        
        .status-badge.disposisi {
            background: rgba(251, 191, 36, 0.2);
            color: #fde047;
            border: 1px solid rgba(251, 191, 36, 0.3);
        }
        
        .status-badge.selesai {
            background: rgba(52, 211, 153, 0.2);
            color: #a7f3d0;
            border: 1px solid rgba(52, 211, 153, 0.3);
        }
        
        .status-badge.arsip {
            background: rgba(107, 114, 128, 0.2);
            color: #d1d5db;
            border: 1px solid rgba(107, 114, 128, 0.3);
        }
        
        /* Priority Badges */
        .priority-badge {
            padding: 4px 8px;
            border-radius: 12px;
            font-size: 0.7rem;
            font-weight: 600;
            text-transform: uppercase;
        }
        
        .priority-badge.normal {
            background: rgba(107, 114, 128, 0.2);
            color: #d1d5db;
        }
        
        .priority-badge.medium {
            background: rgba(251, 191, 36, 0.2);
            color: #fde047;
        }
        
        .priority-badge.high {
            background: rgba(251, 113, 133, 0.2);
            color: #fda4af;
        }
        
        .priority-badge.urgent {
            background: rgba(248, 113, 113, 0.2);
            color: #fca5a5;
        }
        
        /* Enhanced Buttons */
        .btn-masuk-primary {
            background: linear-gradient(135deg, var(--masuk-primary), var(--masuk-secondary));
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

        .btn-masuk-primary::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.2), transparent);
            transition: left 0.5s ease;
        }
        
        .btn-masuk-primary:hover::before {
            left: 100%;
        }
        
        .btn-masuk-primary:hover {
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
            border-color: var(--masuk-primary);
            box-shadow: 0 0 25px rgba(5, 150, 105, 0.25);
            color: #6c757d;
        }
        
        .form-control-enhanced::placeholder {
            color: #6c757d;
        }
        
        /* Modal Enhancements */
        .modal-content {
            background: var(--glass-bg-strong);
            backdrop-filter: blur(30px);
            border: 1px solid var(--glass-border);
            border-radius: 24px;
            color: var(--text-primary);
        }
        
        .modal-header {
            border-bottom: 1px solid var(--glass-border);
            background: linear-gradient(135deg, rgba(5, 150, 105, 0.1), rgba(5, 150, 105, 0.05));
        }
        
        .modal-footer {
            border-top: 1px solid var(--glass-border);
        }
        
        /* Enhanced Pagination */
        .pagination-container {
            background: var(--glass-bg);
            backdrop-filter: blur(20px);
            border: 1px solid var(--glass-border);
            border-radius: 16px;
            padding: 20px;
            margin-top: 20px;
        }
        
        .pagination-info {
            color: var(--text-secondary);
            font-weight: 600;
            font-size: 0.9rem;
        }
        
        .pagination-controls .btn {
            margin: 0 2px;
            min-width: 40px;
            border-radius: 8px;
        }
        
        .pagination-controls .btn.active {
            background: linear-gradient(135deg, var(--masuk-primary), var(--masuk-secondary));
            color: var(--text-primary);
            border: none;
            box-shadow: 0 4px 15px rgba(5, 150, 105, 0.3);
        }
        
        /* Loading and animations */
        .loading-spinner {
            width: 24px;
            height: 24px;
            border: 3px solid rgba(229, 231, 235, 0.3);
            border-radius: 50%;
            border-top-color: var(--masuk-primary);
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
            .stat-card { margin-bottom: 20px; }
            
            .pagination-container {
                flex-direction: column;
                text-align: center;
            }
            
            .pagination-info {
                margin-bottom: 15px;
            }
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
            background: linear-gradient(135deg, var(--masuk-primary), var(--masuk-secondary));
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
                        <i class="fas fa-inbox me-2"></i>Surat Masuk
                    </h4>
                    <small class="text-muted"></small>
                </div>
                <nav class="nav flex-column">
                    <a class="nav-link" href="dashboard.php">
                        <i class="fas fa-tachometer-alt"></i>Dashboard
                    </a>
                    <a class="nav-link active" href="surat_masuk.php">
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
                    <?php if(function_exists('hasPermission') && hasPermission('admin')): ?>
                    <a class="nav-link" href="users.php">
                        <i class="fas fa-users"></i>Pengguna
                    </a>
                    <?php endif; ?>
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
                                <i class="fas fa-inbox me-3" style="color: var(--masuk-primary);"></i> Surat Masuk
                            </h1>
                            <p class="text-secondary mb-0">
                                <i class="fas fa-shield-alt me-2" style="color: var(--masuk-success);"></i>
                                Sistem manajemen surat masuk
                            </p>
                        </div>
                        <div class="col-md-4 text-end">
                            <button class="btn btn-masuk-primary" onclick="showCreateModal()">
                                <i class="fas fa-plus me-2"></i>Tambah Surat Masuk
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Statistics -->
                <div class="row mb-4">
                    <div class="col-lg-3 col-md-6 mb-3">
                        <div class="stat-card primary p-3 fade-in-up scale-in" style="animation-delay: 0.1s;">
                            <div class="stat-icon primary">
                                <i class="fas fa-inbox"></i>
                            </div>
                            <div class="stat-number"><?php echo intval($stats['total_surat_masuk']); ?></div>
                            <div class="stat-label">Total Surat</div>
                        </div>
                    </div>
                    <div class="col-lg-3 col-md-6 mb-3">
                        <div class="stat-card info p-3 fade-in-up scale-in" style="animation-delay: 0.2s;">
                            <div class="stat-icon info">
                                <i class="fas fa-mail-bulk"></i>
                            </div>
                            <div class="stat-number"><?php echo intval($stats['surat_baru']); ?></div>
                            <div class="stat-label">Surat Baru</div>
                        </div>
                    </div>
                    <div class="col-lg-3 col-md-6 mb-3">
                        <div class="stat-card warning p-3 fade-in-up scale-in" style="animation-delay: 0.3s;">
                            <div class="stat-icon warning">
                                <i class="fas fa-share-alt"></i>
                            </div>
                            <div class="stat-number"><?php echo intval($stats['surat_disposisi']); ?></div>
                            <div class="stat-label">Disposisi</div>
                        </div>
                    </div>
                    <div class="col-lg-3 col-md-6 mb-3">
                        <div class="stat-card success p-3 fade-in-up scale-in" style="animation-delay: 0.4s;">
                            <div class="stat-icon success">
                                <i class="fas fa-check-circle"></i>
                            </div>
                            <div class="stat-number"><?php echo intval($stats['surat_selesai']); ?></div>
                            <div class="stat-label">Selesai</div>
                        </div>
                    </div>
                </div>

                <!-- Filters -->
                <div class="premium-card p-4 mb-4">
                    <div class="row">
                        <div class="col-md-4 mb-3">
                            <label class="form-label text-white fw-semibold">Cari Surat</label>
                            <input type="text" class="form-control form-control-enhanced" id="searchInput" 
                                   placeholder="Cari berdasarkan nomor, dari, atau perihal...">
                        </div>
                        <div class="col-md-3 mb-3">
                            <label class="form-label text-white fw-semibold">Filter Status</label>
                            <select class="form-select form-control-enhanced" id="statusFilter">
                                <option value="">Semua Status</option>
                                <option value="baru">Baru</option>
                                <option value="disposisi">Disposisi</option>
                                <option value="selesai">Selesai</option>
                                <option value="arsip">Arsip</option>
                            </select>
                        </div>
                        <div class="col-md-3 mb-3">
                            <label class="form-label text-white fw-semibold">Filter Kategori</label>
                            <select class="form-select form-control-enhanced" id="kategoriFilter">
                                <option value="">Semua Kategori</option>
                                <option value="resmi">Resmi</option>
                                <option value="undangan">Undangan</option>
                                <option value="pengaduan">Pengaduan</option>
                                <option value="permohonan">Permohonan</option>
                                <option value="pemberitahuan">Pemberitahuan</option>
                                <option value="edaran">Edaran</option>
                                <option value="lainnya">Lainnya</option>
                            </select>
                        </div>
                        <div class="col-md-2 mb-3">
                            <label class="form-label text-white fw-semibold">Aksi</label>
                            <div>
                                <button class="btn btn-glass w-100" onclick="refreshSurat()">
                                    <i class="fas fa-sync-alt me-1"></i>Segarkan
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Surat Masuk Table -->
                <div class="surat-table">
                    <div class="table-responsive">
                        <table class="table table-hover">
                            <thead>
                                <tr>
                                    <th>Info Surat</th>
                                    <th>Pengirim</th>
                                    <th>Status & Prioritas</th>
                                    <th>Disposisi</th>
                                    <th>Aksi</th>
                                </tr>
                            </thead>
                            <tbody id="suratTableBody">
                                <!-- Surat data will be loaded here -->
                                <tr>
                                    <td colspan="5" class="text-center py-5">
                                        <div class="loading-spinner mb-3"></div>
                                        <p class="text-muted">Memuat data surat masuk...</p>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Enhanced Pagination -->
                <div class="pagination-container d-flex justify-content-between align-items-center">
                    <div class="pagination-info">
                        <span id="paginationInfo">Memuat...</span>
                    </div>
                    <div class="pagination-controls" id="paginationControls">
                        <!-- Pagination buttons will be loaded here -->
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Create/Edit Surat Masuk Modal -->
    <div class="modal fade" id="suratModal" tabindex="-1">
        <div class="modal-dialog modal-xl">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="modalTitle">Tambah Surat Masuk</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <form id="suratForm" enctype="multipart/form-data">
                        <input type="hidden" id="suratId" name="id">
                        
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label text-white fw-semibold">Nomor Surat *</label>
                                <input type="text" class="form-control form-control-enhanced" id="nomorSurat" name="nomor_surat" required>
                            </div>
                            <div class="col-md-3 mb-3">
                                <label class="form-label text-white fw-semibold">Tanggal Surat *</label>
                                <input type="date" class="form-control form-control-enhanced" id="tanggalSurat" name="tanggal_surat" required>
                            </div>
                            <div class="col-md-3 mb-3">
                                <label class="form-label text-white fw-semibold">Tanggal Terima *</label>
                                <input type="date" class="form-control form-control-enhanced" id="tanggalTerima" name="tanggal_terima" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label text-white fw-semibold">Dari *</label>
                                <input type="text" class="form-control form-control-enhanced" id="dari" name="dari" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label text-white fw-semibold">Kepada</label>
                                <input type="text" class="form-control form-control-enhanced" id="kepada" name="kepada">
                            </div>
                            <div class="col-12 mb-3">
                                <label class="form-label text-white fw-semibold">Perihal *</label>
                                <textarea class="form-control form-control-enhanced" id="perihal" name="perihal" rows="3" required></textarea>
                            </div>
                            <div class="col-md-4 mb-3">
                                <label class="form-label text-white fw-semibold">Kategori</label>
                                <select class="form-select form-control-enhanced" id="kategori" name="kategori">
                                    <option value="resmi">Resmi</option>
                                    <option value="undangan">Undangan</option>
                                    <option value="pengaduan">Pengaduan</option>
                                    <option value="permohonan">Permohonan</option>
                                    <option value="pemberitahuan">Pemberitahuan</option>
                                    <option value="edaran">Edaran</option>
                                    <option value="lainnya">Lainnya</option>
                                </select>
                            </div>
                            <div class="col-md-4 mb-3">
                                <label class="form-label text-white fw-semibold">Prioritas</label>
                                <select class="form-select form-control-enhanced" id="prioritas" name="prioritas">
                                    <option value="normal">Normal</option>
                                    <option value="medium">Sedang</option>
                                    <option value="high">Tinggi</option>
                                    <option value="urgent">Mendesak</option>
                                </select>
                            </div>
                            <div class="col-md-4 mb-3">
                                <label class="form-label text-white fw-semibold">Status</label>
                                <select class="form-select form-control-enhanced" id="status" name="status">
                                    <option value="baru">Baru</option>
                                    <option value="disposisi">Disposisi</option>
                                    <option value="selesai">Selesai</option>
                                    <option value="arsip">Arsip</option>
                                </select>
                            </div>
                            <div class="col-md-8 mb-3">
                                <label class="form-label text-white fw-semibold">File Surat</label>
                                <input type="file" class="form-control form-control-enhanced" id="fileSurat" name="file_surat" accept=".pdf,.doc,.docx,.jpg,.jpeg,.png">
                                <small class="text-muted">Format: PDF, DOC, DOCX, JPG, PNG (Maksimal: 10MB)</small>
                            </div>
                            <div class="col-12 mb-3">
                                <label class="form-label text-white fw-semibold">Keterangan</label>
                                <textarea class="form-control form-control-enhanced" id="keterangan" name="keterangan" rows="3"></textarea>
                            </div>
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-glass" data-bs-dismiss="modal">Batal</button>
                    <button type="button" class="btn btn-masuk-primary" onclick="saveSurat()">Simpan Surat</button>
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
        var currentStatusFilter = '';
        var currentKategoriFilter = '';
        var isEditMode = false;
        var recordsPerPage = 10; // Fixed to 10 records per page

        // Initialize on page load
        document.addEventListener('DOMContentLoaded', function() {
            loadSurat();
            setupEventListeners();
            
            // Set today's date as default for tanggal terima
            document.getElementById('tanggalTerima').value = new Date().toISOString().split('T')[0];
        });

        function setupEventListeners() {
            // Search functionality
            document.getElementById('searchInput').addEventListener('input', debounce(function() {
                currentSearch = this.value;
                currentPage = 1; // Reset to first page on search
                loadSurat();
            }, 300));

            // Filter functionality
            document.getElementById('statusFilter').addEventListener('change', function() {
                currentStatusFilter = this.value;
                currentPage = 1; // Reset to first page on filter
                loadSurat();
            });

            document.getElementById('kategoriFilter').addEventListener('change', function() {
                currentKategoriFilter = this.value;
                currentPage = 1; // Reset to first page on filter
                loadSurat();
            });
        }

        function loadSurat(page) {
            if (page) currentPage = page;
            
            var xhr = new XMLHttpRequest();
            xhr.open('POST', '', true);
            xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
            
            xhr.onreadystatechange = function() {
                if (xhr.readyState === 4 && xhr.status === 200) {
                    try {
                        var result = JSON.parse(xhr.responseText);
                        if (result.success) {
                            displaySurat(result.data);
                            updatePagination(result.pagination);
                        } else {
                            showToast('Error memuat surat: ' + result.error, 'error');
                            console.error('Server Error:', result.error);
                        }
                    } catch (error) {
                        showToast('Error memproses data surat', 'error');
                        console.error('JSON Parse Error:', error);
                        console.error('Response Text:', xhr.responseText);
                    }
                }
            };
            
            var params = 'action=get_surat_masuk' +
                        '&page=' + currentPage +
                        '&search=' + encodeURIComponent(currentSearch) +
                        '&status_filter=' + encodeURIComponent(currentStatusFilter) +
                        '&kategori_filter=' + encodeURIComponent(currentKategoriFilter);
            
            xhr.send(params);
        }

        function displaySurat(suratList) {
            var tbody = document.getElementById('suratTableBody');
            var html = '';
            
            if (suratList.length === 0) {
                html = '<tr><td colspan="5" class="text-center py-5">' +
                    '<i class="fas fa-inbox fa-4x mb-3" style="opacity: 0.3;"></i>' +
                    '<p class="text-muted">Tidak ada surat masuk ditemukan</p></td></tr>';
            } else {
                for (var i = 0; i < suratList.length; i++) {
                    var surat = suratList[i];
                    
                    // Translate status to Indonesian
                    var statusIndo = '';
                    switch(surat.status) {
                        case 'baru': statusIndo = 'Baru'; break;
                        case 'disposisi': statusIndo = 'Disposisi'; break;
                        case 'selesai': statusIndo = 'Selesai'; break;
                        case 'arsip': statusIndo = 'Arsip'; break;
                        default: statusIndo = surat.status;
                    }
                    
                    // Translate priority to Indonesian
                    var prioritasIndo = '';
                    switch(surat.prioritas) {
                        case 'normal': prioritasIndo = 'Normal'; break;
                        case 'medium': prioritasIndo = 'Sedang'; break;
                        case 'high': prioritasIndo = 'Tinggi'; break;
                        case 'urgent': prioritasIndo = 'Mendesak'; break;
                        default: prioritasIndo = surat.prioritas;
                    }
                    
                    html += '<tr>' +
                        '<td>' +
                            '<div>' +
                                '<div class="fw-bold text-white">' + surat.nomor_surat + '</div>' +
                                '<div class="text-muted small">' + formatDate(surat.tanggal_surat) + '</div>' +
                                '<div class="text-truncate" style="max-width: 200px;" title="' + surat.perihal + '">' + surat.perihal + '</div>' +
                                (surat.file_surat ? '<small class="text-info"><i class="fas fa-paperclip"></i> Berkas</small>' : '') +
                            '</div>' +
                        '</td>' +
                        '<td>' +
                            '<div>' +
                                '<div class="fw-semibold text-white">' + surat.dari + '</div>' +
                                (surat.kepada ? '<div class="text-muted small">Kepada: ' + surat.kepada + '</div>' : '') +
                                '<div class="text-muted small">Diterima: ' + formatDate(surat.tanggal_terima) + '</div>' +
                            '</div>' +
                        '</td>' +
                        '<td>' +
                            '<span class="status-badge ' + surat.status + '">' + statusIndo + '</span><br>' +
                            '<span class="priority-badge ' + surat.prioritas + ' mt-1 d-inline-block">' + prioritasIndo + '</span><br>' +
                            '<small class="text-muted">' + surat.kategori + '</small>' +
                        '</td>' +
                        '<td>' +
                            '<div class="small">' +
                                '<div class="text-white">Total: <strong>' + surat.disposisi_count + '</strong></div>' +
                                (surat.last_disposisi ? '<div class="text-muted">Terakhir: ' + formatDate(surat.last_disposisi) + '</div>' : '') +
                                (surat.disposisi_count > 0 ? 
                                    '<button class="btn btn-glass btn-sm mt-1" onclick="viewDisposisi(' + surat.id + ')">' +
                                        '<i class="fas fa-eye"></i> Lihat' +
                                    '</button>' : 
                                    '<button class="btn btn-glass btn-sm mt-1" onclick="createDisposisi(' + surat.id + ')">' +
                                        '<i class="fas fa-plus"></i> Buat' +
                                    '</button>'
                                ) +
                            '</div>' +
                        '</td>' +
                        '<td>' +
                            '<div class="btn-group" role="group">' +
                                '<button class="btn btn-glass btn-sm" onclick="viewSurat(' + surat.id + ')" title="Lihat">' +
                                    '<i class="fas fa-eye"></i>' +
                                '</button>' +
                                '<button class="btn btn-glass btn-sm" onclick="editSurat(' + surat.id + ')" title="Edit">' +
                                    '<i class="fas fa-edit"></i>' +
                                '</button>' +
                                '<button class="btn btn-glass btn-sm text-danger" onclick="deleteSurat(' + surat.id + ')" title="Hapus">' +
                                    '<i class="fas fa-trash"></i>' +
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
            
            // Update pagination info in Indonesian
            if (pagination.total_records === 0) {
                info.textContent = 'Tidak ada data untuk ditampilkan';
            } else {
                info.innerHTML = 'Menampilkan <strong>' + pagination.showing_from + '</strong> sampai <strong>' + 
                               pagination.showing_to + '</strong> dari <strong>' + pagination.total_records + '</strong> surat masuk';
            }
            
            var html = '';
            
            if (pagination.total_pages > 1) {
                // Previous button
                if (pagination.current_page > 1) {
                    html += '<button class="btn btn-glass btn-sm" onclick="loadSurat(' + (pagination.current_page - 1) + ')" title="Halaman Sebelumnya">' +
                              '<i class="fas fa-chevron-left"></i> Sebelumnya' +
                            '</button>';
                } else {
                    html += '<button class="btn btn-glass btn-sm" disabled>' +
                              '<i class="fas fa-chevron-left"></i> Sebelumnya' +
                            '</button>';
                }
                
                // Page numbers
                var startPage = Math.max(1, pagination.current_page - 2);
                var endPage = Math.min(pagination.total_pages, pagination.current_page + 2);
                
                // First page
                if (startPage > 1) {
                    html += '<button class="btn btn-glass btn-sm" onclick="loadSurat(1)">1</button>';
                    if (startPage > 2) {
                        html += '<span class="btn btn-glass btn-sm disabled">...</span>';
                    }
                }
                
                // Page range
                for (var i = startPage; i <= endPage; i++) {
                    var activeClass = i === pagination.current_page ? 'active' : '';
                    html += '<button class="btn btn-glass btn-sm ' + activeClass + '" onclick="loadSurat(' + i + ')">' + i + '</button>';
                }
                
                // Last page
                if (endPage < pagination.total_pages) {
                    if (endPage < pagination.total_pages - 1) {
                        html += '<span class="btn btn-glass btn-sm disabled">...</span>';
                    }
                    html += '<button class="btn btn-glass btn-sm" onclick="loadSurat(' + pagination.total_pages + ')">' + pagination.total_pages + '</button>';
                }
                
                // Next button
                if (pagination.current_page < pagination.total_pages) {
                    html += '<button class="btn btn-glass btn-sm" onclick="loadSurat(' + (pagination.current_page + 1) + ')" title="Halaman Berikutnya">' +
                              'Berikutnya <i class="fas fa-chevron-right"></i>' +
                            '</button>';
                } else {
                    html += '<button class="btn btn-glass btn-sm" disabled>' +
                              'Berikutnya <i class="fas fa-chevron-right"></i>' +
                            '</button>';
                }
            }
            
            controls.innerHTML = html;
        }

        function showCreateModal() {
            isEditMode = false;
            document.getElementById('modalTitle').textContent = 'Tambah Surat Masuk';
            document.getElementById('suratForm').reset();
            document.getElementById('suratId').value = '';
            
            // Set default date
            document.getElementById('tanggalTerima').value = new Date().toISOString().split('T')[0];
            
            new bootstrap.Modal(document.getElementById('suratModal')).show();
        }

        function editSurat(id) {
            isEditMode = true;
            document.getElementById('modalTitle').textContent = 'Edit Surat Masuk';
            document.getElementById('suratId').value = id;
            
            // Load surat data
            var xhr = new XMLHttpRequest();
            xhr.open('POST', '', true);
            xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
            
            xhr.onreadystatechange = function() {
                if (xhr.readyState === 4 && xhr.status === 200) {
                    try {
                        var result = JSON.parse(xhr.responseText);
                        if (result.success) {
                            var data = result.data;
                            document.getElementById('nomorSurat').value = data.nomor_surat;
                            document.getElementById('tanggalSurat').value = data.tanggal_surat;
                            document.getElementById('tanggalTerima').value = data.tanggal_terima;
                            document.getElementById('dari').value = data.dari;
                            document.getElementById('kepada').value = data.kepada || '';
                            document.getElementById('perihal').value = data.perihal;
                            document.getElementById('kategori').value = data.kategori;
                            document.getElementById('prioritas').value = data.prioritas;
                            document.getElementById('status').value = data.status;
                            document.getElementById('keterangan').value = data.keterangan || '';
                            
                            new bootstrap.Modal(document.getElementById('suratModal')).show();
                        } else {
                            showToast('Error memuat data surat: ' + result.error, 'error');
                        }
                    } catch (error) {
                        showToast('Error memproses data surat', 'error');
                        console.error('Error:', error);
                    }
                }
            };
            
            xhr.send('action=get_surat_detail&id=' + id);
        }

        function saveSurat() {
            var form = document.getElementById('suratForm');
            var formData = new FormData(form);
            
            var action = isEditMode ? 'update_surat_masuk' : 'create_surat_masuk';
            formData.append('action', action);
            
            var xhr = new XMLHttpRequest();
            xhr.open('POST', '', true);
            
            xhr.onreadystatechange = function() {
                if (xhr.readyState === 4 && xhr.status === 200) {
                    try {
                        var result = JSON.parse(xhr.responseText);
                        if (result.success) {
                            showToast(result.message, 'success');
                            bootstrap.Modal.getInstance(document.getElementById('suratModal')).hide();
                            loadSurat(); // Reload current page
                        } else {
                            showToast(result.error, 'error');
                        }
                    } catch (error) {
                        showToast('Error menyimpan surat', 'error');
                        console.error('Error:', error);
                    }
                }
            };
            
            xhr.send(formData);
        }

        function deleteSurat(id) {
            if (confirm('Apakah Anda yakin ingin menghapus surat ini? Tindakan ini tidak dapat dibatalkan.')) {
                var xhr = new XMLHttpRequest();
                xhr.open('POST', '', true);
                xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
                
                xhr.onreadystatechange = function() {
                    if (xhr.readyState === 4 && xhr.status === 200) {
                        try {
                            var result = JSON.parse(xhr.responseText);
                            if (result.success) {
                                showToast(result.message, 'success');
                                loadSurat(); // Reload current page
                            } else {
                                showToast(result.error, 'error');
                            }
                        } catch (error) {
                            showToast('Error menghapus surat', 'error');
                            console.error('Error:', error);
                        }
                    }
                };
                
                xhr.send('action=delete_surat_masuk&id=' + id);
            }
        }

        function viewSurat(id) {
            // For now, use edit modal as view
            editSurat(id);
        }

        function createDisposisi(suratId) {
            // Redirect to disposisi page with surat_id parameter
            window.location.href = 'disposisi.php?create=1&surat_id=' + suratId;
        }

        function viewDisposisi(suratId) {
            // Redirect to disposisi page with filter for this surat
            window.location.href = 'disposisi.php?surat_id=' + suratId;
        }

        function refreshSurat() {
            currentPage = 1;
            currentSearch = '';
            currentStatusFilter = '';
            currentKategoriFilter = '';
            
            document.getElementById('searchInput').value = '';
            document.getElementById('statusFilter').value = '';
            document.getElementById('kategoriFilter').value = '';
            
            loadSurat();
            showToast('Data surat masuk telah disegarkan', 'info');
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
            if (isNaN(date.getTime())) return '-';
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
                'success': 'var(--masuk-success)',
                'error': 'var(--masuk-danger)',
                'warning': 'var(--masuk-warning)',
                'info': 'var(--masuk-primary)'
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
