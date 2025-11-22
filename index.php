<?php
$host = "localhost";
$user = "root";
$pass = "";
$db = "std";

$conn = new mysqli($host, $user, $pass);
if ($conn->connect_error) die("Connection failed: " . $conn->connect_error);
$conn->set_charset("utf8");
if ($db) $conn->select_db($db);

$pesan = "";
$tipe_pesan = "success";
$action = $_GET['action'] ?? $_POST['action'] ?? 'home';
function getDatabases($conn) {
    $result = $conn->query("SHOW DATABASES");
    $databases = [];
    while ($row = $result->fetch_assoc()) {
        if (!in_array($row['Database'], ['information_schema', 'mysql', 'performance_schema', 'phpmyadmin', 'sys'])) {
            $databases[] = $row['Database'];
        }
    }
    return $databases;
}

function getTables($conn, $database) {
    $result = $conn->query("SHOW TABLES FROM `$database`");
    $tables = [];
    while ($row = $result->fetch_row()) $tables[] = $row[0];
    return $tables;
}

function getTableStructure($conn, $database, $table) {
    $conn->select_db($database);
    $result = $conn->query("DESCRIBE `$table`");
    $columns = [];
    while ($row = $result->fetch_assoc()) $columns[] = $row;
    return $columns;
}

function getTableData($conn, $database, $table) {
    $conn->select_db($database);
    $result = $conn->query("SELECT * FROM `$table`");
    $data = [];
    if ($result && $result->num_rows > 0) {
        while ($row = $result->fetch_assoc()) $data[] = $row;
    }
    return $data;
}

function getForeignKeys($conn, $database, $table) {
    $conn->select_db($database);
    $sql = "SELECT COLUMN_NAME, REFERENCED_TABLE_NAME, REFERENCED_COLUMN_NAME, CONSTRAINT_NAME
            FROM information_schema.KEY_COLUMN_USAGE
            WHERE TABLE_SCHEMA = '$database' AND TABLE_NAME = '$table' AND REFERENCED_TABLE_NAME IS NOT NULL";
    $result = $conn->query($sql);
    $fks = [];
    if ($result) while ($row = $result->fetch_assoc()) $fks[] = $row;
    return $fks;
}

if ($action == 'create_database' && $_SERVER['REQUEST_METHOD'] == 'POST') {
    $db_name = $conn->real_escape_string($_POST['db_name']);
    if ($conn->query("CREATE DATABASE `$db_name`")) {
        $pesan = "Database '$db_name' berhasil dibuat!";
        $db = $db_name;
        $conn->select_db($db);
    } else {
        $pesan = "Error: " . $conn->error;
        $tipe_pesan = "error";
    }
    $action = 'home';
}

if ($action == 'drop_database') {
    $db_name = $_GET['db_name'];
    if ($conn->query("DROP DATABASE `$db_name`")) {
        $pesan = "Database '$db_name' berhasil dihapus!";
        if ($db == $db_name) $db = "";
    } else {
        $pesan = "Error: " . $conn->error;
        $tipe_pesan = "error";
    }
    $action = 'home';
}

if ($action == 'select_db') {
    $db = $_GET['db_name'];
    $conn->select_db($db);
    $action = 'home';
}

if ($action == 'create_table' && $_SERVER['REQUEST_METHOD'] == 'POST') {
    $table_name = $conn->real_escape_string($_POST['table_name']);
    $columns = $_POST['columns'];
    $sql = "CREATE TABLE `$table_name` (id INT AUTO_INCREMENT PRIMARY KEY,";
    foreach ($columns as $col) {
        if (!empty($col['name'])) {
            $col_name = $conn->real_escape_string($col['name']);
            $col_type = $col['type'];
            $col_length = !empty($col['length']) ? "({$col['length']})" : "";
            $col_null = isset($col['null']) ? "NULL" : "NOT NULL";
            $sql .= "`$col_name` $col_type$col_length $col_null,";
        }
    }
    $sql = rtrim($sql, ',') . ") ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
    if ($conn->query($sql)) {
        $pesan = "Tabel '$table_name' berhasil dibuat!";
    } else {
        $pesan = "Error: " . $conn->error;
        $tipe_pesan = "error";
    }
    $action = 'home';
}

if ($action == 'drop_table') {
    $table_name = $_GET['table_name'];
    if ($conn->query("DROP TABLE `$table_name`")) {
        $pesan = "Tabel '$table_name' berhasil dihapus!";
    } else {
        $pesan = "Error: " . $conn->error;
        $tipe_pesan = "error";
    }
    $action = 'home';
}

if ($action == 'set_primary_key' && $_SERVER['REQUEST_METHOD'] == 'POST') {
    $table_name = $_POST['table_name'];
    $column_name = $_POST['column_name'];
    $conn->query("ALTER TABLE `$table_name` MODIFY `id` INT NOT NULL");
    $conn->query("ALTER TABLE `$table_name` DROP PRIMARY KEY");
    if ($conn->query("ALTER TABLE `$table_name` ADD PRIMARY KEY (`$column_name`)")) {
        $pesan = "Primary key berhasil diset ke kolom '$column_name'!";
    } else {
        $pesan = "Error: " . $conn->error;
        $tipe_pesan = "error";
    }
    $action = 'manage_table';
}

if ($action == 'set_foreign_key' && $_SERVER['REQUEST_METHOD'] == 'POST') {
    $table_name = $_POST['table_name'];
    $column_name = $_POST['column_name'];
    $ref_table = $_POST['ref_table'];
    $ref_column = $_POST['ref_column'];
    $constraint_name = "fk_" . $table_name . "_" . $column_name;
    $sql = "ALTER TABLE `$table_name` ADD CONSTRAINT `$constraint_name` FOREIGN KEY (`$column_name`) 
            REFERENCES `$ref_table`(`$ref_column`) ON DELETE CASCADE ON UPDATE CASCADE";
    if ($conn->query($sql)) {
        $pesan = "Foreign key berhasil dibuat!";
    } else {
        $pesan = "Error: " . $conn->error;
        $tipe_pesan = "error";
    }
    $action = 'manage_table';
}

if ($action == 'drop_foreign_key') {
    $table_name = $_GET['table_name'];
    $constraint_name = $_GET['constraint_name'];
    if ($conn->query("ALTER TABLE `$table_name` DROP FOREIGN KEY `$constraint_name`")) {
        $pesan = "Foreign key berhasil dihapus!";
    } else {
        $pesan = "Error: " . $conn->error;
        $tipe_pesan = "error";
    }
    $action = 'manage_table';
}

if ($action == 'insert_data' && $_SERVER['REQUEST_METHOD'] == 'POST') {
    $table_name = $_POST['table_name'];
    unset($_POST['action'], $_POST['table_name']);
    $columns = implode('`, `', array_keys($_POST));
    $values = array_map(function($val) use ($conn) {
        return "'" . $conn->real_escape_string($val) . "'";
    }, array_values($_POST));
    $values = implode(', ', $values);
    $sql = "INSERT INTO `$table_name` (`$columns`) VALUES ($values)";
    if ($conn->query($sql)) {
        $pesan = "Data berhasil ditambahkan!";
        header("Location: ?action=view_table&table_name=$table_name");
        exit;
    } else {
        $pesan = "Error: " . $conn->error;
        $tipe_pesan = "error";
    }
}

if ($action == 'update_data' && $_SERVER['REQUEST_METHOD'] == 'POST') {
    $table_name = $_POST['table_name'];
    $id = $_POST['id'];
    unset($_POST['action'], $_POST['table_name'], $_POST['id']);
    $set_clause = [];
    foreach ($_POST as $col => $val) {
        $set_clause[] = "`$col` = '" . $conn->real_escape_string($val) . "'";
    }
    $set_clause = implode(', ', $set_clause);
    $sql = "UPDATE `$table_name` SET $set_clause WHERE id = '$id'";
    if ($conn->query($sql)) {
        header("Location: ?action=view_table&table_name=$table_name");
        exit;
    } else {
        $pesan = "Error: " . $conn->error;
        $tipe_pesan = "error";
    }
}

if ($action == 'delete_data') {
    $table_name = $_GET['table_name'];
    $id = $_GET['id'];
    if ($conn->query("DELETE FROM `$table_name` WHERE id = '$id'")) {
        header("Location: ?action=view_table&table_name=$table_name");
        exit;
    }
}

$edit_data = null;
if ($action == 'edit_data') {
    $table_name = $_GET['table_name'];
    $id = $_GET['id'];
    $result = $conn->query("SELECT * FROM `$table_name` WHERE id = '$id'");
    $edit_data = $result->fetch_assoc();
}

$databases = getDatabases($conn);
$tables = $db ? getTables($conn, $db) : [];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>CRUD Manager Pro - Lab Informatika</title>
    

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/remixicon@3.5.0/fonts/remixicon.css" rel="stylesheet">
    
    <style>
        :root {
            --primary: #00237D;
            --primary-dark: #001a5c;
            --accent: #FFD700;
            --accent-dark: #FFC107;
            --danger: #dc3545;
            --success: #28a745;
            --warning: #ffc107;
            --gray-50: #f8f9fa;
            --gray-100: #f0f0f0;
            --gray-200: #e8e8e8;
            --gray-600: #666;
            --gray-800: #333;
            --shadow-sm: 0 2px 8px rgba(0,0,0,0.08);
            --shadow-md: 0 4px 16px rgba(0,0,0,0.12);
            --shadow-lg: 0 8px 32px rgba(0,0,0,0.16);
            --radius-sm: 8px;
            --radius-md: 12px;
            --radius-lg: 16px;
        }
        
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
            background: linear-gradient(135deg, #f5f7fa 0%, #c3cfe2 100%);
            color: var(--gray-800);
            line-height: 1.6;
            min-height: 100vh;
        }
        
        
        .app-container {
            display: flex;
            min-height: 100vh;
        }
        
        .sidebar {
            width: 280px;
            background: white;
            border-right: 1px solid var(--gray-200);
            display: flex;
            flex-direction: column;
            position: fixed;
            height: 100vh;
            overflow-y: auto;
            box-shadow: var(--shadow-md);
            z-index: 100;
        }
        
        .sidebar-header {
            padding: 24px 20px;
            border-bottom: 1px solid var(--gray-200);
        }
        
        .logo-section {
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 16px;
        }
        
        .logo-container {
            width: 70px;
            height: 70px;
            background: white;
            border-radius: var(--radius-md);
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 4px 12px rgba(0,35,125,0.2);
            border: 3px solid var(--accent);
            flex-shrink: 0;
        }
        
        .logo-placeholder {
            color: var(--primary);
            font-weight: 900;
            font-size: 9px;
            text-align: center;
            line-height: 1.2;
            letter-spacing: 0.5px;
        }
        
        .brand-text {
            text-align: center;
        }
        
        .brand-text h1 {
            font-size: 18px;
            font-weight: 800;
            color: var(--primary);
            margin-bottom: 2px;
            letter-spacing: -0.5px;
        }
        
        .brand-text .tagline {
            font-size: 11px;
            color: var(--gray-600);
            font-weight: 500;
        }
        
        
        .db-status {
            padding: 16px 20px;
            background: linear-gradient(135deg, rgba(0,35,125,0.05) 0%, rgba(255,215,0,0.05) 100%);
            border-left: 3px solid var(--accent);
            margin: 16px;
            border-radius: var(--radius-sm);
        }
        
        .db-status-label {
            font-size: 11px;
            text-transform: uppercase;
            color: var(--gray-600);
            font-weight: 600;
            letter-spacing: 0.5px;
            margin-bottom: 4px;
        }
        
        .db-status-value {
            font-size: 16px;
            font-weight: 700;
            color: var(--primary);
            display: flex;
            align-items: center;
            gap: 8px;
        }
        
        
        .nav-menu {
            flex: 1;
            padding: 16px;
        }
        
        .nav-item {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 12px 16px;
            margin-bottom: 4px;
            border-radius: var(--radius-sm);
            text-decoration: none;
            color: var(--gray-800);
            font-weight: 600;
            font-size: 14px;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            position: relative;
            overflow: hidden;
        }
        
        .nav-item::before {
            content: '';
            position: absolute;
            left: 0;
            top: 0;
            height: 100%;
            width: 4px;
            background: var(--primary);
            transform: scaleY(0);
            transition: transform 0.3s ease;
        }
        
        .nav-item i {
            font-size: 20px;
            width: 24px;
            transition: transform 0.3s ease;
        }
        
        .nav-item:hover {
            background: rgba(255, 215, 0, 0.1);
            color: var(--primary);
            transform: translateX(4px);
        }
        
        .nav-item:hover i {
            transform: scale(1.1);
        }
        
        .nav-item.active {
            background: linear-gradient(135deg, var(--primary) 0%, #003399 100%);
            color: white;
            box-shadow: 0 4px 12px rgba(0,35,125,0.25);
            transform: translateX(4px);
        }
        
        .nav-item.active::before {
            transform: scaleY(1);
            background: var(--accent);
        }
        
        .nav-item.accent {
            background: linear-gradient(135deg, var(--accent) 0%, var(--accent-dark) 100%);
            color: var(--primary);
            font-weight: 700;
            box-shadow: 0 4px 12px rgba(255,215,0,0.25);
        }
        
        .nav-item.accent::before {
            background: var(--primary);
        }
        
        .nav-item.accent:hover {
            transform: translateX(4px) translateY(-2px);
            box-shadow: 0 6px 16px rgba(255,215,0,0.35);
        }
        
        
        .main-content {
            flex: 1;
            margin-left: 280px;
            padding: 32px;
            max-width: 1400px;
            animation: fadeInUp 0.4s ease;
        }
        
        @keyframes fadeInUp {
            from {
                opacity: 0;
                transform: translateY(20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        
       
        .page-header {
            margin-bottom: 32px;
        }
        
        .page-title {
            font-size: 32px;
            font-weight: 800;
            color: var(--primary);
            margin-bottom: 8px;
            letter-spacing: -1px;
        }
        
        .page-subtitle {
            font-size: 16px;
            color: var(--gray-600);
            font-weight: 400;
        }
        
        
        .alert {
            padding: 16px 20px;
            border-radius: var(--radius-md);
            margin-bottom: 24px;
            display: flex;
            align-items: center;
            gap: 12px;
            font-weight: 500;
            animation: slideIn 0.3s ease;
            box-shadow: var(--shadow-sm);
        }
        
        @keyframes slideIn {
            from { opacity: 0; transform: translateY(-10px); }
            to { opacity: 1; transform: translateY(0); }
        }
        
        .alert i { font-size: 20px; }
        
        .alert-success {
            background: #d4edda;
            color: #155724;
            border-left: 4px solid var(--success);
        }
        
        .alert-error {
            background: #f8d7da;
            color: #721c24;
            border-left: 4px solid var(--danger);
        }
        
        .cards-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(320px, 1fr));
            gap: 24px;
            margin-top: 24px;
        }
        
        .card {
            background: white;
            border-radius: var(--radius-lg);
            padding: 24px;
            box-shadow: var(--shadow-sm);
            border: 1px solid var(--gray-100);
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            position: relative;
            overflow: hidden;
        }
        
        .card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: linear-gradient(90deg, var(--accent) 0%, var(--primary) 100%);
            transform: scaleX(0);
            transition: transform 0.3s ease;
        }
        
        .card:hover {
            transform: translateY(-4px);
            box-shadow: var(--shadow-lg);
            border-color: var(--accent);
        }
        
        .card:hover::before {
            transform: scaleX(1);
        }
        
        .card-header {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 16px;
        }
        
        .card-icon {
            width: 48px;
            height: 48px;
            background: linear-gradient(135deg, rgba(0,35,125,0.1) 0%, rgba(255,215,0,0.1) 100%);
            border-radius: var(--radius-md);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 24px;
            color: var(--primary);
        }
        
        .card-title {
            font-size: 20px;
            font-weight: 700;
            color: var(--primary);
            flex: 1;
        }
        
        .card-meta {
            font-size: 13px;
            color: var(--gray-600);
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 6px;
        }
        
        .card-actions {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
        }
        
        /* Buttons */
        .btn {
            padding: 10px 20px;
            border: none;
            border-radius: var(--radius-sm);
            font-weight: 600;
            font-size: 14px;
            cursor: pointer;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: all 0.2s ease;
            font-family: inherit;
        }
        
        .btn i { font-size: 16px; }
        
        .btn:hover {
            transform: translateY(-2px);
            box-shadow: var(--shadow-md);
        }
        
        .btn-primary {
            background: linear-gradient(135deg, var(--primary) 0%, #003399 100%);
            color: white;
        }
        
        .btn-accent {
            background: linear-gradient(135deg, var(--accent) 0%, var(--accent-dark) 100%);
            color: var(--primary);
            font-weight: 700;
        }
        
        .btn-danger {
            background: var(--danger);
            color: white;
        }
        
        .btn-secondary {
            background: var(--gray-50);
            color: var(--gray-800);
            border: 1px solid var(--gray-200);
        }
        
        .btn-sm {
            padding: 8px 16px;
            font-size: 13px;
        }
        
        /* Table */
        table {
            width: 100%;
            background: white;
            border-radius: var(--radius-lg);
            overflow: hidden;
            box-shadow: var(--shadow-sm);
            border-collapse: separate;
            border-spacing: 0;
            margin-top: 24px;
        }
        
        th, td {
            padding: 16px;
            text-align: left;
        }
        
        th {
            background: linear-gradient(135deg, var(--primary) 0%, #003399 100%);
            color: white;
            font-weight: 700;
            font-size: 12px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        tbody tr {
            border-bottom: 1px solid var(--gray-100);
            transition: all 0.2s ease;
        }
        
        tbody tr:hover {
            background: var(--gray-50);
        }
        
        /* Form */
        .form-container {
            background: white;
            padding: 32px;
            border-radius: var(--radius-lg);
            box-shadow: var(--shadow-sm);
            margin-top: 24px;
        }
        
        .form-group {
            margin-bottom: 24px;
        }
        
        label {
            display: block;
            font-weight: 600;
            color: var(--gray-800);
            margin-bottom: 8px;
            font-size: 14px;
        }
        
        input, select, textarea {
            width: 100%;
            padding: 12px 16px;
            border: 2px solid var(--gray-200);
            border-radius: var(--radius-sm);
            font-size: 14px;
            font-family: inherit;
            transition: all 0.2s ease;
            background: white;
        }
        
        input:focus, select:focus, textarea:focus {
            outline: none;
            border-color: var(--accent);
            box-shadow: 0 0 0 4px rgba(255,215,0,0.1);
        }
        
        /* Tabs */
        .tabs {
            display: flex;
            gap: 8px;
            background: var(--gray-50);
            padding: 6px;
            border-radius: var(--radius-md);
            margin-bottom: 24px;
        }
        
        .tab {
            flex: 1;
            padding: 12px 24px;
            border: none;
            background: none;
            border-radius: var(--radius-sm);
            font-weight: 600;
            font-size: 14px;
            cursor: pointer;
            color: var(--gray-600);
            transition: all 0.2s ease;
            font-family: inherit;
        }
        
        .tab:hover {
            background: white;
            color: var(--primary);
        }
        
        .tab.active {
            background: white;
            color: var(--primary);
            box-shadow: var(--shadow-sm);
        }
        
        /* Badge */
        .badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 4px 10px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        .badge-pk {
            background: var(--accent);
            color: var(--primary);
        }
        
        .badge-fk {
            background: var(--primary);
            color: white;
        }
        
        /* Column Builder */
        .column-builder {
            background: var(--gray-50);
            padding: 20px;
            border: 2px dashed var(--gray-200);
            border-radius: var(--radius-md);
            margin-bottom: 16px;
            transition: all 0.2s ease;
        }
        
        .column-builder:hover {
            border-color: var(--accent);
            background: white;
        }
        
        /* Empty State */
        .empty-state {
            text-align: center;
            padding: 60px 20px;
        }
        
        .empty-state i {
            font-size: 64px;
            color: var(--gray-200);
            margin-bottom: 16px;
        }
        
        .empty-state h3 {
            font-size: 20px;
            color: var(--gray-600);
            margin-bottom: 8px;
        }
        
        .empty-state p {
            color: var(--gray-600);
            margin-bottom: 24px;
        }
        
        @media (max-width: 1024px) {
            .sidebar {
                transform: translateX(-100%);
            }
            
            .main-content {
                margin-left: 0;
            }
        }
    </style>
</head>
<body>
    <div class="app-container">

        <aside class="sidebar">
            <div class="sidebar-header">
                <div class="logo-section">
                    <div class="logo-container">
                        <div class="logo-placeholder">
                        <img src="https://media.licdn.com/dms/image/v2/C560BAQFQOFPVldcc7Q/company-logo_200_200/company-logo_200_200/0/1645434306159?e=2147483647&v=beta&t=wdvH30daQSnG-nAFgcYFcMJeTXJTGW_5yQa2Cb-8TGQ" alt="Logo Lab" style="width: 70%; height: 70%; object-fit: contain;">
            
                        </div>
                    </div>
                    <div class="brand-text">
                        <h1>Database Manager</h1>
                        <p class="tagline">Support CRUD</p>
                    </div>
                </div>
            </div>
            
            <?php if ($db): ?>
            <div class="db-status">
                <div class="db-status-label">Database Aktif</div>
                <div class="db-status-value">
                    <i class="ri-database-2-line"></i>
                    <?= $db ?>
                </div>
            </div>
            <?php endif; ?>
            
            <nav class="nav-menu">
                <a href="?action=home" class="nav-item <?= ($action == 'home') ? 'active' : 'accent' ?>">
                    <i class="ri-home-4-line"></i> Home
                </a>
                
                <?php if ($db): ?>
                <a href="?action=create_table_form" class="nav-item <?= ($action == 'create_table_form') ? 'active' : 'accent' ?>">
                    <i class="ri-add-circle-line"></i> Buat Tabel
                </a>
                <?php endif; ?>
                
                <a href="?action=create_db_form" class="nav-item <?= ($action == 'create_db_form') ? 'active' : 'accent' ?>">
                    <i class="ri-database-2-line"></i> Buat Database
                </a>
            </nav>
        </aside>
        
        <main class="main-content">
            <?php if ($pesan): ?>
            <div class="alert alert-<?= $tipe_pesan == 'error' ? 'error' : 'success' ?>">
                <i class="ri-<?= $tipe_pesan == 'error' ? 'error-warning' : 'checkbox-circle' ?>-line"></i>
                <span><?= $pesan ?></span>
            </div>
            <?php endif; ?>
            
            <?php if ($action == 'home'): ?>
                <div class="page-header">
                    <h1 class="page-title">IFLabs Tools</h1>
                    <p class="page-subtitle">Kelola seluruh database dan tabel dengan mudah</p>
                </div>
                
                <?php if (!empty($databases)): ?>
                    <div class="cards-grid">
                        <?php foreach ($databases as $database): ?>
                        <div class="card">
                            <div class="card-header">
                                <div class="card-icon">
                                    <i class="ri-database-2-fill"></i>
                                </div>
                                <h3 class="card-title"><?= $database ?></h3>
                            </div>
                            <div class="card-meta">
                                <i class="ri-table-line"></i>
                                <?= count(getTables($conn, $database)) ?> Tabel
                            </div>
                            <div class="card-actions">
                                <a href="?action=select_db&db_name=<?= $database ?>" class="btn btn-primary btn-sm">
                                    <i class="ri-folder-open-line"></i> Buka
                                </a>
                                <a href="?action=drop_database&db_name=<?= $database ?>" 
                                   class="btn btn-danger btn-sm" 
                                   onclick="return confirm('Yakin hapus database <?= $database ?>?')">
                                    <i class="ri-delete-bin-line"></i> Hapus
                                </a>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="empty-state">
                        <i class="ri-database-2-line"></i>
                        <h3>Belum ada database</h3>
                        <p>Mulai dengan membuat database baru</p>
                        <a href="?action=create_db_form" class="btn btn-accent">
                            <i class="ri-add-line"></i> Buat Database
                        </a>
                    </div>
                <?php endif; ?>
                
                <?php if ($db && !empty($tables)): ?>
                    <div class="page-header" style="margin-top: 48px;">
                        <h2 class="page-title" style="font-size: 24px;">Tabel di "<?= $db ?>"</h2>
                    </div>
                    
                    <div class="cards-grid">
                        <?php foreach ($tables as $table): ?>
                        <div class="card">
                            <div class="card-header">
                                <div class="card-icon">
                                    <i class="ri-table-fill"></i>
                                </div>
                                <h3 class="card-title"><?= $table ?></h3>
                            </div>
                            <div class="card-meta">
                                <i class="ri-list-check"></i>
                                <?= count(getTableStructure($conn, $db, $table)) ?> Kolom
                            </div>
                            <div class="card-actions">
                                <a href="?action=view_table&table_name=<?= $table ?>" class="btn btn-primary btn-sm">
                                    <i class="ri-eye-line"></i> Lihat
                                </a>
                                <a href="?action=manage_table&table_name=<?= $table ?>" class="btn btn-secondary btn-sm">
                                    <i class="ri-settings-3-line"></i> Kelola
                                </a>
                                <a href="?action=drop_table&table_name=<?= $table ?>" 
                                   class="btn btn-danger btn-sm" 
                                   onclick="return confirm('Yakin hapus tabel <?= $table ?>?')">
                                    <i class="ri-delete-bin-line"></i>
                                </a>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
            
            <?php if ($action == 'create_db_form'): ?>
                <div class="page-header">
                    <h1 class="page-title">Buat Database Baru</h1>
                    <p class="page-subtitle">Tambahkan database baru ke sistem</p>
                </div>
                
                <div class="form-container">
                    <form method="POST" action="?action=create_database">
                        <div class="form-group">
                            <label><i class="ri-database-2-line"></i> Nama Database</label>
                            <input type="text" name="db_name" placeholder="Contoh: lat_caslab" required>
                        </div>
                        <div style="display: flex; gap: 12px;">
                            <button type="submit" class="btn btn-accent">
                                <i class="ri-add-line"></i> Buat Database
                            </button>
                            <a href="?action=home" class="btn btn-secondary">
                                <i class="ri-arrow-left-line"></i> Batal
                            </a>
                        </div>
                    </form>
                </div>
            <?php endif; ?>
            
            <?php if ($action == 'create_table_form'): ?>
                <div class="page-header">
                    <h1 class="page-title">Buat Tabel Baru</h1>
                    <p class="page-subtitle">Database: <?= $db ?></p>
                </div>
                
                <div class="form-container">
                    <form method="POST" action="?action=create_table">
                        <div class="form-group">
                            <label><i class="ri-table-line"></i> Nama Tabel</label>
                            <input type="text" name="table_name" placeholder="Contoh: mahasiswa" required>
                        </div>
                        
                        <h3 style="margin: 24px 0 16px; color: var(--primary);">
                            <i class="ri-list-settings-line"></i> Definisi Kolom
                        </h3>
                        <p style="color: var(--gray-600); margin-bottom: 16px; font-size: 14px;">
                            ID auto-increment sudah otomatis dibuat
                        </p>
                        
                        <div id="columns-container">
                            <div class="column-builder">
                                <div class="form-group">
                                    <label>Nama Kolom</label>
                                    <input type="text" name="columns[0][name]" placeholder="Contoh: nama">
                                </div>
                                <div class="form-group">
                                    <label>Tipe Data</label>
                                    <select name="columns[0][type]">
                                        <option value="VARCHAR">VARCHAR</option>
                                        <option value="INT">INT</option>
                                        <option value="TEXT">TEXT</option>
                                        <option value="DATE">DATE</option>
                                        <option value="DATETIME">DATETIME</option>
                                        <option value="DECIMAL">DECIMAL</option>
                                    </select>
                                </div>
                                <div class="form-group">
                                    <label>Panjang (opsional)</label>
                                    <input type="text" name="columns[0][length]" placeholder="Contoh: 255">
                                </div>
                                <label style="display: flex; align-items: center; gap: 8px; cursor: pointer;">
                                    <input type="checkbox" name="columns[0][null]"> Boleh NULL
                                </label>
                            </div>
                        </div>
                        
                        <div style="display: flex; gap: 12px; flex-wrap: wrap; margin-top: 24px;">
                            <button type="button" class="btn btn-secondary" onclick="addColumn()">
                                <i class="ri-add-line"></i> Tambah Kolom
                            </button>
                            <button type="submit" class="btn btn-accent">
                                <i class="ri-check-line"></i> Buat Tabel
                            </button>
                            <a href="?action=home" class="btn btn-secondary">
                                <i class="ri-close-line"></i> Batal
                            </a>
                        </div>
                    </form>
                </div>
                
                <script>
                let columnCount = 1;
                function addColumn() {
                    const container = document.getElementById('columns-container');
                    const div = document.createElement('div');
                    div.className = 'column-builder';
                    div.innerHTML = `
                        <div class="form-group">
                            <label>Nama Kolom</label>
                            <input type="text" name="columns[${columnCount}][name]" placeholder="Contoh: email">
                        </div>
                        <div class="form-group">
                            <label>Tipe Data</label>
                            <select name="columns[${columnCount}][type]">
                                <option value="VARCHAR">VARCHAR</option>
                                <option value="INT">INT</option>
                                <option value="TEXT">TEXT</option>
                                <option value="DATE">DATE</option>
                                <option value="DATETIME">DATETIME</option>
                                <option value="DECIMAL">DECIMAL</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Panjang (opsional)</label>
                            <input type="text" name="columns[${columnCount}][length]" placeholder="Contoh: 100">
                        </div>
                        <label style="display: flex; align-items: center; gap: 8px; cursor: pointer;">
                            <input type="checkbox" name="columns[${columnCount}][null]"> Boleh NULL
                        </label>
                    `;
                    container.appendChild(div);
                    columnCount++;
                }
                </script>
            <?php endif; ?>
            
            <?php if ($action == 'manage_table'): ?>
                <?php 
                    $table_name = $_GET['table_name'];
                    $structure = getTableStructure($conn, $db, $table_name);
                    $foreign_keys = getForeignKeys($conn, $db, $table_name);
                ?>
                
                <div class="page-header">
                    <h1 class="page-title">Kelola Tabel: <?= $table_name ?></h1>
                    <p class="page-subtitle">Database: <?= $db ?></p>
                </div>
                
                <div class="tabs">
                    <button class="tab active" onclick="showTab('structure')">
                        <i class="ri-layout-grid-line"></i> Struktur
                    </button>
                    <button class="tab" onclick="showTab('primary-key')">
                        <i class="ri-key-line"></i> Primary Key
                    </button>
                    <button class="tab" onclick="showTab('foreign-key')">
                        <i class="ri-links-line"></i> Foreign Key
                    </button>
                </div>
                
                <div id="structure" class="tab-content">
                    <table>
                        <thead>
                            <tr>
                                <th>Kolom</th>
                                <th>Tipe</th>
                                <th>Null</th>
                                <th>Key</th>
                                <th>Default</th>
                                <th>Extra</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($structure as $col): ?>
                            <tr>
                                <td>
                                    <strong><?= $col['Field'] ?></strong>
                                    <?php if ($col['Key'] == 'PRI'): ?>
                                        <span class="badge badge-pk"><i class="ri-key-line"></i> PK</span>
                                    <?php endif; ?>
                                </td>
                                <td><?= $col['Type'] ?></td>
                                <td><?= $col['Null'] == 'YES' ? '✓' : '✗' ?></td>
                                <td><?= $col['Key'] ?></td>
                                <td><?= $col['Default'] ?? '-' ?></td>
                                <td><?= $col['Extra'] ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                
                <div id="primary-key" class="tab-content" style="display: none;">
                    <div class="form-container">
                        <h3 style="margin-bottom: 16px; color: var(--primary);">
                            <i class="ri-key-line"></i> Set Primary Key
                        </h3>
                        <form method="POST" action="?action=set_primary_key">
                            <input type="hidden" name="table_name" value="<?= $table_name ?>">
                            <div class="form-group">
                                <label>Pilih Kolom untuk Primary Key</label>
                                <select name="column_name" required>
                                    <?php foreach ($structure as $col): ?>
                                        <option value="<?= $col['Field'] ?>" <?= $col['Key'] == 'PRI' ? 'selected' : '' ?>>
                                            <?= $col['Field'] ?> (<?= $col['Type'] ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="alert alert-error">
                                <i class="ri-error-warning-line"></i>
                                <span>Setting primary key akan menghapus primary key yang lama!</span>
                            </div>
                            <div style="display: flex; gap: 12px; margin-top: 16px;">
                                <button type="submit" class="btn btn-accent">
                                    <i class="ri-check-line"></i> Set Primary Key
                                </button>
                                <a href="?action=home" class="btn btn-secondary">
                                    <i class="ri-arrow-left-line"></i> Kembali
                                </a>
                            </div>
                        </form>
                    </div>
                </div>
                
                <div id="foreign-key" class="tab-content" style="display: none;">
                    <?php if (!empty($foreign_keys)): ?>
                        <h3 style="margin-bottom: 16px; color: var(--primary);">
                            <i class="ri-links-line"></i> Foreign Key yang Ada
                        </h3>
                        <table>
                            <thead>
                                <tr>
                                    <th>Kolom</th>
                                    <th>Referensi</th>
                                    <th>Constraint</th>
                                    <th>Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($foreign_keys as $fk): ?>
                                <tr>
                                    <td><span class="badge badge-fk"><?= $fk['COLUMN_NAME'] ?></span></td>
                                    <td><?= $fk['REFERENCED_TABLE_NAME'] ?>.<?= $fk['REFERENCED_COLUMN_NAME'] ?></td>
                                    <td><?= $fk['CONSTRAINT_NAME'] ?></td>
                                    <td>
                                        <a href="?action=drop_foreign_key&table_name=<?= $table_name ?>&constraint_name=<?= $fk['CONSTRAINT_NAME'] ?>" 
                                           class="btn btn-danger btn-sm" 
                                           onclick="return confirm('Hapus foreign key ini?')">
                                            <i class="ri-delete-bin-line"></i> Hapus
                                        </a>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>
                    
                    <div class="form-container" style="margin-top: 24px;">
                        <h3 style="margin-bottom: 16px; color: var(--primary);">
                            <i class="ri-add-line"></i> Tambah Foreign Key Baru
                        </h3>
                        <form method="POST" action="?action=set_foreign_key">
                            <input type="hidden" name="table_name" value="<?= $table_name ?>">
                            <div class="form-group">
                                <label>Kolom di Tabel Ini</label>
                                <select name="column_name" required>
                                    <?php foreach ($structure as $col): ?>
                                        <?php if ($col['Key'] != 'PRI'): ?>
                                            <option value="<?= $col['Field'] ?>">
                                                <?= $col['Field'] ?> (<?= $col['Type'] ?>)
                                            </option>
                                        <?php endif; ?>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="form-group">
                                <label>Referensi ke Tabel</label>
                                <select name="ref_table" id="ref_table" required onchange="loadRefColumns()">
                                    <option value="">-- Pilih Tabel --</option>
                                    <?php foreach ($tables as $t): ?>
                                        <?php if ($t != $table_name): ?>
                                            <option value="<?= $t ?>"><?= $t ?></option>
                                        <?php endif; ?>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="form-group">
                                <label>Kolom Referensi</label>
                                <select name="ref_column" id="ref_column" required>
                                    <option value="">-- Pilih tabel dulu --</option>
                                </select>
                            </div>
                            <div style="display: flex; gap: 12px;">
                                <button type="submit" class="btn btn-accent">
                                    <i class="ri-check-line"></i> Buat Foreign Key
                                </button>
                                <a href="?action=home" class="btn btn-secondary">
                                    <i class="ri-arrow-left-line"></i> Kembali
                                </a>
                            </div>
                        </form>
                    </div>
                </div>
                
                <script>
                function showTab(tabName) {
                    document.querySelectorAll('.tab-content').forEach(tab => tab.style.display = 'none');
                    document.querySelectorAll('.tab').forEach(tab => tab.classList.remove('active'));
                    document.getElementById(tabName).style.display = 'block';
                    event.target.classList.add('active');
                }
                
                function loadRefColumns() {
                    const refTable = document.getElementById('ref_table').value;
                    const refColumn = document.getElementById('ref_column');
                    if (!refTable) {
                        refColumn.innerHTML = '<option value="">-- Pilih tabel dulu --</option>';
                        return;
                    }
                    fetch(`?action=get_columns&table_name=${refTable}`)
                        .then(response => response.json())
                        .then(columns => {
                            refColumn.innerHTML = '<option value="">-- Pilih Kolom --</option>';
                            columns.forEach(col => {
                                refColumn.innerHTML += `<option value="${col.Field}">${col.Field} (${col.Type})</option>`;
                            });
                        });
                }
                </script>
            <?php endif; ?>
            
            <?php if ($action == 'view_table'): ?>
                <?php 
                    $table_name = $_GET['table_name'];
                    $structure = getTableStructure($conn, $db, $table_name);
                    $data = getTableData($conn, $db, $table_name);
                ?>
                
                <div class="page-header">
                    <h1 class="page-title">Data Tabel: <?= $table_name ?></h1>
                    <p class="page-subtitle">Database: <?= $db ?></p>
                </div>
                
                <div style="display: flex; gap: 12px; margin-bottom: 24px; flex-wrap: wrap;">
                    <a href="?action=insert_form&table_name=<?= $table_name ?>" class="btn btn-accent">
                        <i class="ri-add-line"></i> Tambah Data
                    </a>
                    <a href="?action=manage_table&table_name=<?= $table_name ?>" class="btn btn-secondary">
                        <i class="ri-settings-3-line"></i> Kelola Tabel
                    </a>
                    <a href="?action=home" class="btn btn-secondary">
                        <i class="ri-arrow-left-line"></i> Kembali
                    </a>
                </div>
                
                <?php if (!empty($data)): ?>
                    <table>
                        <thead>
                            <tr>
                                <th>No</th>
                                <?php foreach ($structure as $col): ?>
                                    <th><?= $col['Field'] ?></th>
                                <?php endforeach; ?>
                                <th>Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($data as $index => $row): ?>
                            <tr>
                                <td><?= $index + 1 ?></td>
                                <?php foreach ($structure as $col): ?>
                                    <td><?= htmlspecialchars($row[$col['Field']] ?? '') ?></td>
                                <?php endforeach; ?>
                                <td>
                                    <div style="display: flex; gap: 8px;">
                                        <a href="?action=edit_data&table_name=<?= $table_name ?>&id=<?= $row['id'] ?>" 
                                           class="btn btn-secondary btn-sm">
                                            <i class="ri-edit-line"></i> Edit
                                        </a>
                                        <a href="?action=delete_data&table_name=<?= $table_name ?>&id=<?= $row['id'] ?>" 
                                           class="btn btn-danger btn-sm" 
                                           onclick="return confirm('Yakin hapus data ini?')">
                                            <i class="ri-delete-bin-line"></i> Hapus
                                        </a>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php else: ?>
                    <div class="empty-state">
                        <i class="ri-inbox-line"></i>
                        <h3>Tidak ada data</h3>
                        <p>Mulai dengan menambahkan data baru</p>
                        <a href="?action=insert_form&table_name=<?= $table_name ?>" class="btn btn-accent">
                            <i class="ri-add-line"></i> Tambah Data
                        </a>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
            
            <?php if ($action == 'insert_form'): ?>
                <?php 
                    $table_name = $_GET['table_name'];
                    $structure = getTableStructure($conn, $db, $table_name);
                ?>
                
                <div class="page-header">
                    <h1 class="page-title">Tambah Data</h1>
                    <p class="page-subtitle">Tabel: <?= $table_name ?></p>
                </div>
                
                <div class="form-container">
                    <form method="POST" action="?action=insert_data">
                        <input type="hidden" name="table_name" value="<?= $table_name ?>">
                        <?php foreach ($structure as $col): ?>
                            <?php if ($col['Extra'] != 'auto_increment'): ?>
                                <div class="form-group">
                                    <label><?= $col['Field'] ?> <span style="color: var(--gray-600); font-weight: 400;">(<?= $col['Type'] ?>)</span></label>
                                    <input type="text" name="<?= $col['Field'] ?>" 
                                           placeholder="Masukkan <?= $col['Field'] ?>"
                                           <?= $col['Null'] == 'NO' ? 'required' : '' ?>>
                                </div>
                            <?php endif; ?>
                        <?php endforeach; ?>
                        <div style="display: flex; gap: 12px;">
                            <button type="submit" class="btn btn-accent">
                                <i class="ri-check-line"></i> Simpan
                            </button>
                            <a href="?action=view_table&table_name=<?= $table_name ?>" class="btn btn-secondary">
                                <i class="ri-close-line"></i> Batal
                            </a>
                        </div>
                    </form>
                </div>
            <?php endif; ?>
            
            <?php if ($action == 'edit_data' && $edit_data): ?>
                <?php 
                    $table_name = $_GET['table_name'];
                    $structure = getTableStructure($conn, $db, $table_name);
                ?>
                
                <div class="page-header">
                    <h1 class="page-title">Edit Data</h1>
                    <p class="page-subtitle">Tabel: <?= $table_name ?></p>
                </div>
                
                <div class="form-container">
                    <form method="POST" action="?action=update_data">
                        <input type="hidden" name="table_name" value="<?= $table_name ?>">
                        <input type="hidden" name="id" value="<?= $edit_data['id'] ?>">
                        <?php foreach ($structure as $col): ?>
                            <?php if ($col['Extra'] != 'auto_increment'): ?>
                                <div class="form-group">
                                    <label><?= $col['Field'] ?> <span style="color: var(--gray-600); font-weight: 400;">(<?= $col['Type'] ?>)</span></label>
                                    <input type="text" name="<?= $col['Field'] ?>" 
                                           value="<?= htmlspecialchars($edit_data[$col['Field']] ?? '') ?>"
                                           placeholder="Masukkan <?= $col['Field'] ?>"
                                           <?= $col['Null'] == 'NO' ? 'required' : '' ?>>
                                </div>
                            <?php endif; ?>
                        <?php endforeach; ?>
                        <div style="display: flex; gap: 12px;">
                            <button type="submit" class="btn btn-accent">
                                <i class="ri-check-line"></i> Update
                            </button>
                            <a href="?action=view_table&table_name=<?= $table_name ?>" class="btn btn-secondary">
                                <i class="ri-close-line"></i> Batal
                            </a>
                        </div>
                    </form>
                </div>
            <?php endif; ?>
        </main>
    </div>
</body>
</html>

<?php 
if ($action == 'get_columns') {
    $table_name = $_GET['table_name'];
    $structure = getTableStructure($conn, $db, $table_name);
    header('Content-Type: application/json');
    echo json_encode($structure);
    exit;
}
$conn->close(); 
?>