<?php
session_start();
require_once 'config/db.php';

$error = '';
$success = '';
$active_tab = $_POST['active_tab'] ?? 'login';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['register'])) {
        $active_tab = 'register';
        $full_name = trim($_POST['full_name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';
        $role = 'patient';

        $age = (int) ($_POST['age'] ?? 0);
        $sex = $_POST['sex'] ?? 'Male';
        $contact_no = trim($_POST['contact_no'] ?? '');
        $address = trim($_POST['address'] ?? '');
        $classification = $_POST['classification'] ?? 'Regular Patient';

        $cleanContact = preg_replace('/\D+/', '', $contact_no);
$normalizedEmail = strtolower($email);
$nameParts = preg_split('/\s+/', trim($full_name), -1, PREG_SPLIT_NO_EMPTY);
$blockedNames = ['test user', 'juan dela cruz', 'sample name', 'dummy account', 'asdf qwerty'];
$blockedDomains = ['example.com', 'test.com', 'mailinator.com', 'tempmail.com', '10minutemail.com', 'guerrillamail.com', 'yopmail.com'];
$blockedPhones = ['09000000000', '09111111111', '09123456789', '09999999999'];

$emailDomain = str_contains($normalizedEmail, '@')
    ? strtolower(substr(strrchr($normalizedEmail, '@'), 1) ?: '')
    : '';

if ($full_name === '' || $email === '' || strlen($password) < 8) {
    $error = 'Please fill in your name, valid email, and a password of at least 8 characters.';
} elseif (!preg_match('/[A-Za-z]/', $password) || !preg_match('/\d/', $password)) {
    $error = 'Password must include both letters and numbers.';
} elseif (
    strlen(trim($full_name)) < 4 ||
    count($nameParts) < 2 ||
    !preg_match("/^[A-Za-zÀ-ÖØ-öø-ÿ.'-]+(?:\s+[A-Za-zÀ-ÖØ-öø-ÿ.'-]+)+$/u", trim($full_name)) ||
    in_array(strtolower(trim($full_name)), $blockedNames, true)
) {
    $error = 'Please enter a valid full name (first and last name).';
} elseif (
    !filter_var($normalizedEmail, FILTER_VALIDATE_EMAIL) ||
    in_array($emailDomain, $blockedDomains, true) ||
    ($emailDomain !== '' && !checkdnsrr($emailDomain, 'MX'))
) {
    $error = 'Please enter a real, active email address (test or disposable emails are not accepted).';
} elseif ($role === 'patient' && ($age < 1 || $contact_no === '' || $address === '')) {
    $error = 'Please complete your age, contact number, and address so your profile can be saved.';
} elseif ($role === 'patient' && (!preg_match('/^09\d{9}$/', $cleanContact) || in_array($cleanContact, $blockedPhones, true))) {
    $error = 'Please enter a valid 11-digit mobile number starting with 09.';
} else {
    $email = $normalizedEmail;
    $contact_no = $cleanContact;
        // Leave your existing SELECT, beginTransaction(), INSERT INTO users, and INSERT INTO patients right below this
            try {
                $checkStmt = $pdo->prepare('SELECT id FROM users WHERE email = :email');
                $checkStmt->execute(['email' => $email]);

                if ($checkStmt->fetch()) {
                    $error = 'That email is already registered. Try signing in instead.';
                } else {
                    $pdo->beginTransaction();

                    $passwordHash = password_hash($password, PASSWORD_DEFAULT);
                    $userStmt = $pdo->prepare(
                        'INSERT INTO users (full_name, email, password_hash, role) VALUES (:full_name, :email, :password_hash, :role)'
                    );
                    $userStmt->execute([
                        'full_name' => $full_name,
                        'email' => $email,
                        'password_hash' => $passwordHash,
                        'role' => $role
                    ]);
                    $newUserId = (int) $pdo->lastInsertId();

                    if ($role === 'patient') {
                        $patientStmt = $pdo->prepare(
                            'INSERT INTO patients (user_id, full_name, age, sex, contact_no, address, classification)
                             VALUES (:user_id, :full_name, :age, :sex, :contact_no, :address, :classification)'
                        );
                        $patientStmt->execute([
                            'user_id' => $newUserId,
                            'full_name' => $full_name,
                            'age' => $age,
                            'sex' => $sex,
                            'contact_no' => $contact_no,
                            'address' => $address,
                            'classification' => $classification
                        ]);
                    }

                    $pdo->commit();
                    $success = 'Account created! You can now sign in.';
                    $active_tab = 'login';
                }
            } catch (Exception $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $error = 'Could not create account: ' . $e->getMessage();
            }
        }
    }

    if (isset($_POST['login'])) {
        $active_tab = 'login';
        $email = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';

        if ($email === '' || $password === '') {
            $error = 'Please enter both your email and password.';
        } else {
            $stmt = $pdo->prepare('SELECT id, full_name, email, password_hash, role FROM users WHERE email = :email LIMIT 1');
            $stmt->execute(['email' => $email]);
            $user = $stmt->fetch();

            if ($user && password_verify($password, $user['password_hash'])) {
                $_SESSION['user_id'] = $user['id'];
                $_SESSION['full_name'] = $user['full_name'];
                $_SESSION['role'] = $user['role'];

                if (in_array($user['role'], ['super_admin', 'staff'], true)) {
    header('Location: dashboard.php');
    exit;
} else {
    header('Location: patient_portal.php');
    exit;
}
            } else {
                $error = 'Invalid email or password.';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en" translate="no">
<head>
  <meta charset="UTF-8" />
  <meta name="google" content="notranslate" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>CareFlow — Bagong Silang Sucat Health Center</title>
  <style>
    * { box-sizing: border-box; font-family: Arial, Helvetica, sans-serif; }
    body {
      margin: 0;
      min-height: 100vh;
      background: #e9eff2;
      display: flex;
      align-items: center;
      justify-content: center;
      padding: 20px;
    }
    .auth-shell {
      width: 100%;
      max-width: 1060px;
      background: #ffffff;
      border-radius: 18px;
      overflow: hidden;
      display: grid;
      grid-template-columns: 1fr 1.05fr;
      box-shadow: 0 18px 45px rgba(15, 23, 42, 0.12);
    }
    .brand-panel {
      background: #132232;
      color: #ffffff;
      padding: 40px;
      display: flex;
      flex-direction: column;
      justify-content: space-between;
    }
    .brand-eyebrow {
      font-size: 11px;
      letter-spacing: 1.4px;
      text-transform: uppercase;
      color: #8fb3d9;
      margin-bottom: 12px;
      font-weight: bold;
    }
    .brand-panel h1 {
      font-size: 40px;
      line-height: 1.12;
      margin: 0 0 18px;
    }
    .brand-panel p.lead {
      color: #cbd5e1;
      line-height: 1.55;
      margin: 0 0 28px;
      font-size: 15px;
    }
    .feature-row {
      display: grid;
      grid-template-columns: 1fr 1fr;
      gap: 14px;
    }
    .feature-box {
      background: rgba(255, 255, 255, 0.08);
      border-radius: 12px;
      padding: 16px;
    }
    .feature-box strong { display: block; margin-bottom: 6px; font-size: 14px; }
    .feature-box span { font-size: 12.5px; color: #cbd5e1; line-height: 1.4; }
    .form-panel {
      padding: 40px 44px;
      display: flex;
      flex-direction: column;
      justify-content: center;
    }
    .tag {
      font-size: 11px;
      font-weight: bold;
      letter-spacing: 1px;
      color: #15803d;
      text-transform: uppercase;
      margin-bottom: 6px;
    }
    .form-panel h2 { margin: 0 0 6px; font-size: 28px; color: #0f172a; }
    .subtitle { margin: 0 0 22px; color: #64748b; font-size: 14px; }
    .tabs {
      display: grid;
      grid-template-columns: 1fr 1fr;
      background: #f1f5f9;
      padding: 4px;
      border-radius: 10px;
      margin-bottom: 20px;
    }
    .tab-btn {
      border: none;
      background: transparent;
      padding: 10px;
      border-radius: 8px;
      font-weight: bold;
      cursor: pointer;
      color: #475569;
    }
    .tab-btn.active {
      background: #ffffff;
      color: #0f172a;
      box-shadow: 0 2px 6px rgba(0, 0, 0, 0.06);
    }
    .field { margin-bottom: 14px; }
    .grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
    label {
      display: block;
      font-size: 13px;
      font-weight: bold;
      color: #1e293b;
      margin-bottom: 6px;
    }
    input, select {
      width: 100%;
      padding: 11px 12px;
      border: 1px solid #cbd5e1;
      border-radius: 9px;
      font-size: 14px;
    }
    .submit-btn {
      width: 100%;
      padding: 13px;
      border: none;
      border-radius: 10px;
      background: #132232;
      color: #ffffff;
      font-size: 15px;
      font-weight: bold;
      cursor: pointer;
      margin-top: 6px;
    }
    .alert-error {
      background: #fef2f2;
      color: #b91c1c;
      border: 1px solid #fecaca;
      padding: 10px 12px;
      border-radius: 8px;
      margin-bottom: 14px;
      font-size: 13.5px;
    }
    .alert-success {
      background: #f0fdf4;
      color: #15803d;
      border: 1px solid #bbf7d0;
      padding: 10px 12px;
      border-radius: 8px;
      margin-bottom: 14px;
      font-size: 13.5px;
    }
    .hidden { display: none; }
    @media (max-width: 820px) {
      .auth-shell { grid-template-columns: 1fr; }
    }
input {
  width: 100%;
  padding: 10px 12px;
  border: 1px solid #cbd5e1;
  border-radius: 9px;
}
.password-field {
  position: relative;
  display: flex;
  align-items: center;
}

.password-field input {
  width: 100%;
  padding-right: 68px;
}

.toggle-password-btn {
  position: absolute;
  right: 8px;
  background: transparent;
  border: none;
  color: #475569;
  font-size: 12px;
  font-weight: bold;
  cursor: pointer;
  padding: 4px 8px;
  border-radius: 6px;
}

.toggle-password-btn:hover {
  background: #f1f5f9;
  color: #0f172a;
}
  </style>
</head>
<body>
  <div class="auth-shell">
    <div class="brand-panel">
      <div>
        <div class="brand-eyebrow">CareFlow • Bagong Silang Sucat Health Center</div>
        <div>Bagong Silang Health Center Sucat Muntinlupa City</div>
        <div class="brand-eyebrow" style="margin-top: 24px;">Smarter Patient Flow</div>
        <h1>Care comes first. The queue follows.</h1>
        <p class="lead">A fair, priority-based queue that helps health center staff respond to urgent patients while keeping everyone informed.</p>
        <div class="feature-row">
          <div class="feature-box">
            <strong>Priority protected</strong>
            <span>Emergency and vulnerable patients first.</span>
          </div>
          <div class="feature-box">
            <strong>Wait time clarity</strong>
            <span>Live estimates for the whole care team.</span>
          </div>
        </div>
      </div>
      <div style="font-size: 12px; color: #94a3b8; margin-top: 24px;">
        Bagong Silang Sucat Health Center • Queue & Appointment Portal
      </div>
    </div>

    <div class="form-panel">
      <div class="tag">CareFlow Portal</div>
      <h2>Welcome</h2>
      <p class="subtitle">Sign in or create an account to manage appointments and queues.</p>

      <?php if ($error !== ''): ?>
        <div class="alert-error"><?= htmlspecialchars($error) ?></div>
      <?php endif; ?>
      <?php if ($success !== ''): ?>
        <div class="alert-success"><?= htmlspecialchars($success) ?></div>
      <?php endif; ?>

      <div class="tabs">
        <button type="button" id="btn-login" class="tab-btn <?= $active_tab === 'login' ? 'active' : '' ?>" onclick="switchTab('login')">Sign in</button>
        <button type="button" id="btn-register" class="tab-btn <?= $active_tab === 'register' ? 'active' : '' ?>" onclick="switchTab('register')">Create account</button>
      </div>

      <!-- SIGN IN FORM -->
      <form method="POST" id="form-login" class="<?= $active_tab === 'login' ? '' : 'hidden' ?>">
        <input type="hidden" name="active_tab" value="login" />
        <div class="field">
          <label for="login-email">Email</label>
          <input type="email" id="login-email" name="email" placeholder="name@example.com" required />
        </div>
        <div class="field">
          <label for="loginPassword">Password</label>
<div class="password-field">
  <input
    type="password"
    id="loginPassword"
    name="password"
    placeholder="Enter your password"
    required
  />
  <button
    type="button"
    class="toggle-password-btn"
    aria-label="Show password"
    aria-pressed="false"
    onclick="togglePasswordVisibility('loginPassword', this)"
  >
    Show
  </button>
</div>
      </div>
        <button type="submit" name="login" class="submit-btn">Sign in</button>
      </form>

      <!-- CREATE ACCOUNT FORM -->
      <form method="POST" id="form-register" class="<?= $active_tab === 'register' ? '' : 'hidden' ?>">
        <input type="hidden" name="active_tab" value="register" />
        <input type="hidden" name="role" value="patient" />

        <div class="field">
          <label for="reg-name">Full Name</label>
          <input type="text" id="reg-name" name="full_name" placeholder="Juan Dela Cruz" required />
        </div>

        <div class="grid-2">
  <div class="field">
    <label for="reg-email">Email</label>
    <input type="email" id="reg-email" name="email" placeholder="juan@example.com" required />
  </div>

  <div class="field">
    <label for="registerPassword">Password</label>
    <div class="password-field">
      <input
        type="password"
        id="registerPassword"
        name="password"
        placeholder="Enter your password"
        required
      />
      <button
        type="button"
        class="toggle-password-btn"
        aria-label="Show password"
        aria-pressed="false"
        onclick="togglePasswordVisibility('registerPassword', this)"
      >
        Show
      </button>
    </div>
  </div>
</div>
        <div id="patient-extra-fields">
          <div class="grid-2">
            <div class="field">
              <label for="reg-age">Age</label>
              <input type="number" id="reg-age" name="age" min="1" max="120" placeholder="24" />
            </div>
            <div class="field">
              <label for="reg-sex">Sex</label>
              <select id="reg-sex" name="sex">
                <option value="Male">Male</option>
                <option value="Female">Female</option>
                <option value="Other">Other</option>
              </select>
            </div>
          </div>

          <div class="grid-2">
            <div class="field">
              <label for="reg-contact">Contact Number</label>
              <input type="text" id="reg-contact" name="contact_no" placeholder="09171234567" />
            </div>
            <div class="field">
              <label for="reg-class">Classification</label>
              <select id="reg-class" name="classification">
                <option value="Regular Patient">Regular Patient</option>
                <option value="Senior Citizen">Senior Citizen</option>
                <option value="PWD">PWD</option>
                <option value="Pregnant">Pregnant</option>
                <option value="Emergency">Emergency</option>
              </select>
            </div>
          </div>

          <div class="field">
  <label for="reg-address">Address</label>
  <input type="text" id="reg-address" name="address" placeholder="Bagong Silang, Sucat, Muntinlupa" />
</div>
        </div>

        <button type="submit" name="register" class="submit-btn">Create account</button>
      </form>
    </div>
  </div>

  <script>
  function switchTab(tab) {
    const isLogin = tab === 'login';
    document.getElementById('form-login').classList.toggle('hidden', !isLogin);
    document.getElementById('form-register').classList.toggle('hidden', isLogin);
    document.getElementById('btn-login').classList.toggle('active', isLogin);
    document.getElementById('btn-register').classList.toggle('active', !isLogin);
  }

  function togglePatientFields() {
    const role = document.getElementById('reg-role').value;
    document.getElementById('patient-extra-fields').classList.toggle('hidden', role !== 'patient');
  }

  function togglePasswordVisibility(inputId, btnEl) {
    const input = document.getElementById(inputId);
    if (!input) return;

    const isHidden = input.type === 'password';
    input.type = isHidden ? 'text' : 'password';
    btnEl.textContent = isHidden ? 'Hide' : 'Show';
    btnEl.setAttribute('aria-pressed', String(isHidden));
    btnEl.setAttribute('aria-label', isHidden ? 'Hide password' : 'Show password');
  }

  togglePatientFields();
</script>
</body>
</html>