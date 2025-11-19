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

// Enhanced AJAX handlers for surat keluar with 5-status workflow - PHP 5 Compatible
if ($_POST && isset($_POST['action'])) {
    header('Content-Type: application/json');
    
    switch($_POST['action']) {
        case 'get_surat_keluar':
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
                    $where_conditions[] = "(nomor_surat LIKE '%$search_escaped%' OR kepada LIKE '%$search_escaped%' OR perihal LIKE '%$search_escaped%')";
                }
                if (!empty($status_filter)) {
                    $where_conditions[] = "status = '" . mysqli_real_escape_string($conn, $status_filter) . "'";
                }
                if (!empty($kategori_filter)) {
                    $where_conditions[] = "kategori = '" . mysqli_real_escape_string($conn, $kategori_filter) . "'";
                }
                
                // Role-based filtering
                if (function_exists('hasPermission') && !hasPermission('kepsek') && !hasPermission('admin')) {
                    $where_conditions[] = "user_input = " . intval($_SESSION['user_id']);
                }
                
                $where_clause = !empty($where_conditions) ? 'WHERE ' . implode(' AND ', $where_conditions) : '';
                
                // Get total count
                $count_sql = "SELECT COUNT(*) as total FROM surat_keluar $where_clause";
                $count_result = mysqli_query($conn, $count_sql);
                $total_records = $count_result ? intval(mysqli_fetch_assoc($count_result)['total']) : 0;
                
                // Get surat keluar data with workflow info
                $sql = "SELECT sk.*, 
                           u.nama as user_input_nama,
                           u2.nama as approved_by_nama,
                           (SELECT COUNT(sw.id) FROM surat_keluar_workflow sw WHERE sw.surat_keluar_id = sk.id) as workflow_count,
                           (SELECT MAX(sw.tanggal_action) FROM surat_keluar_workflow sw WHERE sw.surat_keluar_id = sk.id) as last_workflow
                    FROM surat_keluar sk
                    LEFT JOIN users u ON sk.user_input = u.id
                    LEFT JOIN users u2 ON sk.approved_by = u2.id
                    $where_clause
                    ORDER BY sk.created_at DESC, sk.tanggal_surat DESC
                    LIMIT $limit OFFSET $offset";
                
                $result = mysqli_query($conn, $sql);
                $surat_keluar = array();
                
                if ($result) {
                    while($row = mysqli_fetch_assoc($result)) {
                        $surat_keluar[] = array(
                            'id' => intval($row['id']),
                            'nomor_surat' => $row['nomor_surat'],
                            'tanggal_surat' => $row['tanggal_surat'],
                            'kepada' => $row['kepada'],
                            'perihal' => $row['perihal'],
                            'kategori' => $row['kategori'],
                            'prioritas' => $row['prioritas'],
                            'status' => $row['status'],
                            'keterangan' => $row['keterangan'],
                            'file_surat' => $row['file_surat'],
                            'user_input' => intval($row['user_input']),
                            'user_input_nama' => $row['user_input_nama'],
                            'approved_by_nama' => $row['approved_by_nama'],
                            'created_at' => $row['created_at'],
                            'workflow_count' => intval($row['workflow_count']),
                            'last_workflow' => $row['last_workflow'],
                            'approved_at' => $row['approved_at'],
                            'sent_at' => $row['sent_at']
                        );
                    }
                } else {
                    error_log("SQL Error in get_surat_keluar: " . mysqli_error($conn));
                    throw new Exception('Failed to retrieve data from database.');
                }
                
                echo json_encode(array(
                    'success' => true,
                    'data' => $surat_keluar,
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
                error_log("Error in get_surat_keluar: " . $e->getMessage());
                echo json_encode(array('success' => false, 'error' => $e->getMessage()));
            }
            break;
            
        case 'create_surat_keluar':
            try {
                $nomor_surat = isset($_POST['nomor_surat']) ? trim($_POST['nomor_surat']) : '';
                $tanggal_surat = isset($_POST['tanggal_surat']) ? $_POST['tanggal_surat'] : '';
                $kepada = isset($_POST['kepada']) ? trim($_POST['kepada']) : '';
                $perihal = isset($_POST['perihal']) ? trim($_POST['perihal']) : '';
                $kategori = isset($_POST['kategori']) ? $_POST['kategori'] : 'lainnya';
                $prioritas = isset($_POST['prioritas']) ? $_POST['prioritas'] : 'normal';
                $keterangan = isset($_POST['keterangan']) ? trim($_POST['keterangan']) : '';
                
                // Validation
                if (empty($nomor_surat) || empty($tanggal_surat) || empty($kepada) || empty($perihal)) {
                    throw new Exception('Nomor surat, tanggal surat, kepada, dan perihal harus diisi');
                }
                
                // Check if nomor_surat exists
                $check_sql = "SELECT id FROM surat_keluar WHERE nomor_surat = '" . mysqli_real_escape_string($conn, $nomor_surat) . "'";
                $check_result = mysqli_query($conn, $check_sql);
                if ($check_result && mysqli_num_rows($check_result) > 0) {
                    throw new Exception('Nomor surat sudah ada');
                }
                
                // Handle file upload if exists
                $file_name = null;
                $file_size = null;
                $file_type = null;
                
                if (isset($_FILES['file_surat']) && $_FILES['file_surat']['error'] == UPLOAD_ERR_OK) {
                    $upload_dir = 'uploads/surat_keluar/';
                    if (!is_dir($upload_dir)) {
                        if (!mkdir($upload_dir, 0755, true)) {
                            throw new Exception('Failed to create upload directory: ' . $upload_dir);
                        }
                    }
                    
                    $file_name = time() . '_' . basename($_FILES['file_surat']['name']);
                    $file_path = $upload_dir . $file_name;
                    
                    if (!move_uploaded_file($_FILES['file_surat']['tmp_name'], $file_path)) {
                        throw new Exception('Failed to move uploaded file.');
                    }
                    $file_size = $_FILES['file_surat']['size'];
                    $file_type = $_FILES['file_surat']['type'];
                }
                
                // Insert new surat keluar with draft status
                $insert_sql = "INSERT INTO surat_keluar (
                    nomor_surat, tanggal_surat, kepada, perihal, 
                    kategori, prioritas, status, keterangan, file_surat, file_size, file_type, 
                    user_input, created_at
                ) VALUES (
                    '" . mysqli_real_escape_string($conn, $nomor_surat) . "',
                    '" . mysqli_real_escape_string($conn, $tanggal_surat) . "',
                    '" . mysqli_real_escape_string($conn, $kepada) . "',
                    '" . mysqli_real_escape_string($conn, $perihal) . "',
                    '" . mysqli_real_escape_string($conn, $kategori) . "',
                    '" . mysqli_real_escape_string($conn, $prioritas) . "',
                    'draft',
                    '" . mysqli_real_escape_string($conn, $keterangan) . "',
                    " . ($file_name ? "'" . mysqli_real_escape_string($conn, $file_name) . "'" : "NULL") . ",
                    " . ($file_size ? intval($file_size) : "NULL") . ",
                    " . ($file_type ? "'" . mysqli_real_escape_string($conn, $file_type) . "'" : "NULL") . ",
                    " . intval($_SESSION['user_id']) . ",
                    NOW()
                )";
                
                if (!mysqli_query($conn, $insert_sql)) {
                    throw new Exception('Gagal menyimpan data surat keluar: ' . mysqli_error($conn));
                }
                
                $new_id = mysqli_insert_id($conn);
                
                // Create initial workflow record
                $workflow_sql = "INSERT INTO surat_keluar_workflow (
                    surat_keluar_id, user_id, action_type, status, keterangan, tanggal_action
                ) VALUES (
                    $new_id,
                    " . intval($_SESSION['user_id']) . ",
                    'CREATE',
                    'draft',
                    'Surat keluar dibuat sebagai draft',
                    NOW()
                )";
                if (!mysqli_query($conn, $workflow_sql)) {
                    error_log("Warning: Failed to create initial workflow record for surat_keluar_id $new_id: " . mysqli_error($conn));
                }
                
                // Log activity
                if (function_exists('logActivity')) {
                    logActivity($_SESSION['user_id'], 'CREATE_SURAT_KELUAR', 'surat_keluar', $new_id, array(
                        'nomor_surat' => $nomor_surat,
                        'kepada' => $kepada,
                        'perihal' => $perihal,
                        'status' => 'draft',
                        'has_file' => !empty($file_name)
                    ));
                }
                
                echo json_encode(array(
                    'success' => true, 
                    'message' => 'Surat keluar berhasil disimpan sebagai draft',
                    'id' => $new_id
                ));
                
            } catch (Exception $e) {
                error_log("Error in create_surat_keluar: " . $e->getMessage());
                echo json_encode(array('success' => false, 'error' => $e->getMessage()));
            }
            break;
            
        case 'update_surat_status':
            try {
                $id = isset($_POST['id']) ? intval($_POST['id']) : 0;
                $new_status = isset($_POST['status']) ? $_POST['status'] : '';
                $keterangan = isset($_POST['keterangan']) ? trim($_POST['keterangan']) : '';
                
                // Validation
                $valid_statuses = array('draft', 'review', 'approved', 'rejected', 'sent');
                if (!in_array($new_status, $valid_statuses)) {
                    throw new Exception('Status tidak valid');
                }
                if ($id <= 0) {
                    throw new Exception('ID Surat tidak valid.');
                }
                
                // Get current surat
                $current_sql = "SELECT * FROM surat_keluar WHERE id = $id";
                $current_result = mysqli_query($conn, $current_sql);
                if (!$current_result || mysqli_num_rows($current_result) == 0) {
                    throw new Exception('Surat keluar tidak ditemukan');
                }
                $current_data = mysqli_fetch_assoc($current_result);
                
                // Check permission for status updates
                $can_update = false;
                $action_type = '';
                $hasPermissionFuncExists = function_exists('hasPermission');
                
                switch($new_status) {
                    case 'review':
                        if ($current_data['user_input'] == $_SESSION['user_id'] && $current_data['status'] == 'draft') {
                            $can_update = true;
                            $action_type = 'SUBMIT_REVIEW';
                        }
                        break;
                        
                    case 'approved':
                        if (($hasPermissionFuncExists && (hasPermission('kepsek') || hasPermission('admin'))) && in_array($current_data['status'], array('review', 'draft'))) {
                            $can_update = true;
                            $action_type = 'APPROVE';
                        }
                        break;
                        
                    case 'rejected':
                        if (($hasPermissionFuncExists && (hasPermission('kepsek') || hasPermission('admin'))) && in_array($current_data['status'], array('review', 'approved', 'draft'))) {
                            $can_update = true;
                            $action_type = 'REJECT';
                        }
                        break;
                        
                    case 'sent':
                        if (($hasPermissionFuncExists && (hasPermission('kepsek') || hasPermission('admin'))) && $current_data['status'] == 'approved') {
                            $can_update = true;
                            $action_type = 'SEND';
                        }
                        break;
                        
                    case 'draft':
                        if (($current_data['user_input'] == $_SESSION['user_id'] && $current_data['status'] == 'rejected') ||
                            ($hasPermissionFuncExists && (hasPermission('kepsek') || hasPermission('admin')) && in_array($current_data['status'], array('review', 'rejected')))) {
                            $can_update = true;
                            $action_type = 'RETURN_DRAFT';
                        }
                        break;
                }
                
                if (!$can_update) {
                    throw new Exception('Anda tidak memiliki akses untuk mengubah status surat ini');
                }
                
                // Prepare additional fields to update
                $additional_fields = array();
                if ($new_status == 'approved') {
                    $additional_fields[] = "approved_by = " . intval($_SESSION['user_id']);
                    $additional_fields[] = "approved_at = NOW()";
                } elseif ($new_status == 'sent') {
                    $additional_fields[] = "sent_at = NOW()";
                }
                
                // Update surat status
                $update_sql = "UPDATE surat_keluar SET 
                    status = '" . mysqli_real_escape_string($conn, $new_status) . "',
                    keterangan = '" . mysqli_real_escape_string($conn, $keterangan) . "',
                    updated_at = NOW()";
                    
                if (!empty($additional_fields)) {
                    $update_sql .= ', ' . implode(', ', $additional_fields);
                }
                
                $update_sql .= " WHERE id = $id";
                
                if (!mysqli_query($conn, $update_sql)) {
                    throw new Exception('Gagal mengupdate status surat: ' . mysqli_error($conn));
                }
                
                // Add workflow record
                $workflow_sql = "INSERT INTO surat_keluar_workflow (
                    surat_keluar_id, user_id, action_type, status, keterangan, tanggal_action
                ) VALUES (
                    $id,
                    " . intval($_SESSION['user_id']) . ",
                    '" . mysqli_real_escape_string($conn, $action_type) . "',
                    '" . mysqli_real_escape_string($conn, $new_status) . "',
                    '" . mysqli_real_escape_string($conn, $keterangan) . "',
                    NOW()
                )";
                if (!mysqli_query($conn, $workflow_sql)) {
                    error_log("Warning: Failed to create workflow record for surat_keluar_id $id: " . mysqli_error($conn));
                }
                
                // Log activity
                if (function_exists('logActivity')) {
                    logActivity($_SESSION['user_id'], 'UPDATE_SURAT_STATUS', 'surat_keluar', $id, array(
                        'old_status' => $current_data['status'],
                        'new_status' => $new_status,
                        'action_type' => $action_type,
                        'keterangan' => $keterangan
                    ));
                }
                
                echo json_encode(array(
                    'success' => true, 
                    'message' => 'Status surat berhasil diperbarui ke: ' . strtoupper($new_status)
                ));
                
            } catch (Exception $e) {
                error_log("Error in update_surat_status: " . $e->getMessage());
                echo json_encode(array('success' => false, 'error' => $e->getMessage()));
            }
            break;
            
        case 'get_workflow_history':
            try {
                $surat_id = isset($_POST['surat_id']) ? intval($_POST['surat_id']) : 0;
                if ($surat_id <= 0) {
                    throw new Exception('ID Surat tidak valid.');
                }
                
                $sql = "SELECT sw.*, u.nama, u.jabatan
                        FROM surat_keluar_workflow sw
                        LEFT JOIN users u ON sw.user_id = u.id
                        WHERE sw.surat_keluar_id = $surat_id
                        ORDER BY sw.tanggal_action DESC";
                
                $result = mysqli_query($conn, $sql);
                $workflow = array();
                
                if ($result) {
                    while($row = mysqli_fetch_assoc($result)) {
                        $workflow[] = array(
                            'id' => intval($row['id']),
                            'action_type' => $row['action_type'],
                            'status' => $row['status'],
                            'keterangan' => $row['keterangan'],
                            'tanggal_action' => $row['tanggal_action'],
                            'user_nama' => $row['nama'],
                            'user_jabatan' => $row['jabatan']
                        );
                    }
                }
                
                echo json_encode(array('success' => true, 'data' => $workflow));
                
            } catch (Exception $e) {
                error_log("Error in get_workflow_history: " . $e->getMessage());
                echo json_encode(array('success' => false, 'error' => $e->getMessage()));
            }
            break;
            
        case 'get_surat_detail':
            try {
                $id = isset($_POST['id']) ? intval($_POST['id']) : 0;
                if ($id <= 0) {
                    throw new Exception('ID Surat tidak valid.');
                }
                
                $sql = "SELECT sk.*, u.nama as user_input_nama, u2.nama as approved_by_nama
                        FROM surat_keluar sk
                        LEFT JOIN users u ON sk.user_input = u.id
                        LEFT JOIN users u2 ON sk.approved_by = u2.id
                        WHERE sk.id = $id";
                
                $result = mysqli_query($conn, $sql);
                if (!$result || mysqli_num_rows($result) == 0) {
                    throw new Exception('Surat keluar tidak ditemukan');
                }
                
                $data = mysqli_fetch_assoc($result);
                
                echo json_encode(array('success' => true, 'data' => $data));
                
            } catch (Exception $e) {
                error_log("Error in get_surat_detail: " . $e->getMessage());
                echo json_encode(array('success' => false, 'error' => $e->getMessage()));
            }
            break;
    }
    exit;
}

// Get dashboard statistics
$stats_sql = "SELECT 
    COUNT(*) as total_surat_keluar,
    SUM(CASE WHEN status = 'draft' THEN 1 ELSE 0 END) as draft_count,
    SUM(CASE WHEN status = 'review' THEN 1 ELSE 0 END) as review_count,
    SUM(CASE WHEN status = 'approved' THEN 1 ELSE 0 END) as approved_count,
    SUM(CASE WHEN status = 'sent' THEN 1 ELSE 0 END) as sent_count,
    SUM(CASE WHEN status = 'rejected' THEN 1 ELSE 0 END) as rejected_count,
    SUM(CASE WHEN user_input = " . intval($_SESSION['user_id']) . " THEN 1 ELSE 0 END) as my_surat
    FROM surat_keluar";

$stats_result = mysqli_query($conn, $stats_sql);
$stats = $stats_result ? mysqli_fetch_assoc($stats_result) : array();

// Check if surat_keluar_workflow table exists, create if not
$table_check = mysqli_query($conn, "SHOW TABLES LIKE 'surat_keluar_workflow'");
if (!$table_check || mysqli_num_rows($table_check) == 0) {
    $create_workflow_table = "CREATE TABLE IF NOT EXISTS `surat_keluar_workflow` (
      `id` int(11) NOT NULL AUTO_INCREMENT,
      `surat_keluar_id` int(11) NOT NULL,
      `user_id` int(11) NOT NULL,
      `action_type` varchar(50) NOT NULL,
      `status` varchar(50) NOT NULL,
      `keterangan` text,
      `tanggal_action` datetime NOT NULL,
      `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`),
      KEY `surat_keluar_id` (`surat_keluar_id`),
      KEY `user_id` (`user_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8;";
    
    mysqli_query($conn, $create_workflow_table);
}

// Add columns to surat_keluar if not exists
$column_check_sql = "SHOW COLUMNS FROM `surat_keluar` LIKE 'approved_by'";
$column_check_result = mysqli_query($conn, $column_check_sql);
if (!$column_check_result || mysqli_num_rows($column_check_result) == 0) {
    mysqli_query($conn, "ALTER TABLE surat_keluar ADD COLUMN approved_by INT(11) NULL");
}

$column_check_sql = "SHOW COLUMNS FROM `surat_keluar` LIKE 'approved_at'";
$column_check_result = mysqli_query($conn, $column_check_sql);
if (!$column_check_result || mysqli_num_rows($column_check_result) == 0) {
    mysqli_query($conn, "ALTER TABLE surat_keluar ADD COLUMN approved_at DATETIME NULL");
}

$column_check_sql = "SHOW COLUMNS FROM `surat_keluar` LIKE 'sent_at'";
$column_check_result = mysqli_query($conn, $column_check_sql);
if (!$column_check_result || mysqli_num_rows($column_check_result) == 0) {
    mysqli_query($conn, "ALTER TABLE surat_keluar ADD COLUMN sent_at DATETIME NULL");
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>Surat Keluar</title>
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
        
        /* Dashboard Statistics Cards */
        .dashboard-card {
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
        
        .dashboard-card:hover {
            transform: translateY(-8px) scale(1.05);
            box-shadow: var(--glass-shadow-strong);
        }
        
        .dashboard-card.primary { 
            border-left-color: var(--dashboard-primary);
            background: linear-gradient(135deg, rgba(5, 150, 105, 0.08), rgba(5, 150, 105, 0.02));
        }
        .dashboard-card.success { 
            border-left-color: var(--dashboard-success);
            background: linear-gradient(135deg, rgba(16, 185, 129, 0.08), rgba(16, 185, 129, 0.02));
        }
        .dashboard-card.warning { 
            border-left-color: var(--dashboard-warning);
            background: linear-gradient(135deg, rgba(245, 158, 11, 0.08), rgba(245, 158, 11, 0.02));
        }
        .dashboard-card.danger { 
            border-left-color: var(--dashboard-danger);
            background: linear-gradient(135deg, rgba(239, 68, 68, 0.08), rgba(239, 68, 68, 0.02));
        }
        .dashboard-card.info { 
            border-left-color: var(--dashboard-info);
            background: linear-gradient(135deg, rgba(59, 130, 246, 0.08), rgba(59, 130, 246, 0.02));
        }
        .dashboard-card.purple { 
            border-left-color: var(--dashboard-purple);
            background: linear-gradient(135deg, rgba(139, 92, 246, 0.08), rgba(139, 92, 246, 0.02));
        }
        
        .dashboard-icon {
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
        
        .dashboard-icon.primary {
            background: linear-gradient(135deg, rgba(5, 150, 105, 0.25), rgba(5, 150, 105, 0.1));
            color: #6ee7b7;
            box-shadow: 0 8px 25px rgba(5, 150, 105, 0.2);
        }
        .dashboard-icon.success {
            background: linear-gradient(135deg, rgba(16, 185, 129, 0.25), rgba(16, 185, 129, 0.1));
            color: #a7f3d0;
            box-shadow: 0 8px 25px rgba(16, 185, 129, 0.2);
        }
        .dashboard-icon.warning {
            background: linear-gradient(135deg, rgba(245, 158, 11, 0.25), rgba(245, 158, 11, 0.1));
            color: #fde047;
            box-shadow: 0 8px 25px rgba(245, 158, 11, 0.2);
        }
        .dashboard-icon.danger {
            background: linear-gradient(135deg, rgba(239, 68, 68, 0.25), rgba(239, 68, 68, 0.1));
            color: #fca5a5;
            box-shadow: 0 8px 25px rgba(239, 68, 68, 0.2);
        }
        .dashboard-icon.info {
            background: linear-gradient(135deg, rgba(59, 130, 246, 0.25), rgba(59, 130, 246, 0.1));
            color: #bfdbfe;
            box-shadow: 0 8px 25px rgba(59, 130, 246, 0.2);
        }
        .dashboard-icon.purple {
            background: linear-gradient(135deg, rgba(139, 92, 246, 0.25), rgba(139, 92, 246, 0.1));
            color: #c4b5fd;
            box-shadow: 0 8px 25px rgba(139, 92, 246, 0.2);
        }
        
        .dashboard-number {
            font-size: 2.5rem;
            font-weight: 900;
            color: var(--text-primary);
            margin-bottom: 10px;
            line-height: 1;
            text-shadow: 0 2px 4px rgba(12, 10, 15, 0.3);
        }
        
        .dashboard-label {
            font-size: 0.9rem;
            color: var(--text-secondary);
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.8px;
        }
        
        /* Enhanced Buttons */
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
        
        /* Enhanced Table */
        .keluar-table {
            background: var(--glass-bg);
            backdrop-filter: blur(25px);
            border-radius: 20px;
            overflow: hidden;
            border: 1px solid var(--glass-border);
        }
        
        .keluar-table .table {
            margin-bottom: 0;
            color: var(--text-primary);
        }
        
        .keluar-table .table thead th {
            background: linear-gradient(135deg, rgba(229, 231, 235, 0.15), rgba(229, 231, 235, 0.1));
            border-bottom: 1px solid var(--glass-border);
            color: var(--text-primary);
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.8px;
            font-size: 0.85rem;
            padding: 20px;
        }
        
        .keluar-table tbody tr {
            background: rgba(229, 231, 235, 0.02);
            border-bottom: 1px solid rgba(229, 231, 235, 0.06);
            transition: all 0.3s ease;
        }
        
        .keluar-table tbody tr:hover {
            background: rgba(229, 231, 235, 0.08);
            transform: translateX(4px);
        }
        
        .keluar-table tbody td {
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
        
        .status-badge.draft {
            background: rgba(107, 114, 128, 0.2);
            color: #d1d5db;
            border: 1px solid rgba(107, 114, 128, 0.3);
        }
        
        .status-badge.review {
            background: rgba(59, 130, 246, 0.2);
            color: #60a5fa;
            border: 1px solid rgba(59, 130, 246, 0.3);
        }
        
        .status-badge.approved {
            background: rgba(16, 185, 129, 0.2);
            color: #6ee7b7;
            border: 1px solid rgba(16, 185, 129, 0.3);
        }
        
        .status-badge.rejected {
            background: rgba(239, 68, 68, 0.2);
            color: #fca5a5;
            border: 1px solid rgba(239, 68, 68, 0.3);
        }
        
        .status-badge.sent {
            background: rgba(139, 92, 246, 0.2);
            color: #c4b5fd;
            border: 1px solid rgba(139, 92, 246, 0.3);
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
            background: linear-gradient(135deg, var(--dashboard-primary), var(--dashboard-secondary));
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
            .dashboard-card { margin-bottom: 20px; }
            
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
            background: linear-gradient(135deg, var(--dashboard-primary), var(--dashboard-secondary));
            border-radius: 10px;
        }
        
        .workflow-timeline {
            position: relative;
            padding-left: 30px;
        }
        
        .workflow-timeline::before {
            content: '';
            position: absolute;
            left: 12px;
            top: 0;
            bottom: 0;
            width: 2px;
            background: linear-gradient(to bottom, var(--dashboard-primary), var(--dashboard-secondary));
        }
        
        .workflow-item {
            position: relative;
            margin-bottom: 24px;
            background: var(--glass-bg);
            border-radius: 12px;
            padding: 16px;
            border: 1px solid var(--glass-border);
        }
        
        .workflow-item::before {
            content: '';
            position: absolute;
            left: -24px;
            top: 20px;
            width: 12px;
            height: 12px;
            border-radius: 50%;
            background: var(--dashboard-primary);
            border: 3px solid var(--primary-900);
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
                        <i class="fas fa-paper-plane me-2"></i>Surat Keluar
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
                    <a class="nav-link active" href="surat_keluar.php">
                        <i class="fas fa-paper-plane"></i>Surat Keluar
                    </a>
                    <a class="nav-link" href="monitoring.php">
                        <i class="fas fa-chart-line"></i>Monitoring
                    </a>
                    <a class="nav-link" href="laporan.php">
                        <i class="fas fa-file-alt"></i>Laporan
                    </a>
                    <?php if (function_exists('hasPermission') && hasPermission('admin')): ?>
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
                                <i class="fas fa-paper-plane me-3" style="color: var(--dashboard-primary);"></i> Surat Keluar
                            </h1>
                            <p class="text-secondary mb-0">
                                <i class="fas fa-route me-2" style="color: var(--dashboard-success);"></i>
                                Sistem workflow yang dikelola oleh Kepala Sekolah
                            </p>
                        </div>
                        <div class="col-md-4 text-end">
                            <button class="btn btn-dashboard-primary" onclick="showCreateModal()">
                                <i class="fas fa-plus me-2"></i>Buat Surat Keluar
                            </button>
                        </div>
                    </div>
                </div>




                <!-- Filters -->
                <div class="premium-card p-4 mb-4">
                    <div class="row">
                        <div class="col-md-4 mb-3">
                            <label class="form-label text-white fw-semibold">Cari Surat</label>
                            <input type="text" class="form-control form-control-enhanced" id="searchInput" 
                                   placeholder="Cari berdasarkan nomor, kepada, atau perihal...">
                        </div>
                        <div class="col-md-3 mb-3">
                            <label class="form-label text-white fw-semibold">Filter Status</label>
                            <select class="form-select form-control-enhanced" id="statusFilter">
                                <option value="">Semua Status</option>
                                <option value="draft">Draft</option>
                                <option value="review">Review</option>
                                <option value="approved">Approved</option>
                                <option value="sent">Sent</option>
                                <option value="rejected">Rejected</option>
                            </select>
                        </div>
                        <div class="col-md-3 mb-3">
                            <label class="form-label text-white fw-semibold">Filter Kategori</label>
                            <select class="form-select form-control-enhanced" id="kategoriFilter">
                                <option value="">Semua Kategori</option>
                                <option value="resmi">Resmi</option>
                                <option value="undangan">Undangan</option>
                                <option value="pemberitahuan">Pemberitahuan</option>
                                <option value="edaran">Edaran</option>
                                <option value="permohonan">Permohonan</option>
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

                <!-- Surat Keluar Table -->
                <div class="keluar-table">
                    <div class="table-responsive">
                        <table class="table table-hover">
                            <thead>
                                <tr>
                                    <th>Info Surat</th>
                                    <th>Penerima</th>
                                    <th>Status & Workflow</th>
                                    <th>Dibuat & Disetujui</th>
                                    <th>Aksi</th>
                                </tr>
                            </thead>
                            <tbody id="suratTableBody">
                                <!-- Surat data will be loaded here -->
                                <tr>
                                    <td colspan="5" class="text-center py-5">
                                        <div class="loading-spinner mb-3"></div>
                                        <p class="text-muted">Memuat data surat keluar...</p>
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

    <!-- Create Surat Keluar Modal -->
    <div class="modal fade" id="suratModal" tabindex="-1">
        <div class="modal-dialog modal-xl">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Buat Surat Keluar Baru</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <form id="suratForm" enctype="multipart/form-data">
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label text-white fw-semibold">Nomor Surat *</label>
                                <input type="text" class="form-control form-control-enhanced" id="nomorSurat" name="nomor_surat" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label text-white fw-semibold">Tanggal Surat *</label>
                                <input type="date" class="form-control form-control-enhanced" id="tanggalSurat" name="tanggal_surat" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label text-white fw-semibold">Kepada *</label>
                                <input type="text" class="form-control form-control-enhanced" id="kepada" name="kepada" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label text-white fw-semibold">Dari</label>
                                <input type="text" class="form-control form-control-enhanced" id="dari" name="dari" 
                                       value="<?php echo htmlspecialchars(isset($_SESSION['nama']) ? $_SESSION['nama'] : ''); ?>">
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
                                    <option value="pemberitahuan">Pemberitahuan</option>
                                    <option value="edaran">Edaran</option>
                                    <option value="permohonan">Permohonan</option>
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
                                <label class="form-label text-white fw-semibold">File Surat</label>
                                <input type="file" class="form-control form-control-enhanced" id="fileSurat" name="file_surat" accept=".pdf,.doc,.docx,.jpg,.jpeg,.png">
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
                    <button type="button" class="btn btn-dashboard-primary" onclick="saveSurat()">Simpan sebagai Draft</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Update Status Modal -->
    <div class="modal fade" id="statusModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Update Status Surat</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <form id="statusForm">
                        <input type="hidden" id="statusSuratId">
                        <input type="hidden" id="currentStatus">
                        <div class="mb-3">
                            <label class="form-label text-white fw-semibold">Status Baru *</label>
                            <select class="form-select form-control-enhanced" id="newStatus" required>
                                <option value="">Pilih status...</option>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label text-white fw-semibold">Keterangan *</label>
                            <textarea class="form-control form-control-enhanced" id="statusKeterangan" rows="4" required
                                      placeholder="Berikan keterangan tentang perubahan status..."></textarea>
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-glass" data-bs-dismiss="modal">Batal</button>
                    <button type="button" class="btn btn-dashboard-primary" onclick="updateStatus()">Update Status</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Workflow History Modal -->
    <div class="modal fade" id="workflowModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Riwayat Workflow Surat</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div id="workflowContent">
                        <div class="text-center py-4">
                            <div class="loading-spinner mb-3"></div>
                            <p class="text-muted">Memuat riwayat workflow...</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Global variables - PHP 5 Compatible
        var currentPage = 1;
        var currentSearch = '';
        var currentStatusFilter = '';
        var currentKategoriFilter = '';
        var userLevel = '<?php echo isset($_SESSION['level']) ? $_SESSION['level'] : ''; ?>';
        var isKepsek = <?php echo (function_exists('hasPermission') && hasPermission('kepsek')) ? 'true' : 'false'; ?>;
        var isAdmin = <?php echo (function_exists('hasPermission') && hasPermission('admin')) ? 'true' : 'false'; ?>;
        var recordsPerPage = 10;

        // Initialize on page load
        document.addEventListener('DOMContentLoaded', function() {
            loadSurat();
            setupEventListeners();
            
            // Set today's date as default
            document.getElementById('tanggalSurat').value = new Date().toISOString().split('T')[0];
        });

        function setupEventListeners() {
            // Search functionality
            document.getElementById('searchInput').addEventListener('input', debounce(function() {
                currentSearch = this.value;
                currentPage = 1;
                loadSurat();
            }, 300));

            // Filter functionality
            document.getElementById('statusFilter').addEventListener('change', function() {
                currentStatusFilter = this.value;
                currentPage = 1;
                loadSurat();
            });

            document.getElementById('kategoriFilter').addEventListener('change', function() {
                currentKategoriFilter = this.value;
                currentPage = 1;
                loadSurat();
            });
        }

        function loadSurat(page) {
            if (page) currentPage = page;
            
            var xhr = new XMLHttpRequest();
            xhr.open('POST', '', true);
            xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
            
            xhr.onreadystatechange = function() {
                if (xhr.readyState === 4) {
                    if (xhr.status === 200) {
                        try {
                            var result = JSON.parse(xhr.responseText);
                            if (result.success) {
                                displaySurat(result.data);
                                updatePagination(result.pagination);
                            } else {
                                showToast('Error memuat surat: ' + result.error, 'error');
                                console.error('Server Error (get_surat_keluar):', result.error);
                            }
                        } catch (error) {
                            showToast('Error memproses data surat. Periksa konsol untuk detail.', 'error');
                            console.error('JSON Parse Error (get_surat_keluar):', error);
                            console.error('Response Text (get_surat_keluar):', xhr.responseText);
                            document.getElementById('suratTableBody').innerHTML = 
                                '<tr><td colspan="5" class="text-center py-5">' +
                                '<p class="text-danger">Gagal memuat data. Silakan coba lagi.</p></td></tr>';
                        }
                    } else {
                        showToast('Server error: ' + xhr.status + ' ' + xhr.statusText, 'error');
                        console.error('HTTP Error (get_surat_keluar):', xhr.status, xhr.statusText);
                        document.getElementById('suratTableBody').innerHTML = 
                            '<tr><td colspan="5" class="text-center py-5">' +
                            '<p class="text-danger">Server merespons dengan error: ' + xhr.status + '</p></td></tr>';
                    }
                }
            };
            
            var params = 'action=get_surat_keluar' +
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
                    '<i class="fas fa-paper-plane fa-4x mb-3" style="opacity: 0.3;"></i>' +
                    '<p class="text-muted">Tidak ada surat keluar ditemukan</p></td></tr>';
            } else {
                for (var i = 0; i < suratList.length; i++) {
                    var surat = suratList[i];
                    
                    // Translate status to Indonesian
                    var statusIndo = '';
                    switch(surat.status) {
                        case 'draft': statusIndo = 'Draft'; break;
                        case 'review': statusIndo = 'Review'; break;
                        case 'approved': statusIndo = 'Disetujui'; break;
                        case 'rejected': statusIndo = 'Ditolak'; break;
                        case 'sent': statusIndo = 'Terkirim'; break;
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
                                '<div class="fw-semibold text-white">' + surat.kepada + '</div>' +
                                '<div class="text-muted small">' + surat.kategori + '</div>' +
                                '<span class="status-badge ' + surat.prioritas + '">' + prioritasIndo + '</span>' +
                            '</div>' +
                        '</td>' +
                        '<td>' +
                            '<span class="status-badge ' + surat.status + '">' + statusIndo + '</span><br>' +
                            '<div class="small mt-2">' +
                                '<div class="text-white">Workflow: <strong>' + surat.workflow_count + '</strong></div>' +
                                (surat.last_workflow ? '<div class="text-muted">Terakhir: ' + formatDateTime(surat.last_workflow) + '</div>' : '') +
                                '<button class="btn btn-glass btn-sm mt-1" onclick="viewWorkflow(' + surat.id + ')">' +
                                    '<i class="fas fa-route"></i> Riwayat' +
                                '</button>' +
                            '</div>' +
                        '</td>' +
                        '<td>' +
                            '<div class="small">' +
                                '<div class="text-white">Dibuat: ' + formatDateTime(surat.created_at) + '</div>' +
                                '<div class="text-muted">Oleh: ' + surat.user_input_nama + '</div>' +
                                (surat.approved_by_nama ? '<div class="text-success">Disetujui oleh: ' + surat.approved_by_nama + '</div>' : '') +
                                (surat.approved_at ? '<div class="text-muted">' + formatDateTime(surat.approved_at) + '</div>' : '') +
                            '</div>' +
                        '</td>' +
                        '<td>' +
                            '<div class="btn-group-vertical" role="group">' +
                                getActionButtons(surat) +
                            '</div>' +
                        '</td>' +
                    '</tr>';
                }
            }
            
            tbody.innerHTML = html;
        }

        function getActionButtons(surat) {
            var buttons = '';
            var currentUserId = <?php echo isset($_SESSION['user_id']) ? $_SESSION['user_id'] : '0'; ?>;
            
            // Common buttons first
            buttons += '<button class="btn btn-glass btn-sm mb-1" onclick="viewSuratDetail(' + surat.id + ')" title="Lihat Detail">' +
                         '<i class="fas fa-eye"></i> Detail' +
                       '</button>' +
                       '<button class="btn btn-glass btn-sm mb-1" onclick="viewWorkflow(' + surat.id + ')" title="Lihat Workflow">' +
                         '<i class="fas fa-route"></i> Track' +
                       '</button>';
            
            // Status Update Button
            if (isKepsek || isAdmin) {
                var statusUpdateAvailable = false;
                var statusUpdateText = '';
                var statusUpdateIcon = '';
                
                switch(surat.status) {
                    case 'draft':
                        statusUpdateAvailable = true;
                        statusUpdateText = 'Review Draft';
                        statusUpdateIcon = 'fas fa-search';
                        break;
                    case 'review':
                        statusUpdateAvailable = true;
                        statusUpdateText = 'Setujui/Tolak';
                        statusUpdateIcon = 'fas fa-gavel';
                        break;
                    case 'approved':
                        statusUpdateAvailable = true;
                        statusUpdateText = 'Kirim Surat';
                        statusUpdateIcon = 'fas fa-paper-plane';
                        break;
                    case 'rejected':
                        statusUpdateAvailable = true;
                        statusUpdateText = 'Review Lagi';
                        statusUpdateIcon = 'fas fa-redo';
                        break;
                }
                
                if (statusUpdateAvailable && surat.status !== 'sent') {
                    buttons += '<button class="btn btn-dashboard-primary btn-sm" onclick="updateStatusModal(' + surat.id + ', \'' + surat.status + '\')" title="Kontrol Status">' +
                                 '<i class="' + statusUpdateIcon + '"></i> ' + statusUpdateText +
                               '</button>';
                }
            } else {
                // For regular users
                if (currentUserId == surat.user_input && surat.status === 'draft') {
                    buttons += '<button class="btn btn-dashboard-primary btn-sm" onclick="updateStatusModal(' + surat.id + ', \'draft\')" title="Submit untuk Review">' +
                                 '<i class="fas fa-paper-plane"></i> Submit Review' +
                               '</button>';
                }
                else if (currentUserId == surat.user_input && surat.status === 'rejected') {
                    buttons += '<button class="btn btn-dashboard-primary btn-sm" onclick="updateStatusModal(' + surat.id + ', \'rejected\')" title="Revisi Surat">' +
                                 '<i class="fas fa-edit"></i> Revisi' +
                               '</button>';
                }
            }
            
            return buttons;
        }

        function updatePagination(pagination) {
            var info = document.getElementById('paginationInfo');
            var controls = document.getElementById('paginationControls');
            
            if (pagination.total_records === 0) {
                info.textContent = 'Tidak ada data untuk ditampilkan';
            } else {
                info.innerHTML = 'Menampilkan <strong>' + pagination.showing_from + '</strong> sampai <strong>' + 
                               pagination.showing_to + '</strong> dari <strong>' + pagination.total_records + '</strong> surat keluar';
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
            document.getElementById('suratForm').reset();
            document.getElementById('tanggalSurat').value = new Date().toISOString().split('T')[0];
            document.getElementById('dari').value = '<?php echo htmlspecialchars(isset($_SESSION['nama']) ? $_SESSION['nama'] : ''); ?>';
            new bootstrap.Modal(document.getElementById('suratModal')).show();
        }

        function saveSurat() {
            var form = document.getElementById('suratForm');
            var formData = new FormData(form);
            formData.append('action', 'create_surat_keluar');
            
            var xhr = new XMLHttpRequest();
            xhr.open('POST', '', true);
            
            xhr.onreadystatechange = function() {
                if (xhr.readyState === 4) {
                    if (xhr.status === 200) {
                        try {
                            var result = JSON.parse(xhr.responseText);
                            if (result.success) {
                                showToast(result.message, 'success');
                                bootstrap.Modal.getInstance(document.getElementById('suratModal')).hide();
                                loadSurat();
                            } else {
                                showToast(result.error, 'error');
                                console.error('Server Error (create_surat_keluar):', result.error);
                            }
                        } catch (error) {
                            showToast('Error menyimpan surat. Periksa konsol untuk detail.', 'error');
                            console.error('JSON Parse Error (create_surat_keluar):', error);
                            console.error('Response Text (create_surat_keluar):', xhr.responseText);
                        }
                    } else {
                        showToast('Server error: ' + xhr.status + ' ' + xhr.statusText, 'error');
                        console.error('HTTP Error (create_surat_keluar):', xhr.status, xhr.statusText);
                    }
                }
            };
            
            xhr.send(formData);
        }

        function updateStatusModal(suratId, currentStatus) {
            document.getElementById('statusSuratId').value = suratId;
            document.getElementById('currentStatus').value = currentStatus;
            
            var newStatusSelect = document.getElementById('newStatus');
            var html = '<option value="">Pilih status...</option>';
            var currentUserId = <?php echo isset($_SESSION['user_id']) ? $_SESSION['user_id'] : '0'; ?>;
            
            // Fetch current surat detail to get user_input for permission checks
            var xhrDetail = new XMLHttpRequest();
            xhrDetail.open('POST', '', true);
            xhrDetail.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
            xhrDetail.onreadystatechange = function() {
                if (xhrDetail.readyState === 4 && xhrDetail.status === 200) {
                    try {
                        var detailResult = JSON.parse(xhrDetail.responseText);
                        if (detailResult.success) {
                            var suratDetail = detailResult.data;
                            
                            // Options based on user level
                            if (isKepsek || isAdmin) {
                                switch(suratDetail.status) {
                                    case 'draft':
                       
                                        html += '<option value="approved">✓ Setujui</option>';
                                        html += '<option value="rejected">✗ Tolak</option>';
                                        break;
                                        
                                    case 'review':
                                        html += '<option value="approved">✓ Setujui Surat</option>';
                                        html += '<option value="rejected">✗ Tolak Surat</option>';
                                        html += '<option value="draft">← Kembalikan ke Draft</option>';
                                        break;
                                        
                                    case 'approved':
                                        html += '<option value="sent">📧 Kirim Surat</option>';
                                        html += '<option value="rejected">✗ Tolak Surat</option>';
                                        html += '<option value="review">← Kembalikan ke Review</option>';
                                        break;
                                        
                                    case 'rejected':
                                        html += '<option value="draft">← Kembalikan ke Draft</option>';
                                        html += '<option value="review">Submit untuk Review</option>';
                                        html += '<option value="approved">✓ Setujui Langsung</option>';
                                        break;
                                }
                            } else {
                                // Regular user options
                                switch(suratDetail.status) {
                                    case 'draft':
                                        if (currentUserId == suratDetail.user_input) {
                                            html += '<option value="review">Submit untuk Review</option>';
                                        }
                                        break;
                                        
                                    case 'rejected':
                                        if (currentUserId == suratDetail.user_input) {
                                            html += '<option value="draft">Kembalikan ke Draft</option>';
                                        }
                                        break;
                                }
                            }
                            
                            newStatusSelect.innerHTML = html;
                            document.getElementById('statusForm').reset();
                            document.getElementById('statusSuratId').value = suratId;
                            document.getElementById('currentStatus').value = suratDetail.status;
                            
                            new bootstrap.Modal(document.getElementById('statusModal')).show();
                        } else {
                            showToast('Gagal mendapatkan detail surat untuk update status: ' + detailResult.error, 'error');
                        }
                    } catch (error) {
                        showToast('Error memproses detail surat untuk update status.', 'error');
                        console.error('JSON Parse Error (get_surat_detail for status update):', error);
                        console.error('Response Text (get_surat_detail for status update):', xhrDetail.responseText);
                    }
                } else if (xhrDetail.readyState === 4 && xhrDetail.status !== 200) {
                    showToast('Server error mengambil detail surat untuk update status: ' + xhrDetail.status, 'error');
                }
            };
            xhrDetail.send('action=get_surat_detail&id=' + suratId);
        }

        function updateStatus() {
            var id = document.getElementById('statusSuratId').value;
            var status = document.getElementById('newStatus').value;
            var keterangan = document.getElementById('statusKeterangan').value;
            
            if (!status || !keterangan) {
                showToast('Status dan keterangan harus diisi', 'error');
                return;
            }
            
            var xhr = new XMLHttpRequest();
            xhr.open('POST', '', true);
            xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
            
            xhr.onreadystatechange = function() {
                if (xhr.readyState === 4) {
                    if (xhr.status === 200) {
                        try {
                            var result = JSON.parse(xhr.responseText);
                            if (result.success) {
                                showToast(result.message, 'success');
                                bootstrap.Modal.getInstance(document.getElementById('statusModal')).hide();
                                loadSurat();
                            } else {
                                showToast(result.error, 'error');
                                console.error('Server Error (update_surat_status):', result.error);
                            }
                        } catch (error) {
                            showToast('Error mengupdate status. Periksa konsol untuk detail.', 'error');
                            console.error('JSON Parse Error (update_surat_status):', error);
                            console.error('Response Text (update_surat_status):', xhr.responseText);
                        }
                    } else {
                        showToast('Server error: ' + xhr.status + ' ' + xhr.statusText, 'error');
                        console.error('HTTP Error (update_surat_status):', xhr.status, xhr.statusText);
                    }
                }
            };
            
            xhr.send('action=update_surat_status&id=' + id + '&status=' + encodeURIComponent(status) + '&keterangan=' + encodeURIComponent(keterangan));
        }

        function viewWorkflow(suratId) {
            document.getElementById('workflowContent').innerHTML = 
                '<div class="text-center py-4">' +
                    '<div class="loading-spinner mb-3"></div>' +
                    '<p class="text-muted">Memuat riwayat workflow...</p>' +
                '</div>';
            
            new bootstrap.Modal(document.getElementById('workflowModal')).show();
            
            var xhr = new XMLHttpRequest();
            xhr.open('POST', '', true);
            xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
            
            xhr.onreadystatechange = function() {
                if (xhr.readyState === 4) {
                    if (xhr.status === 200) {
                        try {
                            var result = JSON.parse(xhr.responseText);
                            if (result.success) {
                                displayWorkflow(result.data);
                            } else {
                                document.getElementById('workflowContent').innerHTML =
                                    '<div class="text-center py-4">' +
                                        '<i class="fas fa-exclamation-triangle fa-3x mb-3" style="opacity: 0.3;"></i>' +
                                        '<p class="text-muted">Error memuat workflow: ' + result.error + '</p>' +
                                    '</div>';
                                console.error('Server Error (get_workflow_history):', result.error);
                            }
                        } catch (error) {
                            document.getElementById('workflowContent').innerHTML =
                                '<div class="text-center py-4">' +
                                    '<i class="fas fa-exclamation-triangle fa-3x mb-3" style="opacity: 0.3;"></i>' +
                                    '<p class="text-muted">Error memproses data workflow. Periksa konsol untuk detail.</p>' +
                                '</div>';
                            console.error('JSON Parse Error (get_workflow_history):', error);
                            console.error('Response Text (get_workflow_history):', xhr.responseText);
                        }
                    } else {
                        document.getElementById('workflowContent').innerHTML =
                            '<div class="text-center py-4">' +
                                '<i class="fas fa-exclamation-triangle fa-3x mb-3" style="opacity: 0.3;"></i>' +
                                '<p class="text-muted">Server error: ' + xhr.status + ' ' + xhr.statusText + '</p>' +
                            '</div>';
                        console.error('HTTP Error (get_workflow_history):', xhr.status, xhr.statusText);
                    }
                }
            };
            
            xhr.send('action=get_workflow_history&surat_id=' + suratId);
        }

        function displayWorkflow(workflowData) {
            var content = document.getElementById('workflowContent');
            var html = '';
            
            if (workflowData.length === 0) {
                html = '<div class="text-center py-4">' +
                    '<i class="fas fa-route fa-3x mb-3" style="opacity: 0.3;"></i>' +
                    '<p class="text-muted">Belum ada riwayat workflow</p>' +
                '</div>';
            } else {
                html = '<div class="workflow-timeline">';
                
                for (var i = 0; i < workflowData.length; i++) {
                    var workflow = workflowData[i];
                    
                    // Translate action type and status to Indonesian
                    var actionTypeIndo = '';
                    switch(workflow.action_type) {
                        case 'CREATE': actionTypeIndo = 'DIBUAT'; break;
                        case 'SUBMIT_REVIEW': actionTypeIndo = 'SUBMIT REVIEW'; break;
                        case 'APPROVE': actionTypeIndo = 'DISETUJUI'; break;
                        case 'REJECT': actionTypeIndo = 'DITOLAK'; break;
                        case 'SEND': actionTypeIndo = 'DIKIRIM'; break;
                        case 'RETURN_DRAFT': actionTypeIndo = 'DIKEMBALIKAN KE DRAFT'; break;
                        default: actionTypeIndo = workflow.action_type;
                    }
                    
                    var statusIndo = '';
                    switch(workflow.status) {
                        case 'draft': statusIndo = 'DRAFT'; break;
                        case 'review': statusIndo = 'REVIEW'; break;
                        case 'approved': statusIndo = 'DISETUJUI'; break;
                        case 'rejected': statusIndo = 'DITOLAK'; break;
                        case 'sent': statusIndo = 'TERKIRIM'; break;
                        default: statusIndo = workflow.status.toUpperCase();
                    }
                    
                    html += '<div class="workflow-item">' +
                        '<div class="d-flex justify-content-between align-items-start mb-2">' +
                            '<div>' +
                                '<div class="fw-bold text-white">' + actionTypeIndo + '</div>' +
                                '<span class="status-badge ' + workflow.status + '">' + statusIndo + '</span>' +
                            '</div>' +
                            '<small class="text-muted">' + formatDateTime(workflow.tanggal_action) + '</small>' +
                        '</div>' +
                        '<div class="text-secondary small mb-2">' + workflow.user_nama + (workflow.user_jabatan ? ' (' + workflow.user_jabatan + ')' : '') + '</div>' +
                        '<div class="text-white">' + workflow.keterangan + '</div>' +
                    '</div>';
                }
                
                html += '</div>';
            }
            
            content.innerHTML = html;
        }

        function viewSuratDetail(id) {
            viewWorkflow(id);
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
            showToast('Data surat keluar telah disegarkan', 'info');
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
            if (isNaN(date.getTime())) {
                return '-';
            }
            return date.toLocaleDateString('id-ID');
        }

        function formatDateTime(dateString) {
            if (!dateString) return '-';
            var date = new Date(dateString);
            if (isNaN(date.getTime())) {
                return '-';
            }
            return date.toLocaleDateString('id-ID') + ' ' + date.toLocaleTimeString('id-ID', {hour: '2-digit', minute: '2-digit'});
        }

        function showToast(message, type) {
            // Simple toast notification in Indonesian
            var alertClass = type === 'success' ? 'alert-success' : 
                           type === 'error' ? 'alert-danger' : 
                           type === 'warning' ? 'alert-warning' : 'alert-info';
            
            var toast = document.createElement('div');
            toast.className = 'alert ' + alertClass + ' position-fixed top-0 end-0 m-3';
            toast.style.zIndex = '9999';
            toast.innerHTML = '<i class="fas fa-' + 
                (type === 'success' ? 'check' : type === 'error' ? 'exclamation-triangle' : 'info') + 
                ' me-2"></i>' + message;
            
            document.body.appendChild(toast);
            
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
