<?php
function ps(string $cmd): string {
    return shell_exec("powershell -NoProfile -ExecutionPolicy Bypass -Command \"$cmd\"") ?? '';
}

function getMetrics(): array {
    $m = [];

    // CPU
    try {
        $cpu = json_decode(ps('Get-CimInstance Win32_Processor | Select-Object Name,LoadPercentage,NumberOfCores,NumberOfLogicalProcessors | ConvertTo-Json'), true);
        $m['cpu'] = is_array($cpu) ? (isset($cpu[0]) ? $cpu[0] : $cpu) : ['LoadPercentage' => 0, 'Name' => 'N/A'];
    } catch (Exception $e) { $m['cpu'] = ['LoadPercentage' => 0, 'Name' => 'N/A']; }

    // RAM
    try {
        $os = json_decode(ps('Get-CimInstance Win32_OperatingSystem | Select-Object TotalVisibleMemorySize,FreePhysicalMemory | ConvertTo-Json'), true);
        $total = ($os['TotalVisibleMemorySize'] ?? 0) / 1024 / 1024;
        $free  = ($os['FreePhysicalMemory']     ?? 0) / 1024 / 1024;
        $m['ram'] = ['total_gb' => round($total, 1), 'free_gb' => round($free, 1),
                     'used_gb'  => round($total - $free, 1), 'pct' => $total > 0 ? round(($total-$free)/$total*100) : 0];
    } catch (Exception $e) { $m['ram'] = ['total_gb'=>0,'free_gb'=>0,'used_gb'=>0,'pct'=>0]; }

    // Disks
    try {
        $disks = json_decode(ps('Get-PSDrive -PSProvider FileSystem | Select-Object Name,Used,Free | ConvertTo-Json'), true);
        if (!isset($disks[0])) $disks = [$disks];
        $m['disks'] = array_map(fn($d) => [
            'name'    => $d['Name'] ?? '?',
            'used_gb' => round(($d['Used'] ?? 0) / 1073741824, 1),
            'free_gb' => round(($d['Free'] ?? 0) / 1073741824, 1),
            'total_gb'=> round((($d['Used'] ?? 0) + ($d['Free'] ?? 0)) / 1073741824, 1),
            'pct'     => ($d['Used'] + $d['Free']) > 0 ? round($d['Used'] / ($d['Used'] + $d['Free']) * 100) : 0
        ], array_filter($disks, fn($d) => !empty($d['Name'])));
    } catch (Exception $e) { $m['disks'] = []; }

    // Uptime
    try {
        $boot = ps('(Get-CimInstance Win32_OperatingSystem).LastBootUpTime.ToString("yyyy-MM-dd HH:mm:ss")');
        $diff = time() - strtotime(trim($boot));
        $m['uptime'] = sprintf('%dd %dh %dm', intdiv($diff,86400), intdiv($diff%86400,3600), intdiv($diff%3600,60));
    } catch (Exception $e) { $m['uptime'] = 'N/A'; }

    // Services
    try {
        $svcs = json_decode(ps('Get-Service | Where-Object {$_.StartType -ne "Disabled"} | Select-Object Name,DisplayName,Status | Sort-Object Status,Name | Select-Object -First 20 | ConvertTo-Json'), true);
        if (!isset($svcs[0])) $svcs = [$svcs];
        $m['services'] = $svcs;
    } catch (Exception $e) { $m['services'] = []; }

    $m['hostname']  = trim(ps('$env:COMPUTERNAME'));
    $m['generated'] = date('d/m/Y H:i:s');
    return $m;
}

if (isset($_GET['format']) && $_GET['format'] === 'json') {
    header('Content-Type: application/json');
    echo json_encode(getMetrics());
    exit;
}

$m = getMetrics();
$cpu_pct  = $m['cpu']['LoadPercentage'] ?? 0;
$cpu_name = $m['cpu']['Name'] ?? 'N/A';
?>
<!DOCTYPE html><html lang="pt-BR"><head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Server Dashboard — <?= htmlspecialchars($m['hostname']) ?></title>
<style>
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:'Segoe UI',sans-serif;background:#020c1b;color:#c9d1d9}
header{background:#0a1628;border-bottom:1px solid #00d4ff22;padding:14px 28px;
  display:flex;align-items:center;justify-content:space-between;position:sticky;top:0;z-index:10}
.logo{font-size:1rem;font-weight:700;color:#00d4ff;letter-spacing:.1em}
.logo span{color:#fff}
.refresh-info{font-size:.72rem;color:#484f58}
.container{max-width:1200px;margin:0 auto;padding:20px}
.cards{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:14px;margin-bottom:20px}
.card{background:#0a1628;border:1px solid #ffffff08;border-radius:10px;padding:20px;
  border-top:2px solid #00d4ff}
.card.warn{border-top-color:#f97316}
.card.danger{border-top-color:#ef4444}
.card-label{font-size:.68rem;text-transform:uppercase;letter-spacing:.1em;color:#484f58;margin-bottom:10px}
.card-value{font-size:1.8rem;font-weight:700;color:#fff;margin-bottom:8px}
.bar-bg{height:6px;background:#0d1f35;border-radius:3px}
.bar-fill{height:6px;border-radius:3px;transition:width .5s;background:#00d4ff}
.bar-fill.warn{background:#f97316}
.bar-fill.danger{background:#ef4444}
.card-sub{font-size:.72rem;color:#484f58;margin-top:6px}
.section-title{font-size:.72rem;text-transform:uppercase;letter-spacing:.12em;color:#00d4ff;
  margin-bottom:12px;padding-bottom:6px;border-bottom:1px solid #00d4ff22}
.table-card{background:#0a1628;border:1px solid #ffffff08;border-radius:10px;padding:20px;margin-bottom:14px}
table{width:100%;border-collapse:collapse;font-size:.76rem}
th{text-align:left;padding:8px 10px;color:#484f58;font-weight:500;border-bottom:1px solid #ffffff08}
td{padding:7px 10px;border-bottom:1px solid #ffffff05;font-family:monospace}
tr:last-child td{border:none}
tr:hover td{background:#0d1f35}
.dot{display:inline-block;width:8px;height:8px;border-radius:50%;margin-right:6px}
.dot-run{background:#4ade80}
.dot-stop{background:#ef4444}
footer{text-align:center;padding:16px;color:#484f58;font-size:.72rem}
</style></head><body>
<header>
  <div class="logo">_ <span>Server</span> Dashboard</div>
  <div class="refresh-info">Host: <strong style="color:#00d4ff"><?= htmlspecialchars($m['hostname']) ?></strong>
    &nbsp;·&nbsp; <?= $m['generated'] ?> &nbsp;·&nbsp; <span id="countdown">auto-refresh em 10s</span></div>
</header>
<div class="container">
  <div class="cards">
    <!-- CPU -->
    <?php $cc = $cpu_pct >= 90 ? 'danger' : ($cpu_pct >= 70 ? 'warn' : ''); ?>
    <div class="card <?= $cc ?>">
      <div class="card-label">CPU</div>
      <div class="card-value"><?= $cpu_pct ?>%</div>
      <div class="bar-bg"><div class="bar-fill <?= $cc ?>" style="width:<?= $cpu_pct ?>%"></div></div>
      <div class="card-sub"><?= htmlspecialchars(substr($cpu_name, 0, 40)) ?></div>
    </div>

    <!-- RAM -->
    <?php $rc = ($m['ram']['pct']??0) >= 90 ? 'danger' : (($m['ram']['pct']??0) >= 75 ? 'warn' : ''); ?>
    <div class="card <?= $rc ?>">
      <div class="card-label">Memória RAM</div>
      <div class="card-value"><?= $m['ram']['used_gb'] ?> GB</div>
      <div class="bar-bg"><div class="bar-fill <?= $rc ?>" style="width:<?= $m['ram']['pct'] ?>%"></div></div>
      <div class="card-sub"><?= $m['ram']['used_gb'] ?> / <?= $m['ram']['total_gb'] ?> GB usados (<?= $m['ram']['pct'] ?>%)</div>
    </div>

    <!-- Uptime -->
    <div class="card">
      <div class="card-label">Uptime</div>
      <div class="card-value" style="font-size:1.3rem"><?= $m['uptime'] ?></div>
      <div class="card-sub">desde o último boot</div>
    </div>

    <!-- Disk C: -->
    <?php $disk = array_values(array_filter($m['disks'], fn($d) => $d['name'] === 'C'))[0] ?? null; ?>
    <?php if ($disk): $dc = $disk['pct'] >= 90 ? 'danger' : ($disk['pct'] >= 75 ? 'warn' : ''); ?>
    <div class="card <?= $dc ?>">
      <div class="card-label">Disco C:</div>
      <div class="card-value"><?= $disk['used_gb'] ?> GB</div>
      <div class="bar-bg"><div class="bar-fill <?= $dc ?>" style="width:<?= $disk['pct'] ?>%"></div></div>
      <div class="card-sub"><?= $disk['used_gb'] ?> / <?= $disk['total_gb'] ?> GB (<?= $disk['pct'] ?>%)</div>
    </div>
    <?php endif ?>
  </div>

  <!-- Discos -->
  <?php if (count($m['disks']) > 1): ?>
  <div class="table-card">
    <div class="section-title">Volumes de Disco</div>
    <table><thead><tr><th>Drive</th><th>Usado (GB)</th><th>Livre (GB)</th><th>Total (GB)</th><th>Uso</th></tr></thead>
    <tbody><?php foreach ($m['disks'] as $d):
      $bc = $d['pct'] >= 90 ? 'danger' : ($d['pct'] >= 75 ? 'warn' : ''); ?>
    <tr>
      <td><?= htmlspecialchars($d['name']) ?>:</td>
      <td><?= $d['used_gb'] ?></td>
      <td><?= $d['free_gb'] ?></td>
      <td><?= $d['total_gb'] ?></td>
      <td><div class="bar-bg" style="width:120px"><div class="bar-fill <?= $bc ?>" style="width:<?= $d['pct'] ?>%"></div></div>
        <span style="font-size:.7rem;color:#484f58"><?= $d['pct'] ?>%</span></td>
    </tr>
    <?php endforeach ?></tbody></table>
  </div>
  <?php endif ?>

  <!-- Serviços -->
  <div class="table-card">
    <div class="section-title">Serviços</div>
    <table><thead><tr><th>Nome</th><th>Display</th><th>Status</th></tr></thead>
    <tbody id="svc-body">
    <?php foreach (($m['services'] ?? []) as $s):
      $run = ($s['Status'] ?? '') == 'Running'; ?>
    <tr>
      <td><?= htmlspecialchars($s['Name'] ?? '') ?></td>
      <td><?= htmlspecialchars($s['DisplayName'] ?? '') ?></td>
      <td><span class="dot <?= $run ? 'dot-run' : 'dot-stop' ?>"></span><?= $run ? 'Running' : 'Stopped' ?></td>
    </tr>
    <?php endforeach ?></tbody></table>
  </div>
</div>
<footer>Server Dashboard · PHP · <?= $m['hostname'] ?></footer>

<script>
let t = 10
const el = document.getElementById('countdown')
setInterval(() => {
  t--
  el.textContent = `auto-refresh em ${t}s`
  if (t <= 0) {
    fetch('?format=json').then(r=>r.json()).then(m => {
      document.querySelector('.card-value').textContent = (m.cpu?.LoadPercentage||0)+'%'
      t = 10
      el.textContent = 'auto-refresh em 10s'
    })
  }
}, 1000)
</script>
</body></html>
