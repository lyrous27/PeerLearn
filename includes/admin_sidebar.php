<?php $page = basename($_SERVER['PHP_SELF']); ?>
<aside class="side">
    <div class="brand">
        <img src="../assets/images/logo.jpeg" alt="PeerLearn" onerror="this.remove()">
        <b>Peer<span>Learn</span></b>
    </div>

    <small>ADMIN PORTAL</small>

    <nav>
        <a href="dashboard.php" class="<?= $page == 'dashboard.php' ? 'active' : '' ?>">
            <i aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"
                    stroke-linejoin="round" width="18" height="18">
                    <rect x="3" y="3" width="7" height="7" rx="1.5" />
                    <rect x="14" y="3" width="7" height="7" rx="1.5" />
                    <rect x="3" y="14" width="7" height="7" rx="1.5" />
                    <rect x="14" y="14" width="7" height="7" rx="1.5" />
                </svg>
            </i>Dashboard
        </a>
        <a href="users.php" class="<?= $page == 'users.php' ? 'active' : '' ?>">
            <i aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"
                    stroke-linejoin="round" width="18" height="18">
                    <path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2" />
                    <circle cx="9" cy="7" r="4" />
                </svg>
            </i>User Management
        </a>
        <a href="subjects.php" class="<?= $page == 'subjects.php' ? 'active' : '' ?>">
            <i aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"
                    stroke-linejoin="round" width="18" height="18">
                    <path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20" />
                    <path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z" />
                </svg>
            </i>Subject Management
        </a>
        <a href="reports.php" class="<?= $page == 'reports.php' ? 'active' : '' ?>">
            <i aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"
                    stroke-linejoin="round" width="18" height="18">
                    <circle cx="12" cy="12" r="9" />
                    <polyline points="6.5 13 9.5 13 11.2 9.5 13 15 14.8 12 17.5 12" />
                </svg>
            </i>Reports &amp; Analytics
        </a>
    </nav>

    <button type="button" class="help-box dark-mode-toggle" id="darkModeToggle" aria-label="Toggle dark mode">
  <span class="dark-mode-icon" id="darkModeIcon">🌙</span>
  <span class="dark-mode-text">
    <span class="dark-mode-title" id="darkModeTitle">Dark Mode</span>
    <span class="dark-mode-sub" id="darkModeSub">Switch to dark theme</span>
  </span>
  <span class="dark-mode-switch">
    <span class="dark-mode-knob"></span>
  </span>
</button>


    <a class="logout" href="../login.php">
        <i aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"
                stroke-linejoin="round" width="18" height="18">
                <path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4" />
                <polyline points="10 17 15 12 10 7" />
                <line x1="15" y1="12" x2="3" y2="12" />
            </svg>
        </i>
        <span>Log out</span>
    </a>
</aside>