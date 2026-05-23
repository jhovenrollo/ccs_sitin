<?php
// includes/navbar.php
$user       = getCurrentUser();
$isLoggedIn = $user !== null;
$isAdmin    = $isLoggedIn && $user['role'] === 'admin';
$isStudent  = $isLoggedIn && $user['role'] === 'student';

$avatarSrc = '';
if ($isStudent && !empty($user['profile_picture'])) {
    $avatarSrc = 'uploads/avatars/' . htmlspecialchars($user['profile_picture'], ENT_QUOTES, 'UTF-8');
}
$initials = '';
if ($isStudent) {
    $initials = mb_strtoupper(
        mb_substr($user['firstname'] ?? '', 0, 1) .
        mb_substr($user['lastname']  ?? '', 0, 1)
    );
}

// ── Leaderboard & Analytics data (login page) ────────────────────────────────
if (!$isLoggedIn) {
    $_navDb = getDB();

    $_leaderboard = $_navDb->query(
        "SELECT id, firstname, lastname, course, level, sitin_count, profile_picture
         FROM students
         ORDER BY sitin_count DESC
         LIMIT 3"
    )->fetchAll();

    $_purposeStats = $_navDb->query(
        "SELECT purpose, COUNT(*) AS total
         FROM sitin_logs
         WHERE purpose IS NOT NULL AND purpose != ''
         GROUP BY purpose
         ORDER BY total DESC"
    )->fetchAll();

    $_labStats = $_navDb->query(
        "SELECT lab, COUNT(*) AS total
         FROM sitin_logs
         WHERE lab IS NOT NULL AND lab != ''
         GROUP BY lab
         ORDER BY total DESC"
    )->fetchAll();

    $_dailyStats = $_navDb->query(
        "SELECT DATE(time_in) AS day, COUNT(*) AS total
         FROM sitin_logs
         WHERE time_in >= DATE('now', '-6 days')
         GROUP BY DATE(time_in)
         ORDER BY day ASC"
    )->fetchAll();

    $_purposeMax  = !empty($_purposeStats) ? max(array_column($_purposeStats, 'total')) : 1;
    $_labMax      = !empty($_labStats)     ? max(array_column($_labStats,     'total')) : 1;
    $_dailyMax    = !empty($_dailyStats)   ? max(array_column($_dailyStats,   'total')) : 1;
    $_medalColors = ['#FFD700', '#C0C0C0', '#CD7F32'];
    $_medalLabels = ['1st', '2nd', '3rd'];
}
?>
<nav>
  <span class="nav-brand">College of Computer Studies Sit-in Monitoring System</span>
  <ul class="nav-links">
    <?php if (!$isLoggedIn): ?>
      <li><a href="#">Home</a></li>
      <li class="nav-dropdown">
        <a href="#">Community</a>
        <div class="dropdown-menu"></div>
      </li>
      <li><a href="#">About</a></li>
      <li><a href="index.php" <?= basename($_SERVER['PHP_SELF']) === 'index.php' ? 'class="active"' : '' ?>>Login</a></li>
      <li><a href="register.php" <?= basename($_SERVER['PHP_SELF']) === 'register.php' ? 'class="active"' : '' ?>>Register</a></li>

    <?php elseif ($isAdmin): ?>
      <li><a href="admin.php">Dashboard</a></li>
      <li><a href="logout.php" class="nav-logout-link" onclick="return confirm('Are you sure you want to log out?')">Logout</a></li>

    <?php else: ?>
      <li><a href="dashboard.php">Home</a></li>
      <li>
        <a href="edit_profile.php"
           class="nav-profile-btn <?= basename($_SERVER['PHP_SELF']) === 'edit_profile.php' ? 'active' : '' ?>">
          Edit Profile
        </a>
      </li>
      <li><a href="logout.php" class="nav-logout-link" onclick="return confirm('Are you sure you want to log out?')">Logout</a></li>
    <?php endif; ?>
  </ul>
</nav>

<?php
// Capture widget HTML into $loginPageWidgets so index.php can place it
// below the login card. On all other pages this variable is simply empty.
$loginPageWidgets = '';
if (!$isLoggedIn && basename($_SERVER['PHP_SELF']) === 'index.php'):
ob_start();
?>
<!-- ════════════════════════════════════════════════════════════════════
     LEADERBOARD & ANALYTICS  — rendered below the login card in index.php
     ════════════════════════════════════════════════════════════════════ -->
<div class="home-widgets-wrap">
  <div class="home-widgets-row">

    <!-- ── LEADERBOARD ──────────────────────────────────────────────── -->
    <div class="widget-card">
      <h3 class="widget-title">🏆 Top Sit-in Leaderboard</h3>

      <?php if (empty($_leaderboard)): ?>
        <p class="widget-empty">No sit-in records yet.</p>
      <?php else: ?>
        <div class="leaderboard-list">
          <?php foreach ($_leaderboard as $i => $ldr):
            $lName    = htmlspecialchars($ldr['firstname'].' '.$ldr['lastname'], ENT_QUOTES, 'UTF-8');
            $lCourse  = htmlspecialchars($ldr['course'] ?? '', ENT_QUOTES, 'UTF-8');
            $lCount   = (int)$ldr['sitin_count'];
            $lMedal   = $_medalColors[$i];
            $lLabel   = $_medalLabels[$i];
            $lInitial = mb_strtoupper(mb_substr($ldr['firstname'],0,1).mb_substr($ldr['lastname'],0,1));
            $lAvatar  = !empty($ldr['profile_picture'])
              ? 'uploads/avatars/'.htmlspecialchars($ldr['profile_picture'],ENT_QUOTES,'UTF-8')
              : '';
          ?>
          <div class="lb-row">
            <div class="lb-medal" style="background:<?= $lMedal ?>;">
              <?php if ($i === 0): ?>🥇<?php elseif ($i === 1): ?>🥈<?php else: ?>🥉<?php endif; ?>
            </div>
            <div class="lb-avatar">
              <?php if ($lAvatar): ?>
                <img src="<?= $lAvatar ?>" alt=""/>
              <?php else: ?>
                <?= htmlspecialchars($lInitial, ENT_QUOTES, 'UTF-8') ?>
              <?php endif; ?>
            </div>
            <div class="lb-info">
              <div class="lb-name">
                <?= $lName ?>
              </div>
              <div class="lb-meta"><?= $lCourse ?> &bull; <?= $lLabel ?> place</div>
            </div>
            <div class="lb-count" style="border-color:<?= $lMedal ?>;color:<?= $i===0?'#a07600':($i===1?'#555':'#8B4513') ?>;background:<?= $lMedal ?>22;">
              <?= $lCount ?> sit-in<?= $lCount!==1?'s':'' ?>
            </div>
          </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div><!-- /.leaderboard widget-card -->

    <!-- ── ANALYTICS COLUMN ─────────────────────────────────────────── -->
    <div class="analytics-col">

      <!-- Purpose breakdown -->
      <div class="widget-card">
        <h4 class="widget-subtitle">📊 Sit-ins by Purpose</h4>
        <?php if (empty($_purposeStats)): ?>
          <p class="widget-empty">No data yet.</p>
        <?php else: ?>
          <div class="bar-list">
            <?php foreach ($_purposeStats as $ps):
              $pPct = round($ps['total'] / $_purposeMax * 100);
            ?>
            <div class="bar-item">
              <div class="bar-label">
                <span><?= htmlspecialchars($ps['purpose'],ENT_QUOTES,'UTF-8') ?></span>
                <span><?= (int)$ps['total'] ?></span>
              </div>
              <div class="bar-track"><div class="bar-fill bar-navy" style="width:<?= $pPct ?>%;"></div></div>
            </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>

      <!-- Lab breakdown -->
      <div class="widget-card">
        <h4 class="widget-subtitle">🖥️ Sit-ins by Lab</h4>
        <?php if (empty($_labStats)): ?>
          <p class="widget-empty">No data yet.</p>
        <?php else: ?>
          <?php $labPalette = ['#1a2a4a','#2e4080','#4a63b5','#6b87d4','#94a8e0','#bfcbee']; ?>
          <div class="bar-list">
            <?php foreach ($_labStats as $li => $ls):
              $lPct = round($ls['total'] / $_labMax * 100);
              $lClr = $labPalette[$li % count($labPalette)];
            ?>
            <div class="bar-item">
              <div class="bar-label">
                <span><?= htmlspecialchars($ls['lab'],ENT_QUOTES,'UTF-8') ?></span>
                <span><?= (int)$ls['total'] ?></span>
              </div>
              <div class="bar-track"><div class="bar-fill" style="width:<?= $lPct ?>%;background:<?= $lClr ?>;"></div></div>
            </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>

      <!-- Daily activity (last 7 days) -->
      <div class="widget-card">
        <h4 class="widget-subtitle">📅 Daily Activity (Last 7 Days)</h4>
        <?php if (empty($_dailyStats)): ?>
          <p class="widget-empty">No activity this week.</p>
        <?php else: ?>
          <div class="daily-chart">
            <?php foreach ($_dailyStats as $ds):
              $dH   = $_dailyMax > 0 ? max(4, round($ds['total'] / $_dailyMax * 52)) : 4;
              $dDay = date('D', strtotime($ds['day']));
            ?>
            <div class="daily-bar-col">
              <span class="daily-count"><?= (int)$ds['total'] ?></span>
              <div class="daily-bar" style="height:<?= $dH ?>px;"></div>
              <span class="daily-label"><?= $dDay ?></span>
            </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>

    </div><!-- /.analytics-col -->
  </div><!-- /.home-widgets-row -->
</div><!-- /.home-widgets-wrap -->

<style>
/* ── KEY FIX: lift above body::before overlay (z-index:0) ─────────── */
.home-widgets-wrap {
  position: relative;
  z-index: 1;
  padding: 1.5rem 1.5rem 2rem;
  max-width: 1100px;
  margin: 0 auto;
}

.home-widgets-row {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 1.5rem;
}

.widget-card {
  background: #ffffff;
  border: 1.5px solid var(--border);
  border-radius: 14px;
  padding: 1.4rem 1.5rem;
  box-shadow: 0 2px 14px rgba(0,0,0,0.09);
}
.widget-title {
  font-size: 1rem; font-weight: 700;
  color: var(--navy); margin: 0 0 1.1rem;
}
.widget-subtitle {
  font-size: 0.9rem; font-weight: 700;
  color: var(--navy); margin: 0 0 0.85rem;
}
.widget-empty { color:#888; font-size:0.88rem; text-align:center; padding:0.8rem 0; }

/* Analytics column */
.analytics-col { display:flex; flex-direction:column; gap:1rem; }

/* Leaderboard */
.leaderboard-list { display:flex; flex-direction:column; gap:0.8rem; }
.lb-row {
  display:flex; align-items:center; gap:0.8rem;
  background:var(--bg); border-radius:10px;
  padding:0.65rem 0.9rem;
  border:1.5px solid transparent;
}
.lb-row-me { background:#eef1ff; border-color:var(--navy) !important; }
.lb-medal {
  width:34px; height:34px; border-radius:50%;
  display:flex; align-items:center; justify-content:center;
  font-size:1.1rem; flex-shrink:0;
  box-shadow:0 2px 6px rgba(0,0,0,0.15);
}
.lb-avatar {
  width:38px; height:38px; border-radius:50%; overflow:hidden;
  background:var(--navy); color:#fff;
  display:flex; align-items:center; justify-content:center;
  font-size:0.85rem; font-weight:700; flex-shrink:0;
}
.lb-avatar img { width:100%; height:100%; object-fit:cover; }
.lb-info { flex:1; min-width:0; }
.lb-name {
  font-weight:600; font-size:0.9rem; color:var(--navy);
  white-space:nowrap; overflow:hidden; text-overflow:ellipsis;
}
.lb-you { font-size:0.72rem; opacity:.65; margin-left:0.3rem; }
.lb-meta { font-size:0.76rem; color:#666; margin-top:0.1rem; }
.lb-count {
  border:1.5px solid; border-radius:20px;
  padding:0.22rem 0.65rem;
  font-size:0.84rem; font-weight:700;
  white-space:nowrap; flex-shrink:0;
}

/* Bar charts */
.bar-list { display:flex; flex-direction:column; gap:0.55rem; }
.bar-label {
  display:flex; justify-content:space-between;
  font-size:0.8rem; margin-bottom:0.2rem;
  font-weight:600; color:var(--navy);
}
.bar-label span:last-child { color:#666; font-weight:400; }
.bar-track { background:#e8ecf5; border-radius:20px; height:8px; overflow:hidden; }
.bar-fill  { height:100%; border-radius:20px; transition:width .4s ease; }
.bar-navy  { background:var(--navy); }

/* Daily chart */
.daily-chart { display:flex; align-items:flex-end; gap:0.35rem; height:72px; }
.daily-bar-col { flex:1; display:flex; flex-direction:column; align-items:center; gap:0.2rem; }
.daily-count { font-size:0.65rem; color:#666; font-weight:600; }
.daily-bar { width:100%; background:var(--navy); border-radius:4px 4px 0 0; min-height:4px; }
.daily-label { font-size:0.62rem; color:#888; }

@media (max-width:700px) {
  .home-widgets-row { grid-template-columns:1fr; }
  .home-widgets-wrap { padding:1rem; }
}
</style>
<?php
$loginPageWidgets = ob_get_clean();
endif;
?>