<?php
// ─── Database Connection ───────────────────────────────────────────────────
$conn = new mysqli("localhost", "root", "", "blog_analytics_db");
if ($conn->connect_error) {
    die("<div style='font-family:sans-serif;padding:40px;text-align:center;'>
        <h2 style='color:#ef4444;'>❌ Database Connection Failed</h2>
        <p style='color:#64748b;'>" . htmlspecialchars($conn->connect_error) . "</p>
    </div>");
}

// ─── Date Filter ──────────────────────────────────────────────────────────
$default_start = date('Y-m-01');
$default_end   = date('Y-m-d');
$start_date = (isset($_GET['from_date']) && $_GET['from_date'] !== '')
    ? date('Y-m-d', strtotime($_GET['from_date'])) : $default_start;
$end_date = (isset($_GET['to_date']) && $_GET['to_date'] !== '')
    ? date('Y-m-d', strtotime($_GET['to_date'])) : $default_end;

// ─── CSV Export ───────────────────────────────────────────────────────────
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="analytics_' . $start_date . '_to_' . $end_date . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['#', 'Date', 'Visitors', 'Ad Clicks', 'Earnings (USD)', 'CTR (%)']);
    $exp_stmt = $conn->prepare("SELECT visit_date, visitors, ad_clicks, earnings FROM site_analytics WHERE visit_date BETWEEN ? AND ? ORDER BY visit_date DESC");
    $exp_stmt->bind_param("ss", $start_date, $end_date);
    $exp_stmt->execute();
    $exp_result = $exp_stmt->get_result();
    $row_num = 1;
    while ($ed = $exp_result->fetch_assoc()) {
        $ctr_row = $ed['visitors'] > 0 ? round(($ed['ad_clicks'] / $ed['visitors']) * 100, 2) : 0;
        fputcsv($out, [$row_num++, $ed['visit_date'], $ed['visitors'], $ed['ad_clicks'], number_format($ed['earnings'],2), $ctr_row . '%']);
    }
    $exp_stmt->close();
    fclose($out);
    $conn->close();
    exit;
}

// ─── Summary Totals ────────────────────────────────────────────────────────
$sum_stmt = $conn->prepare("SELECT SUM(visitors) AS tv, SUM(ad_clicks) AS tc, SUM(earnings) AS te, COUNT(*) AS days FROM site_analytics WHERE visit_date BETWEEN ? AND ?");
$sum_stmt->bind_param("ss", $start_date, $end_date);
$sum_stmt->execute();
$sum = $sum_stmt->get_result()->fetch_assoc();
$sum_stmt->close();

$total_visitors = $sum['tv']   ?? 0;
$total_clicks   = $sum['tc']   ?? 0;
$total_earnings = $sum['te']   ?? 0.00;
$total_days     = $sum['days'] ?? 1;
$ctr            = $total_visitors > 0 ? round(($total_clicks / $total_visitors) * 100, 2) : 0;
$avg_visitors   = $total_days > 0 ? round($total_visitors / $total_days) : 0;
$avg_earnings   = $total_days > 0 ? round($total_earnings / $total_days, 2) : 0;

// ─── Top & Lowest Performing Day ──────────────────────────────────────────
$top_stmt = $conn->prepare("SELECT visit_date, visitors, earnings FROM site_analytics WHERE visit_date BETWEEN ? AND ? ORDER BY visitors DESC LIMIT 1");
$top_stmt->bind_param("ss", $start_date, $end_date);
$top_stmt->execute();
$top_row = $top_stmt->get_result()->fetch_assoc();
$top_stmt->close();

$low_stmt = $conn->prepare("SELECT visit_date, visitors, earnings FROM site_analytics WHERE visit_date BETWEEN ? AND ? ORDER BY visitors ASC LIMIT 1");
$low_stmt->bind_param("ss", $start_date, $end_date);
$low_stmt->execute();
$low_row = $low_stmt->get_result()->fetch_assoc();
$low_stmt->close();

// ─── Chart Data ───────────────────────────────────────────────────────────
$chart_stmt = $conn->prepare("SELECT visit_date, visitors, ad_clicks, earnings FROM site_analytics WHERE visit_date BETWEEN ? AND ? ORDER BY visit_date ASC");
$chart_stmt->bind_param("ss", $start_date, $end_date);
$chart_stmt->execute();
$chart_result = $chart_stmt->get_result();
$chart_dates = []; $chart_visitors = []; $chart_earnings = []; $chart_clicks = [];
while ($cr = $chart_result->fetch_assoc()) {
    $chart_dates[]    = date('M j', strtotime($cr['visit_date']));
    $chart_visitors[] = (int)$cr['visitors'];
    $chart_earnings[] = (float)$cr['earnings'];
    $chart_clicks[]   = (int)$cr['ad_clicks'];
}
$chart_stmt->close();

// ─── Daily Table Rows ─────────────────────────────────────────────────────
$table_stmt = $conn->prepare("SELECT * FROM site_analytics WHERE visit_date BETWEEN ? AND ? ORDER BY visit_date DESC");
$table_stmt->bind_param("ss", $start_date, $end_date);
$table_stmt->execute();
$table_result = $table_stmt->get_result();
$table_stmt->close();
?>
<!DOCTYPE html>
<html lang="en" data-theme="light">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Web Traffic & Ad Analytics Dashboard</title>
<script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.1/chart.umd.min.js"></script>
<style>
/* ── Variables ───────────────────────────────────── */
:root {
    --bg:          #f0f2f5;
    --surface:     #ffffff;
    --surface2:    #f8fafc;
    --border:      #e2e8f0;
    --text-1:      #0f172a;
    --text-2:      #475569;
    --text-3:      #94a3b8;
    --header:      #0f172a;
    --blue:        #3b82f6;
    --blue-dim:    rgba(59,130,246,0.12);
    --green:       #10b981;
    --green-dim:   rgba(16,185,129,0.12);
    --amber:       #f59e0b;
    --amber-dim:   rgba(245,158,11,0.12);
    --purple:      #8b5cf6;
    --purple-dim:  rgba(139,92,246,0.12);
    --red:         #ef4444;
    --shadow:      0 1px 4px rgba(0,0,0,0.06), 0 4px 16px rgba(0,0,0,0.05);
    --shadow-lg:   0 8px 32px rgba(0,0,0,0.12);
    --radius:      16px;
    --radius-sm:   10px;
}
[data-theme="dark"] {
    --bg:       #080d18;
    --surface:  #0f1729;
    --surface2: #162035;
    --border:   #1e2d45;
    --text-1:   #f1f5f9;
    --text-2:   #94a3b8;
    --text-3:   #475569;
    --header:   #060b14;
    --shadow:      0 1px 4px rgba(0,0,0,0.3), 0 4px 16px rgba(0,0,0,0.25);
    --shadow-lg:   0 8px 32px rgba(0,0,0,0.5);
}

/* ── Reset ───────────────────────────────────────── */
*, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
html { scroll-behavior: smooth; }
body {
    font-family: 'Segoe UI', system-ui, -apple-system, sans-serif;
    background: var(--bg);
    color: var(--text-1);
    min-height: 100vh;
    transition: background 0.3s, color 0.3s;
}

/* ── Header ──────────────────────────────────────── */
header {
    background: var(--header);
    height: 64px;
    padding: 0 32px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    position: sticky;
    top: 0;
    z-index: 200;
    border-bottom: 1px solid rgba(255,255,255,0.05);
    box-shadow: 0 2px 24px rgba(0,0,0,0.3);
}
.brand { display:flex; align-items:center; gap:12px; }
.brand-logo {
    width:38px; height:38px; border-radius:10px;
    background: linear-gradient(135deg,#3b82f6,#8b5cf6);
    display:flex; align-items:center; justify-content:center;
    font-size:18px; flex-shrink:0;
    box-shadow: 0 0 16px rgba(139,92,246,0.4);
}
.brand-title { font-size:16px; font-weight:700; color:#f1f5f9; letter-spacing:-0.3px; }
.brand-sub   { font-size:11px; color:#475569; margin-top:1px; }
.hdr-right   { display:flex; align-items:center; gap:14px; }
.date-pill {
    background:rgba(255,255,255,0.06);
    border:1px solid rgba(255,255,255,0.08);
    border-radius:20px; padding:5px 14px;
    font-size:12px; color:#64748b;
}
/* toggle */
.toggle-wrap { display:flex; align-items:center; gap:8px; }
.toggle-icon { font-size:14px; }
.toggle-track {
    width:44px; height:24px;
    background:#1e293b; border:1px solid #334155;
    border-radius:12px; cursor:pointer; position:relative;
    transition:background 0.3s, border-color 0.3s;
    flex-shrink:0;
}
.toggle-track::after {
    content:'';
    position:absolute; top:3px; left:3px;
    width:16px; height:16px;
    background:#475569; border-radius:50%;
    transition:transform 0.3s, background 0.3s;
}
[data-theme="dark"] .toggle-track { background:#3b82f6; border-color:#3b82f6; }
[data-theme="dark"] .toggle-track::after { transform:translateX(20px); background:#fff; }

/* ── Layout ──────────────────────────────────────── */
main { padding:32px; max-width:1300px; margin:0 auto; }
.sec-label {
    font-size:10px; font-weight:800; letter-spacing:2px;
    text-transform:uppercase; color:var(--text-3); margin-bottom:14px;
}

/* ── Filter Bar ──────────────────────────────────── */
.filter-bar {
    background:var(--surface);
    border:1px solid var(--border);
    border-radius:var(--radius-sm);
    padding:16px 22px;
    display:flex; align-items:center; gap:14px; flex-wrap:wrap;
    box-shadow:var(--shadow);
    margin-bottom:30px;
}
.filter-bar label { font-size:12px; font-weight:600; color:var(--text-2); }
.filter-bar input[type="date"] {
    padding:7px 12px; border:1px solid var(--border);
    border-radius:8px; font-size:13px;
    background:var(--surface2); color:var(--text-1);
    outline:none; cursor:pointer;
    transition:border-color 0.2s;
}
.filter-bar input[type="date"]:focus { border-color:var(--blue); }
.btn {
    padding:8px 18px; border-radius:8px; font-size:13px;
    font-weight:600; cursor:pointer; border:none;
    display:inline-flex; align-items:center; gap:6px;
    text-decoration:none; transition:all 0.2s; white-space:nowrap;
}
.btn-primary { background:var(--blue); color:#fff; }
.btn-primary:hover { background:#2563eb; transform:translateY(-1px); box-shadow:0 4px 14px rgba(59,130,246,0.4); }
.btn-ghost { background:transparent; color:var(--text-2); border:1px solid var(--border); }
.btn-ghost:hover { background:var(--surface2); }
.btn-export { background:linear-gradient(135deg,#10b981,#059669); color:#fff; margin-left:auto; }
.btn-export:hover { transform:translateY(-1px); box-shadow:0 4px 14px rgba(16,185,129,0.4); }

/* ── KPI Cards ───────────────────────────────────── */
.kpi-grid {
    display:grid;
    grid-template-columns:repeat(4,1fr);
    gap:16px; margin-bottom:16px;
}
.kpi-card {
    background:var(--surface);
    border:1px solid var(--border);
    border-radius:var(--radius);
    padding:22px 22px 18px;
    box-shadow:var(--shadow);
    position:relative; overflow:hidden;
    transition:transform 0.2s, box-shadow 0.2s;
    cursor:default;
}
.kpi-card:hover { transform:translateY(-4px); box-shadow:var(--shadow-lg); }
.kpi-card::before {
    content:''; position:absolute;
    top:0; left:0; right:0; height:3px; border-radius:var(--radius) var(--radius) 0 0;
}
.kpi-card .kpi-bg {
    position:absolute; top:-20px; right:-20px;
    width:90px; height:90px; border-radius:50%; opacity:0.08;
    transition:opacity 0.2s;
}
.kpi-card:hover .kpi-bg { opacity:0.16; }
.kpi-card.blue::before  { background:linear-gradient(90deg,#3b82f6,#60a5fa); }
.kpi-card.blue .kpi-bg  { background:#3b82f6; }
.kpi-card.green::before { background:linear-gradient(90deg,#10b981,#34d399); }
.kpi-card.green .kpi-bg { background:#10b981; }
.kpi-card.amber::before { background:linear-gradient(90deg,#f59e0b,#fbbf24); }
.kpi-card.amber .kpi-bg { background:#f59e0b; }
.kpi-card.purple::before{ background:linear-gradient(90deg,#8b5cf6,#a78bfa); }
.kpi-card.purple .kpi-bg{ background:#8b5cf6; }
.kpi-icon  { font-size:24px; margin-bottom:12px; display:block; }
.kpi-label { font-size:10px; font-weight:800; letter-spacing:1.2px; text-transform:uppercase; color:var(--text-3); margin-bottom:6px; }
.kpi-value { font-size:30px; font-weight:800; letter-spacing:-1.5px; line-height:1; }
.kpi-card.blue   .kpi-value { color:#3b82f6; }
.kpi-card.green  .kpi-value { color:#10b981; }
.kpi-card.amber  .kpi-value { color:#f59e0b; }
.kpi-card.purple .kpi-value { color:#8b5cf6; }
.kpi-sub { font-size:11px; color:var(--text-3); margin-top:8px; }
.kpi-avg { font-size:11px; margin-top:6px; padding-top:6px; border-top:1px solid var(--border); color:var(--text-3); }
.kpi-avg strong { color:var(--text-2); }

/* ── Insight Cards (top/low day) ─────────────────── */
.insight-row {
    display:grid; grid-template-columns:1fr 1fr;
    gap:16px; margin-bottom:30px;
}
.insight-card {
    border-radius:var(--radius-sm);
    padding:16px 22px;
    display:flex; align-items:center; gap:16px;
    border:1px solid var(--border);
    box-shadow:var(--shadow);
}
.insight-card.top { background:linear-gradient(135deg,#0f172a,#1e293b); border-color:#334155; }
.insight-card.low { background:linear-gradient(135deg,#0f172a,#1e293b); border-color:#334155; }
[data-theme="dark"] .insight-card { background:linear-gradient(135deg,#0a0f1e,#111827); }
.insight-icon { font-size:30px; flex-shrink:0; }
.insight-info h4 { font-size:10px; font-weight:800; letter-spacing:1.5px; text-transform:uppercase; margin-bottom:4px; }
.insight-card.top .insight-info h4 { color:#f59e0b; }
.insight-card.low .insight-info h4 { color:#ef4444; }
.insight-info p  { font-size:14px; color:#e2e8f0; }
.insight-info p span { font-weight:700; }
.insight-card.top .insight-info p span { color:#60a5fa; }
.insight-card.low .insight-info p span { color:#f87171; }

/* ── Charts ──────────────────────────────────────── */
.charts-grid {
    display:grid; grid-template-columns:1fr 1fr;
    gap:16px; margin-bottom:30px;
}
.chart-card {
    background:var(--surface); border:1px solid var(--border);
    border-radius:var(--radius); padding:22px 22px 16px;
    box-shadow:var(--shadow);
}
.chart-card-header {
    display:flex; align-items:center; justify-content:space-between;
    margin-bottom:16px;
}
.chart-card-header h3 { font-size:12px; font-weight:700; text-transform:uppercase; letter-spacing:1px; color:var(--text-2); }
.chart-type-toggle { display:flex; gap:4px; }
.ct-btn {
    padding:3px 10px; border-radius:6px; font-size:11px; font-weight:600;
    cursor:pointer; border:1px solid var(--border); background:transparent;
    color:var(--text-3); transition:all 0.15s;
}
.ct-btn.active { background:var(--blue); color:#fff; border-color:var(--blue); }
.chart-card canvas { max-height:200px; }

/* ── Table ───────────────────────────────────────── */
.table-card {
    background:var(--surface); border:1px solid var(--border);
    border-radius:var(--radius); overflow:hidden;
    box-shadow:var(--shadow);
}
.table-header {
    display:flex; align-items:center; justify-content:space-between;
    padding:18px 22px 0;
}
.table-search {
    padding:7px 14px; border:1px solid var(--border);
    border-radius:8px; font-size:13px;
    background:var(--surface2); color:var(--text-1);
    outline:none; width:220px; transition:border-color 0.2s;
}
.table-search:focus { border-color:var(--blue); }
.table-count { font-size:12px; color:var(--text-3); }
table { width:100%; border-collapse:collapse; margin-top:14px; }
thead { background:linear-gradient(135deg,#0f172a,#060b14); }
[data-theme="dark"] thead { background:linear-gradient(135deg,#060b14,#030710); }
thead th {
    padding:13px 20px; text-align:left;
    font-size:10px; font-weight:700; letter-spacing:1.5px;
    text-transform:uppercase; color:#475569;
}
thead th:first-child { width:52px; text-align:center; }
tbody tr {
    border-bottom:1px solid var(--border);
    transition:background 0.15s;
}
tbody tr:last-child { border-bottom:none; }
tbody tr:hover { background:var(--surface2); }
tbody tr:nth-child(even) { background:rgba(0,0,0,0.015); }
[data-theme="dark"] tbody tr:nth-child(even) { background:rgba(255,255,255,0.015); }
tbody td { padding:13px 20px; font-size:13px; color:var(--text-2); }
tbody td:first-child { text-align:center; font-size:11px; font-weight:700; color:var(--text-3); }
tbody td.date-col { color:var(--text-1); font-weight:500; }
tbody td.visitors-col { font-weight:600; color:var(--text-1); }
.badge {
    display:inline-flex; align-items:center; justify-content:center;
    padding:3px 11px; border-radius:20px;
    font-size:12px; font-weight:700; min-width:46px;
}
.badge.high   { background:#dcfce7; color:#16a34a; }
.badge.medium { background:#fef9c3; color:#b45309; }
.badge.low    { background:#fee2e2; color:#dc2626; }
[data-theme="dark"] .badge.high   { background:#14532d; color:#4ade80; }
[data-theme="dark"] .badge.medium { background:#451a03; color:#fbbf24; }
[data-theme="dark"] .badge.low    { background:#450a0a; color:#f87171; }
.earn { font-weight:700; color:var(--text-1); }
.earn-cur { font-size:10px; font-weight:500; color:var(--text-3); margin-right:2px; }
.ctr-cell { font-size:12px; color:var(--text-3); font-weight:500; }
.top-row td { background:rgba(245,158,11,0.05) !important; }
[data-theme="dark"] .top-row td { background:rgba(245,158,11,0.04) !important; }
.empty-state { text-align:center; padding:60px 20px; color:var(--text-3); }
.empty-state span { font-size:40px; display:block; margin-bottom:10px; }

/* ── Footer ──────────────────────────────────────── */
footer {
    text-align:center; padding:28px;
    font-size:12px; color:var(--text-3);
    border-top:1px solid var(--border);
    margin-top:12px;
}

/* ── Animations ──────────────────────────────────── */
@keyframes fadeUp {
    from { opacity:0; transform:translateY(16px); }
    to   { opacity:1; transform:translateY(0); }
}
.kpi-card    { animation:fadeUp 0.4s ease both; }
.kpi-card:nth-child(1) { animation-delay:0.05s; }
.kpi-card:nth-child(2) { animation-delay:0.10s; }
.kpi-card:nth-child(3) { animation-delay:0.15s; }
.kpi-card:nth-child(4) { animation-delay:0.20s; }
.insight-card { animation:fadeUp 0.4s ease 0.22s both; }
.chart-card   { animation:fadeUp 0.4s ease 0.28s both; }
.table-card   { animation:fadeUp 0.4s ease 0.34s both; }

/* ── Responsive ──────────────────────────────────── */
@media(max-width:1024px) {
    .kpi-grid    { grid-template-columns:repeat(2,1fr); }
    .charts-grid { grid-template-columns:1fr; }
    .insight-row { grid-template-columns:1fr; }
}
@media(max-width:640px) {
    header { padding:0 16px; }
    main   { padding:16px; }
    .kpi-grid { grid-template-columns:1fr; }
    .filter-bar { flex-direction:column; align-items:stretch; }
    .btn-export { margin-left:0; }
    .table-search { width:100%; }
}
</style>
</head>
<body>

<!-- ── HEADER ──────────────────────────────────────────────────────────── -->
<header>
    <div class="brand">
        <div class="brand-logo">📊</div>
        <div>
            <div class="brand-title">Web Traffic &amp; Ad Analytics</div>
            <div class="brand-sub">Real-time blog performance overview</div>
        </div>
    </div>
    <div class="hdr-right">
        <div class="date-pill">📅 <?php echo date('F j, Y'); ?></div>
        <div class="toggle-wrap">
            <span class="toggle-icon">☀️</span>
            <div class="toggle-track" id="themeToggle" role="switch" aria-label="Toggle dark mode" title="Toggle dark mode"></div>
            <span class="toggle-icon">🌙</span>
        </div>
    </div>
</header>

<!-- ── MAIN ────────────────────────────────────────────────────────────── -->
<main>

    <!-- Filter Bar -->
    <form method="GET" action="" id="filterForm">
        <div class="filter-bar">
            <label for="from_date">From</label>
            <input type="date" id="from_date" name="from_date" value="<?php echo htmlspecialchars($start_date); ?>">
            <label for="to_date">To</label>
            <input type="date" id="to_date"   name="to_date"   value="<?php echo htmlspecialchars($end_date); ?>">
            <button type="submit" class="btn btn-primary">⚡ Apply Filter</button>
            <a href="?" class="btn btn-ghost">↺ Reset</a>
            <a href="?from_date=<?php echo $start_date; ?>&to_date=<?php echo $end_date; ?>&export=csv"
               class="btn btn-export">📤 Export CSV</a>
        </div>
    </form>

    <!-- KPI Cards -->
    <p class="sec-label">Overview &mdash; <?php echo date('M j', strtotime($start_date)) . ' to ' . date('M j, Y', strtotime($end_date)); ?> (<?php echo $total_days; ?> days)</p>
    <div class="kpi-grid">
        <div class="kpi-card blue">
            <div class="kpi-bg"></div>
            <span class="kpi-icon">👥</span>
            <p class="kpi-label">Total Visitors</p>
            <p class="kpi-value" id="kv-visitors" data-val="<?php echo $total_visitors; ?>">0</p>
            <p class="kpi-sub">Unique page visits</p>
            <p class="kpi-avg">Avg/day: <strong><?php echo number_format($avg_visitors); ?></strong></p>
        </div>
        <div class="kpi-card green">
            <div class="kpi-bg"></div>
            <span class="kpi-icon">🖱️</span>
            <p class="kpi-label">Total Ad Clicks</p>
            <p class="kpi-value" id="kv-clicks" data-val="<?php echo $total_clicks; ?>">0</p>
            <p class="kpi-sub">Ads engaged</p>
            <p class="kpi-avg">Avg/day: <strong><?php echo number_format(round($total_clicks / max($total_days,1))); ?></strong></p>
        </div>
        <div class="kpi-card amber">
            <div class="kpi-bg"></div>
            <span class="kpi-icon">💰</span>
            <p class="kpi-label">Total Earnings</p>
            <p class="kpi-value" id="kv-earnings" data-val="<?php echo $total_earnings; ?>">$0</p>
            <p class="kpi-sub">USD revenue</p>
            <p class="kpi-avg">Avg/day: <strong>$<?php echo number_format($avg_earnings, 2); ?></strong></p>
        </div>
        <div class="kpi-card purple">
            <div class="kpi-bg"></div>
            <span class="kpi-icon">📈</span>
            <p class="kpi-label">Click-Through Rate</p>
            <p class="kpi-value" id="kv-ctr" data-val="<?php echo $ctr; ?>"><?php echo $ctr; ?>%</p>
            <p class="kpi-sub">Clicks ÷ Visitors × 100</p>
            <p class="kpi-avg">Based on <strong><?php echo number_format($total_visitors); ?></strong> visits</p>
        </div>
    </div>

    <!-- Insight Row -->
    <?php if ($top_row || $low_row): ?>
    <div class="insight-row" style="margin-bottom:30px;">
        <?php if ($top_row): ?>
        <div class="insight-card top">
            <span class="insight-icon">🏆</span>
            <div class="insight-info">
                <h4>Top Performing Day</h4>
                <p><span><?php echo date('F j, Y', strtotime($top_row['visit_date'])); ?></span>
                &mdash; <?php echo number_format($top_row['visitors']); ?> visitors &amp; $<?php echo number_format($top_row['earnings'], 2); ?> earned</p>
            </div>
        </div>
        <?php endif; ?>
        <?php if ($low_row): ?>
        <div class="insight-card low">
            <span class="insight-icon">📉</span>
            <div class="insight-info">
                <h4>Lowest Traffic Day</h4>
                <p><span><?php echo date('F j, Y', strtotime($low_row['visit_date'])); ?></span>
                &mdash; <?php echo number_format($low_row['visitors']); ?> visitors &amp; $<?php echo number_format($low_row['earnings'], 2); ?> earned</p>
            </div>
        </div>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <!-- Charts -->
    <p class="sec-label">Trends</p>
    <div class="charts-grid">
        <div class="chart-card">
            <div class="chart-card-header">
                <h3>📊 Daily Visitors</h3>
                <div class="chart-type-toggle">
                    <button class="ct-btn active" onclick="switchChart('visitors','bar',this)">Bar</button>
                    <button class="ct-btn"        onclick="switchChart('visitors','line',this)">Line</button>
                </div>
            </div>
            <canvas id="visitorsChart"></canvas>
        </div>
        <div class="chart-card">
            <div class="chart-card-header">
                <h3>💵 Daily Earnings (USD)</h3>
                <div class="chart-type-toggle">
                    <button class="ct-btn active" onclick="switchChart('earnings','line',this)">Line</button>
                    <button class="ct-btn"        onclick="switchChart('earnings','bar',this)">Bar</button>
                </div>
            </div>
            <canvas id="earningsChart"></canvas>
        </div>
    </div>

    <!-- Table -->
    <p class="sec-label">Daily History</p>
    <div class="table-card">
        <div class="table-header">
            <p class="sec-label" style="margin:0;"><?php echo $table_result ? $table_result->num_rows : 0; ?> records</p>
            <input type="text" class="table-search" id="tableSearch" placeholder="🔍  Search date or visitors…" oninput="filterTable(this.value)">
        </div>
        <table id="dataTable">
            <thead>
                <tr>
                    <th>#</th>
                    <th>Date</th>
                    <th>Visitors</th>
                    <th>Ad Clicks</th>
                    <th>Earnings</th>
                    <th>CTR</th>
                </tr>
            </thead>
            <tbody id="tableBody">
            <?php if ($table_result && $table_result->num_rows > 0):
                $row_num  = 1;
                $max_vis  = $top_row['visitors'] ?? 0;
                while ($data = $table_result->fetch_assoc()):
                    $clicks  = (int)$data['ad_clicks'];
                    $badge   = $clicks >= 60 ? 'high' : ($clicks >= 40 ? 'medium' : 'low');
                    $row_ctr = $data['visitors'] > 0 ? round(($clicks / $data['visitors']) * 100, 2) : 0;
                    $is_top  = ((int)$data['visitors'] === (int)$max_vis) ? 'top-row' : '';
            ?>
                <tr class="<?php echo $is_top; ?>">
                    <td><?php echo $row_num++; ?></td>
                    <td class="date-col"><?php echo htmlspecialchars(date('M j, Y', strtotime($data['visit_date']))); ?></td>
                    <td class="visitors-col"><?php echo number_format($data['visitors']); ?></td>
                    <td><span class="badge <?php echo $badge; ?>"><?php echo number_format($data['ad_clicks']); ?></span></td>
                    <td class="earn"><span class="earn-cur">USD</span><?php echo number_format($data['earnings'], 2); ?></td>
                    <td class="ctr-cell"><?php echo $row_ctr; ?>%</td>
                </tr>
            <?php endwhile; ?>
            <?php else: ?>
                <tr><td colspan="6">
                    <div class="empty-state">
                        <span>📭</span>
                        <p>No records found for this date range.</p>
                    </div>
                </td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>

</main>

<footer>
    &copy; <?php echo date('Y'); ?> Web Analytics Dashboard &mdash; Powered by PHP &amp; MySQL
</footer>

<?php $conn->close(); ?>

<script>
// ── Dark Mode ────────────────────────────────────────────────────────────
const html    = document.documentElement;
const tracker = document.getElementById('themeToggle');
const saved   = localStorage.getItem('dashTheme') || 'light';
html.setAttribute('data-theme', saved);

tracker.addEventListener('click', () => {
    const next = html.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
    html.setAttribute('data-theme', next);
    localStorage.setItem('dashTheme', next);
    rebuildCharts();
});

// ── Counter Animation ────────────────────────────────────────────────────
function animCount(el, target, prefix, suffix, decimals) {
    const dur   = 1400;
    const start = performance.now();
    (function tick(now) {
        const p    = Math.min((now - start) / dur, 1);
        const ease = 1 - Math.pow(1 - p, 4);
        const val  = ease * target;
        el.textContent = prefix + (decimals
            ? val.toLocaleString('en-US', {minimumFractionDigits:2, maximumFractionDigits:2})
            : Math.round(val).toLocaleString('en-US')) + suffix;
        if (p < 1) requestAnimationFrame(tick);
    })(start);
}
animCount(document.getElementById('kv-visitors'), <?php echo (int)$total_visitors;   ?>, '',  '',  false);
animCount(document.getElementById('kv-clicks'),   <?php echo (int)$total_clicks;     ?>, '',  '',  false);
animCount(document.getElementById('kv-earnings'), <?php echo (float)$total_earnings; ?>, '$', '',  true);
animCount(document.getElementById('kv-ctr'),      <?php echo (float)$ctr;            ?>, '',  '%', true);

// ── Chart Data ───────────────────────────────────────────────────────────
const labels   = <?php echo json_encode($chart_dates);    ?>;
const visitors = <?php echo json_encode($chart_visitors); ?>;
const earnings = <?php echo json_encode($chart_earnings); ?>;
const clicks   = <?php echo json_encode($chart_clicks);   ?>;

let vChart, eChart;
let vType = 'bar', eType = 'line';

function themeColors() {
    const dark = html.getAttribute('data-theme') === 'dark';
    return {
        grid : dark ? 'rgba(255,255,255,0.04)' : 'rgba(0,0,0,0.05)',
        tick : dark ? '#475569' : '#94a3b8',
    };
}

function makeGradient(ctx, colorA, colorB) {
    const g = ctx.createLinearGradient(0, 0, 0, 220);
    g.addColorStop(0, colorA);
    g.addColorStop(1, colorB);
    return g;
}

function buildChart(id, type, data, colorSolid, colorFill) {
    const ctx = document.getElementById(id);
    const tc  = themeColors();
    return new Chart(ctx, {
        type,
        data: {
            labels,
            datasets:[{
                data,
                backgroundColor: type === 'bar'
                    ? colorFill
                    : (c) => makeGradient(c.chart.ctx, colorFill, 'rgba(0,0,0,0)'),
                borderColor:     colorSolid,
                borderWidth:     type === 'line' ? 2.5 : 2,
                borderRadius:    type === 'bar'  ? 5   : 0,
                pointBackgroundColor: colorSolid,
                pointRadius:     type === 'line' ? 4   : 0,
                tension:         0.4,
                fill:            type === 'line',
                hoverBackgroundColor: colorSolid,
            }]
        },
        options:{
            responsive:true, maintainAspectRatio:true,
            animation:{ duration:700 },
            plugins:{ legend:{ display:false }, tooltip:{
                backgroundColor:'#0f172a', titleColor:'#f1f5f9',
                bodyColor:'#94a3b8', borderColor:'#1e293b', borderWidth:1,
                padding:10, cornerRadius:8,
            }},
            scales:{
                x:{ grid:{ color:tc.grid }, ticks:{ color:tc.tick, font:{size:11}, maxTicksLimit:10 } },
                y:{ grid:{ color:tc.grid }, ticks:{ color:tc.tick, font:{size:11} }, beginAtZero:true }
            }
        }
    });
}

function rebuildCharts() {
    if (vChart) vChart.destroy();
    if (eChart) eChart.destroy();
    vChart = buildChart('visitorsChart', vType, visitors, '#3b82f6', vType==='bar' ? 'rgba(59,130,246,0.3)' : 'rgba(59,130,246,0.25)');
    eChart = buildChart('earningsChart', eType, earnings, '#f59e0b', eType==='bar' ? 'rgba(245,158,11,0.3)'  : 'rgba(245,158,11,0.25)');
}

function switchChart(which, type, btn) {
    btn.closest('.chart-type-toggle').querySelectorAll('.ct-btn').forEach(b => b.classList.remove('active'));
    btn.classList.add('active');
    if (which === 'visitors') { vType = type; if(vChart) vChart.destroy(); vChart = buildChart('visitorsChart', vType, visitors, '#3b82f6', vType==='bar'?'rgba(59,130,246,0.3)':'rgba(59,130,246,0.25)'); }
    else                      { eType = type; if(eChart) eChart.destroy(); eChart = buildChart('earningsChart', eType, earnings, '#f59e0b', eType==='bar'?'rgba(245,158,11,0.3)':'rgba(245,158,11,0.25)'); }
}

rebuildCharts();

// ── Live Table Search ────────────────────────────────────────────────────
function filterTable(q) {
    const rows = document.querySelectorAll('#tableBody tr');
    const term = q.toLowerCase();
    rows.forEach(r => {
        r.style.display = r.textContent.toLowerCase().includes(term) ? '' : 'none';
    });
}
</script>
</body>
</html>