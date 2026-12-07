<?php
session_start();
require_once 'config/db.php';

$currentRole = !empty($_SESSION['user_id']) ? ($_SESSION['role'] ?? '') : '';
if (!in_array($currentRole, ['super_admin', 'staff'], true)) {
    header('Location: index.php');
    exit;
}

$isSuperAdmin = ($currentRole === 'super_admin');

$staffName = $_SESSION['full_name'] ?? 'Staff';
$today = date('Y-m-d');$alert = '';
$selectedDate = $_GET['date'] ?? $today;
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $selectedDate)) {
    $selectedDate = $today;
}

$allowedTabs = ['overview', 'monitoring', 'guide', 'serving'];
$currentTab =$_GET['tab'] ?? 'overview';
if (!in_array($currentTab, $allowedTabs, true)) {$currentTab = 'overview';
}

function getPriorityLevel(string $classification): int {
    return match ($classification) {
        'Emergency' => 1,
        'Pregnant' => 2,
        'PWD' => 3,
        'Senior Citizen' => 4,
        default => 5,
    };
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['update_status'],$_POST['queue_id'], $_POST['new_status'])) {$queueId = (int) $_POST['queue_id'];$newStatus = $_POST['new_status'];$allowed = ['Waiting', 'In Progress', 'Completed', 'Cancelled'];

        if (in_array($newStatus,$allowed, true)) {
            $upd =$pdo->prepare('UPDATE queue_entries SET status = :status WHERE id = :id');
            $upd->execute(['status' =>$newStatus, 'id' => $queueId]);$alert = "Queue status updated to $newStatus.";
        }
    }
    
    if (isset($_POST['create_staff'])) {
        if (!$isSuperAdmin) {
            $alert = 'Only a Super Admin can create staff accounts.';
        } else {
            $staffFullName = trim($_POST['staff_full_name'] ?? '');
            $staffEmail = strtolower(trim($_POST['staff_email'] ?? ''));
            $staffPassword = $_POST['staff_password'] ?? '';

            if ($staffFullName === '' || $staffEmail === '' || strlen($staffPassword) < 8) {
                $alert = 'Please enter the staff member\'s full name, email, and a password of at least 8 characters.';
            } elseif (!filter_var($staffEmail, FILTER_VALIDATE_EMAIL)) {
                $alert = 'Please enter a valid email address for the staff account.';
            } elseif (!preg_match('/[A-Za-z]/', $staffPassword) || !preg_match('/\d/', $staffPassword)) {
                $alert = 'Staff password must include both letters and numbers.';
            } else {
                $checkStaff = $pdo->prepare('SELECT id FROM users WHERE email = :email LIMIT 1');
                $checkStaff->execute([':email' => $staffEmail]);

                if ($checkStaff->fetch()) {
                    $alert = 'An account with that email already exists.';
                } else {
                    $staffHash = password_hash($staffPassword, PASSWORD_DEFAULT);
                    $insStaff = $pdo->prepare(
                        'INSERT INTO users (full_name, email, password_hash, role) VALUES (:full_name, :email, :password_hash, :role)'
                    );
                    $insStaff->execute([
                        ':full_name' => $staffFullName,
                        ':email' => $staffEmail,
                        ':password_hash' => $staffHash,
                        ':role' => 'staff',
                    ]);
                    $alert = "Staff account created for {$staffFullName}.";
                }
            }
        }
    }

    if (isset($_POST['register_walkin'])) {
        $fullName = trim($_POST['full_name'] ?? '');
        $age = (int) ($_POST['age'] ?? 0);
        $sex =$_POST['sex'] ?? 'Male';
        $contactNo = trim($_POST['contact_no'] ?? '');
        $address = trim($_POST['address'] ?? '');
        $classification =$_POST['classification'] ?? 'Regular Patient';
        $serviceType = trim($_POST['service_type'] ?? 'General Consultation');

        if ($fullName !== '' && $age > 0 &&$contactNo !== '' && $address !== '') {$pdo->beginTransaction();
            try {
                $insPatient = $pdo->prepare( 'INSERT INTO patients (user_id, full_name, age, sex, contact_no, address, classification) VALUES (NULL, :full_name, :age, :sex, :contact_no, :address, :classification)' );$insPatient->execute([
                    'full_name' => $fullName,
                    'age' => $age,
                    'sex' => $sex,
                    'contact_no' => $contactNo,
                    'address' => $address,
                    'classification' => $classification
                ]);
                $patientId = (int)$pdo->lastInsertId();

                $countStmt =$pdo->prepare('SELECT COUNT(*) FROM queue_entries WHERE appointment_date = :today');
                $countStmt->execute(['today' =>$today]);
                $nextNum = ((int)$countStmt->fetchColumn()) + 1;
                $queueNumber = 'Q-' . str_pad((string) $nextNum, 3, '0', STR_PAD_LEFT);
                $priorityLevel = getPriorityLevel($classification);

                $queueNumber = generateServiceQueueNumber($pdo, $serviceType, $today);
                $insQueue = $pdo->prepare( 'INSERT INTO queue_entries (patient_id, queue_number, service_type, appointment_date, priority_level, status) VALUES (:patient_id, :queue_number, :service_type, :appointment_date, :priority_level, :status)' );$insQueue->execute([
                    'patient_id' => $patientId,
                    'queue_number' => $queueNumber,
                    'service_type' => $serviceType,
                    'appointment_date' => $today,
                    'priority_level' => $priorityLevel,
                    'status' => 'Waiting'
                ]);

                $pdo->commit();$alert = "Walk-in patient $fullName added to queue as $queueNumber.";
            } catch (Exception $e) {
                if ($pdo->inTransaction()) {$pdo->rollBack();
                }
                $alert = 'Error registering patient: ' .$e->getMessage();
            }
        }
    }
}

$activeStmt =$pdo->prepare(
    "SELECT q.id, q.queue_number, q.service_type, q.priority_level, q.status, q.created_at,
            p.full_name, p.age, p.sex, p.classification
     FROM queue_entries q
     INNER JOIN patients p ON q.patient_id = p.id
     WHERE q.appointment_date = :today
       AND q.status IN ('Waiting', 'In Progress')
     ORDER BY q.priority_level ASC, q.id ASC"
);
$activeStmt->execute(['today' =>$today]);
$activeQueue =$activeStmt->fetchAll();

$allTodayStmt = $pdo->prepare(
    "SELECT q.id, q.queue_number, q.service_type, q.priority_level, q.status, q.created_at,
            p.full_name, p.age, p.sex, p.classification
     FROM queue_entries q
     INNER JOIN patients p ON q.patient_id = p.id
     WHERE q.appointment_date = :selected_date
     ORDER BY FIELD(q.status, 'In Progress', 'Waiting', 'Completed', 'Cancelled'), q.priority_level ASC, q.id ASC"
);
$allTodayStmt->execute(['selected_date' => $selectedDate]);
$allTodayQueue = $allTodayStmt->fetchAll();

$activeCount = count($activeQueue);$waitingCount = 0;
$priorityCasesCount = 0;
$totalWaitMinutes = 0;
$priorityCounts = [1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 0];

foreach ($activeQueue as $index => &$entry) {
    $pLevel = (int)$entry['priority_level'];
    if (isset($priorityCounts[$pLevel])) {
        $priorityCounts[$pLevel]++;
    }
    if ($entry['status'] === 'Waiting') {$waitingCount++;
    }
    if ($pLevel <= 4) {$priorityCasesCount++;
    }
    $entry['est_wait'] =$index * 8;
    $totalWaitMinutes +=$entry['est_wait'];
}
unset($entry);

foreach ($activeQueue as $entry) {$estWaitById[(int) $entry['id']] = (int)$entry['est_wait'];
}

$avgWait =$activeCount > 0 ? (int) round($totalWaitMinutes / $activeCount) : 0;

$statusFilter = $_GET['status'] ?? 'ALL';$allowedStatuses = ['ALL', 'Waiting', 'In Progress', 'Completed', 'Cancelled'];
if (!in_array($statusFilter, $allowedStatuses, true)) {$statusFilter = 'ALL';
}

$filteredMonitoring = array_filter($allTodayQueue, function ($row) use ($statusFilter) {
    if ($statusFilter === 'ALL') {
        return true;
    }
    return $row['status'] ===$statusFilter;
});
$nowServingByService = [];

foreach ($allTodayQueue as $row) {
    $status = strtolower((string) ($row['status'] ?? ''));
    if (in_array($status, ['called', 'serving', 'now serving', 'in progress'], true)) {
        $serviceKey = $row['service_name']
            ?? $row['service_type']
            ?? $row['service']
            ?? $row['service_code']
            ?? 'General';
        $nowServingByService[$serviceKey][] = $row;
    }
}
?>
<!DOCTYPE html>
<html lang="en" translate="no">
<head>
  <meta charset="UTF-8" />
  <meta name="google" content="notranslate" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>CareFlow — Dashboard</title>
  <style>
    * { box-sizing: border-box; font-family: Arial, Helvetica, sans-serif; }
    body { margin: 0; background: #f3f6f8; color: #0f172a; display: flex; min-height: 100vh; }

    .sidebar {
      width: 250px;
      background: #132232;
      color: #ffffff;
      display: flex;
      flex-direction: column;
      justify-content: space-between;
      padding: 22px 16px;
      flex-shrink: 0;
    }
    .brand { padding: 6px 10px 20px; border-bottom: 1px solid rgba(255,255,255,0.1); }
    .brand strong { display: block; font-size: 18px; }
    .brand span { font-size: 12px; color: #94a3b8; }
    .nav { margin-top: 20px; display: flex; flex-direction: column; gap: 6px; }
    .nav a {
      color: #cbd5e1;
      text-decoration: none;
      padding: 11px 14px;
      border-radius: 9px;
      font-size: 14px;
      font-weight: bold;
    }
    .nav a:hover { background: rgba(255,255,255,0.08); color: #ffffff; }
    .nav a.active { background: rgba(255,255,255,0.16); color: #ffffff; }
    .staff-box {
      background: rgba(255,255,255,0.08);
      padding: 14px;
      border-radius: 12px;
      font-size: 13px;
    }
    .staff-box small { color: #94a3b8; display: block; font-size: 10px; letter-spacing: 0.8px; }
    .staff-box a { color: #cbd5e1; text-decoration: none; display: inline-block; margin-top: 10px; font-size: 13px; }

    .main { flex: 1; padding: 26px 32px; }
    .header {
      display: flex;
      justify-content: space-between;
      align-items: center;
      margin-bottom: 22px;
    }
    .header small { color: #15803d; font-weight: bold; font-size: 12px; }
    .header h1 { margin: 4px 0 0; font-size: 24px; }
    .header-actions { display: flex; gap: 12px; align-items: center; }
    .date-pill {
      background: #ffffff;
      padding: 8px 14px;
      border-radius: 10px;
      font-size: 13px;
      border: 1px solid #e2e8f0;
    }
    .btn-primary {
      background: #5b6e82;
      color: #ffffff;
      border: none;
      padding: 10px 16px;
      border-radius: 10px;
      font-weight: bold;
      cursor: pointer;
    }

    .metrics {
      display: grid;
      grid-template-columns: repeat(4, 1fr);
      gap: 16px;
      margin-bottom: 22px;
    }
    .metric-card {
      background: #ffffff;
      border-radius: 14px;
      padding: 18px 20px;
      box-shadow: 0 4px 14px rgba(15, 23, 42, 0.04);
    }
    .metric-card span { font-size: 13px; color: #64748b; }
    .metric-card strong { display: block; font-size: 30px; margin: 8px 0 4px; }
    .metric-card small { font-size: 12px; color: #94a3b8; }

    .card {
      background: #ffffff;
      border-radius: 14px;
      padding: 22px;
      box-shadow: 0 4px 14px rgba(15, 23, 42, 0.04);
      margin-bottom: 22px;
    }
    .table-top {
      display: flex;
      justify-content: space-between;
      align-items: center;
      margin-bottom: 16px;
      gap: 12px;
      flex-wrap: wrap;
    }
    .filter-pills { display: flex; gap: 6px; flex-wrap: wrap; }
    .pill-link {
      text-decoration: none;
      font-size: 12.5px;
      font-weight: bold;
      padding: 6px 12px;
      border-radius: 999px;
      background: #f1f5f9;
      color: #334155;
    }
    .pill-link.active { background: #132232; color: #ffffff; }
    .search-input {
      padding: 9px 14px;
      border: 1px solid #cbd5e1;
      border-radius: 9px;
      width: 240px;
      font-size: 13.5px;
    }
    table { width: 100%; border-collapse: collapse; font-size: 13.5px; }
    th, td { text-align: left; padding: 12px 10px; border-bottom: 1px solid #e2e8f0; }
    th { font-size: 11.5px; color: #64748b; text-transform: uppercase; background: #f8fafc; }
    .pill {
      padding: 4px 10px;
      border-radius: 999px;
      font-size: 12px;
      font-weight: bold;
      display: inline-block;
    }
    .p-1 { background: #fee2e2; color: #b91c1c; }
    .p-2 { background: #fce7f3; color: #be185d; }
    .p-3 { background: #ede9fe; color: #6d28d9; }
    .p-4 { background: #fef3c7; color: #b45309; }
    .p-5 { background: #e2e8f0; color: #334155; }
    .action-btn {
      border: none;
      padding: 6px 10px;
      border-radius: 6px;
      font-size: 12px;
      font-weight: bold;
      cursor: pointer;
      margin-right: 4px;
    }
    .btn-call { background: #dbeafe; color: #1d4ed8; }
    .btn-done { background: #dcfce7; color: #15803d; }
    .btn-cancel { background: #fee2e2; color: #b91c1c; }

    /* Priority Guide & Wait Info */
    .bottom-grid { display: grid; grid-template-columns: 2.2fr 1fr; gap: 18px; }
    .priority-list { display: grid; grid-template-columns: repeat(5, 1fr); gap: 10px; margin-top: 14px; }
    .p-box {
      border: 1px solid #e2e8f0;
      border-radius: 10px;
      padding: 12px;
      font-size: 12.5px;
    }
    .p-box strong { display: block; margin: 8px 0 4px; font-size: 13px; }
    .wait-card {
      background: #fef9c3;
      border-radius: 14px;
      padding: 20px;
      font-size: 13.5px;
      line-height: 1.5;
      color: #422006;
    }
    .guide-table { margin-top: 16px; }
    .alert {
      background: #f0fdf4;
      border: 1px solid #bbf7d0;
      color: #15803d;
      padding: 12px 14px;
      border-radius: 10px;
      margin-bottom: 16px;
      font-size: 14px;
    }

    /* Walk-in Registration Modal */
    .modal-backdrop {
      position: fixed;
      inset: 0;
      background: rgba(15, 23, 42, 0.5);
      display: none;
      align-items: center;
      justify-content: center;
      padding: 16px;
      z-index: 50;
    }
    .modal-backdrop.open { display: flex; }
    .modal {
      background: #ffffff;
      border-radius: 14px;
      padding: 24px;
      width: 100%;
      max-width: 480px;
    }
    .modal input, .modal select {
      width: 100%;
      padding: 9px 11px;
      margin-top: 4px;
      margin-bottom: 12px;
      border: 1px solid #cbd5e1;
      border-radius: 8px;
    }
    @media (max-width: 960px) {
      .metrics { grid-template-columns: repeat(2, 1fr); }
      .bottom-grid { grid-template-columns: 1fr; }
      .priority-list { grid-template-columns: repeat(2, 1fr); }
    }
  </style>
</head>
<body>
  <aside class="sidebar">
    <div>
      <div class="brand">
        <strong>CareFlow</strong>
        <span>Queue Management</span>
      </div>
      <nav class="nav">
        <a href="dashboard.php?tab=overview" class="<?= $currentTab === 'overview' ? 'active' : '' ?>">Dashboard</a>
        <a href="#" onclick="openModal(); return false;">+ Patient Registration</a>
        <a href="dashboard.php?tab=monitoring" class="<?= $currentTab === 'monitoring' ? 'active' : '' ?>">Queue Monitoring</a>
        <a href="dashboard.php?tab=guide" class="<?= $currentTab === 'guide' ? 'active' : '' ?>">Priority Guide</a>
        <a href="dashboard.php?tab=serving" class="<?= $currentTab === 'serving' ? 'active' : '' ?>">Now Serving</a>
      </nav>
    </div>

    <div class="staff-box">
      <small>SIGNED IN AS</small>
      <strong><?= htmlspecialchars($staffName) ?></strong><br />
      <span style="color:#94a3b8; font-size:12px;">Health center staff</span><br />
      <a href="logout.php">Sign out</a>
    </div>
  </aside>

  <main class="main">
    <div class="header">
      <div>
        <small>Bagong Silang Health Center</small>
        <h1>
          <?php
          echo match ($currentTab) {
              'monitoring' => 'Queue Monitoring',
              'guide' => 'Priority Assignment Guide',
              'serving' => 'Now Serving',
              default => 'Patient Queue Dashboard',
          };
          ?>
        </h1>
      </div>
      <div class="header-actions">
        <div class="date-pill">Today: <strong><?= date('M d, Y') ?></strong></div>
        <button class="btn-primary" onclick="openModal()">+ Register patient</button>
      </div>
    </div>

    <?php if ($alert !== ''): ?>
      <div class="alert"><?= htmlspecialchars($alert) ?></div>
    <?php endif; ?>

<?php
$servingRow = null;
if (!empty($activeQueue)) {
    foreach ($activeQueue as $qRow) {
        if (($qRow['status'] ?? '') === 'In Progress') {
            $servingRow = $qRow;
            break;
        }
    }
}
?>

    <?php if ($currentTab === 'overview'): ?>
  <h2 style="margin:0 0 4px;">Good day, <?= htmlspecialchars($staffName) ?></h2>
  <p style="margin:0 0 18px; color:#64748b; font-size:14px;">Here's the current flow at your health center.</p>

  <div class="card" style="margin-bottom: 16px; width: 100%;">
  <div style="display: flex; align-items: flex-start; justify-content: space-between; gap: 12px; margin-bottom: 12px;">
    <span class="pill p-1">NOW SERVING</span>
    <a href="dashboard.php?tab=serving" style="font-size: 13px; font-weight: 600; color: #1d4ed8; text-decoration: none; white-space: nowrap;">
      Manage in Now Serving Tab
    </a>
  </div>

  <div id="nowServingBoard" style="display: flex; flex-direction: column; gap: 12px;">
    <?php if (!empty($nowServingByService)): ?>
      <?php foreach ($nowServingByService as $serviceLabel => $servingList): ?>
        <?php foreach ($servingList as $item): ?>
          <?php
            $ticketLabel = $item['queue_number'] ?: ('#' . ($item['id'] ?? ''));
            $patientLabel = $item['full_name'] ?? 'Patient';
            $classLabel = $item['classification'] ?? '';
            $priorityNum = isset($item['priority_level']) ? (int) $item['priority_level'] : null;
            $metaParts = [];
            if ($classLabel !== '') {
                $metaParts[] = $classLabel;
            }
            if ($priorityNum !== null) {
                $metaParts[] = "Priority {$priorityNum}";
            }
            if (!empty($serviceLabel)) {
                $metaParts[] = (string) $serviceLabel;
            }
          ?>
          <div style="padding-bottom: 10px; border-bottom: 1px solid #f1f5f9;">
            <div style="font-size: 24px; line-height: 1.25; color: #0f172a;">
              <strong style="font-weight: 800;"><?= htmlspecialchars((string) $ticketLabel) ?></strong>
              <span style="font-weight: 500; color: #64748b;"> — </span>
              <span style="font-weight: 700; color: #0f172a;"><?= htmlspecialchars((string) $patientLabel) ?></span>
            </div>
            <?php if (!empty($metaParts)): ?>
              <div style="margin-top: 4px; font-size: 13.5px; color: #64748b;">
                <?= htmlspecialchars(implode(' • ', $metaParts)) ?>
              </div>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      <?php endforeach; ?>
    <?php elseif ($servingRow): ?>
      <div>
        <div style="font-size: 24px; line-height: 1.25; color: #0f172a;">
          <strong style="font-weight: 800;"><?= htmlspecialchars($servingRow['queue_number'] ?: ('#' . $servingRow['id'])) ?></strong>
          <span style="font-weight: 500; color: #64748b;"> — </span>
          <span style="font-weight: 700; color: #0f172a;"><?= htmlspecialchars($servingRow['full_name']) ?></span>
        </div>
        <div style="margin-top: 4px; font-size: 13.5px; color: #64748b;">
          <?= htmlspecialchars($servingRow['classification']) ?> (Priority <?= (int) $servingRow['priority_level'] ?>)
        </div>
      </div>
    <?php else: ?>
      <div style="font-size: 15px; color: #64748b; padding: 6px 0;">
        No patient is currently marked In Progress.
      </div>
    <?php endif; ?>
  </div>
</div>

  <section class="metrics">
  <div class="metric-card">
    <span>Active queue</span>
    <strong><?= $activeCount ?></strong>
    <small>patients in progress</small>
  </div>
  <div class="metric-card">
    <span>Waiting</span>
          <strong><?= $waitingCount ?></strong>
          <small>awaiting consultation</small>
        </div>
        <div class="metric-card">
          <span>Priority cases</span>
          <strong><?= $priorityCasesCount ?></strong>
          <small>emergency or pregnant</small>
        </div>
        <div class="metric-card">
          <span>Est. average wait</span>
          <strong><?= $avgWait ?> min</strong>
          <small>based on active queue</small>
        </div>
      </section>

      <?php if ($isSuperAdmin): ?>
  <section class="card" style="margin-top: 20px;">
    <h3 style="margin: 0 0 6px;">Create Staff Account</h3>
    <p style="margin: 0 0 14px; color: #64748b; font-size: 13px;">
      Super Admin control: add a new health center staff account.
    </p>
    <form method="POST" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 12px; align-items: end;">
      <div>
        <label style="display: block; font-size: 13px; margin-bottom: 4px;">Full Name</label>
        <input type="text" name="staff_full_name" required placeholder="e.g. Maria Santos" style="width: 100%; padding: 8px 10px;">
      </div>
      <div>
        <label style="display: block; font-size: 13px; margin-bottom: 4px;">Email Address</label>
        <input type="email" name="staff_email" required placeholder="staff@clinic.ph" style="width: 100%; padding: 8px 10px;">
      </div>
      <div>
        <label style="display: block; font-size: 13px; margin-bottom: 4px;">Temporary Password</label>
        <input type="password" name="staff_password" required minlength="8" placeholder="Min 8 chars, letters & numbers" style="width: 100%; padding: 8px 10px;">
      </div>
      <div>
        <button type="submit" name="create_staff" style="padding: 9px 16px; cursor: pointer;">
          + Create Staff
        </button>
      </div>
    </form>
  </section>
<?php endif; ?>

      <section class="card">
        <div class="table-top">
          <div>
            <h3 style="margin:0 0 4px;">Live queue monitoring</h3>
            <span style="color:#64748b; font-size:13px;">Priority order, wait time and patient status</span>
          </div>
          <input type="text" id="queueSearch" class="search-input" placeholder="Search patient or number..." onkeyup="filterQueue()" />
        </div>

        <div id="liveQueueContainer">
        <?php if (empty($activeQueue)): ?>
          <div style="text-align:center; padding:42px 16px; color:#64748b;">
            <strong>No patients in the queue</strong><br />
            <small>Register a patient to generate the first queue number.</small>
          </div>
        <?php else: ?>
          <table id="queueTable">
            <thead>
              <tr>
                <th>Queue No.</th>
                <th>Patient</th>
                <th>Classification</th>
                <th>Priority</th>
                <th>Est. Wait</th>
                <th>Status</th>
                <th>Action</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($activeQueue as $row): ?>
                <tr>
                  <td><strong><?= htmlspecialchars($row['queue_number'] ?: ('#' . $row['id'])) ?></strong></td>
                  <td>
                    <strong><?= htmlspecialchars($row['full_name']) ?></strong><br />
                    <small style="color:#64748b;"><?= (int) $row['age'] ?> yrs • <?= htmlspecialchars($row['sex']) ?> • <?= htmlspecialchars($row['service_type']) ?></small>
                  </td>
                  <td><?= htmlspecialchars($row['classification']) ?></td>
                  <td><span class="pill p-<?= (int) $row['priority_level'] ?>">Priority <?= (int) $row['priority_level'] ?></span></td>
                  <td><?= (int) $row['est_wait'] ?> min</td>
                  <td><strong><?= htmlspecialchars($row['status']) ?></strong></td>
                  <td>
                    <form method="POST" action="dashboard.php?tab=overview" style="display:inline;">
                      <input type="hidden" name="queue_id" value="<?= (int) $row['id'] ?>" />
                      <?php if ($row['status'] === 'Waiting'): ?>
                        <button type="submit" name="update_status" value="1" onclick="this.form.new_status.value='In Progress'" class="action-btn btn-call">Call</button>
                      <?php endif; ?>
                      <button type="submit" name="update_status" value="1" onclick="this.form.new_status.value='Completed'" class="action-btn btn-done">Complete</button>
                      <button type="submit" name="update_status" value="1" onclick="this.form.new_status.value='Cancelled'" class="action-btn btn-cancel">Cancel</button>
                      <input type="hidden" name="new_status" value="Completed" />
                    </form>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        <?php endif; ?>
        </div>
      </section>

      <section class="bottom-grid">
        <div class="card" style="margin-bottom:0;">
          <h3 style="margin:0 0 4px;">Priority assignment guide</h3>
          <span style="color:#64748b; font-size:13px;">Classification automatically determines queue order.</span>
          <div class="priority-list">
            <div class="p-box"><span class="pill p-1">1</span><strong>Emergency</strong><span style="color:#64748b;">Priority 1</span></div>
            <div class="p-box"><span class="pill p-2">2</span><strong>Pregnant</strong><span style="color:#64748b;">Priority 2</span></div>
            <div class="p-box"><span class="pill p-3">3</span><strong>PWD</strong><span style="color:#64748b;">Priority 3</span></div>
            <div class="p-box"><span class="pill p-4">4</span><strong>Senior Citizen</strong><span style="color:#64748b;">Priority 4</span></div>
            <div class="p-box"><span class="pill p-5">5</span><strong>Regular Patient</strong><span style="color:#64748b;">Priority 5</span></div>
          </div>
        </div>

        <div class="wait-card">
          <strong>Estimated wait time</strong>
          <p style="margin:8px 0 0;">Calculated from priority order and an average consultation time of 8 minutes. Emergency cases may adjust estimates.</p>
        </div>
      </section>

    <?php elseif ($currentTab === 'monitoring'): ?>
      <section class="card">
        <div class="table-top">
          <div>
            <h3 style="margin:0 0 4px;">Queue schedule &amp; controls (<?= date('M d, Y', strtotime($selectedDate)) ?>)</h3>
            <span style="color:#64748b; font-size:13px;">View today's active flow or check upcoming scheduled dates.</span>
          </div>
          <div style="display:flex; gap:10px; align-items:center; flex-wrap:wrap;">
            <form method="GET" action="dashboard.php" style="display:flex; align-items:center; gap:6px;">
              <input type="hidden" name="tab" value="monitoring" />
              <input type="hidden" name="status" value="<?= htmlspecialchars($statusFilter) ?>" />
              <input type="date" id="dateFilter" name="date" value="<?= htmlspecialchars($selectedDate) ?>" onchange="this.form.submit()" class="search-input" style="width:auto; padding:6px 10px;" />
            </form>
            <div class="filter-pills">
              <?php foreach ($allowedStatuses as $st): ?>
                <a href="dashboard.php?tab=monitoring&date=<?= urlencode($selectedDate) ?>&status=<?= urlencode($st) ?>" class="pill-link <?= $statusFilter === $st ? 'active' : '' ?>">
                  <?= $st === 'ALL' ? 'All' : $st ?>
                </a>
              <?php endforeach; ?>
            </div>
            <input type="text" id="queueSearch" class="search-input" placeholder="Search patient or number..." onkeyup="filterQueue()" />
          </div>
        </div>

        <?php if (empty($filteredMonitoring)): ?>
          <div style="text-align:center; padding:42px 16px; color:#64748b;">
            <strong>No queue records match this filter</strong><br />
            <small>Try switching status filters or registering a patient.</small>
          </div>
        <?php else: ?>
          <table id="queueTable">
            <thead>
              <tr>
                <th>Queue No.</th>
                <th>Patient</th>
                <th>Classification</th>
                <th>Priority</th>
                <th>Est. Wait</th>
                <th>Status</th>
                <th>Action</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($filteredMonitoring as $row): ?>
                <?php $rowWait = $estWaitById[(int) $row['id']] ?? 0; ?>
                <tr>
                  <td><strong><?= htmlspecialchars($row['queue_number']) ?></strong></td>
                  <td>
                    <strong><?= htmlspecialchars($row['full_name']) ?></strong><br />
                    <small style="color:#64748b;"><?= (int) $row['age'] ?> yrs • <?= htmlspecialchars($row['sex']) ?> • <?= htmlspecialchars($row['service_type']) ?></small>
                  </td>
                  <td><?= htmlspecialchars($row['classification']) ?></td>
                  <td><span class="pill p-<?= (int) $row['priority_level'] ?>">Priority <?= (int) $row['priority_level'] ?></span></td>
                  <td><?= in_array($row['status'], ['Waiting', 'In Progress'], true) ? $rowWait . ' min' : '—' ?></td>
                  <td><strong><?= htmlspecialchars($row['status']) ?></strong></td>
                  <td>
                    <form method="POST" action="dashboard.php?tab=monitoring&status=<?= urlencode($statusFilter) ?>" style="display:inline;">
                      <input type="hidden" name="queue_id" value="<?= (int) $row['id'] ?>" />
                      <?php if ($row['status'] === 'Waiting'): ?>
                        <button type="submit" name="update_status" value="1" onclick="this.form.new_status.value='In Progress'" class="action-btn btn-call">Call</button>
                      <?php endif; ?>
                      <?php if (in_array($row['status'], ['Waiting', 'In Progress'], true)): ?>
                        <button type="submit" name="update_status" value="1" onclick="this.form.new_status.value='Completed'" class="action-btn btn-done">Complete</button>
                        <button type="submit" name="update_status" value="1" onclick="this.form.new_status.value='Cancelled'" class="action-btn btn-cancel">Cancel</button>
                      <?php else: ?>
                        <span style="color:#94a3b8; font-size:12px;">Closed</span>
                      <?php endif; ?>
                      <input type="hidden" name="new_status" value="Completed" />
                    </form>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        <?php endif; ?>
      </section>

    <?php elseif ($currentTab === 'guide'): ?>
      <section class="bottom-grid">
        <div class="card" style="margin-bottom:0;">
          <h3 style="margin:0 0 4px;">Priority assignment rules</h3>
          <span style="color:#64748b; font-size:13px;">Patients are automatically ordered from Priority 1 (highest urgency) to Priority 5.</span>

          <table class="guide-table">
            <thead>
              <tr>
                <th>Level</th>
                <th>Classification</th>
                <th>Queue Order Rule</th>
                <th>Active Today</th>
              </tr>
            </thead>
            <tbody>
              <tr>
                <td><span class="pill p-1">Priority 1</span></td>
                <td><strong>Emergency</strong></td>
                <td>Attended immediately ahead of all other categories.</td>
                <td><strong><?= $priorityCounts[1] ?></strong></td>
              </tr>
              <tr>
                <td><span class="pill p-2">Priority 2</span></td>
                <td><strong>Pregnant</strong></td>
                <td>Priority maternal care after emergencies.</td>
                <td><strong><?= $priorityCounts[2] ?></strong></td>
              </tr>
              <tr>
                <td><span class="pill p-3">Priority 3</span></td>
                <td><strong>PWD</strong></td>
                <td>Persons with disabilities prioritized ahead of senior/regular queue.</td>
                <td><strong><?= $priorityCounts[3] ?></strong></td>
              </tr>
              <tr>
                <td><span class="pill p-4">Priority 4</span></td>
                <td><strong>Senior Citizen</strong></td>
                <td>Older adults prioritized ahead of regular walk-ins/appointments.</td>
                <td><strong><?= $priorityCounts[4] ?></strong></td>
              </tr>
              <tr>
                <td><span class="pill p-5">Priority 5</span></td>
                <td><strong>Regular Patient</strong></td>
                <td>Standard first-come, first-served order within Priority 5.</td>
                <td><strong><?= $priorityCounts[5] ?></strong></td>
              </tr>
            </tbody>
          </table>
        </div>

        <div class="wait-card">
          <strong>Estimated wait time</strong>
          <p style="margin:8px 0 12px;">Calculated from priority order and an average consultation time of 8 minutes. Emergency cases may adjust estimates.</p>
          <div style="background:rgba(255,255,255,0.65); padding:12px; border-radius:10px; font-size:12.5px;">
            <strong>Current Active Queue:</strong> <?= $activeCount ?> patient(s)<br />
            <strong>Current Avg. Wait:</strong> <?= $avgWait ?> min
          </div>
        </div>
      </section>

    <?php elseif ($currentTab === 'serving'): ?>
      <?php
$servingRows = [];
$waitingRows = [];
foreach ($activeQueue as $qRow) {
    if (($qRow['status'] ?? '') === 'In Progress') {
        $servingRows[] = $qRow;
    } elseif (($qRow['status'] ?? '') === 'Waiting') {
        $waitingRows[] = $qRow;
    }
}
?>
      <section class="bottom-grid">
        <div class="card" style="margin-bottom:0; text-align:center; padding:36px 24px;">
          <span class="pill p-1" style="margin-bottom:12px;">NOW SERVING</span>
          <?php if (!empty($servingRows)): ?>
  <div style="display: flex; flex-direction: column; gap: 14px; text-align: left; margin-top: 12px;">
    <?php foreach ($servingRows as $sRow): ?>
      <?php
        $sTicket = $sRow['queue_number'] ?: ('#' . ($sRow['id'] ?? ''));
        $sName = $sRow['full_name'] ?? 'Patient';
        $sClass = $sRow['classification'] ?? '';
        $sPrio = isset($sRow['priority_level']) ? (int) $sRow['priority_level'] : null;
        $sService = $sRow['service_name'] ?? $sRow['service'] ?? '';
        $meta = array_filter([
            $sClass,
            $sPrio !== null ? "Priority {$sPrio}" : '',
            $sService
        ]);
      ?>
      <div style="padding: 12px 14px; border: 1px solid #e2e8f0; border-left: 4px solid #ef4444; border-radius: 8px; background: #fff;">
        <div style="font-size: 28px; font-weight: 800; line-height: 1.2; color: #0f172a;">
          <?= htmlspecialchars((string) $sTicket) ?>
          <span style="font-size: 20px; font-weight: 700;">— <?= htmlspecialchars((string) $sName) ?></span>
        </div>
        <?php if (!empty($meta)): ?>
          <div style="margin-top: 4px; font-size: 13.5px; color: #64748b;">
            <?= htmlspecialchars(implode(' • ', $meta)) ?>
          </div>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>
  </div>
<?php else: ?>
  <div style="font-size: 16px; font-weight: 600; color: #64748b; margin-top: 8px;">
    No patient is currently marked In Progress.
  </div>
<?php endif; ?>

        <div class="card" style="margin-bottom:0;">
          <h3 style="margin:0 0 4px;">Next in Priority Queue</h3>
          <p style="color:#64748b; font-size:13px; margin:0 0 14px;">Sorted by priority level (1 = highest) and arrival time.</p>
          <?php if (empty($waitingRows)): ?>
            <p style="color:#64748b; font-size:13.5px;">No patients currently waiting.</p>
          <?php else: ?>
            <table>
              <thead>
                <tr>
                  <th>Queue No.</th>
                  <th>Patient</th>
                  <th>Priority</th>
                  <th>Action</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($waitingRows as$wRow): ?>
                  <tr>
                    <td><strong><?= htmlspecialchars($wRow['queue_number']) ?></strong></td>
                    <td><?= htmlspecialchars($wRow['full_name']) ?></td>
                    <td><span class="pill p-<?= (int) $wRow['priority_level'] ?>">P<?= (int) $wRow['priority_level'] ?></span></td>
                    <td>
                      <form method="POST" action="dashboard.php?tab=serving" style="display:inline;">
                        <input type="hidden" name="queue_id" value="<?= (int) $wRow['id'] ?>" />
                        <input type="hidden" name="new_status" value="In Progress" />
                        <button type="submit" name="update_status" value="1" class="action-btn btn-call">Call</button>
                      </form>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          <?php endif; ?>
          <div style="margin-top:16px;">
            <a href="queue_display.php" style="font-size:13px; color:#1d4ed8; font-weight:bold; text-decoration:none;">Open Lobby Monitor View &rarr;</a>
          </div>
        </div>
      </section>
    <?php endif; ?>
  </main>

  <!-- Walk-in Registration Modal -->
  <div class="modal-backdrop" id="walkinModal">
    <div class="modal">
      <h3 style="margin-top:0;">Register Walk-In Patient</h3>
      <form method="POST" action="dashboard.php?tab=<?= urlencode($currentTab) ?>">
        <label>Full Name</label>
        <input type="text" name="full_name" required />

        <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px;">
          <div>
            <label>Age</label>
            <input type="number" name="age" min="1" max="120" required />
          </div>
          <div>
            <label>Sex</label>
            <select name="sex">
              <option value="Male">Male</option>
              <option value="Female">Female</option>
              <option value="Other">Other</option>
            </select>
          </div>
        </div>

        <label>Contact Number</label>
        <input type="text" name="contact_no" required />

        <label>Address</label>
        <input type="text" name="address" value="Bagong Silang, Sucat, Muntinlupa" required />

        <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px;">
          <div>
            <label>Classification</label>
            <select name="classification">
              <option value="Regular Patient">Regular Patient</option>
              <option value="Senior Citizen">Senior Citizen</option>
              <option value="PWD">PWD</option>
              <option value="Pregnant">Pregnant</option>
              <option value="Emergency">Emergency</option>
            </select>
          </div>
          <div>
            <label for="service_type">Service</label>
<select id="service_type" name="service_type" required>
  <option value="Check-up">Check-up</option>
  <option value="Vaccine (For Kids)">Vaccine (For Kids)</option>
  <option value="Pneumonia Vaccine (Limited - Bagong Silang Residents Only)">
    Pneumonia Vaccine (Limited – Bagong Silang Residents Only)
  </option>
  <option value="Free Dental Check-up and Removal">
    Free Dental Check-up and Removal
  </option>
  <option value="Free Circumcision (Summer Only)">
    Free Circumcision (Summer Only)
  </option>
</select>
</div>
</div>

        <div style="display:flex; justify-content:flex-end; gap:10px; margin-top:8px;">
          <button type="button" onclick="closeModal()" style="padding:10px 14px; border:1px solid #cbd5e1; background:#fff; border-radius:8px; cursor:pointer;">Cancel</button>
          <button type="submit" name="register_walkin" class="btn-primary">Add to Queue</button>
        </div>
      </form>
    </div>
  </div>

  <script>
  function openModal() { document.getElementById('walkinModal').classList.add('open'); }
  function closeModal() { document.getElementById('walkinModal').classList.remove('open'); }

  function filterQueue() {
    const term = document.getElementById('queueSearch').value.toLowerCase();
    const rows = document.querySelectorAll('#queueTable tbody tr');
    rows.forEach(row => {
      row.style.display = row.textContent.toLowerCase().includes(term) ? '' : 'none';
    });
  }

  let isSubmittingForm = false;
  let isPickingDate = false;

  const dateInput = document.getElementById('dateFilter');
  if (dateInput) {
    dateInput.addEventListener('focus', () => { isPickingDate = true; });
    dateInput.addEventListener('click', () => { isPickingDate = true; });
    dateInput.addEventListener('blur', () => { isPickingDate = false; });
  }

  const ADMIN_SCROLL_KEY = 'careflow_admin_scroll_y';

  function saveAdminScrollPos() {
    sessionStorage.setItem(ADMIN_SCROLL_KEY, String(window.scrollY));
  }

  window.addEventListener('DOMContentLoaded', () => {
    const savedY = sessionStorage.getItem(ADMIN_SCROLL_KEY);
    if (savedY !== null) {
      const yPos = parseInt(savedY, 10);
      if (!Number.isNaN(yPos) && yPos > 0) {
        window.scrollTo({ top: yPos, behavior: 'instant' });
      }
      sessionStorage.removeItem(ADMIN_SCROLL_KEY);
    }
  });

  document.addEventListener('submit', () => {
    isSubmittingForm = true;
    saveAdminScrollPos();
  });

  async function refreshQueueQuietly() {
    const modalOpen = document.getElementById('walkinModal')?.classList.contains('open');
    const searchInput = document.getElementById('queueSearch');
    const typingInSearch = searchInput && document.activeElement === searchInput && searchInput.value.trim() !== '';
    const dateFocused = dateInput && document.activeElement === dateInput;

    if (modalOpen || typingInSearch || isSubmittingForm || isPickingDate || dateFocused) {
      return;
    }

    try {
      const response = await fetch(window.location.href, { cache: 'no-store' });
      if (!response.ok) return;

      const htmlText = await response.text();
      const parser = new DOMParser();
      const doc = parser.parseFromString(htmlText, 'text/html');

      const newQueueContainer = doc.getElementById('liveQueueContainer');
      const currentQueueContainer = document.getElementById('liveQueueContainer');
      if (newQueueContainer && currentQueueContainer) {
        currentQueueContainer.innerHTML = newQueueContainer.innerHTML;
        filterQueue();
      }

      const newServingBoard = doc.getElementById('nowServingBoard');
      const currentServingBoard = document.getElementById('nowServingBoard');
      if (newServingBoard && currentServingBoard) {
        currentServingBoard.innerHTML = newServingBoard.innerHTML;
      }

      const newMetrics = doc.querySelector('.metrics');
      const currentMetrics = document.querySelector('.metrics');
      if (newMetrics && currentMetrics) {
        currentMetrics.innerHTML = newMetrics.innerHTML;
      }
    } catch (err) {
    }
  }

  setInterval(refreshQueueQuietly, 3000);
</script>
</body>
</html>

