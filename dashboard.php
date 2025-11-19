<?php
session_start();
require_once 'config.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$conn = getConnection();

// Enhanced AJAX handlers - PHP 5 Compatible
if (isset($_POST['action'])) {
    header('Content-Type: application/json');
    
    switch($_POST['action']) {
        case 'get_dashboard_stats':
            try {
                $user_id = intval($_SESSION['user_id']);
                $user_level = $_SESSION['level'];
                
                // Kondisi berdasarkan level pengguna
                $user_condition = '';
                if ($user_level == 'petugas' || $user_level == 'pejabat') {
                    $user_condition = " AND (kepada_user = $user_id OR dari_user = $user_id)";
                }
                
                // PERBAIKAN: Query dengan perhitungan yang tetap, tidak bertambah terus
                $dashboard_sql = "SELECT 
                    (SELECT COUNT(*) FROM surat_masuk WHERE status = 'baru') as surat_baru,
                    (SELECT COUNT(*) FROM surat_masuk WHERE status = 'disposisi') as surat_disposisi,
                    (SELECT COUNT(*) FROM surat_masuk WHERE status = 'selesai') as surat_selesai,
                    (SELECT COUNT(*) FROM surat_keluar WHERE status = 'draft') as surat_draft,
                    (SELECT COUNT(*) FROM surat_keluar WHERE status = 'dikirim') as surat_dikirim,
                    (SELECT COUNT(*) FROM disposisi WHERE status = 'dikirim' $user_condition) as disposisi_tertunda,
                    (SELECT COUNT(*) FROM disposisi WHERE status = 'diproses' $user_condition) as disposisi_proses,
                    (SELECT COUNT(*) FROM disposisi WHERE status = 'selesai' $user_condition) as disposisi_selesai,
                    (SELECT COUNT(*) FROM disposisi WHERE deadline IS NOT NULL AND CURDATE() > deadline AND status != 'selesai' $user_condition) as tugas_terlambat,
                    (SELECT COUNT(*) FROM disposisi WHERE prioritas = 'tinggi' AND status != 'selesai' $user_condition) as tugas_mendesak,
                    (SELECT COUNT(*) FROM notifications WHERE user_id = $user_id AND is_read = 0) as notifikasi_belum_dibaca,
                    (SELECT COUNT(*) FROM activity_log WHERE DATE(created_at) = CURDATE()) as kegiatan_hari_ini,
                    (SELECT COUNT(DISTINCT user_id) FROM activity_log WHERE DATE(created_at) = CURDATE() AND user_id IS NOT NULL) as pengguna_aktif_hari_ini,
                    (SELECT COUNT(*) FROM users WHERE status = 'aktif') as total_pengguna_aktif,
                    (SELECT AVG(DATEDIFF(tanggal_selesai, tanggal_disposisi)) FROM disposisi WHERE status = 'selesai' AND tanggal_selesai IS NOT NULL $user_condition) as rata_hari_penyelesaian";
                
                $result = mysqli_query($conn, $dashboard_sql);
                $stats = $result ? mysqli_fetch_assoc($result) : array();
                
                // Kegiatan terbaru
                $activity_sql = "SELECT al.*, u.nama as nama_pengguna, u.jabatan
                                FROM activity_log al
                                LEFT JOIN users u ON al.user_id = u.id
                                ORDER BY al.created_at DESC 
                                LIMIT 10";
                $activity_result = mysqli_query($conn, $activity_sql);
                $kegiatan_terbaru = array();
                while($activity_result && ($row = mysqli_fetch_assoc($activity_result))) {
                    $kegiatan_terbaru[] = $row;
                }
                $stats['kegiatan_terbaru'] = $kegiatan_terbaru;
                
                // Tren performa bulanan
                $trend_sql = "SELECT 
                    DATE_FORMAT(created_at, '%M %Y') as bulan,
                    COUNT(*) as total,
                    SUM(CASE WHEN status = 'selesai' THEN 1 ELSE 0 END) as selesai
                    FROM disposisi 
                    WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH) $user_condition
                    GROUP BY DATE_FORMAT(created_at, '%Y-%m')
                    ORDER BY created_at DESC 
                    LIMIT 6";
                $trend_result = mysqli_query($conn, $trend_sql);
                $tren_bulanan = array();
                while($trend_result && ($row = mysqli_fetch_assoc($trend_result))) {
                    $row['tingkat_penyelesaian'] = $row['total'] > 0 ? round(($row['selesai'] / $row['total']) * 100, 1) : 0;
                    $tren_bulanan[] = $row;
                }
                $stats['tren_bulanan'] = array_reverse($tren_bulanan);
                
                // Pengguna dengan performa terbaik
                $performer_sql = "SELECT 
                    u.nama, u.jabatan, 
                    COUNT(d.id) as total_tugas,
                    SUM(CASE WHEN d.status = 'selesai' THEN 1 ELSE 0 END) as tugas_selesai,
                    AVG(CASE WHEN d.status = 'selesai' AND d.tanggal_selesai IS NOT NULL 
                        THEN DATEDIFF(d.tanggal_selesai, d.tanggal_disposisi) END) as rata_waktu_penyelesaian
                    FROM users u
                    LEFT JOIN disposisi d ON u.id = d.kepada_user
                    WHERE u.status = 'aktif' 
                        AND d.created_at >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
                    GROUP BY u.id, u.nama, u.jabatan
                    HAVING total_tugas > 0
                    ORDER BY (tugas_selesai * 100.0 / total_tugas) DESC, rata_waktu_penyelesaian ASC
                    LIMIT 5";
                $performer_result = mysqli_query($conn, $performer_sql);
                $pengguna_terbaik = array();
                while($performer_result && ($row = mysqli_fetch_assoc($performer_result))) {
                    $row['tingkat_penyelesaian'] = $row['total_tugas'] > 0 ? 
                        round(($row['tugas_selesai'] / $row['total_tugas']) * 100, 1) : 0;
                    $pengguna_terbaik[] = $row;
                }
                $stats['pengguna_terbaik'] = $pengguna_terbaik;
                
                echo json_encode(array('success' => true, 'data' => $stats));
                
            } catch (Exception $e) {
                echo json_encode(array('success' => false, 'error' => $e->getMessage()));
            }
            break;
            
        case 'get_chart_data':
            try {
                $chart_type = isset($_POST['chart_type']) ? $_POST['chart_type'] : 'ringkasan_bulanan';
                $data = array();
                
                switch($chart_type) {
                    case 'ringkasan_bulanan':
                        $sql = "SELECT 
                            DATE_FORMAT(tanggal_terima, '%b %Y') as bulan,
                            COUNT(*) as surat_masuk,
                            (SELECT COUNT(*) FROM surat_keluar 
                             WHERE DATE_FORMAT(tanggal_surat, '%Y-%m') = DATE_FORMAT(sm.tanggal_terima, '%Y-%m')) as surat_keluar
                            FROM surat_masuk sm
                            WHERE tanggal_terima >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)
                            GROUP BY DATE_FORMAT(tanggal_terima, '%Y-%m')
                            ORDER BY tanggal_terima ASC";
                        break;
                        
                    case 'distribusi_status':
                        $sql = "SELECT status, COUNT(*) as jumlah FROM disposisi GROUP BY status";
                        break;
                        
                    case 'analisis_prioritas':
                        $sql = "SELECT prioritas, COUNT(*) as jumlah 
                                FROM disposisi WHERE status != 'selesai' GROUP BY prioritas";
                        break;
                }
                
                $result = mysqli_query($conn, $sql);
                while($result && ($row = mysqli_fetch_assoc($result))) {
                    $data[] = $row;
                }
                
                echo json_encode(array('success' => true, 'data' => $data));
                
            } catch (Exception $e) {
                echo json_encode(array('success' => false, 'error' => $e->getMessage()));
            }
            break;
            
        case 'mark_notification_read':
            try {
                $notification_id = intval($_POST['notification_id']);
                $user_id = intval($_SESSION['user_id']);
                
                $sql = "UPDATE notifications SET is_read = 1, read_at = NOW() 
                        WHERE id = $notification_id AND user_id = $user_id";
                $result = mysqli_query($conn, $sql);
                
                echo json_encode(array('success' => $result !== false));
                
            } catch (Exception $e) {
                echo json_encode(array('success' => false, 'error' => $e->getMessage()));
            }
            break;
    }
    exit;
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

// Get current user info
$user_sql = "SELECT * FROM users WHERE id = " . intval($_SESSION['user_id']);
$user_result = mysqli_query($conn, $user_sql);
$current_user = mysqli_fetch_assoc($user_result);

// PERBAIKAN: Statistik dashboard yang stabil - tidak bertambah terus
$user_condition = '';
if ($_SESSION['level'] == 'petugas' || $_SESSION['level'] == 'pejabat') {
    $user_condition = " AND (d.kepada_user = " . intval($_SESSION['user_id']) . " OR d.dari_user = " . intval($_SESSION['user_id']) . ")";
}

$stats_sql = "SELECT 
    (SELECT COUNT(*) FROM surat_masuk WHERE status = 'baru') as surat_baru,
    (SELECT COUNT(*) FROM surat_masuk WHERE status = 'disposisi') as surat_disposisi,
    (SELECT COUNT(*) FROM surat_masuk WHERE status = 'selesai') as surat_selesai,
    (SELECT COUNT(*) FROM surat_keluar WHERE status = 'draft') as surat_draft,
    (SELECT COUNT(*) FROM surat_keluar WHERE status = 'dikirim') as surat_dikirim,
    (SELECT COUNT(*) FROM disposisi WHERE status = 'dikirim' $user_condition) as disposisi_tertunda,
    (SELECT COUNT(*) FROM disposisi WHERE status = 'diproses' $user_condition) as disposisi_proses,
    (SELECT COUNT(*) FROM disposisi WHERE status = 'selesai' $user_condition) as disposisi_selesai,
    (SELECT COUNT(*) FROM disposisi WHERE deadline IS NOT NULL AND CURDATE() > deadline AND status != 'selesai' $user_condition) as tugas_terlambat,
    (SELECT COUNT(*) FROM disposisi WHERE prioritas = 'tinggi' AND status != 'selesai' $user_condition) as tugas_mendesak,
    (SELECT COUNT(*) FROM notifications WHERE user_id = " . intval($_SESSION['user_id']) . " AND is_read = 0) as notifikasi_belum_dibaca";

$stats_result = mysqli_query($conn, $stats_sql);
$dashboard_stats = $stats_result ? mysqli_fetch_assoc($stats_result) : array();

// Get recent activities
$activities_sql = "SELECT al.*, u.nama as nama_pengguna, u.jabatan 
                   FROM activity_log al
                   LEFT JOIN users u ON al.user_id = u.id
                   ORDER BY al.created_at DESC 
                   LIMIT 8";
$activities_result = mysqli_query($conn, $activities_sql);
$recent_activities = array();
while($activities_result && ($row = mysqli_fetch_assoc($activities_result))) {
    $recent_activities[] = $row;
}

// Get pending tasks for current user
$tasks_sql = "SELECT d.*, sm.nomor_surat, sm.pengirim, sm.perihal, u.nama as dari_nama,
                DATEDIFF(CURDATE(), d.tanggal_disposisi) as hari_berlalu,
                CASE WHEN d.deadline IS NOT NULL AND CURDATE() > d.deadline THEN 1 ELSE 0 END as terlambat
              FROM disposisi d
              JOIN surat_masuk sm ON d.surat_masuk_id = sm.id
              JOIN users u ON d.dari_user = u.id
              WHERE d.kepada_user = " . intval($_SESSION['user_id']) . "
                AND d.status != 'selesai'
              ORDER BY 
                CASE WHEN d.deadline IS NOT NULL AND CURDATE() > d.deadline THEN 0 ELSE 1 END,
                d.prioritas DESC, d.tanggal_disposisi ASC
              LIMIT 5";
$tasks_result = mysqli_query($conn, $tasks_sql);
$pending_tasks = array();
while($tasks_result && ($row = mysqli_fetch_assoc($tasks_result))) {
    $pending_tasks[] = $row;
}

// Get notifications
$notifications_sql = "SELECT * FROM notifications 
                      WHERE user_id = " . intval($_SESSION['user_id']) . " 
                      ORDER BY created_at DESC 
                      LIMIT 5";
$notifications_result = mysqli_query($conn, $notifications_sql);
$notifications = array();
while($notifications_result && ($row = mysqli_fetch_assoc($notifications_result))) {
    $notifications[] = $row;
}
?>
<!DOCTYPE html>
<html>
<head>
    <title> Sistem Surat </title>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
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
        
        /* Activity Feed */
        .activity-feed {
            max-height: 400px;
            overflow-y: auto;
            padding: 20px;
        }
        
        .activity-item {
            background: var(--glass-bg);
            backdrop-filter: blur(20px);
            border: 1px solid var(--glass-border);
            border-radius: 16px;
            padding: 16px;
            margin-bottom: 12px;
            transition: all 0.3s ease;
            position: relative;
            overflow: hidden;
        }
        
        .activity-item::before {
            content: '';
            position: absolute;
            left: 0;
            top: 0;
            bottom: 0;
            width: 4px;
            background: var(--dashboard-primary);
            border-radius: 2px;
        }
        
        .activity-item:hover {
            transform: translateX(4px);
            background: rgba(229, 231, 235, 0.1);
        }
        
        /* Task Items */
        .task-item {
            background: var(--glass-bg);
            backdrop-filter: blur(20px);
            border: 1px solid var(--glass-border);
            border-radius: 12px;
            padding: 16px;
            margin-bottom: 12px;
            transition: all 0.3s ease;
        }
        
        .task-item:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(12, 10, 15, 0.2);
        }
        
        .task-item.overdue {
            border-left: 4px solid var(--dashboard-danger);
        }
        
        .task-item.high-priority {
            border-left: 4px solid var(--dashboard-warning);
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
        
        /* Chart Container */
        .chart-container {
            background: var(--glass-bg);
            backdrop-filter: blur(25px);
            border: 1px solid var(--glass-border);
            border-radius: 20px;
            padding: 24px;
            box-shadow: var(--glass-shadow);
            position: relative;
            overflow: hidden;
        }
        
        /* Loading Animations */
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
        
        /* Responsive Design */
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
            .dashboard-number { font-size: 2rem; }
            .dashboard-icon { width: 60px; height: 60px; }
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
                        <i class="fas fa-tachometer-alt me-2"></i> Dashboard
                    </h4>
                  
                </div>
                <nav class="nav flex-column">
                    <a class="nav-link active" href="dashboard.php">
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
                    <?php if($_SESSION['level'] == 'admin'): ?>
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
                                <i class="fas fa-tachometer-alt me-3" style="color: var(--dashboard-primary);"></i> Dashboard
                            </h1>
                            <p class="text-secondary mb-0" style="font-size: 1rem;">
                                <i class="fas fa-shield-alt me-2" style="color: var(--dashboard-success);"></i>
                                Selamat datang, <?php echo htmlspecialchars($current_user['nama']); ?> - <?php echo ucfirst($_SESSION['level']); ?>
                            </p>
                        </div>
                        <div class="col-md-4 text-end">
                            <button class="btn btn-dashboard-primary" id="refreshBtn">
                                <i class="fas fa-sync-alt me-2"></i>Segarkan Data
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Dashboard Statistics -->
                <div class="row mb-4">
                    <div class="col-lg-3 col-md-6 mb-3">
                        <div class="dashboard-card primary p-3 fade-in-up scale-in" style="animation-delay: 0.1s;">
                            <div class="dashboard-icon primary">
                                <i class="fas fa-inbox"></i>
                            </div>
                            <div class="dashboard-number" id="suratBaru"><?php echo intval($dashboard_stats['surat_baru']); ?></div>
                            <div class="dashboard-label">Surat Baru</div>
                        </div>
                    </div>
                    <div class="col-lg-3 col-md-6 mb-3">
                        <div class="dashboard-card info p-3 fade-in-up scale-in" style="animation-delay: 0.2s;">
                            <div class="dashboard-icon info">
                                <i class="fas fa-share-alt"></i>
                            </div>
                            <div class="dashboard-number" id="disposisiTertunda"><?php echo intval($dashboard_stats['disposisi_tertunda']); ?></div>
                            <div class="dashboard-label">Disposisi Tertunda</div>
                        </div>
                    </div>
                    <div class="col-lg-3 col-md-6 mb-3">
                        <div class="dashboard-card success p-3 fade-in-up scale-in" style="animation-delay: 0.3s;">
                            <div class="dashboard-icon success">
                                <i class="fas fa-check-circle"></i>
                            </div>
                            <div class="dashboard-number" id="disposisiSelesai"><?php echo intval($dashboard_stats['disposisi_selesai']); ?></div>
                            <div class="dashboard-label">Selesai</div>
                        </div>
                    </div>
                    <div class="col-lg-3 col-md-6 mb-3">
                        <div class="dashboard-card danger p-3 fade-in-up scale-in" style="animation-delay: 0.4s;">
                            <div class="dashboard-icon danger">
                                <i class="fas fa-exclamation-triangle"></i>
                            </div>
                            <div class="dashboard-number" id="tugasTerlambat"><?php echo intval($dashboard_stats['tugas_terlambat']); ?></div>
                            <div class="dashboard-label">Terlambat</div>
                        </div>
                    </div>
                </div>

                <!-- Charts and Analytics Row -->
                <div class="row">
                    <!-- Chart Section -->
                    <div class="col-lg-8 mb-4">
                        <div class="premium-card p-4">
                            <div class="d-flex justify-content-between align-items-center mb-4">
                                <h5 class="fw-bold text-white mb-0">
                                    <i class="fas fa-chart-area me-2" style="color: var(--dashboard-primary);"></i>
                                    Analitik Performa
                                </h5>
                                <div class="btn-group btn-group-sm">
                                    <input type="radio" class="btn-check" name="chartType" id="monthly" checked onclick="switchChart('ringkasan_bulanan')">
                                    <label class="btn btn-glass" for="monthly">Bulanan</label>
                                    
                                    <input type="radio" class="btn-check" name="chartType" id="status" onclick="switchChart('distribusi_status')">
                                    <label class="btn btn-glass" for="status">Status</label>
                                    
                                    <input type="radio" class="btn-check" name="chartType" id="priority" onclick="switchChart('analisis_prioritas')">
                                    <label class="btn btn-glass" for="priority">Prioritas</label>
                                </div>
                            </div>
                            
                            <div class="chart-container">
                                <canvas id="mainChart" width="400" height="200"></canvas>
                            </div>
                        </div>
                    </div>

                    <!-- Recent Activities -->
                    <div class="col-lg-4 mb-4">
                        <div class="premium-card p-4">
                            <h6 class="fw-bold text-white mb-3">
                                <i class="fas fa-stream me-2" style="color: var(--dashboard-info);"></i>
                                Kegiatan Terbaru
                            </h6>
                            
                            <div class="activity-feed" id="activityFeed">
                                <?php if (empty($recent_activities)): ?>
                                    <div class="text-center py-4">
                                        <i class="fas fa-clock fa-3x mb-3" style="opacity: 0.3;"></i>
                                        <p class="text-muted">Tidak ada kegiatan terbaru</p>
                                    </div>
                                <?php else: ?>
                                    <?php foreach($recent_activities as $activity): ?>
                                    <div class="activity-item">
                                        <div class="d-flex align-items-start">
                                            <div class="flex-grow-1">
                                                <div class="fw-semibold text-white small">
                                                    <?php echo htmlspecialchars($activity['nama_pengguna'] ?: 'System'); ?>
                                                    <?php if($activity['jabatan']): ?>
                                                    <span class="text-muted">- <?php echo htmlspecialchars($activity['jabatan']); ?></span>
                                                    <?php endif; ?>
                                                </div>
                                                <div class="text-secondary small">
                                                    <?php echo htmlspecialchars($activity['action']); ?>
                                                    <?php if($activity['table_name']): ?>
                                                    <span class="text-muted">pada <?php echo htmlspecialchars($activity['table_name']); ?></span>
                                                    <?php endif; ?>
                                                </div>
                                                <div class="text-muted" style="font-size: 0.75rem;">
                                                    <i class="fas fa-clock me-1"></i>
                                                    <?php echo timeAgo($activity['created_at']); ?>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Tasks and Notifications Row -->
                <div class="row">
                    <!-- Pending Tasks -->
                    <div class="col-lg-6 mb-4">
                        <div class="premium-card p-4">
                            <h6 class="fw-bold text-white mb-3">
                                <i class="fas fa-tasks me-2" style="color: var(--dashboard-warning);"></i>
                                Tugas Tertunda Saya
                            </h6>
                            
                            <?php if (empty($pending_tasks)): ?>
                                <div class="text-center py-4">
                                    <i class="fas fa-check-circle fa-3x mb-3" style="opacity: 0.3; color: var(--dashboard-success);"></i>
                                    <p class="text-muted">Semua sudah selesai!</p>
                                    <small class="text-muted">Tidak ada tugas tertunda saat ini.</small>
                                </div>
                            <?php else: ?>
                                <?php foreach($pending_tasks as $task): ?>
                                <div class="task-item <?php echo $task['terlambat'] ? 'overdue' : ($task['prioritas'] == 'tinggi' ? 'high-priority' : ''); ?>">
                                    <div class="d-flex justify-content-between align-items-start">
                                        <div class="flex-grow-1">
                                            <h6 class="fw-semibold text-white mb-1">
                                                <?php echo htmlspecialchars($task['nomor_surat']); ?>
                                            </h6>
                                            <p class="text-secondary small mb-2">
                                                <?php echo htmlspecialchars($task['perihal']); ?>
                                            </p>
                                            <div class="small text-muted">
                                                <span>Dari: <?php echo htmlspecialchars($task['dari_nama']); ?></span> | 
                                                <span><?php echo $task['hari_berlalu']; ?> hari yang lalu</span>
                                                <?php if($task['terlambat']): ?>
                                                <span class="badge bg-danger ms-2">Terlambat</span>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                        <div class="ms-3">
                                            <a href="disposisi.php?id=<?php echo $task['id']; ?>" class="btn btn-glass btn-sm">
                                                <i class="fas fa-eye"></i>
                                            </a>
                                        </div>
                                    </div>
                                </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Notifications -->
                    <div class="col-lg-6 mb-4">
                        <div class="premium-card p-4">
                            <h6 class="fw-bold text-white mb-3">
                                <i class="fas fa-bell me-2" style="color: var(--dashboard-purple);"></i>
                                Notifikasi
                                <?php if(intval($dashboard_stats['notifikasi_belum_dibaca']) > 0): ?>
                                <span class="badge bg-danger"><?php echo intval($dashboard_stats['notifikasi_belum_dibaca']); ?></span>
                                <?php endif; ?>
                            </h6>
                            
                            <?php if (empty($notifications)): ?>
                                <div class="text-center py-4">
                                    <i class="fas fa-bell-slash fa-3x mb-3" style="opacity: 0.3;"></i>
                                    <p class="text-muted">Semua sudah terbaca!</p>
                                </div>
                            <?php else: ?>
                                <?php foreach($notifications as $notification): ?>
                                <div class="activity-item <?php echo $notification['is_read'] ? 'read' : 'unread'; ?>">
                                    <div class="d-flex justify-content-between align-items-start">
                                        <div class="flex-grow-1">
                                            <h6 class="fw-semibold text-white mb-1">
                                                <?php echo htmlspecialchars($notification['title']); ?>
                                            </h6>
                                            <p class="text-secondary small mb-2">
                                                <?php echo htmlspecialchars($notification['message']); ?>
                                            </p>
                                            <div class="small text-muted">
                                                <i class="fas fa-clock me-1"></i>
                                                <?php echo timeAgo($notification['created_at']); ?>
                                            </div>
                                        </div>
                                        <?php if(!$notification['is_read']): ?>
                                        <div class="ms-3">
                                            <button class="btn btn-glass btn-sm" onclick="markAsRead(<?php echo $notification['id']; ?>)">
                                                <i class="fas fa-check"></i>
                                            </button>
                                        </div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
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
        var currentChart = null;
        var currentChartType = 'ringkasan_bulanan';
        var isRefreshing = false;

        // Initialize dashboard
        document.addEventListener('DOMContentLoaded', function() {
            initializeDashboard();
            loadChart('ringkasan_bulanan');
            startAutoRefresh();
        });

        // Initialize dashboard components
        function initializeDashboard() {
            // Set up refresh button
            document.getElementById('refreshBtn').addEventListener('click', function() {
                if (!isRefreshing) {
                    refreshDashboard();
                }
            });
        }

        // PERBAIKAN: Refresh dashboard dengan data yang stabil
        function refreshDashboard() {
            if (isRefreshing) return;
            isRefreshing = true;
            
            var refreshBtn = document.getElementById('refreshBtn');
            refreshBtn.innerHTML = '<div class="loading-spinner me-2"></div>Menyegarkan...';
            refreshBtn.disabled = true;
            
            var xhr = new XMLHttpRequest();
            xhr.open('POST', '', true);
            xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
            
            xhr.onreadystatechange = function() {
                if (xhr.readyState === 4) {
                    isRefreshing = false;
                    refreshBtn.innerHTML = '<i class="fas fa-sync-alt me-2"></i>Segarkan Data';
                    refreshBtn.disabled = false;
                    
                    if (xhr.status === 200) {
                        try {
                            var result = JSON.parse(xhr.responseText);
                            if (result.success) {
                                updateDashboardStats(result.data);
                                showToast('Data berhasil disegarkan', 'success');
                            } else {
                                showToast('Error: ' + result.error, 'error');
                            }
                        } catch (error) {
                            console.error('JSON Parse Error:', error);
                            showToast('Error memproses data', 'error');
                        }
                    } else {
                        showToast('Server error: ' + xhr.status, 'error');
                    }
                }
            };
            
            xhr.send('action=get_dashboard_stats');
        }

        // Update dashboard statistics - FIXED to prevent continuous increment
        function updateDashboardStats(data) {
            // Update numbers only if they actually changed
            if (data.surat_baru !== undefined) {
                document.getElementById('suratBaru').textContent = data.surat_baru;
            }
            if (data.disposisi_tertunda !== undefined) {
                document.getElementById('disposisiTertunda').textContent = data.disposisi_tertunda;
            }
            if (data.disposisi_selesai !== undefined) {
                document.getElementById('disposisiSelesai').textContent = data.disposisi_selesai;
            }
            if (data.tugas_terlambat !== undefined) {
                document.getElementById('tugasTerlambat').textContent = data.tugas_terlambat;
            }
        }

        // Load chart data
        function loadChart(chartType) {
            currentChartType = chartType;
            
            var xhr = new XMLHttpRequest();
            xhr.open('POST', '', true);
            xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
            
            xhr.onreadystatechange = function() {
                if (xhr.readyState === 4 && xhr.status === 200) {
                    try {
                        var result = JSON.parse(xhr.responseText);
                        if (result.success) {
                            renderChart(result.data, chartType);
                        }
                    } catch (error) {
                        console.error('Chart data error:', error);
                    }
                }
            };
            
            xhr.send('action=get_chart_data&chart_type=' + chartType);
        }

        // Render chart
        function renderChart(data, chartType) {
            var ctx = document.getElementById('mainChart');
            if (!ctx) return;
            
            // Destroy existing chart
            if (currentChart) {
                currentChart.destroy();
            }
            
            var config = getChartConfig(data, chartType);
            currentChart = new Chart(ctx, config);
        }

        // Get chart configuration
        function getChartConfig(data, chartType) {
            switch(chartType) {
                case 'ringkasan_bulanan':
                    return {
                        type: 'line',
                        data: {
                            labels: data.map(function(d) { return d.bulan; }),
                            datasets: [{
                                label: 'Surat Masuk',
                                data: data.map(function(d) { return d.surat_masuk; }),
                                borderColor: '#059669',
                                backgroundColor: 'rgba(5, 150, 105, 0.1)',
                                tension: 0.4,
                                fill: true
                            }, {
                                label: 'Surat Keluar',
                                data: data.map(function(d) { return d.surat_keluar; }),
                                borderColor: '#10b981',
                                backgroundColor: 'rgba(16, 185, 129, 0.1)',
                                tension: 0.4,
                                fill: true
                            }]
                        },
                        options: getChartOptions('Ringkasan Bulanan')
                    };
                    
                case 'distribusi_status':
                    return {
                        type: 'doughnut',
                        data: {
                            labels: data.map(function(d) { return d.status; }),
                            datasets: [{
                                data: data.map(function(d) { return d.jumlah; }),
                                backgroundColor: [
                                    '#059669', '#10b981', '#f59e0b', '#ef4444', '#8b5cf6'
                                ]
                            }]
                        },
                        options: getChartOptions('Distribusi Status')
                    };
                    
                case 'analisis_prioritas':
                    return {
                        type: 'bar',
                        data: {
                            labels: data.map(function(d) { return d.prioritas; }),
                            datasets: [{
                                label: 'Jumlah',
                                data: data.map(function(d) { return d.jumlah; }),
                                backgroundColor: ['#ef4444', '#f59e0b', '#10b981']
                            }]
                        },
                        options: getChartOptions('Analisis Prioritas')
                    };
            }
        }

        // Chart options
        function getChartOptions(title) {
            return {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    title: {
                        display: true,
                        text: title,
                        color: '#f9fafb',
                        font: { size: 16, weight: 'bold' }
                    },
                    legend: {
                        labels: { color: '#e5e7eb' }
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: { color: '#9ca3af' },
                        grid: { color: 'rgba(229, 231, 235, 0.1)' }
                    },
                    x: {
                        ticks: { color: '#9ca3af' },
                        grid: { color: 'rgba(229, 231, 235, 0.1)' }
                    }
                }
            };
        }

        // Switch chart type
        function switchChart(chartType) {
            loadChart(chartType);
        }

        // Mark notification as read
        function markAsRead(notificationId) {
            var xhr = new XMLHttpRequest();
            xhr.open('POST', '', true);
            xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
            
            xhr.onreadystatechange = function() {
                if (xhr.readyState === 4 && xhr.status === 200) {
                    try {
                        var result = JSON.parse(xhr.responseText);
                        if (result.success) {
                            // Reload the page or update UI
                            location.reload();
                        }
                    } catch (error) {
                        console.error('Mark read error:', error);
                    }
                }
            };
            
            xhr.send('action=mark_notification_read&notification_id=' + notificationId);
        }

        // Auto refresh every 5 minutes
        function startAutoRefresh() {
            setInterval(function() {
                refreshDashboard();
            }, 300000); // 5 minutes
        }

        // Show toast notification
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
