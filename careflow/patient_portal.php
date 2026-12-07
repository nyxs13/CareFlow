<?php
session_start();
require_once 'config/db.php';

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'patient') {
    header('Location: index.php');
    exit;
}

$userId = (int) $_SESSION['user_id'];
$patientNameSession = $_SESSION['full_name'] ?? 'Patient';
$today = date('Y-m-d');
$message = $_SESSION['flash_message'] ?? '';
$error = $_SESSION['flash_error'] ?? '';
unset($_SESSION['flash_message'], $_SESSION['flash_error']);

function getPatientPriorityLevel(string $classification): int {
    return match ($classification) {
        'Emergency' => 1,
        'Pregnant' => 2,
        'PWD' => 3,
        'Senior Citizen' => 4,
        default => 5,
    };
}

$patStmt = $pdo->prepare('SELECT * FROM patients WHERE user_id = :user_id LIMIT 1');
$patStmt->execute(['user_id' => $userId]);
$patient = $patStmt->fetch();

if (!$patient) {
    $insertPat = $pdo->prepare(
        'INSERT INTO patients (user_id, full_name, age, sex, contact_no, address, classification)
         VALUES (:user_id, :full_name, 18, :sex, :contact_no, :address, :classification)'
    );
    $insertPat->execute([
        'user_id' => $userId,
        'full_name' => $patientNameSession,
        'sex' => 'Male',
        'contact_no' => '',
        'address' => 'Bagong Silang, Sucat, Muntinlupa',
        'classification' => 'Regular Patient',
    ]);

    $patStmt->execute(['user_id' => $userId]);
    $patient = $patStmt->fetch();
}

function generateServiceQueueNumber(PDO $pdo, string $serviceType, string $appointmentDate): string
{
    $prefixMap = [
        'Check-up' => 'CHK',
        'Vaccine (For Kids)' => 'VAC',
        'Pneumonia Vaccine (Limited - Bagong Silang Residents Only)' => 'PNU',
        'Free Dental Check-up and Removal' => 'DEN',
        'Free Circumcision (Summer Only)' => 'CIR',
    ];

    $prefix = $prefixMap[$serviceType] ?? 'GEN';

    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM queue_entries WHERE service_type = :service_type AND appointment_date = :appointment_date'
    );
    $stmt->execute([
        ':service_type' => $serviceType,
        ':appointment_date' => $appointmentDate,
    ]);

    $nextNumber = ((int) $stmt->fetchColumn()) + 1;

    return sprintf('%s-%03d', $prefix, $nextNumber);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['update_profile'])) {
        $fullName = trim($_POST['full_name'] ?? '');
        $age = (int) ($_POST['age'] ?? 0);
        $sex = $_POST['sex'] ?? 'Male';
        $contactNo = trim($_POST['contact_no'] ?? '');
        $address = trim($_POST['address'] ?? '');
        $classification = $_POST['classification'] ?? 'Regular Patient';
        $newPriority = getPatientPriorityLevel($classification);

        if ($fullName !== '' && $age > 0 && $contactNo !== '' && $address !== '') {
            $pdo->beginTransaction();
            try {
                $updPatient = $pdo->prepare(
                    'UPDATE patients
                     SET full_name = :full_name,
                         age = :age,
                         sex = :sex,
                         contact_no = :contact_no,
                         address = :address,
                         classification = :classification
                     WHERE user_id = :user_id'
                );
                $updPatient->execute([
                    'full_name' => $fullName,
                    'age' => $age,
                    'sex' => $sex,
                    'contact_no' => $contactNo,
                    'address' => $address,
                    'classification' => $classification,
                    'user_id' => $userId,
                ]);

                $updQueue = $pdo->prepare(
                    "UPDATE queue_entries q
                     INNER JOIN patients p ON q.patient_id = p.id
                     SET q.priority_level = :priority_level
                     WHERE p.user_id = :user_id
                       AND q.status = 'Waiting'"
                );
                $updQueue->execute([
                    'priority_level' => $newPriority,
                    'user_id' => $userId,
                ]);

                $pdo->commit();
                $_SESSION['full_name'] = $fullName;
                $message = 'Your personal details have been updated.';
            } catch (Exception $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $error = 'Could not update personal details: ' . $e->getMessage();
            }
        } else {
            $error = 'Please fill in your full name, valid age, contact number, and address.';
        }
    }

    if (isset($_POST['cancel_appointment'], $_POST['queue_id'])) {
        $queueId = (int) $_POST['queue_id'];

        $cancelStmt = $pdo->prepare(
            "UPDATE queue_entries q
             INNER JOIN patients p ON q.patient_id = p.id
             SET q.status = 'Cancelled'
             WHERE q.id = :queue_id
               AND p.user_id = :user_id
               AND q.status = 'Waiting'"
        );
        $cancelStmt->execute([
            'queue_id' => $queueId,
            'user_id' => $userId,
        ]);

        if ($cancelStmt->rowCount() > 0) {
            $message = 'Your appointment has been cancelled.';
        } else {
            $error = 'Only Waiting appointments can be cancelled.';
        }
    }

    if (isset($_POST['book_queue'])) {
        $patStmt->execute(['user_id' => $userId]);
        $currentPat = $patStmt->fetch();

        $serviceType = trim($_POST['service_type'] ?? 'General Consultation');
        $appointmentDate = trim($_POST['appointment_date'] ?? $today);
        if ($appointmentDate === '') {
            $appointmentDate = $today;
        }

        $classification = $currentPat['classification'] ?? 'Regular Patient';
        $priorityLevel = getPatientPriorityLevel($classification);

        $queueNumber = generateServiceQueueNumber($pdo, $serviceType, $appointmentDate);

        $insQueue = $pdo->prepare(
            'INSERT INTO queue_entries (patient_id, queue_number, service_type, appointment_date, priority_level, status)
             VALUES (:patient_id, :queue_number, :service_type, :appointment_date, :priority_level, :status)'
        );
        $insQueue->execute([
            'patient_id' => (int) $currentPat['id'],
            'queue_number' => $queueNumber,
            'service_type' => $serviceType,
            'appointment_date' => $appointmentDate,
            'priority_level' => $priorityLevel,
            'status' => 'Waiting',
        ]);

        $message = "Queue ticket $queueNumber booked for $appointmentDate.";
    }

    $patStmt->execute(['user_id' => $userId]);
    $patient = $patStmt->fetch();

    if ($message !== '') {
        $_SESSION['flash_message'] = $message;
    }
    if ($error !== '') {
        $_SESSION['flash_error'] = $error;
    }
    header('Location: patient_portal.php');
    exit;
}

$apptStmt = $pdo->prepare(
    'SELECT q.id, q.queue_number, q.service_type, q.appointment_date, q.priority_level, q.status, q.created_at
     FROM queue_entries q
     INNER JOIN patients p ON q.patient_id = p.id
     WHERE p.user_id = :user_id
     ORDER BY q.appointment_date DESC, q.id DESC'
);
$apptStmt->execute(['user_id' => $userId]);
$myAppointments = $apptStmt->fetchAll();

$waitEstimates = [];
foreach ($myAppointments as $appt) {
    if ($appt['status'] === 'Waiting') {
        $aheadStmt = $pdo->prepare(
            "SELECT COUNT(*)
             FROM queue_entries
             WHERE appointment_date = :appt_date
               AND status IN ('Waiting', 'In Progress')
               AND (priority_level < :prio OR (priority_level = :prio2 AND id < :qid))"
        );
        $aheadStmt->execute([
            'appt_date' => $appt['appointment_date'],
            'prio' => (int) $appt['priority_level'],
            'prio2' => (int) $appt['priority_level'],
            'qid' => (int) $appt['id'],
        ]);
        $aheadCount = (int) $aheadStmt->fetchColumn();
        $waitEstimates[(int) $appt['id']] = $aheadCount * 8;
    }
}
?>
<!DOCTYPE html>
<html lang="en" translate="no">
<head>
  <meta charset="UTF-8" />
  <meta name="google" content="notranslate" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>CareFlow — Patient Portal</title>
  <style>
    * { box-sizing: border-box; font-family: Arial, Helvetica, sans-serif; }
    body { margin: 0; background: #f3f6f8; color: #0f172a; display: flex; min-height: 100vh; }

    .sidebar {
      width: 240px;
      background: #132232;
      color: #ffffff;
      display: flex;
      flex-direction: column;
      justify-content: space-between;
      padding: 22px 16px;
      flex-shrink: 0;
    }
    .brand strong { display: block; font-size: 18px; }
    .brand span { font-size: 12px; color: #94a3b8; }
    .user-box {
      background: rgba(255,255,255,0.08);
      padding: 14px;
      border-radius: 12px;
      font-size: 13px;
    }
    .user-box a { color: #cbd5e1; text-decoration: none; display: inline-block; margin-top: 10px; }

    .main { flex: 1; padding: 26px 32px; max-width: 1200px; }
    .grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 22px; }
    .card {
      background: #ffffff;
      border-radius: 14px;
      padding: 22px;
      box-shadow: 0 4px 14px rgba(15, 23, 42, 0.04);
      margin-bottom: 22px;
    }
    label { display: block; font-size: 13px; font-weight: bold; margin-top: 10px; }
    input, select {
      width: 100%;
      padding: 9px 12px;
      margin-top: 5px;
      border: 1px solid #cbd5e1;
      border-radius: 9px;
      font-size: 14px;
    }
    .btn {
      background: #132232;
      color: #ffffff;
      border: none;
      padding: 10px 16px;
      border-radius: 9px;
      font-weight: bold;
      cursor: pointer;
      margin-top: 14px;
      font-size: 13.5px;
    }
    .btn-cancel {
      background: #fee2e2;
      color: #b91c1c;
      border: none;
      padding: 6px 11px;
      border-radius: 7px;
      font-weight: bold;
      cursor: pointer;
      font-size: 12px;
    }
    table { width: 100%; border-collapse: collapse; font-size: 13.5px; margin-top: 10px; }
    th, td { text-align: left; padding: 11px 10px; border-bottom: 1px solid #e2e8f0; }
    th { font-size: 11.5px; color: #64748b; text-transform: uppercase; background: #f8fafc; }
    .alert-ok {
      background: #f0fdf4;
      border: 1px solid #bbf7d0;
      color: #15803d;
      padding: 12px 14px;
      border-radius: 10px;
      margin-bottom: 16px;
      font-size: 14px;
    }
    .alert-err {
      background: #fef2f2;
      border: 1px solid #fecaca;
      color: #b91c1c;
      padding: 12px 14px;
      border-radius: 10px;
      margin-bottom: 16px;
      font-size: 14px;
    }
    @media (max-width: 900px) {
      body { flex-direction: column; }
      .sidebar { width: 100%; }
      .grid-2 { grid-template-columns: 1fr; }
    }
    .modal-backdrop {
  position: fixed;
  inset: 0;
  background: rgba(15, 23, 42, 0.55);
  display: none;
  align-items: center;
  justify-content: center;
  padding: 16px;
  z-index: 60;
}
.modal-backdrop.open { display: flex; }
.modal-card {
  background: #ffffff;
  border-radius: 14px;
  padding: 24px;
  width: 100%;
  max-width: 420px;
  box-shadow: 0 18px 40px rgba(15, 23, 42, 0.22);
}
.modal-actions {
  display: flex;
  justify-content: flex-end;
  gap: 10px;
  margin-top: 20px;
}
.btn-secondary {
  background: #f1f5f9;
  color: #334155;
  border: none;
  padding: 9px 14px;
  border-radius: 8px;
  font-weight: bold;
  cursor: pointer;
  font-size: 13px;
}
  </style>
</head>
<body>
  <aside class="sidebar">
    <div class="brand">
      <strong>CareFlow</strong>
      <span>Bagong Silang Health Center</span>
    </div>
    <div class="user-box">
      <small style="color:#94a3b8; font-size:10px;">PATIENT PORTAL</small><br />
      <strong><?= htmlspecialchars($patient['full_name'] ?? $patientNameSession) ?></strong><br />
      <span style="color:#94a3b8; font-size:12px;"><?= htmlspecialchars($patient['classification'] ?? 'Regular Patient') ?></span><br />
      <a href="logout.php">Sign out</a>
    </div>
  </aside>

  <main class="main">
    <h1 style="margin:0 0 4px;">Patient Queue &amp; Profile Portal</h1>
    <p style="margin:0 0 20px; color:#64748b; font-size:14px;">Manage your saved details, book a queue ticket, or cancel a waiting appointment.</p>

    <?php if ($message !== ''): ?>
      <div class="alert-ok"><?= htmlspecialchars($message) ?></div>
    <?php endif; ?>
    <?php if ($error !== ''): ?>
      <div class="alert-err"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <div class="grid-2">
      <!-- Personal Details Form -->
      <section class="card" style="margin-bottom:0;">
        <h3 style="margin:0 0 4px;">Personal Details</h3>
        <p style="margin:0 0 8px; color:#64748b; font-size:13px;">Auto-saved for future bookings. Updating classification updates active waiting priority.</p>

        <form method="POST" action="patient_portal.php">
          <label>Full Name</label>
          <input type="text" name="full_name" value="<?= htmlspecialchars($patient['full_name'] ?? '') ?>" required />

          <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px;">
            <div>
              <label>Age</label>
              <input type="number" name="age" min="1" max="120" value="<?= (int) ($patient['age'] ?? 18) ?>" required />
            </div>
            <div>
              <label>Sex</label>
              <select name="sex">
                <?php foreach (['Male', 'Female', 'Other'] as $sexOpt): ?>
                  <option value="<?= $sexOpt ?>" <?= (($patient['sex'] ?? '') === $sexOpt) ? 'selected' : '' ?>>
                    <?= $sexOpt ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>
          </div>

          <label>Contact Number</label>
          <input type="text" name="contact_no" value="<?= htmlspecialchars($patient['contact_no'] ?? '') ?>" required />

          <label>Address</label>
          <input type="text" name="address" value="<?= htmlspecialchars($patient['address'] ?? '') ?>" required />

          <label>Priority Classification</label>
          <select name="classification">
            <?php foreach (['Regular Patient', 'Senior Citizen', 'PWD', 'Pregnant', 'Emergency'] as $classOpt): ?>
              <option value="<?= $classOpt ?>" <?= (($patient['classification'] ?? 'Regular Patient') === $classOpt) ? 'selected' : '' ?>>
                <?= $classOpt ?>
              </option>
            <?php endforeach; ?>
          </select>

          <button type="submit" name="update_profile" value="1" class="btn">Save Personal Details</button>
        </form>
      </section>

      <!-- Book Queue Appointment -->
      <section class="card" style="margin-bottom:0;">
        <h3 style="margin:0 0 4px;">Book Queue Appointment</h3>
        <p style="margin:0 0 8px; color:#64748b; font-size:13px;">Uses your saved profile and assigns priority based on your classification.</p>

        <form method="POST" action="patient_portal.php">
          <label for="service_type">Service Needed</label>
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

          <label>Appointment Date</label>
          <input type="date" name="appointment_date" value="<?= htmlspecialchars($today) ?>" required />

          <button type="submit" name="book_queue" value="1" class="btn">Get Queue Number</button>
        </form>
      </section>
    </div>

    <!-- My Appointments / Queue History -->
    <section class="card">
      <h3 style="margin:0 0 4px;">My Appointments &amp; Queue Tickets</h3>
      <p style="margin:0 0 12px; color:#64748b; font-size:13px;">You can cancel any appointment that is still <strong>Waiting</strong>.</p>

      <?php if (empty($myAppointments)): ?>
        <p style="color:#64748b; font-size:13.5px;">No appointments booked yet.</p>
      <?php else: ?>
        <table>
          <thead>
            <tr>
              <th>Queue No.</th>
              <th>Date</th>
              <th>Service</th>
              <th>Priority</th>
              <th>Est. Wait</th>
              <th>Status</th>
              <th>Action</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($myAppointments as $appt): ?>
              <tr>
                <td><strong><?= htmlspecialchars($appt['queue_number'] ?: ('#' . $appt['id'])) ?></strong></td>
                <td><?= htmlspecialchars($appt['appointment_date']) ?></td>
                <td><?= htmlspecialchars($appt['service_type']) ?></td>
                <td>Priority <?= (int) $appt['priority_level'] ?></td>
                <td>
                  <?= $appt['status'] === 'Waiting' ? ((int) ($waitEstimates[(int) $appt['id']] ?? 0)) . ' min' : '—' ?>
                </td>
                <td><strong><?= htmlspecialchars($appt['status']) ?></strong></td>
                <td>
                  <?php if ($appt['status'] === 'Waiting'): ?>
                    <button
                      type="button"
                      class="btn-cancel"
                      onclick="openCancelModal(<?= (int) $appt['id'] ?>, '<?= htmlspecialchars($appt['queue_number'], ENT_QUOTES) ?>')"
                    >
                      Cancel
                    </button>
                  <?php else: ?>
                    <span style="color:#94a3b8;">—</span>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      <?php endif; ?>
    </section>
  </main>
  <div class="modal-backdrop" id="cancelModal" onclick="handleBackdropClick(event)">
  <div class="modal-card" role="dialog" aria-modal="true" aria-labelledby="cancelModalTitle">
    <h3 id="cancelModalTitle" style="margin:0 0 8px;">Cancel Appointment</h3>
    <p id="cancelModalText" style="margin:0; color:#475569; font-size:14px; line-height:1.5;">
      Are you sure you want to cancel this appointment?
    </p>

    <form method="POST" action="patient_portal.php" id="cancelAppointmentForm">
      <input type="hidden" name="queue_id" id="cancelQueueId" value="" />
      <div class="modal-actions">
        <button type="button" class="btn-secondary" onclick="closeCancelModal()">Keep Appointment</button>
        <button type="submit" name="cancel_appointment" value="1" class="btn-cancel" style="padding:9px 14px; font-size:13px;">
          Yes, Cancel Appointment
        </button>
      </div>
    </form>
  </div>
</div>

<script>
  function openCancelModal(queueId, queueNumber) {
    document.getElementById('cancelQueueId').value = queueId;
    document.getElementById('cancelModalText').textContent =
      'Are you sure you want to cancel appointment ' + queueNumber + '? This will free up your spot in the queue.';
    document.getElementById('cancelModal').classList.add('open');
  }

  function closeCancelModal() {
    document.getElementById('cancelModal').classList.remove('open');
  }

  function handleBackdropClick(event) {
    if (event.target.id === 'cancelModal') {
      closeCancelModal();
    }
  }

  document.addEventListener('keydown', function (event) {
    if (event.key === 'Escape') {
      closeCancelModal();
    }
  });
  
  let isEditingOrSubmitting = false;
  const SCROLL_KEY = 'careflow_patient_scroll_y';

  function saveScrollPos() {
    sessionStorage.setItem(SCROLL_KEY, String(window.scrollY));
  }

  window.addEventListener('DOMContentLoaded', () => {
    const savedY = sessionStorage.getItem(SCROLL_KEY);
    if (savedY !== null) {
      const yPos = parseInt(savedY, 10);
      if (!Number.isNaN(yPos) && yPos > 0) {
        window.scrollTo({ top: yPos, behavior: 'instant' });
      }
      sessionStorage.removeItem(SCROLL_KEY);
    }
  });

  document.addEventListener('submit', () => {
    isEditingOrSubmitting = true;
    saveScrollPos();
  });

  document.querySelectorAll('input, select').forEach(el => {
    el.addEventListener('focus', () => { isEditingOrSubmitting = true; });
    el.addEventListener('blur', () => { isEditingOrSubmitting = false; });
  });

  setInterval(() => {
    const cancelModalOpen = document.getElementById('cancelModal')?.classList.contains('open');
    if (!cancelModalOpen && !isEditingOrSubmitting) {
      saveScrollPos();
      window.location.href = 'patient_portal.php';
    }
  }, 3000);
</script>
</body>
</html>