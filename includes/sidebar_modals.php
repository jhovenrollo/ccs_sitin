<?php // includes/sidebar_modals.php — drop this right before </body> ?>

<!-- ══════════ ANNOUNCEMENT MODAL ══════════ -->
<div id="modal-announcement" class="smodal-overlay" onclick="closeModal('announcement')">
  <div class="smodal-box" onclick="event.stopPropagation()">
    <div class="smodal-header announcement-header">
      <span class="smodal-header-icon">📢</span>
      <h2 class="smodal-title">Announcements</h2>
      <button class="smodal-close" onclick="closeModal('announcement')" aria-label="Close">✕</button>
    </div>
    <div class="smodal-body">
      <?php 
        require_once 'auth.php';
        $db = getDB();
        $announcements = $db->query('SELECT * FROM announcements ORDER BY posted_at DESC')->fetchAll();
      ?>
      <?php if (empty($announcements)): ?>
        <div class="no-announcement">
          <span class="no-ann-icon">🔔</span>
          <p>No Announcement</p>
          <span class="no-ann-sub">Check back later for updates from the lab administrator.</span>
        </div>
      <?php else: ?>
        <div style="max-height:65vh; overflow-y:auto;">
          <?php foreach ($announcements as $ann): ?>
            <div style="background:var(--bg); border-left:3px solid var(--navy); padding:1rem; margin-bottom:1rem; border-radius:6px;">
              <div style="font-weight:700; color:var(--navy); font-size:1rem; margin-bottom:0.3rem;"><?= h($ann['title']) ?></div>
              <div style="color:var(--text-muted); font-size:0.8rem; margin-bottom:0.6rem;"><?= date('F j, Y g:i A', strtotime($ann['posted_at'])) ?></div>
              <div style="color:var(--text-dark); font-size:0.9rem; line-height:1.6;"><?= nl2br(h($ann['content'])) ?></div>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>
</div>

<!-- ══════════ RULES & REGULATIONS MODAL ══════════ -->
<div id="modal-rules" class="smodal-overlay" onclick="closeModal('rules')">
  <div class="smodal-box smodal-box--wide" onclick="event.stopPropagation()">
    <div class="smodal-header rules-header">
      <span class="smodal-header-icon">📜</span>
      <h2 class="smodal-title">Rules and Regulations</h2>
      <button class="smodal-close" onclick="closeModal('rules')" aria-label="Close">✕</button>
    </div>
    <div class="smodal-body smodal-body--scroll">

      <div class="rules-section">
        <h3 class="rules-main-title">Key Laboratory Rules and Regulations</h3>

        <div class="rules-block">
          <div class="rules-block-label">
            <span class="rules-icon">🪪</span> Access &amp; Conduct
          </div>
          <p>Students must present their validated ID. Proper decorum is required; no shouting, running, or loitering.</p>
        </div>

        <div class="rules-block">
          <div class="rules-block-label">
            <span class="rules-icon">🎓</span> Allowed Activities
          </div>
          <p>Computer labs are strictly for academic purposes, such as programming, research, and authorized class activities.</p>
        </div>

        <div class="rules-block">
          <div class="rules-block-label">
            <span class="rules-icon">🚫</span> Prohibited Items / Actions
          </div>
          <ul class="rules-list">
            <li>No food, drinks, or smoking allowed inside.</li>
            <li>No gaming, social media browsing, or accessing pornography.</li>
            <li>No installing, updating, or deleting any software/programs.</li>
            <li>No swapping of computer parts (keyboards, mouse).</li>
          </ul>
        </div>

        <div class="rules-block">
          <div class="rules-block-label">
            <span class="rules-icon">🖥️</span> System Integrity
          </div>
          <p>Students are responsible for their assigned terminal. Do not alter desktop settings, configuration, or system files.</p>
        </div>

        <div class="rules-block">
          <div class="rules-block-label">
            <span class="rules-icon">🔐</span> Log-on / Log-off
          </div>
          <p>Users must log in and log out upon entering and leaving.</p>
        </div>

        <div class="rules-block rules-block--warning">
          <div class="rules-block-label">
            <span class="rules-icon">⚖️</span> Discipline
          </div>
          <p>Violations may lead to the suspension of lab privileges or, in cases of vandalism/data damage, legal action.</p>
        </div>
      </div>

      <div class="rules-divider"></div>

      <div class="rules-section">
        <h3 class="rules-main-title">Safety and Security</h3>

        <div class="rules-block">
          <div class="rules-block-label">
            <span class="rules-icon">👜</span> Personal Belongings
          </div>
          <p>Students are responsible for their personal belongings (cellphones, wallets).</p>
        </div>

        <div class="rules-block">
          <div class="rules-block-label">
            <span class="rules-icon">🛠️</span> Hardware / Software Issues
          </div>
          <p>Any malfunctioning hardware or software should be reported immediately to the instructor or laboratory technician.</p>
        </div>

        <div class="rules-block">
          <div class="rules-block-label">
            <span class="rules-icon">⏻</span> Shutdown Procedure
          </div>
          <p>Proper shutdown procedures (closing applications, shutting down computer, turning off AVR/UPS) must be followed before leaving.</p>
        </div>
      </div>

    </div><!-- /.smodal-body -->
  </div>
</div>

<!-- ══════════ MODAL STYLES ══════════ -->
<style>
/* Overlay */
.smodal-overlay {
  display: none;
  position: fixed;
  inset: 0;
  background: rgba(10, 18, 50, 0.62);
  backdrop-filter: blur(3px);
  z-index: 1000;
  align-items: center;
  justify-content: center;
  padding: 1.5rem;
  animation: smodal-fade-in 0.22s ease;
}
.smodal-overlay.open { display: flex; }

@keyframes smodal-fade-in {
  from { opacity: 0; }
  to   { opacity: 1; }
}

/* Box */
.smodal-box {
  background: #fff;
  border-radius: 18px;
  box-shadow: 0 20px 60px rgba(10,18,50,0.28);
  width: 100%;
  max-width: 480px;
  overflow: hidden;
  animation: smodal-slide-up 0.26s cubic-bezier(.34,1.56,.64,1);
}
.smodal-box--wide { max-width: 640px; }

@keyframes smodal-slide-up {
  from { transform: translateY(32px); opacity: 0; }
  to   { transform: translateY(0);    opacity: 1; }
}

/* Header */
.smodal-header {
  display: flex;
  align-items: center;
  gap: 0.7rem;
  padding: 1.2rem 1.5rem;
  position: relative;
}
.announcement-header { background: var(--navy); }
.rules-header         { background: var(--navy); }

.smodal-header-icon { font-size: 1.4rem; flex-shrink: 0; }
.smodal-title {
  color: #fff;
  font-size: 1.1rem;
  font-weight: 700;
  margin: 0;
  flex: 1;
}
.smodal-close {
  background: rgba(255,255,255,0.15);
  border: none;
  color: #fff;
  width: 30px; height: 30px;
  border-radius: 50%;
  font-size: 0.85rem;
  cursor: pointer;
  display: flex; align-items: center; justify-content: center;
  transition: background 0.18s;
  flex-shrink: 0;
}
.smodal-close:hover { background: rgba(255,255,255,0.28); }

/* Body */
.smodal-body {
  padding: 1.8rem 1.5rem;
}
.smodal-body--scroll {
  max-height: 65vh;
  overflow-y: auto;
  scrollbar-width: thin;
  scrollbar-color: var(--border) transparent;
}
.smodal-body--scroll::-webkit-scrollbar { width: 5px; }
.smodal-body--scroll::-webkit-scrollbar-track { background: transparent; }
.smodal-body--scroll::-webkit-scrollbar-thumb { background: var(--border); border-radius: 99px; }

/* No announcement state */
.no-announcement {
  text-align: center;
  padding: 2rem 1rem;
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 0.5rem;
}
.no-ann-icon { font-size: 2.8rem; margin-bottom: 0.3rem; opacity: 0.5; }
.no-announcement p {
  font-size: 1.05rem;
  font-weight: 600;
  color: var(--text-muted);
  margin: 0;
}
.no-ann-sub {
  font-size: 0.82rem;
  color: #9ca3af;
  max-width: 260px;
  line-height: 1.5;
}

/* Rules sections */
.rules-section { margin-bottom: 0.5rem; }
.rules-main-title {
  font-size: 1rem;
  font-weight: 700;
  color: var(--navy);
  margin-bottom: 1rem;
  padding-bottom: 0.5rem;
  border-bottom: 2px solid var(--navy);
  display: flex;
  align-items: center;
  gap: 0.4rem;
}

.rules-block {
  background: var(--bg);
  border-radius: 10px;
  padding: 0.85rem 1rem;
  margin-bottom: 0.65rem;
  border-left: 3.5px solid var(--navy);
}
.rules-block--warning {
  border-left-color: #e67e22;
  background: #fff8f0;
}
.rules-block-label {
  font-size: 0.82rem;
  font-weight: 700;
  color: var(--navy);
  text-transform: uppercase;
  letter-spacing: 0.05em;
  margin-bottom: 0.4rem;
  display: flex;
  align-items: center;
  gap: 0.35rem;
}
.rules-block--warning .rules-block-label { color: #c0620a; }
.rules-icon { font-size: 1rem; }
.rules-block p {
  font-size: 0.88rem;
  color: var(--text-dark);
  margin: 0;
  line-height: 1.55;
}
.rules-list {
  margin: 0;
  padding-left: 1.3rem;
  list-style: disc;
}
.rules-list li {
  font-size: 0.88rem;
  color: var(--text-dark);
  line-height: 1.6;
  margin-bottom: 0.15rem;
}

.rules-divider {
  border: none;
  border-top: 2px dashed var(--border);
  margin: 1.2rem 0;
}

/* Sidebar link additions */
.sidebar-link.sidebar-link--announcement { color: rgba(255,255,255,0.78); }
.sidebar-link.sidebar-link--rules        { color: rgba(255,255,255,0.78); }

/* Responsive */
@media (max-width: 640px) {
  .smodal-box, .smodal-box--wide { max-width: 100%; border-radius: 14px; }
  .smodal-body--scroll { max-height: 55vh; }
}
</style>

<!-- ══════════ MODAL JS ══════════ -->
<script>
function openModal(name) {
  const el = document.getElementById('modal-' + name);
  if (el) { el.classList.add('open'); document.body.style.overflow = 'hidden'; }
}
function closeModal(name) {
  const el = document.getElementById('modal-' + name);
  if (el) { el.classList.remove('open'); document.body.style.overflow = ''; }
}
// Close on Escape key
document.addEventListener('keydown', e => {
  if (e.key === 'Escape') {
    document.querySelectorAll('.smodal-overlay.open').forEach(m => {
      m.classList.remove('open');
      document.body.style.overflow = '';
    });
  }
});
</script>
