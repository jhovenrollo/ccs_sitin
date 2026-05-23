<?php
require_once 'includes/auth.php';
requireAdmin();

$db = getDB();

$toastMsg  = getFlashMessage('success');
$toastType = $toastMsg ? 'success' : 'info';

// ── POST actions ──────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'admin_sitin') {
        $sid = trim($_POST['student_id'] ?? '');
        $s   = $db->prepare('SELECT * FROM students WHERE id = ?');
        $s->execute([$sid]);
        $student = $s->fetch();
        if (!$student) {
            $toastMsg = 'Student not found.'; $toastType = 'error';
        } elseif ($student['remaining_sessions'] <= 0) {
            $toastMsg = $student['firstname'].' has no remaining sessions.'; $toastType = 'error';
        } else {
            $chk = $db->prepare('SELECT id FROM sitin_logs WHERE student_id = ? AND time_out IS NULL');
            $chk->execute([$sid]);
            if ($chk->fetch()) {
                $toastMsg = 'Student already has an active session.'; $toastType = 'error';
            } else {
                $logId = 'log_'.time().rand(100,999);
                $purpose = trim($_POST['purpose'] ?? 'Admin initiated');
                $lab = trim($_POST['lab'] ?? '');
                $computer = (int)($_POST['computer'] ?? 0);
                if ($computer) {
                    $chkComp = $db->prepare('SELECT id FROM sitin_logs WHERE lab = ? AND computer = ? AND time_out IS NULL');
                    $chkComp->execute([$lab, $computer]);
                    if ($chkComp->fetch()) {
                        $toastMsg = 'Computer is already occupied.'; $toastType = 'error';
                        setFlashMessage('success', $toastMsg);
                        header('Location: admin.php?tab=sitin-log'); exit;
                    }
                }
                $ins = $db->prepare('INSERT INTO sitin_logs (id, student_id, student_name, time_in, purpose, lab, computer) VALUES (?,?,?,?,?,?,?)');
                $ins->execute([$logId, $student['id'], $student['firstname'].' '.$student['lastname'], date('c'), $purpose, $lab, $computer ?: null]);
                $toastMsg = 'Sit-in started for '.$student['firstname'].' '.$student['lastname'].'.';
                $toastType = 'success';
            }
        }
        setFlashMessage('success', $toastMsg);
        header('Location: admin.php?tab=sitin-log'); exit;
    }

    if ($action === 'time_out') {
        $logId = $_POST['log_id'] ?? '';
        $upd   = $db->prepare('UPDATE sitin_logs SET time_out = ? WHERE id = ?');
        $upd->execute([date('c'), $logId]);
        // Decrement remaining sessions and increment sitin count
        $updStudent = $db->prepare('UPDATE students SET remaining_sessions = remaining_sessions - 1, sitin_count = sitin_count + 1 WHERE id = (SELECT student_id FROM sitin_logs WHERE id = ?)');
        $updStudent->execute([$logId]);
        setFlashMessage('success', 'Student timed out. Session completed.');
        header('Location: admin.php?tab=sitin-log'); exit;
    }

    if ($action === 'delete_student') {
        $sid = $_POST['student_id'] ?? '';
        $db->prepare('DELETE FROM students WHERE id = ?')->execute([$sid]);
        $toastMsg = 'Student removed.'; $toastType = 'info';
    }

    if ($action === 'add_announcement') {
        $title = trim($_POST['announcement_title'] ?? '');
        $content = trim($_POST['announcement_content'] ?? '');
        if (!$title) {
            $toastMsg = 'Announcement title is required.'; $toastType = 'error';
        } elseif (!$content) {
            $toastMsg = 'Announcement content is required.'; $toastType = 'error';
        } else {
            $annId = 'ann_'.time().rand(100,999);
            $ins = $db->prepare('INSERT INTO announcements (id, title, content, posted_at) VALUES (?,?,?,?)');
            $ins->execute([$annId, $title, $content, date('c')]);
            $toastMsg = 'Announcement posted successfully.'; $toastType = 'success';
        }
    }

    if ($action === 'delete_announcement') {
        $annId = trim($_POST['announcement_id'] ?? '');
        if ($annId) {
            $db->prepare('DELETE FROM announcements WHERE id = ?')->execute([$annId]);
            $toastMsg = 'Announcement deleted.'; $toastType = 'info';
        }
    }

    if ($action === 'accept_reservation') {
        $resId = $_POST['reservation_id'] ?? '';
        $res = $db->prepare('SELECT * FROM reservations WHERE id = ? AND status = ?');
        $res->execute([$resId, 'pending']);
        $reservation = $res->fetch();
        if (!$reservation) {
            $toastMsg = 'Reservation not found.'; $toastType = 'error';
        } else {
            $student = $db->prepare('SELECT * FROM students WHERE id = ?');
            $student->execute([$reservation['student_id']]);
            $stu = $student->fetch();
            if (!$stu) {
                $toastMsg = 'Student not found.'; $toastType = 'error';
            } elseif ($stu['remaining_sessions'] <= 0) {
                $toastMsg = $stu['firstname'].' has no remaining sessions.'; $toastType = 'error';
            } else {
                $chk = $db->prepare('SELECT id FROM sitin_logs WHERE student_id = ? AND time_out IS NULL');
                $chk->execute([$stu['id']]);
                if ($chk->fetch()) {
                    $toastMsg = 'Student already has an active session.'; $toastType = 'error';
                } else {
                    $chkComp = $db->prepare('SELECT id FROM sitin_logs WHERE lab = ? AND computer = ? AND time_out IS NULL');
                    $chkComp->execute([$reservation['lab'], $reservation['computer']]);
                    if ($chkComp->fetch()) {
                        $toastMsg = 'Computer is already occupied.'; $toastType = 'error';
                    } else {
                        $logId = 'log_'.time().rand(100,999);
                        $ins = $db->prepare('INSERT INTO sitin_logs (id, student_id, student_name, time_in, purpose, lab, computer) VALUES (?,?,?,?,?,?,?)');
                        $ins->execute([$logId, $stu['id'], $stu['firstname'].' '.$stu['lastname'], date('c'), $reservation['purpose'], $reservation['lab'], $reservation['computer']]);
                        $upd = $db->prepare('UPDATE reservations SET status = ? WHERE id = ?');
                        $upd->execute(['accepted', $resId]);
                        $toastMsg = 'Reservation accepted. Sit-in started for '.$stu['firstname'].' '.$stu['lastname'].'.';
                        $toastType = 'success';
                    }
                }
            }
        }
        setFlashMessage('success', $toastMsg);
        header('Location: admin.php?tab=reservations'); exit;
    }

    if ($action === 'add_student' || $action === 'edit_student') {
        $studentId   = trim($_POST['student_id'] ?? '');
        $lastname    = trim($_POST['lastname'] ?? '');
        $firstname   = trim($_POST['firstname'] ?? '');
        $middlename  = trim($_POST['middlename'] ?? '');
        $email       = trim($_POST['email'] ?? '');
        $course      = trim($_POST['course'] ?? '');
        $level       = trim($_POST['level'] ?? '');
        $address     = trim($_POST['address'] ?? '');
        $password    = $_POST['password'] ?? '';
        $originalId  = trim($_POST['original_id'] ?? '');

        if (!$studentId)   { $toastMsg = 'Student ID is required.'; $toastType = 'error'; }
        elseif (!$lastname){ $toastMsg = 'Last name is required.'; $toastType = 'error'; }
        elseif (!$firstname){ $toastMsg = 'First name is required.'; $toastType = 'error'; }
        elseif (!$email)   { $toastMsg = 'Email is required.'; $toastType = 'error'; }
        elseif (!$course)  { $toastMsg = 'Course is required.'; $toastType = 'error'; }
        elseif (!$level)   { $toastMsg = 'Year level is required.'; $toastType = 'error'; }
        elseif (!$address) { $toastMsg = 'Address is required.'; $toastType = 'error'; }
        else {
            $checkId = $db->prepare('SELECT id FROM students WHERE id = ?' . ($action === 'edit_student' ? ' AND id != ?' : ''));
            $checkId->execute($action === 'edit_student' ? [$studentId, $originalId] : [$studentId]);
            if ($checkId->fetch()) {
                $toastMsg = 'ID number already exists.'; $toastType = 'error';
            } else {
                $checkEmail = $db->prepare('SELECT id FROM students WHERE email = ?' . ($action === 'edit_student' ? ' AND id != ?' : ''));
                $checkEmail->execute($action === 'edit_student' ? [$email, $originalId] : [$email]);
                if ($checkEmail->fetch()) {
                    $toastMsg = 'Email already exists.'; $toastType = 'error';
                } else {
                    if ($action === 'add_student') {
                        if (!$password) {
                            $toastMsg = 'Password is required for new students.'; $toastType = 'error';
                        } else {
                            $stmt = $db->prepare('INSERT INTO students (id, lastname, firstname, middlename, email, course, level, password, address, registered_at, sitin_count, remaining_sessions) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, 30)');
                            $stmt->execute([$studentId, $lastname, $firstname, $middlename, $email, $course, $level, password_hash($password, PASSWORD_DEFAULT), $address, date('c')]);
                            $toastMsg = 'Student added successfully.'; $toastType = 'success';
                        }
                    } else {
                        $sql = 'UPDATE students SET id = ?, lastname = ?, firstname = ?, middlename = ?, email = ?, course = ?, level = ?, address = ? WHERE id = ?';
                        $params = [$studentId, $lastname, $firstname, $middlename, $email, $course, $level, $address, $originalId];
                        if ($password) {
                            $sql = 'UPDATE students SET id = ?, lastname = ?, firstname = ?, middlename = ?, email = ?, course = ?, level = ?, address = ?, password = ? WHERE id = ?';
                            $params = [$studentId, $lastname, $firstname, $middlename, $email, $course, $level, $address, password_hash($password, PASSWORD_DEFAULT), $originalId];
                        }
                        $stmt = $db->prepare($sql);
                        $stmt->execute($params);
                        $toastMsg = 'Student information updated.'; $toastType = 'success';
                    }
                }
            }
        }
    }

    if ($action === 'export_sitin_csv') {
        $dateFrom  = $_POST['date_from'] ?? '';
        $dateTo    = $_POST['date_to'] ?? '';
        $purpose   = $_POST['filter_purpose'] ?? '';
        $lab       = $_POST['filter_lab'] ?? '';
        $status    = $_POST['filter_status'] ?? '';

        $sql = 'SELECT * FROM sitin_logs WHERE 1=1';
        $params = [];
        if ($dateFrom) { $sql .= ' AND DATE(time_in) >= ?'; $params[] = $dateFrom; }
        if ($dateTo)   { $sql .= ' AND DATE(time_in) <= ?'; $params[] = $dateTo; }
        if ($purpose)  { $sql .= ' AND purpose = ?'; $params[] = $purpose; }
        if ($lab)      { $sql .= ' AND lab = ?'; $params[] = $lab; }
        if ($status === 'active')   { $sql .= ' AND time_out IS NULL'; }
        if ($status === 'completed'){ $sql .= ' AND time_out IS NOT NULL'; }
        $sql .= ' ORDER BY time_in DESC';
        $stmt = $db->prepare($sql); $stmt->execute($params);
        $rows = $stmt->fetchAll();

        header('Content-Type: text/csv');
        header('Content-Disposition: attachment; filename="sitin_report_'.date('Ymd').'.csv"');
        $out = fopen('php://output', 'w');
        fputcsv($out, ['Student ID','Name','Purpose','Lab','Computer','Date','Time In','Time Out','Status']);
        foreach ($rows as $r) {
            $fmtDt = function($raw) {
                if (!$raw) return ['', ''];
                try {
                    $tz = new DateTimeZone('Asia/Manila');
                    $dt = new DateTime($raw, $tz);
                    $dt->setTimezone($tz);
                    return [$dt->format('Y-m-d'), $dt->format('g:i A')];
                } catch (Exception $e) { return [$raw, '']; }
            };
            [$tiDate, $tiTime] = $fmtDt($r['time_in']);
            [, $toTime] = $fmtDt($r['time_out'] ?? '');
            fputcsv($out, [
                $r['student_id'], $r['student_name'], $r['purpose'] ?? '', $r['lab'] ?? '',
                $r['computer'] ?? '', $tiDate, $tiTime, $toTime,
                ($r['time_out'] ?? '') ? 'Completed' : 'Active'
            ]);
        }
        fclose($out); exit;
    }

    // ── Lab Software: Add ─────────────────────────────────────────────────────
    if ($action === 'add_lab_software') {
        $lab      = trim($_POST['sw_lab'] ?? '');
        $name     = trim($_POST['sw_name'] ?? '');
        $version  = trim($_POST['sw_version'] ?? '');
        $category = trim($_POST['sw_category'] ?? '');
        $desc     = trim($_POST['sw_desc'] ?? '');

        if (!$lab || !$name) {
            $toastMsg = 'Lab and software name are required.'; $toastType = 'error';
        } else {
            // Ensure table exists
            $db->exec("CREATE TABLE IF NOT EXISTS lab_software (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                lab TEXT NOT NULL,
                name TEXT NOT NULL,
                version TEXT,
                category TEXT,
                description TEXT,
                added_at TEXT NOT NULL
            )");
            $ins = $db->prepare('INSERT INTO lab_software (lab, name, version, category, description, added_at) VALUES (?,?,?,?,?,?)');
            $ins->execute([$lab, $name, $version, $category, $desc, date('c')]);
            $toastMsg = 'Software "' . h($name) . '" added to ' . h($lab) . '.';
            $toastType = 'success';
        }
        header('Location: admin.php?tab=reservations'); exit;
    }

    // ── Lab Software: Delete ──────────────────────────────────────────────────
    if ($action === 'delete_lab_software') {
        $swId = (int)($_POST['sw_id'] ?? 0);
        if ($swId) {
            $db->prepare('DELETE FROM lab_software WHERE id = ?')->execute([$swId]);
            $toastMsg = 'Software removed.'; $toastType = 'info';
        }
        header('Location: admin.php?tab=reservations'); exit;
    }

    if ($action === 'reset_sessions') {
        $db->prepare('UPDATE students SET remaining_sessions = 30')->execute();
        $toastMsg = 'All student sessions have been reset to 30.'; $toastType = 'success';
    }

    // ── Rewards / Points ──────────────────────────────────────────────────────
    if ($action === 'add_reward') {
        $rwStudentId = trim($_POST['rw_student_id'] ?? '');
        $rwPoints    = (int)($_POST['rw_points']    ?? 0);
        $rwReason    = trim($_POST['rw_reason']     ?? '');

        if (!$rwStudentId || !$rwReason) {
            $toastMsg = 'Student and reason are required.'; $toastType = 'error';
        } elseif ($rwPoints === 0) {
            $toastMsg = 'Points cannot be zero.'; $toastType = 'error';
        } else {
            $chkStu = $db->prepare('SELECT id, firstname, lastname FROM students WHERE id = ?');
            $chkStu->execute([$rwStudentId]);
            $rwStudent = $chkStu->fetch();
            if (!$rwStudent) {
                $toastMsg = 'Student not found.'; $toastType = 'error';
            } else {
                // Update points (allow negative to deduct)
                $db->prepare('UPDATE students SET points = MAX(0, COALESCE(points,0) + ?) WHERE id = ?')
                   ->execute([$rwPoints, $rwStudentId]);
                // Log it
                $db->prepare('INSERT INTO rewards_log (id, student_id, points, reason, awarded_at) VALUES (?,?,?,?,?)')
                   ->execute(['rw_'.time().rand(100,999), $rwStudentId, $rwPoints, $rwReason, date('c')]);
                $sign = $rwPoints > 0 ? '+' : '';
                $toastMsg = $sign.$rwPoints.' points awarded to '.$rwStudent['firstname'].' '.$rwStudent['lastname'].'.';
                $toastType = 'success';
            }
        }
        setFlashMessage($toastType, $toastMsg);
        header('Location: admin.php?tab=rewards'); exit;
    }

    // ── Computer Status Management ────────────────────────────────────────────
    if ($action === 'set_computer_status') {
        $csLab      = trim($_POST['cs_lab']      ?? '');
        $csComputer = (int)($_POST['cs_computer'] ?? 0);
        $csStatus   = trim($_POST['cs_status']   ?? 'available');
        $csNote     = trim($_POST['cs_note']     ?? '');

        $allowed = ['available', 'maintenance', 'disabled'];
        if (!$csLab || !$csComputer || !in_array($csStatus, $allowed)) {
            $toastMsg = 'Invalid computer status data.'; $toastType = 'error';
        } else {
            $db->prepare("
                INSERT INTO computer_status (lab, computer, status, note, updated_at)
                VALUES (?, ?, ?, ?, ?)
                ON CONFLICT(lab, computer) DO UPDATE SET
                    status     = excluded.status,
                    note       = excluded.note,
                    updated_at = excluded.updated_at
            ")->execute([$csLab, $csComputer, $csStatus, $csNote, date('c')]);
            $toastMsg = 'Computer '.$csLab.' PC '.$csComputer.' set to '.ucfirst($csStatus).'.';
            $toastType = 'success';
        }
        setFlashMessage('success', $toastMsg);
        header('Location: admin.php?tab=computers'); exit;
    }

    if ($action === 'search_students') {
        $q = trim($_POST['q'] ?? '');
        if ($q) {
            $like = '%'.$q.'%';
            $stmt = $db->prepare('SELECT * FROM students WHERE id LIKE ? OR firstname LIKE ? OR lastname LIKE ? ORDER BY lastname');
            $stmt->execute([$like, $like, $like]);
            $results = $stmt->fetchAll();
            echo '<table class="data-table" style="width:100%"><thead><tr><th>ID</th><th>Name</th><th>Course</th><th>Level</th><th>Email</th><th>Sessions Left</th><th>Actions</th></tr></thead><tbody>';
            if (empty($results)) {
                echo '<tr><td colspan="7" style="text-align:center;">No students found.</td></tr>';
            } else {
                foreach ($results as $s) {
                    $studentId = h($s['id']);
                    $studentName = h($s['firstname'].' '.$s['lastname']);
                    $remaining = (int)$s['remaining_sessions'];
                    $badge = 'session-badge '.($s['remaining_sessions'] < 5 ? 'low' : '');
                    echo "<tr><td>{$studentId}</td><td><a href='#' onclick='openSitinModalFromSearch(this)' data-student-id='{$studentId}' data-student-name='{$studentName}' data-remaining='{$remaining}' style='color:var(--navy); text-decoration:none;'>{$studentName}</a></td><td>".h($s['course'])."</td><td>".h($s['level'])."</td><td>".h($s['email'])."</td><td><span class=\"{$badge}\">{$remaining}</span></td><td>—</td></tr>";
                }
            }
            echo '</tbody></table>';
        }
        exit;
    }
}

// ── Fetch data ────────────────────────────────────────────────────────────────
$search = trim($_GET['q'] ?? '');
$studentSearch = trim($_GET['student_q'] ?? '');

$studentsQuery = $db->prepare(
    $studentSearch
    ? "SELECT * FROM students WHERE id LIKE ? OR firstname LIKE ? OR lastname LIKE ? OR course LIKE ? OR level LIKE ? ORDER BY lastname"
    : "SELECT * FROM students ORDER BY firstname"
);
if ($studentSearch) {
    $like = '%'.$studentSearch.'%';
    $studentsQuery->execute([$like, $like, $like, $like, $like]);
} else {
    $studentsQuery->execute();
}
$students = $studentsQuery->fetchAll();

$logs = $db->query('SELECT * FROM sitin_logs WHERE time_out IS NULL ORDER BY time_in DESC')->fetchAll();

$announcements = $db->query('SELECT * FROM announcements ORDER BY posted_at DESC')->fetchAll();

$reservations = $db->query('SELECT r.*, s.firstname, s.lastname FROM reservations r JOIN students s ON r.student_id = s.id WHERE r.status = \'pending\' ORDER BY r.requested_at DESC')->fetchAll();

$feedbacks = $db->query('SELECT f.*, s.firstname, s.lastname FROM feedback f JOIN students s ON f.student_id = s.id ORDER BY f.submitted_at DESC')->fetchAll();

// Rewards
$rewardsLog      = $db->query('SELECT r.*, s.firstname, s.lastname FROM rewards_log r JOIN students s ON r.student_id = s.id ORDER BY r.awarded_at DESC')->fetchAll();
$rewardsStudents = $db->query('SELECT id, firstname, lastname, course, level, COALESCE(points,0) AS points FROM students ORDER BY points DESC, lastname ASC')->fetchAll();

// ── Lab Software ──────────────────────────────────────────────────────────────
$db->exec("CREATE TABLE IF NOT EXISTS lab_software (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    lab TEXT NOT NULL,
    name TEXT NOT NULL,
    version TEXT,
    category TEXT,
    description TEXT,
    added_at TEXT NOT NULL
)");
$labSoftware = $db->query('SELECT * FROM lab_software ORDER BY lab, category, name')->fetchAll();
$labSoftwareByLab = [];
foreach ($labSoftware as $sw) {
    $labSoftwareByLab[$sw['lab']][] = $sw;
}
$definedLabs = ['524','526','528','530','542','544'];

// ── Computer Status ───────────────────────────────────────────────────────────
$db->exec("CREATE TABLE IF NOT EXISTS computer_status (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    lab TEXT NOT NULL,
    computer INTEGER NOT NULL,
    status TEXT NOT NULL DEFAULT 'available',
    note TEXT DEFAULT '',
    updated_at TEXT NOT NULL,
    UNIQUE(lab, computer)
)");
$csRows = $db->query('SELECT * FROM computer_status')->fetchAll();
$computerStatusMap = []; // ['LAB524'][3] = ['status'=>'maintenance','note'=>'...']
foreach ($csRows as $csr) {
    $computerStatusMap[$csr['lab']][$csr['computer']] = $csr;
}

$totalStudents  = (int)$db->query('SELECT COUNT(*) FROM students')->fetchColumn();
$activeSitins   = (int)$db->query('SELECT COUNT(*) FROM sitin_logs WHERE time_out IS NULL')->fetchColumn();
$totalSessions  = (int)$db->query('SELECT COUNT(*) FROM sitin_logs')->fetchColumn();

// ── Leaderboard & Analytics for admin dashboard ───────────────────────────────
$adminLeaderboard = $db->query(
    "SELECT id, firstname, lastname, course, level, sitin_count, profile_picture
     FROM students
     ORDER BY sitin_count DESC
     LIMIT 3"
)->fetchAll();

$adminPurposeStats = $db->query(
    "SELECT purpose, COUNT(*) AS total
     FROM sitin_logs
     WHERE purpose IS NOT NULL AND purpose != ''
     GROUP BY purpose
     ORDER BY total DESC"
)->fetchAll();

$adminLabStats = $db->query(
    "SELECT lab, COUNT(*) AS total
     FROM sitin_logs
     WHERE lab IS NOT NULL AND lab != ''
     GROUP BY lab
     ORDER BY total DESC"
)->fetchAll();

$adminDailyStats = $db->query(
    "SELECT DATE(time_in) AS day, COUNT(*) AS total
     FROM sitin_logs
     WHERE time_in >= DATE('now', '-6 days')
     GROUP BY DATE(time_in)
     ORDER BY day ASC"
)->fetchAll();

$adminPurposeMax = !empty($adminPurposeStats) ? max(array_column($adminPurposeStats,'total')) : 1;
$adminLabMax     = !empty($adminLabStats)     ? max(array_column($adminLabStats,'total'))     : 1;
$adminDailyMax   = !empty($adminDailyStats)   ? max(array_column($adminDailyStats,'total'))   : 1;
$adminMedalColors = ['#FFD700','#C0C0C0','#CD7F32'];
$adminMedalLabels = ['🥇 1st','🥈 2nd','🥉 3rd'];



?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8"/>
  <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title>Admin Dashboard — CCS Sit-in</title>
  <link rel="stylesheet" href="assets/style.css"/>
</head>
<body>
<?php include 'includes/navbar.php'; ?>

<?php if ($toastMsg): ?>
<div id="auto-toast" class="toast toast-<?= h($toastType) ?> toast-show">
  <span class="toast-icon"><?= $toastType === 'success' ? '✓' : ($toastType === 'info' ? 'ℹ' : '✕') ?></span>
  <span><?= h($toastMsg) ?></span>
</div>
<script>
  setTimeout(() => {
    const t = document.getElementById('auto-toast');
    if (t) { t.classList.remove('toast-show'); setTimeout(() => t.remove(), 400); }
  }, 3000);
</script>
<?php endif; ?>

<div class="page active dashboard-page">
  <div class="dashboard-wrapper">

    <!-- SIDEBAR -->
    <aside class="sidebar">
      <div class="sidebar-logo">
        <img src="assets/ccs.png" alt="CCS Logo"/>
      </div>
      <nav class="sidebar-nav">
        <a class="sidebar-link" id="search-link" onclick="openSearchModal()" style="cursor:pointer;">
          <span class="sidebar-icon">🔍</span> Search
        </a>
        <a class="sidebar-link" id="tab-btn-sitin-log" onclick="dashTab('sitin-log',this)" style="cursor:pointer;">
          <span class="sidebar-icon">👨‍💻</span> Sit-in
        </a>
        <a class="sidebar-link" id="tab-btn-students" onclick="dashTab('students',this)" style="cursor:pointer;">
          <span class="sidebar-icon">👥</span> Students
        </a>
        <a class="sidebar-link" id="tab-btn-sitin-records" onclick="dashTab('sitin-records',this)" style="cursor:pointer;">
          <span class="sidebar-icon">📋</span> Sit-in Records
        </a>
        <a class="sidebar-link" id="tab-btn-reservations" onclick="dashTab('reservations',this)" style="cursor:pointer;">
          <span class="sidebar-icon">📅</span> Reservations
        </a>
        <a class="sidebar-link" id="tab-btn-computers" onclick="dashTab('computers',this)" style="cursor:pointer;">
          <span class="sidebar-icon">🖥️</span> Computers
        </a>
        <a class="sidebar-link" id="tab-btn-feedback-reports" onclick="dashTab('feedback-reports',this)" style="cursor:pointer;">
          <span class="sidebar-icon">📩</span> Feedback Reports
        </a>
        <a class="sidebar-link" id="tab-btn-rewards" onclick="dashTab('rewards',this)" style="cursor:pointer;">
          <span class="sidebar-icon">🏅</span> Rewards &amp; Points
        </a>
      </nav>
    </aside>

    <!-- MAIN CONTENT -->
    <main class="dashboard-main">

      <!-- HEADER -->
      <header class="dash-header">
        <div>
          <h1 class="dash-title">Admin Dashboard</h1>
          <p class="dash-subtitle">College of Computer Studies — Sit-in Monitoring</p>
        </div>
        <div class="dash-user-badge">
          <div class="dash-avatar admin-av">AD</div>
          <div>
            <div class="dash-user-name">Administrator</div>
            <div class="dash-user-role admin-role">Admin</div>
          </div>
        </div>
      </header>

      <!-- TAB: DASHBOARD -->
      <section id="tab-dashboard" class="dash-tab">
        <!-- STATS -->
        <div class="dash-cards-row" style="display: grid; grid-template-columns: 1fr 1fr; gap: 1rem;">
          <div class="info-card">
            <div class="info-card-label">Total Students</div>
            <div class="info-card-value"><?= $totalStudents ?></div>
          </div>
          <div class="info-card highlight">
            <div class="info-card-label">Currently Sit-in</div>
            <div class="info-card-value"><?= $activeSitins ?></div>
          </div>
          <div class="info-card">
            <div class="info-card-label">Total Sit-in</div>
            <div class="info-card-value"><?= $totalSessions ?></div>
          </div>
        </div>

        <!-- ══ LEADERBOARD & ANALYTICS ═══════════════════════════════════════ -->
        <div style="display:grid; grid-template-columns:1fr 1fr; gap:1.5rem; margin-bottom:1.5rem;">

          <!-- Leaderboard -->
          <div class="info-card" style="background:#fff; border:1.5px solid var(--border); border-radius:14px; padding:1.5rem;">
            <h3 style="margin:0 0 1.1rem; font-size:1rem; color:var(--navy); display:flex; align-items:center; gap:0.5rem;">
              🏆 Top Sit-in Leaderboard
            </h3>
            <?php if (empty($adminLeaderboard)): ?>
              <p style="color:#888; font-size:0.9rem; text-align:center; padding:1rem 0;">No sit-in records yet.</p>
            <?php else: ?>
              <div style="display:flex; flex-direction:column; gap:0.85rem;">
                <?php foreach ($adminLeaderboard as $i => $ldr):
                  $lName   = h($ldr['firstname'].' '.$ldr['lastname']);
                  $lCourse = h($ldr['course'] ?? '');
                  $lCount  = (int)$ldr['sitin_count'];
                  $lMedal  = $adminMedalColors[$i];
                  $lLabel  = $adminMedalLabels[$i];
                  $lInitial = mb_strtoupper(mb_substr($ldr['firstname'],0,1).mb_substr($ldr['lastname'],0,1));
                  $lAvatar  = !empty($ldr['profile_picture'])
                    ? 'uploads/avatars/'.h($ldr['profile_picture'])
                    : '';
                ?>
                <div style="
                  display:flex; align-items:center; gap:0.85rem;
                  background:var(--bg); border-radius:10px; padding:0.7rem 0.9rem;
                  border:1.5px solid transparent;
                ">
                  <div style="
                    width:36px; height:36px; border-radius:50%;
                    background:<?= $lMedal ?>; color:#fff;
                    display:flex; align-items:center; justify-content:center;
                    font-size:1rem; font-weight:700; flex-shrink:0;
                    box-shadow:0 2px 6px rgba(0,0,0,0.15);
                  "><?= $i + 1 ?></div>

                  <div style="
                    width:38px; height:38px; border-radius:50%; overflow:hidden;
                    background:var(--navy); color:#fff;
                    display:flex; align-items:center; justify-content:center;
                    font-size:0.85rem; font-weight:700; flex-shrink:0;
                  ">
                    <?php if ($lAvatar): ?>
                      <img src="<?= $lAvatar ?>" alt="" style="width:100%;height:100%;object-fit:cover;"/>
                    <?php else: ?>
                      <?= h($lInitial) ?>
                    <?php endif; ?>
                  </div>

                  <div style="flex:1; min-width:0;">
                    <div style="font-weight:600; font-size:0.92rem; color:var(--navy); white-space:nowrap; overflow:hidden; text-overflow:ellipsis;"><?= $lName ?></div>
                    <div style="font-size:0.78rem; color:#666; margin-top:0.1rem;"><?= $lCourse ?> &bull; <?= $lLabel ?></div>
                  </div>

                  <div style="
                    background:<?= $lMedal ?>22;
                    color:<?= $i===0 ? '#a07600' : ($i===1 ? '#555' : '#8B4513') ?>;
                    border:1.5px solid <?= $lMedal ?>;
                    border-radius:20px; padding:0.25rem 0.7rem;
                    font-size:0.88rem; font-weight:700; white-space:nowrap; flex-shrink:0;
                  "><?= $lCount ?> sit-in<?= $lCount !== 1 ? 's' : '' ?></div>
                </div>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>
          </div>

          <!-- Analytics -->
          <div style="display:flex; flex-direction:column; gap:1rem;">

            <!-- Purpose -->
            <div class="info-card" style="background:#fff; border:1.5px solid var(--border); border-radius:14px; padding:1.25rem;">
              <h4 style="margin:0 0 0.85rem; font-size:0.93rem; color:var(--navy);">📊 Sit-ins by Purpose</h4>
              <?php if (empty($adminPurposeStats)): ?>
                <p style="color:#888; font-size:0.85rem;">No data yet.</p>
              <?php else: ?>
                <div style="display:flex; flex-direction:column; gap:0.5rem;">
                  <?php foreach ($adminPurposeStats as $ps):
                    $pPct = round($ps['total'] / $adminPurposeMax * 100);
                  ?>
                  <div>
                    <div style="display:flex; justify-content:space-between; font-size:0.82rem; margin-bottom:0.2rem;">
                      <span style="font-weight:600; color:var(--navy);"><?= h($ps['purpose']) ?></span>
                      <span style="color:#666;"><?= (int)$ps['total'] ?></span>
                    </div>
                    <div style="background:#e8ecf5; border-radius:20px; height:8px; overflow:hidden;">
                      <div style="background:var(--navy); width:<?= $pPct ?>%; height:100%; border-radius:20px;"></div>
                    </div>
                  </div>
                  <?php endforeach; ?>
                </div>
              <?php endif; ?>
            </div>

            <!-- Lab -->
            <div class="info-card" style="background:#fff; border:1.5px solid var(--border); border-radius:14px; padding:1.25rem;">
              <h4 style="margin:0 0 0.85rem; font-size:0.93rem; color:var(--navy);">🖥️ Sit-ins by Lab</h4>
              <?php if (empty($adminLabStats)): ?>
                <p style="color:#888; font-size:0.85rem;">No data yet.</p>
              <?php else: ?>
                <div style="display:flex; flex-direction:column; gap:0.5rem;">
                  <?php
                    $labColors = ['#1a2a4a','#2e4080','#4a63b5','#6b87d4','#94a8e0','#bfcbee'];
                  ?>
                  <?php foreach ($adminLabStats as $li => $ls):
                    $lPct = round($ls['total'] / $adminLabMax * 100);
                    $lClr = $labColors[$li % count($labColors)];
                  ?>
                  <div>
                    <div style="display:flex; justify-content:space-between; font-size:0.82rem; margin-bottom:0.2rem;">
                      <span style="font-weight:600; color:var(--navy);"><?= h($ls['lab']) ?></span>
                      <span style="color:#666;"><?= (int)$ls['total'] ?></span>
                    </div>
                    <div style="background:#e8ecf5; border-radius:20px; height:8px; overflow:hidden;">
                      <div style="background:<?= $lClr ?>; width:<?= $lPct ?>%; height:100%; border-radius:20px;"></div>
                    </div>
                  </div>
                  <?php endforeach; ?>
                </div>
              <?php endif; ?>
            </div>

            <!-- Daily activity -->
            <div class="info-card" style="background:#fff; border:1.5px solid var(--border); border-radius:14px; padding:1.25rem;">
              <h4 style="margin:0 0 0.85rem; font-size:0.93rem; color:var(--navy);">📅 Daily Activity (Last 7 Days)</h4>
              <?php if (empty($adminDailyStats)): ?>
                <p style="color:#888; font-size:0.85rem;">No activity this week.</p>
              <?php else: ?>
                <div style="display:flex; align-items:flex-end; gap:0.4rem; height:60px;">
                  <?php foreach ($adminDailyStats as $ds):
                    $dH  = $adminDailyMax > 0 ? max(4, round($ds['total'] / $adminDailyMax * 52)) : 4;
                    $dDay = date('D', strtotime($ds['day']));
                  ?>
                  <div style="flex:1; display:flex; flex-direction:column; align-items:center; gap:0.25rem;">
                    <span style="font-size:0.68rem; color:#666; font-weight:600;"><?= (int)$ds['total'] ?></span>
                    <div style="width:100%; background:var(--navy); border-radius:4px 4px 0 0; height:<?= $dH ?>px; min-height:4px;"></div>
                    <span style="font-size:0.65rem; color:#888;"><?= $dDay ?></span>
                  </div>
                  <?php endforeach; ?>
                </div>
              <?php endif; ?>
            </div>

          </div><!-- /.analytics col -->
        </div><!-- /.leaderboard+analytics grid -->

        <!-- ANNOUNCEMENTS SECTION -->
        <div style="display:grid; grid-template-columns: 1fr 1fr; gap:1.5rem; margin-bottom:2rem;">
          <!-- New Announcement Card -->
          <div class="info-card" style="background:#fff; border:1.5px solid var(--border); border-radius:12px; padding:1.5rem;">
            <h3 class="section-heading" style="margin-top:0;">📢 New Announcement</h3>
            <form method="POST">
              <input type="hidden" name="action" value="add_announcement"/>
              <div class="field-group" style="margin-bottom:1rem;">
                <input type="text" name="announcement_title" placeholder="Announcement Title" maxlength="100" required style="width:100%; padding:0.6rem; border:1.5px solid var(--border); border-radius:6px; font-size:0.9rem;"/>
              </div>
              <div class="field-group" style="margin-bottom:1rem;">
                <textarea name="announcement_content" placeholder="Announcement Content" maxlength="500" required style="width:100%; padding:0.6rem; border:1.5px solid var(--border); border-radius:6px; font-size:0.9rem; min-height:100px; font-family:inherit;"></textarea>
              </div>
              <button type="submit" class="btn-sm btn-green" style="width:100%; padding:0.6rem;">Post Announcement</button>
            </form>
          </div>

          <!-- Posted Announcements Card -->
          <div class="info-card" style="background:#fff; border:1.5px solid var(--border); border-radius:12px; padding:1.5rem;">
            <h3 class="section-heading" style="margin-top:0;">📋 Posted Announcements</h3>
            <div style="max-height:300px; overflow-y:auto;">
              <?php if (empty($announcements)): ?>
                <p class="empty-msg" style="padding:1rem; text-align:center; color:var(--text-muted); font-size:0.9rem;">No announcements yet.</p>
              <?php else: ?>
                <?php foreach ($announcements as $ann): ?>
                  <div style="background:var(--bg); border-left:3px solid var(--navy); padding:0.8rem; margin-bottom:0.8rem; border-radius:4px; position:relative;">
                    <div style="display:flex; justify-content:space-between; align-items:flex-start; gap:1rem;">
                      <div>
                        <div style="font-weight:600; color:var(--navy); font-size:0.9rem;"><?= h($ann['title']) ?></div>
                        <div style="color:var(--text-muted); font-size:0.8rem; margin-top:0.2rem;"><?= date('M j, Y g:i A', strtotime($ann['posted_at'])) ?></div>
                      </div>
                      <form method="POST" onsubmit="return confirm('Delete this announcement?');" style="margin:0;">
                        <input type="hidden" name="action" value="delete_announcement"/>
                        <input type="hidden" name="announcement_id" value="<?= h($ann['id']) ?>"/>
                        <button type="submit" class="btn-sm btn-red" style="padding:0.35rem 0.75rem; font-size:0.8rem;">Delete</button>
                      </form>
                    </div>
                    <div style="color:var(--text-dark); font-size:0.85rem; margin-top:0.8rem; line-height:1.4;"><?= h($ann['content']) ?></div>
                  </div>
                <?php endforeach; ?>
              <?php endif; ?>
            </div>
          </div>
        </div>
      </section>

      <!-- TAB: STUDENTS -->
      <section id="tab-students" class="dash-tab">
        <h3 class="section-heading">Students</h3>
        <div style="display:flex; justify-content:space-between; align-items:flex-start; gap:1rem; margin-bottom:1.5rem; flex-wrap:wrap;">
          <form method="GET" onsubmit="return validateStudentSearch()" style="display:flex; gap:0.75rem; align-items:center; flex:1; min-width:260px;">
            <input type="text" id="student-search-input" name="student_q" placeholder="Search students by name or ID" value="<?= h($studentSearch) ?>" style="flex:1; padding:0.65rem 0.85rem; border:1.5px solid var(--border); border-radius:8px; font-size:0.95rem;"/>
            <button type="submit" class="btn-sm btn-green" style="white-space:nowrap;">Search</button>
          </form>
          <div style="display:flex; gap:0.75rem; flex-wrap:wrap; justify-content:flex-end;">
            <button type="button" class="btn-sm btn-blue" onclick="openStudentModal('add')">Add Student</button>
            <form method="POST" onsubmit="return confirm('Reset remaining sessions for all students to 30?');" style="display:inline;">
              <input type="hidden" name="action" value="reset_sessions"/>
              <input type="hidden" name="tab" value="students"/>
              <button type="submit" class="btn-sm btn-red">Reset All Sessions</button>
            </form>
          </div>
        </div>
        <div class="table-wrap">
          <table class="data-table">
            <thead>
              <tr>
                <th>ID Number</th>
                <th>Name</th>
                <th>Year Level</th>
                <th>Course</th>
                <th>Remaining Session</th>
                <th>Action</th>
              </tr>
            </thead>
            <tbody>
              <?php if (empty($students)): ?>
                <tr><td colspan="6" style="text-align:center; padding:1.2rem; color:var(--text-muted);">No students found.</td></tr>
              <?php else: ?>
                <?php foreach ($students as $s): ?>
                  <tr>
                    <td><?= h($s['id']) ?></td>
                    <td><?= h($s['firstname'].' '.$s['middlename'].' '.$s['lastname']) ?></td>
                    <td><?= h($s['level']) ?></td>
                    <td><?= h($s['course']) ?></td>
                    <td><span class="session-badge <?= $s['remaining_sessions'] < 5 ? 'low' : '' ?>"><?= h($s['remaining_sessions']) ?></span></td>
                    <td>
                      <button type="button" class="btn-sm btn-blue" data-id="<?= h($s['id']) ?>" data-lastname="<?= h($s['lastname']) ?>" data-firstname="<?= h($s['firstname']) ?>" data-middlename="<?= h($s['middlename']) ?>" data-email="<?= h($s['email']) ?>" data-course="<?= h($s['course']) ?>" data-level="<?= h($s['level']) ?>" data-address="<?= h($s['address']) ?>" onclick="openStudentModalFromButton(this)">Edit</button>
                      <form method="POST" style="display:inline;" onsubmit="return confirm('Delete student <?= h($s['id']) ?>? This cannot be undone.')">
                        <input type="hidden" name="action" value="delete_student"/>
                        <input type="hidden" name="tab" value="students"/>
                        <input type="hidden" name="student_id" value="<?= h($s['id']) ?>"/>
                        <button type="submit" class="btn-sm btn-red">Delete</button>
                      </form>
                    </td>
                  </tr>
                <?php endforeach; ?>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
        <!-- Pagination controls -->
        <div id="students-pagination" style="display:flex; align-items:center; justify-content:space-between; margin-top:1rem; flex-wrap:wrap; gap:0.5rem;">
          <span id="students-page-info" style="font-size:0.9rem; color:var(--text-muted);"></span>
          <div style="display:flex; gap:0.4rem; align-items:center;">
            <button id="students-prev" onclick="studentsChangePage(-1)" class="btn-sm btn-blue" style="padding:0.35rem 0.8rem;">&#8592; Prev</button>
            <div id="students-page-numbers" style="display:flex; gap:0.3rem;"></div>
            <button id="students-next" onclick="studentsChangePage(1)" class="btn-sm btn-blue" style="padding:0.35rem 0.8rem;">Next &#8594;</button>
          </div>
        </div>
      </section>

      <!-- TAB: SIT-IN LOG -->
      <section id="tab-sitin-log" class="dash-tab">
        <h3 class="section-heading">Sit-in</h3>

        <!-- ── FILTER REPORT PANEL ─────────────────────────────────── -->
        <div style="background:#f8fafc; border:1.5px solid var(--border); border-radius:12px; padding:1.25rem 1.5rem; margin-bottom:1.5rem;">
          <h4 style="margin:0 0 1rem 0; font-size:0.95rem; color:var(--navy); letter-spacing:0.02em; font-weight:700;">🔍 Filter Report</h4>
          <div style="display:grid; grid-template-columns:repeat(auto-fit,minmax(160px,1fr)); gap:0.75rem; align-items:end;">

            <!-- Date From -->
            <div>
              <label style="font-size:0.8rem; font-weight:600; color:var(--text-muted); display:block; margin-bottom:0.35rem;">Date From</label>
              <input type="date" id="rpt-date-from" style="width:100%; padding:0.55rem 0.75rem; border:1.5px solid var(--border); border-radius:7px; font-size:0.88rem; background:#fff;"/>
            </div>

            <!-- Date To -->
            <div>
              <label style="font-size:0.8rem; font-weight:600; color:var(--text-muted); display:block; margin-bottom:0.35rem;">Date To</label>
              <input type="date" id="rpt-date-to" style="width:100%; padding:0.55rem 0.75rem; border:1.5px solid var(--border); border-radius:7px; font-size:0.88rem; background:#fff;"/>
            </div>

            <!-- Purpose -->
            <div>
              <label style="font-size:0.8rem; font-weight:600; color:var(--text-muted); display:block; margin-bottom:0.35rem;">Purpose</label>
              <select id="rpt-purpose" style="width:100%; padding:0.55rem 0.75rem; border:1.5px solid var(--border); border-radius:7px; font-size:0.88rem; background:#fff;">
                <option value="">All Purposes</option>
                <option value="C#">C#</option>
                <option value="C">C</option>
                <option value="Java">Java</option>
                <option value="ASP.Net">ASP.Net</option>
                <option value="Php">Php</option>
              </select>
            </div>

            <!-- Laboratory -->
            <div>
              <label style="font-size:0.8rem; font-weight:600; color:var(--text-muted); display:block; margin-bottom:0.35rem;">Laboratory</label>
              <select id="rpt-lab" style="width:100%; padding:0.55rem 0.75rem; border:1.5px solid var(--border); border-radius:7px; font-size:0.88rem; background:#fff;">
                <option value="">All Labs</option>
                <option value="524">524</option>
                <option value="526">526</option>
                <option value="528">528</option>
                <option value="530">530</option>
                <option value="542">542</option>
                <option value="544">544</option>
              </select>
            </div>

            <!-- Status -->
            <div>
              <label style="font-size:0.8rem; font-weight:600; color:var(--text-muted); display:block; margin-bottom:0.35rem;">Status</label>
              <select id="rpt-status" style="width:100%; padding:0.55rem 0.75rem; border:1.5px solid var(--border); border-radius:7px; font-size:0.88rem; background:#fff;">
                <option value="">All Status</option>
                <option value="active">Active</option>
                <option value="completed">Completed</option>
              </select>
            </div>

            <!-- Generate Button -->
            <div style="display:flex; align-items:flex-end;">
              <button type="button" onclick="generateReport()" class="btn-sm btn-navy" style="width:100%; padding:0.58rem 1rem; font-size:0.88rem; white-space:nowrap;">⚡ Generate</button>
            </div>
          </div>

          <!-- Export Buttons -->
          <div id="rpt-export-row" style="display:none; margin-top:1rem; padding-top:1rem; border-top:1px solid var(--border); gap:0.6rem; flex-wrap:wrap; align-items:center;">
            <span style="font-size:0.82rem; color:var(--text-muted); font-weight:600; margin-right:0.25rem;">Export:</span>
            <button type="button" onclick="exportReport('csv')"  style="background:#16a34a; color:#fff; border:none; border-radius:6px; padding:0.4rem 0.9rem; font-size:0.82rem; cursor:pointer; font-weight:600;">⬇ CSV</button>
            <button type="button" onclick="exportReport('excel')" style="background:#1d6f42; color:#fff; border:none; border-radius:6px; padding:0.4rem 0.9rem; font-size:0.82rem; cursor:pointer; font-weight:600;">⬇ Excel</button>
            <button type="button" onclick="exportReport('pdf')"  style="background:#dc2626; color:#fff; border:none; border-radius:6px; padding:0.4rem 0.9rem; font-size:0.82rem; cursor:pointer; font-weight:600;">⬇ PDF</button>
          </div>
        </div>
        <!-- ── END FILTER REPORT PANEL ─────────────────────────────── -->

        <!-- Report Results Table (hidden until Generate is clicked) -->
        <div id="rpt-results" style="display:none; margin-bottom:1.5rem;">
          <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:0.6rem; flex-wrap:wrap; gap:0.5rem;">
            <h4 style="margin:0; font-size:0.92rem; color:var(--navy);">Report Results</h4>
            <span id="rpt-count" style="font-size:0.85rem; color:var(--text-muted);"></span>
          </div>
          <div class="table-wrap">
            <table class="data-table" id="rpt-table">
              <thead>
                <tr>
                  <th>Student ID</th>
                  <th>Name</th>
                  <th>Purpose</th>
                  <th>Lab</th>
                  <th>Computer</th>
                  <th>Date</th>
                  <th>Time In</th>
                  <th>Time Out</th>
                  <th>Status</th>
                </tr>
              </thead>
              <tbody id="rpt-tbody"></tbody>
            </table>
          </div>
        </div>

        <!-- Active Sit-in Live Table -->
        <h4 style="font-size:0.92rem; color:var(--navy); margin-bottom:0.6rem;">🟢 Currently Active Sit-ins</h4>
        <div class="table-wrap">
          <?php if (empty($logs)): ?>
            <p class="empty-msg">No sit-in records yet.</p>
          <?php else: ?>
            <table class="data-table">
              <thead>
                <tr>
                  <th>Student ID</th>
                  <th>Name</th>
                  <th>Purpose</th>
                  <th>Lab</th>
                  <th>Computer</th>
                  <th>Date</th>
                  <th>Time In</th>
                  <th>Action</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($logs as $log):
                  $tz    = new DateTimeZone('Asia/Manila');
                  $dtIn  = new DateTime($log['time_in'], $tz);
                  $dtIn->setTimezone($tz);
                ?>
                  <tr>
                    <td><?= h($log['student_id']) ?></td>
                    <td><?= h($log['student_name']) ?></td>
                    <td><?= h($log['purpose'] ?? '—') ?></td>
                    <td><?= h($log['lab'] ?? '—') ?></td>
                    <td><?= $log['computer'] ? (int)$log['computer'] : '—' ?></td>
                    <td><?= $dtIn->format('M j, Y') ?></td>
                    <td><?= $dtIn->format('g:i A') ?></td>
                    <td>
                      <form method="POST" style="display:inline;">
                        <input type="hidden" name="action" value="time_out"/>
                        <input type="hidden" name="tab" value="sitin-log"/>
                        <input type="hidden" name="log_id" value="<?= h($log['id']) ?>"/>
                        <button type="submit" class="btn-sm btn-navy">Time Out</button>
                      </form>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          <?php endif; ?>
        </div>
      </section>

      <!-- TAB: SIT-IN RECORDS -->
      <section id="tab-sitin-records" class="dash-tab">
        <h3 class="section-heading">Sit-in Records</h3>
        <div class="table-wrap">
          <?php
            $records = $db->query('SELECT * FROM sitin_logs WHERE time_out IS NOT NULL ORDER BY time_out DESC')->fetchAll();
          ?>
          <?php if (empty($records)): ?>
            <p class="empty-msg">No completed sit-in records yet.</p>
          <?php else: ?>
            <table class="data-table">
              <thead>
                <tr>
                  <th>Student ID</th>
                  <th>Name</th>
                  <th>Purpose</th>
                  <th>Lab</th>
                  <th>Computer</th>
                  <th>Date</th>
                  <th>Time In</th>
                  <th>Time Out</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($records as $rec):
                  $tz    = new DateTimeZone('Asia/Manila');
                  $dtIn  = new DateTime($rec['time_in'],  $tz); $dtIn->setTimezone($tz);
                  $dtOut = new DateTime($rec['time_out'], $tz); $dtOut->setTimezone($tz);
                ?>
                  <tr>
                    <td><?= h($rec['student_id']) ?></td>
                    <td><?= h($rec['student_name']) ?></td>
                    <td><?= h($rec['purpose'] ?? '—') ?></td>
                    <td><?= h($rec['lab'] ?? '—') ?></td>
                    <td><?= $rec['computer'] ? (int)$rec['computer'] : '—' ?></td>
                    <td><?= $dtIn->format('M j, Y') ?></td>
                    <td><?= $dtIn->format('g:i A') ?></td>
                    <td><?= $dtOut->format('g:i A') ?></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          <?php endif; ?>
        </div>
      </section>

      <!-- TAB: RESERVATIONS -->
      <section id="tab-reservations" class="dash-tab">
        <h3 class="section-heading">Reservations &amp; Lab Software</h3>

        <div style="display:grid; grid-template-columns:1fr 1fr; gap:1.5rem; align-items:start;">

          <!-- LEFT COLUMN: Pending Reservations -->
          <div>
            <h4 style="font-size:0.95rem; font-weight:700; color:var(--navy); margin:0 0 0.85rem 0; display:flex; align-items:center; gap:0.4rem;">
              📅 Pending Reservations
            </h4>
            <div class="table-wrap" style="max-height:420px; overflow-y:auto;">
              <?php if (empty($reservations)): ?>
                <p class="empty-msg" style="padding:1.5rem; text-align:center;">No pending reservations.</p>
              <?php else: ?>
                <table class="data-table">
                  <thead>
                    <tr>
                      <th>ID</th>
                      <th>Name</th>
                      <th>Purpose</th>
                      <th>Lab</th>
                      <th>PC</th>
                      <th>Time Slot</th>
                      <th>Action</th>
                    </tr>
                  </thead>
                  <tbody>
                    <?php foreach ($reservations as $res):
                      // Format time slot in 12-hour AM/PM
                      $slotDisplay = '—';
                      if (!empty($res['time_slot_start']) && !empty($res['time_slot_end'])) {
                          $fmt = fn($t) => date('g:i A', strtotime('1970-01-01 '.$t));
                          $slotDisplay = $fmt($res['time_slot_start']).' – '.$fmt($res['time_slot_end']);
                      }
                      // Format submitted timestamp cleanly
                      $submittedDisplay = date('M j, Y g:i A', strtotime($res['requested_at']));
                    ?>
                      <tr>
                        <td><?= h($res['student_id']) ?></td>
                        <td><?= h($res['firstname'].' '.$res['lastname']) ?></td>
                        <td><?= h($res['purpose']) ?></td>
                        <td><?= h($res['lab']) ?></td>
                        <td><?= (int)$res['computer'] ?></td>
                        <td style="font-weight:600; color:var(--navy); white-space:nowrap;"><?= h($slotDisplay) ?></td>
                        <td>
                          <form method="POST" style="display:inline;">
                            <input type="hidden" name="action" value="accept_reservation"/>
                            <input type="hidden" name="reservation_id" value="<?= h($res['id']) ?>"/>
                            <button type="submit" class="btn-sm btn-green">Accept</button>
                          </form>
                        </td>
                      </tr>
                    <?php endforeach; ?>
                  </tbody>
                </table>
              <?php endif; ?>
            </div>
          </div>

          <!-- RIGHT COLUMN: Add Software Form -->
          <div>
            <h4 style="font-size:0.95rem; font-weight:700; color:var(--navy); margin:0 0 0.85rem 0; display:flex; align-items:center; gap:0.4rem;">
              📥 Import / Upload Software per Lab
            </h4>
            <div style="background:#f8fafc; border:1.5px solid var(--border); border-radius:12px; padding:1.25rem;">
              <form method="POST">
                <input type="hidden" name="action" value="add_lab_software"/>
                <div style="display:grid; gap:0.7rem;">

                  <div>
                    <label style="font-size:0.8rem; font-weight:600; color:var(--text-muted); display:block; margin-bottom:0.3rem;">Laboratory <span style="color:var(--red)">*</span></label>
                    <select name="sw_lab" required style="width:100%; padding:0.55rem 0.75rem; border:1.5px solid var(--border); border-radius:7px; font-size:0.88rem; background:#fff;">
                      <option value="">Select Laboratory</option>
                      <?php foreach ($definedLabs as $lb): ?>
                        <option value="<?= h($lb) ?>">Lab <?= h($lb) ?></option>
                      <?php endforeach; ?>
                    </select>
                  </div>

                  <div>
                    <label style="font-size:0.8rem; font-weight:600; color:var(--text-muted); display:block; margin-bottom:0.3rem;">Software Name <span style="color:var(--red)">*</span></label>
                    <input type="text" name="sw_name" placeholder="e.g. Visual Studio Code" required style="width:100%; padding:0.55rem 0.75rem; border:1.5px solid var(--border); border-radius:7px; font-size:0.88rem; background:#fff;"/>
                  </div>

                  <div style="display:grid; grid-template-columns:1fr 1fr; gap:0.6rem;">
                    <div>
                      <label style="font-size:0.8rem; font-weight:600; color:var(--text-muted); display:block; margin-bottom:0.3rem;">Version</label>
                      <input type="text" name="sw_version" placeholder="e.g. 1.85.0" style="width:100%; padding:0.55rem 0.75rem; border:1.5px solid var(--border); border-radius:7px; font-size:0.88rem; background:#fff;"/>
                    </div>
                    <div>
                      <label style="font-size:0.8rem; font-weight:600; color:var(--text-muted); display:block; margin-bottom:0.3rem;">Category</label>
                      <select name="sw_category" style="width:100%; padding:0.55rem 0.75rem; border:1.5px solid var(--border); border-radius:7px; font-size:0.88rem; background:#fff;">
                        <option value="">— Select —</option>
                        <option value="IDE / Editor">IDE / Editor</option>
                        <option value="Programming Language">Programming Language</option>
                        <option value="Database">Database</option>
                        <option value="Web Server">Web Server</option>
                        <option value="Design Tool">Design Tool</option>
                        <option value="Office Suite">Office Suite</option>
                        <option value="Utility">Utility</option>
                        <option value="Other">Other</option>
                      </select>
                    </div>
                  </div>

                  <div>
                    <label style="font-size:0.8rem; font-weight:600; color:var(--text-muted); display:block; margin-bottom:0.3rem;">Description <span style="color:var(--text-muted); font-weight:400;">(optional)</span></label>
                    <input type="text" name="sw_desc" placeholder="Brief description of this software" style="width:100%; padding:0.55rem 0.75rem; border:1.5px solid var(--border); border-radius:7px; font-size:0.88rem; background:#fff;"/>
                  </div>

                  <button type="submit" class="btn-sm btn-navy" style="width:100%; padding:0.6rem; margin-top:0.2rem; font-size:0.88rem;">
                    ➕ Add Software to Lab
                  </button>
                </div>
              </form>
            </div>
          </div>
        </div>

        <!-- ── SOFTWARE INVENTORY BY LAB ──────────────────────────────────────── -->
        <div style="margin-top:2rem;">
          <h4 style="font-size:0.95rem; font-weight:700; color:var(--navy); margin:0 0 1rem 0; display:flex; align-items:center; gap:0.4rem;">
            🖥️ Available Software per Laboratory
          </h4>

          <!-- Lab tabs switcher -->
          <div style="display:flex; gap:0.4rem; flex-wrap:wrap; margin-bottom:1rem;" id="sw-lab-tabs">
            <?php foreach ($definedLabs as $idx => $lb): ?>
              <button type="button"
                      onclick="switchSwLab('<?= h($lb) ?>')"
                      id="sw-tab-btn-<?= h($lb) ?>"
                      style="padding:0.4rem 1rem; border-radius:6px; border:1.5px solid var(--border); font-size:0.85rem; font-weight:600; cursor:pointer; transition:all 0.15s;
                             <?= $idx === 0 ? 'background:var(--navy); color:#fff; border-color:var(--navy);' : 'background:#fff; color:var(--text-muted);' ?>">
                Lab <?= h($lb) ?>
                <span style="background:<?= $idx===0?'rgba(255,255,255,0.25)':'var(--border)' ?>; border-radius:99px; padding:0.1rem 0.45rem; font-size:0.75rem; margin-left:0.3rem;">
                  <?= count($labSoftwareByLab[$lb] ?? []) ?>
                </span>
              </button>
            <?php endforeach; ?>
          </div>

          <!-- Per-lab panels -->
          <?php foreach ($definedLabs as $idx => $lb): ?>
            <div id="sw-panel-<?= h($lb) ?>" style="display:<?= $idx === 0 ? 'block' : 'none' ?>;">
              <?php $swList = $labSoftwareByLab[$lb] ?? []; ?>
              <?php if (empty($swList)): ?>
                <div style="background:#f8fafc; border:1.5px dashed var(--border); border-radius:10px; padding:2rem; text-align:center; color:var(--text-muted);">
                  <div style="font-size:2rem; margin-bottom:0.5rem;">📭</div>
                  <p style="margin:0; font-size:0.9rem;">No software added for Lab <?= h($lb) ?> yet.<br>Use the form above to add software.</p>
                </div>
              <?php else: ?>
                <!-- Group by category -->
                <?php
                  $byCategory = [];
                  foreach ($swList as $sw) {
                      $cat = $sw['category'] ?: 'Uncategorized';
                      $byCategory[$cat][] = $sw;
                  }
                  ksort($byCategory);
                ?>
                <?php foreach ($byCategory as $cat => $items): ?>
                  <div style="margin-bottom:1.2rem;">
                    <div style="font-size:0.78rem; font-weight:700; color:var(--text-muted); letter-spacing:0.08em; text-transform:uppercase; margin-bottom:0.5rem; padding-left:0.2rem;">
                      <?= h($cat) ?>
                    </div>
                    <div style="display:grid; grid-template-columns:repeat(auto-fill,minmax(260px,1fr)); gap:0.6rem;">
                      <?php foreach ($items as $sw): ?>
                        <div style="background:#fff; border:1.5px solid var(--border); border-radius:10px; padding:0.85rem 1rem; display:flex; align-items:flex-start; gap:0.75rem; position:relative;">
                          <div style="font-size:1.6rem; flex-shrink:0; line-height:1;">💾</div>
                          <div style="flex:1; min-width:0;">
                            <div style="font-weight:700; font-size:0.9rem; color:var(--navy); white-space:nowrap; overflow:hidden; text-overflow:ellipsis;" title="<?= h($sw['name']) ?>">
                              <?= h($sw['name']) ?>
                            </div>
                            <?php if ($sw['version']): ?>
                              <div style="font-size:0.75rem; color:var(--text-muted); margin-top:0.1rem;">v<?= h($sw['version']) ?></div>
                            <?php endif; ?>
                            <?php if ($sw['description']): ?>
                              <div style="font-size:0.8rem; color:var(--text-dark); margin-top:0.3rem; line-height:1.4;"><?= h($sw['description']) ?></div>
                            <?php endif; ?>
                            <div style="font-size:0.72rem; color:var(--text-muted); margin-top:0.35rem;">
                              Added <?= date('M j, Y', strtotime($sw['added_at'])) ?>
                            </div>
                          </div>
                          <form method="POST" style="position:absolute; top:0.6rem; right:0.6rem;" onsubmit="return confirm('Remove <?= h(addslashes($sw['name'])) ?> from Lab <?= h($lb) ?>?');">
                            <input type="hidden" name="action" value="delete_lab_software"/>
                            <input type="hidden" name="sw_id" value="<?= (int)$sw['id'] ?>"/>
                            <button type="submit" title="Remove" style="background:none; border:none; cursor:pointer; color:#ccc; font-size:1rem; line-height:1; padding:0.1rem 0.2rem; border-radius:4px; transition:color 0.15s;" onmouseover="this.style.color='#dc2626'" onmouseout="this.style.color='#ccc'">✕</button>
                          </form>
                        </div>
                      <?php endforeach; ?>
                    </div>
                  </div>
                <?php endforeach; ?>
              <?php endif; ?>
            </div>
          <?php endforeach; ?>
        </div>

      </section>

      <!-- TAB: COMPUTERS -->
      <section id="tab-computers" class="dash-tab">
        <h3 class="section-heading">🖥️ Computer Management</h3>
        <p style="color:var(--text-muted); font-size:0.88rem; margin:-0.5rem 0 1.5rem;">
          Set individual computers to <strong>Available</strong>, <strong>Maintenance</strong>, or <strong>Disabled</strong>.
          Students cannot reserve computers marked as Maintenance or Disabled.
        </p>

        <!-- Status legend -->
        <div style="display:flex; gap:1rem; flex-wrap:wrap; margin-bottom:1.5rem; font-size:0.82rem; font-weight:600;">
          <span style="display:flex;align-items:center;gap:0.4rem;"><span style="width:14px;height:14px;border-radius:3px;background:#4CAF50;display:inline-block;"></span> Available</span>
          <span style="display:flex;align-items:center;gap:0.4rem;"><span style="width:14px;height:14px;border-radius:3px;background:#f59e0b;display:inline-block;"></span> Maintenance</span>
          <span style="display:flex;align-items:center;gap:0.4rem;"><span style="width:14px;height:14px;border-radius:3px;background:#6b7280;display:inline-block;"></span> Disabled</span>
          <span style="display:flex;align-items:center;gap:0.4rem;"><span style="width:14px;height:14px;border-radius:3px;background:#f44336;display:inline-block;"></span> Occupied (active sit-in)</span>
        </div>

        <!-- Lab tabs -->
        <div style="display:flex; gap:0.4rem; flex-wrap:wrap; margin-bottom:1.2rem;" id="comp-lab-tabs">
          <?php foreach ($definedLabs as $idx => $lb): ?>
            <button type="button"
                    onclick="switchCompLab('<?= h($lb) ?>')"
                    id="comp-tab-btn-<?= h($lb) ?>"
                    style="padding:0.4rem 1.1rem; border-radius:6px; border:1.5px solid var(--border); font-size:0.85rem; font-weight:600; cursor:pointer; transition:all 0.15s;
                           <?= $idx===0 ? 'background:var(--navy);color:#fff;border-color:var(--navy);' : 'background:#fff;color:var(--text-muted);' ?>">
              Lab <?= h($lb) ?>
            </button>
          <?php endforeach; ?>
        </div>

        <!-- Per-lab computer grids -->
        <?php
          // Build occupied map: lab -> [computer, ...]
          $occupiedMap = [];
          $allActive = $db->query('SELECT lab, computer FROM sitin_logs WHERE time_out IS NULL AND computer IS NOT NULL')->fetchAll();
          foreach ($allActive as $a) { $occupiedMap[$a['lab']][] = (int)$a['computer']; }
        ?>
        <?php foreach ($definedLabs as $idx => $lb):
          $labKey = 'LAB'.$lb;
        ?>
        <div id="comp-panel-<?= h($lb) ?>" style="display:<?= $idx===0?'block':'none' ?>;">
          <div style="display:grid; grid-template-columns:repeat(10,1fr); gap:0.5rem; margin-bottom:1rem;">
            <?php for ($pc = 1; $pc <= 50; $pc++):
              $csEntry  = $computerStatusMap[$labKey][$pc] ?? null;
              $csStatus = $csEntry['status'] ?? 'available';
              $csNote   = $csEntry['note']   ?? '';
              $isOccupied = in_array($pc, $occupiedMap[$labKey] ?? []);
              if ($isOccupied) {
                  $bgColor = '#f44336'; $textColor = '#fff'; $label = 'Occupied';
              } elseif ($csStatus === 'maintenance') {
                  $bgColor = '#f59e0b'; $textColor = '#fff'; $label = 'Maint.';
              } elseif ($csStatus === 'disabled') {
                  $bgColor = '#6b7280'; $textColor = '#fff'; $label = 'Off';
              } else {
                  $bgColor = '#4CAF50'; $textColor = '#fff'; $label = 'OK';
              }
            ?>
            <button type="button"
                    title="<?= $isOccupied ? 'Occupied — cannot change status while in use' : 'PC '.$pc.' — '.$csStatus.($csNote?' ('.$csNote.')':'') ?>"
                    onclick="<?= $isOccupied ? '' : "openCompModal('".h($labKey)."',".$pc.",'".h($csStatus)."','".h(addslashes($csNote))."')" ?>"
                    style="aspect-ratio:1; display:flex; flex-direction:column; align-items:center; justify-content:center; gap:0.15rem;
                           border:none; border-radius:8px; font-weight:600; cursor:<?= $isOccupied?'not-allowed':'pointer' ?>;
                           background:<?= $bgColor ?>; color:<?= $textColor ?>; position:relative;
                           box-shadow:0 1px 3px rgba(0,0,0,0.15); transition:opacity 0.15s;"
                    onmouseover="if(!<?= $isOccupied?'true':'false' ?>)this.style.opacity='0.8'"
                    onmouseout="this.style.opacity='1'">
              <span style="font-size:1.1rem;">💻</span>
              <span style="font-size:0.62rem;">PC <?= $pc ?></span>
              <span style="font-size:0.55rem; opacity:0.9;"><?= $label ?></span>
              <?php if ($csStatus !== 'available' && !$isOccupied): ?>
                <span style="position:absolute; top:2px; right:3px; font-size:0.6rem;">🔧</span>
              <?php endif; ?>
            </button>
            <?php endfor; ?>
          </div>

          <!-- Summary badges -->
          <?php
            $countAvail = 0; $countMaint = 0; $countDisabled = 0; $countOcc = count($occupiedMap[$labKey] ?? []);
            for ($pc = 1; $pc <= 50; $pc++) {
                if (in_array($pc, $occupiedMap[$labKey] ?? [])) continue;
                $st = $computerStatusMap[$labKey][$pc]['status'] ?? 'available';
                if ($st === 'maintenance') $countMaint++;
                elseif ($st === 'disabled') $countDisabled++;
                else $countAvail++;
            }
          ?>
          <div style="display:flex; gap:0.6rem; flex-wrap:wrap; font-size:0.8rem; font-weight:600; margin-top:0.5rem;">
            <span style="background:#dcfce7; color:#166534; border-radius:99px; padding:0.2rem 0.75rem;">✅ <?= $countAvail ?> Available</span>
            <span style="background:#fef3c7; color:#92400e; border-radius:99px; padding:0.2rem 0.75rem;">🔧 <?= $countMaint ?> Maintenance</span>
            <span style="background:#f3f4f6; color:#374151; border-radius:99px; padding:0.2rem 0.75rem;">⛔ <?= $countDisabled ?> Disabled</span>
            <span style="background:#fee2e2; color:#991b1b; border-radius:99px; padding:0.2rem 0.75rem;">🔴 <?= $countOcc ?> Occupied</span>
          </div>
        </div>
        <?php endforeach; ?>
      </section>

      <!-- TAB: FEEDBACK REPORTS -->
      <section id="tab-feedback-reports" class="dash-tab">
        <h3 class="section-heading">Student Feedback Reports</h3>
        <div class="table-wrap">
          <?php if (empty($feedbacks)): ?>
            <p class="empty-msg">No feedback received yet.</p>
          <?php else: ?>
            <table class="data-table">
              <thead>
                <tr>
                  <th>Student ID</th>
                  <th>Name</th>
                  <th>Rating</th>
                  <th>Comment</th>
                  <th>Submitted At</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($feedbacks as $fb): ?>
                  <tr>
                    <td><?= h($fb['student_id']) ?></td>
                    <td><?= h($fb['firstname'].' '.$fb['lastname']) ?></td>
                    <td>
                      <div style="font-size:1.2rem; color:#FFD700;">
                        <?= str_repeat('★', $fb['rating']).str_repeat('☆', 5 - $fb['rating']) ?>
                      </div>
                    </td>
                    <td style="max-width:400px; word-wrap:break-word;"><?= h($fb['comment']) ?></td>
                    <td><?= date('M j, Y g:i A', strtotime($fb['submitted_at'])) ?></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          <?php endif; ?>
        </div>
      </section>

      <!-- TAB: REWARDS & POINTS -->
      <section id="tab-rewards" class="dash-tab">
        <h3 class="section-heading">🏅 Rewards &amp; Points</h3>
        <p style="color:var(--text-muted); font-size:0.88rem; margin:-0.5rem 0 1.5rem;">
          Award or deduct points for students. Points are visible on the leaderboard.
        </p>

        <div style="display:grid; grid-template-columns:1fr 1fr; gap:1.5rem; align-items:start;">

          <!-- LEFT: Add Points Form -->
          <div>
            <div style="background:#fff; border:1.5px solid var(--border); border-radius:14px; padding:1.4rem 1.5rem; box-shadow:0 2px 12px rgba(0,0,0,0.07);">
              <h4 style="font-size:0.95rem; font-weight:700; color:var(--navy); margin:0 0 1.2rem; display:flex; align-items:center; gap:0.5rem;">
                ➕ Award / Deduct Points
              </h4>
              <form method="POST">
                <input type="hidden" name="action" value="add_reward"/>

                <!-- Student search -->
                <div style="margin-bottom:1rem;">
                  <label style="font-size:0.78rem; font-weight:600; color:var(--text-muted); display:block; margin-bottom:0.35rem;">Student</label>
                  <select name="rw_student_id" required
                          style="width:100%; padding:0.6rem 0.75rem; border:1.5px solid var(--border); border-radius:8px; font-size:0.88rem; background:#fff; box-sizing:border-box;">
                    <option value="">— Select a student —</option>
                    <?php foreach ($rewardsStudents as $rs): ?>
                      <option value="<?= h($rs['id']) ?>">
                        <?= h($rs['firstname'].' '.$rs['lastname']) ?> (<?= h($rs['id']) ?>) — <?= (int)$rs['points'] ?> pts
                      </option>
                    <?php endforeach; ?>
                  </select>
                </div>

                <!-- Points -->
                <div style="margin-bottom:1rem;">
                  <label style="font-size:0.78rem; font-weight:600; color:var(--text-muted); display:block; margin-bottom:0.35rem;">
                    Points <span style="font-weight:400; color:#9ca3af;">(use negative to deduct, e.g. -10)</span>
                  </label>
                  <input type="number" name="rw_points" required placeholder="e.g. 10 or -5"
                         style="width:100%; padding:0.6rem 0.75rem; border:1.5px solid var(--border); border-radius:8px; font-size:0.88rem; box-sizing:border-box;"/>
                </div>

                <!-- Reason -->
                <div style="margin-bottom:1.2rem;">
                  <label style="font-size:0.78rem; font-weight:600; color:var(--text-muted); display:block; margin-bottom:0.35rem;">Reason</label>
                  <input type="text" name="rw_reason" required placeholder="e.g. Perfect attendance, Lab competition winner…"
                         style="width:100%; padding:0.6rem 0.75rem; border:1.5px solid var(--border); border-radius:8px; font-size:0.88rem; box-sizing:border-box;"/>
                </div>

                <!-- Quick reason presets -->
                <div style="margin-bottom:1.2rem;">
                  <label style="font-size:0.72rem; font-weight:600; color:var(--text-muted); display:block; margin-bottom:0.45rem;">Quick Presets</label>
                  <div style="display:flex; flex-wrap:wrap; gap:0.4rem;">
                    <?php
                      $presets = [
                        ['+5',  'Perfect Attendance'],
                        ['+10', 'Lab Competition Winner'],
                        ['+3',  'Helpful to peers'],
                        ['+15', 'Outstanding Project'],
                        ['+2',  'Early submission'],
                        ['-5',  'Lab rule violation'],
                      ];
                    ?>
                    <?php foreach ($presets as [$pts, $label]): ?>
                      <button type="button"
                              onclick="document.querySelector('[name=rw_points]').value='<?= $pts ?>'; document.querySelector('[name=rw_reason]').value='<?= $label ?>';"
                              style="padding:0.3rem 0.7rem; border-radius:99px; border:1.5px solid var(--border);
                                     font-size:0.75rem; font-weight:600; cursor:pointer; transition:all 0.15s;
                                     background:<?= str_starts_with($pts,'-')?'#fee2e2':'#f0fdf4' ?>;
                                     color:<?= str_starts_with($pts,'-')?'#991b1b':'#166534' ?>;">
                        <?= $pts ?> — <?= $label ?>
                      </button>
                    <?php endforeach; ?>
                  </div>
                </div>

                <button type="submit" class="btn-navy" style="width:100%; padding:0.7rem; border-radius:8px; font-size:0.92rem; font-weight:700; border:none; cursor:pointer; color:#fff; background:var(--navy);">
                  🏅 Award Points
                </button>
              </form>
            </div>

            <!-- Points Leaderboard -->
            <div style="background:#fff; border:1.5px solid var(--border); border-radius:14px; padding:1.4rem 1.5rem; box-shadow:0 2px 12px rgba(0,0,0,0.07); margin-top:1.2rem;">
              <h4 style="font-size:0.95rem; font-weight:700; color:var(--navy); margin:0 0 1rem; display:flex; align-items:center; gap:0.5rem;">
                🏆 Points Leaderboard
              </h4>
              <?php if (empty($rewardsStudents)): ?>
                <p class="empty-msg">No students yet.</p>
              <?php else: ?>
                <?php
                  $medalColors = ['#FFD700','#C0C0C0','#CD7F32'];
                  $medalEmoji  = ['🥇','🥈','🥉'];
                  $top = array_slice($rewardsStudents, 0, 10);
                ?>
                <div style="display:flex; flex-direction:column; gap:0.55rem;">
                  <?php foreach ($top as $ri => $rs): ?>
                    <div style="display:flex; align-items:center; gap:0.75rem; background:var(--bg); border-radius:9px; padding:0.6rem 0.9rem;
                                border:1.5px solid <?= $ri<3 ? $medalColors[$ri] : 'transparent' ?>;">
                      <div style="width:28px; font-size:1.1rem; text-align:center; flex-shrink:0;">
                        <?= $ri < 3 ? $medalEmoji[$ri] : '<span style="font-size:0.8rem;color:#9ca3af;font-weight:700;">'.($ri+1).'</span>' ?>
                      </div>
                      <div style="flex:1; min-width:0;">
                        <div style="font-weight:700; font-size:0.88rem; color:var(--navy); white-space:nowrap; overflow:hidden; text-overflow:ellipsis;">
                          <?= h($rs['firstname'].' '.$rs['lastname']) ?>
                        </div>
                        <div style="font-size:0.74rem; color:var(--text-muted);"><?= h($rs['id']) ?> &bull; <?= h($rs['course']) ?></div>
                      </div>
                      <div style="font-size:1rem; font-weight:800; color:<?= (int)$rs['points']>0?'#d97706':'#9ca3af' ?>; flex-shrink:0;">
                        <?= (int)$rs['points'] ?> <span style="font-size:0.7rem; font-weight:600;">pts</span>
                      </div>
                    </div>
                  <?php endforeach; ?>
                </div>
              <?php endif; ?>
            </div>
          </div>

          <!-- RIGHT: Rewards Log -->
          <div>
            <div style="background:#fff; border:1.5px solid var(--border); border-radius:14px; padding:1.4rem 1.5rem; box-shadow:0 2px 12px rgba(0,0,0,0.07);">
              <h4 style="font-size:0.95rem; font-weight:700; color:var(--navy); margin:0 0 1rem; display:flex; align-items:center; gap:0.5rem;">
                📜 Rewards History
              </h4>
              <?php if (empty($rewardsLog)): ?>
                <p class="empty-msg">No rewards awarded yet.</p>
              <?php else: ?>
                <div style="display:flex; flex-direction:column; gap:0.6rem; max-height:620px; overflow-y:auto; padding-right:0.25rem;">
                  <?php foreach ($rewardsLog as $rl):
                    $isPos = (int)$rl['points'] > 0;
                    $tz    = new DateTimeZone('Asia/Manila');
                    $dt    = new DateTime($rl['awarded_at'], $tz); $dt->setTimezone($tz);
                  ?>
                    <div style="display:flex; align-items:flex-start; gap:0.75rem; background:var(--bg); border-radius:9px; padding:0.7rem 0.9rem;
                                border-left:3.5px solid <?= $isPos ? '#4CAF50' : '#f44336' ?>;">
                      <div style="font-size:1.3rem; flex-shrink:0; margin-top:0.1rem;"><?= $isPos ? '⭐' : '🔻' ?></div>
                      <div style="flex:1; min-width:0;">
                        <div style="font-weight:700; font-size:0.88rem; color:var(--navy);">
                          <?= h($rl['firstname'].' '.$rl['lastname']) ?>
                          <span style="font-size:0.8rem; font-weight:400; color:var(--text-muted);">(<?= h($rl['student_id']) ?>)</span>
                        </div>
                        <div style="font-size:0.8rem; color:var(--text-muted); margin-top:0.15rem;">
                          <?= h($rl['reason']) ?>
                        </div>
                        <div style="font-size:0.72rem; color:#9ca3af; margin-top:0.2rem;">
                          <?= $dt->format('M j, Y g:i A') ?>
                        </div>
                      </div>
                      <div style="font-size:0.95rem; font-weight:800; flex-shrink:0; color:<?= $isPos?'#16a34a':'#dc2626' ?>;">
                        <?= $isPos ? '+' : '' ?><?= (int)$rl['points'] ?>
                      </div>
                    </div>
                  <?php endforeach; ?>
                </div>
              <?php endif; ?>
            </div>
          </div>

        </div>
      </section>

    </main>
  </div>
</div>

<script>
function dashTab(name, el) {
  document.querySelectorAll('.dash-tab').forEach(t => t.classList.remove('active'));
  document.querySelectorAll('.sidebar-link').forEach(l => l.classList.remove('active'));
  const tab = document.getElementById('tab-' + name);
  if (tab) tab.classList.add('active');
  if (el) el.classList.add('active');
}

const initialTab = <?= json_encode($_GET['tab'] ?? $_POST['tab'] ?? ($studentSearch ? 'students' : 'dashboard')) ?>;

document.addEventListener('DOMContentLoaded', () => {
  const button = document.getElementById('tab-btn-' + initialTab);
  dashTab(initialTab, button);

  // Tag student rows for pagination
  const tbody = document.querySelector('#tab-students .data-table tbody');
  if (tbody) {
    tbody.querySelectorAll('tr').forEach(function(r) {
      if (r.querySelectorAll('td').length > 1) r.setAttribute('data-student-row', '1');
    });
  }
  studentsRenderPage();
});

function openSitinModal(id, name, q, remaining) {
  document.getElementById('modal-student-id').value = id;
  document.getElementById('modal-title').textContent = 'Start Sit-in for ' + name;
  document.getElementById('modal-q-carry').value = q;
  document.getElementById('modal-student-id-display').value = id;
  document.getElementById('modal-student-name').value = name;
  document.getElementById('modal-remaining').value = remaining;
  document.getElementById('sitin-modal').style.display = 'block';
}

function closeModal() {
  document.getElementById('sitin-modal').style.display = 'none';
}

function openSitinModalFromSearch(btn) {
  const id = btn.getAttribute('data-student-id');
  const name = btn.getAttribute('data-student-name');
  const remaining = btn.getAttribute('data-remaining');
  openSitinModal(id, name, '', remaining);
}

function openSearchModal() {
  document.getElementById('search-modal').style.display = 'block';
}

function closeSearchModal() {
  document.getElementById('search-modal').style.display = 'none';
}

function validateStudentSearch() {
  const input = document.getElementById('student-search-input');
  if (!input.value.trim()) {
    alert('Please enter a student ID or name before searching.');
    input.focus();
    return false;
  }
  return true;
}

function performSearch() {
  const query = document.getElementById('search-query').value.trim();
  if (!query) {
    alert('Please enter a search term.');
    return;
  }
  
  const formData = new FormData();
  formData.append('action', 'search_students');
  formData.append('q', query);
  
  fetch(window.location.href, {
    method: 'POST',
    body: formData
  }).then(r => r.text()).then(html => {
    // Parse the HTML to count results
    const parser = new DOMParser();
    const doc = parser.parseFromString(html, 'text/html');
    const rows = doc.querySelectorAll('tbody tr');
    if (rows.length === 0) {
      alert('No students found matching your search.');
    } else if (rows.length > 1) {
      alert('Multiple students found. Please refine your search to find a specific student.');
    } else {
      // Exactly one result, open sit-in modal
      const cells = rows[0].querySelectorAll('td');
      const studentId = cells[0].textContent.trim();
      const studentName = cells[1].querySelector('a').textContent.trim();
      const remainingText = cells[5].querySelector('span').textContent.trim();
      const remaining = parseInt(remainingText) || 0;
      openSitinModal(studentId, studentName, '', remaining);
      closeSearchModal();
    }
  }).catch(err => {
    console.error('Search error:', err);
    alert('Error performing search.');
  });
}

function openStudentModal(mode) {
  const modal = document.getElementById('student-modal');
  modal.querySelector('#student-modal-title').textContent = mode === 'edit' ? 'Edit Student' : 'Add Student';
  modal.querySelector('input[name="action"]').value = mode === 'edit' ? 'edit_student' : 'add_student';
  modal.querySelector('#student-original-id').value = '';
  modal.querySelector('#student-id').value = '';
  modal.querySelector('#student-firstname').value = '';
  modal.querySelector('#student-lastname').value = '';
  modal.querySelector('#student-middlename').value = '';
  modal.querySelector('#student-email').value = '';
  modal.querySelector('#student-course').value = '';
  modal.querySelector('#student-level').value = '';
  modal.querySelector('#student-address').value = '';
  modal.querySelector('#student-password').value = '';
  modal.querySelector('#student-password-note').textContent = mode === 'edit' ? 'Leave blank to keep the current password.' : 'Password is required for new students.';
  modal.style.display = 'block';
}

function openStudentModalFromButton(button) {
  openStudentModal('edit');
  const modal = document.getElementById('student-modal');
  modal.querySelector('#student-original-id').value = button.dataset.id;
  modal.querySelector('#student-id').value = button.dataset.id;
  modal.querySelector('#student-firstname').value = button.dataset.firstname;
  modal.querySelector('#student-lastname').value = button.dataset.lastname;
  modal.querySelector('#student-middlename').value = button.dataset.middlename;
  modal.querySelector('#student-email').value = button.dataset.email;
  modal.querySelector('#student-course').value = button.dataset.course;
  modal.querySelector('#student-level').value = button.dataset.level;
  modal.querySelector('#student-address').value = button.dataset.address;
}

function closeStudentModal() {
  document.getElementById('student-modal').style.display = 'none';
}

// ── Lab Software tab switcher ─────────────────────────────────────────────────
function switchSwLab(lab) {
  document.querySelectorAll('[id^="sw-panel-"]').forEach(p => p.style.display = 'none');
  document.querySelectorAll('[id^="sw-tab-btn-"]').forEach(b => {
    b.style.background = '#fff';
    b.style.color = 'var(--text-muted)';
    b.style.borderColor = 'var(--border)';
    const badge = b.querySelector('span');
    if (badge) badge.style.background = 'var(--border)';
  });
  const panel = document.getElementById('sw-panel-' + lab);
  const btn   = document.getElementById('sw-tab-btn-' + lab);
  if (panel) panel.style.display = 'block';
  if (btn) {
    btn.style.background = 'var(--navy)';
    btn.style.color = '#fff';
    btn.style.borderColor = 'var(--navy)';
    const badge = btn.querySelector('span');
    if (badge) badge.style.background = 'rgba(255,255,255,0.25)';
  }
}

// ── Filter Report ─────────────────────────────────────────────────────────────
// All sitin_logs data embedded for client-side filtering
const ALL_SITIN_LOGS = <?php
    $allLogs = $db->query('SELECT * FROM sitin_logs ORDER BY time_in DESC')->fetchAll(PDO::FETCH_ASSOC);
    echo json_encode(array_map(function($r) {
        // Parse timestamps into clean date (YYYY-MM-DD) and 24-hour time (HH:MM:SS)
        $fmtDate = function($raw) {
            if (!$raw) return ['', ''];
            try {
                $tz = new DateTimeZone('Asia/Manila');
                $dt = new DateTime($raw, $tz);
                $dt->setTimezone($tz);
                return [$dt->format('Y-m-d'), $dt->format('g:i A')];
            } catch (Exception $e) {
                return [$raw, ''];
            }
        };
        [$tiDate, $tiTime] = $fmtDate($r['time_in']);
        [$toDate, $toTime] = $fmtDate($r['time_out'] ?? '');
        return [
            'student_id'   => $r['student_id'],
            'student_name' => $r['student_name'],
            'purpose'      => $r['purpose'] ?? '',
            'lab'          => $r['lab'] ?? '',
            'computer'     => $r['computer'] ?? '',
            'date'         => $tiDate,
            'time_in'      => $tiTime,
            'time_out'     => $toTime,
            'status'       => ($r['time_out'] ?? '') ? 'Completed' : 'Active',
        ];
    }, $allLogs));
?>;

let currentReportRows = [];

function generateReport() {
    const dateFrom = document.getElementById('rpt-date-from').value;
    const dateTo   = document.getElementById('rpt-date-to').value;
    const purpose  = document.getElementById('rpt-purpose').value;
    const lab      = document.getElementById('rpt-lab').value;
    const status   = document.getElementById('rpt-status').value;

    currentReportRows = ALL_SITIN_LOGS.filter(r => {
        const rowDate = r.date || '';
        if (dateFrom && rowDate < dateFrom) return false;
        if (dateTo   && rowDate > dateTo)   return false;
        if (purpose  && r.purpose !== purpose) return false;
        if (lab      && r.lab !== lab)         return false;
        if (status === 'active'    && r.status !== 'Active')    return false;
        if (status === 'completed' && r.status !== 'Completed') return false;
        return true;
    });

    const tbody = document.getElementById('rpt-tbody');
    tbody.innerHTML = '';

    if (currentReportRows.length === 0) {
        tbody.innerHTML = '<tr><td colspan="9" style="text-align:center; color:var(--text-muted); padding:1.2rem;">No records match the selected filters.</td></tr>';
    } else {
        currentReportRows.forEach(r => {
            const statusBadge = r.status === 'Active'
                ? '<span style="background:#dcfce7; color:#16a34a; padding:0.2rem 0.55rem; border-radius:999px; font-size:0.78rem; font-weight:600;">Active</span>'
                : '<span style="background:#f1f5f9; color:#64748b; padding:0.2rem 0.55rem; border-radius:999px; font-size:0.78rem; font-weight:600;">Completed</span>';
            tbody.innerHTML += `<tr>
                <td>${esc(r.student_id)}</td>
                <td>${esc(r.student_name)}</td>
                <td>${esc(r.purpose || '—')}</td>
                <td>${esc(r.lab || '—')}</td>
                <td>${r.computer || '—'}</td>
                <td>${esc(r.date || '—')}</td>
                <td>${esc(r.time_in || '—')}</td>
                <td>${r.time_out ? esc(r.time_out) : '—'}</td>
                <td>${statusBadge}</td>
            </tr>`;
        });
    }

    document.getElementById('rpt-results').style.display = 'block';
    document.getElementById('rpt-count').textContent = currentReportRows.length + ' record(s) found';
    document.getElementById('rpt-export-row').style.display = 'flex';
}

function esc(str) {
    const d = document.createElement('div');
    d.textContent = str;
    return d.innerHTML;
}

function exportReport(type) {
    if (type === 'csv') {
        const headers = ['Student ID','Name','Purpose','Lab','Computer','Date','Time In','Time Out','Status'];
        const rows = currentReportRows.map(r => [
            r.student_id, r.student_name, r.purpose, r.lab, r.computer,
            r.date, r.time_in, r.time_out, r.status
        ]);
        let csv = headers.join(',') + '\n';
        rows.forEach(row => {
            csv += row.map(v => '"' + String(v ?? '').replace(/"/g, '""') + '"').join(',') + '\n';
        });
        downloadFile('sitin_report_' + today() + '.csv', 'text/csv', csv);
    }

    if (type === 'excel') {
        const headers = ['Student ID','Name','Purpose','Lab','Computer','Date','Time In','Time Out','Status'];
        let html = '<table><thead><tr>' + headers.map(h => '<th>' + h + '</th>').join('') + '</tr></thead><tbody>';
        currentReportRows.forEach(r => {
            html += '<tr>' + [r.student_id, r.student_name, r.purpose, r.lab, r.computer,
                r.date, r.time_in, r.time_out, r.status]
                .map(v => '<td>' + esc(String(v ?? '')) + '</td>').join('') + '</tr>';
        });
        html += '</tbody></table>';
        const blob = new Blob(['\ufeff' + html], { type: 'application/vnd.ms-excel' });
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a'); a.href = url;
        a.download = 'sitin_report_' + today() + '.xls'; a.click();
        URL.revokeObjectURL(url);
    }

    if (type === 'pdf') {
        const headers = ['Student ID','Name','Purpose','Lab','Computer','Date','Time In','Time Out','Status'];
        const win = window.open('', '_blank');
        const ccsLogo  = '<?= "data:image/png;base64,".base64_encode(file_get_contents(__DIR__."/assets/ccs.png")) ?>';
        const ucLogo   = '<?= "data:image/png;base64,".base64_encode(file_get_contents(__DIR__."/assets/uclogo.png")) ?>';
        win.document.write(`<!DOCTYPE html><html><head><title>CCS Sit-in Report</title>
        <style>
          * { box-sizing: border-box; margin: 0; padding: 0; }
          body { font-family: Arial, sans-serif; padding: 28px 32px; font-size: 12px; color: #1a1a1a; background: #fff; }

          /* ── Report Header ── */
          .report-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            border-bottom: 3px solid #1e3a5f;
            padding-bottom: 14px;
            margin-bottom: 6px;
          }
          .report-header img {
            width: 72px;
            height: 72px;
            object-fit: contain;
            flex-shrink: 0;
          }
          .report-header-center {
            flex: 1;
            text-align: center;
            padding: 0 18px;
          }
          .report-header-center .university-name {
            font-size: 13px;
            font-weight: 700;
            color: #1e3a5f;
            letter-spacing: 0.04em;
            text-transform: uppercase;
            line-height: 1.3;
          }
          .report-header-center .campus-name {
            font-size: 11px;
            color: #4a5568;
            font-weight: 600;
            margin-top: 2px;
            letter-spacing: 0.03em;
          }
          .report-header-center .dept-name {
            font-size: 15px;
            font-weight: 800;
            color: #1e3a5f;
            margin-top: 6px;
            letter-spacing: 0.02em;
          }
          .report-header-center .dept-sub {
            font-size: 10px;
            color: #666;
            font-style: italic;
            margin-top: 2px;
          }

          /* ── Report Meta ── */
          .report-meta {
            text-align: center;
            font-size: 10.5px;
            color: #555;
            margin: 8px 0 16px;
          }
          .report-meta strong { color: #1e3a5f; }

          /* ── Table ── */
          table { border-collapse: collapse; width: 100%; margin-top: 4px; }
          thead tr { background: #1e3a5f; }
          th { color: #fff; padding: 8px 10px; text-align: left; font-size: 11px; letter-spacing: 0.03em; }
          td { padding: 6px 10px; border-bottom: 1px solid #e2e8f0; font-size: 11px; }
          tr:nth-child(even) td { background: #f8fafc; }
          .badge-active { color: #16a34a; font-weight: 700; }
          .badge-done   { color: #64748b; }

          /* ── Footer ── */
          .report-footer {
            margin-top: 20px;
            border-top: 1px solid #e2e8f0;
            padding-top: 8px;
            text-align: center;
            font-size: 9.5px;
            color: #999;
          }

          @media print {
            body { padding: 12px 16px; }
            @page { margin: 1.2cm; }
          }
        </style></head><body>

        <!-- ══ REPORT HEADER ══════════════════════════════════════════ -->
        <div class="report-header">
          <img src="${ucLogo}" alt="UC Logo"/>
          <div class="report-header-center">
            <div class="university-name">University of Cebu</div>
            <div class="campus-name">Main Campus — Sanciangko St, Cebu City</div>
            <div class="dept-name">CCS Sit-in Report</div>
            <div class="dept-sub">College of Computer Studies — Sit-in Monitoring System</div>
          </div>
          <img src="${ccsLogo}" alt="CCS Logo"/>
        </div>

        <!-- ══ META LINE ══════════════════════════════════════════════ -->
        <div class="report-meta">
          Generated: <strong>${new Date().toLocaleString()}</strong>
          &nbsp;|&nbsp; Total Records: <strong>${currentReportRows.length}</strong>
        </div>

        <!-- ══ TABLE ══════════════════════════════════════════════════ -->
        <table><thead><tr>${headers.map(h=>'<th>'+h+'</th>').join('')}</tr></thead><tbody>`);
        currentReportRows.forEach(r => {
            win.document.write('<tr>' + [r.student_id, r.student_name, r.purpose||'—', r.lab||'—', r.computer||'—',
                r.date||'—', r.time_in||'—', r.time_out||'—']
                .map(v => '<td>' + (v||'') + '</td>').join('')
                + `<td class="${r.status==='Active'?'badge-active':'badge-done'}">${r.status}</td></tr>`);
        });
        win.document.write(`</tbody></table>
        <div class="report-footer">
          University of Cebu — College of Computer Studies &nbsp;|&nbsp; Sit-in Monitoring System &nbsp;|&nbsp; Confidential
        </div>
        </body></html>`);
        win.document.close();
        setTimeout(() => { win.print(); }, 400);
    }
}

function downloadFile(filename, mime, content) {
    const blob = new Blob([content], { type: mime });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a'); a.href = url; a.download = filename; a.click();
    URL.revokeObjectURL(url);
}

function today() {
    return new Date().toISOString().slice(0,10).replace(/-/g,'');
}

// ── Students table pagination ─────────────────────────────────────────────────
let studentsCurrentPage = 1;
const STUDENTS_PER_PAGE = 10;

function studentsRenderPage() {
  const tbody = document.querySelector('#tab-students .data-table tbody');
  if (!tbody) return;
  const rows = Array.from(tbody.querySelectorAll('tr[data-student-row]'));
  if (rows.length === 0) return;

  const totalPages = Math.ceil(rows.length / STUDENTS_PER_PAGE);
  studentsCurrentPage = Math.min(Math.max(studentsCurrentPage, 1), totalPages);

  const start = (studentsCurrentPage - 1) * STUDENTS_PER_PAGE;
  const end   = start + STUDENTS_PER_PAGE;

  rows.forEach((r, i) => r.style.display = (i >= start && i < end) ? '' : 'none');

  document.getElementById('students-page-info').textContent =
    'Showing ' + (start + 1) + '\u2013' + Math.min(end, rows.length) + ' of ' + rows.length + ' students';

  document.getElementById('students-prev').disabled = studentsCurrentPage === 1;
  document.getElementById('students-next').disabled = studentsCurrentPage === totalPages;

  const container = document.getElementById('students-page-numbers');
  container.innerHTML = '';
  for (let p = 1; p <= totalPages; p++) {
    const btn = document.createElement('button');
    btn.textContent = p;
    btn.className = 'btn-sm ' + (p === studentsCurrentPage ? 'btn-navy' : 'btn-blue');
    btn.style.cssText = 'padding:0.35rem 0.65rem; min-width:2rem;';
    btn.onclick = (function(pg){ return function(){ studentsCurrentPage = pg; studentsRenderPage(); }; })(p);
    container.appendChild(btn);
  }

  document.getElementById('students-pagination').style.display = totalPages <= 1 ? 'none' : 'flex';
}

function studentsChangePage(delta) {
  studentsCurrentPage += delta;
  studentsRenderPage();
}

</script>

<div id="search-modal" style="display:none; position:fixed; top:0; left:0; width:100%; height:100%; background:rgba(0,0,0,0.5); z-index:1000; overflow-y:auto;">
  <div style="background:#fff; margin:2% auto; padding:20px; width:90%; max-width:1000px; border-radius:8px;">
    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:20px;">
      <h3>Search Registered Students</h3>
      <button type="button" onclick="closeSearchModal()" style="background:none; border:none; font-size:24px; cursor:pointer;">&times;</button>
    </div>
    <div style="display:flex; gap:10px; margin-bottom:20px;">
      <input type="text" id="search-query" placeholder="Search by Name or ID…" style="flex:1; padding:8px; border:1.5px solid #ccc; border-radius:4px;"/>
      <button type="button" onclick="performSearch()" class="btn-sm btn-green">Search</button>
    </div>
    <div id="modal-search-results" style="max-height:500px; overflow-y:auto;">
      <p style="color:#999; text-align:center;">Enter a search term to find students.</p>
    </div>
  </div>
</div>

<div id="student-modal" style="display:none; position:fixed; top:0; left:0; width:100%; height:100%; background:rgba(0,0,0,0.5); z-index:1001; overflow-y:auto;">
  <div style="background:#fff; margin:5% auto; padding:24px; width:420px; border-radius:10px; max-width:95%; box-shadow:0 16px 48px rgba(0,0,0,0.18);">
    <h3 id="student-modal-title">Add Student</h3>
    <form method="POST">
      <input type="hidden" name="action" value="add_student"/>
      <input type="hidden" name="tab" value="students"/>
      <input type="hidden" name="original_id" id="student-original-id"/>
      <div style="display:grid; gap:0.9rem;">
        <label>ID Number</label>
        <input type="text" name="student_id" id="student-id" required style="width:100%; padding:0.7rem; border:1.5px solid var(--border); border-radius:8px;"/>
        <label>First Name</label>
        <input type="text" name="firstname" id="student-firstname" required style="width:100%; padding:0.7rem; border:1.5px solid var(--border); border-radius:8px;"/>
        <label>Last Name</label>
        <input type="text" name="lastname" id="student-lastname" required style="width:100%; padding:0.7rem; border:1.5px solid var(--border); border-radius:8px;"/>
        <label>Middle Name</label>
        <input type="text" name="middlename" id="student-middlename" style="width:100%; padding:0.7rem; border:1.5px solid var(--border); border-radius:8px;"/>
        <label>Email</label>
        <input type="email" name="email" id="student-email" required style="width:100%; padding:0.7rem; border:1.5px solid var(--border); border-radius:8px;"/>
        <label>Course</label>
        <input type="text" name="course" id="student-course" required style="width:100%; padding:0.7rem; border:1.5px solid var(--border); border-radius:8px;"/>
        <label>Year Level</label>
        <input type="text" name="level" id="student-level" required style="width:100%; padding:0.7rem; border:1.5px solid var(--border); border-radius:8px;"/>
        <label>Address</label>
        <input type="text" name="address" id="student-address" required style="width:100%; padding:0.7rem; border:1.5px solid var(--border); border-radius:8px;"/>
        <label>Password</label>
        <input type="password" name="password" id="student-password" style="width:100%; padding:0.7rem; border:1.5px solid var(--border); border-radius:8px;"/>
        <div id="student-password-note" style="font-size:0.85rem; color:var(--text-muted); margin-top:-0.2rem;">Password is required for new students.</div>
      </div>
      <div style="display:flex; justify-content:flex-end; gap:0.75rem; margin-top:1rem; flex-wrap:wrap;">
        <button type="button" onclick="closeStudentModal()" class="btn-sm btn-red">Cancel</button>
        <button type="submit" class="btn-sm btn-green">Save Student</button>
      </div>
    </form>
  </div>
</div>

<div id="sitin-modal" style="display:none; position:fixed; top:0; left:0; width:100%; height:100%; background:rgba(0,0,0,0.5); z-index:1000;">
  <div style="background:#fff; margin:10% auto; padding:20px; width:400px; border-radius:8px;">
    <h3 id="modal-title">Start Sit-in</h3>
    <form method="POST">
      <input type="hidden" name="action" value="admin_sitin"/>
      <input type="hidden" name="student_id" id="modal-student-id"/>
      <input type="hidden" name="q_carry" id="modal-q-carry"/>
      <label for="id">ID Number:</label><br>
      <input type="text" id="modal-student-id-display" readonly style="width:100%; margin-bottom:10px;"/><br>
      <label for="name">Student Name:</label><br>
      <input type="text" id="modal-student-name" readonly style="width:100%; margin-bottom:10px;"/><br>
      <label for="remaining">Remaining Sessions:</label><br>
      <input type="text" id="modal-remaining" readonly style="width:100%; margin-bottom:10px;"/><br>
      <label for="purpose">Purpose:</label><br>
      <select name="purpose" id="purpose" required style="width:100%; margin-bottom:10px; padding:0.6rem; border:1.5px solid #ccc; border-radius:6px; font-size:0.9rem;">
        <option value="">Select Purpose</option>
        <option value="C#">C#</option>
        <option value="C">C</option>
        <option value="Java">Java</option>
        <option value="ASP.Net">ASP.Net</option>
        <option value="Php">Php</option>
      </select><br>
      <label for="lab">Lab:</label><br>
      <select name="lab" id="lab" required style="width:100%; margin-bottom:10px; padding:0.6rem; border:1.5px solid #ccc; border-radius:6px; font-size:0.9rem;">
        <option value="">Select Lab</option>
        <option value="LAB524">524</option>
        <option value="LAB526">526</option>
        <option value="LAB528">528</option>
        <option value="LAB530">530</option>
        <option value="LAB542">542</option>
        <option value="LAB544">544</option>
      </select><br>
      <label for="computer">Computer (optional):</label><br>
      <select name="computer" id="computer" style="width:100%; margin-bottom:10px; padding:0.6rem; border:1.5px solid #ccc; border-radius:6px; font-size:0.9rem;">
        <option value="">Select Computer</option>
        <?php for ($i = 1; $i <= 50; $i++): ?>
          <option value="<?= $i ?>"><?= $i ?></option>
        <?php endfor; ?>
      </select><br>
      <button type="submit" class="btn-sm btn-green">Start Sit-in</button>
      <button type="button" onclick="closeModal()" class="btn-sm btn-red">Cancel</button>
    </form>
  </div>
</div>
<!-- ══ COMPUTER STATUS MODAL ══════════════════════════════════════════════════ -->
<div id="comp-status-modal" style="display:none; position:fixed; top:0; left:0; width:100%; height:100%; background:rgba(0,0,0,0.5); z-index:1002;">
  <div style="background:#fff; margin:8% auto; padding:24px; width:400px; max-width:95%; border-radius:12px; box-shadow:0 16px 48px rgba(0,0,0,0.2);">
    <h3 style="margin:0 0 1rem; color:var(--navy); font-size:1.05rem;">🔧 Set Computer Status</h3>
    <form method="POST" id="comp-status-form">
      <input type="hidden" name="action"      value="set_computer_status"/>
      <input type="hidden" name="cs_lab"      id="cs-lab"/>
      <input type="hidden" name="cs_computer" id="cs-computer"/>

      <div style="background:var(--bg); border-radius:8px; padding:0.75rem 1rem; margin-bottom:1rem; font-size:0.88rem;">
        <strong>Lab:</strong> <span id="cs-lab-display" style="color:var(--navy);"></span> &nbsp;|&nbsp;
        <strong>PC:</strong>  <span id="cs-pc-display"  style="color:var(--navy);"></span>
      </div>

      <label style="font-size:0.82rem; font-weight:600; color:var(--text-muted); display:block; margin-bottom:0.4rem;">Status</label>
      <div style="display:grid; grid-template-columns:1fr 1fr 1fr; gap:0.5rem; margin-bottom:1rem;">
        <label style="display:flex; flex-direction:column; align-items:center; gap:0.3rem; cursor:pointer;">
          <input type="radio" name="cs_status" value="available" id="cs-status-available" style="accent-color:#4CAF50;"/>
          <span style="font-size:1.4rem;">✅</span>
          <span style="font-size:0.78rem; font-weight:600; color:#166534;">Available</span>
        </label>
        <label style="display:flex; flex-direction:column; align-items:center; gap:0.3rem; cursor:pointer;">
          <input type="radio" name="cs_status" value="maintenance" id="cs-status-maintenance" style="accent-color:#f59e0b;"/>
          <span style="font-size:1.4rem;">🔧</span>
          <span style="font-size:0.78rem; font-weight:600; color:#92400e;">Maintenance</span>
        </label>
        <label style="display:flex; flex-direction:column; align-items:center; gap:0.3rem; cursor:pointer;">
          <input type="radio" name="cs_status" value="disabled" id="cs-status-disabled" style="accent-color:#6b7280;"/>
          <span style="font-size:1.4rem;">⛔</span>
          <span style="font-size:0.78rem; font-weight:600; color:#374151;">Disabled</span>
        </label>
      </div>

      <label style="font-size:0.82rem; font-weight:600; color:var(--text-muted); display:block; margin-bottom:0.4rem;">Note <span style="font-weight:400;">(optional — e.g. "Broken keyboard")</span></label>
      <input type="text" name="cs_note" id="cs-note"
             placeholder="e.g. Broken keyboard, awaiting parts…"
             style="width:100%; padding:0.6rem 0.8rem; border:1.5px solid var(--border); border-radius:8px; font-size:0.88rem; margin-bottom:1.2rem; box-sizing:border-box;"/>

      <div style="display:flex; justify-content:flex-end; gap:0.75rem;">
        <button type="button" onclick="closeCompModal()" class="btn-sm btn-red">Cancel</button>
        <button type="submit" class="btn-sm btn-navy">Save Status</button>
      </div>
    </form>
  </div>
</div>

<script>
// ── Computer tab lab switcher ─────────────────────────────────────────────────
function switchCompLab(lb) {
  document.querySelectorAll('[id^="comp-panel-"]').forEach(p => p.style.display = 'none');
  document.querySelectorAll('[id^="comp-tab-btn-"]').forEach(b => {
    b.style.background = '#fff'; b.style.color = 'var(--text-muted)'; b.style.borderColor = 'var(--border)';
  });
  const panel = document.getElementById('comp-panel-' + lb);
  const btn   = document.getElementById('comp-tab-btn-' + lb);
  if (panel) panel.style.display = 'block';
  if (btn)   { btn.style.background = 'var(--navy)'; btn.style.color = '#fff'; btn.style.borderColor = 'var(--navy)'; }
}

function openCompModal(lab, pc, currentStatus, currentNote) {
  document.getElementById('cs-lab').value       = lab;
  document.getElementById('cs-computer').value  = pc;
  document.getElementById('cs-lab-display').textContent = lab;
  document.getElementById('cs-pc-display').textContent  = pc;
  document.getElementById('cs-note').value      = currentNote || '';
  const radioId = 'cs-status-' + (currentStatus || 'available');
  const radio = document.getElementById(radioId);
  if (radio) radio.checked = true;
  document.getElementById('comp-status-modal').style.display = 'block';
}

function closeCompModal() {
  document.getElementById('comp-status-modal').style.display = 'none';
}
document.getElementById('comp-status-modal').addEventListener('click', function(e) {
  if (e.target === this) closeCompModal();
});
</script>
</body>
</html>