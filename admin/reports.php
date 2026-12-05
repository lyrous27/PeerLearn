<?php
$mod_stats = [
    ['name' => 'Elementary Mathematics', 'code' => 'BUM1113', 'total' => '09', 'done' => '06', 'rate' => 66.7],
    ['name' => 'Basic Mathematics', 'code' => 'BUM1223', 'total' => '08', 'done' => '05', 'rate' => 62.5],
    ['name' => 'Physics', 'code' => 'BSP1123', 'total' => '07', 'done' => '03', 'rate' => 42.9],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PeerLearn | Reports & Analytics</title>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;700&family=Manrope:wght@700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/admin.css">

</head>
<body>
    <?php include '../includes/admin_sidebar.php'; ?>

    <div class="wrap">
        <?php include '../includes/admin_header.php'; ?>

        <main>
            <div class="title">
                <div>
                    <small class="eyebrow">ADMIN PORTAL · PERFORMANCE INTELLIGENCE</small>
                    <h1>Reports & Analytics</h1>
                    <p>Monitor system activities and analyse PeerLearn performance.</p>
                </div>
                <div class="filters" style="margin:0;">
                    <input type="date" value="2026-10-01">
                    <input type="date" value="2026-10-31">
                    <button type="button" class="btn" onclick="location.reload()">↻ Refresh Data</button>
                </div>
            </div>

            <div class="grid c4">
                <div class="card stat">
                    <i class="blue">▤</i>
                    <div><small>Total Bookings</small><strong>24</strong><small>Oct 2026 volume</small></div>
                </div>
                <div class="card stat">
                    <i class="green">✓</i>
                    <div><small>Completed Sessions</small><strong>14</strong><small>58.3% fulfilled</small></div>
                </div>
                <div class="card stat">
                    <i class="amber">✕</i>
                    <div><small>Cancelled Bookings</small><strong>02</strong><small>8.3% drop rate</small></div>
                </div>
                <div class="card stat">
                    <i class="blue">☺</i>
                    <div><small>Total Students</small><strong>128</strong><small>Current intake</small></div>
                </div>
            </div>

            <div class="grid c21">
                <section class="card">
                    <div class="card-h">
                        <div>
                            <small class="eyebrow">BOOKING ANALYTICS</small>
                            <h2>Status Distribution & Trends</h2>
                        </div>
                        <span class="tag blue">24 total bookings</span>
                    </div>

                    <div class="seg-bar">
                        <div style="width:12.5%; background:#e5a50a;"></div>
                        <div style="width:20.8%; background:#0b63d6;"></div>
                        <div style="width:58.3%; background:#12845a;"></div>
                        <div style="width:8.4%; background:#c53030;"></div>
                    </div>

                    <div class="grid c4">
                        <div class="box"><span class="tag amber">Pending</span><h2 style="margin-top:6px;">03</h2><small>12.5%</small></div>
                        <div class="box"><span class="tag blue">Confirmed</span><h2 style="margin-top:6px;">05</h2><small>20.8%</small></div>
                        <div class="box"><span class="tag green">Completed</span><h2 style="margin-top:6px;">14</h2><small>58.3%</small></div>
                        <div class="box"><span class="tag red">Cancelled</span><h2 style="margin-top:6px;">02</h2><small>8.3%</small></div>
                    </div>

                    <div class="bar-chart" style="height:120px;">
                        <div class="bar-item"><div class="bar-fill" style="height:50px;"></div><small>W1</small></div>
                        <div class="bar-item"><div class="bar-fill" style="height:80px;"></div><small>W2</small></div>
                        <div class="bar-item"><div class="bar-fill" style="height:60px;"></div><small>W3</small></div>
                        <div class="bar-item"><div class="bar-fill" style="height:95px;"></div><small>W4</small></div>
                    </div>
                </section>

                <section class="card">
                    <div class="card-h">
                        <div>
                            <small class="eyebrow">ATTENDANCE ANALYTICS</small>
                            <h2>Check-in & Verification</h2>
                        </div>
                    </div>

                    <div class="grid c3">
                        <div class="box"><small>Check-ins</small><h2>16</h2></div>
                        <div class="box"><small>Completed</small><h2 style="color:#12845a;">12</h2></div>
                        <div class="box"><small>Incomplete</small><h2 style="color:#a56a00;">02</h2></div>
                    </div>

                    <div style="display:flex; justify-content:space-between; align-items:baseline; margin:12px 0 6px;">
                        <strong style="font-size:24px; color:#12845a;">85.7%</strong>
                        <small>Verification Rate (12 of 14 verified)</small>
                    </div>
                    <div class="prog-track" style="width:100%; height:9px; margin-bottom:12px;">
                        <div class="prog-fill" style="width:85.7%;"></div>
                    </div>

                    <ul class="list">
                        <li><small>• Two incomplete records require administrator review.</small></li>
                        <li><small>• QR check-in timestamp verifications are aligned.</small></li>
                        <li><small>• Single-tutor attendance is 100% compliant.</small></li>
                    </ul>
                </section>
            </div>

            <div class="grid c21">
                <section class="card">
                    <div class="card-h">
                        <div>
                            <small class="eyebrow">MODULE PERFORMANCE</small>
                            <h2>Subject Statistics</h2>
                        </div>
                        <span class="tag blue">3 foundation modules</span>
                    </div>

                    <div class="scroll">
                        <table>
                            <thead>
                                <tr>
                                    <th>Subject Name</th>
                                    <th>Total Bookings</th>
                                    <th>Completed Sessions</th>
                                    <th>Completion Rate</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($mod_stats as $m): ?>
                                <tr>
                                    <td><b><?= $m['name'] ?></b><br><small><?= $m['code'] ?></small></td>
                                    <td><?= $m['total'] ?></td>
                                    <td><?= $m['done'] ?></td>
                                    <td>
                                        <div class="prog-track"><div class="prog-fill" style="width:<?= $m['rate'] ?>%;"></div></div>
                                        <b><?= $m['rate'] ?>%</b>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                                <tr class="sel">
                                    <td><b>Aggregate Total</b></td>
                                    <td><b>24</b></td>
                                    <td><b>14</b></td>
                                    <td><b>58.3%</b></td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section>

                <section class="card">
                    <div class="card-h">
                        <div>
                            <small class="eyebrow">REPORT CENTRE</small>
                            <h2>Generate Report</h2>
                        </div>
                    </div>

                    <div class="grid c2">
                        <label>Start Date<input type="date" value="2026-10-01"></label>
                        <label>End Date<input type="date" value="2026-10-31"></label>
                    </div>

                    <label>
                        Report Category
                        <select>
                            <option>Complete performance report</option>
                            <option>Attendance & Check-in audit</option>
                            <option>Subject booking summary</option>
                        </select>
                    </label>

                    <div class="grid c2" style="margin-top:14px;">
                        <button type="button" class="btn" onclick="window.print()">Generate Report</button>
                        <button type="button" class="btn ghost" onclick="exportCSV()">⬇ Export (CSV)</button>
                    </div>
                </section>
            </div>

            <footer>© 2026 PeerLearn · Universiti Malaysia Pahang Al-Sultan Abdullah (UMPSA)</footer>
        </main>
    </div>

    <script>
        function exportCSV() {
            const rows = [
                ["Subject Code", "Subject Name", "Total Bookings", "Completed Sessions", "Completion Rate"],
                ["BUM1113", "Elementary Mathematics", "9", "6", "66.7%"],
                ["BUM1223", "Basic Mathematics", "8", "5", "62.5%"],
                ["BSP1123", "Physics", "7", "3", "42.9%"]
            ];
            const csv = "data:text/csv;charset=utf-8," + rows.map(e => e.join(",")).join("\n");
            const a = document.createElement("a");
            a.href = encodeURI(csv);
            a.download = "PeerLearn_Admin_Report.csv";
            document.body.appendChild(a);
            a.click();
            document.body.removeChild(a);
        }
    </script>
        <script src="../assets/js/admin.js"></script>
</body>
</html>