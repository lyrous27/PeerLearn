<?php $page = basename($_SERVER['PHP_SELF']); ?>
<aside class="side">
    <div class="brand">
        <img src="../assets/images/logo.jpeg" alt="PeerLearn" onerror="this.remove()">
        <b>Peer<span>Learn</span></b>
    </div>

    <small>ADMIN PORTAL</small>

    <nav>
        <a href="dashboard.php" class="<?= $page == 'dashboard.php' ? 'active' : '' ?>"><i>▦</i>Dashboard</a>
        <a href="users.php" class="<?= $page == 'users.php' ? 'active' : '' ?>"><i>♙</i>User Management</a>
        <a href="subjects.php" class="<?= $page == 'subjects.php' ? 'active' : '' ?>"><i>▤</i>Subject Management</a>
        <a href="reports.php" class="<?= $page == 'reports.php' ? 'active' : '' ?>"><i>◷</i>Reports & Analytics</a>
    </nav>

    <div class="help-box">
        <b>Need help?</b><br>
        System administrator centre
    </div>

    <a class="logout" href="../login.php">⇥ Log out</a>
</aside>