<?php
require_once 'includes/auth.php';
requireStudent();

$db   = getDB();
$user = getCurrentUser();

// Re-fetch fresh student data
$stmt = $db->prepare('SELECT * FROM students WHERE id = ?');
$stmt->execute([$user['id']]);
$student = $stmt->fetch();
if (!$student) { clearCurrentUser(); header('Location: index.php'); exit; }

$errors  = [];
// $success = []; // Removed, using flash messages now

// ── Allowed image types ───────────────────────────────────────────────────────
$allowedMimes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
$maxSize      = 2 * 1024 * 1024; // 2 MB

// ── Handle POST ───────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // ── 1. Upload / change profile picture ───────────────────────────────────
    if ($action === 'upload_pic') {
        if (empty($_FILES['profile_pic']['tmp_name'])) {
            $errors['pic'] = 'Please choose a file to upload.';
        } else {
            $file     = $_FILES['profile_pic'];
            $finfo    = finfo_open(FILEINFO_MIME_TYPE);
            $mimeType = finfo_file($finfo, $file['tmp_name']);
            finfo_close($finfo);

            if (!in_array($mimeType, $allowedMimes)) {
                $errors['pic'] = 'Only JPG, PNG, GIF, or WEBP images are allowed.';
            } elseif ($file['size'] > $maxSize) {
                $errors['pic'] = 'Image must be under 2 MB.';
            } else {
                $ext      = pathinfo($file['name'], PATHINFO_EXTENSION);
                $filename = 'avatar_' . $student['id'] . '_' . time() . '.' . strtolower($ext);
                $dest     = getUploadsDir() . '/' . $filename;

                // Delete old picture if exists
                if (!empty($student['profile_picture'])) {
                    $old = getUploadsDir() . '/' . $student['profile_picture'];
                    if (file_exists($old)) unlink($old);
                }

                if (move_uploaded_file($file['tmp_name'], $dest)) {
                    $db->prepare('UPDATE students SET profile_picture = ? WHERE id = ?')
                       ->execute([$filename, $student['id']]);

                    // Refresh student data & session
                    $stmt->execute([$student['id']]);
                    $student = $stmt->fetch();
                    setCurrentUser([...$student, 'role' => 'student']);

                    setFlashMessage('success', 'Profile picture updated successfully!');
                    header('Location: dashboard.php');
                    exit;
                } else {
                    $errors['pic'] = 'Failed to save the image. Check server permissions.';
                }
            }
        }
    }

    // ── 2. Remove profile picture ─────────────────────────────────────────────
    if ($action === 'remove_pic') {
        if (!empty($student['profile_picture'])) {
            $old = getUploadsDir() . '/' . $student['profile_picture'];
            if (file_exists($old)) unlink($old);
        }
        $db->prepare('UPDATE students SET profile_picture = NULL WHERE id = ?')
           ->execute([$student['id']]);
        $stmt->execute([$student['id']]);
        $student = $stmt->fetch();
        setCurrentUser([...$student, 'role' => 'student']);
        setFlashMessage('success', 'Profile picture removed.');
        header('Location: dashboard.php');
        exit;
    }

    // ── 3. Edit personal info ─────────────────────────────────────────────────
    if ($action === 'edit_info') {
        $lastname   = trim($_POST['lastname']   ?? '');
        $firstname  = trim($_POST['firstname']  ?? '');
        $middlename = trim($_POST['middlename'] ?? '');
        $email      = trim($_POST['email']      ?? '');
        $course     = $_POST['course']          ?? '';
        $level      = $_POST['level']           ?? '';
        $address    = trim($_POST['address']    ?? '');

        if (!$lastname)  $errors['lastname']  = 'Last name is required.';
        if (!$firstname) $errors['firstname'] = 'First name is required.';
        if (!$email)     $errors['email']     = 'Email is required.';
        if (!$course)    $errors['course']    = 'Course is required.';
        if (!$level)     $errors['level']     = 'Year level is required.';
        if (!$address)   $errors['address']   = 'Address is required.';

        // Check email uniqueness (exclude self)
        if ($email && empty($errors['email'])) {
            $chk = $db->prepare('SELECT id FROM students WHERE email = ? AND id != ?');
            $chk->execute([$email, $student['id']]);
            if ($chk->fetch()) $errors['email'] = 'This email is already used by another account.';
        }

        if (empty($errors)) {
            $db->prepare("
                UPDATE students
                SET lastname=?, firstname=?, middlename=?, email=?, course=?, level=?, address=?
                WHERE id=?
            ")->execute([$lastname, $firstname, $middlename, $email, $course, $level, $address, $student['id']]);

            $stmt->execute([$student['id']]);
            $student = $stmt->fetch();
            setCurrentUser([...$student, 'role' => 'student']);
            setFlashMessage('success', 'Profile information updated!');
            header('Location: dashboard.php');
            exit;
        }
    }

    // ── 4. Change password ────────────────────────────────────────────────────
    if ($action === 'change_pw') {
        $currentPw = $_POST['current_pw'] ?? '';
        $newPw     = $_POST['new_pw']     ?? '';
        $newPw2    = $_POST['new_pw2']    ?? '';

        if (!$currentPw) $errors['current_pw'] = 'Current password is required.';
        if (!$newPw)     $errors['new_pw']     = 'New password is required.';
        if (!$newPw2)    $errors['new_pw2']    = 'Please confirm your new password.';

        if (empty($errors)) {
            if (!password_verify($currentPw, $student['password'])) {
                $errors['current_pw'] = 'Current password is incorrect.';
            } elseif ($newPw !== $newPw2) {
                $errors['new_pw2'] = 'Passwords do not match.';
            } elseif (strlen($newPw) < 6) {
                $errors['new_pw'] = 'Password must be at least 6 characters.';
            } else {
                $db->prepare('UPDATE students SET password = ? WHERE id = ?')
                   ->execute([password_hash($newPw, PASSWORD_DEFAULT), $student['id']]);
                setFlashMessage('success', 'Password changed successfully!');
                header('Location: dashboard.php');
                exit;
            }
        }
    }
}

// ── Data for dropdowns ────────────────────────────────────────────────────────
$courses = [
    'College of Computer Studies' => [
        'BSIT' => 'BSIT - Bachelor of Science in Information Technology',
        'BSCS' => 'BSCS - Bachelor of Science in Computer Science',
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
        'BEED'      => 'BEED - Elementary Education',
        'BSED-ENG'  => 'BSED - English',
        'BSED-MATH' => 'BSED - Mathematics',
    ],
    'Maritime' => [
        'BSMT'   => 'BSMT - Marine Transportation',
        'BSMarE' => 'BSMarE - Marine Engineering',
    ],
    'Criminal Justice' => ['BSCRIM' => 'BSCRIM - Criminology'],
    'Hospitality'      => ['BSHM'   => 'BSHM - Hospitality Management'],
];
$levels = ['First Year'=>'1','Second Year'=>'2','Third Year'=>'3','Fourth Year'=>'4'];

$avatarSrc = !empty($student['profile_picture'])
    ? 'uploads/avatars/' . h($student['profile_picture'])
    : '';
$initials = mb_strtoupper(mb_substr($student['firstname'],0,1).mb_substr($student['lastname'],0,1));
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8"/>
  <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title>Edit Profile — CCS Sit-in</title>
  <link rel="stylesheet" href="assets/style.css"/>
  <style>
    /* ── Edit Profile Page ───────────────────────────────────────────────── */
    #edit-profile-page {
      min-height: calc(100vh - 56px);
      align-items: flex-start;
      justify-content: center;
      padding: 2.5rem 1.5rem;
    }

    .ep-wrapper {
      width: 100%;
      max-width: 860px;
      display: flex;
      flex-direction: column;
      gap: 1.5rem;
    }

    /* Page header */
    .ep-page-title {
      font-size: 1.6rem;
      font-weight: 700;
      color: #fff;
      text-shadow: 0 2px 8px rgba(0,0,0,0.35);
      margin-bottom: 0.1rem;
    }
    .ep-page-sub {
      color: rgba(255,255,255,0.72);
      font-size: 0.9rem;
    }

    /* Cards */
    .ep-card {
      background: #fff;
      border-radius: 16px;
      box-shadow: 0 4px 24px rgba(26,42,94,0.13);
      overflow: hidden;
    }
    .ep-card-header {
      background: var(--navy);
      padding: 1rem 1.6rem;
      display: flex;
      align-items: center;
      gap: 0.7rem;
    }
    .ep-card-header-icon { font-size: 1.2rem; }
    .ep-card-title {
      color: #fff;
      font-size: 1rem;
      font-weight: 600;
      margin: 0;
    }
    .ep-card-body { padding: 1.8rem 1.6rem; }

    /* Avatar section */
    .ep-avatar-section {
      display: flex;
      align-items: center;
      gap: 2rem;
      flex-wrap: wrap;
    }
    .ep-avatar-preview {
      width: 110px; height: 110px;
      border-radius: 50%;
      border: 4px solid var(--navy);
      overflow: hidden;
      background: var(--navy);
      display: flex; align-items: center; justify-content: center;
      flex-shrink: 0;
      position: relative;
      box-shadow: 0 4px 16px rgba(26,42,94,0.18);
    }
    .ep-avatar-preview img {
      width: 100%; height: 100%;
      object-fit: cover;
      display: block;
    }
    .ep-avatar-initials-lg {
      font-size: 2.2rem;
      font-weight: 700;
      color: var(--gold);
      letter-spacing: 0.04em;
    }
    .ep-avatar-actions { display: flex; flex-direction: column; gap: 0.8rem; flex: 1; min-width: 220px; }
    .ep-avatar-actions p { color: var(--text-muted); font-size: 0.85rem; margin: 0; }

    /* Custom file input */
    .file-upload-label {
      display: inline-flex;
      align-items: center;
      gap: 0.5rem;
      background: var(--blue-btn);
      color: #fff;
      border-radius: 7px;
      padding: 0.55rem 1.1rem;
      font-size: 0.88rem;
      font-weight: 600;
      cursor: pointer;
      transition: background 0.18s;
      width: fit-content;
    }
    .file-upload-label:hover { background: var(--blue-btn-hover); }
    .file-upload-label input[type="file"] { display: none; }
    #file-chosen {
      font-size: 0.82rem;
      color: var(--text-muted);
      font-style: italic;
    }
    .btn-remove-pic {
      background: none;
      border: 1.5px solid var(--red);
      color: var(--red);
      border-radius: 7px;
      padding: 0.5rem 1rem;
      font-size: 0.85rem;
      font-weight: 600;
      cursor: pointer;
      transition: background 0.18s, color 0.18s;
      width: fit-content;
    }
    .btn-remove-pic:hover { background: var(--red); color: #fff; }

    /* Fields grid */
    .ep-fields-grid {
      display: grid;
      grid-template-columns: 1fr 1fr;
      gap: 0 1.5rem;
    }
    .ep-fields-grid .field-group.full-width { grid-column: 1 / -1; }

    /* Section divider */
    .ep-section-label {
      font-size: 0.78rem;
      font-weight: 700;
      text-transform: uppercase;
      letter-spacing: 0.08em;
      color: var(--text-muted);
      border-bottom: 1.5px solid var(--border);
      padding-bottom: 0.4rem;
      margin-bottom: 1.2rem;
      grid-column: 1 / -1;
    }

    /* Inline alerts */
    .ep-alert {
      padding: 0.7rem 1rem;
      border-radius: 8px;
      font-size: 0.88rem;
      font-weight: 500;
      margin-bottom: 1.2rem;
      display: flex;
      align-items: center;
      gap: 0.5rem;
    }
    .ep-alert-success { background: #d1fae5; color: #065f46; border: 1px solid #a7f3d0; }
    .ep-alert-error   { background: #fde8e8; color: #b52b28; border: 1px solid #f5c6c6; }

    /* Save button */
    .btn-save {
      background: var(--navy);
      color: #fff;
      border: none;
      border-radius: 7px;
      padding: 0.7rem 2rem;
      font-size: 0.95rem;
      font-weight: 600;
      cursor: pointer;
      margin-top: 0.5rem;
      transition: background 0.18s, transform 0.1s;
    }
    .btn-save:hover { background: var(--navy-light); }
    .btn-save:active { transform: scale(0.98); }

    /* Readonly ID badge */
    .id-badge {
      display: inline-block;
      background: var(--bg);
      border: 1.5px solid var(--border);
      border-radius: 7px;
      padding: 0.75rem 1rem;
      font-size: 0.92rem;
      color: var(--text-muted);
      width: 100%;
    }

    @media (max-width: 680px) {
      .ep-fields-grid { grid-template-columns: 1fr; }
      .ep-fields-grid .field-group.full-width { grid-column: 1; }
      .ep-avatar-section { flex-direction: column; align-items: flex-start; }
    }

    /* Nav avatar & profile btn styles */
    .nav-profile-btn {
      display: flex !important;
      align-items: center;
      gap: 0.5rem;
      background: rgba(255,255,255,0.1) !important;
      border: 1.5px solid rgba(255,255,255,0.22) !important;
      border-radius: 50px !important;
      padding: 0.3rem 0.9rem 0.3rem 0.35rem !important;
      font-weight: 500 !important;
      transition: background 0.18s, border-color 0.18s !important;
    }
    .nav-profile-btn:hover, .nav-profile-btn.active {
      background: rgba(255,255,255,0.2) !important;
      border-color: rgba(255,255,255,0.45) !important;
      color: #fff !important;
    }
    .nav-avatar-wrap {
      width: 28px; height: 28px; border-radius: 50%; overflow: hidden;
      flex-shrink: 0; background: var(--gold);
      display: flex; align-items: center; justify-content: center;
      border: 2px solid rgba(255,255,255,0.35);
    }
    .nav-avatar-img { width:100%; height:100%; object-fit:cover; display:block; }
    .nav-avatar-initials { font-size:0.68rem; font-weight:700; color:var(--navy); }
    .nav-logout-link { color: #f5a0a0 !important; }
    .nav-logout-link:hover { background: rgba(217,83,79,0.18) !important; color: #ff8080 !important; }
  </style>
</head>
<body>
<?php include 'includes/navbar.php'; ?>

<div id="edit-profile-page" class="page active">
  <div class="ep-wrapper">

    <div>
      <h1 class="ep-page-title">Edit Profile</h1>
      <p class="ep-page-sub">Update your personal information and account settings</p>
    </div>

    <!-- ── CARD 1: Profile Picture ─────────────────────────────────────── -->
    <div class="ep-card">
      <div class="ep-card-header">
        <span class="ep-card-header-icon">📸</span>
        <h2 class="ep-card-title">Profile Picture</h2>
      </div>
      <div class="ep-card-body">

        <?php if (!empty($errors['pic'])): ?>
          <div class="ep-alert ep-alert-error">✕ <?= h($errors['pic']) ?></div>
        <?php endif; ?>

        <div class="ep-avatar-section">
          <!-- Preview -->
          <div class="ep-avatar-preview" id="avatar-preview-wrap">
            <?php if ($avatarSrc): ?>
              <img id="avatar-preview-img" src="<?= h($avatarSrc) ?>" alt="Profile picture"/>
            <?php else: ?>
              <span class="ep-avatar-initials-lg" id="avatar-preview-initials"><?= h($initials) ?></span>
            <?php endif; ?>
          </div>

          <!-- Upload form -->
          <div class="ep-avatar-actions">
            <p>Accepted formats: JPG, PNG, GIF, WEBP · Max 2 MB</p>

            <form method="POST" enctype="multipart/form-data" id="pic-form">
              <input type="hidden" name="action" value="upload_pic"/>
              <label class="file-upload-label">
                📁 Choose Image
                <input type="file" name="profile_pic" id="profile-pic-input"
                       accept="image/jpeg,image/png,image/gif,image/webp"
                       onchange="previewAvatar(this)"/>
              </label>
              <span id="file-chosen">No file chosen</span>
              <button type="submit" class="btn-save" style="margin-top:0.8rem;">Upload Picture</button>
            </form>

            <?php if ($avatarSrc): ?>
              <form method="POST" onsubmit="return confirm('Remove your profile picture?')">
                <input type="hidden" name="action" value="remove_pic"/>
                <button type="submit" class="btn-remove-pic">🗑 Remove Picture</button>
              </form>
            <?php endif; ?>
          </div>
        </div>
      </div>
    </div>

    <!-- ── CARD 2: Personal Information ───────────────────────────────── -->
    <div class="ep-card">
      <div class="ep-card-header">
        <span class="ep-card-header-icon">👤</span>
        <h2 class="ep-card-title">Personal Information</h2>
      </div>
      <div class="ep-card-body">

        <form method="POST">
          <input type="hidden" name="action" value="edit_info"/>
          <div class="ep-fields-grid">

            <div class="ep-section-label">Account</div>

            <div class="field-group full-width">
              <span class="id-badge">🔒 <?= h($student['id']) ?></span>
              <span class="field-label">ID Number (cannot be changed)</span>
            </div>

            <div class="ep-section-label">Name</div>

            <div class="field-group">
              <input type="text" name="lastname" placeholder="Last Name"
                     value="<?= h($student['lastname']) ?>"
                     class="<?= isset($errors['lastname']) ? 'input-error' : '' ?>"/>
              <span class="field-label">Last Name</span>
              <?php if (isset($errors['lastname'])): ?>
                <span class="error-tip"><?= h($errors['lastname']) ?></span>
              <?php endif; ?>
            </div>

            <div class="field-group">
              <input type="text" name="firstname" placeholder="First Name"
                     value="<?= h($student['firstname']) ?>"
                     class="<?= isset($errors['firstname']) ? 'input-error' : '' ?>"/>
              <span class="field-label">First Name</span>
              <?php if (isset($errors['firstname'])): ?>
                <span class="error-tip"><?= h($errors['firstname']) ?></span>
              <?php endif; ?>
            </div>

            <div class="field-group full-width">
              <input type="text" name="middlename" placeholder="Middle Name (optional)"
                     value="<?= h($student['middlename'] ?? '') ?>"/>
              <span class="field-label">Middle Name</span>
            </div>

            <div class="ep-section-label">Contact & Academic</div>

            <div class="field-group">
              <input type="email" name="email" placeholder="Email address"
                     value="<?= h($student['email']) ?>"
                     class="<?= isset($errors['email']) ? 'input-error' : '' ?>"/>
              <span class="field-label">Email</span>
              <?php if (isset($errors['email'])): ?>
                <span class="error-tip"><?= h($errors['email']) ?></span>
              <?php endif; ?>
            </div>

            <div class="field-group">
              <select name="course" class="<?= isset($errors['course']) ? 'input-error' : '' ?>">
                <option value="" disabled>Select Course</option>
                <?php foreach ($courses as $group => $opts): ?>
                  <optgroup label="<?= h($group) ?>">
                    <?php foreach ($opts as $val => $label): ?>
                      <option value="<?= h($val) ?>" <?= $student['course'] === $val ? 'selected' : '' ?>>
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
              <select name="level" class="<?= isset($errors['level']) ? 'input-error' : '' ?>">
                <option value="" disabled>Select Year Level</option>
                <?php foreach ($levels as $val => $label): ?>
                  <option value="<?= h($val) ?>" <?= $student['level'] === $val ? 'selected' : '' ?>>
                    <?= h($label) ?>
                  </option>
                <?php endforeach; ?>
              </select>
              <span class="field-label">Year Level</span>
              <?php if (isset($errors['level'])): ?>
                <span class="error-tip"><?= h($errors['level']) ?></span>
              <?php endif; ?>
            </div>

            <div class="field-group full-width">
              <input type="text" name="address" placeholder="Complete Address"
                     value="<?= h($student['address']) ?>"
                     class="<?= isset($errors['address']) ? 'input-error' : '' ?>"/>
              <span class="field-label">Address</span>
              <?php if (isset($errors['address'])): ?>
                <span class="error-tip"><?= h($errors['address']) ?></span>
              <?php endif; ?>
            </div>

          </div><!-- /.ep-fields-grid -->

          <button type="submit" class="btn-save">💾 Save Changes</button>
        </form>
      </div>
    </div>

    <!-- ── CARD 3: Change Password ─────────────────────────────────────── -->
    <div class="ep-card">
      <div class="ep-card-header">
        <span class="ep-card-header-icon">🔑</span>
        <h2 class="ep-card-title">Change Password</h2>
      </div>
      <div class="ep-card-body">

        <form method="POST">
          <input type="hidden" name="action" value="change_pw"/>
          <div class="ep-fields-grid">

            <div class="field-group full-width">
              <input type="password" name="current_pw" placeholder="Enter current password"
                     class="<?= isset($errors['current_pw']) ? 'input-error' : '' ?>"/>
              <span class="field-label">Current Password</span>
              <?php if (isset($errors['current_pw'])): ?>
                <span class="error-tip"><?= h($errors['current_pw']) ?></span>
              <?php endif; ?>
            </div>

            <div class="field-group">
              <input type="password" name="new_pw" placeholder="New password (min. 6 chars)"
                     class="<?= isset($errors['new_pw']) ? 'input-error' : '' ?>"/>
              <span class="field-label">New Password</span>
              <?php if (isset($errors['new_pw'])): ?>
                <span class="error-tip"><?= h($errors['new_pw']) ?></span>
              <?php endif; ?>
            </div>

            <div class="field-group">
              <input type="password" name="new_pw2" placeholder="Repeat new password"
                     class="<?= isset($errors['new_pw2']) ? 'input-error' : '' ?>"/>
              <span class="field-label">Confirm New Password</span>
              <?php if (isset($errors['new_pw2'])): ?>
                <span class="error-tip"><?= h($errors['new_pw2']) ?></span>
              <?php endif; ?>
            </div>

          </div>
          <button type="submit" class="btn-save">🔒 Update Password</button>
        </form>
      </div>
    </div>

  </div><!-- /.ep-wrapper -->
</div>

<script>
// Live preview when a file is chosen
function previewAvatar(input) {
  const label = document.getElementById('file-chosen');
  const wrap  = document.getElementById('avatar-preview-wrap');

  if (!input.files || !input.files[0]) {
    label.textContent = 'No file chosen';
    return;
  }

  const file = input.files[0];
  label.textContent = file.name;

  const reader = new FileReader();
  reader.onload = function(e) {
    // Remove initials span if present
    const initials = wrap.querySelector('.ep-avatar-initials-lg');
    if (initials) initials.remove();

    let img = wrap.querySelector('img');
    if (!img) {
      img = document.createElement('img');
      img.id = 'avatar-preview-img';
      wrap.appendChild(img);
    }
    img.src = e.target.result;
  };
  reader.readAsDataURL(file);
}
</script>
</body>
</html>
