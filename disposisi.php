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

// Enhanced AJAX handlers for disposisi with tracking - PHP 5 Compatible
if ($_POST && isset($_POST['action'])) {
    header('Content-Type: application/json');
    
    switch($_POST['action']) {
        case 'get_disposisi':
            try {
                $page = isset($_POST['page']) ? max(1, intval($_POST['page'])) : 1;
                $limit = 10; // Fixed to 10 records per page
                $offset = ($page - 1) * $limit;
                $search = isset($_POST['search']) ? trim($_POST['search']) : '';
                $status_filter = isset($_POST['status_filter']) ? $_POST['status_filter'] : '';
                $surat_id_filter = isset($_POST['surat_id']) ? intval($_POST['surat_id']) : 0;
                
                // Build WHERE clause
                $where_conditions = array();
                if (!empty($search)) {
                    $search_escaped = mysqli_real_escape_string($conn, $search);
                    $where_conditions[] = "(sm.nomor_surat LIKE '%$search_escaped%' OR d.isi_disposisi LIKE '%$search_escaped%' OR u1.nama LIKE '%$search_escaped%' OR u2.nama LIKE '%$search_escaped%')";
                }
                if (!empty($status_filter)) {
                    $where_conditions[] = "d.status = '" . mysqli_real_escape_string($conn, $status_filter) . "'";
                }
                if ($surat_id_filter > 0) {
                    $where_conditions[] = "d.surat_masuk_id = $surat_id_filter";
                }
                
                $where_clause = !empty($where_conditions) ? 'WHERE ' . implode(' AND ', $where_conditions) : '';
                
                // Get total count
                $count_sql = "SELECT COUNT(*) as total FROM disposisi d
                             LEFT JOIN surat_masuk sm ON d.surat_masuk_id = sm.id
                             LEFT JOIN users u1 ON d.dari_user = u1.id
                             LEFT JOIN users u2 ON d.kepada_user = u2.id
                             $where_clause";
                $count_result = mysqli_query($conn, $count_sql);
                $total_records = $count_result ? intval(mysqli_fetch_assoc($count_result)['total']) : 0;
                
                // Get disposisi data with enhanced tracking
                $sql = "SELECT d.*, 
                           sm.nomor_surat, sm.dari as surat_dari, sm.perihal, sm.tanggal_surat,
                           u1.nama as dari_nama, u1.jabatan as dari_jabatan,
                           u2.nama as kepada_nama, u2.jabatan as kepada_jabatan,
                           COUNT(dt.id) as tracking_count,
                           MAX(dt.waktu_tracking) as last_tracking,
                           dt_last.status as current_status,
                           dt_last.keterangan as last_keterangan
                    FROM disposisi d
                    LEFT JOIN surat_masuk sm ON d.surat_masuk_id = sm.id
                    LEFT JOIN users u1 ON d.dari_user = u1.id
                    LEFT JOIN users u2 ON d.kepada_user = u2.id
                    LEFT JOIN disposisi_tracking dt ON d.id = dt.disposisi_id
                    LEFT JOIN disposisi_tracking dt_last ON d.id = dt_last.disposisi_id AND dt_last.waktu_tracking = (
                        SELECT MAX(dt2.waktu_tracking) FROM disposisi_tracking dt2 WHERE dt2.disposisi_id = d.id
                    )
                    $where_clause
                    GROUP BY d.id
                    ORDER BY d.created_at DESC, d.tanggal_disposisi DESC
                    LIMIT $limit OFFSET $offset";
                
                $result = mysqli_query($conn, $sql);
                $disposisi = array();
                
                while($result && ($row = mysqli_fetch_assoc($result))) {
                    $disposisi[] = array(
                        'id' => intval($row['id']),
                        'surat_masuk_id' => intval($row['surat_masuk_id']),
                        'nomor_surat' => $row['nomor_surat'],
                        'surat_dari' => $row['surat_dari'],
                        'perihal' => $row['perihal'],
                        'tanggal_surat' => $row['tanggal_surat'],
                        'tanggal_disposisi' => $row['tanggal_disposisi'],
                        'dari_user' => intval($row['dari_user']),
                        'kepada_user' => intval($row['kepada_user']),
                        'dari_nama' => $row['dari_nama'],
                        'dari_jabatan' => $row['dari_jabatan'],
                        'kepada_nama' => $row['kepada_nama'],
                        'kepada_jabatan' => $row['kepada_jabatan'],
                        'isi_disposisi' => $row['isi_disposisi'],
                        'jenis_disposisi' => $row['jenis_disposisi'],
                        'prioritas' => $row['prioritas'],
                        'batas_waktu' => $row['batas_waktu'],
                        'status' => $row['status'],
                        'keterangan' => $row['keterangan'],
                        'created_at' => $row['created_at'],
                        'tracking_count' => intval($row['tracking_count']),
                        'last_tracking' => $row['last_tracking'],
                        'current_status' => $row['current_status'],
                        'last_keterangan' => $row['last_keterangan']
                    );
                }
                
                echo json_encode(array(
                    'success' => true,
                    'data' => $disposisi,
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
            
        case 'create_disposisi':
            try {
                $surat_masuk_id = isset($_POST['surat_masuk_id']) ? intval($_POST['surat_masuk_id']) : 0;
                $kepada_user = isset($_POST['kepada_user']) ? intval($_POST['kepada_user']) : 0;
                $isi_disposisi = isset($_POST['isi_disposisi']) ? trim($_POST['isi_disposisi']) : '';
                $jenis_disposisi = isset($_POST['jenis_disposisi']) ? $_POST['jenis_disposisi'] : 'arahan';
                $prioritas = isset($_POST['prioritas']) ? $_POST['prioritas'] : 'normal';
                $batas_waktu = isset($_POST['batas_waktu']) ? $_POST['batas_waktu'] : '';
                $keterangan = isset($_POST['keterangan']) ? trim($_POST['keterangan']) : '';
                
                // Validation
                if (empty($surat_masuk_id) || empty($kepada_user) || empty($isi_disposisi)) {
                    throw new Exception('Surat, penerima disposisi, dan isi disposisi harus diisi.');
                }
                
                // Check if surat_masuk exists
                $surat_sql = "SELECT id FROM surat_masuk WHERE id = $surat_masuk_id";
                $surat_result = mysqli_query($conn, $surat_sql);
                if (!$surat_result || mysqli_num_rows($surat_result) == 0) {
                    throw new Exception('Surat masuk tidak ditemukan.');
                }
                
                // Check if kepada_user exists and is active
                $user_sql = "SELECT nama FROM users WHERE id = $kepada_user AND status = 'aktif'";
                $user_result = mysqli_query($conn, $user_sql);
                if (!$user_result || mysqli_num_rows($user_result) == 0) {
                    throw new Exception('User penerima tidak ditemukan atau tidak aktif.');
                }
                $kepada_user_nama = mysqli_fetch_assoc($user_result)['nama'];
                
                // Sanitize inputs
                $isi_disposisi_escaped = mysqli_real_escape_string($conn, $isi_disposisi);
                $jenis_disposisi_escaped = mysqli_real_escape_string($conn, $jenis_disposisi);
                $prioritas_escaped = mysqli_real_escape_string($conn, $prioritas);
                $batas_waktu_escaped = !empty($batas_waktu) ? "'" . mysqli_real_escape_string($conn, $batas_waktu) . "'" : "NULL";
                $keterangan_escaped = mysqli_real_escape_string($conn, $keterangan);
                $dari_user_id = intval($_SESSION['user_id']);

                // Insert new disposisi
                $insert_sql = "INSERT INTO disposisi (
                    surat_masuk_id, dari_user, kepada_user, tanggal_disposisi, 
                    isi_disposisi, jenis_disposisi, prioritas, batas_waktu, 
                    status, keterangan, created_by, created_at
                ) VALUES (
                    $surat_masuk_id,
                    $dari_user_id,
                    $kepada_user,
                    NOW(),
                    '$isi_disposisi_escaped',
                    '$jenis_disposisi_escaped',
                    '$prioritas_escaped',
                    $batas_waktu_escaped,
                    'pending',
                    '$keterangan_escaped',
                    $dari_user_id,
                    NOW()
                )";
                
                if (!mysqli_query($conn, $insert_sql)) {
                    throw new Exception('Gagal menyimpan disposisi: ' . mysqli_error($conn));
                }
                
                $new_id = mysqli_insert_id($conn);
                
                // Create initial tracking record
                $tracking_keterangan = "Disposisi dibuat dan dikirim ke " . $kepada_user_nama;
                $tracking_sql = "INSERT INTO disposisi_tracking (
                    disposisi_id, user_id, status, keterangan, waktu_tracking, created_at
                ) VALUES (
                    $new_id,
                    $dari_user_id,
                    'dibuat',
                    '" . mysqli_real_escape_string($conn, $tracking_keterangan) . "',
                    NOW(),
                    NOW()
                )";
                mysqli_query($conn, $tracking_sql);
                
                // Update surat_masuk status to disposisi
                $update_surat_sql = "UPDATE surat_masuk SET status = 'disposisi', updated_at = NOW() WHERE id = $surat_masuk_id";
                mysqli_query($conn, $update_surat_sql);
                
                // Log activity
                if (function_exists('logActivity')) {
                    logActivity($_SESSION['user_id'], 'CREATE_DISPOSISI', 'disposisi', $new_id, array(
                        'surat_masuk_id' => $surat_masuk_id,
                        'kepada_user' => $kepada_user,
                        'jenis_disposisi' => $jenis_disposisi,
                        'prioritas' => $prioritas
                    ));
                }
                
                echo json_encode(array(
                    'success' => true, 
                    'message' => 'Disposisi berhasil dibuat dan dikirim',
                    'id' => $new_id
                ));
                
            } catch (Exception $e) {
                echo json_encode(array('success' => false, 'error' => $e->getMessage()));
            }
            break;
            
        case 'update_disposisi_status':
            try {
                $id = intval($_POST['id']);
                $status = $_POST['status'];
                $keterangan = trim($_POST['keterangan']);
                
                // Validation
                if (empty($status)) {
                    throw new Exception('Status harus dipilih');
                }
                
                // Get current disposisi
                $current_sql = "SELECT * FROM disposisi WHERE id = $id";
                $current_result = mysqli_query($conn, $current_sql);
                if (!$current_result || mysqli_num_rows($current_result) == 0) {
                    throw new Exception('Disposisi tidak ditemukan');
                }
                $current_data = mysqli_fetch_assoc($current_result);
                
                // Check permission - only kepada_user or admin can update status
                if ($current_data['kepada_user'] != $_SESSION['user_id'] && (!function_exists('hasPermission') || (function_exists('hasPermission') && !hasPermission('admin')))) {
                    throw new Exception('Anda tidak memiliki akses untuk mengupdate disposisi ini');
                }
                
                // Update disposisi status
                $update_sql = "UPDATE disposisi SET 
                    status = '" . mysqli_real_escape_string($conn, $status) . "',
                    keterangan = '" . mysqli_real_escape_string($conn, $keterangan) . "',
                    updated_at = NOW()
                WHERE id = $id";
                
                if (!mysqli_query($conn, $update_sql)) {
                    throw new Exception('Gagal mengupdate status disposisi: ' . mysqli_error($conn));
                }
                
                // Add tracking record
                $tracking_sql = "INSERT INTO disposisi_tracking (
                    disposisi_id, user_id, status, keterangan, waktu_tracking, created_at
                ) VALUES (
                    $id,
                    " . intval($_SESSION['user_id']) . ",
                    '" . mysqli_real_escape_string($conn, $status) . "',
                    '" . mysqli_real_escape_string($conn, $keterangan) . "',
                    NOW(),
                    NOW()
                )";
                mysqli_query($conn, $tracking_sql);

                // Update surat_masuk status if disposisi completed
                if ($status == 'selesai') {
                    $update_surat_sql = "UPDATE surat_masuk SET status = 'selesai', updated_at = NOW() WHERE id = " . intval($current_data['surat_masuk_id']);
                    mysqli_query($conn, $update_surat_sql);
                }
                
                // Log activity
                if (function_exists('logActivity')) {
                    logActivity($_SESSION['user_id'], 'UPDATE_DISPOSISI_STATUS', 'disposisi', $id, array(
                        'old_status' => $current_data['status'],
                        'new_status' => $status,
                        'keterangan' => $keterangan
                    ));
                }
                
                echo json_encode(array('success' => true, 'message' => 'Status disposisi berhasil diperbarui'));
                
            } catch (Exception $e) {
                echo json_encode(array('success' => false, 'error' => $e->getMessage()));
            }
            break;
            
        case 'get_tracking_history':
            try {
                $disposisi_id = intval($_POST['disposisi_id']);
                
                $sql = "SELECT dt.*, u.nama, u.jabatan
                        FROM disposisi_tracking dt
                        LEFT JOIN users u ON dt.user_id = u.id
                        WHERE dt.disposisi_id = $disposisi_id
                        ORDER BY dt.waktu_tracking DESC";
                
                $result = mysqli_query($conn, $sql);
                $tracking = array();
                
                while($result && ($row = mysqli_fetch_assoc($result))) {
                    $tracking[] = array(
                        'id' => intval($row['id']),
                        'status' => $row['status'],
                        'keterangan' => $row['keterangan'],
                        'waktu_tracking' => $row['waktu_tracking'],
                        'user_nama' => $row['nama'],
                        'user_jabatan' => $row['jabatan'],
                        'created_at' => $row['created_at']
                    );
                }
                
                echo json_encode(array('success' => true, 'data' => $tracking));
                
            } catch (Exception $e) {
                echo json_encode(array('success' => false, 'error' => $e->getMessage()));
            }
            break;
            
        case 'get_surat_options':
            try {
                $sql = "SELECT id, nomor_surat, dari, perihal, tanggal_surat 
                        FROM surat_masuk 
                        WHERE status IN ('baru', 'disposisi') 
                        ORDER BY tanggal_terima DESC 
                        LIMIT 50";
                
                $result = mysqli_query($conn, $sql);
                $surat_options = array();
                
                while($result && ($row = mysqli_fetch_assoc($result))) {
                    $surat_options[] = array(
                        'id' => intval($row['id']),
                        'nomor_surat' => $row['nomor_surat'],
                        'dari' => $row['dari'],
                        'perihal' => $row['perihal'],
                        'tanggal_surat' => $row['tanggal_surat']
                    );
                }
                
                echo json_encode(array('success' => true, 'data' => $surat_options));
                
            } catch (Exception $e) {
                echo json_encode(array('success' => false, 'error' => $e->getMessage()));
            }
            break;
            
        case 'get_user_options':
            try {
                $sql = "SELECT id, nama, jabatan, level 
                        FROM users 
                        WHERE status = 'aktif' AND id != " . intval($_SESSION['user_id']) . "
                        ORDER BY nama ASC";
                
                $result = mysqli_query($conn, $sql);
                $user_options = array();
                
                while($result && ($row = mysqli_fetch_assoc($result))) {
                    $user_options[] = array(
                        'id' => intval($row['id']),
                        'nama' => $row['nama'],
                        'jabatan' => $row['jabatan'],
                        'level' => $row['level']
                    );
                }
                
                echo json_encode(array('success' => true, 'data' => $user_options));
                
            } catch (Exception $e) {
                echo json_encode(array('success' => false, 'error' => $e->getMessage()));
            }
            break;
    }
    exit;
}

// Get dashboard statistics
$stats_sql = "SELECT 
    COUNT(*) as total_disposisi,
    SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending_count,
    SUM(CASE WHEN status = 'proses' THEN 1 ELSE 0 END) as proses_count,
    SUM(CASE WHEN status = 'selesai' THEN 1 ELSE 0 END) as selesai_count,
    SUM(CASE WHEN kepada_user = " . intval($_SESSION['user_id']) . " THEN 1 ELSE 0 END) as my_disposisi,
    SUM(CASE WHEN dari_user = " . intval($_SESSION['user_id']) . " THEN 1 ELSE 0 END) as sent_disposisi
    FROM disposisi";

$stats_result = mysqli_query($conn, $stats_sql);
$stats = $stats_result ? mysqli_fetch_assoc($stats_result) : array();

// Check if disposisi_tracking table exists, create if not
$table_check = mysqli_query($conn, "SHOW TABLES LIKE 'disposisi_tracking'");
if (!$table_check || mysqli_num_rows($table_check) == 0) {
    $create_tracking_table = "CREATE TABLE IF NOT EXISTS `disposisi_tracking` (
      `id` int(11) NOT NULL AUTO_INCREMENT,
      `disposisi_id` int(11) NOT NULL,
      `user_id` int(11) NOT NULL,
      `status` varchar(50) NOT NULL,
      `keterangan` text,
      `waktu_tracking` datetime NOT NULL,
      `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`),
      KEY `disposisi_id` (`disposisi_id`),
      KEY `user_id` (`user_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8;";
    
    mysqli_query($conn, $create_tracking_table);
}
?>
<!DOCTYPE html>
<html>
<head>
    <title> Disposisi</title>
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
            
            /* Dashboard Specific Colors - MATCHING */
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
            border-left-color: var(--dashboard-primary);
            background: linear-gradient(135deg, rgba(5, 150, 105, 0.08), rgba(5, 150, 105, 0.02));
        }
        .stat-card.success { 
            border-left-color: var(--dashboard-success);
            background: linear-gradient(135deg, rgba(16, 185, 129, 0.08), rgba(16, 185, 129, 0.02));
        }
        .stat-card.warning { 
            border-left-color: var(--dashboard-warning);
            background: linear-gradient(135deg, rgba(245, 158, 11, 0.08), rgba(245, 158, 11, 0.02));
        }
        .stat-card.info { 
            border-left-color: var(--dashboard-info);
            background: linear-gradient(135deg, rgba(59, 130, 246, 0.08), rgba(59, 130, 246, 0.02));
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
            background: linear-gradient(135deg, rgba(16, 185, 129, 0.25), rgba(16, 185, 129, 0.1));
            color: #a7f3d0;
            box-shadow: 0 8px 25px rgba(16, 185, 129, 0.2);
        }
        .stat-icon.warning {
            background: linear-gradient(135deg, rgba(245, 158, 11, 0.25), rgba(245, 158, 11, 0.1));
            color: #fde047;
            box-shadow: 0 8px 25px rgba(245, 158, 11, 0.2);
        }
        .stat-icon.info {
            background: linear-gradient(135deg, rgba(59, 130, 246, 0.25), rgba(59, 130, 246, 0.1));
            color: #bfdbfe;
            box-shadow: 0 8px 25px rgba(59, 130, 246, 0.2);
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
        .disposisi-table {
            background: var(--glass-bg);
            backdrop-filter: blur(25px);
            border-radius: 20px;
            overflow: hidden;
            border: 1px solid var(--glass-border);
        }
        
        .disposisi-table .table {
            margin-bottom: 0;
            color: var(--text-primary);
        }
        
        .disposisi-table .table thead th {
            background: linear-gradient(135deg, rgba(229, 231, 235, 0.15), rgba(229, 231, 235, 0.1));
            border-bottom: 1px solid var(--glass-border);
            color: var(--text-primary);
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.8px;
            font-size: 0.85rem;
            padding: 20px;
        }
        
        .disposisi-table tbody tr {
            background: rgba(229, 231, 235, 0.02);
            border-bottom: 1px solid rgba(229, 231, 235, 0.06);
            transition: all 0.3s ease;
        }
        
        .disposisi-table tbody tr:hover {
            background: rgba(229, 231, 235, 0.08);
            transform: translateX(4px);
        }
        
        .disposisi-table tbody td {
            padding: 18px 20px;
            vertical-align: middle;
            border-bottom: 1px solid rgba(229, 231, 235, 0.06);
        }
        
        /* Status Badges - MATCHING DASHBOARD */
        .status-badge {
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        .status-badge.pending {
            background: rgba(245, 158, 11, 0.2);
            color: #fbbf24;
            border: 1px solid rgba(245, 158, 11, 0.3);
        }
        
        .status-badge.proses {
            background: rgba(59, 130, 246, 0.2);
            color: #60a5fa;
            border: 1px solid rgba(59, 130, 246, 0.3);
        }
        
        .status-badge.selesai {
            background: rgba(16, 185, 129, 0.2);
            color: #6ee7b7;
            border: 1px solid rgba(16, 185, 129, 0.3);
        }
        
        .status-badge.ditolak {
            background: rgba(239, 68, 68, 0.2);
            color: #fca5a5;
            border: 1px solid rgba(239, 68, 68, 0.3);
        }
        
        /* Priority Badges - GREEN THEME */
        .priority-badge {
            padding: 4px 8px;
            border-radius: 12px;
            font-size: 0.7rem;
            font-weight: 600;
            text-transform: uppercase;
        }
        
        .priority-badge.normal {
            background: rgba(5, 150, 105, 0.2);
            color: #6ee7b7;
        }
        
        .priority-badge.medium {
            background: rgba(245, 158, 11, 0.2);
            color: #fde047;
        }
        
        .priority-badge.high {
            background: rgba(239, 68, 68, 0.2);
            color: #fda4af;
        }
        
        .priority-badge.urgent {
            background: rgba(248, 113, 113, 0.2);
            color: #fca5a5;
        }
        
        /* Enhanced Buttons - MATCHING DASHBOARD */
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
        
        /* Tracking Timeline */
        .tracking-timeline {
            position: relative;
            padding-left: 30px;
        }
        
        .tracking-timeline::before {
            content: '';
            position: absolute;
            left: 12px;
            top: 0;
            bottom: 0;
            width: 2px;
            background: linear-gradient(to bottom, var(--dashboard-primary), var(--dashboard-success));
        }
        
        .tracking-item {
            position: relative;
            margin-bottom: 24px;
            background: var(--glass-bg);
            border-radius: 12px;
            padding: 16px;
            border: 1px solid var(--glass-border);
        }
        
        .tracking-item::before {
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
        
        .tracking-time {
            font-size: 0.8rem;
            color: var(--text-muted);
            margin-bottom: 4px;
        }
        
        .tracking-status {
            font-weight: 700;
            color: var(--dashboard-success);
            margin-bottom: 8px;
        }
        
        .tracking-user {
            font-size: 0.85rem;
            color: var(--text-secondary);
            margin-bottom: 4px;
        }
        
        .tracking-note {
            font-size: 0.9rem;
            color: var(--text-primary);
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
            display: inline-block;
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
                        <i class="fas fa-share-alt me-2"></i> Disposisi
                    </h4>
                  
                </div>
                <nav class="nav flex-column">
                    <a class="nav-link" href="dashboard.php">
                        <i class="fas fa-tachometer-alt"></i>Dashboard
                    </a>
                    <a class="nav-link" href="surat_masuk.php">
                        <i class="fas fa-inbox"></i>Surat Masuk
                    </a>
                    <a class="nav-link active" href="disposisi.php">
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
                                <i class="fas fa-share-alt me-3" style="color: var(--dashboard-primary);"></i> Disposisi
                            </h1>
                            <p class="text-secondary mb-0">
                                <i class="fas fa-route me-2" style="color: var(--dashboard-success);"></i>
                                Sistem disposisi dokumen 
                            </p>
                        </div>
                        <div class="col-md-4 text-end">
                            <button class="btn btn-dashboard-primary" onclick="showCreateModal()">
                                <i class="fas fa-plus me-2"></i>Buat Disposisi
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Statistics -->
                <div class="row mb-4">
                    <div class="col-lg-3 col-md-6 mb-3">
                        <div class="stat-card primary p-3 fade-in-up scale-in" style="animation-delay: 0.1s;">
                            <div class="stat-icon primary">
                                <i class="fas fa-share-alt"></i>
                            </div>
                            <div class="stat-number"><?php echo intval($stats['total_disposisi']); ?></div>
                            <div class="stat-label">Total Disposisi</div>
                        </div>
                    </div>
                    <div class="col-lg-3 col-md-6 mb-3">
                        <div class="stat-card warning p-3 fade-in-up scale-in" style="animation-delay: 0.2s;">
                            <div class="stat-icon warning">
                                <i class="fas fa-clock"></i>
                            </div>
                            <div class="stat-number"><?php echo intval($stats['pending_count']); ?></div>
                            <div class="stat-label">Menunggu</div>
                        </div>
                    </div>
                    <div class="col-lg-3 col-md-6 mb-3">
                        <div class="stat-card info p-3 fade-in-up scale-in" style="animation-delay: 0.3s;">
                            <div class="stat-icon info">
                                <i class="fas fa-cogs"></i>
                            </div>
                            <div class="stat-number"><?php echo intval($stats['proses_count']); ?></div>
                            <div class="stat-label">Proses</div>
                        </div>
                    </div>
                    <div class="col-lg-3 col-md-6 mb-3">
                        <div class="stat-card success p-3 fade-in-up scale-in" style="animation-delay: 0.4s;">
                            <div class="stat-icon success">
                                <i class="fas fa-check-circle"></i>
                            </div>
                            <div class="stat-number"><?php echo intval($stats['selesai_count']); ?></div>
                            <div class="stat-label">Selesai</div>
                        </div>
                    </div>
                </div>

                <!-- My Disposisi Summary -->
                <div class="row mb-4">
                    <div class="col-md-6">
                        <div class="premium-card p-4">
                            <h5 class="text-white fw-bold mb-3">
                                <i class="fas fa-inbox me-2" style="color: var(--dashboard-info);"></i>
                                Disposisi Saya
                            </h5>
                            <div class="d-flex align-items-center">
                                <div class="stat-icon info me-3" style="width: 50px; height: 50px; font-size: 1.2rem;">
                                    <i class="fas fa-user-check"></i>
                                </div>
                                <div>
                                    <div class="stat-number" style="font-size: 1.8rem;"><?php echo intval($stats['my_disposisi']); ?></div>
                                    <div class="text-muted">Disposisi yang diterima</div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="premium-card p-4">
                            <h5 class="text-white fw-bold mb-3">
                                <i class="fas fa-paper-plane me-2" style="color: var(--dashboard-success);"></i>
                                Disposisi Terkirim
                            </h5>
                            <div class="d-flex align-items-center">
                                <div class="stat-icon success me-3" style="width: 50px; height: 50px; font-size: 1.2rem;">
                                    <i class="fas fa-share"></i>
                                </div>
                                <div>
                                    <div class="stat-number" style="font-size: 1.8rem;"><?php echo intval($stats['sent_disposisi']); ?></div>
                                    <div class="text-muted">Disposisi yang dikirim</div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Filters -->
                <div class="premium-card p-4 mb-4">
                    <div class="row">
                        <div class="col-md-4 mb-3">
                            <label class="form-label text-white fw-semibold">Cari Disposisi</label>
                            <input type="text" class="form-control form-control-enhanced" id="searchInput" 
                                   placeholder="Cari berdasarkan nomor surat, isi disposisi, atau nama...">
                        </div>
                        <div class="col-md-3 mb-3">
                            <label class="form-label text-white fw-semibold">Filter Status</label>
                            <select class="form-select form-control-enhanced" id="statusFilter">
                                <option value="">Semua Status</option>
                                <option value="pending">Menunggu</option>
                                <option value="proses">Proses</option>
                                <option value="selesai">Selesai</option>
                                <option value="ditolak">Ditolak</option>
                            </select>
                        </div>
                        <div class="col-md-3 mb-3">
                            <label class="form-label text-white fw-semibold">Mode Tampilan</label>
                            <select class="form-select form-control-enhanced" id="viewMode">
                                <option value="all">Semua Disposisi</option>
                                <option value="my">Disposisi Saya</option>
                                <option value="sent">Yang Saya Kirim</option>
                            </select>
                        </div>
                        <div class="col-md-2 mb-3">
                            <label class="form-label text-white fw-semibold">Aksi</label>
                            <div>
                                <button class="btn btn-glass w-100" onclick="refreshDisposisi()">
                                    <i class="fas fa-sync-alt me-1"></i>Segarkan
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Disposisi Table -->
                <div class="disposisi-table">
                    <div class="table-responsive">
                        <table class="table table-hover">
                            <thead>
                                <tr>
                                    <th>Surat & Tanggal</th>
                                    <th>Dari → Kepada</th>
                                    <th>Info Disposisi</th>
                                    <th>Status & Tracking</th>
                                    <th>Aksi</th>
                                </tr>
                            </thead>
                            <tbody id="disposisiTableBody">
                                <!-- Disposisi data will be loaded here -->
                                <tr>
                                    <td colspan="5" class="text-center py-5">
                                        <div class="loading-spinner mb-3"></div>
                                        <p class="text-muted">Memuat data disposisi...</p>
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

    <!-- Create Disposisi Modal -->
    <div class="modal fade" id="disposisiModal" tabindex="-1">
        <div class="modal-dialog modal-xl">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Buat Disposisi Baru</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <form id="disposisiForm">
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label text-white fw-semibold">Pilih Surat *</label>
                                <select class="form-select form-control-enhanced" id="suratMasukId" name="surat_masuk_id" required>
                                    <option value="">Pilih surat masuk...</option>
                                </select>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label text-white fw-semibold">Disposisi Kepada *</label>
                                <select class="form-select form-control-enhanced" id="kepadaUser" name="kepada_user" required>
                                    <option value="">Pilih penerima disposisi...</option>
                                </select>
                            </div>
                            <div class="col-12 mb-3">
                                <label class="form-label text-white fw-semibold">Isi Disposisi *</label>
                                <textarea class="form-control form-control-enhanced" id="isiDisposisi" name="isi_disposisi" rows="4" required
                                          placeholder="Masukkan instruksi atau isi disposisi..."></textarea>
                            </div>
                            <div class="col-md-4 mb-3">
                                <label class="form-label text-white fw-semibold">Jenis Disposisi</label>
                                <select class="form-select form-control-enhanced" id="jenisDisposisi" name="jenis_disposisi">
                                    <option value="arahan">Arahan</option>
                                    <option value="koordinasi">Koordinasi</option>
                                    <option value="tindak_lanjut">Tindak Lanjut</option>
                                    <option value="informasi">Informasi</option>
                                    <option value="persetujuan">Persetujuan</option>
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
                                <label class="form-label text-white fw-semibold">Batas Waktu</label>
                                <input type="datetime-local" class="form-control form-control-enhanced" id="batasWaktu" name="batas_waktu">
                            </div>
                            <div class="col-12 mb-3">
                                <label class="form-label text-white fw-semibold">Keterangan</label>
                                <textarea class="form-control form-control-enhanced" id="keterangan" name="keterangan" rows="3"
                                          placeholder="Keterangan tambahan (opsional)..."></textarea>
                            </div>
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-glass" data-bs-dismiss="modal">Batal</button>
                    <button type="button" class="btn btn-dashboard-primary" onclick="saveDisposisi()">Kirim Disposisi</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Update Status Modal -->
    <div class="modal fade" id="statusModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Update Status Disposisi</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <form id="statusForm">
                        <input type="hidden" id="statusDisposisiId">
                        <div class="mb-3">
                            <label class="form-label text-white fw-semibold">Status Baru *</label>
                            <select class="form-select form-control-enhanced" id="newStatus" required>
                                <option value="">Pilih status...</option>
                                <option value="proses">Sedang Diproses</option>
                                <option value="selesai">Selesai</option>
                                <option value="ditolak">Ditolak</option>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label text-white fw-semibold">Keterangan *</label>
                            <textarea class="form-control form-control-enhanced" id="statusKeterangan" rows="4" required
                                      placeholder="Berikan keterangan tentang status update..."></textarea>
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

    <!-- Tracking History Modal -->
    <div class="modal fade" id="trackingModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Riwayat Tracking Disposisi</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div id="trackingContent">
                        <div class="text-center py-4">
                            <div class="loading-spinner mb-3"></div>
                            <p class="text-muted">Memuat riwayat tracking...</p>
                        </div>
                    </div>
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
        var currentViewMode = 'all';
        var suratOptions = [];
        var userOptions = [];
        var recordsPerPage = 10; // Fixed to 10 records per page

        // Initialize on page load
        document.addEventListener('DOMContentLoaded', function() {
            loadDisposisi();
            loadSuratOptions();
            loadUserOptions();
            setupEventListeners();
            
            // Check for URL parameters
            var urlParams = new URLSearchParams(window.location.search);
            if (urlParams.get('create') === '1' && urlParams.get('surat_id')) {
                var suratId = parseInt(urlParams.get('surat_id'));
                setTimeout(function() {
                    showCreateModal(suratId);
                }, 1000);
            }
        });

        function setupEventListeners() {
            // Search functionality
            document.getElementById('searchInput').addEventListener('input', debounce(function() {
                currentSearch = this.value;
                currentPage = 1; // Reset to first page on search
                loadDisposisi();
            }, 300));

            // Filter functionality
            document.getElementById('statusFilter').addEventListener('change', function() {
                currentStatusFilter = this.value;
                currentPage = 1; // Reset to first page on filter
                loadDisposisi();
            });

            document.getElementById('viewMode').addEventListener('change', function() {
                currentViewMode = this.value;
                currentPage = 1; // Reset to first page on filter
                loadDisposisi();
            });
        }

        function loadDisposisi(page) {
            if (page) currentPage = page;
            
            var xhr = new XMLHttpRequest();
            xhr.open('POST', '', true);
            xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
            
            xhr.onreadystatechange = function() {
                if (xhr.readyState === 4 && xhr.status === 200) {
                    try {
                        var result = JSON.parse(xhr.responseText);
                        if (result.success) {
                            displayDisposisi(result.data);
                            updatePagination(result.pagination);
                        } else {
                            showToast('Error memuat disposisi: ' + result.error, 'error');
                            console.error('Server Error:', result.error);
                        }
                    } catch (error) {
                        showToast('Error memproses data disposisi', 'error');
                        console.error('JSON Parse Error:', error);
                        console.error('Response Text:', xhr.responseText);
                    }
                }
            };
            
            var params = 'action=get_disposisi' +
                        '&page=' + currentPage +
                        '&search=' + encodeURIComponent(currentSearch) +
                        '&status_filter=' + encodeURIComponent(currentStatusFilter);
            
            xhr.send(params);
        }

        function displayDisposisi(disposisiList) {
            var tbody = document.getElementById('disposisiTableBody');
            var html = '';
            
            if (disposisiList.length === 0) {
                html = '<tr><td colspan="5" class="text-center py-5">' +
                    '<i class="fas fa-share-alt fa-4x mb-3" style="opacity: 0.3;"></i>' +
                    '<p class="text-muted">Tidak ada disposisi ditemukan</p></td></tr>';
            } else {
                for (var i = 0; i < disposisiList.length; i++) {
                    var disposisi = disposisiList[i];
                    var isOverdue = disposisi.batas_waktu && new Date(disposisi.batas_waktu) < new Date() && disposisi.status !== 'selesai';
                    
                    // Translate status to Indonesian
                    var statusIndo = '';
                    switch(disposisi.status) {
                        case 'pending': statusIndo = 'Menunggu'; break;
                        case 'proses': statusIndo = 'Proses'; break;
                        case 'selesai': statusIndo = 'Selesai'; break;
                        case 'ditolak': statusIndo = 'Ditolak'; break;
                        default: statusIndo = disposisi.status;
                    }
                    
                    // Translate priority to Indonesian
                    var prioritasIndo = '';
                    switch(disposisi.prioritas) {
                        case 'normal': prioritasIndo = 'Normal'; break;
                        case 'medium': prioritasIndo = 'Sedang'; break;
                        case 'high': prioritasIndo = 'Tinggi'; break;
                        case 'urgent': prioritasIndo = 'Mendesak'; break;
                        default: prioritasIndo = disposisi.prioritas;
                    }
                    
                    html += '<tr' + (isOverdue ? ' style="background: rgba(239, 68, 68, 0.1);"' : '') + '>' +
                        '<td>' +
                            '<div>' +
                                '<div class="fw-bold text-white">' + disposisi.nomor_surat + '</div>' +
                                '<div class="text-muted small">' + formatDate(disposisi.tanggal_surat) + '</div>' +
                                '<div class="text-truncate" style="max-width: 180px;" title="' + disposisi.perihal + '">' + disposisi.perihal + '</div>' +
                                '<div class="text-muted small">Disposisi: ' + formatDate(disposisi.tanggal_disposisi) + '</div>' +
                                (disposisi.batas_waktu ? '<div class="text-warning small"><i class="fas fa-clock"></i> ' + formatDate(disposisi.batas_waktu) + '</div>' : '') +
                            '</div>' +
                        '</td>' +
                        '<td>' +
                            '<div>' +
                                '<div class="fw-semibold text-success small">' +
                                    '<i class="fas fa-user"></i> ' + disposisi.dari_nama +
                                    (disposisi.dari_jabatan ? '<br><small class="text-muted">' + disposisi.dari_jabatan + '</small>' : '') +
                                '</div>' +
                                '<div class="text-center my-2"><i class="fas fa-arrow-down text-primary"></i></div>' +
                                '<div class="fw-semibold text-info small">' +
                                    '<i class="fas fa-user-check"></i> ' + disposisi.kepada_nama +
                                    (disposisi.kepada_jabatan ? '<br><small class="text-muted">' + disposisi.kepada_jabatan + '</small>' : '') +
                                '</div>' +
                            '</div>' +
                        '</td>' +
                        '<td>' +
                            '<div class="text-truncate" style="max-width: 200px;" title="' + disposisi.isi_disposisi + '">' + disposisi.isi_disposisi + '</div>' +
                            '<div class="mt-2">' +
                                '<span class="priority-badge ' + disposisi.prioritas + '">' + prioritasIndo + '</span> ' +
                                '<small class="text-muted">' + disposisi.jenis_disposisi + '</small>' +
                            '</div>' +
                        '</td>' +
                        '<td>' +
                            '<span class="status-badge ' + disposisi.status + '">' + statusIndo + '</span><br>' +
                            '<div class="small mt-2">' +
                                '<div class="text-white">Tracking: <strong>' + disposisi.tracking_count + '</strong></div>' +
                                (disposisi.last_tracking ? '<div class="text-muted">Terakhir: ' + formatDate(disposisi.last_tracking) + '</div>' : '') +
                                (disposisi.current_status ? '<div class="text-info">' + disposisi.current_status + '</div>' : '') +
                                '<button class="btn btn-glass btn-sm mt-1" onclick="viewTracking(' + disposisi.id + ')">' +
                                    '<i class="fas fa-route"></i> Track' +
                                '</button>' +
                            '</div>' +
                        '</td>' +
                        '<td>' +
                            '<div class="btn-group-vertical" role="group">' +
                                ( (<?php echo isset($_SESSION['user_id']) ? $_SESSION['user_id'] : '0'; ?> == disposisi.kepada_user) || (typeof hasPermission !== 'undefined' && hasPermission('admin')) ? 
                                    '<button class="btn btn-glass btn-sm mb-1" onclick="updateStatusModal(' + disposisi.id + ')" title="Update Status">' +
                                        '<i class="fas fa-edit"></i> Status' +
                                    '</button>' : ''
                                ) +
                                '<button class="btn btn-glass btn-sm mb-1" onclick="viewDisposisiDetail(' + disposisi.id + ')" title="Lihat Detail">' +
                                    '<i class="fas fa-eye"></i> Detail' +
                                '</button>' +
                                '<button class="btn btn-glass btn-sm" onclick="viewTracking(' + disposisi.id + ')" title="Lihat Tracking">' +
                                    '<i class="fas fa-route"></i> Track' +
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
                               pagination.showing_to + '</strong> dari <strong>' + pagination.total_records + '</strong> disposisi';
            }
            
            var html = '';
            
            if (pagination.total_pages > 1) {
                // Previous button
                if (pagination.current_page > 1) {
                    html += '<button class="btn btn-glass btn-sm" onclick="loadDisposisi(' + (pagination.current_page - 1) + ')" title="Halaman Sebelumnya">' +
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
                    html += '<button class="btn btn-glass btn-sm" onclick="loadDisposisi(1)">1</button>';
                    if (startPage > 2) {
                        html += '<span class="btn btn-glass btn-sm disabled">...</span>';
                    }
                }
                
                // Page range
                for (var i = startPage; i <= endPage; i++) {
                    var activeClass = i === pagination.current_page ? 'active' : '';
                    html += '<button class="btn btn-glass btn-sm ' + activeClass + '" onclick="loadDisposisi(' + i + ')">' + i + '</button>';
                }
                
                // Last page
                if (endPage < pagination.total_pages) {
                    if (endPage < pagination.total_pages - 1) {
                        html += '<span class="btn btn-glass btn-sm disabled">...</span>';
                    }
                    html += '<button class="btn btn-glass btn-sm" onclick="loadDisposisi(' + pagination.total_pages + ')">' + pagination.total_pages + '</button>';
                }
                
                // Next button
                if (pagination.current_page < pagination.total_pages) {
                    html += '<button class="btn btn-glass btn-sm" onclick="loadDisposisi(' + (pagination.current_page + 1) + ')" title="Halaman Berikutnya">' +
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

        function loadSuratOptions() {
            var xhr = new XMLHttpRequest();
            xhr.open('POST', '', true);
            xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
            
            xhr.onreadystatechange = function() {
                if (xhr.readyState === 4 && xhr.status === 200) {
                    try {
                        var result = JSON.parse(xhr.responseText);
                        if (result.success) {
                            suratOptions = result.data;
                            populateSuratSelect();
                        }
                    } catch (error) {
                        console.error('Error loading surat options:', error);
                    }
                }
            };
            
            xhr.send('action=get_surat_options');
        }

        function loadUserOptions() {
            var xhr = new XMLHttpRequest();
            xhr.open('POST', '', true);
            xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
            
            xhr.onreadystatechange = function() {
                if (xhr.readyState === 4 && xhr.status === 200) {
                    try {
                        var result = JSON.parse(xhr.responseText);
                        if (result.success) {
                            userOptions = result.data;
                            populateUserSelect();
                        }
                    } catch (error) {
                        console.error('Error loading user options:', error);
                    }
                }
            };
            
            xhr.send('action=get_user_options');
        }

        function populateSuratSelect() {
            var select = document.getElementById('suratMasukId');
            var html = '<option value="">Pilih surat masuk...</option>';
            
            for (var i = 0; i < suratOptions.length; i++) {
                var surat = suratOptions[i];
                html += '<option value="' + surat.id + '">' + 
                       surat.nomor_surat + ' - ' + surat.dari + ' (' + formatDate(surat.tanggal_surat) + ')' +
                       '</option>';
            }
            
            select.innerHTML = html;
        }

        function populateUserSelect() {
            var select = document.getElementById('kepadaUser');
            var html = '<option value="">Pilih penerima disposisi...</option>';
            
            for (var i = 0; i < userOptions.length; i++) {
                var user = userOptions[i];
                html += '<option value="' + user.id + '">' + 
                       user.nama + ' (' + user.jabatan + ' - ' + user.level + ')' +
                       '</option>';
            }
            
            select.innerHTML = html;
        }

        function showCreateModal(preselectedSuratId) {
            document.getElementById('disposisiForm').reset();
            
            if (preselectedSuratId) {
                document.getElementById('suratMasukId').value = preselectedSuratId;
            }
            
            new bootstrap.Modal(document.getElementById('disposisiModal')).show();
        }

        function saveDisposisi() {
            var form = document.getElementById('disposisiForm');
            var formData = new FormData(form);
            formData.append('action', 'create_disposisi');
            
            var xhr = new XMLHttpRequest();
            xhr.open('POST', '', true);
            
            xhr.onreadystatechange = function() {
                if (xhr.readyState === 4 && xhr.status === 200) {
                    try {
                        var result = JSON.parse(xhr.responseText);
                        if (result.success) {
                            showToast(result.message, 'success');
                            bootstrap.Modal.getInstance(document.getElementById('disposisiModal')).hide();
                            loadDisposisi(); // Reload current page
                        } else {
                            showToast(result.error, 'error');
                        }
                    } catch (error) {
                        showToast('Error menyimpan disposisi: ' + error.message, 'error');
                        console.error('JSON Parse Error:', error);
                        console.error('Response Text:', xhr.responseText);
                    } 
                } else if (xhr.readyState === 4 && xhr.status !== 200) {
                    showToast('Server error: ' + xhr.status + ' ' + xhr.statusText, 'error');
                    console.error('Server Error:', xhr.status, xhr.statusText, xhr.responseText);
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

        function updateStatusModal(disposisiId) {
            document.getElementById('statusDisposisiId').value = disposisiId;
            document.getElementById('statusForm').reset();
            new bootstrap.Modal(document.getElementById('statusModal')).show();
        }

        function updateStatus() {
            var id = document.getElementById('statusDisposisiId').value;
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
                if (xhr.readyState === 4 && xhr.status === 200) {
                    try {
                        var result = JSON.parse(xhr.responseText);
                        if (result.success) {
                            showToast(result.message, 'success');
                            bootstrap.Modal.getInstance(document.getElementById('statusModal')).hide();
                            loadDisposisi(); // Reload current page
                        } else {
                            showToast(result.error, 'error');
                        }
                    } catch (error) {
                        showToast('Error mengupdate status: ' + error.message, 'error');
                        console.error('JSON Parse Error:', error);
                        console.error('Response Text:', xhr.responseText);
                    }
                } else if (xhr.readyState === 4 && xhr.status !== 200) {
                    showToast('Server error: ' + xhr.status + ' ' + xhr.statusText, 'error');
                    console.error('Server Error:', xhr.status, xhr.statusText, xhr.responseText);
                }
            };
            
            xhr.send('action=update_disposisi_status&id=' + id + '&status=' + encodeURIComponent(status) + '&keterangan=' + encodeURIComponent(keterangan));
        }

        function viewTracking(disposisiId) {
            document.getElementById('trackingContent').innerHTML = 
                '<div class="text-center py-4">' +
                    '<div class="loading-spinner mb-3"></div>' +
                    '<p class="text-muted">Memuat riwayat tracking...</p>' +
                '</div>';
            
            new bootstrap.Modal(document.getElementById('trackingModal')).show();
            
            var xhr = new XMLHttpRequest();
            xhr.open('POST', '', true);
            xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
            
            xhr.onreadystatechange = function() {
                if (xhr.readyState === 4 && xhr.status === 200) {
                    try {
                        var result = JSON.parse(xhr.responseText);
                        if (result.success) {
                            displayTracking(result.data);
                        } else {
                            document.getElementById('trackingContent').innerHTML =
                                '<div class="text-center py-4">' +
                                    '<i class="fas fa-exclamation-triangle fa-3x mb-3" style="opacity: 0.3;"></i>' +
                                    '<p class="text-muted">Error memuat tracking: ' + result.error + '</p>' +
                                '</div>';
                        }
                    } catch (error) {
                        document.getElementById('trackingContent').innerHTML =
                            '<div class="text-center py-4">' +
                                '<i class="fas fa-exclamation-triangle fa-3x mb-3" style="opacity: 0.3;"></i>' +
                                '<p class="text-muted">Error memproses data tracking: ' + error.message + '</p>' +
                            '</div>';
                        console.error('JSON Parse Error:', error);
                        console.error('Response Text:', xhr.responseText);
                    }
                } else if (xhr.readyState === 4 && xhr.status !== 200) {
                    document.getElementById('trackingContent').innerHTML =
                        '<div class="text-center py-4">' +
                            '<i class="fas fa-exclamation-triangle fa-3x mb-3" style="opacity: 0.3;"></i>' +
                            '<p class="text-muted">Server error: ' + xhr.status + ' ' + xhr.statusText + '</p>' +
                        '</div>';
                    console.error('Server Error:', xhr.status, xhr.statusText, xhr.responseText);
                }
            };
            
            xhr.send('action=get_tracking_history&disposisi_id=' + disposisiId);
        }

        function displayTracking(trackingData) {
            var content = document.getElementById('trackingContent');
            var html = '';
            
            if (trackingData.length === 0) {
                html = '<div class="text-center py-4">' +
                    '<i class="fas fa-route fa-3x mb-3" style="opacity: 0.3;"></i>' +
                    '<p class="text-muted">Belum ada riwayat tracking</p>' +
                '</div>';
            } else {
                html = '<div class="tracking-timeline">';
                
                for (var i = 0; i < trackingData.length; i++) {
                    var track = trackingData[i];
                    
                    // Translate status to Indonesian
                    var statusIndo = '';
                    switch(track.status) {
                        case 'dibuat': statusIndo = 'DIBUAT'; break;
                        case 'pending': statusIndo = 'MENUNGGU'; break;
                        case 'proses': statusIndo = 'DIPROSES'; break;
                        case 'selesai': statusIndo = 'SELESAI'; break;
                        case 'ditolak': statusIndo = 'DITOLAK'; break;
                        default: statusIndo = track.status.toUpperCase();
                    }
                    
                    html += '<div class="tracking-item">' +
                        '<div class="tracking-time">' + formatDateTime(track.waktu_tracking) + '</div>' +
                        '<div class="tracking-status">' + statusIndo + '</div>' +
                        '<div class="tracking-user">' + track.user_nama + (track.user_jabatan ? ' (' + track.user_jabatan + ')' : '') + '</div>' +
                        '<div class="tracking-note">' + track.keterangan + '</div>' +
                    '</div>';
                }
                
                html += '</div>';
            }
            
            content.innerHTML = html;
        }

        function viewDisposisiDetail(id) {
            // For now, show tracking - could be expanded to show full details
            viewTracking(id);
        }

        function refreshDisposisi() {
            currentPage = 1;
            currentSearch = '';
            currentStatusFilter = '';
            currentViewMode = 'all';
            
            document.getElementById('searchInput').value = '';
            document.getElementById('statusFilter').value = '';
            document.getElementById('viewMode').value = 'all';
            
            loadDisposisi();
            showToast('Data disposisi telah disegarkan', 'info');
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
