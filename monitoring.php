<?php
session_start();
require_once 'config.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$conn = getConnection();

// Enhanced AJAX handlers for monitoring - PHP 5 Compatible
if (isset($_POST['action'])) {
    header('Content-Type: application/json');
    
    switch($_POST['action']) {
        case 'get_monitoring_stats':
            try {
                $user_id = intval($_SESSION['user_id']);
                $user_level = $_SESSION['level'];
                
                // Kondisi berdasarkan level pengguna
                $user_condition = '';
                if ($user_level == 'petugas' || $user_level == 'pejabat') {
                    $user_condition = " AND (d.kepada_user = $user_id OR d.dari_user = $user_id)";
                }
                
                // Query monitoring statistics
                $monitoring_sql = "SELECT 
                    COUNT(*) as total_disposisi,
                    SUM(CASE WHEN d.status = 'pending' THEN 1 ELSE 0 END) as pending_count,
                    SUM(CASE WHEN d.status = 'proses' THEN 1 ELSE 0 END) as proses_count,
                    SUM(CASE WHEN d.status = 'selesai' THEN 1 ELSE 0 END) as selesai_count,
                    SUM(CASE WHEN d.deadline IS NOT NULL AND CURDATE() > d.deadline AND d.status != 'selesai' THEN 1 ELSE 0 END) as overdue_count,
                    SUM(CASE WHEN d.prioritas = 'tinggi' AND d.status != 'selesai' THEN 1 ELSE 0 END) as high_priority_count,
                    AVG(CASE WHEN d.status = 'selesai' AND d.tanggal_selesai IS NOT NULL 
                        THEN DATEDIFF(d.tanggal_selesai, d.tanggal_disposisi) END) as avg_completion_days
                FROM disposisi d
                WHERE 1=1 $user_condition";
                
                $result = mysqli_query($conn, $monitoring_sql);
                $stats = $result ? mysqli_fetch_assoc($result) : array();
                
                // Performance by month
                $monthly_sql = "SELECT 
                    DATE_FORMAT(d.created_at, '%Y-%m') as bulan,
                    DATE_FORMAT(d.created_at, '%b %Y') as bulan_label,
                    COUNT(*) as total,
                    SUM(CASE WHEN d.status = 'selesai' THEN 1 ELSE 0 END) as selesai,
                    AVG(CASE WHEN d.status = 'selesai' AND d.tanggal_selesai IS NOT NULL 
                        THEN DATEDIFF(d.tanggal_selesai, d.tanggal_disposisi) END) as rata_hari
                FROM disposisi d
                WHERE d.created_at >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH) $user_condition
                GROUP BY DATE_FORMAT(d.created_at, '%Y-%m')
                ORDER BY bulan ASC";
                
                $monthly_result = mysqli_query($conn, $monthly_sql);
                $monthly_data = array();
                while($monthly_result && ($row = mysqli_fetch_assoc($monthly_result))) {
                    $row['tingkat_penyelesaian'] = $row['total'] > 0 ? 
                        round(($row['selesai'] / $row['total']) * 100, 1) : 0;
                    $monthly_data[] = $row;
                }
                $stats['monthly_data'] = $monthly_data;
                
                // Status distribution
                $status_sql = "SELECT 
                    d.status,
                    COUNT(*) as jumlah
                FROM disposisi d
                WHERE 1=1 $user_condition
                GROUP BY d.status
                ORDER BY jumlah DESC";
                
                $status_result = mysqli_query($conn, $status_sql);
                $status_data = array();
                while($status_result && ($row = mysqli_fetch_assoc($status_result))) {
                    $status_data[] = $row;
                }
                $stats['status_data'] = $status_data;
                
                // Priority distribution
                $priority_sql = "SELECT 
                    d.prioritas,
                    COUNT(*) as jumlah,
                    SUM(CASE WHEN d.status = 'selesai' THEN 1 ELSE 0 END) as selesai
                FROM disposisi d
                WHERE 1=1 $user_condition
                GROUP BY d.prioritas
                ORDER BY jumlah DESC";
                
                $priority_result = mysqli_query($conn, $priority_sql);
                $priority_data = array();
                while($priority_result && ($row = mysqli_fetch_assoc($priority_result))) {
                    $row['tingkat_penyelesaian'] = $row['jumlah'] > 0 ? 
                        round(($row['selesai'] / $row['jumlah']) * 100, 1) : 0;
                    $priority_data[] = $row;
                }
                $stats['priority_data'] = $priority_data;
                
                echo json_encode(array('success' => true, 'data' => $stats));
                
            } catch (Exception $e) {
                echo json_encode(array('success' => false, 'error' => $e->getMessage()));
            }
            break;
            
        case 'get_performance_data':
            try {
                $user_level = $_SESSION['level'];
                
                // Performance per user
                $performance_sql = "SELECT 
                    u.nama, u.jabatan, u.level,
                    COUNT(d.id) as total_tugas,
                    SUM(CASE WHEN d.status = 'selesai' THEN 1 ELSE 0 END) as tugas_selesai,
                    SUM(CASE WHEN d.deadline IS NOT NULL AND CURDATE() > d.deadline AND d.status != 'selesai' THEN 1 ELSE 0 END) as tugas_terlambat,
                    AVG(CASE WHEN d.status = 'selesai' AND d.tanggal_selesai IS NOT NULL 
                        THEN DATEDIFF(d.tanggal_selesai, d.tanggal_disposisi) END) as rata_waktu_penyelesaian
                FROM users u
                LEFT JOIN disposisi d ON u.id = d.kepada_user
                WHERE u.status = 'aktif' 
                    AND d.created_at >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
                GROUP BY u.id, u.nama, u.jabatan, u.level
                HAVING total_tugas > 0
                ORDER BY (tugas_selesai * 100.0 / total_tugas) DESC, rata_waktu_penyelesaian ASC";
                
                $performance_result = mysqli_query($conn, $performance_sql);
                $performance_data = array();
                while($performance_result && ($row = mysqli_fetch_assoc($performance_result))) {
                    $row['tingkat_penyelesaian'] = $row['total_tugas'] > 0 ? 
                        round(($row['tugas_selesai'] / $row['total_tugas']) * 100, 1) : 0;
                    $performance_data[] = $row;
                }
                
                echo json_encode(array('success' => true, 'data' => $performance_data));
                
            } catch (Exception $e) {
                echo json_encode(array('success' => false, 'error' => $e->getMessage()));
            }
            break;
            
        case 'get_chart_data':
            try {
                $chart_type = isset($_POST['chart_type']) ? $_POST['chart_type'] : 'monthly_trend';
                $user_id = intval($_SESSION['user_id']);
                $user_level = $_SESSION['level'];
                
                $user_condition = '';
                if ($user_level == 'petugas' || $user_level == 'pejabat') {
                    $user_condition = " AND (d.kepada_user = $user_id OR d.dari_user = $user_id)";
                }
                
                $data = array();
                
                switch($chart_type) {
                    case 'monthly_trend':
                        $sql = "SELECT 
                            DATE_FORMAT(d.created_at, '%b %Y') as bulan,
                            COUNT(*) as total,
                            SUM(CASE WHEN d.status = 'selesai' THEN 1 ELSE 0 END) as selesai
                        FROM disposisi d
                        WHERE d.created_at >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH) $user_condition
                        GROUP BY DATE_FORMAT(d.created_at, '%Y-%m')
                        ORDER BY d.created_at ASC";
                        break;
                        
                    case 'status_distribution':
                        $sql = "SELECT d.status, COUNT(*) as jumlah 
                                FROM disposisi d WHERE 1=1 $user_condition GROUP BY d.status";
                        break;
                        
                    case 'priority_analysis':
                        $sql = "SELECT d.prioritas, COUNT(*) as jumlah 
                                FROM disposisi d WHERE 1=1 $user_condition GROUP BY d.prioritas";
                        break;
                        
                    case 'completion_rate':
                        $sql = "SELECT 
                            DATE_FORMAT(d.created_at, '%b %Y') as bulan,
                            COUNT(*) as total,
                            SUM(CASE WHEN d.status = 'selesai' THEN 1 ELSE 0 END) as selesai,
                            ROUND((SUM(CASE WHEN d.status = 'selesai' THEN 1 ELSE 0 END) / COUNT(*)) * 100, 1) as persentase
                        FROM disposisi d
                        WHERE d.created_at >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH) $user_condition
                        GROUP BY DATE_FORMAT(d.created_at, '%Y-%m')
                        ORDER BY d.created_at ASC";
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
    }
    exit;
}

// Get initial monitoring statistics
$user_condition = '';
if ($_SESSION['level'] == 'petugas' || $_SESSION['level'] == 'pejabat') {
    $user_condition = " AND (d.kepada_user = " . intval($_SESSION['user_id']) . " OR d.dari_user = " . intval($_SESSION['user_id']) . ")";
}

$stats_sql = "SELECT 
    COUNT(*) as total_disposisi,
    SUM(CASE WHEN d.status = 'pending' THEN 1 ELSE 0 END) as pending_count,
    SUM(CASE WHEN d.status = 'proses' THEN 1 ELSE 0 END) as proses_count,
    SUM(CASE WHEN d.status = 'selesai' THEN 1 ELSE 0 END) as selesai_count,
    SUM(CASE WHEN d.deadline IS NOT NULL AND CURDATE() > d.deadline AND d.status != 'selesai' THEN 1 ELSE 0 END) as overdue_count,
    SUM(CASE WHEN d.prioritas = 'tinggi' AND d.status != 'selesai' THEN 1 ELSE 0 END) as high_priority_count
FROM disposisi d
WHERE 1=1 $user_condition";

$stats_result = mysqli_query($conn, $stats_sql);
$monitoring_stats = $stats_result ? mysqli_fetch_assoc($stats_result) : array();

// Calculate completion rate
$completion_rate = $monitoring_stats['total_disposisi'] > 0 ? 
    round(($monitoring_stats['selesai_count'] / $monitoring_stats['total_disposisi']) * 100, 1) : 0;
?>
<!DOCTYPE html>
<html>
<head>
    <title> Monitoring </title>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        /* Ultra Premium Dark Graphite Theme - MATCHING DASHBOARD */
        * { 
            font-family: 'Inter', sans-serif; 
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }
        
        :root {
            /* Premium Dark Graphite Palette - SAME AS DASHBOARD */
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
            
            /* Premium Glass Effects - MATCHING */
            --glass-bg: rgba(229, 231, 235, 0.08);
            --glass-bg-strong: rgba(229, 231, 235, 0.12);
            --glass-border: rgba(229, 231, 235, 0.18);
            --glass-shadow: 0 20px 50px rgba(12, 10, 15, 0.4);
            --glass-shadow-strong: 0 25px 70px rgba(12, 10, 15, 0.5);
            
            /* Premium Text Colors - MATCHING */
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
        
        /* Premium Sidebar - MATCHING DASHBOARD */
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
        
        /* Premium Cards - MATCHING DASHBOARD */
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
        
        /* Statistics Cards - MATCHING DASHBOARD */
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
        .stat-card.danger { 
            border-left-color: var(--dashboard-danger);
            background: linear-gradient(135deg, rgba(239, 68, 68, 0.08), rgba(239, 68, 68, 0.02));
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
        .stat-icon.danger {
            background: linear-gradient(135deg, rgba(239, 68, 68, 0.25), rgba(239, 68, 68, 0.1));
            color: #fca5a5;
            box-shadow: 0 8px 25px rgba(239, 68, 68, 0.2);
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
        
        /* Chart Container - MATCHING DASHBOARD */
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
        
        /* Performance Table */
        .performance-table {
            background: var(--glass-bg);
            backdrop-filter: blur(25px);
            border-radius: 20px;
            overflow: hidden;
            border: 1px solid var(--glass-border);
        }
        
        .performance-table .table {
            margin-bottom: 0;
            color: var(--text-primary);
        }
        
        .performance-table .table thead th {
            background: linear-gradient(135deg, rgba(229, 231, 235, 0.15), rgba(229, 231, 235, 0.1));
            border-bottom: 1px solid var(--glass-border);
            color: var(--text-primary);
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.8px;
            font-size: 0.85rem;
            padding: 20px;
        }
        
        .performance-table tbody tr {
            background: rgba(229, 231, 235, 0.02);
            border-bottom: 1px solid rgba(229, 231, 235, 0.06);
            transition: all 0.3s ease;
        }
        
        .performance-table tbody tr:hover {
            background: rgba(229, 231, 235, 0.08);
            transform: translateX(4px);
        }
        
        .performance-table tbody td {
            padding: 18px 20px;
            vertical-align: middle;
            border-bottom: 1px solid rgba(229, 231, 235, 0.06);
        }
        
        /* Progress Bars */
        .progress-custom {
            height: 8px;
            border-radius: 10px;
            background: rgba(229, 231, 235, 0.1);
            overflow: hidden;
        }
        
        .progress-bar-custom {
            background: linear-gradient(135deg, var(--dashboard-success), var(--dashboard-primary));
            border-radius: 10px;
            height: 100%;
            transition: width 0.6s ease;
        }
        
        /* Loading Animations - MATCHING DASHBOARD */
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
        
        /* Custom Scrollbar - MATCHING DASHBOARD */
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
        
        /* Responsive Design - MATCHING DASHBOARD */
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
            .stat-number { font-size: 2rem; }
            .stat-icon { width: 60px; height: 60px; }
        }
        
        /* Toast Notifications - MATCHING DASHBOARD */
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
                        <i class="fas fa-chart-line me-2"></i>Monitoring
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
                    <a class="nav-link active" href="monitoring.php">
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
                                <i class="fas fa-chart-line me-3" style="color: var(--dashboard-primary);"></i> Monitoring
                            </h1>
                            <p class="text-secondary mb-0">
                                <i class="fas fa-analytics me-2" style="color: var(--dashboard-success);"></i>
                                Pusat analitik dan monitoring
                            </p>
                        </div>
                        <div class="col-md-4 text-end">
                            <button class="btn btn-dashboard-primary" onclick="refreshMonitoring()">
                                <i class="fas fa-sync-alt me-2"></i>Refresh Analytics
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Statistics Cards -->
                <div class="row mb-4">
                    <div class="col-lg-3 col-md-6 mb-3">
                        <div class="stat-card primary p-3 fade-in-up scale-in" style="animation-delay: 0.1s;">
                            <div class="stat-icon primary">
                                <i class="fas fa-tasks"></i>
                            </div>
                            <div class="stat-number"><?php echo intval($monitoring_stats['total_disposisi']); ?></div>
                            <div class="stat-label">Total Disposisi</div>
                        </div>
                    </div>
                    <div class="col-lg-3 col-md-6 mb-3">
                        <div class="stat-card success p-3 fade-in-up scale-in" style="animation-delay: 0.2s;">
                            <div class="stat-icon success">
                                <i class="fas fa-check-circle"></i>
                            </div>
                            <div class="stat-number"><?php echo intval($monitoring_stats['selesai_count']); ?></div>
                            <div class="stat-label">Selesai</div>
                        </div>
                    </div>
                    <div class="col-lg-3 col-md-6 mb-3">
                        <div class="stat-card warning p-3 fade-in-up scale-in" style="animation-delay: 0.3s;">
                            <div class="stat-icon warning">
                                <i class="fas fa-hourglass-half"></i>
                            </div>
                            <div class="stat-number"><?php echo intval($monitoring_stats['proses_count']); ?></div>
                            <div class="stat-label">Dalam Proses</div>
                        </div>
                    </div>
                    <div class="col-lg-3 col-md-6 mb-3">
                        <div class="stat-card danger p-3 fade-in-up scale-in" style="animation-delay: 0.4s;">
                            <div class="stat-icon danger">
                                <i class="fas fa-exclamation-triangle"></i>
                            </div>
                            <div class="stat-number"><?php echo intval($monitoring_stats['overdue_count']); ?></div>
                            <div class="stat-label">Terlambat</div>
                        </div>
                    </div>
                </div>

                <!-- Performance Overview -->
                <div class="row mb-4">
                    <div class="col-md-4">
                        <div class="premium-card p-4">
                            <h5 class="text-white fw-bold mb-3">
                                <i class="fas fa-percentage me-2" style="color: var(--dashboard-success);"></i>
                                Tingkat Penyelesaian
                            </h5>
                            <div class="d-flex align-items-center">
                                <div class="stat-icon success me-3" style="width: 50px; height: 50px; font-size: 1.2rem;">
                                    <i class="fas fa-chart-pie"></i>
                                </div>
                                <div>
                                    <div class="stat-number" style="font-size: 2rem;"><?php echo $completion_rate; ?>%</div>
                                    <div class="text-muted">Success Rate</div>
                                </div>
                            </div>
                            <div class="progress-custom mt-3">
                                <div class="progress-bar-custom" style="width: <?php echo $completion_rate; ?>%"></div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="premium-card p-4">
                            <h5 class="text-white fw-bold mb-3">
                                <i class="fas fa-clock me-2" style="color: var(--dashboard-warning);"></i>
                                Tugas Pending
                            </h5>
                            <div class="d-flex align-items-center">
                                <div class="stat-icon warning me-3" style="width: 50px; height: 50px; font-size: 1.2rem;">
                                    <i class="fas fa-pause-circle"></i>
                                </div>
                                <div>
                                    <div class="stat-number" style="font-size: 2rem;"><?php echo intval($monitoring_stats['pending_count']); ?></div>
                                    <div class="text-muted">Menunggu Proses</div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="premium-card p-4">
                            <h5 class="text-white fw-bold mb-3">
                                <i class="fas fa-flag me-2" style="color: var(--dashboard-danger);"></i>
                                Prioritas Tinggi
                            </h5>
                            <div class="d-flex align-items-center">
                                <div class="stat-icon danger me-3" style="width: 50px; height: 50px; font-size: 1.2rem;">
                                    <i class="fas fa-bolt"></i>
                                </div>
                                <div>
                                    <div class="stat-number" style="font-size: 2rem;"><?php echo intval($monitoring_stats['high_priority_count']); ?></div>
                                    <div class="text-muted">Butuh Perhatian</div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Charts Row -->
                <div class="row">
                    <!-- Main Chart -->
                    <div class="col-lg-8 mb-4">
                        <div class="premium-card p-4">
                            <div class="d-flex justify-content-between align-items-center mb-4">
                                <h5 class="fw-bold text-white mb-0">
                                    <i class="fas fa-chart-area me-2" style="color: var(--dashboard-primary);"></i>
                                    Analitik Performa
                                </h5>
                                <div class="btn-group btn-group-sm">
                                    <input type="radio" class="btn-check" name="chartType" id="monthly" checked onclick="switchChart('monthly_trend')">
                                    <label class="btn btn-glass" for="monthly">Tren Bulanan</label>
                                    
                                    <input type="radio" class="btn-check" name="chartType" id="status" onclick="switchChart('status_distribution')">
                                    <label class="btn btn-glass" for="status">Status</label>
                                    
                                    <input type="radio" class="btn-check" name="chartType" id="completion" onclick="switchChart('completion_rate')">
                                    <label class="btn btn-glass" for="completion">Penyelesaian</label>
                                </div>
                            </div>
                            
                            <div class="chart-container">
                                <canvas id="mainChart" width="400" height="200"></canvas>
                            </div>
                        </div>
                    </div>

                    <!-- Performance Summary -->
                    <div class="col-lg-4 mb-4">
                        <div class="premium-card p-4">
                            <h6 class="fw-bold text-white mb-3">
                                <i class="fas fa-trophy me-2" style="color: var(--dashboard-info);"></i>
                                Top Performers
                            </h6>
                            
                            <div id="topPerformers">
                                <div class="text-center py-4">
                                    <div class="loading-spinner mb-3"></div>
                                    <p class="text-muted">Memuat data performa...</p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Performance Table -->
                <div class="performance-table">
                    <div class="p-4">
                        <h5 class="fw-bold text-white mb-4">
                            <i class="fas fa-users-cog me-2" style="color: var(--dashboard-purple);"></i>
                            Detail Performa Pengguna
                        </h5>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-hover">
                            <thead>
                                <tr>
                                    <th>Pengguna</th>
                                    <th>Total Tugas</th>
                                    <th>Selesai</th>
                                    <th>Terlambat</th>
                                    <th>Tingkat Penyelesaian</th>
                                    <th>Rata-rata Waktu</th>
                                </tr>
                            </thead>
                            <tbody id="performanceTableBody">
                                <tr>
                                    <td colspan="6" class="text-center py-5">
                                        <div class="loading-spinner mb-3"></div>
                                        <p class="text-muted">Memuat data performa pengguna...</p>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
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
        var currentChartType = 'monthly_trend';
        var isRefreshing = false;

        // Initialize monitoring
        document.addEventListener('DOMContentLoaded', function() {
            initializeMonitoring();
            loadChart('monthly_trend');
            loadPerformanceData();
            startAutoRefresh();
        });

        function initializeMonitoring() {
            // Setup refresh functionality
            console.log('Monitoring system initialized');
        }

        function refreshMonitoring() {
            if (isRefreshing) return;
            isRefreshing = true;
            
            var xhr = new XMLHttpRequest();
            xhr.open('POST', '', true);
            xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
            
            xhr.onreadystatechange = function() {
                if (xhr.readyState === 4) {
                    isRefreshing = false;
                    
                    if (xhr.status === 200) {
                        try {
                            var result = JSON.parse(xhr.responseText);
                            if (result.success) {
                                location.reload(); // Simple refresh for monitoring
                                showToast('Data monitoring berhasil disegarkan', 'success');
                            } else {
                                showToast('Error: ' + result.error, 'error');
                            }
                        } catch (error) {
                            showToast('Error memproses data monitoring', 'error');
                        }
                    } else {
                        showToast('Server error: ' + xhr.status, 'error');
                    }
                }
            };
            
            xhr.send('action=get_monitoring_stats');
        }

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

        function getChartConfig(data, chartType) {
            switch(chartType) {
                case 'monthly_trend':
                    return {
                        type: 'line',
                        data: {
                            labels: data.map(function(d) { return d.bulan; }),
                            datasets: [{
                                label: 'Total Disposisi',
                                data: data.map(function(d) { return d.total; }),
                                borderColor: '#059669',
                                backgroundColor: 'rgba(5, 150, 105, 0.1)',
                                tension: 0.4,
                                fill: true
                            }, {
                                label: 'Selesai',
                                data: data.map(function(d) { return d.selesai; }),
                                borderColor: '#10b981',
                                backgroundColor: 'rgba(16, 185, 129, 0.1)',
                                tension: 0.4,
                                fill: true
                            }]
                        },
                        options: getChartOptions('Tren Performa Bulanan')
                    };
                    
                case 'status_distribution':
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
                    
                case 'completion_rate':
                    return {
                        type: 'bar',
                        data: {
                            labels: data.map(function(d) { return d.bulan; }),
                            datasets: [{
                                label: 'Tingkat Penyelesaian (%)',
                                data: data.map(function(d) { return d.persentase; }),
                                backgroundColor: 'rgba(5, 150, 105, 0.8)',
                                borderColor: '#059669',
                                borderWidth: 2
                            }]
                        },
                        options: getChartOptions('Tingkat Penyelesaian per Bulan')
                    };
            }
        }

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

        function switchChart(chartType) {
            loadChart(chartType);
        }

        function loadPerformanceData() {
            var xhr = new XMLHttpRequest();
            xhr.open('POST', '', true);
            xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
            
            xhr.onreadystatechange = function() {
                if (xhr.readyState === 4 && xhr.status === 200) {
                    try {
                        var result = JSON.parse(xhr.responseText);
                        if (result.success) {
                            displayPerformanceData(result.data);
                        }
                    } catch (error) {
                        console.error('Performance data error:', error);
                    }
                }
            };
            
            xhr.send('action=get_performance_data');
        }

        function displayPerformanceData(data) {
            var tbody = document.getElementById('performanceTableBody');
            var topPerformers = document.getElementById('topPerformers');
            var html = '';
            var topHtml = '';
            
            if (data.length === 0) {
                html = '<tr><td colspan="6" class="text-center py-5">' +
                    '<i class="fas fa-chart-line fa-4x mb-3" style="opacity: 0.3;"></i>' +
                    '<p class="text-muted">Tidak ada data performa</p></td></tr>';
                
                topHtml = '<div class="text-center py-4">' +
                    '<i class="fas fa-trophy fa-3x mb-3" style="opacity: 0.3;"></i>' +
                    '<p class="text-muted">Belum ada data</p></div>';
            } else {
                // Table data
                for (var i = 0; i < data.length; i++) {
                    var user = data[i];
                    var completionRate = user.tingkat_penyelesaian;
                    var avgDays = user.rata_waktu_penyelesaian ? parseFloat(user.rata_waktu_penyelesaian).toFixed(1) : '-';
                    
                    html += '<tr>' +
                        '<td>' +
                            '<div class="fw-bold text-white">' + user.nama + '</div>' +
                            '<div class="text-muted small">' + user.jabatan + ' (' + user.level + ')</div>' +
                        '</td>' +
                        '<td><span class="fw-bold">' + user.total_tugas + '</span></td>' +
                        '<td><span class="text-success fw-bold">' + user.tugas_selesai + '</span></td>' +
                        '<td><span class="text-danger fw-bold">' + user.tugas_terlambat + '</span></td>' +
                        '<td>' +
                            '<div class="d-flex align-items-center">' +
                                '<span class="me-2">' + completionRate + '%</span>' +
                                '<div class="progress-custom flex-grow-1">' +
                                    '<div class="progress-bar-custom" style="width: ' + completionRate + '%"></div>' +
                                '</div>' +
                            '</div>' +
                        '</td>' +
                        '<td><span class="fw-bold">' + avgDays + ' hari</span></td>' +
                    '</tr>';
                }
                
                // Top performers (first 5)
                var topUsers = data.slice(0, 5);
                for (var j = 0; j < topUsers.length; j++) {
                    var topUser = topUsers[j];
                    topHtml += '<div class="d-flex align-items-center mb-3 p-2" style="background: rgba(229, 231, 235, 0.05); border-radius: 8px;">' +
                        '<div class="me-3">' +
                            '<div class="stat-icon primary" style="width: 40px; height: 40px; font-size: 1rem;">' +
                                '<span style="font-weight: 900;">' + (j + 1) + '</span>' +
                            '</div>' +
                        '</div>' +
                        '<div class="flex-grow-1">' +
                            '<div class="fw-bold text-white small">' + topUser.nama + '</div>' +
                            '<div class="text-muted" style="font-size: 0.75rem;">' + topUser.jabatan + '</div>' +
                            '<div class="text-success small">' + topUser.tingkat_penyelesaian + '% completion</div>' +
                        '</div>' +
                    '</div>';
                }
            }
            
            tbody.innerHTML = html;
            topPerformers.innerHTML = topHtml;
        }

        function startAutoRefresh() {
            setInterval(function() {
                if (!isRefreshing) {
                    loadChart(currentChartType);
                    loadPerformanceData();
                }
            }, 300000); // 5 minutes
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
