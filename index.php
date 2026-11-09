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
    <!-- Include Chart.js for real-time traffic density trends -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; }
        body { background-color: #0f172a; color: #f8fafc; padding: 20px; }
        
        header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; border-bottom: 2px solid #334155; padding-bottom: 15px; }
        header h1 { color: #38bdf8; font-size: 1.8rem; }
        .user-info { text-align: right; font-size: 0.9rem; color: #94a3b8; }
        .user-info a { color: #ef4444; text-decoration: none; margin-left: 10px; font-weight: bold; }

        /* Telemetry & Dynamic Heartbeat Badges */
        .telemetry-bar { display: flex; gap: 10px; margin-top: 5px; }
        .badge-telemetry { font-size: 0.75rem; padding: 2px 8px; border-radius: 12px; font-weight: bold; background: #1e293b; border: 1px solid #334155; transition: all 0.3s ease; }
        .badge-online { color: #34d399; border-color: #059669; background: #064e3b; }
        .badge-offline { color: #fca5a5; border-color: #dc2626; background: #451a1a; }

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

        /* 2x2 Balanced Grid Layout */
        .dashboard-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; max-width: 1400px; margin: 0 auto; }
        .panel-card { background: #1e293b; border-radius: 10px; padding: 18px; border: 1px solid #334155; display: flex; flex-direction: column; }
        .panel-card h3 { color: #38bdf8; margin-bottom: 12px; font-size: 1.1rem; }

        /* Traffic Light & Junction Styling */
        .junction-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 10px; flex-grow: 1; }
        .card-junction { background: #0f172a; border-radius: 8px; padding: 10px; text-align: center; border: 1px solid #334155; }
        .card-junction h4 { color: #f1f5f9; font-size: 0.95rem; margin-bottom: 8px; }
        
        .traffic-light { background: #000; width: 55px; height: 140px; margin: 5px auto; border-radius: 12px; display: flex; flex-direction: column; justify-content: space-around; align-items: center; padding: 6px; border: 2px solid #475569; }
        .bulb { width: 32px; height: 32px; border-radius: 50%; background-color: #151c2c; transition: background-color 0.4s ease, box-shadow 0.4s ease; }
        
        .bulb.red.active { background-color: #ef4444; box-shadow: 0 0 18px #ef4444; }
        .bulb.yellow.active { background-color: #eab308; box-shadow: 0 0 18px #eab308; }
        .bulb.green.active { background-color: #22c55e; box-shadow: 0 0 18px #22c55e; }

        .badge { display: inline-block; padding: 3px 8px; border-radius: 12px; font-size: 0.75rem; font-weight: bold; margin-top: 4px; }
        .badge-low { background-color: #065f46; color: #34d399; }
        .badge-medium { background-color: #854d0e; color: #fde047; }
        .badge-high { background-color: #991b1b; color: #fca5a5; }

        .controls { margin-top: 8px; display: flex; justify-content: center; gap: 4px; }
        .btn-override { padding: 3px 6px; border: none; border-radius: 4px; font-weight: bold; cursor: pointer; font-size: 0.7rem; }
        .btn-red { background: #7f1d1d; color: #fca5a5; }
        .btn-yellow { background: #713f12; color: #fde047; }
        .btn-green { background: #14532d; color: #86efac; }
        .btn-override:hover { opacity: 0.8; }
        .btn-override:disabled { opacity: 0.3; cursor: not-allowed; }

        /* Security Audit Logs Styling */
        table { width: 100%; border-collapse: collapse; font-size: 0.82rem; }
        th, td { padding: 6px 8px; text-align: left; border-bottom: 1px solid #334155; }
        th { color: #94a3b8; font-weight: 600; }
        tr.alert-row { background-color: #451a1a; color: #fca5a5; font-weight: bold; }
        tr:hover { background-color: #334155; }
    </style>
</head>
<body>

    <header>
        <div>
            <h1>🚦 Secure Smart Traffic Control Center</h1>
            <div class="telemetry-bar">
                <span id="esp32Badge" class="badge-telemetry badge-offline">🔴 ESP32 Node: OFFLINE</span>
                <span id="visionBadge" class="badge-telemetry badge-offline">🔴 Vision Stream: OFFLINE</span>
            </div>
        </div>
        <div class="user-info">
            Logged in as: <strong><?= htmlspecialchars($displayName) ?></strong> 
            <span style="background: #38bdf8; color: #0f172a; padding: 2px 6px; border-radius: 4px; font-weight: bold; font-size: 0.75rem; margin-left: 4px;">
                <?= htmlspecialchars($roleName) ?>
            </span>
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

    <!-- 2x2 Balanced Grid Layout Container -->
    <div class="dashboard-grid">
        
        <!-- Top-Left: Live Camera Feed Stream -->
        <div class="panel-card">
            <h3>📷 Live OpenCV Camera Feed</h3>
            <div style="width: 100%; height: 100%; min-height: 260px; overflow: hidden; border-radius: 8px; border: 2px solid #334155; background: #000; display: flex; align-items: center; justify-content: center;">
                <img src="http://127.0.0.1:5000/video_feed" 
                     alt="Live Camera Stream Disconnected" 
                     style="width: 100%; height: auto; max-height: 280px; object-fit: contain; display: block;"
                     onerror="this.onerror=null; this.src='https://via.placeholder.com/640x480/1e293b/ef4444?text=Camera+Feed+Offline';">
            </div>
        </div>

        <!-- Top-Right: Live Junction Status & Signal Light Visualizers -->
        <div class="panel-card">
            <h3>🚦 Live Junction Status</h3>
            <div class="junction-grid" id="trafficGrid"></div>
        </div>

        <!-- Bottom-Left: Security Audit Logs with Day, Date, Time, Details, Search & Filter -->
        <div class="panel-card">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 10px; flex-wrap: wrap; gap: 6px;">
                <h3 style="margin: 0;">🛡️ Security Audit Logs</h3>
                
                <div style="display: flex; gap: 6px;">
                    <input type="text" id="logSearchInput" onkeyup="filterLogs()" placeholder="🔍 Search event, details, user..." 
                           style="background: #0f172a; color: #f8fafc; border: 1px solid #334155; border-radius: 6px; padding: 4px 8px; font-size: 0.78rem; width: 160px;">
                    
                    <select id="logTypeFilter" onchange="filterLogs()" 
                            style="background: #0f172a; color: #f8fafc; border: 1px solid #334155; border-radius: 6px; padding: 4px 6px; font-size: 0.78rem;">
                        <option value="ALL">All Events</option>
                        <option value="ALERT">Alerts Only</option>
                        <option value="LOGIN">Logins</option>
                        <option value="OVERRIDE">Overrides</option>
                    </select>
                </div>
            </div>

            <div style="max-height: 200px; overflow-y: auto;">
                <table>
                    <thead>
                        <tr>
                            <th style="width: 25%;">Date & Time</th>
                            <th style="width: 20%;">Event</th>
                            <th style="width: 40%;">Details</th>
                            <th style="width: 15%;">User</th>
                        </tr>
                    </thead>
                    <tbody id="logsTableBody"></tbody>
                </table>
            </div>
        </div>

        <!-- Bottom-Right: Real-time Traffic Density Analytics Chart -->
        <div class="panel-card">
            <h3>📊 Real-Time Density Analytics</h3>
            <div style="position: relative; height: 200px; width: 100%;">
                <canvas id="trafficDensityChart"></canvas>
            </div>
        </div>

    </div>

    <script>
        const isAdmin = <?= $isAdmin ? 'true' : 'false' ?>;
        let isMaintenanceActive = false;
        let countdownValue = 0;
        let isAlertAcknowledged = false;
        let rawLogsCache = [];

        // Chart.js Setup for Density Trends
        let densityChart;
        const maxChartDataPoints = 10;
        const chartLabels = [];
        const dataRoadA = [], dataRoadB = [], dataRoadC = [];

        function initChart() {
            const ctx = document.getElementById('trafficDensityChart').getContext('2d');
            densityChart = new Chart(ctx, {
                type: 'line',
                data: {
                    labels: chartLabels,
                    datasets: [
                        { label: 'Road A', data: dataRoadA, borderColor: '#ef4444', tension: 0.3, borderWidth: 2 },
                        { label: 'Road B', data: dataRoadB, borderColor: '#eab308', tension: 0.3, borderWidth: 2 },
                        { label: 'Road C', data: dataRoadC, borderColor: '#22c55e', tension: 0.3, borderWidth: 2 }
                    ]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    scales: {
                        y: {
                            min: 0, max: 3,
                            ticks: {
                                stepSize: 1,
                                callback: val => ['NONE', 'LOW', 'MEDIUM', 'HIGH'][val] || ''
                            },
                            grid: { color: '#334155' }
                        },
                        x: { grid: { color: '#334155' } }
                    },
                    plugins: { legend: { labels: { color: '#94a3b8', font: { size: 10 } } } }
                }
            });
        }

        function updateChart(traffic) {
            if (!densityChart) return;
            const nowStr = new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit', second: '2-digit' });
            
            const densityMap = { 'LOW': 1, 'MEDIUM': 2, 'HIGH': 3 };

            traffic.forEach(road => {
                const val = densityMap[road.congestion_level] || 1;
                if (road.road_name === 'Road A') dataRoadA.push(val);
                if (road.road_name === 'Road B') dataRoadB.push(val);
                if (road.road_name === 'Road C') dataRoadC.push(val);
            });

            chartLabels.push(nowStr);

            if (chartLabels.length > maxChartDataPoints) {
                chartLabels.shift();
                dataRoadA.shift();
                dataRoadB.shift();
                dataRoadC.shift();
            }

            densityChart.update();
        }

        // Dynamic Vision Stream Status Ping
        async function checkVisionStream() {
            const visionBadge = document.getElementById('visionBadge');
            if (!visionBadge) return;

            try {
                const controller = new AbortController();
                const timeoutId = setTimeout(() => controller.abort(), 1500);

                await fetch('http://127.0.0.1:5000/video_feed', { 
                    method: 'HEAD', 
                    mode: 'no-cors',
                    signal: controller.signal 
                });
                clearTimeout(timeoutId);

                visionBadge.className = 'badge-telemetry badge-online';
                visionBadge.innerHTML = '🟢 Vision Stream: ACTIVE @ 5000';
            } catch (err) {
                visionBadge.className = 'badge-telemetry badge-offline';
                visionBadge.innerHTML = '🔴 Vision Stream: OFFLINE';
            }
        }

        async function fetchTrafficData() {
            try {
                const response = await fetch('api/get_status.php');
                const data = await response.json();

                // 1. ESP32 Dynamic Heartbeat Check
                const esp32Badge = document.getElementById('esp32Badge');
                if (esp32Badge) {
                    if (data.esp32_online) {
                        esp32Badge.className = 'badge-telemetry badge-online';
                        esp32Badge.innerHTML = '🟢 ESP32 Node: ONLINE';
                    } else {
                        esp32Badge.className = 'badge-telemetry badge-offline';
                        esp32Badge.innerHTML = '🔴 ESP32 Node: OFFLINE';
                    }
                }

                // 2. Update Mode Badge & Phase Timer State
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

                // 3. Status Check, Visualizer & Analytics Chart Updates
                if (data.status && data.status.toUpperCase() === 'SUCCESS') {
                    if (data.traffic) {
                        renderTrafficCards(data.traffic);
                        updateChart(data.traffic);
                    }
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
                    <div class="card-junction">
                        <h4>${road.road_name}</h4>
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
            const searchQuery = document.getElementById('logSearchInput') ? document.getElementById('logSearchInput').value.toLowerCase() : '';
            const typeFilter = document.getElementById('logTypeFilter') ? document.getElementById('logTypeFilter').value : 'ALL';

            if (!tableBody) return;
            tableBody.innerHTML = '';

            let lastAlertTime = 0;
            let lastAckTime = 0;

            // 1. Evaluate event timestamps from rawLogsCache
            rawLogsCache.forEach(log => {
                const eventType = log.event_type || '';
                const logTime = log.time_recorded ? new Date(log.time_recorded.replace(/-/g, '/')).getTime() : 0;

                const isAlert = eventType.includes('ALERT') || 
                                eventType.includes('Unauthorized') || 
                                eventType.includes('CRITICAL');

                if (isAlert && eventType !== 'ALERT_ACKNOWLEDGED') {
                    if (logTime > lastAlertTime) lastAlertTime = logTime;
                }

                if (eventType === 'ALERT_ACKNOWLEDGED') {
                    if (logTime > lastAckTime) lastAckTime = logTime;
                }
            });

            // 2. A threat is active only if the latest threat occurs after the last acknowledgment
            const isThreatActive = (lastAlertTime > 0) && (lastAlertTime > lastAckTime);

            // 3. Render log table rows with Day, Date, Time, Event, Details, and User
            rawLogsCache.forEach(log => {
                let timeStr = '--:--';
                if (log.time_recorded) {
                    const dateObj = new Date(log.time_recorded.replace(/-/g, '/'));
                    if (!isNaN(dateObj)) {
                        const dayName = dateObj.toLocaleDateString('en-US', { weekday: 'short' });
                        const dayNum = dateObj.getDate();
                        const monthName = dateObj.toLocaleDateString('en-US', { month: 'short' });
                        const clockTime = dateObj.toTimeString().split(' ')[0];
                        
                        timeStr = `${dayName}, ${dayNum} ${monthName} ${clockTime}`;
                    } else {
                        timeStr = log.time_recorded;
                    }
                }

                const userStr = log.username ? log.username : 'System';
                const eventType = log.event_type || '';
                const detailsStr = log.details ? log.details : 'N/A';

                const isAlertRow =  eventType.includes('ALERT') || 
                                    eventType.includes('Unauthorized') || 
                                    eventType.includes('CRITICAL');

                let matchesType = true;
                if (typeFilter === 'ALERT') matchesType = isAlertRow;
                else if (typeFilter === 'LOGIN') matchesType = eventType.toLowerCase().includes('login') || eventType.toLowerCase().includes('logout');
                else if (typeFilter === 'OVERRIDE') matchesType = eventType.toLowerCase().includes('override') || eventType.toLowerCase().includes('manual');

                const matchesSearch =   eventType.toLowerCase().includes(searchQuery) || 
                                        detailsStr.toLowerCase().includes(searchQuery) ||
                                        userStr.toLowerCase().includes(searchQuery) ||
                                        timeStr.toLowerCase().includes(searchQuery);

                if (matchesType && matchesSearch) {
                    const rowClass = isAlertRow ? 'class="alert-row"' : '';
                    tableBody.innerHTML += `
                        <tr ${rowClass}>
                            <td style="white-space: nowrap;">${timeStr}</td>
                            <td><strong>${eventType}</strong></td>
                            <td style="color: #cbd5e1; font-size: 0.8rem;">${detailsStr}</td>
                            <td>${userStr}</td>
                        </tr>
                    `;
                }
            });

            // 4. Update banner state dynamically
            if (alertBanner) {
                if (isThreatActive && !isAlertAcknowledged) {
                    alertBanner.style.display = 'flex';
                } else {
                    alertBanner.style.display = 'none';
                }
            }
        }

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

        // Initialize Chart, Polling, and Vision Stream Health Check
        window.addEventListener('DOMContentLoaded', () => {
            initChart();
            fetchTrafficData();
            checkVisionStream();
            
            setInterval(fetchTrafficData, 2000);
            setInterval(checkVisionStream, 3000);
            
            // 1-second phase countdown timer tick
            setInterval(() => {
                const timerBadge = document.getElementById('cycleTimerBadge');
                if (timerBadge && !isMaintenanceActive && countdownValue > 0) {
                    countdownValue--;
                    timerBadge.innerText = `⏱️ Phase Timer: ${countdownValue}s`;
                }
            }, 1000);
        });
    </script>
</body>
</html>