<?php
require_once 'includes/auth.php';

startAppSession();

// Redirect already logged-in users
$user = getCurrentUser();
if ($user) {
    header('Location: ' . ($user['role'] === 'admin' ? 'admin.php' : 'dashboard.php'));
    exit;
}

$error   = '';
$success = '';

// Flash messages from other pages (e.g. after register)
if (!empty($_SESSION['flash_success'])) {
    $success = $_SESSION['flash_success'];
    unset($_SESSION['flash_success']);
}
if (!empty($_SESSION['flash_error'])) {
    $error = $_SESSION['flash_error'];
    unset($_SESSION['flash_error']);
}

$prefillId = $_SESSION['prefill_id'] ?? '';
unset($_SESSION['prefill_id']);

// ── Handle POST ──────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = trim($_POST['login_id'] ?? '');
    $pw = $_POST['login_pw'] ?? '';

    if (!$id) {
        $error = 'ID Number is required.';
    } elseif (!$pw) {
        $error = 'Password is required.';
    } elseif ($id === ADMIN_ID && $pw === ADMIN_PW) {
        setCurrentUser(['id' => 'admin', 'role' => 'admin', 'name' => 'Administrator']);
        setFlashMessage('success', 'Logged in as Administrator.');
        header('Location: admin.php');
        exit;
    } else {
        $db   = getDB();
        $stmt = $db->prepare('SELECT * FROM students WHERE id = ?');
        $stmt->execute([$id]);
        $student = $stmt->fetch();

        if ($student && password_verify($pw, $student['password'])) {
            setCurrentUser([...$student, 'role' => 'student']);
            setFlashMessage('success', 'Logged in successfully.');
            header('Location: dashboard.php');
            exit;
        } else {
            $error = 'Invalid ID number or password.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8"/>
  <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title>CCS Sit-in Monitoring System — Login</title>
  <link rel="stylesheet" href="assets/style.css"/>
</head>
<body>
<?php include 'includes/navbar.php'; ?>

<div id="login-page" class="page active">
  <div class="login-card">

    <div class="login-card-logo">
      <img src="assets/ccs.png" alt="CCS Logo"/>
    </div>

    <div class="login-card-divider"></div>

    <div class="login-card-form">
      <h2 class="login-card-title">Welcome Back</h2>

      <?php if ($error): ?>
        <div class="toast-inline toast-error-inline"><?= h($error) ?></div>
      <?php endif; ?>
      <?php if ($success): ?>
        <div class="toast-inline toast-success-inline"><?= h($success) ?></div>
      <?php endif; ?>

      <form method="POST" action="index.php">
        <div class="field-group">
          <input type="text" name="login_id" placeholder="Enter a valid id number"
                 value="<?= h($prefillId) ?>" id="login-id" required/>
          <span class="field-label">ID Number</span>
        </div>

        <div class="field-group">
          <input type="password" name="login_pw" placeholder="Enter password" id="login-pw" required/>
          <span class="field-label">Password</span>
        </div>

        <div class="remember-row">
          <label><input type="checkbox" name="remember"/> Remember me</label>
          <a href="#">Forgot password?</a>
        </div>

        <button type="submit" class="btn-primary">Login</button>
      </form>

      <p class="form-footer">
        Don't have an account? <a href="register.php">Register</a>
      </p>
    </div>

  </div>
</div>

<?php echo $loginPageWidgets; ?>

<style>
.toast-inline {
  padding: 0.7rem 1rem;
  border-radius: 7px;
  font-size: 0.88rem;
  font-weight: 500;
  margin-bottom: 1rem;
}
.toast-error-inline   { background: #fde8e8; color: #b52b28; border: 1px solid #f5c6c6; }
.toast-success-inline { background: #d1fae5; color: #065f46; border: 1px solid #a7f3d0; }
</style>
</body>
</html>