<?php
session_start();

if(!isset($_SESSION['admin'])){
    header("Location: login.php");
    exit();
}

include 'db.php';

// Helper functions
function ensure_dir($dir) {
    if (!is_dir($dir)) mkdir($dir, 0777, true);
}

// Handle multiple file uploads
function handle_multiple_uploads($files, $event_id) {
    global $conn;
    $uploaded_paths = [];
    
    if(empty($files['name'][0])) return $uploaded_paths;
    
    $base = __DIR__ . "/uploads/photos/";
    ensure_dir($base);
    
    $allowed = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
    
    for($i = 0; $i < count($files['name']); $i++) {
        if($files['error'][$i] == 0) {
            $ext = strtolower(pathinfo($files['name'][$i], PATHINFO_EXTENSION));
            if(in_array($ext, $allowed)) {
                $safeName = time() . "_" . bin2hex(random_bytes(8)) . "_" . $i . "." . $ext;
                $targetFs = $base . $safeName;
                $targetWeb = "uploads/photos/" . $safeName;
                
                if(move_uploaded_file($files['tmp_name'][$i], $targetFs)) {
                    $uploaded_paths[] = $targetWeb;
                    $stmt = $conn->prepare("INSERT INTO event_gallery (event_id, photo_path, photo_name) VALUES (?, ?, ?)");
                    $stmt->bind_param("iss", $event_id, $targetWeb, $files['name'][$i]);
                    $stmt->execute();
                    $stmt->close();
                }
            }
        }
    }
    return $uploaded_paths;
}

// Handle single file upload
function handle_single_upload($field, $subdir, $allowed_exts) {
    if (empty($_FILES[$field]['name'])) return "";
    $base = __DIR__ . "/uploads/$subdir/";
    ensure_dir($base);

    $ext = strtolower(pathinfo($_FILES[$field]['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, $allowed_exts)) return ""; 

    $safeName = time() . "_" . bin2hex(random_bytes(4)) . "." . $ext;
    $targetFs = $base . $safeName;
    $targetWeb = "uploads/$subdir/" . $safeName;

    if (move_uploaded_file($_FILES[$field]['tmp_name'], $targetFs)) {
        return $targetWeb;
    }
    return "";
}

// Handle Add Event
$msg = "";
if (isset($_POST['submit'])) {
    $event_type        = $_POST['event_type'] ?? "";
    $sem               = $_POST['sem'] ?? "";
    $department        = $_POST['department'] ?? "";
    $event_name        = $_POST['event_name'] ?? "";
    $event_description = $_POST['event_description'] ?? "";
    $event_start_date  = $_POST['event_start_date'] ?? "";
    $event_end_date    = $_POST['event_end_date'] ?? "";
    $resource_person   = $_POST['resource_person'] ?? "";
    $remuneration      = $_POST['remuneration'] ?? 0;

    $file_path = handle_single_upload('file', 'files', ['pdf','doc','docx','ppt','pptx','xls','xlsx','txt','zip']);

    $sql = "INSERT INTO events (event_type, sem, department, event_name, event_description, event_start_date, event_end_date, resource_person, file_path, remuneration) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
    $stmt = $conn->prepare($sql);
    if ($stmt) {
        $stmt->bind_param("sssssssssd", 
            $event_type, $sem, $department, $event_name, $event_description, 
            $event_start_date, $event_end_date, $resource_person, $file_path, $remuneration
        );
        if ($stmt->execute()) {
            $event_id = $stmt->insert_id;
            
            // Handle multiple photos
            if(isset($_FILES['photos']) && !empty($_FILES['photos']['name'][0])) {
                handle_multiple_uploads($_FILES['photos'], $event_id);
            }
            
            $msg = "<div class='alert alert-success'>✓ Event added successfully!</div>";
            
            // Add to resource_info
            if (!empty($resource_person)) {
                $check = $conn->prepare("SELECT id FROM resource_info WHERE name = ?");
                $check->bind_param("s", $resource_person);
                $check->execute();
                $check->store_result();
                if ($check->num_rows == 0) {
                    $insert = $conn->prepare("INSERT INTO resource_info (name, payment) VALUES (?, ?)");
                    $insert->bind_param("sd", $resource_person, $remuneration);
                    $insert->execute();
                    $insert->close();
                }
                $check->close();
            }
        } else {
            $msg = "<div class='alert alert-danger'>Error: " . $stmt->error . "</div>";
        }
        $stmt->close();
    }
}

// Handle Excel Export
if (isset($_POST['export_excel'])) {
    header('Content-Type: application/vnd.ms-excel');
    header('Content-Disposition: attachment; filename="events_export_' . date('Y-m-d') . '.xls"');
    
    $result = $conn->query("SELECT * FROM events ORDER BY created_at DESC");
    
    echo "ID\tEvent Type\tSemester\tDepartment\tEvent Name\tDescription\tStart Date\tEnd Date\tResource Person\tRemuneration\tCreated At\n";
    
    while ($row = $result->fetch_assoc()) {
        echo implode("\t", [
            $row['id'],
            str_replace("\t", " ", $row['event_type'] ?? ""),
            str_replace("\t", " ", $row['sem'] ?? ""),
            str_replace("\t", " ", $row['department'] ?? ""),
            str_replace("\t", " ", $row['event_name'] ?? ""),
            str_replace(["\t", "\n", "\r"], " ", $row['event_description'] ?? ""),
            $row['event_start_date'] ?? "",
            $row['event_end_date'] ?? "",
            str_replace("\t", " ", $row['resource_person'] ?? ""),
            $row['remuneration'] ?? 0,
            $row['created_at'] ?? ""
        ]) . "\n";
    }
    exit;
}

// Get dashboard stats
$total_events = $conn->query("SELECT COUNT(*) as count FROM events")->fetch_assoc()['count'];
$upcoming_events = $conn->query("SELECT COUNT(*) as count FROM events WHERE event_start_date > CURDATE() AND event_start_date != '0000-00-00'")->fetch_assoc()['count'];
$total_expenses = $conn->query("SELECT SUM(remuneration) as total FROM events")->fetch_assoc()['total'] ?? 0;
$departments = $conn->query("SELECT COUNT(DISTINCT department) as count FROM events WHERE department IS NOT NULL AND department != ''")->fetch_assoc()['count'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard | Event Management</title>
    
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.5/css/jquery.dataTables.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/lightbox2/2.11.4/css/lightbox.min.css">
    
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.5/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/lightbox2/2.11.4/js/lightbox.min.js"></script>
    
    <style>
        * { font-family: 'Inter', sans-serif; }
        
        body {
            background: linear-gradient(135deg, #f5f7fa 0%, #c3cfe2 100%);
            min-height: 100vh;
        }
        
        .sidebar {
            width: 280px;
            position: fixed;
            left: 0;
            top: 0;
            height: 100vh;
            background: linear-gradient(180deg, #1a1a2e 0%, #16213e 100%);
            z-index: 1000;
            transition: all 0.3s;
            box-shadow: 10px 0 30px rgba(0,0,0,0.1);
            overflow-y: auto;
        }
        
        .sidebar-header {
            padding: 25px 20px;
            border-bottom: 1px solid rgba(255,255,255,0.1);
        }
        
        .sidebar-header h3 {
            color: white;
            font-weight: 700;
            font-size: 1.5rem;
            margin: 0;
        }
        
        .sidebar-header p {
            color: rgba(255,255,255,0.6);
            font-size: 0.75rem;
            margin: 5px 0 0;
        }
        
        .sidebar-menu {
            padding: 0 15px;
        }
        
        .sidebar-menu .nav-item {
            margin-bottom: 8px;
        }
        
        .sidebar-menu .nav-link {
            color: rgba(255,255,255,0.7);
            padding: 12px 16px;
            border-radius: 12px;
            transition: all 0.3s;
            display: flex;
            align-items: center;
            gap: 12px;
            text-decoration: none;
            cursor: pointer;
        }
        
        .sidebar-menu .nav-link:hover {
            background: rgba(255,255,255,0.1);
            color: white;
            transform: translateX(5px);
        }
        
        .sidebar-menu .nav-link.active {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
        }
        
        .main-content {
            margin-left: 280px;
            padding: 30px;
        }
        
        .top-bar {
            background: white;
            border-radius: 20px;
            padding: 15px 25px;
            margin-bottom: 30px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.05);
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .page-title {
            font-size: 1.5rem;
            font-weight: 700;
            color: #1a1a2e;
            margin: 0;
        }
        
        .stat-card {
            background: white;
            border-radius: 20px;
            padding: 20px;
            transition: all 0.3s;
            border: none;
            box-shadow: 0 5px 20px rgba(0,0,0,0.05);
            height: 100%;
        }
        
        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 30px rgba(0,0,0,0.1);
        }
        
        .stat-icon {
            width: 50px;
            height: 50px;
            border-radius: 15px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.8rem;
            margin-bottom: 15px;
        }
        
        .stat-value {
            font-size: 2rem;
            font-weight: 700;
            color: #1a1a2e;
            margin: 10px 0 5px;
        }
        
        .stat-label {
            color: #666;
            font-size: 0.85rem;
            font-weight: 500;
            margin: 0;
        }
        
        .premium-card {
            background: white;
            border-radius: 20px;
            border: none;
            box-shadow: 0 5px 20px rgba(0,0,0,0.05);
            overflow: hidden;
            margin-bottom: 30px;
        }
        
        .premium-card .card-header {
            background: white;
            border-bottom: 2px solid #f0f0f0;
            padding: 20px 25px;
            font-weight: 700;
            font-size: 1.2rem;
        }
        
        .premium-card .card-body {
            padding: 25px;
        }
        
        .form-control, .form-select {
            border: 2px solid #e0e0e0;
            border-radius: 12px;
            padding: 12px 16px;
            transition: all 0.3s;
        }
        
        .form-control:focus, .form-select:focus {
            border-color: #667eea;
            box-shadow: 0 0 0 3px rgba(102,126,234,0.1);
        }
        
        .form-label {
            font-weight: 600;
            color: #1a1a2e;
            margin-bottom: 8px;
        }
        
        .btn-premium {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            border: none;
            color: white;
            padding: 12px 30px;
            border-radius: 12px;
            font-weight: 600;
            transition: all 0.3s;
        }
        
        .btn-premium:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(102,126,234,0.4);
            color: white;
        }
        
        .btn-outline-premium {
            border: 2px solid #667eea;
            background: transparent;
            color: #667eea;
            padding: 10px 25px;
            border-radius: 12px;
            font-weight: 600;
            transition: all 0.3s;
        }
        
        .btn-outline-premium:hover {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border-color: transparent;
        }
        
        table.dataTable {
            border-radius: 15px;
            overflow: hidden;
        }
        
        table.dataTable thead th {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            font-weight: 600;
            border: none;
            padding: 15px;
        }
        
        table.dataTable tbody tr:hover {
            background: rgba(102,126,234,0.05);
        }
        
        /* Section visibility */
        .section {
            display: none;
        }
        
        .section.active {
            display: block;
        }
        
        .mobile-menu-btn {
            display: none;
            position: fixed;
            top: 20px;
            left: 20px;
            z-index: 1001;
            background: #667eea;
            border: none;
            color: white;
            padding: 10px 15px;
            border-radius: 10px;
            cursor: pointer;
        }
        
        @media (max-width: 768px) {
            .sidebar {
                transform: translateX(-100%);
            }
            .sidebar.mobile-open {
                transform: translateX(0);
            }
            .main-content {
                margin-left: 0;
                padding: 15px;
            }
            .mobile-menu-btn {
                display: block;
            }
            .top-bar {
                margin-top: 50px;
            }
        }
        
        .photo-gallery {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
        }
        
        .gallery-thumb {
            width: 50px;
            height: 50px;
            object-fit: cover;
            border-radius: 8px;
            cursor: pointer;
            transition: transform 0.2s;
        }
        
        .gallery-thumb:hover {
            transform: scale(1.1);
        }
        
        .alert {
            border-radius: 12px;
            margin-bottom: 20px;
        }
        
        .image-preview {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
            margin-top: 10px;
        }
        
        .preview-img {
            width: 80px;
            height: 80px;
            object-fit: cover;
            border-radius: 8px;
            border: 2px solid #667eea;
        }
    </style>
</head>
<body>

<button class="mobile-menu-btn" onclick="toggleMobileMenu()">
    <i class="fas fa-bars"></i> Menu
</button>

<div class="sidebar" id="sidebar">
    <div class="sidebar-header">
        <h3>📋 EventHub</h3>
        <p>Event Management System</p>
    </div>
    
    <div class="sidebar-menu">
        <div class="nav-item">
            <a class="nav-link active" onclick="showSection('dashboard'); return false;">
                <i class="fas fa-tachometer-alt"></i>
                <span>Dashboard</span>
            </a>
        </div>
        <div class="nav-item">
            <a class="nav-link" onclick="showSection('addEvent'); return false;">
                <i class="fas fa-plus-circle"></i>
                <span>Add Event</span>
            </a>
        </div>
        <div class="nav-item">
            <a class="nav-link" onclick="showSection('allEvents'); return false;">
                <i class="fas fa-calendar-alt"></i>
                <span>All Events</span>
            </a>
        </div>
        <div class="nav-item">
            <a href="resource_info.php" class="nav-link">
                <i class="fas fa-users"></i>
                <span>Resource Information</span>
            </a>
        </div>
        <div class="nav-item">
            <a href="calendar.php" class="nav-link">
                <i class="fas fa-calendar-week"></i>
                <span>Calendar</span>
            </a>
        </div>
        <div class="nav-item">
            <a href="settings.php" class="nav-link">
                <i class="fas fa-cog"></i>
                <span>Settings</span>
            </a>
        </div>
        <div class="nav-item">
            <a href="logout.php" class="nav-link" style="margin-top: 20px;">
                <i class="fas fa-sign-out-alt"></i>
                <span>Logout</span>
            </a>
        </div>
    </div>
</div>

<div class="main-content">
    <div class="top-bar">
        <h4 class="page-title" id="pageTitle">Dashboard</h4>
        <div>
            <span class="badge bg-primary rounded-pill px-3 py-2">
                <i class="fas fa-user-shield"></i> Admin: <?php echo htmlspecialchars($_SESSION['admin']); ?>
            </span>
        </div>
    </div>
    
    <!-- Dashboard Section -->
    <div id="dashboard" class="section active">
        <div class="row g-4 mb-4">
            <div class="col-md-3 col-sm-6">
                <div class="stat-card">
                    <div class="stat-icon" style="background: linear-gradient(135deg, #667eea20, #764ba220);">
                        <i class="fas fa-calendar-alt" style="color: #667eea;"></i>
                    </div>
                    <div class="stat-value"><?php echo $total_events; ?></div>
                    <p class="stat-label">Total Events</p>
                </div>
            </div>
            <div class="col-md-3 col-sm-6">
                <div class="stat-card">
                    <div class="stat-icon" style="background: linear-gradient(135deg, #28a74520, #20c99720);">
                        <i class="fas fa-hourglass-half" style="color: #28a745;"></i>
                    </div>
                    <div class="stat-value"><?php echo $upcoming_events; ?></div>
                    <p class="stat-label">Upcoming Events</p>
                </div>
            </div>
            <div class="col-md-3 col-sm-6">
                <div class="stat-card">
                    <div class="stat-icon" style="background: linear-gradient(135deg, #fd7e1420, #ffc10720);">
                        <i class="fas fa-building" style="color: #fd7e14;"></i>
                    </div>
                    <div class="stat-value"><?php echo $departments; ?></div>
                    <p class="stat-label">Departments</p>
                </div>
            </div>
            <div class="col-md-3 col-sm-6">
                <div class="stat-card">
                    <div class="stat-icon" style="background: linear-gradient(135deg, #dc354520, #e83e8c20);">
                        <i class="fas fa-rupee-sign" style="color: #dc3545;"></i>
                    </div>
                    <div class="stat-value">₹<?php echo number_format($total_expenses, 2); ?></div>
                    <p class="stat-label">Total Expenses</p>
                </div>
            </div>
        </div>
        
        <div class="premium-card">
            <div class="card-header">
                <i class="fas fa-chart-line me-2"></i> Recent Activities
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th>Event Name</th>
                                <th>Type</th>
                                <th>Department</th>
                                <th>Date</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            $recent = $conn->query("SELECT * FROM events WHERE event_start_date IS NOT NULL AND event_start_date != '0000-00-00' ORDER BY created_at DESC LIMIT 5");
                            if($recent && $recent->num_rows > 0):
                                while ($row = $recent->fetch_assoc()):
                                    $today_date = date('Y-m-d');
                                    $start = $row['event_start_date'];
                                    $end = $row['event_end_date'];
                                    
                                    if ($today_date < $start) {
                                        $status = 'Upcoming';
                                        $badgeClass = 'primary';
                                    } elseif ($today_date > $end) {
                                        $status = 'Completed';
                                        $badgeClass = 'secondary';
                                    } else {
                                        $status = 'Ongoing';
                                        $badgeClass = 'success';
                                    }
                            ?>
                            <tr>
                                <td><?php echo htmlspecialchars($row['event_name']); ?></td>
                                <td><?php echo htmlspecialchars($row['event_type']); ?></td>
                                <td><?php echo htmlspecialchars($row['department'] ?? 'N/A'); ?></td>
                                <td><?php echo date('M d, Y', strtotime($row['event_start_date'])); ?></td>
                                <td><span class="badge bg-<?php echo $badgeClass; ?>"><?php echo $status; ?></span></td>
                            </tr>
                            <?php 
                                endwhile;
                            else:
                            ?>
                            <tr><td colspan="5" class="text-center">No events found</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Add Event Section -->
    <div id="addEvent" class="section">
        <div class="premium-card">
            <div class="card-header">
                <i class="fas fa-plus-circle me-2"></i> Add New Event
            </div>
            <div class="card-body">
                <?php echo $msg; ?>
                <form method="POST" enctype="multipart/form-data">
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Event Type *</label>
                            <select name="event_type" class="form-select" required>
                                <option value="">-- Select Event Type --</option>
                                <?php
                                $types = $conn->query("SELECT id, type_name FROM event_types ORDER BY type_name ASC");
                                if($types && $types->num_rows > 0){
                                    while ($row = $types->fetch_assoc()) {
                                        echo "<option value='" . htmlspecialchars($row['type_name']) . "'>" . htmlspecialchars($row['type_name']) . "</option>";
                                    }
                                } else {
                                    echo "<option value='Seminar'>Seminar</option>";
                                    echo "<option value='Workshop'>Workshop</option>";
                                    echo "<option value='Skill Development'>Skill Development</option>";
                                }
                                ?>
                            </select>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Semester *</label>
                            <select name="sem" class="form-select" required>
                                <option value="">-- Select Semester --</option>
                                <option value="Semester 1">Semester 1</option>
                                <option value="Semester 2">Semester 2</option>
                                <option value="Semester 3">Semester 3</option>
                                <option value="Semester 4">Semester 4</option>
                                <option value="Semester 5">Semester 5</option>
                                <option value="Semester 6">Semester 6</option>
                                <option value="Semester 7">Semester 7</option>
                                <option value="Semester 8">Semester 8</option>
                                <option value="All Semesters">All Semesters</option>
                            </select>
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Department *</label>
                            <select name="department" class="form-select" required>
                                <option value="">-- Select Department --</option>
                                <option value="CSE">Computer Science (CSE)</option>
                                <option value="ISE">Information Science (ISE)</option>
                                <option value="ECE">Electronics (ECE)</option>
                                <option value="MECH">Mechanical (MECH)</option>
                                <option value="CIVIL">Civil (CIVIL)</option>
                                <option value="AIML">AI & ML (AIML)</option>
                                <option value="All Departments">All Departments</option>
                            </select>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Event Name *</label>
                            <input type="text" name="event_name" class="form-control" required>
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Event Description</label>
                        <textarea name="event_description" class="form-control" rows="4"></textarea>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Start Date *</label>
                            <input type="date" name="event_start_date" class="form-control" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">End Date *</label>
                            <input type="date" name="event_end_date" class="form-control" required>
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Resource Person</label>
                            <input type="text" name="resource_person" class="form-control">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Remuneration (₹)</label>
                            <input type="number" name="remuneration" class="form-control" step="0.01" min="0" value="0">
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Upload Document (PDF, DOC, etc.)</label>
                            <input type="file" name="file" class="form-control">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Upload Multiple Photos</label>
                            <input type="file" name="photos[]" class="form-control" multiple accept="image/*" onchange="previewImages(this)">
                            <small class="text-muted">You can select multiple photos at once (Hold Ctrl/Cmd to select multiple)</small>
                            <div class="image-preview" id="imagePreview"></div>
                        </div>
                    </div>
                    
                    <button type="submit" name="submit" class="btn btn-premium w-100">
                        <i class="fas fa-save me-2"></i> Add Event
                    </button>
                </form>
            </div>
        </div>
    </div>
    
    <!-- All Events Section -->
    <div id="allEvents" class="section">
        <div class="premium-card">
            <div class="card-header">
                <i class="fas fa-calendar-alt me-2"></i> All Events
            </div>
            <div class="card-body">
                <div class="d-flex justify-content-between mb-4 flex-wrap gap-2">
                    <form method="POST" style="display: inline-block;">
                        <button type="submit" name="export_excel" class="btn btn-outline-premium">
                            <i class="fas fa-file-excel me-2"></i> Export to Excel
                        </button>
                    </form>
                    <button class="btn btn-premium" data-bs-toggle="modal" data-bs-target="#importModal">
                        <i class="fas fa-file-import me-2"></i> Import from Excel
                    </button>
                </div>
                
                <div class="table-responsive">
                    <table id="eventsTable" class="table table-bordered table-striped align-middle" style="width:100%">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Type</th>
                                <th>Semester</th>
                                <th>Department</th>
                                <th>Event Name</th>
                                <th>Start Date</th>
                                <th>End Date</th>
                                <th>Resource Person</th>
                                <th>Remuneration</th>
                                <th>Document</th>
                                <th>Photos</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            $result = $conn->query("SELECT * FROM events ORDER BY created_at DESC");
                            if($result && $result->num_rows > 0){
                                while ($row = $result->fetch_assoc()):
                                    $id = (int)$row['id'];
                                    $photos = $conn->query("SELECT photo_path FROM event_gallery WHERE event_id = $id");
                            ?>
                            <tr>
                                <td><?php echo $id; ?></td>
                                <td><?php echo htmlspecialchars($row['event_type'] ?? ''); ?></td>
                                <td><?php echo htmlspecialchars($row['sem'] ?? ''); ?></td>
                                <td><?php echo htmlspecialchars($row['department'] ?? 'N/A'); ?></td>
                                <td><?php echo htmlspecialchars($row['event_name'] ?? ''); ?></td>
                                <td><?php echo ($row['event_start_date'] && $row['event_start_date'] != '0000-00-00') ? date('Y-m-d', strtotime($row['event_start_date'])) : 'N/A'; ?></td>
                                <td><?php echo ($row['event_end_date'] && $row['event_end_date'] != '0000-00-00') ? date('Y-m-d', strtotime($row['event_end_date'])) : 'N/A'; ?></td>
                                <td><?php echo htmlspecialchars($row['resource_person'] ?? ''); ?></td>
                                <td>₹<?php echo number_format($row['remuneration'] ?? 0, 2); ?></td>
                                <td class="text-center">
                                    <?php if(!empty($row['file_path'])): ?>
                                        <a href="<?php echo htmlspecialchars($row['file_path']); ?>" target="_blank" class="btn btn-sm btn-primary">
                                            <i class="fas fa-download"></i>
                                        </a>
                                    <?php else: ?>
                                        <span class="text-muted">—</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if($photos && $photos->num_rows > 0): ?>
                                        <div class="photo-gallery">
                                            <?php while($photo = $photos->fetch_assoc()): ?>
                                                <a href="<?php echo $photo['photo_path']; ?>" data-lightbox="event-<?php echo $id; ?>">
                                                    <img src="<?php echo $photo['photo_path']; ?>" class="gallery-thumb" alt="Event photo">
                                                </a>
                                            <?php endwhile; ?>
                                        </div>
                                    <?php else: ?>
                                        <span class="text-muted">No photos</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center">
                                    <a href="edit_event.php?id=<?php echo $id; ?>" class="btn btn-sm btn-warning">
                                        <i class="fas fa-edit"></i>
                                    </a>
                                    <a href="delete_event.php?id=<?php echo $id; ?>" class="btn btn-sm btn-danger" onclick="return confirm('Delete this event?')">
                                        <i class="fas fa-trash"></i>
                                    </a>
                                </td>
                            </tr>
                            <?php 
                                endwhile;
                            } else {
                                echo "<tr><td colspan='12' class='text-center'>No events found</td></tr>";
                            }
                            ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Import Modal -->
<div class="modal fade" id="importModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header" style="background: linear-gradient(135deg, #667eea, #764ba2); color: white;">
                <h5 class="modal-title"><i class="fas fa-file-excel me-2"></i> Import Events from Excel</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form action="import_events.php" method="POST" enctype="multipart/form-data">
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Select Excel File (.xlsx or .xls)</label>
                        <input type="file" name="excel_file" class="form-control" accept=".xlsx,.xls" required>
                        <div class="form-text mt-2">
                            <strong>Expected format:</strong> Event Name, Event Type, Department, Start Date, End Date, Description, Resource Person, Remuneration, Semester
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="import_excel" class="btn btn-premium">Import Events</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function showSection(sectionId) {
    // Hide all sections
    var sections = document.querySelectorAll('.section');
    for(var i = 0; i < sections.length; i++) {
        sections[i].classList.remove('active');
    }
    
    // Show selected section
    var selectedSection = document.getElementById(sectionId);
    if(selectedSection) {
        selectedSection.classList.add('active');
    }
    
    // Update active state in sidebar
    var navLinks = document.querySelectorAll('.sidebar-menu .nav-link');
    for(var i = 0; i < navLinks.length; i++) {
        navLinks[i].classList.remove('active');
    }
    
    // Find and activate the clicked link
    var clickedLink = event.currentTarget;
    clickedLink.classList.add('active');
    
    // Update page title
    var titles = {
        'dashboard': 'Dashboard',
        'addEvent': 'Add New Event',
        'allEvents': 'All Events'
    };
    var pageTitle = document.getElementById('pageTitle');
    if(pageTitle) {
        pageTitle.innerText = titles[sectionId] || 'Dashboard';
    }
    
    // Close mobile menu if open
    if (window.innerWidth <= 768) {
        var sidebar = document.getElementById('sidebar');
        if(sidebar) {
            sidebar.classList.remove('mobile-open');
        }
    }
}

function toggleMobileMenu() {
    var sidebar = document.getElementById('sidebar');
    if(sidebar) {
        sidebar.classList.toggle('mobile-open');
    }
}

function previewImages(input) {
    var preview = document.getElementById('imagePreview');
    if(preview) {
        preview.innerHTML = '';
        
        if (input.files) {
            for(var i = 0; i < input.files.length; i++) {
                var file = input.files[i];
                var reader = new FileReader();
                reader.onload = function(e) {
                    var img = document.createElement('img');
                    img.src = e.target.result;
                    img.className = 'preview-img';
                    preview.appendChild(img);
                }
                reader.readAsDataURL(file);
            }
        }
    }
}

// Initialize DataTable when DOM is ready
document.addEventListener('DOMContentLoaded', function() {
    if (typeof $ !== 'undefined' && $.fn.DataTable) {
        $('#eventsTable').DataTable({
            pageLength: 10,
            order: [[0, 'desc']],
            language: {
                search: "Search:",
                lengthMenu: "Show _MENU_ entries",
                info: "Showing _START% to _END% of _TOTAL% events"
            }
        });
    }
    
    // Lightbox options
    if(typeof lightbox !== 'undefined') {
        lightbox.option({
            'resizeDuration': 200,
            'wrapAround': true,
            'albumLabel': "Photo %1 of %2"
        });
    }
});

// Close sidebar on outside click for mobile
document.addEventListener('click', function(event) {
    if (window.innerWidth <= 768) {
        var sidebar = document.getElementById('sidebar');
        var menuBtn = document.querySelector('.mobile-menu-btn');
        if (sidebar && sidebar.classList.contains('mobile-open') && 
            !sidebar.contains(event.target) && menuBtn && !menuBtn.contains(event.target)) {
            sidebar.classList.remove('mobile-open');
        }
    }
});
</script>
</body>
</html>