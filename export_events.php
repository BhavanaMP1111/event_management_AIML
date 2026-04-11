<?php
session_start();
if(!isset($_SESSION['admin'])){
    exit('Unauthorized access.');
}
include 'db.php';

// Get filter parameters
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$department = isset($_GET['department']) ? trim($_GET['department']) : '';
$status = isset($_GET['status']) ? trim($_GET['status']) : '';

// Base query
$sql = "SELECT * FROM events WHERE 1=1";
$params = [];
$types = "";

// Apply global search (now includes department and semester)
if(!empty($search)){
    $sql .= " AND (event_name LIKE ? OR event_type LIKE ? OR resource_person LIKE ? OR department LIKE ? OR sem LIKE ?)";
    $like = "%$search%";
    $params[] = $like; // event_name
    $params[] = $like; // event_type
    $params[] = $like; // resource_person
    $params[] = $like; // department
    $params[] = $like; // semester
    $types .= "sssss";
}

// Apply exact department filter (if a separate dropdown is used)
if(!empty($department)){
    $sql .= " AND department = ?";
    $params[] = $department;
    $types .= "s";
}

// Apply status filter
if(!empty($status)){
    $today = date('Y-m-d');
    if($status == 'upcoming'){
        $sql .= " AND event_start_date > ?";
        $params[] = $today;
        $types .= "s";
    } elseif($status == 'ongoing'){
        $sql .= " AND event_start_date <= ? AND event_end_date >= ?";
        $params[] = $today;
        $params[] = $today;
        $types .= "ss";
    } elseif($status == 'completed'){
        $sql .= " AND event_end_date < ?";
        $params[] = $today;
        $types .= "s";
    }
}

// Prepare and execute
$stmt = $conn->prepare($sql);
if(!empty($params)){
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$result = $stmt->get_result();

// Set Excel headers
header('Content-Type: application/vnd.ms-excel');
header('Content-Disposition: attachment; filename="filtered_events_'.date('Y-m-d').'.xls"');

// Output column headers
echo "ID\tEvent Type\tSemester\tDepartment\tEvent Name\tStart Date\tEnd Date\tResource Person\tRemuneration\tDocument Path\tGallery Folder\n";

// Output data rows
while($row = $result->fetch_assoc()){
    $gallery_folder = "uploads/events/{$row['id']}/gallery/";
    $doc_path = !empty($row['file_path']) ? $row['file_path'] : 'No document';
    $gallery_exists = is_dir($gallery_folder) ? $gallery_folder : 'No gallery';
    
    echo implode("\t", [
        $row['id'],
        $row['event_type'],
        $row['sem'],
        $row['department'],
        $row['event_name'],
        $row['event_start_date'],
        $row['event_end_date'],
        $row['resource_person'],
        $row['remuneration'],
        $doc_path,
        $gallery_exists
    ]) . "\n";
}
exit;
?>