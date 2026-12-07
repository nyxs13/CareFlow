<?php
require_once 'config/db.php';

$today = date('Y-m-d');

$servingStmt = $pdo->prepare(
    "SELECT q.queue_number, q.service_type, q.priority_level, p.full_name, p.classification
     FROM queue_entries q
     INNER JOIN patients p ON q.patient_id = p.id
     WHERE q.appointment_date = :today
       AND q.status = 'In Progress'
     ORDER BY q.priority_level ASC, q.id ASC
     LIMIT 1"
);
$servingStmt->execute(['today' => $today]);
$nowServing = $servingStmt->fetch();

$waitingStmt = $pdo->prepare(
    "SELECT q.queue_number, q.service_type, q.priority_level, p.full_name, p.classification
     FROM queue_entries q
     INNER JOIN patients p ON q.patient_id = p.id
     WHERE q.appointment_date = :today
       AND q.status = 'Waiting'
     ORDER BY q.priority_level ASC, q.id ASC"
);
$waitingStmt->execute(['today' => $today]);
$waitingList = $waitingStmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en" translate="no">
<head>
  <meta charset="UTF-8" />
  <meta name="google" content="notranslate" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <meta http-equiv="refresh" content="10" />
  <title>CareFlow — Now Serving Display</title>
  <style>
    * { box-sizing: border-box; font-family: Arial, Helvetica, sans-serif; }
    body {
      margin: 0;
      min-height: 100vh;
      background: #0f1c29;
      color: #ffffff;
      display: flex;
      flex-direction: column;
    }
    .topbar {
      padding: 20px 36px;
      background: #16283a;
      display: flex;
      justify-content: space-between;
      align-items: center;
      border-bottom: 1px solid rgba(255,255,255,0.08);
    }
    .topbar h1 { margin: 0; font-size: 22px; }
    .topbar small { color: #94a3b8; font-size: 13px; }
    .topbar a {
      color: #cbd5e1;
      text-decoration: none;
      font-size: 13px;
      border: 1px solid rgba(255,255,255,0.2);
      padding: 8px 14px;
      border-radius: 8px;
    }
    .board {
      flex: 1;
      display: grid;
      grid-template-columns: 1.1fr 1fr;
      gap: 28px;
      padding: 32px 36px;
    }
    .serving-panel {
      background: #182c40;
      border-radius: 20px;
      padding: 36px;
      display: flex;
      flex-direction: column;
      justify-content: center;
      align-items: center;
      text-align: center;
      border: 1px solid rgba(255,255,255,0.08);
    }
    .label-pill {
      background: #16a34a;
      color: #ffffff;
      font-size: 12px;
      font-weight: bold;
      letter-spacing: 1.2px;
      text-transform: uppercase;
      padding: 6px 14px;
      border-radius: 999px;
      margin-bottom: 18px;
    }
    .ticket-big {
      font-size: 84px;
      font-weight: bold;
      letter-spacing: 2px;
      margin: 8px 0;
      color: #ffffff;
    }
    .patient-name-big { font-size: 28px; font-weight: bold; margin: 6px 0; color: #e2e8f0; }
    .meta-big { color: #94a3b8; font-size: 16px; }
    .waiting-panel {
      background: #16283a;
      border-radius: 20px;
      padding: 28px;
      border: 1px solid rgba(255,255,255,0.08);
    }
    .waiting-panel h2 { margin: 0 0 6px; font-size: 20px; }
    .waiting-panel p { margin: 0 0 20px; color: #94a3b8; font-size: 13.5px; }
    .queue-item {
      background: #1e354d;
      border-radius: 14px;
      padding: 16px 20px;
      display: flex;
      justify-content: space-between;
      align-items: center;
      margin-bottom: 12px;
    }
    .queue-num { font-size: 22px; font-weight: bold; }
    .est-badge {
      background: rgba(255,255,255,0.1);
      padding: 6px 12px;
      border-radius: 999px;
      font-size: 13px;
      font-weight: bold;
    }
    @media (max-width: 900px) {
      .board { grid-template-columns: 1fr; }
      .ticket-big { font-size: 60px; }
    }
  </style>
</head>
<body>
  <header class="topbar">
    <div>
      <h1>CareFlow — Now Serving</h1>
      <small>Bagong Silang Sucat Health Center • <?= date('F d, Y') ?> • Auto-refreshes every 10s</small>
    </div>
    <a href="dashboard.php">Staff Dashboard</a>
  </header>

  <main class="board">
    <section class="serving-panel">
      <div class="label-pill">Now Serving</div>
      <?php if ($nowServing): ?>
        <div class="ticket-big"><?= htmlspecialchars($nowServing['queue_number']) ?></div>
        <div class="patient-name-big"><?= htmlspecialchars($nowServing['full_name']) ?></div>
        <div class="meta-big">
          <?= htmlspecialchars($nowServing['classification']) ?> (Priority <?= (int) $nowServing['priority_level'] ?>) • <?= htmlspecialchars($nowServing['service_type']) ?>
        </div>
      <?php else: ?>
        <div class="ticket-big" style="font-size:44px; color:#94a3b8;">—</div>
        <div class="meta-big">No patient currently in consultation. Staff can call the next priority patient from the dashboard.</div>
      <?php endif; ?>
    </section>

    <section class="waiting-panel">
      <h2>Next in Priority Queue</h2>
      <p>Ordered by priority level (1 = highest) and arrival time • ~8 min avg. per consultation</p>

      <?php if (empty($waitingList)): ?>
        <div style="padding: 36px 12px; text-align: center; color: #94a3b8;">
          No patients currently waiting in line.
        </div>
      <?php else: ?>
        <?php foreach ($waitingList as $idx => $item): ?>
          <?php $waitMins = ($nowServing ? ($idx + 1) : $idx) * 8; ?>
          <div class="queue-item">
            <div>
              <div class="queue-num"><?= htmlspecialchars($item['queue_number']) ?> — <?= htmlspecialchars($item['full_name']) ?></div>
              <small style="color:#cbd5e1;"><?= htmlspecialchars($item['classification']) ?> (Priority <?= (int) $item['priority_level'] ?>) • <?= htmlspecialchars($item['service_type']) ?></small>
            </div>
            <div class="est-badge">~<?= $waitMins ?> min</div>
          </div>
        <?php endforeach; ?>
      <?php endif; ?>
    </section>
  </main>
</body>
</html>