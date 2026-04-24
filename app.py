"""
Server Dashboard — API REST + frontend para monitoramento de servidores.
Expõe métricas de CPU, RAM, disco e serviços via Flask.
"""

import os
import json
import subprocess
from datetime import datetime
from flask import Flask, jsonify, render_template_string

app = Flask(__name__)


def _run_ps(script: str) -> dict | list | None:
    try:
        r = subprocess.run(
            ["powershell", "-NoProfile", "-ExecutionPolicy", "Bypass", "-Command", script],
            capture_output=True, text=True, timeout=15
        )
        return json.loads(r.stdout.strip())
    except Exception:
        return None


def get_cpu() -> dict:
    data = _run_ps(
        "Get-WmiObject Win32_Processor | Measure-Object -Property LoadPercentage -Average"
        " | Select-Object Average | ConvertTo-Json"
    )
    return {"percent": float(data["Average"]) if data else 0}


def get_ram() -> dict:
    data = _run_ps("""
$os = Get-WmiObject Win32_OperatingSystem
@{
    total_gb = [math]::Round($os.TotalVisibleMemorySize / 1MB, 1)
    free_gb  = [math]::Round($os.FreePhysicalMemory  / 1MB, 1)
    used_pct = [math]::Round((1 - $os.FreePhysicalMemory / $os.TotalVisibleMemorySize) * 100, 1)
} | ConvertTo-Json
""")
    return data or {"total_gb": 0, "free_gb": 0, "used_pct": 0}


def get_disks() -> list:
    data = _run_ps("""
Get-WmiObject Win32_LogicalDisk -Filter "DriveType=3" | ForEach-Object {
    @{
        drive    = $_.DeviceID
        total_gb = [math]::Round($_.Size      / 1GB, 1)
        free_gb  = [math]::Round($_.FreeSpace / 1GB, 1)
        used_pct = [math]::Round((1 - $_.FreeSpace / $_.Size) * 100, 1)
    }
} | ConvertTo-Json -Depth 2
""")
    if not data:
        return []
    return data if isinstance(data, list) else [data]


def get_services() -> list:
    servicos = "wuauserv,EventLog,Winmgmt,RpcSs,Lanmanserver,Dnscache,W32Time,Spooler"
    data = _run_ps(f"""
Get-Service -Name {servicos} -ErrorAction SilentlyContinue |
    Select-Object Name, DisplayName, Status | ConvertTo-Json
""")
    if not data:
        return []
    items = data if isinstance(data, list) else [data]
    return [{"name": s["Name"], "display": s["DisplayName"],
             "running": str(s["Status"]) in ("4", "Running")} for s in items]


def get_uptime() -> str:
    data = _run_ps(
        "(Get-Date) - (gcim Win32_OperatingSystem).LastBootUpTime"
        " | Select-Object Days, Hours, Minutes | ConvertTo-Json"
    )
    if not data:
        return "N/A"
    return f"{data.get('Days',0)}d {data.get('Hours',0)}h {data.get('Minutes',0)}m"


@app.route("/api/metrics")
def api_metrics():
    return jsonify({
        "hostname":  os.environ.get("COMPUTERNAME", "servidor"),
        "timestamp": datetime.now().strftime("%d/%m/%Y %H:%M:%S"),
        "uptime":    get_uptime(),
        "cpu":       get_cpu(),
        "ram":       get_ram(),
        "disks":     get_disks(),
        "services":  get_services(),
    })


DASHBOARD_HTML = """<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Server Dashboard</title>
<style>
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:'Segoe UI',sans-serif;background:#0d1117;color:#e6edf3;min-height:100vh}
header{background:linear-gradient(135deg,#1a237e,#283593);padding:20px 32px;display:flex;
       align-items:center;justify-content:space-between}
header h1{font-size:1.3rem;font-weight:600}
#status{font-size:.8rem;padding:4px 12px;border-radius:20px;background:#1b4332;color:#6ee7b7}
.container{max-width:1200px;margin:28px auto;padding:0 20px;
           display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:16px}
.card{background:#161b22;border:1px solid #30363d;border-radius:10px;padding:20px}
.card h3{font-size:.75rem;text-transform:uppercase;letter-spacing:.08em;color:#8b949e;margin-bottom:14px}
.metric{font-size:2.2rem;font-weight:700;margin-bottom:4px}
.sub{font-size:.82rem;color:#8b949e}
.bar-wrap{background:#21262d;border-radius:6px;height:8px;margin:10px 0 4px}
.bar{height:8px;border-radius:6px;transition:width .5s}
.bar.ok{background:linear-gradient(90deg,#238636,#2ea043)}
.bar.warn{background:linear-gradient(90deg,#d29922,#e3b341)}
.bar.crit{background:linear-gradient(90deg,#b91c1c,#ef4444)}
.disk-item{margin-bottom:12px}
.disk-label{display:flex;justify-content:space-between;font-size:.8rem;margin-bottom:4px}
.svc-item{display:flex;align-items:center;gap:8px;padding:6px 0;border-bottom:1px solid #21262d;font-size:.83rem}
.svc-item:last-child{border:none}
.dot{width:8px;height:8px;border-radius:50%;flex-shrink:0}
.dot.up{background:#2ea043}.dot.down{background:#ef4444}
#refresh{font-size:.75rem;color:#8b949e;margin-left:auto}
footer{text-align:center;padding:20px;color:#484f58;font-size:.75rem}
</style>
</head>
<body>
<header>
  <h1>Server Dashboard</h1>
  <span id="status">Conectado</span>
  <span id="refresh"></span>
</header>
<div class="container" id="grid">
  <div class="card"><p style="color:#8b949e">Carregando...</p></div>
</div>
<footer>Server Dashboard · github.com/Luca-css/server-dashboard</footer>
<script>
function barClass(pct){ return pct>=90?'crit':pct>=75?'warn':'ok' }

function render(d){
  const cpu = d.cpu.percent
  const ram = d.ram.used_pct

  let disksHtml = d.disks.map(dk => `
    <div class="disk-item">
      <div class="disk-label"><span>${dk.drive}</span><span>${dk.used_pct}% — ${dk.free_gb} GB livres</span></div>
      <div class="bar-wrap"><div class="bar ${barClass(dk.used_pct)}" style="width:${dk.used_pct}%"></div></div>
    </div>`).join('')

  let svcsHtml = d.services.map(s => `
    <div class="svc-item">
      <div class="dot ${s.running?'up':'down'}"></div>
      <span>${s.display||s.name}</span>
      <span style="margin-left:auto;font-size:.75rem;color:${s.running?'#2ea043':'#ef4444'}">${s.running?'Rodando':'Parado'}</span>
    </div>`).join('')

  document.getElementById('grid').innerHTML = `
    <div class="card">
      <h3>CPU</h3>
      <div class="metric">${cpu}%</div>
      <div class="bar-wrap"><div class="bar ${barClass(cpu)}" style="width:${cpu}%"></div></div>
      <div class="sub">Utilização atual</div>
    </div>
    <div class="card">
      <h3>Memória RAM</h3>
      <div class="metric">${ram}%</div>
      <div class="bar-wrap"><div class="bar ${barClass(ram)}" style="width:${ram}%"></div></div>
      <div class="sub">${d.ram.free_gb} GB livres de ${d.ram.total_gb} GB</div>
    </div>
    <div class="card">
      <h3>Servidor</h3>
      <div class="metric" style="font-size:1.4rem">${d.hostname}</div>
      <div class="sub">Uptime: ${d.uptime}</div>
      <div class="sub" style="margin-top:6px">Atualizado: ${d.timestamp}</div>
    </div>
    <div class="card" style="grid-column:span 2">
      <h3>Discos</h3>${disksHtml}
    </div>
    <div class="card" style="grid-column:span 2">
      <h3>Serviços Críticos</h3>${svcsHtml}
    </div>`
}

async function refresh(){
  try{
    const r = await fetch('/api/metrics')
    const d = await r.json()
    render(d)
    document.getElementById('refresh').textContent = 'Atualizado: '+d.timestamp
    document.getElementById('status').textContent = 'Conectado'
    document.getElementById('status').style.background = '#1b4332'
  } catch(e){
    document.getElementById('status').textContent = 'Erro de conexão'
    document.getElementById('status').style.background = '#7f1d1d'
  }
}

refresh()
setInterval(refresh, 10000)
</script>
</body>
</html>"""


@app.route("/")
def index():
    return render_template_string(DASHBOARD_HTML)


if __name__ == "__main__":
    print("\n  Server Dashboard rodando em http://localhost:5000\n")
    app.run(host="0.0.0.0", port=5000, debug=False)
