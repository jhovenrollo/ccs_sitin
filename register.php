<?php
require_once 'includes/auth.php';

startAppSession();

$user = getCurrentUser();
if ($user) {
    header('Location: ' . ($user['role'] === 'admin' ? 'admin.php' : 'dashboard.php'));
    exit;
}

$errors = [];
$old    = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $old = [
        'id'         => trim($_POST['reg_id']         ?? ''),
        'lastname'   => trim($_POST['reg_lastname']   ?? ''),
        'firstname'  => trim($_POST['reg_firstname']  ?? ''),
        'middlename' => trim($_POST['reg_middlename'] ?? ''),
        'email'      => trim($_POST['reg_email']      ?? ''),
        'course'     => $_POST['reg_course']          ?? '',
        'level'      => $_POST['reg_level']           ?? '',
        'address'    => trim($_POST['reg_address']    ?? ''),
    ];
    $pw  = $_POST['reg_pw']  ?? '';
    $pw2 = $_POST['reg_pw2'] ?? '';

    // Required field validation
    $required = [
        'id'        => 'ID Number',
        'lastname'  => 'Last Name',
        'firstname' => 'First Name',
        'email'     => 'Email',
        'course'    => 'Course',
        'level'     => 'Year Level',
        'address'   => 'Address',
    ];
    foreach ($required as $key => $label) {
        if (empty($old[$key])) $errors[$key] = "$label is required.";
    }
    if (!$pw)  $errors['pw']  = 'Password is required.';
    if (!$pw2) $errors['pw2'] = 'Please repeat your password.';

    if (empty($errors)) {
        $db = getDB();

        // Duplicate ID
        $s = $db->prepare('SELECT id FROM students WHERE id = ?');
        $s->execute([$old['id']]);
        if ($s->fetch()) $errors['id'] = 'This ID number is already registered.';

        // Duplicate email
        $s = $db->prepare('SELECT id FROM students WHERE email = ?');
        $s->execute([$old['email']]);
        if ($s->fetch()) $errors['email'] = 'This email is already in use.';

        // Password match
        if ($pw !== $pw2) $errors['pw2'] = 'Passwords do not match.';

        // Password length
        if (strlen($pw) < 6) $errors['pw'] = 'Password must be at least 6 characters.';
    }

    if (empty($errors)) {
        $db = getDB();
        $stmt = $db->prepare("
            INSERT INTO students
              (id, lastname, firstname, middlename, email, course, level, password, address, registered_at, sitin_count, remaining_sessions)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, 30)
        ");
        $stmt->execute([
            $old['id'],
            $old['lastname'],
            $old['firstname'],
            $old['middlename'],
            $old['email'],
            $old['course'],
            $old['level'],
            password_hash($pw, PASSWORD_DEFAULT),
            $old['address'],
            date('c'),
        ]);

        $_SESSION['flash_success'] = 'Registration successful! You can now log in.';
        $_SESSION['prefill_id']    = $old['id'];
        header('Location: index.php');
        exit;
    }
}

$courses = [
    'College of Computer Studies' => [
        'BSIT'    => 'BSIT - Bachelor of Science in Information Technology',
        'BSCS'    => 'BSCS - Bachelor of Science in Computer Science',
    ],
    'Engineering' => [
        'BSCE'  => 'BSCE - Civil Engineering',
        'BSEE'  => 'BSEE - Electrical Engineering',
        'BSME'  => 'BSME - Mechanical Engineering',
        'BSECE' => 'BSECE - Electronics Engineering',
    ],
    'Business and Accountancy' => [
        'BSA'      => 'BSA - Accountancy',
        'BSBA-FM'  => 'BSBA - Financial Management',
        'BSBA-MM'  => 'BSBA - Marketing Management',
        'BSBA-HRM' => 'BSBA - Human Resource Management',
    ],
    'Education' => [
        'BEED'     => 'BEED - Elementary Education',
        'BSED-ENG' => 'BSED - English',
        'BSED-MATH'=> 'BSED - Mathematics',
    ],
    'Maritime' => [
        'BSMT'   => 'BSMT - Marine Transportation',
        'BSMarE' => 'BSMarE - Marine Engineering',
    ],
    'Criminal Justice' => [
        'BSCRIM' => 'BSCRIM - Criminology',
    ],
    'Hospitality' => [
        'BSHM' => 'BSHM - Hospitality Management',
    ],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8"/>
  <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title>CCS Sit-in Monitoring System — Register</title>
  <link rel="stylesheet" href="assets/style.css"/>
</head>
<body>
<?php include 'includes/navbar.php'; ?>

<div id="signup-page" class="page active">
  <div class="signup-card">

    <div class="signup-card-header">
      <a href="index.php" class="btn-back">Back</a>
      <h1>Sign up</h1>
    </div>

    <div class="signup-card-body">
      <?php if ($errors): ?>
        <div class="toast-inline toast-error-inline" style="margin-bottom:1.2rem;">
          Please correct the errors below.
        </div>
      <?php endif; ?>

      <form method="POST" action="register.php">
        <div class="fields-grid">

          <div class="field-group full-width">
            <input type="text" name="reg_id" id="reg-id"
                   placeholder="Enter ID Number"
                   value="<?= h($old['id'] ?? '') ?>"
                   class="<?= isset($errors['id']) ? 'input-error' : '' ?>"/>
            <span class="field-label">ID Number</span>
            <?php if (isset($errors['id'])): ?>
              <span class="error-tip"><?= h($errors['id']) ?></span>
            <?php endif; ?>
          </div>

          <div class="field-group">
            <input type="text" name="reg_lastname" placeholder="Enter Last Name"
                   value="<?= h($old['lastname'] ?? '') ?>"
                   class="<?= isset($errors['lastname']) ? 'input-error' : '' ?>"/>
            <span class="field-label">Last Name</span>
            <?php if (isset($errors['lastname'])): ?>
              <span class="error-tip"><?= h($errors['lastname']) ?></span>
            <?php endif; ?>
          </div>

          <div class="field-group">
            <input type="text" name="reg_firstname" placeholder="Enter First Name"
                   value="<?= h($old['firstname'] ?? '') ?>"
                   class="<?= isset($errors['firstname']) ? 'input-error' : '' ?>"/>
            <span class="field-label">First Name</span>
            <?php if (isset($errors['firstname'])): ?>
              <span class="error-tip"><?= h($errors['firstname']) ?></span>
            <?php endif; ?>
          </div>

          <div class="field-group">
            <input type="text" name="reg_middlename" placeholder="Enter Middle Name"
                   value="<?= h($old['middlename'] ?? '') ?>"/>
            <span class="field-label">Middle Name</span>
          </div>

          <div class="field-group">
            <input type="email" name="reg_email" placeholder="example@gmail.com"
                   value="<?= h($old['email'] ?? '') ?>"
                   class="<?= isset($errors['email']) ? 'input-error' : '' ?>"/>
            <span class="field-label">Email</span>
            <?php if (isset($errors['email'])): ?>
              <span class="error-tip"><?= h($errors['email']) ?></span>
            <?php endif; ?>
          </div>

          <div class="field-group">
            <select name="reg_course" class="<?= isset($errors['course']) ? 'input-error' : '' ?>">
              <option value="" disabled <?= empty($old['course']) ? 'selected' : '' ?>>Select Course</option>
              <?php foreach ($courses as $group => $opts): ?>
                <optgroup label="<?= h($group) ?>">
                  <?php foreach ($opts as $val => $label): ?>
                    <option value="<?= h($val) ?>" <?= ($old['course'] ?? '') === $val ? 'selected' : '' ?>>
                      <?= h($label) ?>
                    </option>
                  <?php endforeach; ?>
                </optgroup>
              <?php endforeach; ?>
            </select>
            <span class="field-label">Course</span>
            <?php if (isset($errors['course'])): ?>
              <span class="error-tip"><?= h($errors['course']) ?></span>
            <?php endif; ?>
          </div>

          <div class="field-group">
            <select name="reg_level" class="<?= isset($errors['level']) ? 'input-error' : '' ?>">
              <option value="" disabled <?= empty($old['level']) ? 'selected' : '' ?>>Select Year Level</option>
              <?php foreach (['First Year' => '1','Second Year' => '2','Third Year' => '3','Fourth Year' => '4'] as $val => $label): ?>
                <option value="<?= h($val) ?>" <?= ($old['level'] ?? '') === $val ? 'selected' : '' ?>>
                  <?= h($label) ?>
                </option>
              <?php endforeach; ?>
            </select>
            <span class="field-label">Level</span>
            <?php if (isset($errors['level'])): ?>
              <span class="error-tip"><?= h($errors['level']) ?></span>
            <?php endif; ?>
          </div>

          <div class="field-group">
            <input type="password" name="reg_pw" placeholder="Create a password"
                   class="<?= isset($errors['pw']) ? 'input-error' : '' ?>"/>
            <span class="field-label">Password</span>
            <?php if (isset($errors['pw'])): ?>
              <span class="error-tip"><?= h($errors['pw']) ?></span>
            <?php endif; ?>
          </div>

          <div class="field-group">
            <input type="password" name="reg_pw2" placeholder="Repeat your password"
                   class="<?= isset($errors['pw2']) ? 'input-error' : '' ?>"/>
            <span class="field-label">Repeat Password</span>
            <?php if (isset($errors['pw2'])): ?>
              <span class="error-tip"><?= h($errors['pw2']) ?></span>
            <?php endif; ?>
          </div>

          <div class="field-group full-width">
            <input type="text" name="reg_address" placeholder="Complete Address"
                   value="<?= h($old['address'] ?? '') ?>"
                   class="<?= isset($errors['address']) ? 'input-error' : '' ?>"/>
            <span class="field-label">Address</span>
            <?php if (isset($errors['address'])): ?>
              <span class="error-tip"><?= h($errors['address']) ?></span>
            <?php endif; ?>
          </div>

        </div><!-- /.fields-grid -->

        <div class="signup-actions">
          <button type="submit" class="btn-register">Register</button>
        </div>
      </form>
    </div>

  </div>
</div>

<style>
.toast-inline { padding:.7rem 1rem; border-radius:7px; font-size:.88rem; font-weight:500; }
.toast-error-inline { background:#fde8e8; color:#b52b28; border:1px solid #f5c6c6; }
</style>
</body>
</html>
