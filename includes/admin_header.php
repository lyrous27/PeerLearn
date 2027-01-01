<header class="top">
    <button class="menu" type="button" aria-label="Menu" onclick="document.querySelector('.side').classList.toggle('open')">☰</button>
    <div class="top-right" style="position:relative;display:flex;align-items:center;gap:12px;margin-left:auto;flex-shrink:0;">
        <div class="notif-wrap" style="position:relative;display:inline-flex;align-items:center;">
            <button class="notif-btn" type="button" aria-label="Notifications" onclick="toggleAdminNotif(event)" style="position:relative;width:36px;height:36px;border-radius:10px;border:1px solid #d4deec;background:#fff;color:#14294b;font-size:15px;display:inline-flex;align-items:center;justify-content:center;padding:0;line-height:1;cursor:pointer;">
                🔔
                <span class="notif-badge" id="notifBadge" style="position:absolute;top:-5px;right:-5px;min-width:17px;height:17px;padding:0 4px;border-radius:999px;background:#dc2626;color:#fff;font-size:10px;font-weight:700;line-height:17px;text-align:center;pointer-events:none;">3</span>
            </button>
            <div class="notif-menu" id="notifMenu" hidden style="position:absolute;top:46px;right:0;width:270px;background:#fff;border:1px solid #e1e7f0;border-radius:12px;box-shadow:0 10px 28px rgba(20,41,75,0.14);z-index:30;overflow:hidden;">
                <div class="notif-head">
                    <b>Notifications</b>
                    <button type="button" class="notif-clear" onclick="clearAdminNotif()">Mark read</button>
                </div>
                <ul class="notif-list">
                    <li>
                        <b>Session completed</b>
                        <small>PL-2026-046 · Siti Sarah</small>
                    </li>
                    <li>
                        <b>Tutor approved</b>
                        <small>Muhammad Faris · PT2024-001</small>
                    </li>
                    <li>
                        <b>Booking cancelled</b>
                        <small>PL-2026-045 · Nur Izzati</small>
                    </li>
                </ul>
            </div>
        </div>
        <div class="me">
            <span class="av">AD</span>
            <div>
                <b>Administrator</b><br>
                <small>ADMIN-01 · SYSTEM ACTIVE</small>
            </div>
        </div>
    </div>
</header>
