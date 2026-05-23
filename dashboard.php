<?php
require_once 'includes/auth.php';
requireStudent();

$user = getCurrentUser();

$toastMsg  = getFlashMessage('success');
$toastType = $toastMsg ? 'success' : 'info';

$db = getDB();

// Re-fetch fresh data from DB
$stmt = $db->prepare('SELECT * FROM students WHERE id = ?');
$stmt->execute([$user['id']]);
$student = $stmt->fetch();
if (!$student) { clearCurrentUser(); header('Location: index.php'); exit; }

// Update session with fresh data
setCurrentUser([...$student, 'role' => 'student']);

// ── POST actions ──────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'reserve_computer') {
        $lab       = trim($_POST['lab']        ?? '');
        $computer  = (int)($_POST['computer']  ?? 0);
        $purpose   = trim($_POST['purpose']    ?? '');
        $slotStart = trim($_POST['slot_start'] ?? '');
        $slotEnd   = trim($_POST['slot_end']   ?? '');

        // Server-side: build allowed slots (7:00–20:00, every 30 min, 1h or 1.5h duration)
        $allowedSlots = [];
        for ($s = 420; $s < 1200; $s += 30) {
            foreach ([60, 90] as $dur) {
                $e = $s + $dur;
                if ($e <= 1200) $allowedSlots[] = [
                    sprintf('%02d:%02d', intdiv($s,60), $s%60),
                    sprintf('%02d:%02d', intdiv($e,60), $e%60),
                ];
            }
        }
        $validSlot = false;
        foreach ($allowedSlots as [$as, $ae]) {
            if ($as === $slotStart && $ae === $slotEnd) { $validSlot = true; break; }
        }

        $error = '';
        if (!$lab || !$computer || !$purpose) {
            $error = 'All fields are required.';
        } elseif (!$slotStart || !$slotEnd || !$validSlot) {
            $error = 'Please select a valid time slot (minimum 1 hour, maximum 1.5 hours).';
        } elseif ($student['remaining_sessions'] <= 0) {
            $error = 'No remaining sessions.';
        } else {
            // Check maintenance/disabled
            $chkStatus = $db->prepare('SELECT status, note FROM computer_status WHERE lab = ? AND computer = ?');
            $chkStatus->execute([$lab, $computer]);
            $compStatus = $chkStatus->fetch();
            if ($compStatus && $compStatus['status'] !== 'available') {
                $sl = $compStatus['status'] === 'maintenance' ? 'under maintenance' : 'disabled';
                $error = 'PC '.$computer.' is '.$sl.($compStatus['note']?' ('.$compStatus['note'].')':'').'. Please choose another.';
            } else {
                $chkResExist = $db->prepare('SELECT id FROM reservations WHERE student_id = ? AND status = ?');
                $chkResExist->execute([$student['id'], 'pending']);
                if ($chkResExist->fetch()) {
                    $error = 'You already have a pending reservation.';
                } else {
                    $chk = $db->prepare('SELECT id FROM sitin_logs WHERE student_id = ? AND time_out IS NULL');
                    $chk->execute([$student['id']]);
                    if ($chk->fetch()) {
                        $error = 'You already have an active session.';
                    } else {
                        $chkComp = $db->prepare('SELECT id FROM sitin_logs WHERE lab = ? AND computer = ? AND time_out IS NULL');
                        $chkComp->execute([$lab, $computer]);
                        if ($chkComp->fetch()) {
                            $error = 'Computer is already occupied.';
                        } else {
                            // Check time-slot conflict on same computer
                            $chkSlot = $db->prepare("
                                SELECT id FROM reservations
                                WHERE lab = ? AND computer = ? AND status = 'pending'
                                AND time_slot_start < ? AND time_slot_end > ?
                            ");
                            $chkSlot->execute([$lab, $computer, $slotEnd, $slotStart]);
                            if ($chkSlot->fetch()) {
                                $error = 'That time slot conflicts with an existing reservation for this computer.';
                            } else {
                                $resId = 'res_'.time().rand(100,999);
                                $ins = $db->prepare('INSERT INTO reservations (id, student_id, lab, computer, purpose, requested_at, time_slot_start, time_slot_end) VALUES (?,?,?,?,?,?,?,?)');
                                $ins->execute([$resId, $student['id'], $lab, $computer, $purpose, date('c'), $slotStart, $slotEnd]);
                                $toastMsg = 'Reservation submitted for '.date('g:i A', strtotime($slotStart)).'–'.date('g:i A', strtotime($slotEnd)).'.';
                                $toastType = 'success';
                            }
                        }
                    }
                }
            }
        }
        if ($error) { $toastMsg = $error; $toastType = 'error'; }
    }

    if ($action === 'cancel_reservation') {
        $resId = trim($_POST['reservation_id'] ?? '');
        if (!$resId) {
            $toastMsg = 'Invalid reservation.'; $toastType = 'error';
        } else {
            // Make sure it belongs to this student and is still pending
            $chk = $db->prepare("SELECT id FROM reservations WHERE id = ? AND student_id = ? AND status = 'pending'");
            $chk->execute([$resId, $student['id']]);
            if (!$chk->fetch()) {
                $toastMsg = 'Reservation not found or already processed.'; $toastType = 'error';
            } else {
                $db->prepare("UPDATE reservations SET status = 'cancelled' WHERE id = ?")->execute([$resId]);
                $toastMsg = 'Reservation cancelled successfully.'; $toastType = 'success';
            }
        }
    }

    if ($action === 'submit_feedback') {
        $rating = (int)($_POST['rating'] ?? 0);
        $comment = trim($_POST['comment'] ?? '');

        $error = '';
        if ($rating < 1 || $rating > 5) {
            $error = 'Please select a rating from 1 to 5 stars.';
        } elseif (strlen($comment) < 5) {
            $error = 'Comment must be at least 5 characters long.';
        } else {
            $feedbackId = 'fb_'.time().rand(100,999);
            $ins = $db->prepare('INSERT INTO feedback (id, student_id, rating, comment, submitted_at) VALUES (?,?,?,?,?)');
            $ins->execute([$feedbackId, $student['id'], $rating, $comment, date('c')]);
            $toastMsg = 'Thank you for your feedback!'; $toastType = 'success';
        }
        if ($error) {
            $toastMsg = $error; $toastType = 'error';
        }
    }

    if ($action === 'notif_read') {
        $nid = trim($_POST['notif_id'] ?? '');
        if ($nid) $db->prepare("UPDATE notifications SET is_read=1 WHERE id=? AND student_id=?")->execute([$nid, $student['id']]);
        header('Location: dashboard.php?tab=notifications'); exit;
    }
    if ($action === 'notif_unread') {
        $nid = trim($_POST['notif_id'] ?? '');
        if ($nid) $db->prepare("UPDATE notifications SET is_read=0 WHERE id=? AND student_id=?")->execute([$nid, $student['id']]);
        header('Location: dashboard.php?tab=notifications'); exit;
    }
    if ($action === 'notif_delete') {
        $nid = trim($_POST['notif_id'] ?? '');
        if ($nid) $db->prepare("DELETE FROM notifications WHERE id=? AND student_id=?")->execute([$nid, $student['id']]);
        header('Location: dashboard.php?tab=notifications'); exit;
    }
    if ($action === 'notif_read_all') {
        $db->prepare("UPDATE notifications SET is_read=1 WHERE student_id=?")->execute([$student['id']]);
        header('Location: dashboard.php?tab=notifications'); exit;
    }
    if ($action === 'notif_delete_all') {
        $db->prepare("DELETE FROM notifications WHERE student_id=?")->execute([$student['id']]);
        header('Location: dashboard.php?tab=notifications'); exit;
    }
}

// Fetch lab and occupied computers
$selectedLab = $_GET['lab'] ?? 'LAB524';
$labs = ['LAB524', 'LAB526', 'LAB528', 'LAB530', 'LAB542', 'LAB544'];
$occupiedStmt = $db->prepare('SELECT computer FROM sitin_logs WHERE lab = ? AND time_out IS NULL AND computer IS NOT NULL');
$occupiedStmt->execute([$selectedLab]);
$occupiedComputers = array_column($occupiedStmt->fetchAll(), 'computer');

// Fetch computer status for the selected lab
$compStatusStmt = $db->prepare('SELECT computer, status, note FROM computer_status WHERE lab = ?');
$compStatusStmt->execute([$selectedLab]);
$compStatusMap = []; // [pc_number] => ['status' => ..., 'note' => ...]
foreach ($compStatusStmt->fetchAll() as $csr) {
    $compStatusMap[(int)$csr['computer']] = $csr;
}

// ── Auto-generate notifications ───────────────────────────────────────────────
// Helper: insert only if ref_id not already notified
function pushNotif(PDO $db, string $studentId, string $type, string $title, string $body, string $refId): void {
    $chk = $db->prepare("SELECT id FROM notifications WHERE student_id=? AND ref_id=?");
    $chk->execute([$studentId, $refId]);
    if (!$chk->fetch()) {
        $db->prepare("INSERT INTO notifications (id,student_id,type,title,body,is_read,created_at,ref_id) VALUES (?,?,?,?,?,0,?,?)")
           ->execute(['notif_'.time().rand(1000,9999), $studentId, $type, $title, $body, date('c'), $refId]);
    }
}

// 1. Rewards/Points
$newRewards = $db->prepare("SELECT * FROM rewards_log WHERE student_id=? ORDER BY awarded_at DESC");
$newRewards->execute([$student['id']]);
foreach ($newRewards->fetchAll() as $rw) {
    $sign  = (int)$rw['points'] > 0 ? '+' : '';
    pushNotif($db, $student['id'], 'reward',
        (int)$rw['points'] > 0 ? '🏅 Points Awarded!' : '🔻 Points Deducted',
        $sign.(int)$rw['points'].' points — '.$rw['reason'],
        'reward_'.$rw['id']
    );
}

// 2. Maintenance / Disabled computers
$maintComputers = $db->query("SELECT * FROM computer_status WHERE status IN ('maintenance','disabled')")->fetchAll();
foreach ($maintComputers as $mc) {
    $label = $mc['status'] === 'maintenance' ? '🔧 Under Maintenance' : '⛔ Disabled';
    $note  = $mc['note'] ? ' — '.$mc['note'] : '';
    pushNotif($db, $student['id'], 'computer',
        $label.': '.$mc['lab'].' PC '.$mc['computer'],
        'Computer PC '.$mc['computer'].' in '.$mc['lab'].' is '.$mc['status'].$note.'. Please choose another.',
        'comp_'.$mc['lab'].'_'.$mc['computer'].'_'.$mc['status']
    );
}

// 3. Announcements
$allAnnouncements = $db->query("SELECT * FROM announcements ORDER BY posted_at DESC")->fetchAll();
foreach ($allAnnouncements as $ann) {
    pushNotif($db, $student['id'], 'announcement',
        '📢 '.$ann['title'],
        mb_strimwidth($ann['content'], 0, 120, '…'),
        'ann_'.$ann['id']
    );
}

// Fetch all notifications for this student
$notifStmt = $db->prepare("SELECT * FROM notifications WHERE student_id=? ORDER BY created_at DESC");
$notifStmt->execute([$student['id']]);
$notifications = $notifStmt->fetchAll();
$unreadCount   = count(array_filter($notifications, fn($n) => !(int)$n['is_read']));

// Fetch sit-in history
$histStmt = $db->prepare('SELECT * FROM sitin_logs WHERE student_id = ? ORDER BY time_in DESC');
$histStmt->execute([$student['id']]);
$history = $histStmt->fetchAll();

// Fetch announcements
$announcements = $db->query('SELECT * FROM announcements ORDER BY posted_at DESC')->fetchAll();

// ── Sitin Summary Stats ───────────────────────────────────────────────────────
$summaryStmt = $db->prepare("
    SELECT
        COUNT(*) AS total_sessions,
        COALESCE(SUM(CASE WHEN time_out IS NOT NULL THEN (strftime('%s', time_out) - strftime('%s', time_in)) / 3600.0 ELSE 0 END), 0) AS total_hours,
        COALESCE(AVG(CASE WHEN time_out IS NOT NULL THEN (strftime('%s', time_out) - strftime('%s', time_in)) / 3600.0 ELSE NULL END), 0) AS avg_duration,
        COALESCE(MAX(CASE WHEN time_out IS NOT NULL THEN (strftime('%s', time_out) - strftime('%s', time_in)) / 3600.0 ELSE NULL END), 0) AS longest_session
    FROM sitin_logs
    WHERE student_id = ?
");
$summaryStmt->execute([$student['id']]);
$sitin_summary = $summaryStmt->fetch();

// ── Lab Software (for selected lab, synced with lab picker) ───────────────────
$labSoftwareForStudent = [];
try {
    $swAll = $db->query('SELECT * FROM lab_software ORDER BY lab, category, name')->fetchAll();
    foreach ($swAll as $sw) {
        $labSoftwareForStudent[$sw['lab']][] = $sw;
    }
} catch (Exception $e) { /* table not yet created */ }
$definedLabsStudent = ['524','526','528','530','542','544'];

// Map LAB524 → 524 for lookup
function labKey($labStr) {
    return preg_replace('/[^0-9]/', '', $labStr);
}
$selectedLabKey = labKey($selectedLab); // e.g. "524"

// Fetch this student's reservations (all, most recent first)
$myReservations = $db->prepare("SELECT * FROM reservations WHERE student_id = ? ORDER BY requested_at DESC LIMIT 10");
$myReservations->execute([$student['id']]);
$myReservations = $myReservations->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8"/>
  <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title>Student Portal — CCS Sit-in</title>
  <link rel="stylesheet" href="assets/style.css"/>
</head>
<body>
<?php include 'includes/navbar.php'; ?>
<?php include 'includes/sidebar_modals.php'; ?>

<?php if ($toastMsg): ?>
<div id="auto-toast" class="toast toast-<?= h($toastType) ?> toast-show" style="z-index:9999;">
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
        <a class="sidebar-link" id="tab-btn-profile" onclick="dashTab('profile',this)" style="cursor:pointer;">
          <span class="sidebar-icon">�</span> Dashboard
        </a>
        <a class="sidebar-link" id="tab-btn-history" onclick="dashTab('history',this)" style="cursor:pointer;">
          <span class="sidebar-icon">📋</span> History
        </a>
        <a class="sidebar-link" id="tab-btn-reservation" onclick="dashTab('reservation',this)" style="cursor:pointer;">
          <span class="sidebar-icon">💻</span> Reservation
        </a>
        <a class="sidebar-link" id="tab-btn-sitin-summary" onclick="dashTab('sitin-summary',this)" style="cursor:pointer;">
          <span class="sidebar-icon">📊</span> Sitin Summary
        </a>
        <a class="sidebar-link" id="tab-btn-feedback" onclick="dashTab('feedback',this)" style="cursor:pointer;">
          <span class="sidebar-icon">⭐</span> Feedback
        </a>
        <a class="sidebar-link" id="tab-btn-notifications" onclick="dashTab('notifications',this)" style="cursor:pointer; position:relative;">
          <span class="sidebar-icon">🔔</span> Notifications
          <?php if ($unreadCount > 0): ?>
            <span id="notif-badge" style="position:absolute; top:6px; right:10px; background:#e53e3e; color:#fff;
                   border-radius:99px; font-size:0.68rem; font-weight:700; padding:0.1rem 0.45rem; min-width:18px; text-align:center;">
              <?= $unreadCount ?>
            </span>
          <?php endif; ?>
        </a>
      </nav>
    </aside>

    <!-- MAIN CONTENT -->
    <main class="dashboard-main">

      <!-- HEADER -->
      <header class="dash-header">
        <div>
          <h1 class="dash-title">Student Portal</h1>
          <p class="dash-subtitle">College of Computer Studies — Sit-in Monitoring</p>
        </div>
        <div class="dash-user-badge">
          <div class="dash-avatar" style="overflow:hidden;padding:0;">
            <?php if (!empty($student['profile_picture'])): ?>
              <img src="uploads/avatars/<?= h($student['profile_picture']) ?>"
                   style="width:100%;height:100%;object-fit:cover;display:block;" alt="Avatar"/>
            <?php else: ?>
              <?= h(mb_strtoupper(mb_substr($student['firstname'],0,1).mb_substr($student['lastname'],0,1))) ?>
            <?php endif; ?>
          </div>
          <div>
            <div class="dash-user-name"><?= h($student['firstname'].' '.$student['lastname']) ?></div>
            <div class="dash-user-role">Student</div>
          </div>
        </div>
      </header>

      <!-- ═══════════════════════════════════════════════════════════ -->
      <!-- TAB: DASHBOARD                                             -->
      <!-- ═══════════════════════════════════════════════════════════ -->
      <section id="tab-profile" class="dash-tab">
        <!-- Profile, Announcements, Rules Cards in 3 Columns -->
        <div style="display:grid; grid-template-columns: 1fr 1fr 1fr; gap:1.5rem; margin-bottom:2rem;">
          <!-- Profile Card -->
          <div class="info-card" style="background:#fff; border:1.5px solid var(--border); border-radius:12px; padding:1.5rem;">
            <h3 class="section-heading" style="margin-top:0; text-align:center;">👤Student Information</h3>
            <div class="profile-grid" style="grid-template-columns:1fr;">
              <div class="profile-field">
                <span class="pf-label">ID Number</span>
                <span class="pf-value"><?= h($student['id']) ?></span>
              </div>
              <div class="profile-field">
                <span class="pf-label">Name</span>
                <span class="pf-value"><?= h($student['firstname'].' '.($student['middlename'] ? $student['middlename'].' ' : '').$student['lastname']) ?></span>
              </div>
              <div class="profile-field">
                <span class="pf-label">Course</span>
                <span class="pf-value"><?= h($student['course']) ?></span>
              </div>
              <div class="profile-field">
                <span class="pf-label">Year</span>
                <span class="pf-value"><?= h($student['level']) ?></span>
              </div>
              <div class="profile-field">
                <span class="pf-label">Email</span>
                <span class="pf-value"><?= h($student['email']) ?></span>
              </div>
              <div class="profile-field">
                <span class="pf-label">Address</span>
                <span class="pf-value"><?= h($student['address']) ?></span>
              </div>
              <div class="profile-field">
                <span class="pf-label">Remaining Sessions</span>
                <span class="pf-value" style="color:<?= $student['remaining_sessions'] < 5 ? 'var(--red)' : 'var(--navy)' ?>; font-weight:700;"><?= (int)$student['remaining_sessions'] ?></span>
              </div>
            </div>
          </div>

          <!-- Announcements Card -->
          <div class="info-card" style="background:#fff; border:1.5px solid var(--border); border-radius:12px; padding:1.5rem;">
            <h3 class="section-heading" style="margin-top:0; text-align:center;">📢 Announcements</h3>
            <div style="max-height:400px; overflow-y:auto;">
              <?php if (empty($announcements)): ?>
                <div style="text-align:center; padding:1.5rem; color:var(--text-muted);">
                  <div style="font-size:2rem; margin-bottom:0.5rem;">🔔</div>
                  <p style="margin:0; font-size:0.9rem;">No announcements yet.</p>
                </div>
              <?php else: ?>
                <?php foreach ($announcements as $ann): ?>
                  <div style="background:var(--bg); border-left:3px solid var(--navy); padding:0.8rem; margin-bottom:0.8rem; border-radius:4px;">
                    <div style="font-weight:600; color:var(--navy); font-size:0.9rem;"><?= h($ann['title']) ?></div>
                    <div style="color:var(--text-muted); font-size:0.75rem; margin-top:0.2rem;"><?= date('M j, Y g:i A', strtotime($ann['posted_at'])) ?></div>
                    <div style="color:var(--text-dark); font-size:0.85rem; margin-top:0.4rem; line-height:1.4;"><?= h($ann['content']) ?></div>
                  </div>
                <?php endforeach; ?>
              <?php endif; ?>
            </div>
          </div>

          <!-- Rules and Regulations Card -->
          <div class="info-card" style="background:#fff; border:1.5px solid var(--border); border-radius:12px; padding:1.5rem;">
            <h3 class="section-heading" style="margin-top:0; text-align:center;">📜 Rules &amp; Regulations</h3>
            <div style="max-height:400px; overflow-y:auto; font-size:0.9rem;">
              <div style="margin-bottom:1rem;">
                <div style="font-weight:700; color:var(--navy); margin-bottom:0.5rem;">🪪 Access &amp; Conduct</div>
                <p style="margin:0; color:var(--text-dark); line-height:1.5;">Students must present their validated ID. Proper decorum is required; no shouting, running, or loitering.</p>
              </div>
              <div style="margin-bottom:1rem;">
                <div style="font-weight:700; color:var(--navy); margin-bottom:0.5rem;">🎓 Allowed Activities</div>
                <p style="margin:0; color:var(--text-dark); line-height:1.5;">Computer labs are strictly for academic purposes, such as programming, research, and authorized class activities.</p>
              </div>
              <div style="margin-bottom:1rem;">
                <div style="font-weight:700; color:var(--navy); margin-bottom:0.5rem;">🚫 Prohibited Items / Actions</div>
                <ul style="margin:0; padding-left:1.5rem; color:var(--text-dark); line-height:1.6;">
                  <li>No food, drinks, or smoking allowed inside.</li>
                  <li>No gaming, social media browsing, or accessing pornography.</li>
                  <li>No installing, updating, or deleting any software/programs.</li>
                  <li>No swapping of computer parts (keyboards, mouse).</li>
                </ul>
              </div>
              <div style="margin-bottom:1rem;">
                <div style="font-weight:700; color:var(--navy); margin-bottom:0.5rem;">⏻ Shutdown Procedure</div>
                <p style="margin:0; color:var(--text-dark); line-height:1.5;">Proper shutdown procedures (closing applications, shutting down computer, turning off AVR/UPS) must be followed before leaving.</p>
              </div>
            </div>
          </div>
        </div>
      </section>

      <!-- ═══════════════════════════════════════════════════════════ -->
      <!-- TAB: RESERVATION                                            -->
      <!-- ═══════════════════════════════════════════════════════════ -->
      <section id="tab-reservation" class="dash-tab">
        <h3 class="section-heading">Reserve a Computer</h3>

        <div style="display:grid; grid-template-columns:1fr 340px; gap:1.5rem; align-items:start;">

          <!-- LEFT: Lab picker + PC grid -->
          <div>
            <form method="GET" style="margin-bottom:1.25rem; display:flex; align-items:center; gap:0.75rem; flex-wrap:wrap;">
              <label for="lab-select" style="font-weight:600; font-size:0.92rem;">Select Laboratory:</label>
              <select name="lab" id="lab-select" onchange="this.form.submit()" style="padding:0.5rem 0.75rem; border:1.5px solid var(--border); border-radius:6px; font-size:0.9rem;">
                <?php foreach ($labs as $lab): ?>
                  <option value="<?= h($lab) ?>" <?= $selectedLab === $lab ? 'selected' : '' ?>><?= h($lab) ?></option>
                <?php endforeach; ?>
              </select>
              <!-- Legend -->
              <div style="display:flex; gap:0.75rem; margin-left:auto; font-size:0.8rem; align-items:center; flex-wrap:wrap;">
                <span style="display:flex;align-items:center;gap:0.3rem;"><span style="width:12px;height:12px;border-radius:3px;background:#4CAF50;display:inline-block;"></span> Available</span>
                <span style="display:flex;align-items:center;gap:0.3rem;"><span style="width:12px;height:12px;border-radius:3px;background:#f44336;display:inline-block;"></span> Occupied</span>
                <span style="display:flex;align-items:center;gap:0.3rem;"><span style="width:12px;height:12px;border-radius:3px;background:#f59e0b;display:inline-block;"></span> Maintenance</span>
                <span style="display:flex;align-items:center;gap:0.3rem;"><span style="width:12px;height:12px;border-radius:3px;background:#6b7280;display:inline-block;"></span> Disabled</span>
              </div>
            </form>

            <div style="display:grid; grid-template-columns: repeat(10, 1fr); gap:0.5rem;">
              <?php for ($i = 1; $i <= 50; $i++):
                $isOccupied    = in_array($i, $occupiedComputers);
                $csEntry       = $compStatusMap[$i] ?? null;
                $csStatus      = $csEntry['status'] ?? 'available';
                $csNote        = $csEntry['note']   ?? '';
                $isMaintenance = !$isOccupied && $csStatus === 'maintenance';
                $isDisabled    = !$isOccupied && $csStatus === 'disabled';
                $isUnavailable = $isOccupied || $isMaintenance || $isDisabled;

                if      ($isOccupied)    { $btnClass = 'cs-occupied';    $icon = '💻'; $sublabel = 'In Use'; }
                elseif  ($isMaintenance) { $btnClass = 'cs-maintenance'; $icon = '🔧'; $sublabel = 'Maint.'; }
                elseif  ($isDisabled)    { $btnClass = 'cs-disabled';    $icon = '⛔'; $sublabel = 'Off'; }
                else                     { $btnClass = 'cs-available';   $icon = '💻'; $sublabel = ''; }

                $titleAttr = $isOccupied    ? 'PC '.$i.' — Currently occupied'
                           : ($isMaintenance ? 'PC '.$i.' — Under maintenance'.($csNote ? ': '.$csNote : '')
                           : ($isDisabled    ? 'PC '.$i.' — Disabled'.($csNote ? ': '.$csNote : '')
                           : 'PC '.$i.' — Click to reserve'));
              ?>
                <button type="button"
                        class="computer-btn <?= $btnClass ?>"
                        title="<?= h($titleAttr) ?>"
                        onclick="<?= $isUnavailable ? '' : "openReserveModal('".h($selectedLab)."', ".$i.")" ?>"
                        style="aspect-ratio:1; display:flex; flex-direction:column; align-items:center;
                               justify-content:center; gap:0.15rem; border:none; border-radius:8px;
                               font-weight:600; cursor:<?= $isUnavailable ? 'not-allowed' : 'pointer' ?>;">
                  <span style="font-size:1.1rem;"><?= $icon ?></span>
                  <span style="font-size:0.65rem;">PC <?= $i ?></span>
                  <?php if ($sublabel): ?>
                    <span style="font-size:0.55rem; opacity:0.9;"><?= $sublabel ?></span>
                  <?php endif; ?>
                </button>
              <?php endfor; ?>
            </div>

            <style>
              .computer-btn.cs-available   { background-color: #4CAF50; color: #fff; }
              .computer-btn.cs-occupied    { background-color: #f44336; color: #fff; }
              .computer-btn.cs-maintenance { background-color: #f59e0b; color: #fff; }
              .computer-btn.cs-disabled    { background-color: #6b7280; color: #fff; }
              .computer-btn.cs-available:hover { opacity: 0.82; }
            </style>

            <!-- ── MY RESERVATIONS ──────────────────────────────────── -->
            <div style="margin-top:1.5rem;">
              <h4 style="font-size:0.95rem; font-weight:700; color:var(--navy); margin:0 0 0.85rem; display:flex; align-items:center; gap:0.5rem;">
                📋 My Reservations
              </h4>

              <?php if (empty($myReservations)): ?>
                <div style="text-align:center; padding:1.5rem; background:#f8fafc; border:1.5px dashed var(--border); border-radius:10px; color:var(--text-muted); font-size:0.88rem;">
                  No reservations yet.
                </div>
              <?php else: ?>
                <div style="display:flex; flex-direction:column; gap:0.65rem;">
                  <?php foreach ($myReservations as $res):
                    $isPending   = $res['status'] === 'pending';
                    $isAccepted  = $res['status'] === 'accepted';
                    $isCancelled = $res['status'] === 'cancelled';
                    $isRejected  = $res['status'] === 'rejected';

                    // Status badge style
                    if ($isPending)        { $badgeBg='#fef3c7'; $badgeColor='#92400e'; $badgeLabel='⏳ Pending'; }
                    elseif ($isAccepted)   { $badgeBg='#dcfce7'; $badgeColor='#166534'; $badgeLabel='✅ Accepted'; }
                    elseif ($isCancelled)  { $badgeBg='#f3f4f6'; $badgeColor='#6b7280'; $badgeLabel='🚫 Cancelled'; }
                    else                   { $badgeBg='#fee2e2'; $badgeColor='#991b1b'; $badgeLabel='❌ Rejected'; }

                    // Format time slot
                    $slotStr = '—';
                    if (!empty($res['time_slot_start']) && !empty($res['time_slot_end'])) {
                        $slotStr = date('g:i A', strtotime('1970-01-01 '.$res['time_slot_start']))
                                 .' – '.date('g:i A', strtotime('1970-01-01 '.$res['time_slot_end']));
                    }
                  ?>
                  <div style="background:#fff; border:1.5px solid <?= $isPending ? '#fde68a' : ($isAccepted ? '#bbf7d0' : 'var(--border)') ?>;
                              border-radius:10px; padding:0.85rem 1rem;
                              display:flex; align-items:center; gap:0.85rem; flex-wrap:wrap;">

                    <!-- Icon -->
                    <div style="width:38px; height:38px; border-radius:9px; flex-shrink:0;
                                background:<?= $isPending?'#fef3c7':($isAccepted?'#dcfce7':($isCancelled?'#f3f4f6':'#fee2e2')) ?>;
                                display:flex; align-items:center; justify-content:center; font-size:1.2rem;">
                      <?= $isPending?'🖥️':($isAccepted?'✅':($isCancelled?'🚫':'❌')) ?>
                    </div>

                    <!-- Info -->
                    <div style="flex:1; min-width:0;">
                      <div style="font-weight:700; font-size:0.88rem; color:var(--navy);">
                        <?= h($res['lab']) ?> — PC <?= (int)$res['computer'] ?>
                      </div>
                      <div style="font-size:0.78rem; color:var(--text-muted); margin-top:0.15rem; display:flex; gap:0.75rem; flex-wrap:wrap;">
                        <span>🕐 <?= h($slotStr) ?></span>
                        <span>📌 <?= h($res['purpose']) ?></span>
                      </div>
                    </div>

                    <!-- Status badge -->
                    <span style="background:<?= $badgeBg ?>; color:<?= $badgeColor ?>;
                                 border-radius:99px; padding:0.2rem 0.7rem;
                                 font-size:0.76rem; font-weight:700; white-space:nowrap; flex-shrink:0;">
                      <?= $badgeLabel ?>
                    </span>

                    <!-- Cancel button (pending only) -->
                    <?php if ($isPending): ?>
                      <form method="POST" onsubmit="return confirm('Cancel this reservation?')">
                        <input type="hidden" name="action"         value="cancel_reservation"/>
                        <input type="hidden" name="reservation_id" value="<?= h($res['id']) ?>"/>
                        <button type="submit"
                                style="padding:0.35rem 0.85rem; background:#fee2e2; color:#991b1b;
                                       border:1.5px solid #fca5a5; border-radius:7px; font-size:0.8rem;
                                       font-weight:700; cursor:pointer; white-space:nowrap;">
                          ✕ Cancel
                        </button>
                      </form>
                    <?php endif; ?>

                  </div>
                  <?php endforeach; ?>
                </div>
              <?php endif; ?>
            </div>

          </div><!-- /left column -->

          <!-- RIGHT: Lab Software panel (synced to selected lab) -->
          <div style="position:sticky; top:1rem;">
            <div style="background:#f8fafc; border:1.5px solid var(--border); border-radius:12px; overflow:hidden;">
              <!-- Header -->
              <div style="background:var(--navy); color:#fff; padding:0.85rem 1rem; display:flex; align-items:center; gap:0.5rem;">
                <span style="font-size:1rem;">💾</span>
                <span style="font-weight:700; font-size:0.9rem;">Available Software</span>
                <span style="margin-left:auto; background:rgba(255,255,255,0.2); border-radius:99px; padding:0.15rem 0.55rem; font-size:0.75rem; font-weight:600;">
                  <?= h($selectedLab) ?>
                </span>
              </div>

              <!-- Software list body -->
              <div style="max-height:480px; overflow-y:auto; padding:0.75rem;">
                <?php
                  $swList = $labSoftwareForStudent[$selectedLabKey] ?? [];
                  $byCategory = [];
                  foreach ($swList as $sw) {
                      $cat = $sw['category'] ?: 'Uncategorized';
                      $byCategory[$cat][] = $sw;
                  }
                  ksort($byCategory);
                ?>
                <?php if (empty($swList)): ?>
                  <div style="text-align:center; padding:2rem 1rem; color:var(--text-muted);">
                    <div style="font-size:2rem; margin-bottom:0.5rem;">📭</div>
                    <p style="margin:0; font-size:0.85rem; font-weight:600;">No software listed</p>
                    <p style="margin:0.3rem 0 0 0; font-size:0.8rem;">Contact the lab admin for details.</p>
                  </div>
                <?php else: ?>
                  <div style="font-size:0.78rem; color:var(--text-muted); margin-bottom:0.6rem; display:flex; align-items:center; gap:0.4rem;">
                    <span style="background:#dbeafe; color:#1e40af; border-radius:99px; padding:0.15rem 0.6rem; font-weight:600;"><?= count($swList) ?> title<?= count($swList)!==1?'s':'' ?></span>
                    available in this lab
                  </div>
                  <?php foreach ($byCategory as $cat => $items): ?>
                    <div style="margin-bottom:0.9rem;">
                      <div style="font-size:0.7rem; font-weight:700; color:var(--text-muted); letter-spacing:0.07em; text-transform:uppercase; margin-bottom:0.45rem; padding-bottom:0.3rem; border-bottom:1px solid var(--border);">
                        <?= h($cat) ?>
                      </div>
                      <div style="display:flex; flex-direction:column; gap:0.4rem;">
                        <?php foreach ($items as $sw): ?>
                          <div style="background:#fff; border:1px solid var(--border); border-radius:8px; padding:0.55rem 0.7rem; display:flex; align-items:center; gap:0.6rem;">
                            <div style="width:30px; height:30px; border-radius:6px; background:linear-gradient(135deg,#1e3a5f,#3b82f6); display:flex; align-items:center; justify-content:center; font-size:0.85rem; flex-shrink:0;">💾</div>
                            <div style="flex:1; min-width:0;">
                              <div style="font-weight:700; font-size:0.82rem; color:var(--navy); white-space:nowrap; overflow:hidden; text-overflow:ellipsis;" title="<?= h($sw['name']) ?>">
                                <?= h($sw['name']) ?>
                              </div>
                              <?php if ($sw['version']): ?>
                                <span style="font-size:0.68rem; background:#e0f2fe; color:#0369a1; border-radius:99px; padding:0.05rem 0.4rem; font-weight:600;">v<?= h($sw['version']) ?></span>
                              <?php endif; ?>
                              <?php if ($sw['description']): ?>
                                <div style="font-size:0.74rem; color:var(--text-muted); margin-top:0.15rem; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;" title="<?= h($sw['description']) ?>"><?= h($sw['description']) ?></div>
                              <?php endif; ?>
                            </div>
                          </div>
                        <?php endforeach; ?>
                      </div>
                    </div>
                  <?php endforeach; ?>
                <?php endif; ?>
              </div>
            </div>
          </div>

        </div><!-- /grid -->
      </section>

      <!-- ═══════════════════════════════════════════════════════════ -->
      <!-- TAB: FEEDBACK                                               -->
      <!-- ═══════════════════════════════════════════════════════════ -->
      <section id="tab-feedback" class="dash-tab">
        <h3 class="section-heading">Share Your Feedback</h3>
        <div style="max-width:600px;">
          <div class="info-card" style="background:#fff; border:1.5px solid var(--border); border-radius:12px; padding:1.5rem;">
            <form method="POST">
              <input type="hidden" name="action" value="submit_feedback"/>
              <div style="margin-bottom:1.5rem;">
                <label style="font-weight:600; display:block; margin-bottom:0.8rem;">Rate Your Experience (Stars)</label>
                <div style="display:flex; gap:0.5rem; font-size:2rem;">
                  <button type="button" class="star-btn" data-rating="1" onclick="setRating(1)" style="background:none; border:none; cursor:pointer; color:#ddd; transition:color 0.2s;">★</button>
                  <button type="button" class="star-btn" data-rating="2" onclick="setRating(2)" style="background:none; border:none; cursor:pointer; color:#ddd; transition:color 0.2s;">★</button>
                  <button type="button" class="star-btn" data-rating="3" onclick="setRating(3)" style="background:none; border:none; cursor:pointer; color:#ddd; transition:color 0.2s;">★</button>
                  <button type="button" class="star-btn" data-rating="4" onclick="setRating(4)" style="background:none; border:none; cursor:pointer; color:#ddd; transition:color 0.2s;">★</button>
                  <button type="button" class="star-btn" data-rating="5" onclick="setRating(5)" style="background:none; border:none; cursor:pointer; color:#ddd; transition:color 0.2s;">★</button>
                </div>
                <input type="hidden" name="rating" id="feedback-rating" value="0"/>
              </div>
              <div style="margin-bottom:1.5rem;">
                <label style="font-weight:600; display:block; margin-bottom:0.5rem;">Comment</label>
                <textarea name="comment" id="feedback-comment" placeholder="Please share your feedback about your experience..." required style="width:100%; padding:0.8rem; border:1.5px solid var(--border); border-radius:8px; font-family:inherit; min-height:120px; resize:vertical;"></textarea>
                <div style="font-size:0.85rem; color:var(--text-muted); margin-top:0.3rem;">Minimum 5 characters required</div>
              </div>
              <button type="submit" class="btn-sm btn-green" style="width:100%; padding:0.7rem;">Submit Feedback</button>
            </form>
          </div>
        </div>
      </section>

      <!-- ═══════════════════════════════════════════════════════════ -->
      <!-- TAB: HISTORY                                                -->
      <!-- ═══════════════════════════════════════════════════════════ -->
      <section id="tab-history" class="dash-tab">
        <h3 class="section-heading">Sit-in History</h3>
        <div class="table-wrap">
          <?php if (empty($history)): ?>
            <p class="empty-msg">No sit-in history yet.</p>
          <?php else: ?>
            <table class="data-table">
              <thead>
                <tr>
                  <th>Date</th>
                  <th>Time In</th>
                  <th>Time Out</th>
                  <th>Purpose</th>
                  <th>Lab</th>
                  <th>Computer</th>
                  <th>Status</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($history as $log): ?>
                  <tr>
                    <td><?= date('M j, Y', strtotime($log['time_in'])) ?></td>
                    <td><?= date('g:i A', strtotime($log['time_in'])) ?></td>
                    <td><?= $log['time_out'] ? date('g:i A', strtotime($log['time_out'])) : '—' ?></td>
                    <td><?= h($log['purpose'] ?? '—') ?></td>
                    <td><?= h($log['lab']     ?? '—') ?></td>
                    <td><?= $log['computer'] ? (int)$log['computer'] : '—' ?></td>
                    <td>
                      <span class="status-badge <?= $log['time_out'] ? 'done' : 'active' ?>">
                        <?= $log['time_out'] ? 'Done' : 'Active' ?>
                      </span>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          <?php endif; ?>
        </div>
      </section>

      <!-- ═══════════════════════════════════════════════════════════ -->
      <!-- TAB: SITIN SUMMARY                                          -->
      <!-- ═══════════════════════════════════════════════════════════ -->
      <section id="tab-sitin-summary" class="dash-tab">
        <h3 class="section-heading">📊 User Sitin Summary</h3>
        <div style="max-width:560px;">
          <div class="info-card" style="background:#fff; border:1.5px solid var(--border); border-radius:12px; overflow:hidden;">
            <table style="width:100%; border-collapse:collapse; font-size:0.95rem;">
              <thead>
                <tr style="background:var(--navy); color:#fff;">
                  <th style="padding:0.85rem 1.2rem; text-align:left; font-weight:600; letter-spacing:0.03em;">Metric</th>
                  <th style="padding:0.85rem 1.2rem; text-align:right; font-weight:600; letter-spacing:0.03em;">Value</th>
                </tr>
              </thead>
              <tbody>
                <tr style="border-bottom:1px solid var(--border);">
                  <td style="padding:0.85rem 1.2rem; color:var(--text-dark);">
                    <span style="margin-right:0.5rem;">⏱️</span> Total Sitin Hours
                  </td>
                  <td style="padding:0.85rem 1.2rem; text-align:right; font-weight:700; color:var(--navy);">
                    <?= number_format((float)$sitin_summary['total_hours'], 2) ?> hr<?= $sitin_summary['total_hours'] != 1 ? 's' : '' ?>
                  </td>
                </tr>
                <tr style="border-bottom:1px solid var(--border); background:var(--bg);">
                  <td style="padding:0.85rem 1.2rem; color:var(--text-dark);">
                    <span style="margin-right:0.5rem;">🔢</span> Number of Sessions
                  </td>
                  <td style="padding:0.85rem 1.2rem; text-align:right; font-weight:700; color:var(--navy);">
                    <?= (int)$sitin_summary['total_sessions'] ?>
                  </td>
                </tr>
                <tr style="border-bottom:1px solid var(--border);">
                  <td style="padding:0.85rem 1.2rem; color:var(--text-dark);">
                    <span style="margin-right:0.5rem;">📈</span> Average Session Duration
                  </td>
                  <td style="padding:0.85rem 1.2rem; text-align:right; font-weight:700; color:var(--navy);">
                    <?= number_format((float)$sitin_summary['avg_duration'], 2) ?> hr<?= $sitin_summary['avg_duration'] != 1 ? 's' : '' ?>
                  </td>
                </tr>
                <tr>
                  <td style="padding:0.85rem 1.2rem; color:var(--text-dark);">
                    <span style="margin-right:0.5rem;">🏆</span> Longest Session
                  </td>
                  <td style="padding:0.85rem 1.2rem; text-align:right; font-weight:700; color:var(--navy);">
                    <?= number_format((float)$sitin_summary['longest_session'], 2) ?> hr<?= $sitin_summary['longest_session'] != 1 ? 's' : '' ?>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
          <?php if ((int)$sitin_summary['total_sessions'] === 0): ?>
            <p style="margin-top:1rem; color:var(--text-muted); font-size:0.9rem; text-align:center;">No completed sit-in sessions recorded yet.</p>
          <?php endif; ?>
        </div>
      </section>

      <!-- ══ TAB: NOTIFICATIONS ══════════════════════════════════════════════ -->
      <section id="tab-notifications" class="dash-tab">
        <div style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:0.75rem; margin-bottom:1.2rem;">
          <h3 style="margin:0; font-size:1.05rem; font-weight:700; color:var(--navy); display:flex; align-items:center; gap:0.5rem;">
            🔔 Notifications
            <?php if ($unreadCount > 0): ?>
              <span style="background:#e53e3e; color:#fff; border-radius:99px; font-size:0.72rem; font-weight:700; padding:0.15rem 0.5rem;"><?= $unreadCount ?> unread</span>
            <?php endif; ?>
          </h3>
          <?php if (!empty($notifications)): ?>
            <div style="display:flex; gap:0.5rem; flex-wrap:wrap;">
              <form method="POST" style="display:inline;">
                <input type="hidden" name="action" value="notif_read_all"/>
                <button type="submit" style="padding:0.35rem 0.85rem; border:1.5px solid var(--border); border-radius:7px; background:#fff; font-size:0.78rem; font-weight:600; cursor:pointer; color:var(--navy);">✓ Mark all read</button>
              </form>
              <form method="POST" style="display:inline;" onsubmit="return confirm('Delete all notifications?')">
                <input type="hidden" name="action" value="notif_delete_all"/>
                <button type="submit" style="padding:0.35rem 0.85rem; border:1.5px solid #fca5a5; border-radius:7px; background:#fee2e2; font-size:0.78rem; font-weight:600; cursor:pointer; color:#991b1b;">🗑 Delete all</button>
              </form>
            </div>
          <?php endif; ?>
        </div>

        <?php if (empty($notifications)): ?>
          <div style="text-align:center; padding:3rem 1rem; background:#f8fafc; border:1.5px dashed var(--border); border-radius:14px;">
            <div style="font-size:2.5rem; margin-bottom:0.75rem; opacity:0.4;">🔔</div>
            <p style="color:var(--text-muted); font-size:0.92rem; margin:0;">No notifications yet.</p>
          </div>
        <?php else: ?>
          <div style="display:flex; flex-direction:column; gap:0.6rem;">
            <?php foreach ($notifications as $notif):
              $isRead  = (int)$notif['is_read'];
              $tz      = new DateTimeZone('Asia/Manila');
              $dt      = new DateTime($notif['created_at'], $tz); $dt->setTimezone($tz);

              // Icon & accent color per type
              $typeIcon  = match($notif['type']) {
                'reward'       => (str_contains($notif['title'],'Deduct') ? '🔻' : '🏅'),
                'computer'     => (str_contains($notif['title'],'Maintenance') ? '🔧' : '⛔'),
                'announcement' => '📢',
                default        => '🔔',
              };
              $accentColor = match($notif['type']) {
                'reward'       => (str_contains($notif['title'],'Deduct') ? '#f44336' : '#f59e0b'),
                'computer'     => '#6b7280',
                'announcement' => '#3b82f6',
                default        => 'var(--navy)',
              };
            ?>
              <div style="display:flex; align-items:flex-start; gap:0.85rem;
                          background:<?= $isRead ? '#f8fafc' : '#fff' ?>;
                          border:1.5px solid <?= $isRead ? 'var(--border)' : $accentColor ?>;
                          border-left:4px solid <?= $accentColor ?>;
                          border-radius:11px; padding:0.85rem 1rem;
                          opacity:<?= $isRead ? '0.78' : '1' ?>;">

                <!-- Icon -->
                <div style="font-size:1.4rem; flex-shrink:0; margin-top:0.1rem; width:32px; text-align:center;"><?= $typeIcon ?></div>

                <!-- Content -->
                <div style="flex:1; min-width:0;">
                  <div style="font-weight:<?= $isRead ? '600' : '700' ?>; font-size:0.88rem; color:var(--navy); display:flex; align-items:center; gap:0.4rem;">
                    <?= h($notif['title']) ?>
                    <?php if (!$isRead): ?>
                      <span style="width:7px; height:7px; border-radius:50%; background:#e53e3e; display:inline-block; flex-shrink:0;"></span>
                    <?php endif; ?>
                  </div>
                  <div style="font-size:0.8rem; color:var(--text-muted); margin-top:0.2rem; line-height:1.45;"><?= h($notif['body']) ?></div>
                  <div style="font-size:0.72rem; color:#9ca3af; margin-top:0.3rem;"><?= $dt->format('M j, Y · g:i A') ?></div>
                </div>

                <!-- Actions -->
                <div style="display:flex; flex-direction:column; gap:0.3rem; flex-shrink:0;">
                  <!-- Read / Unread toggle -->
                  <form method="POST">
                    <input type="hidden" name="action"   value="<?= $isRead ? 'notif_unread' : 'notif_read' ?>"/>
                    <input type="hidden" name="notif_id" value="<?= h($notif['id']) ?>"/>
                    <button type="submit" title="<?= $isRead ? 'Mark unread' : 'Mark read' ?>"
                            style="width:30px; height:30px; border-radius:7px; border:1.5px solid var(--border);
                                   background:#fff; cursor:pointer; font-size:0.8rem; display:flex; align-items:center; justify-content:center;">
                      <?= $isRead ? '📭' : '✓' ?>
                    </button>
                  </form>
                  <!-- Delete -->
                  <form method="POST">
                    <input type="hidden" name="action"   value="notif_delete"/>
                    <input type="hidden" name="notif_id" value="<?= h($notif['id']) ?>"/>
                    <button type="submit" title="Delete"
                            style="width:30px; height:30px; border-radius:7px; border:1.5px solid #fca5a5;
                                   background:#fee2e2; cursor:pointer; font-size:0.8rem; display:flex; align-items:center; justify-content:center; color:#991b1b;">
                      🗑
                    </button>
                  </form>
                </div>

              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </section>

    </main>
  </div>
</div>

<script>
// ── Tab switching ─────────────────────────────────────────────────────────────
function dashTab(name, el) {
  document.querySelectorAll('.dash-tab').forEach(t => t.classList.remove('active'));
  document.querySelectorAll('.sidebar-link:not(.logout)').forEach(l => l.classList.remove('active'));
  const tab = document.getElementById('tab-' + name);
  if (tab) tab.classList.add('active');
  if (el) el.classList.add('active');
}

function setRating(rating) {
  document.getElementById('feedback-rating').value = rating;
  document.querySelectorAll('.star-btn').forEach((btn, idx) => {
    btn.style.color = idx < rating ? '#FFD700' : '#ddd';
  });
}

document.addEventListener('DOMContentLoaded', () => {
  const params = new URLSearchParams(window.location.search);
  const tab    = params.get('tab');
  if (tab && document.getElementById('tab-btn-' + tab)) {
    dashTab(tab, document.getElementById('tab-btn-' + tab));
  } else if (params.has('lab')) {
    dashTab('reservation', document.getElementById('tab-btn-reservation'));
  } else {
    dashTab('profile', document.getElementById('tab-btn-profile'));
  }
});

function openReserveModal(lab, computer) {
  document.getElementById('reserve-lab').value      = lab;
  document.getElementById('reserve-computer').value = computer;
  document.getElementById('reserve-modal-label').textContent = lab + ' — PC ' + computer;

  // Build slot options fresh each open (so "past" slots are filtered if today)
  buildSlotOptions();
  document.getElementById('reserve-modal').style.display = 'flex';
}

function closeReserveModal() {
  document.getElementById('reserve-modal').style.display = 'none';
  // reset slot fields
  document.getElementById('slot-start').value = '';
  document.getElementById('slot-end').value   = '';
  document.getElementById('slot-summary').textContent = '';
  document.getElementById('slot-duration').textContent = '';
}

// ── Generate time slots: 7:00–20:00, every 30 min start, 1h or 1.5h ────────
function buildSlotOptions() {
  const startSel = document.getElementById('slot-start');
  const endSel   = document.getElementById('slot-end');

  // Generate all possible start times (07:00 – 18:30, every 30 min)
  const now  = new Date();
  const isToday = true; // always filter past times

  startSel.innerHTML = '<option value="">— Select start time —</option>';
  endSel.innerHTML   = '<option value="">— Select end time —</option>';

  const toMinutes = t => { const [h,m] = t.split(':').map(Number); return h*60+m; };
  const toLabel   = mins => {
    const h = Math.floor(mins/60), m = mins%60;
    const ampm = h < 12 ? 'AM' : 'PM';
    const h12  = h === 0 ? 12 : h > 12 ? h-12 : h;
    return h12 + ':' + String(m).padStart(2,'0') + ' ' + ampm;
  };
  const toVal = mins => String(Math.floor(mins/60)).padStart(2,'0') + ':' + String(mins%60).padStart(2,'0');

  const OP_START = 7  * 60; // 07:00
  const OP_END   = 20 * 60; // 20:00
  const nowMins  = now.getHours()*60 + now.getMinutes();

  for (let s = OP_START; s < OP_END - 60; s += 30) {
    // Skip past slots (if today; always show all for simplicity of reservation)
    const opt = document.createElement('option');
    opt.value       = toVal(s);
    opt.textContent = toLabel(s);
    startSel.appendChild(opt);
  }
}

function onStartChange() {
  const startSel = document.getElementById('slot-start');
  const endSel   = document.getElementById('slot-end');
  const s = startSel.value;
  endSel.innerHTML = '<option value="">— Select end time —</option>';
  document.getElementById('slot-summary').textContent  = '';
  document.getElementById('slot-duration').textContent = '';
  document.getElementById('slot-end').value = '';

  if (!s) return;
  const toMinutes = t => { const [h,m] = t.split(':').map(Number); return h*60+m; };
  const toLabel   = mins => {
    const h = Math.floor(mins/60), m = mins%60;
    const ampm = h < 12 ? 'AM' : 'PM';
    const h12  = h === 0 ? 12 : h > 12 ? h-12 : h;
    return h12 + ':' + String(m).padStart(2,'0') + ' ' + ampm;
  };
  const toVal = mins => String(Math.floor(mins/60)).padStart(2,'0') + ':' + String(mins%60).padStart(2,'0');
  const OP_END = 20 * 60;
  const sMin   = toMinutes(s);

  // Only allow end times that are exactly +60 or +90 minutes
  [60, 90].forEach(dur => {
    const e = sMin + dur;
    if (e <= OP_END) {
      const opt = document.createElement('option');
      opt.value       = toVal(e);
      opt.textContent = toLabel(e) + ' (' + (dur===60?'1 hour':'1½ hours') + ')';
      endSel.appendChild(opt);
    }
  });
}

function onEndChange() {
  const s = document.getElementById('slot-start').value;
  const e = document.getElementById('slot-end').value;
  const summary  = document.getElementById('slot-summary');
  const duration = document.getElementById('slot-duration');
  if (!s || !e) { summary.textContent = ''; duration.textContent = ''; return; }

  const toLabel = mins => {
    const h = Math.floor(mins/60), m = mins%60;
    const ampm = h < 12 ? 'AM' : 'PM';
    const h12  = h === 0 ? 12 : h > 12 ? h-12 : h;
    return h12 + ':' + String(m).padStart(2,'0') + ' ' + ampm;
  };
  const toMinutes = t => { const [h,m] = t.split(':').map(Number); return h*60+m; };
  const dur = toMinutes(e) - toMinutes(s);
  summary.textContent  = toLabel(toMinutes(s)) + ' – ' + toLabel(toMinutes(e));
  duration.textContent = dur === 60 ? '1 hour' : '1 hour 30 minutes';
}
</script>

<!-- ══ RESERVE MODAL ════════════════════════════════════════════════════════ -->
<div id="reserve-modal" style="display:none; position:fixed; inset:0; background:rgba(10,18,50,0.55);
     z-index:1000; align-items:center; justify-content:center; padding:1rem;">
  <div style="background:#fff; width:100%; max-width:440px; border-radius:14px;
              box-shadow:0 20px 60px rgba(0,0,0,0.25); overflow:hidden;">

    <!-- Header -->
    <div style="background:var(--navy); padding:1.1rem 1.4rem; display:flex; align-items:center; justify-content:space-between;">
      <div>
        <div style="color:#fff; font-size:1.05rem; font-weight:700;">🖥️ Reserve Computer</div>
        <div id="reserve-modal-label" style="color:rgba(255,255,255,0.7); font-size:0.82rem; margin-top:2px;"></div>
      </div>
      <button onclick="closeReserveModal()" style="background:rgba(255,255,255,0.15); border:none; color:#fff;
              width:30px; height:30px; border-radius:50%; font-size:1rem; cursor:pointer; display:flex; align-items:center; justify-content:center;">✕</button>
    </div>

    <!-- Body -->
    <div style="padding:1.4rem;">
      <form method="POST">
        <input type="hidden" name="action"   value="reserve_computer"/>
        <input type="hidden" name="lab"      id="reserve-lab"/>
        <input type="hidden" name="computer" id="reserve-computer"/>
        <input type="hidden" name="slot_start" id="slot-start"/>
        <input type="hidden" name="slot_end"   id="slot-end"/>

        <!-- Student info -->
        <div style="display:grid; grid-template-columns:1fr 1fr; gap:0.7rem; margin-bottom:1rem;">
          <div>
            <label style="font-size:0.75rem; font-weight:600; color:var(--text-muted); display:block; margin-bottom:0.25rem;">ID Number</label>
            <input type="text" value="<?= h($student['id']) ?>" readonly
                   style="width:100%; padding:0.5rem 0.7rem; border:1.5px solid var(--border); border-radius:7px; background:#f8fafc; font-size:0.85rem; box-sizing:border-box;"/>
          </div>
          <div>
            <label style="font-size:0.75rem; font-weight:600; color:var(--text-muted); display:block; margin-bottom:0.25rem;">Sessions Left</label>
            <input type="text" value="<?= (int)$student['remaining_sessions'] ?>" readonly
                   style="width:100%; padding:0.5rem 0.7rem; border:1.5px solid var(--border); border-radius:7px; background:#f8fafc; font-size:0.85rem; box-sizing:border-box;"/>
          </div>
        </div>

        <div style="margin-bottom:1rem;">
          <label style="font-size:0.75rem; font-weight:600; color:var(--text-muted); display:block; margin-bottom:0.25rem;">Full Name</label>
          <input type="text" value="<?= h($student['firstname'].' '.$student['lastname']) ?>" readonly
                 style="width:100%; padding:0.5rem 0.7rem; border:1.5px solid var(--border); border-radius:7px; background:#f8fafc; font-size:0.85rem; box-sizing:border-box;"/>
        </div>

        <!-- Purpose -->
        <div style="margin-bottom:1rem;">
          <label style="font-size:0.75rem; font-weight:600; color:var(--text-muted); display:block; margin-bottom:0.25rem;">Purpose <span style="color:#e53e3e;">*</span></label>
          <select name="purpose" required
                  style="width:100%; padding:0.55rem 0.7rem; border:1.5px solid var(--border); border-radius:7px; font-size:0.88rem; background:#fff; box-sizing:border-box;">
            <option value="">Select Purpose</option>
            <option value="C#">C#</option>
            <option value="C">C</option>
            <option value="Java">Java</option>
            <option value="ASP.Net">ASP.Net</option>
            <option value="PHP">PHP</option>
            <option value="Research">Research</option>
            <option value="Other">Other</option>
          </select>
        </div>

        <!-- Time Slot -->
        <div style="margin-bottom:0.5rem;">
          <label style="font-size:0.75rem; font-weight:600; color:var(--text-muted); display:block; margin-bottom:0.5rem;">
            Time Slot <span style="color:#e53e3e;">*</span>
            <span style="font-weight:400; color:#9ca3af;">(min 1 hour · max 1½ hours)</span>
          </label>
          <div style="display:grid; grid-template-columns:1fr 1fr; gap:0.6rem;">
            <div>
              <label style="font-size:0.72rem; color:#9ca3af; display:block; margin-bottom:0.2rem;">Start Time</label>
              <select id="slot-start-vis" onchange="
                    document.getElementById('slot-start').value = this.value;
                    onStartChange();
                  "
                  style="width:100%; padding:0.55rem 0.6rem; border:1.5px solid var(--border); border-radius:7px; font-size:0.84rem; background:#fff; box-sizing:border-box;">
              </select>
            </div>
            <div>
              <label style="font-size:0.72rem; color:#9ca3af; display:block; margin-bottom:0.2rem;">End Time</label>
              <select id="slot-end-vis" onchange="
                    document.getElementById('slot-end').value = this.value;
                    onEndChange();
                  "
                  style="width:100%; padding:0.55rem 0.6rem; border:1.5px solid var(--border); border-radius:7px; font-size:0.84rem; background:#fff; box-sizing:border-box;">
                <option value="">— pick start first —</option>
              </select>
            </div>
          </div>
        </div>

        <!-- Summary pill -->
        <div id="slot-pill" style="min-height:2.2rem; margin-bottom:1.1rem;">
          <div style="background:#eef2ff; border:1.5px solid #c7d2fe; border-radius:8px; padding:0.45rem 0.9rem;
                      font-size:0.83rem; color:var(--navy); display:flex; justify-content:space-between; align-items:center;">
            <span id="slot-summary" style="font-weight:600;">No slot selected</span>
            <span id="slot-duration" style="color:#6b7280; font-size:0.78rem;"></span>
          </div>
        </div>

        <!-- Actions -->
        <div style="display:flex; gap:0.75rem; justify-content:flex-end;">
          <button type="button" onclick="closeReserveModal()"
                  style="padding:0.55rem 1.2rem; border-radius:8px; border:1.5px solid var(--border);
                         background:#fff; color:var(--text-muted); font-size:0.88rem; cursor:pointer; font-weight:600;">
            Cancel
          </button>
          <button type="submit"
                  style="padding:0.55rem 1.4rem; border-radius:8px; border:none;
                         background:var(--navy); color:#fff; font-size:0.88rem; cursor:pointer; font-weight:700;">
            Confirm Reservation
          </button>
        </div>
      </form>
    </div>
  </div>
</div>

<script>
// Wire the visible selects to the slot builder on page load too
document.addEventListener('DOMContentLoaded', () => {
  // Pre-populate start select so it's ready
  const startVis = document.getElementById('slot-start-vis');
  if (!startVis) return;
  const toVal   = m => String(Math.floor(m/60)).padStart(2,'0')+':'+String(m%60).padStart(2,'0');
  const toLabel = m => {
    const h=Math.floor(m/60),mn=m%60,ap=h<12?'AM':'PM',h12=h===0?12:h>12?h-12:h;
    return h12+':'+String(mn).padStart(2,'0')+' '+ap;
  };
  startVis.innerHTML = '<option value="">— Select start time —</option>';
  for (let s = 420; s < 1140; s += 30) {
    const o = document.createElement('option');
    o.value = toVal(s); o.textContent = toLabel(s);
    startVis.appendChild(o);
  }
});

// Override onStartChange to also populate the visible end select
const _origOnStartChange = onStartChange;
function onStartChange() {
  const startVis = document.getElementById('slot-start-vis');
  const endVis   = document.getElementById('slot-end-vis');
  const s = startVis.value;
  document.getElementById('slot-start').value = s;
  endVis.innerHTML = '<option value="">— Select end time —</option>';
  document.getElementById('slot-end').value   = '';
  document.getElementById('slot-summary').textContent  = 'No slot selected';
  document.getElementById('slot-duration').textContent = '';
  if (!s) return;
  const toMinutes = t => { const [h,m]=t.split(':').map(Number); return h*60+m; };
  const toVal = m => String(Math.floor(m/60)).padStart(2,'0')+':'+String(m%60).padStart(2,'0');
  const toLabel = m => {
    const h=Math.floor(m/60),mn=m%60,ap=h<12?'AM':'PM',h12=h===0?12:h>12?h-12:h;
    return h12+':'+String(mn).padStart(2,'0')+' '+ap;
  };
  const sMin = toMinutes(s);
  [60, 90].forEach(dur => {
    const e = sMin + dur;
    if (e <= 1200) {
      const o = document.createElement('option');
      o.value = toVal(e);
      o.textContent = toLabel(e) + (dur===60?' (1 hour)':' (1½ hours)');
      endVis.appendChild(o);
    }
  });
}
function onEndChange() {
  const s = document.getElementById('slot-start-vis').value;
  const e = document.getElementById('slot-end-vis').value;
  document.getElementById('slot-end').value = e;
  const summary  = document.getElementById('slot-summary');
  const duration = document.getElementById('slot-duration');
  if (!s || !e) { summary.textContent = 'No slot selected'; duration.textContent = ''; return; }
  const toMinutes = t => { const [h,m]=t.split(':').map(Number); return h*60+m; };
  const toLabel = m => {
    const h=Math.floor(m/60),mn=m%60,ap=h<12?'AM':'PM',h12=h===0?12:h>12?h-12:h;
    return h12+':'+String(mn).padStart(2,'0')+' '+ap;
  };
  const dur = toMinutes(e) - toMinutes(s);
  summary.textContent  = toLabel(toMinutes(s)) + ' – ' + toLabel(toMinutes(e));
  duration.textContent = dur===60 ? '1 hour' : '1 hour 30 minutes';
}
</script>
</body>
</html>