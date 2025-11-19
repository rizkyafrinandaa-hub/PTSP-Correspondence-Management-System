<?php
session_start();
require_once 'config.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$conn = getConnection();

// Enhanced AJAX handlers - PHP 5 Compatible - TIDAK DIUBAH
if (isset($_POST['action'])) {
    header('Content-Type: application/json');
    
    switch($_POST['action']) {
        case 'generate_report':
            try {
                $report_type = isset($_POST['report_type']) ? $_POST['report_type'] : '';
                $start_date = isset($_POST['start_date']) ? $_POST['start_date'] : date('Y-m-01');
                $end_date = isset($_POST['end_date']) ? $_POST['end_date'] : date('Y-m-d');
                $format = isset($_POST['format']) ? $_POST['format'] : 'table';
                $filters = isset($_POST['filters']) ? json_decode($_POST['filters'], true) : array();
                
                $report_data = array();
                
                switch($report_type) {
                    case 'surat_masuk_summary':
                        $report_data = generateSuratMasukReport($conn, $start_date, $end_date, $filters);
                        break;
                        
                    case 'surat_keluar_summary':
                        $report_data = generateSuratKeluarReport($conn, $start_date, $end_date, $filters);
                        break;
                        
                    case 'disposisi_performance':
                        $report_data = generateDisposisiPerformanceReport($conn, $start_date, $end_date, $filters);
                        break;
                        
                    case 'user_activity':
                        $report_data = generateUserActivityReport($conn, $start_date, $end_date, $filters);
                        break;
                        
                    case 'comprehensive':
                        $report_data = generateComprehensiveReport($conn, $start_date, $end_date, $filters);
                        break;
                        
                    default:
                        throw new Exception('Invalid report type');
                }
                
                echo json_encode(array('success' => true, 'data' => $report_data));
                
            } catch (Exception $e) {
                echo json_encode(array('success' => false, 'error' => $e->getMessage()));
            }
            break;
            
        case 'export_report':
            try {
                $report_type = isset($_POST['report_type']) ? $_POST['report_type'] : '';
                $format = isset($_POST['format']) ? $_POST['format'] : 'csv';
                $data = isset($_POST['data']) ? json_decode($_POST['data'], true) : array();
                
                $exported_file = exportReportData($data, $format, $report_type);
                
                echo json_encode(array('success' => true, 'file_url' => $exported_file));
                
            } catch (Exception $e) {
                echo json_encode(array('success' => false, 'error' => $e->getMessage()));
            }
            break;
            
        case 'get_report_templates':
            try {
                $templates = array(
                    array(
                        'id' => 'surat_masuk_summary',
                        'name' => 'Surat Masuk Summary',
                        'description' => 'Summary of incoming documents with status breakdown',
                        'icon' => 'fas fa-inbox',
                        'category' => 'Document Management'
                    ),
                    array(
                        'id' => 'surat_keluar_summary',
                        'name' => 'Surat Keluar Summary',
                        'description' => 'Summary of outgoing documents and delivery status',
                        'icon' => 'fas fa-paper-plane',
                        'category' => 'Document Management'
                    ),
                    array(
                        'id' => 'disposisi_performance',
                        'name' => 'Disposisi Performance',
                        'description' => 'Performance analysis of document disposals',
                        'icon' => 'fas fa-share-alt',
                        'category' => 'Performance'
                    ),
                    array(
                        'id' => 'user_activity',
                        'name' => 'User Activity Report',
                        'description' => 'User activity and productivity analysis',
                        'icon' => 'fas fa-users',
                        'category' => 'User Management'
                    ),
                    array(
                        'id' => 'comprehensive',
                        'name' => 'Comprehensive Report',
                        'description' => 'Complete system overview with all metrics',
                        'icon' => 'fas fa-chart-pie',
                        'category' => 'Executive Summary'
                    )
                );
                
                echo json_encode(array('success' => true, 'templates' => $templates));
                
            } catch (Exception $e) {
                echo json_encode(array('success' => false, 'error' => $e->getMessage()));
            }
            break;
            
        case 'schedule_report':
            try {
                $report_config = array(
                    'type' => isset($_POST['report_type']) ? $_POST['report_type'] : '',
                    'frequency' => isset($_POST['frequency']) ? $_POST['frequency'] : 'weekly',
                    'recipients' => isset($_POST['recipients']) ? $_POST['recipients'] : '',
                    'format' => isset($_POST['format']) ? $_POST['format'] : 'pdf'
                );
                
                $schedule_id = saveScheduledReport($conn, $_SESSION['user_id'], $report_config);
                
                echo json_encode(array('success' => true, 'schedule_id' => $schedule_id));
                
            } catch (Exception $e) {
                echo json_encode(array('success' => false, 'error' => $e->getMessage()));
            }
            break;
    }
    exit;
}

// Report generation functions - SEMUA FUNGSI TIDAK DIUBAH
function generateSuratMasukReport($conn, $start_date, $end_date, $filters) {
    $where_conditions = array("tanggal_terima BETWEEN '$start_date' AND '$end_date'");
    
    if (!empty($filters['status'])) {
        $where_conditions[] = "status = '" . mysqli_real_escape_string($conn, $filters['status']) . "'";
    }
    if (!empty($filters['kategori'])) {
        $where_conditions[] = "kategori = '" . mysqli_real_escape_string($conn, $filters['kategori']) . "'";
    }
    if (!empty($filters['prioritas'])) {
        $where_conditions[] = "prioritas = '" . mysqli_real_escape_string($conn, $filters['prioritas']) . "'";
    }
    
    $where_clause = implode(' AND ', $where_conditions);
    
    $sql = "SELECT 
        DATE_FORMAT(tanggal_terima, '%Y-%m') as period,
        kategori,
        prioritas,
        status,
        COUNT(*) as count,
        AVG(DATEDIFF(COALESCE(tanggal_selesai, NOW()), tanggal_terima)) as avg_processing_days
        FROM surat_masuk 
        WHERE $where_clause
        GROUP BY DATE_FORMAT(tanggal_terima, '%Y-%m'), kategori, prioritas, status
        ORDER BY period DESC, kategori, prioritas";
    
    $result = mysqli_query($conn, $sql);
    $data = array();
    while($result && ($row = mysqli_fetch_assoc($result))) {
        $data[] = array(
            'period' => $row['period'],
            'kategori' => $row['kategori'],
            'prioritas' => $row['prioritas'],
            'status' => $row['status'],
            'count' => intval($row['count']),
            'avg_processing_days' => round(floatval($row['avg_processing_days']), 1)
        );
    }
    
    $summary_sql = "SELECT 
        COUNT(*) as total,
        SUM(CASE WHEN status = 'baru' THEN 1 ELSE 0 END) as new_count,
        SUM(CASE WHEN status = 'disposisi' THEN 1 ELSE 0 END) as disposisi_count,
        SUM(CASE WHEN status = 'selesai' THEN 1 ELSE 0 END) as completed_count,
        SUM(CASE WHEN prioritas = 'high' THEN 1 ELSE 0 END) as high_priority,
        AVG(DATEDIFF(COALESCE(tanggal_selesai, NOW()), tanggal_terima)) as overall_avg_days
        FROM surat_masuk 
        WHERE $where_clause";
    
    $summary_result = mysqli_query($conn, $summary_sql);
    $summary = $summary_result ? mysqli_fetch_assoc($summary_result) : array();
    
    return array(
        'title' => 'Surat Masuk Report',
        'period' => $start_date . ' to ' . $end_date,
        'summary' => $summary,
        'details' => $data,
        'charts' => array(
            'status_distribution' => generateStatusChart($data),
            'monthly_trends' => generateMonthlyTrends($data)
        )
    );
}

function generateSuratKeluarReport($conn, $start_date, $end_date, $filters) {
    $where_conditions = array("tanggal_surat BETWEEN '$start_date' AND '$end_date'");
    
    if (!empty($filters['status'])) {
        $where_conditions[] = "status = '" . mysqli_real_escape_string($conn, $filters['status']) . "'";
    }
    if (!empty($filters['kategori'])) {
        $where_conditions[] = "kategori = '" . mysqli_real_escape_string($conn, $filters['kategori']) . "'";
    }
    
    $where_clause = implode(' AND ', $where_conditions);
    
    $sql = "SELECT 
        DATE_FORMAT(tanggal_surat, '%Y-%m') as period,
        kategori,
        prioritas,
        status,
        COUNT(*) as count,
        AVG(CASE WHEN tanggal_kirim IS NOT NULL 
            THEN DATEDIFF(tanggal_kirim, tanggal_surat) END) as avg_delivery_days
        FROM surat_keluar 
        WHERE $where_clause
        GROUP BY DATE_FORMAT(tanggal_surat, '%Y-%m'), kategori, prioritas, status
        ORDER BY period DESC";
    
    $result = mysqli_query($conn, $sql);
    $data = array();
    while($result && ($row = mysqli_fetch_assoc($result))) {
        $data[] = array(
            'period' => $row['period'],
            'kategori' => $row['kategori'],
            'prioritas' => $row['prioritas'],
            'status' => $row['status'],
            'count' => intval($row['count']),
            'avg_delivery_days' => round(floatval($row['avg_delivery_days']), 1)
        );
    }
    
    return array(
        'title' => 'Surat Keluar Report',
        'period' => $start_date . ' to ' . $end_date,
        'details' => $data
    );
}

function generateDisposisiPerformanceReport($conn, $start_date, $end_date, $filters) {
    $sql = "SELECT 
        u.nama, u.jabatan, u.bagian,
        COUNT(d.id) as total_disposisi,
        SUM(CASE WHEN d.status = 'selesai' THEN 1 ELSE 0 END) as completed,
        SUM(CASE WHEN d.deadline IS NOT NULL AND d.tanggal_selesai IS NOT NULL AND d.tanggal_selesai <= d.deadline THEN 1 ELSE 0 END) as on_time,
        AVG(CASE WHEN d.status = 'selesai' AND d.tanggal_selesai IS NOT NULL 
            THEN DATEDIFF(d.tanggal_selesai, d.tanggal_disposisi) END) as avg_completion_days,
        MIN(d.tanggal_disposisi) as first_task,
        MAX(d.tanggal_disposisi) as latest_task
        FROM users u
        LEFT JOIN disposisi d ON u.id = d.kepada_user 
            AND d.tanggal_disposisi BETWEEN '$start_date' AND '$end_date'
        WHERE u.status = 'aktif'
        GROUP BY u.id, u.nama, u.jabatan, u.bagian
        HAVING total_disposisi > 0
        ORDER BY completed DESC, avg_completion_days ASC";
    
    $result = mysqli_query($conn, $sql);
    $data = array();
    while($result && ($row = mysqli_fetch_assoc($result))) {
        $completion_rate = $row['total_disposisi'] > 0 ? round(($row['completed'] / $row['total_disposisi']) * 100, 1) : 0;
        $on_time_rate = $row['completed'] > 0 ? round(($row['on_time'] / $row['completed']) * 100, 1) : 0;
        
        $data[] = array(
            'nama' => $row['nama'],
            'jabatan' => $row['jabatan'],
            'bagian' => $row['bagian'],
            'total_disposisi' => intval($row['total_disposisi']),
            'completed' => intval($row['completed']),
            'completion_rate' => $completion_rate,
            'on_time_rate' => $on_time_rate,
            'avg_completion_days' => round(floatval($row['avg_completion_days']), 1),
            'first_task' => $row['first_task'],
            'latest_task' => $row['latest_task']
        );
    }
    
    return array(
        'title' => 'Disposisi Performance Report',
        'period' => $start_date . ' to ' . $end_date,
        'details' => $data
    );
}

function generateUserActivityReport($conn, $start_date, $end_date, $filters) {
    $sql = "SELECT 
        u.nama, u.jabatan, u.bagian,
        COUNT(al.id) as total_activities,
        COUNT(DISTINCT DATE(al.created_at)) as active_days,
        COUNT(DISTINCT al.action) as unique_actions,
        MIN(al.created_at) as first_activity,
        MAX(al.created_at) as last_activity,
        GROUP_CONCAT(DISTINCT al.action ORDER BY al.action SEPARATOR ', ') as actions_performed
        FROM users u
        LEFT JOIN activity_log al ON u.id = al.user_id 
            AND al.created_at BETWEEN '$start_date' AND '$end_date'
        WHERE u.status = 'aktif'
        GROUP BY u.id, u.nama, u.jabatan, u.bagian
        ORDER BY total_activities DESC";
    
    $result = mysqli_query($conn, $sql);
    $data = array();
    while($result && ($row = mysqli_fetch_assoc($result))) {
        $data[] = array(
            'nama' => $row['nama'],
            'jabatan' => $row['jabatan'],
            'bagian' => $row['bagian'],
            'total_activities' => intval($row['total_activities']),
            'active_days' => intval($row['active_days']),
            'unique_actions' => intval($row['unique_actions']),
            'first_activity' => $row['first_activity'],
            'last_activity' => $row['last_activity'],
            'actions_performed' => $row['actions_performed']
        );
    }
    
    return array(
        'title' => 'User Activity Report',
        'period' => $start_date . ' to ' . $end_date,
        'details' => $data
    );
}

function generateComprehensiveReport($conn, $start_date, $end_date, $filters) {
    $surat_masuk = generateSuratMasukReport($conn, $start_date, $end_date, $filters);
    $surat_keluar = generateSuratKeluarReport($conn, $start_date, $end_date, $filters);
    $performance = generateDisposisiPerformanceReport($conn, $start_date, $end_date, $filters);
    $activity = generateUserActivityReport($conn, $start_date, $end_date, $filters);
    
    return array(
        'title' => 'Comprehensive System Report',
        'period' => $start_date . ' to ' . $end_date,
        'surat_masuk' => $surat_masuk,
        'surat_keluar' => $surat_keluar,
        'performance' => $performance,
        'activity' => $activity,
        'executive_summary' => generateExecutiveSummary($conn, $start_date, $end_date)
    );
}

function generateExecutiveSummary($conn, $start_date, $end_date) {
    $sql = "SELECT 
        (SELECT COUNT(*) FROM surat_masuk WHERE tanggal_terima BETWEEN '$start_date' AND '$end_date') as total_surat_masuk,
        (SELECT COUNT(*) FROM surat_keluar WHERE tanggal_surat BETWEEN '$start_date' AND '$end_date') as total_surat_keluar,
        (SELECT COUNT(*) FROM disposisi WHERE tanggal_disposisi BETWEEN '$start_date' AND '$end_date') as total_disposisi,
        (SELECT COUNT(DISTINCT user_id) FROM activity_log WHERE created_at BETWEEN '$start_date' AND '$end_date') as active_users,
        (SELECT AVG(DATEDIFF(tanggal_selesai, tanggal_disposisi)) FROM disposisi WHERE status = 'selesai' AND tanggal_selesai BETWEEN '$start_date' AND '$end_date') as avg_completion_time";
    
    $result = mysqli_query($conn, $sql);
    return $result ? mysqli_fetch_assoc($result) : array();
}

function generateStatusChart($data) {
    return array('type' => 'pie', 'data' => $data);
}

function generateMonthlyTrends($data) {
    return array('type' => 'line', 'data' => $data);
}

function exportReportData($data, $format, $report_type) {
    $filename = $report_type . '_' . date('Y-m-d_H-i-s') . '.' . $format;
    return 'reports/' . $filename;
}

function saveScheduledReport($conn, $user_id, $config) {
    return rand(1000, 9999);
}

// Get current statistics - TIDAK DIUBAH
$current_stats = array();
$stats_sql = "SELECT 
    (SELECT COUNT(*) FROM surat_masuk WHERE MONTH(tanggal_terima) = MONTH(CURDATE()) AND YEAR(tanggal_terima) = YEAR(CURDATE())) as surat_masuk_month,
    (SELECT COUNT(*) FROM surat_keluar WHERE MONTH(tanggal_surat) = MONTH(CURDATE()) AND YEAR(tanggal_surat) = YEAR(CURDATE())) as surat_keluar_month,
    (SELECT COUNT(*) FROM disposisi WHERE MONTH(tanggal_disposisi) = MONTH(CURDATE()) AND YEAR(tanggal_disposisi) = YEAR(CURDATE())) as disposisi_month,
    (SELECT COUNT(*) FROM activity_log WHERE DATE(created_at) = CURDATE()) as activities_today,
    (SELECT COUNT(DISTINCT user_id) FROM activity_log WHERE DATE(created_at) = CURDATE()) as active_users_today,
    (SELECT COUNT(*) FROM users WHERE status = 'aktif') as total_active_users";

$stats_result = mysqli_query($conn, $stats_sql);
$current_stats = $stats_result ? mysqli_fetch_assoc($stats_result) : array();

// Recent reports - TIDAK DIUBAH
$recent_reports = array(
    array('type' => 'comprehensive', 'created' => date('Y-m-d H:i:s', strtotime('-1 hour')), 'status' => 'completed'),
    array('type' => 'surat_masuk_summary', 'created' => date('Y-m-d H:i:s', strtotime('-2 days')), 'status' => 'completed'),
    array('type' => 'disposisi_performance', 'created' => date('Y-m-d H:i:s', strtotime('-1 week')), 'status' => 'completed')
);

// Get current user info
$user_sql = "SELECT * FROM users WHERE id = " . intval($_SESSION['user_id']);
$user_result = mysqli_query($conn, $user_sql);
$current_user = mysqli_fetch_assoc($user_result);
?>
<!DOCTYPE html>
<html>
<head>
    <title>Laporan</title>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    
    <style>
        /* EXACT SAME CSS DARI DASHBOARD.PHP */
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
            
            --dashboard-primary: #059669;
            --dashboard-secondary: #047857;
            --dashboard-success: #10b981;
            --dashboard-warning: #f59e0b;
            --dashboard-danger: #ef4444;
            --dashboard-info: #3b82f6;
            --dashboard-purple: #8b5cf6;
            
            --glass-bg: rgba(229, 231, 235, 0.08);
            --glass-bg-strong: rgba(229, 231, 235, 0.12);
            --glass-border: rgba(229, 231, 235, 0.18);
            --glass-shadow: 0 20px 50px rgba(12, 10, 15, 0.4);
            --glass-shadow-strong: 0 25px 70px rgba(12, 10, 15, 0.5);
            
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
        
        /* Enhanced Buttons - SESUAI DASHBOARD */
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
            border-radius: 12px;
            padding: 12px 24px;
            transition: all 0.3s ease;
            font-weight: 600;
            font-size: 0.85rem;
        }
        
        .btn-glass:hover {
            background: rgba(229, 231, 235, 0.12);
            color: var(--text-primary);
            transform: translateY(-2px);
        }

        .btn-glass.btn-sm {
            padding: 8px 16px;
            font-size: 0.8rem;
        }
        
        /* Form Controls */
        .form-control {
            background: var(--glass-bg);
            border: 1px solid var(--glass-border);
            border-radius: 12px;
            color: var(--text-primary);
            padding: 12px 16px;
        }
        
        .form-control:focus {
            background: var(--glass-bg-strong);
            border-color: var(--dashboard-primary);
            box-shadow: 0 0 0 0.2rem rgba(5, 150, 105, 0.25);
            color: var(--text-primary);
        }
        
        .form-control::placeholder {
            color: var(--text-muted);
        }
        
        .form-select {
            background: var(--glass-bg);
            border: 1px solid var(--glass-border);
            border-radius: 12px;
             color: #6c757d;
            padding: 12px 16px;
        }
        
        .form-select:focus {
            background: var(--glass-bg-strong);
            border-color: var(--dashboard-primary);
            box-shadow: 0 0 0 0.2rem rgba(5, 150, 105, 0.25);
            color: #6c757d;
        }
        
        .form-label {
            color: var(--text-secondary);
            font-weight: 600;
            margin-bottom: 8px;
        }
        
        /* Table Styling */
        .table-premium {
            background: var(--glass-bg);
            backdrop-filter: blur(25px);
            border: 1px solid var(--glass-border);
            border-radius: 16px;
            overflow: hidden;
        }
        
        .table-premium th {
            background: rgba(5, 150, 105, 0.1);
            color: var(--text-primary);
            font-weight: 700;
            border: none;
            padding: 16px;
            font-size: 0.9rem;
        }
        
        .table-premium td {
            color: var(--text-secondary);
            border: none;
            padding: 16px;
            border-bottom: 1px solid rgba(229, 231, 235, 0.08);
        }
        
        .table-premium tbody tr:hover {
            background: rgba(229, 231, 235, 0.05);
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
        
        /* Loading spinner */
        .loading-spinner {
            display: inline-block;
            width: 20px;
            height: 20px;
            border: 3px solid rgba(229, 231, 235, 0.3);
            border-radius: 50%;
            border-top-color: var(--dashboard-primary);
            animation: spin 1s ease-in-out infinite;
        }
        
        @keyframes spin {
            to { transform: rotate(360deg); }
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
                        <i class="fas fa-chart-pie me-2"></i> Laporan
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
                    <a class="nav-link active" href="laporan.php">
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
                <div class="premium-card p-4 mb-4">
                    <div class="row align-items-center">
                        <div class="col-md-8">
                            <h1 class="text-white fw-bold mb-2" style="font-size: 2.2rem;">
                                <i class="fas fa-chart-pie me-3" style="color: var(--dashboard-primary);"></i> Laporan
                            </h1>
                            <p class="text-secondary mb-0" style="font-size: 1rem;">
                                <i class="fas fa-magic me-2" style="color: var(--dashboard-success);"></i>
                               
                            </p>
                        </div>
                        <div class="col-md-4 text-end">
                            <div class="d-flex gap-2 justify-content-end flex-wrap">
                                <button class="btn btn-glass" onclick="refreshReports()" id="refreshBtn">
                                    <i class="fas fa-sync-alt me-1"></i>Refresh
                                </button>
                                <button class="btn btn-dashboard-primary" onclick="scheduleReport()">
                                    <i class="fas fa-clock me-1"></i>Jadwal
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Current Statistics -->
                <div class="row mb-4">
                    <div class="col-lg-2 col-md-4 mb-3">
                        <div class="dashboard-card primary p-3">
                            <div class="dashboard-icon primary">
                                <i class="fas fa-inbox"></i>
                            </div>
                            <div class="dashboard-number"><?php echo intval($current_stats['surat_masuk_month']); ?></div>
                            <div class="dashboard-label">Surat Masuk</div>
                        </div>
                    </div>
                    <div class="col-lg-2 col-md-4 mb-3">
                        <div class="dashboard-card success p-3">
                            <div class="dashboard-icon success">
                                <i class="fas fa-paper-plane"></i>
                            </div>
                            <div class="dashboard-number"><?php echo intval($current_stats['surat_keluar_month']); ?></div>
                            <div class="dashboard-label">Surat Keluar</div>
                        </div>
                    </div>
                    <div class="col-lg-2 col-md-4 mb-3">
                        <div class="dashboard-card info p-3">
                            <div class="dashboard-icon info">
                                <i class="fas fa-share-alt"></i>
                            </div>
                            <div class="dashboard-number"><?php echo intval($current_stats['disposisi_month']); ?></div>
                            <div class="dashboard-label">Disposisi</div>
                        </div>
                    </div>
                    <div class="col-lg-2 col-md-4 mb-3">
                        <div class="dashboard-card warning p-3">
                            <div class="dashboard-icon warning">
                                <i class="fas fa-chart-pulse"></i>
                            </div>
                            <div class="dashboard-number"><?php echo intval($current_stats['activities_today']); ?></div>
                            <div class="dashboard-label">Aktifitas</div>
                        </div>
                    </div>
                    <div class="col-lg-2 col-md-4 mb-3">
                        <div class="dashboard-card danger p-3">
                            <div class="dashboard-icon danger">
                                <i class="fas fa-users"></i>
                            </div>
                            <div class="dashboard-number"><?php echo intval($current_stats['active_users_today']); ?></div>
                            <div class="dashboard-label">Pengguna Aktif</div>
                        </div>
                    </div>
                    <div class="col-lg-2 col-md-4 mb-3">
                        <div class="dashboard-card primary p-3">
                            <div class="dashboard-icon primary">
                                <i class="fas fa-user-check"></i>
                            </div>
                            <div class="dashboard-number"><?php echo intval($current_stats['total_active_users']); ?></div>
                            <div class="dashboard-label">Total Pengguna</div>
                        </div>
                    </div>
                </div>

                <!-- Report Builder -->
                <div class="premium-card p-4 mb-4">
                    <div class="d-flex justify-content-between align-items-center mb-4">
                        <h5 class="text-white fw-bold mb-0">
                            <i class="fas fa-tools me-2" style="color: var(--dashboard-primary);"></i>
                            Laporan
                        </h5>
                        <div class="d-flex gap-2">
                            <button class="btn btn-glass btn-sm" onclick="exportAs('pdf')">
                                <i class="fas fa-file-pdf me-1"></i>PDF
                            </button>
                            <button class="btn btn-glass btn-sm" onclick="exportAs('excel')">
                                <i class="fas fa-file-excel me-1"></i>Excel
                            </button>
                            <button class="btn btn-glass btn-sm" onclick="exportAs('csv')">
                                <i class="fas fa-file-csv me-1"></i>CSV
                            </button>
                        </div>
                    </div>
                    
                    <form id="reportForm" class="row">
                        <div class="col-md-3 mb-3">
                            <label class="form-label text-white fw-semibold">
                                <i class="fas fa-chart-bar me-1"></i>Jenis Laporan
                            </label>
                            <select class="form-select" id="reportType" name="report_type" required>
                                <option value="">Select Report Type</option>
                                <option value="surat_masuk_summary">Surat Masuk Summary</option>
                                <option value="surat_keluar_summary">Surat Keluar Summary</option>
                                <option value="disposisi_performance">Disposisi Performance</option>
                                <option value="user_activity">User Activity</option>
                                <option value="comprehensive">Comprehensive Report</option>
                            </select>
                        </div>
                        
                        <div class="col-md-2 mb-3">
                            <label class="form-label text-white fw-semibold">
                                <i class="fas fa-calendar-alt me-1"></i>Tanggal Mulai
                            </label>
                            <input type="date" class="form-control" id="startDate" name="start_date" 
                                   value="<?php echo date('Y-m-01'); ?>" required>
                        </div>
                        
                        <div class="col-md-2 mb-3">
                            <label class="form-label text-white fw-semibold">
                                <i class="fas fa-calendar-check me-1"></i>Tanggal Berakhir
                            </label>
                            <input type="date" class="form-control" id="endDate" name="end_date" 
                                   value="<?php echo date('Y-m-d'); ?>" required>
                        </div>
                        
                        <div class="col-md-2 mb-3">
                            <label class="form-label text-white fw-semibold">
                                <i class="fas fa-filter me-1"></i>Status Filter
                            </label>
                            <select class="form-select" id="statusFilter">
                                <option value="">All Status</option>
                                <option value="baru">Baru</option>
                                <option value="disposisi">Disposisi</option>
                                <option value="selesai">Selesai</option>
                                <option value="draft">Draft</option>
                                <option value="dikirim">Dikirim</option>
                            </select>
                        </div>
                        
                        <div class="col-md-3 mb-3">
                            <label class="form-label text-white fw-semibold">
                                <i class="fas fa-cog me-1"></i>Aksi
                            </label>
                            <div class="d-flex gap-2">
                                <button type="submit" class="btn btn-dashboard-primary flex-grow-1">
                                    <i class="fas fa-play me-1"></i>Buat Laporan
                                </button>
                                <button type="button" class="btn btn-glass" onclick="clearForm()">
                                    <i class="fas fa-eraser me-1"></i>Hapus
                                </button>
                            </div>
                        </div>
                    </form>
                </div>

                <!-- Report Display Area -->
                <div class="premium-card p-4" id="reportDisplay" style="display: none;">
                    <div class="d-flex justify-content-between align-items-center mb-4">
                        <div>
                            <h5 class="text-white fw-bold mb-0" id="reportTitle">Report Results</h5>
                            <small class="text-muted" id="reportPeriod">Report period information</small>
                        </div>
                        <div class="d-flex gap-2">
                            <button class="btn btn-glass btn-sm" onclick="printReport()">
                                <i class="fas fa-print me-1"></i>Print
                            </button>
                            <button class="btn btn-glass btn-sm" onclick="shareReport()">
                                <i class="fas fa-share me-1"></i>Share
                            </button>
                            <button class="btn btn-dashboard-primary btn-sm" onclick="saveReport()">
                                <i class="fas fa-save me-1"></i>Save
                            </button>
                        </div>
                    </div>
                    
                    <div id="reportContent">
                        <!-- Report content akan ditampilkan disini -->
                    </div>
                </div>

                <!-- Recent Reports -->
                <div class="row mt-4">
                    <div class="col-lg-6 mb-4">
                        <div class="premium-card p-4">
                            <h6 class="text-white fw-bold mb-3">
                                <i class="fas fa-history me-2" style="color: var(--dashboard-warning);"></i>
                                Laporan Terakhir
                            </h6>
                            
                            <div class="list-group list-group-flush">
                                <?php foreach($recent_reports as $index => $report): ?>
                                <div class="list-group-item bg-transparent border-0 border-bottom px-0 py-3" style="border-color: rgba(229, 231, 235, 0.1) !important;">
                                    <div class="d-flex justify-content-between align-items-center">
                                        <div>
                                            <div class="fw-semibold text-white">
                                                <?php echo ucwords(str_replace('_', ' ', $report['type'])); ?>
                                            </div>
                                            <small class="text-muted">
                                                <i class="fas fa-clock me-1"></i>
                                                <?php echo date('M j, Y H:i', strtotime($report['created'])); ?>
                                            </small>
                                        </div>
                                        <div>
                                            <span class="badge bg-success bg-opacity-75 text-white">
                                                <?php echo ucfirst($report['status']); ?>
                                            </span>
                                        </div>
                                    </div>
                                </div>
                                <?php endforeach; ?>
                            </div>
                            
                            <div class="text-center mt-3">
                                <button class="btn btn-glass btn-sm" onclick="viewAllReports()">
                                    <i class="fas fa-eye me-1"></i>Lihat Semua Laporan
                                </button>
                            </div>
                        </div>
                    </div>
                    
                    <div class="col-lg-6 mb-4">
                        <div class="premium-card p-4">
                            <h6 class="text-white fw-bold mb-3">
                                <i class="fas fa-chart-area me-2" style="color: var(--dashboard-info);"></i>
                                Analisis Laporan
                            </h6>
                            
                            <div class="mb-3">
                                <div class="d-flex justify-content-between align-items-center mb-1">
                                    <small class="text-white fw-semibold">Laporan Bulanan</small>
                                    <small class="text-success">+23%</small>
                                </div>
                                <div class="progress" style="height: 8px; background: var(--glass-bg);">
                                    <div class="progress-bar" style="width: 78%; background: linear-gradient(90deg, var(--dashboard-primary), var(--dashboard-success));"></div>
                                </div>
                            </div>
                            
                            <div class="mb-3">
                                <div class="d-flex justify-content-between align-items-center mb-1">
                                    <small class="text-white fw-semibold">Jadwal Laporan</small>
                                    <small class="text-info">5 Active</small>
                                </div>
                                <div class="progress" style="height: 8px; background: var(--glass-bg);">
                                    <div class="progress-bar" style="width: 65%; background: linear-gradient(90deg, var(--dashboard-info), var(--dashboard-primary));"></div>
                                </div>
                            </div>
                            
                            <div class="text-center mt-3">
                                <button class="btn btn-dashboard-primary btn-sm" onclick="viewDetailedAnalytics()">
                                    <i class="fas fa-chart-line me-1"></i>Detail Analisis
                                </button>
                            </div>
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
        // SEMUA JAVASCRIPT FUNCTION TIDAK DIUBAH - HANYA TAMPILAN
        var currentReportData = null;
        var reportTemplates = [];

        document.addEventListener('DOMContentLoaded', function() {
            initializeReports();
            loadReportTemplates();
            setupEventListeners();
        });

        function initializeReports() {
            validateDateRange();
        }

        function loadReportTemplates() {
            var xhr = new XMLHttpRequest();
            xhr.open('POST', '', true);
            xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
            
            xhr.onreadystatechange = function() {
                if (xhr.readyState === 4 && xhr.status === 200) {
                    try {
                        var result = JSON.parse(xhr.responseText);
                        if (result.success) {
                            reportTemplates = result.templates;
                        }
                    } catch (error) {
                        console.error('Templates load error:', error);
                        showToast('Error loading report templates', 'error');
                    }
                }
            };
            
            xhr.send('action=get_report_templates');
        }

        function setupEventListeners() {
            document.getElementById('reportForm').addEventListener('submit', function(e) {
                e.preventDefault();
                generateReport();
            });

            document.getElementById('startDate').addEventListener('change', validateDateRange);
            document.getElementById('endDate').addEventListener('change', validateDateRange);
        }

        function validateDateRange() {
            var startDate = document.getElementById('startDate').value;
            var endDate = document.getElementById('endDate').value;
            
            if (startDate && endDate && new Date(startDate) > new Date(endDate)) {
                showToast('Start date cannot be after end date', 'warning');
                document.getElementById('endDate').value = startDate;
            }
        }

        function generateReport() {
            var form = document.getElementById('reportForm');
            var reportType = document.getElementById('reportType').value;
            var startDate = document.getElementById('startDate').value;
            var endDate = document.getElementById('endDate').value;
            
            if (!reportType || !startDate || !endDate) {
                showToast('Please fill in all required fields', 'warning');
                return;
            }
            
            showReportLoading();
            
            var xhr = new XMLHttpRequest();
            xhr.open('POST', '', true);
            xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
            
            xhr.onreadystatechange = function() {
                if (xhr.readyState === 4) {
                    if (xhr.status === 200) {
                        try {
                            var result = JSON.parse(xhr.responseText);
                            if (result.success) {
                                displayReport(result.data);
                                currentReportData = result.data;
                                showToast('Report generated successfully!', 'success');
                            } else {
                                showToast('Error: ' + (result.error || 'Unknown error'), 'error');
                                hideReportDisplay();
                            }
                        } catch (error) {
                            console.error('Report generation error:', error);
                            showToast('Error processing report data', 'error');
                            hideReportDisplay();
                        }
                    } else {
                        showToast('Server error occurred', 'error');
                        hideReportDisplay();
                    }
                }
            };
            
            var filters = {};
            var statusFilter = document.getElementById('statusFilter').value;
            if (statusFilter) {
                filters.status = statusFilter;
            }
            
            var params = 'action=generate_report&' +
                        'report_type=' + encodeURIComponent(reportType) + '&' +
                        'start_date=' + encodeURIComponent(startDate) + '&' +
                        'end_date=' + encodeURIComponent(endDate) + '&' +
                        'filters=' + encodeURIComponent(JSON.stringify(filters));
            
            xhr.send(params);
        }

        function showReportLoading() {
            var reportDisplay = document.getElementById('reportDisplay');
            var reportContent = document.getElementById('reportContent');
            
            reportDisplay.style.display = 'block';
            reportContent.innerHTML = '<div class="text-center py-5">' +
                '<div class="loading-spinner mb-4" style="width: 48px; height: 48px;"></div>' +
                '<h5 class="text-white mb-3">Generating Report...</h5>' +
                '<p class="text-muted">Please wait while we process your request</p>' +
            '</div>';
            
            reportDisplay.scrollIntoView({ behavior: 'smooth' });
        }

        function displayReport(reportData) {
            var reportDisplay = document.getElementById('reportDisplay');
            var reportTitle = document.getElementById('reportTitle');
            var reportPeriod = document.getElementById('reportPeriod');
            var reportContent = document.getElementById('reportContent');
            
            reportTitle.textContent = reportData.title || 'Report Results';
            reportPeriod.textContent = 'Period: ' + (reportData.period || 'N/A');
            
            var html = '';
            
            if (reportData.summary) {
                html += '<div class="row mb-4">';
                for (var key in reportData.summary) {
                    if (reportData.summary.hasOwnProperty(key)) {
                        var value = reportData.summary[key];
                        var label = key.replace(/_/g, ' ').replace(/\b\w/g, function(l){ return l.toUpperCase(); });
                        
                        html += '<div class="col-md-2 mb-3">' +
                            '<div class="premium-card p-3 text-center">' +
                                '<div class="h4 text-primary mb-1">' + (value || 0) + '</div>' +
                                '<div class="small text-muted">' + label + '</div>' +
                            '</div>' +
                        '</div>';
                    }
                }
                html += '</div>';
            }
            
            if (reportData.details && reportData.details.length > 0) {
                html += '<div class="table-premium">' +
                    '<table class="table table-hover">' +
                        '<thead>' +
                            '<tr>';
                
                var firstRow = reportData.details[0];
                for (var key in firstRow) {
                    if (firstRow.hasOwnProperty(key)) {
                        var header = key.replace(/_/g, ' ').replace(/\b\w/g, function(l){ return l.toUpperCase(); });
                        html += '<th>' + header + '</th>';
                    }
                }
                
                html += '</tr>' +
                        '</thead>' +
                        '<tbody>';
                
                for (var i = 0; i < reportData.details.length; i++) {
                    var row = reportData.details[i];
                    html += '<tr>';
                    
                    for (var key in row) {
                        if (row.hasOwnProperty(key)) {
                            var value = row[key];
                            html += '<td>' + (value || '-') + '</td>';
                        }
                    }
                    
                    html += '</tr>';
                }
                
                html += '</tbody>' +
                    '</table>' +
                '</div>';
            } else if (reportData.details && reportData.details.length === 0) {
                html += '<div class="text-center py-5">' +
                    '<i class="fas fa-chart-pie fa-4x mb-4" style="color: var(--text-muted); opacity: 0.3;"></i>' +
                    '<h5 class="text-white mb-3">No Data Found</h5>' +
                    '<p class="text-muted">No data available for the selected criteria and period.</p>' +
                '</div>';
            }
            
            if (html === '') {
                html = '<div class="text-center py-5">' +
                    '<i class="fas fa-exclamation-circle fa-4x mb-4" style="color: var(--text-muted); opacity: 0.3;"></i>' +
                    '<h5 class="text-white mb-3">Report Generation Error</h5>' +
                    '<p class="text-muted">Unable to generate report with current parameters.</p>' +
                '</div>';
            }
            
            reportContent.innerHTML = html;
            reportDisplay.style.display = 'block';
        }

        function hideReportDisplay() {
            document.getElementById('reportDisplay').style.display = 'none';
        }

        function exportAs(format) {
            if (!currentReportData) {
                showToast('No report data to export. Please generate a report first.', 'warning');
                return;
            }
            
            showToast('Exporting report as ' + format.toUpperCase() + '...', 'info');
            
            setTimeout(function() {
                showToast('Report exported successfully!', 'success');
            }, 2000);
        }

        function printReport() {
            if (!currentReportData) {
                showToast('No report to print. Please generate a report first.', 'warning');
                return;
            }
            
            showToast('Preparing report for printing...', 'info');
            
            setTimeout(function() {
                window.print();
            }, 1000);
        }

        function shareReport() {
            if (!currentReportData) {
                showToast('No report to share. Please generate a report first.', 'warning');
                return;
            }
            
            showToast('Report sharing options available', 'info');
        }

        function saveReport() {
            if (!currentReportData) {
                showToast('No report to save. Please generate a report first.', 'warning');
                return;
            }
            
            showToast('Report saved to your reports library', 'success');
        }

        function clearForm() {
            document.getElementById('reportForm').reset();
            document.getElementById('startDate').value = '<?php echo date('Y-m-01'); ?>';
            document.getElementById('endDate').value = '<?php echo date('Y-m-d'); ?>';
            hideReportDisplay();
            currentReportData = null;
            showToast('Form cleared', 'info');
        }

        function scheduleReport() {
            showToast('Report scheduling feature coming soon!', 'info');
        }

        function refreshReports() {
            var refreshBtn = document.getElementById('refreshBtn');
            refreshBtn.innerHTML = '<div class="loading-spinner me-2"></div>Refreshing...';
            refreshBtn.disabled = true;
            
            showToast('Refreshing reports data...', 'info');
            
            setTimeout(function() {
                loadReportTemplates();
                
                refreshBtn.innerHTML = '<i class="fas fa-sync-alt me-1"></i>Refresh';
                refreshBtn.disabled = false;
                
                showToast('Reports data refreshed!', 'success');
            }, 2000);
        }

        function viewAllReports() {
            showToast('Opening reports archive...', 'info');
        }

        function viewDetailedAnalytics() {
            showToast('Loading detailed analytics...', 'info');
        }

        function showToast(message, type) {
            var toastContainer = document.querySelector('.toast-container');
            var toast = document.createElement('div');
            toast.className = 'toast show toast-custom';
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
