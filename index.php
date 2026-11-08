<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit();
}

// Check both possible session keys to guarantee Admin role detection
$isAdmin = (isset($_SESSION['role_name']) && $_SESSION['role_name'] === 'Administrator') ||
           (isset($_SESSION['role']) && $_SESSION['role'] === 'Administrator');

$displayName = $_SESSION['full_name'] ?? $_SESSION['username'] ?? 'User';
$roleName = $_SESSION['role_name'] ?? $_SESSION['role'] ?? 'Operator';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Secure Smart Traffic Dashboard</title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; }
        body { background-color: #0f172a; color: #f8fafc; padding: 20px; }
        header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; border-bottom: 2px solid #334155; padding-bottom: 15px; }
        header h1 { color: #38bdf8; font-size: 1.8rem; }
        .user-info { text-align: right; font-size: 0.9rem; color: #94a3b8; }
        .user-info a { color: #ef4444; text-decoration: none; margin-left: 10px; font-weight: bold; }

        /* Mode Controls Banner */
        .mode-container { background: #1e293b; border: 1px solid #334155; padding: 12px 20px; border-radius: 8px; margin-bottom: 20px; display: flex; justify-content: space-between; align-items: center; }
        .mode-badge { font-weight: bold; padding: 6px 14px; border-radius: 20px; font-size: 0.85rem; text-transform: uppercase; }
        .mode-auto { background-color: #065f46; color: #34d399; border: 1px solid #059669; }
        .mode-manual { background-color: #991b1b; color: #fca5a5; border: 1px solid #dc2626; }

        .btn-mode { padding: 8px 14px; border: none; border-radius: 6px; font-weight: bold; cursor: pointer; font-size: 0.85rem; transition: background 0.2s; }
        .btn-auto-toggle { background: #059669; color: white; margin-right: 8px; }
        .btn-manual-toggle { background: #dc2626; color: white; }
        .btn-mode:hover { opacity: 0.9; }

        /* Security Alert Banner with Interactive Dismissal */
        .alert-banner { display: none; background-color: #7f1d1d; color: #fca5a5; border: 2px solid #ef4444; padding: 12px 20px; border-radius: 8px; margin-bottom: 20px; font-weight: bold; animation: pulse 1.5s infinite; align-items: center; justify-content: space-between; }
        .btn-dismiss-alert { background: #ef4444; color: white; border: 1px solid #fca5a5; padding: 6px 14px; border-radius: 6px; cursor: pointer; font-weight: bold; font-size: 0.85rem; transition: background 0.2s; }
        .btn-dismiss-alert:hover { background: #dc2626; }
        @keyframes pulse { 0% { opacity: 1; } 50% { opacity: 0.6; } 100% { opacity: 1; } }

        .container { max-width: 1200px; margin: 0 auto; display: grid; grid-template-columns: 2fr 1fr; gap: 20px; }
        
        .junction-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 15px; }
        .card { background: #1e293b; border-radius: 10px; padding: 15px; text-align: center; border: 1px solid #334155; }
        .card h3 { color: #f1f5f9; margin-bottom: 10px; }
        
        .traffic-light { background: #000; width: 70px; height: 180px; margin: 10px auto; border-radius: 15px; display: flex; flex-direction: column; justify-content: space-around; align-items: center; padding: 10px; border: 2px solid #475569; }
        .bulb { width: 40px; height: 40px; border-radius: 50%; background-color: #333; transition: background-color 0.4s ease, box-shadow 0.4s ease; }
        
        .bulb.red.active { background-color: #ef4444; box-shadow: 0 0 15px #ef4444; }
        .bulb.yellow.active { background-color: #eab308; box-shadow: 0 0 15px #eab308; }
        .bulb.green.active { background-color: #22c55e; box-shadow: 0 0 15px #22c55e; }

        .badge { display: inline-block; padding: 4px 10px; border-radius: 12px; font-size: 0.8rem; font-weight: bold; margin-top: 5px; }
        .badge-low { background-color: #065f46; color: #34d399; }
        .badge-medium { background-color: #854d0e; color: #fde047; }
        .badge-high { background-color: #991b1b; color: #fca5a5; }

        .controls { margin-top: 12px; display: flex; justify-content: center; gap: 5px; }
        .btn-override { padding: 4px 8px; border: none; border-radius: 4px; font-weight: bold; cursor: pointer; font-size: 0.75rem; }
        .btn-red { background: #7f1d1d; color: #fca5a5; }
        .btn-yellow { background: #713f12; color: #fde047; }
        .btn-green { background: #14532d; color: #86efac; }
        .btn-override:hover { opacity: 0.8; }
        .btn-override:disabled { opacity: 0.3; cursor: not-allowed; }

        .logs-section { background: #1e293b; border-radius: 10px; padding: 15px; border: 1px solid #334155; }
        table { width: 100%; border-collapse: collapse; font-size: 0.85rem; }
        th, td { padding: 8px; text-align: left; border-bottom: 1px solid #334155; }
        th { color: #94a3b8; font-weight: 600; }
        tr.alert-row { background-color: #451a1a; color: #fca5a5; font-weight: bold; }
        tr:hover { background-color: #334155; }
    </style>
</head>
<body>

    <header>
        <div>
            <h1>🚦 Secure Smart Traffic Control Center</h1>
            <p style="color: #94a3b8; font-size: 0.85rem;">Real-time Monitoring & Security Event Logging</p>
        </div>
        <div class="user-info">
            Logged in as: <strong><?= htmlspecialchars($displayName) ?></strong> (<?= htmlspecialchars($roleName) ?>)
            <a href="logout.php">Logout</a>
        </div>
    </header>

    <!-- Operation Mode Bar -->
    <div class="mode-container">
        <div>
            <span style="color: #94a3b8; font-size: 0.9rem; margin-right: 10px;">Operation Mode:</span>
            <span id="modeStatusBadge" class="mode-badge mode-auto">Checking...</span>
            <span id="cycleTimerBadge" style="margin-left: 15px; background: #0f172a; color: #38bdf8; border: 1px solid #0284c7; padding: 6px 14px; border-radius: 20px; font-weight: bold; font-size: 0.85rem;">
                ⏱️ Phase Timer: --s
            </span>
        </div>
        <?php if ($isAdmin): ?>
        <div>
            <button class="btn-mode btn-auto-toggle" onclick="toggleMode(false)">🤖 Resume Automatic Cycle</button>
            <button class="btn-mode btn-manual-toggle" onclick="toggleMode(true)">🛠 Enable Manual Override</button>
        </div>
        <?php endif; ?>
    </div>

    <!-- Real-time Threat Warning Banner with Interactive Acknowledgment -->
    <div id="alertBanner" class="alert-banner">
        <span>⚠️ <strong>CRITICAL ALERT:</strong> Active Cyberattack Scenario / Security Threat Detected! Check Security Audit Logs below.</span>
        <?php if ($isAdmin): ?>
            <button class="btn-dismiss-alert" onclick="acknowledgeAlert()">
                ✖ Acknowledge & Dismiss
            </button>
        <?php endif; ?>
    </div>

    <div class="container">
        <div>
            <!-- Live Camera Feed Stream -->
            <div class="card" style="margin-bottom: 20px; padding: 15px; text-align: center;">
                <h3 style="color: #38bdf8; margin-bottom: 10px;">📷 Live OpenCV Camera Feed</h3>
                <div style="width: 100%; max-width: 640px; margin: 0 auto; overflow: hidden; border-radius: 8px; border: 2px solid #334155;">
                    <img src="http://127.0.0.1:5000/video_feed" 
                         alt="Live Camera Stream Disconnected" 
                         style="width: 100%; height: auto; display: block;"
                         onerror="this.onerror=null; this.src='https://via.placeholder.com/640x480/1e293b/ef4444?text=Camera+Feed+Offline';">
                </div>
            </div>

            <h2 style="margin-bottom: 15px; font-size: 1.2rem; color: #cbd5e1;">Live Junction Status</h2>
            <div class="junction-grid" id="trafficGrid"></div>
        </div>

        <!-- Security Audit Logs Section with Live Search & Filter Bar -->
        <div class="logs-section">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px; flex-wrap: wrap; gap: 8px;">
                <h3 style="color: #38bdf8; margin: 0;">🛡️ Security Audit Logs</h3>
                
                <div style="display: flex; gap: 6px;">
                    <input type="text" id="logSearchInput" onkeyup="filterLogs()" placeholder="🔍 Search event, user..." 
                           style="background: #0f172a; color: #f8fafc; border: 1px solid #334155; border-radius: 6px; padding: 4px 8px; font-size: 0.8rem; width: 140px;">
                    
                    <select id="logTypeFilter" onchange="filterLogs()" 
                            style="background: #0f172a; color: #f8fafc; border: 1px solid #334155; border-radius: 6px; padding: 4px 6px; font-size: 0.8rem;">
                        <option value="ALL">All Events</option>
                        <option value="ALERT">Alerts Only</option>
                        <option value="LOGIN">Logins</option>
                        <option value="OVERRIDE">Overrides</option>
                    </select>
                </div>
            </div>

            <table>
                <thead>
                    <tr>
                        <th>Time</th>
                        <th>Event</th>
                        <th>User</th>
                    </tr>
                </thead>
                <tbody id="logsTableBody"></tbody>
            </table>
        </div>
    </div>

    <script>
        const isAdmin = <?= $isAdmin ? 'true' : 'false' ?>;
        let isMaintenanceActive = false;
        let countdownValue = 0;
        let isAlertAcknowledged = false;
        let rawLogsCache = []; // Global cache for instant real-time filtering

        async function fetchTrafficData() {
            try {
                const response = await fetch('api/get_status.php');
                const data = await response.json();

                // 1. Update Mode Badge & Phase Timer State
                if (data.maintenance_mode !== undefined) {
                    isMaintenanceActive = (data.maintenance_mode === 1 || data.maintenance_mode === "1");
                    updateModeBadge(isMaintenanceActive);
                }

                const timerBadge = document.getElementById('cycleTimerBadge');
                if (timerBadge) {
                    if (isMaintenanceActive) {
                        timerBadge.style.display = 'none';
                    } else {
                        timerBadge.style.display = 'inline-block';
                        if (data.remaining_seconds !== undefined) {
                            countdownValue = data.remaining_seconds;
                            timerBadge.innerText = `⏱️ Phase Timer: ${countdownValue}s`;
                        }
                    }
                }

                // 2. Status Check & Visualizer Rendering
                if (data.status && data.status.toUpperCase() === 'SUCCESS') {
                    if (data.traffic) renderTrafficCards(data.traffic);
                    if (data.logs) renderLogs(data.logs);
                }
            } catch (error) {
                console.error('Error fetching data:', error);
            }
        }

        function updateModeBadge(isManual) {
            const badge = document.getElementById('modeStatusBadge');
            if (badge) {
                if (isManual) {
                    badge.className = 'mode-badge mode-manual';
                    badge.innerText = '🛠️ Manual Override Mode';
                } else {
                    badge.className = 'mode-badge mode-auto';
                    badge.innerText = '🤖 Dynamic Automatic Cycle';
                }
            }
        }

        function renderTrafficCards(traffic) {
            const grid = document.getElementById('trafficGrid');
            if (!grid) return;
            grid.innerHTML = '';

            traffic.forEach(road => {
                const isRed = road.current_phase === 'RED' ? 'active' : '';
                const isYellow = road.current_phase === 'YELLOW' ? 'active' : '';
                const isGreen = road.current_phase === 'GREEN' ? 'active' : '';

                let badgeClass = 'badge-low';
                if (road.congestion_level === 'MEDIUM') badgeClass = 'badge-medium';
                if (road.congestion_level === 'HIGH') badgeClass = 'badge-high';

                let adminControls = '';
                if (isAdmin) {
                    const disabledAttr = !isMaintenanceActive ? 'disabled' : '';
                    const titleHelp = !isMaintenanceActive ? 'title="Enable Manual Override mode to use signal controls"' : '';
                    
                    adminControls = `
                        <div class="controls" ${titleHelp}>
                            <button class="btn-override btn-red" ${disabledAttr} onclick="triggerOverride('${road.road_name}', 'RED')">RED</button>
                            <button class="btn-override btn-yellow" ${disabledAttr} onclick="triggerOverride('${road.road_name}', 'YELLOW')">YEL</button>
                            <button class="btn-override btn-green" ${disabledAttr} onclick="triggerOverride('${road.road_name}', 'GREEN')">GRN</button>
                        </div>
                    `;
                }

                grid.innerHTML += `
                    <div class="card">
                        <h3>${road.road_name}</h3>
                        <div class="traffic-light">
                            <div class="bulb red ${isRed}"></div>
                            <div class="bulb yellow ${isYellow}"></div>
                            <div class="bulb green ${isGreen}"></div>
                        </div>
                        <div>Density: <span class="badge ${badgeClass}">${road.congestion_level}</span></div>
                        ${adminControls}
                    </div>
                `;
            });
        }

        function renderLogs(logs) {
            rawLogsCache = logs;
            filterLogs();
        }

        function filterLogs() {
            const tableBody = document.getElementById('logsTableBody');
            const alertBanner = document.getElementById('alertBanner');
            const searchQuery = document.getElementById('logSearchInput').value.toLowerCase();
            const typeFilter = document.getElementById('logTypeFilter').value;

            if (!tableBody) return;
            tableBody.innerHTML = '';

            let alertActive = false;

            rawLogsCache.forEach(log => {
                const timeStr = log.time_recorded ? log.time_recorded.split(' ')[1] : '--:--';
                const userStr = log.username ? log.username : 'System';
                const eventType = log.event_type || '';
                
                const isAlert = eventType.includes('ALERT') || 
                                eventType.includes('Unauthorized') || 
                                eventType.includes('CRITICAL');

                if (isAlert) alertActive = true;

                // Category Dropdown Filter Logic
                let matchesType = true;
                if (typeFilter === 'ALERT') matchesType = isAlert;
                else if (typeFilter === 'LOGIN') matchesType = eventType.toLowerCase().includes('login') || eventType.toLowerCase().includes('logout');
                else if (typeFilter === 'OVERRIDE') matchesType = eventType.toLowerCase().includes('override') || eventType.toLowerCase().includes('manual');

                // Text Search Filter Logic
                const matchesSearch = eventType.toLowerCase().includes(searchQuery) || 
                                      userStr.toLowerCase().includes(searchQuery);

                if (matchesType && matchesSearch) {
                    const rowClass = isAlert ? 'class="alert-row"' : '';
                    tableBody.innerHTML += `
                        <tr ${rowClass}>
                            <td>${timeStr}</td>
                            <td><strong>${eventType}</strong></td>
                            <td>${userStr}</td>
                        </tr>
                    `;
                }
            });

            // Threat banner status check
            if (alertBanner) {
                if (alertActive && !isAlertAcknowledged) {
                    alertBanner.style.display = 'flex';
                } else {
                    alertBanner.style.display = 'none';
                }
            }
        }

        // Interactive Alert Dismissal by Administrators
        async function acknowledgeAlert() {
            try {
                const res = await fetch('api/acknowledge_alert.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' }
                });
                const data = await res.json();
                
                if (data.status === 'SUCCESS') {
                    isAlertAcknowledged = true;
                    document.getElementById('alertBanner').style.display = 'none';
                    fetchTrafficData();
                } else {
                    alert('Error acknowledging alert: ' + data.message);
                }
            } catch (err) {
                console.error('Acknowledge Error:', err);
            }
        }

        async function triggerOverride(roadName, targetPhase) {
            try {
                const res = await fetch('api/maintenance_control.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ 
                        action: 'SET_PHASE',
                        road_name: roadName, 
                        current_phase: targetPhase 
                    })
                });
                const data = await res.json();
                if (data.status !== 'SUCCESS') {
                    alert('Override Error: ' + data.message);
                }
                fetchTrafficData();
            } catch (err) {
                console.error(err);
            }
        }

        function toggleMode(enableManual) {
            const actionStr = enableManual ? 'ENABLE_MANUAL' : 'DISABLE_MANUAL';
    
            fetch('api/maintenance_control.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ action: actionStr })
            })
            .then(res => res.json())
            .then(data => {
                if (data.status === 'SUCCESS') {
                    fetchTrafficData();
                } else {
                    alert('Mode Toggle Error: ' + data.message);
                }
            })
            .catch(err => console.error('Mode toggle error:', err));
        }

        // Ticks down phase timer smoothly every 1 second
        setInterval(() => {
            const timerBadge = document.getElementById('cycleTimerBadge');
            if (timerBadge && !isMaintenanceActive && countdownValue > 0) {
                countdownValue--;
                timerBadge.innerText = `⏱️ Phase Timer: ${countdownValue}s`;
            }
        }, 1000);

        // Initial Data Fetch & Poll every 2 seconds
        fetchTrafficData();
        setInterval(fetchTrafficData, 2000);
    </script>
</body>
</html>