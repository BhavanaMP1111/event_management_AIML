<?php
session_start();
require_once "db.php"; // DB connection

// --- Get month/year from query OR default to current ---
$month = isset($_GET['month']) ? intval($_GET['month']) : date("n");
$year  = isset($_GET['year']) ? intval($_GET['year']) : date("Y");

// Handle month overflow/underflow
if ($month < 1) { $month = 12; $year--; }
if ($month > 12) { $month = 1; $year++; }

// First and last day of month
$firstDayOfMonth = date("Y-m-01", strtotime("$year-$month-01"));
$lastDayOfMonth  = date("Y-m-t", strtotime("$year-$month-01"));

// --- Fetch events for this month ---
$sql = "
  SELECT id, event_name, event_start_date, event_end_date
  FROM events
  WHERE (event_start_date BETWEEN ? AND ?)
     OR (event_end_date   BETWEEN ? AND ?)
  ORDER BY event_start_date ASC
";
$stmt = $conn->prepare($sql);
$stmt->bind_param("ssss", $firstDayOfMonth, $lastDayOfMonth, $firstDayOfMonth, $lastDayOfMonth);
$stmt->execute();
$result = $stmt->get_result();

$events = [];
while ($row = $result->fetch_assoc()) {
    $events[] = $row;
}
$stmt->close();

// --- Calendar setup ---
$daysInMonth   = date("t", strtotime($firstDayOfMonth));
$startDayOfWeek = date("w", strtotime($firstDayOfMonth)); // 0 (Sun) - 6 (Sat)

// Prepare lookup array (ONLY start dates highlighted)
// Prepare lookup array (handle multi-day events)
$highlightedDays = [];

foreach ($events as $event) {

    $start = strtotime($event['event_start_date']);
    $end   = strtotime($event['event_end_date']);

    for ($date = $start; $date <= $end; $date = strtotime("+1 day", $date)) {

        $d = date("Y-m-d", $date);

        if (!isset($highlightedDays[$d])) {
            $highlightedDays[$d] = [];
        }

        $today = strtotime(date("Y-m-d"));

        if ($today < $start) {
            $event['status'] = "upcoming";
        } elseif ($today > $end) {
            $event['status'] = "completed";
        } else {
            $event['status'] = "live";
        }

        $highlightedDays[$d][] = $event;
    }
}
// Today
$today = date("Y-m-d");
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0, shrink-to-fit=no">
  <title>Event Calendar</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
  <style>
    :root {
      --mobile-breakpoint: 768px;
    }
    
    body { 
      background: #f4f6f9; 
      font-family: "Segoe UI", Tahoma, sans-serif; 
      padding: 10px;
    }
    
    .calendar-container {
      position: relative;
      width: 100%;
      max-width: 1200px;
      margin: 10px auto;
    }
    
    .calendar { 
      width: 100%; 
      border-radius: 12px; 
      overflow: hidden; 
      font-size: 0.9rem;
    }
    
    .calendar th { 
      background: #212529; 
      color: #fff; 
      text-align: center; 
      padding: 10px 5px; 
      font-size: 0.85rem;
      font-weight: 600;
    }
    
    .calendar td { 
      transition: all 0.2s ease;
      height: 95px; 
      vertical-align: top; 
      text-align: center; 
      font-size: 1rem; 
      font-weight: 500; 
      border-radius: 8px; 
      transition: 0.2s; 
      padding: 5px;
      position: relative;
    }
    
    .calendar td:hover { 
       transform:scale(1.03);
      background: #e9ecef; 
      cursor: pointer; 
    }
    
    .event-day { 
      background: #0d6efd !important; 
      color: #fff !important; 
      border-radius: 10px; 
      font-weight: bold; 
    }
    
.today{
  box-shadow: inset 0 0 0 2px #198754;
  border-radius:10px;
}
    
    .btn-back { 
      display: block; 
      width: 100%;
      max-width: 220px; 
      margin: 15px auto; 
      padding: 10px;
    }
    
    .month-box {
      background: #fff;
      border: 2px solid #0d6efd;
      border-radius: 12px;
      padding: 12px 15px;
      font-size: 1.1rem;
      font-weight: bold;
      text-align: center;
      color: #0d6efd;
      margin: 15px 0;
      width: 100%;
    }
    
    /* Navigation buttons */
    .nav-buttons {
      display: flex;
      justify-content: space-between;
      align-items: center;
      margin-bottom: 15px;
      flex-wrap: wrap;
      gap: 10px;
    }
    
    .nav-btn {
      flex: 1;
      min-width: 120px;
      max-width: 200px;
      padding: 8px 12px;
      font-size: 0.9rem;
    }
    
    .month-title {
      flex: 2;
      text-align: center;
      min-width: 200px;
      font-size: 1.2rem;
      font-weight: bold;
      color: #0d6efd;
    }
    
    /* Mobile-specific styles */
    @media (max-width: 768px) {
      body {
        padding: 5px;
      }
      
      .calendar-container {
        margin: 5px auto;
      }
      
      .calendar th {
        padding: 8px 3px;
        font-size: 0.75rem;
      }
      
      .calendar td {
        height: 60px;
        font-size: 0.9rem;
        padding: 3px;
      }
      
      .calendar {
        font-size: 0.8rem;
      }
      
      .month-box {
        font-size: 1rem;
        padding: 10px;
        margin: 10px 0;
      }
      
      .nav-buttons {
        flex-direction: column;
        gap: 8px;
      }
      
      .nav-btn {
        width: 100%;
        max-width: none;
        order: 2;
      }
      
      .month-title {
        order: 1;
        font-size: 1.1rem;
        min-width: auto;
        width: 100%;
      }
      
      h2.text-center {
        font-size: 1.5rem;
        margin: 10px 0;
      }
    }
    
    @media (max-width: 480px) {
      .calendar td {
        height: 50px;
        font-size: 0.8rem;
      }
      
      .calendar th {
        font-size: 0.7rem;
        padding: 6px 2px;
      }
      
      .month-box {
        font-size: 0.9rem;
        padding: 8px;
      }
      
      .btn-back {
        padding: 8px;
        font-size: 0.9rem;
      }
    }
    
    /* Event indicator dot for mobile */
    .event-indicator {
      position: absolute;
      bottom: 3px;
      left: 50%;
      transform: translateX(-50%);
      width: 6px;
      height: 6px;
      background-color: #ff6b6b;
      border-radius: 50%;
    }

.day-number{
  font-weight:bold;
  font-size:16px;
  text-align:center;
  margin-bottom:4px;
}

.event-title{
  font-size:11px;
  font-weight:600;
  text-align:center;
  margin-top:4px;
  overflow:hidden;
  text-overflow:ellipsis;
  white-space:nowrap;
  width:100%;
}

.event-indicator{
  position:absolute;
  bottom:6px;
  left:50%;
  transform:translateX(-50%);
  width:8px;
  height:8px;
  border-radius:50%;
}
    
    .event-day .event-indicator {
      background-color: #fff;
    }
    
    /* Ensure table is responsive */
    .table-responsive {
      border-radius: 12px;
      overflow: hidden;
    }
    
    /* Modal mobile optimization */
    @media (max-width: 576px) {
      .modal-dialog {
        margin: 10px;
      }
      
      .modal-content {
        font-size: 0.9rem;
      }
    }
  </style>
</head>
<body>
  <div class="container-fluid">
    <h2 class="text-center my-3">📅 Event Calendar</h2>

    <a href="admin_dashboard.php" class="btn btn-dark btn-back">⬅ Back to Dashboard</a>

    <div class="calendar-container">
      <!-- Navigation buttons -->
      <div class="nav-buttons">
        <a href="?month=<?php echo $month-1; ?>&year=<?php echo $year; ?>" class="btn btn-secondary nav-btn">&laquo; Previous Month</a>
        
        <div class="month-title">
          <?php echo date("F Y", strtotime($firstDayOfMonth)); ?>
        </div>
        
        <a href="?month=<?php echo $month+1; ?>&year=<?php echo $year; ?>" class="btn btn-secondary nav-btn">Next Month &raquo;</a>
      </div>

      <!-- Calendar Table -->
      <div class="table-responsive">
        <table class="table table-bordered calendar bg-white">
          <thead>
            <tr>
              <th>Sun</th>
              <th>Mon</th>
              <th>Tue</th>
              <th>Wed</th>
              <th>Thu</th>
              <th>Fri</th>
              <th>Sat</th>
            </tr>
          </thead>
          <tbody>
            <tr>
            <?php
            // Empty cells before first day
            for ($i = 0; $i < $startDayOfWeek; $i++) {
                echo "<td></td>";
            }

            // Print days
            for ($day = 1; $day <= $daysInMonth; $day++) {
                $currentDate = date("Y-m-", strtotime($firstDayOfMonth)) . str_pad($day, 2, "0", STR_PAD_LEFT);

                $classes = [];
                if (isset($highlightedDays[$currentDate])) $classes[] = "event-day";
                if ($currentDate === $today) $classes[] = "today";

                $classStr = empty($classes) ? "" : "class='" . implode(" ", $classes) . "'";




$eventIndicator = "";
$eventName = "";

if (isset($highlightedDays[$currentDate])) {

    $event = $highlightedDays[$currentDate][0];

    $status = $event['status'];

    if ($status == "live") {
        $eventIndicator = '<div class="event-indicator" style="background:#198754;"></div>'; // green
    }
    elseif ($status == "completed") {
        $eventIndicator = '<div class="event-indicator" style="background:#dc3545;"></div>'; // red
    }
    else {
        $eventIndicator = '<div class="event-indicator" style="background:#ffc107;"></div>'; // yellow
    }

    $eventName = "<div class='event-title'>".$event['event_name']."</div>";
}



                
echo "<td $classStr data-date='$currentDate'>
        <div class='day-number'>$day</div>
        $eventName
        $eventIndicator
      </td>";


                // New row every 7 days
                if ((($day + $startDayOfWeek) % 7) == 0) {
                    echo "</tr><tr>";
                }
            }

            // Empty cells after last day
            $remaining = (7 - (($daysInMonth + $startDayOfWeek) % 7)) % 7;
            for ($i = 0; $i < $remaining; $i++) {
                echo "<td></td>";
            }
            ?>
            </tr>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <!-- Modal -->
  <div class="modal fade" id="eventModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
      <div class="modal-content">
        <div class="modal-header bg-primary text-white">
          <h5 class="modal-title">Event Details - <span id="modalDate"></span></h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body" id="modalBody">
          <div id="noEvents" class="text-center text-muted" style="display: none;">
            No events found for this date.
          </div>
          <div id="eventsList"></div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
        </div>
      </div>
    </div>
  </div>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
  <script>
    // Embed PHP events in JS
    var events = <?php echo json_encode($highlightedDays); ?>;

    // Make all cells clickable, not just event days
    document.querySelectorAll('.calendar td').forEach(function(cell) {
      cell.addEventListener('click', function() {
        var date = this.getAttribute('data-date');
        var dayNumber = this.textContent.trim();
        
        if (!date) return; // Skip empty cells
        
        var modalBody = document.getElementById('modalBody');
        var eventsList = document.getElementById('eventsList');
        var noEvents = document.getElementById('noEvents');
        var modalDate = document.getElementById('modalDate');
        
        // Set modal date title
        modalDate.textContent = date;
        
        // Clear previous content
        eventsList.innerHTML = "";
        noEvents.style.display = "none";
        
        if (events[date] && events[date].length > 0) {
          events[date].forEach(function(ev) {
            eventsList.innerHTML += `
              <div class="card mb-2">
                <div class="card-body">
                  <h6 class="card-title">${ev.event_name}</h6>
                  <p class="card-text mb-1"><small class="text-muted">Start:</small> ${ev.event_start_date}</p>
                  <p class="card-text mb-0"><small class="text-muted">End:</small> ${ev.event_end_date}</p>
                </div>
              </div>
            `;
          });
        } else {
          noEvents.style.display = "block";
        }

        var myModal = new bootstrap.Modal(document.getElementById('eventModal'));
        myModal.show();
      });
    });
    
    // Add touch feedback for mobile
    document.querySelectorAll('.calendar td').forEach(function(cell) {
      cell.addEventListener('touchstart', function() {
        this.style.transform = 'scale(0.95)';
      });
      
      cell.addEventListener('touchend', function() {
        this.style.transform = 'scale(1)';
      });
    });
  </script>
</body>
</html>