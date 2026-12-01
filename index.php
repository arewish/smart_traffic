<?php
require_once __DIR__ . '/config/security.php';
secure_session_start();
if (!is_logged_in()) {
    header('Location: login.php');
    exit();
}

// Defence-in-depth response headers
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');        // dashboard cannot be framed (clickjacking)
header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store');      // Back button after logout does not show a cached dashboard

$isAdmin = (isset($_SESSION['role_name']) && $_SESSION['role_name'] === 'Administrator') ||
           (isset($_SESSION['role']) && $_SESSION['role'] === 'Administrator');
$isOperator = (isset($_SESSION['role_name']) && $_SESSION['role_name'] === 'Operator') ||
              (isset($_SESSION['role']) && $_SESSION['role'] === 'Operator');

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
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.js"></script>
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

        /* Interactive 4-Corner Polygon ROI Overlay */
        .camera-wrapper { position: relative; width: 100%; max-width: 640px; aspect-ratio: 4 / 3; margin: 0 auto; border-radius: 8px; border: 2px solid #334155; background: #000; overflow: hidden; }
        .camera-wrapper img { width: 100%; height: 100%; object-fit: fill; display: block; user-select: none; }
        .roi-overlay-layer { position: absolute; inset: 0; display: none; }
        .roi-overlay-layer.active { display: block; background: rgba(15, 23, 42, 0.15); }
        .roi-svg { width: 100%; height: 100%; display: block; }
        .roi-poly { stroke-width: 2.5; stroke-dasharray: 6 4; cursor: move; }
        .roi-poly[data-road="Road A"] { stroke: #ef4444; fill: rgba(239, 68, 68, 0.20); }
        .roi-poly[data-road="Road B"] { stroke: #eab308; fill: rgba(234, 179, 8, 0.20); }
        .roi-poly[data-road="Road C"] { stroke: #22c55e; fill: rgba(34, 197, 94, 0.20); }
        .roi-vertex { fill: #f8fafc; stroke: #0284c7; stroke-width: 2.5; cursor: grab; }
        .roi-vertex:active { cursor: grabbing; fill: #38bdf8; }
        .roi-svg-label { fill: #f8fafc; font-size: 13px; font-weight: bold; paint-order: stroke; stroke: #0f172a; stroke-width: 4px; pointer-events: none; }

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
            Logged in as: <strong><?= e((string) $displayName) ?></strong> 
            <span style="background: #38bdf8; color: #0f172a; padding: 2px 6px; border-radius: 4px; font-weight: bold; font-size: 0.75rem; margin-left: 4px;">
                <?= e((string) $roleName) ?>
            </span>
            <?php if ($isAdmin): ?><a href="add_user.php" style="color: #38bdf8;">+ Add User</a><?php endif; ?>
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
            <span id="operatorLockoutNotice" style="display: none; margin-left: 12px; background: #451a1a; color: #fca5a5; border: 1px solid #dc2626; padding: 6px 12px; border-radius: 20px; font-weight: bold; font-size: 0.82rem;">
                🔒 Emergency Lockout Active (Admin Locked Manual Controls)
            </span>
        </div>
        <?php if ($isOperator): ?>
        <div>
            <button id="btnAutoMode" class="btn-mode btn-auto-toggle" onclick="toggleMode(false)">🤖 Resume Automatic Cycle</button>
            <button id="btnManualMode" class="btn-mode btn-manual-toggle" onclick="toggleMode(true)">🛠 Enable Manual Override</button>
        </div>
        <?php endif; ?>
    </div>

    <!-- Real-time Threat Warning Banner with Interactive Acknowledgment -->
    <div id="alertBanner" class="alert-banner">
        <span>⚠️ <strong>CRITICAL ALERT:</strong> Active Cyberattack Scenario / Security Threat Detected! Check Security Audit Logs below.</span>
        <?php if ($isAdmin): ?>
            <button class="btn-dismiss-alert" onclick="acknowledgeAlert()">
                ✖ Acknowledge &amp; Dismiss
            </button>
        <?php endif; ?>
    </div>

    <!-- 2x2 Balanced Grid Layout Container -->
    <div class="dashboard-grid">
        
<!-- Top-Left: Live Camera Feed Stream + Admin Interactive ROI Adjuster -->
        <div class="panel-card">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 10px; flex-wrap: wrap; gap: 6px;">
                <h3 style="margin: 0;">📷 Live OpenCV Camera Feed</h3>
                <?php if ($isAdmin): ?>
                <div style="display: flex; gap: 6px;">
                    <button type="button" id="btnToggleRoiEdit" class="btn-mode" style="background: #0284c7; color: white; padding: 4px 10px; font-size: 0.78rem;" onclick="toggleRoiEditor()">
                        🎯 Adjust ROI Boxes
                    </button>
                    <button type="button" class="btn-mode" style="background: #334155; color: #f8fafc; padding: 4px 10px; font-size: 0.78rem;" onclick="recalibrateEmptyRoad()">
                        🔄 Reset Empty Road
                    </button>
                </div>
                <?php endif; ?>
            </div>

            <div class="camera-wrapper" id="cameraWrapper">
                <img src="http://127.0.0.1:5000/video_feed"
                     alt="Live Camera Stream Disconnected"
                     onerror="this.onerror=null; this.src='data:image/svg+xml;charset=utf-8,%3Csvg xmlns=%27http://www.w3.org/2000/svg%27 width=%27640%27 height=%27480%27%3E%3Crect width=%27100%25%27 height=%27100%25%27 fill=%27%231e293b%27/%3E%3Ctext x=%2750%25%27 y=%2750%25%27 fill=%27%23ef4444%27 font-family=%27sans-serif%27 font-size=%2728%27 text-anchor=%27middle%27%3ECamera Feed Offline%3C/text%3E%3C/svg%3E';">

                <?php if ($isAdmin): ?>
                <div class="roi-overlay-layer" id="roiOverlayLayer">
                    <svg class="roi-svg" id="roiSvg" viewBox="0 0 640 480" preserveAspectRatio="none">
                        <polygon class="roi-poly" data-road="Road A" id="poly-Road A"></polygon>
                        <polygon class="roi-poly" data-road="Road B" id="poly-Road B"></polygon>
                        <polygon class="roi-poly" data-road="Road C" id="poly-Road C"></polygon>
                        <text class="roi-svg-label" id="label-Road A">Road A</text>
                        <text class="roi-svg-label" id="label-Road B">Road B</text>
                        <text class="roi-svg-label" id="label-Road C">Road C</text>
                        <g id="roiHandlesGroup"></g>
                    </svg>
                </div>
                <?php endif; ?>
            </div>

            <?php if ($isAdmin): ?>
            <div id="roiEditorToolbar" style="display: none; margin-top: 10px; padding: 10px; background: #0f172a; border: 1px solid #334155; border-radius: 8px;">
                <div style="display: flex; gap: 8px; align-items: center; flex-wrap: wrap; justify-content: space-between;">
                    <div style="display: flex; gap: 8px; align-items: center;">
                        <label style="font-size: 0.75rem; color: #94a3b8;">Low Px:</label>
                        <input type="number" id="roiLowPx" value="2000" min="100" max="50000" style="width: 75px; padding: 4px 6px; border-radius: 4px; border: 1px solid #334155; background: #1e293b; color: #f8fafc; font-size: 0.78rem;">
                        <label style="font-size: 0.75rem; color: #94a3b8;">High Px:</label>
                        <input type="number" id="roiHighPx" value="8000" min="500" max="100000" style="width: 75px; padding: 4px 6px; border-radius: 4px; border: 1px solid #334155; background: #1e293b; color: #f8fafc; font-size: 0.78rem;">
                    </div>
                    <button type="button" class="btn-mode" style="background: #059669; color: white; padding: 5px 12px; font-size: 0.78rem;" onclick="saveRoiBoxes()">
                        💾 Save ROI Layout
                    </button>
                </div>
                <div id="roiFeedback" style="margin-top: 6px; font-size: 0.78rem; color: #38bdf8;">
                    Drag each colored box over its road lane on your mockup, drag the white corner to resize, then click Save.
                </div>
            </div>
            <?php endif; ?>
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
                        <option value="OVERRIDE">Overrides &amp; Modes</option>
                    </select>
                </div>
            </div>

            <div style="max-height: 200px; overflow-y: auto;">
                <table>
                    <thead>
                        <tr>
                            <th style="width: 25%;">Date &amp; Time</th>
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

<?php if ($isAdmin): ?>
    <!-- Administrator Governance & Security Control Grid -->
    <div class="dashboard-grid" style="margin-top: 20px;">
        
        <!-- Admin Card 1: Security Policy & Traffic Algorithm Tuning -->
        <div class="panel-card">
            <h3>⚙️ Security Policy &amp; Traffic Algorithm Tuning</h3>
            <p style="font-size: 0.82rem; color: #94a3b8; margin-bottom: 14px;">
                Configure automated brute-force defense thresholds and adaptive green-phase durations.
            </p>
            <form id="policyForm" onsubmit="savePolicies(event)" style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px; flex-grow: 1;">
                <div>
                    <label style="display: block; font-size: 0.78rem; color: #94a3b8; margin-bottom: 4px;">Max Failed Logins (1–10)</label>
                    <input type="number" id="cfgMaxAttempts" min="1" max="10" required
                           style="width: 100%; padding: 8px 10px; border-radius: 6px; border: 1px solid #334155; background: #0f172a; color: #f8fafc;">
                </div>
                <div>
                    <label style="display: block; font-size: 0.78rem; color: #94a3b8; margin-bottom: 4px;">Lockout Duration (Mins)</label>
                    <input type="number" id="cfgLockoutMins" min="1" max="1440" required
                           style="width: 100%; padding: 8px 10px; border-radius: 6px; border: 1px solid #334155; background: #0f172a; color: #f8fafc;">
                </div>
                <div>
                    <label style="display: block; font-size: 0.78rem; color: #94a3b8; margin-bottom: 4px;">Base Green Time (Sec)</label>
                    <input type="number" id="cfgBaseGreen" min="3" max="60" required
                           style="width: 100%; padding: 8px 10px; border-radius: 6px; border: 1px solid #334155; background: #0f172a; color: #f8fafc;">
                </div>
                <div>
                    <label style="display: block; font-size: 0.78rem; color: #94a3b8; margin-bottom: 4px;">High-Density Green (Sec)</label>
                    <input type="number" id="cfgExtendedGreen" min="3" max="120" required
                           style="width: 100%; padding: 8px 10px; border-radius: 6px; border: 1px solid #334155; background: #0f172a; color: #f8fafc;">
                </div>
                <div style="grid-column: span 2; margin-top: 4px;">
                    <button type="submit" class="btn-mode" style="width: 100%; background: #0284c7; color: white; padding: 9px 14px;">
                        💾 Save Policies &amp; Timings
                    </button>
                </div>
            </form>
            <div id="policyFeedback" style="margin-top: 10px; font-size: 0.82rem; display: none;"></div>
        </div>

        <!-- Admin Card 2: IoT Edge Device & M2M API Key Governance -->
        <div class="panel-card" style="justify-content: space-between;">
            <div>
                <h3>🔑 IoT Edge Device &amp; M2M API Key Governance</h3>
                <p style="font-size: 0.82rem; color: #94a3b8; margin-bottom: 14px;">
                    Manage the shared <code>X-API-KEY</code> secret used by OpenCV and ESP32 nodes. Rotating the key immediately revokes un-updated edge devices.
                </p>
                <label style="display: block; font-size: 0.78rem; color: #94a3b8; margin-bottom: 4px;">Active M2M Secret Key</label>
                <input type="text" id="activeApiKeyInput" readonly value="Loading..."
                       style="width: 100%; padding: 9px 12px; border-radius: 6px; border: 1px solid #334155; background: #0f172a; color: #38bdf8; font-family: monospace; font-size: 0.85rem; margin-bottom: 12px;">
            </div>

            <div>
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px;">
                    <button type="button" class="btn-mode" style="background: #334155; color: #f8fafc; padding: 9px 14px;" onclick="copyApiKey()">
                        📋 Copy Active Key
                    </button>
                    <button type="button" class="btn-mode" style="background: #d97706; color: white; padding: 9px 14px;" onclick="rotateApiKey()">
                        🔄 Rotate API Key
                    </button>
                </div>
                <div id="apiKeyFeedback" style="margin-top: 10px; font-size: 0.82rem; display: none;"></div>
            </div>
        </div>

        <!-- Admin Card 3: Emergency System Lockout (Master Fail-Safe) -->
        <div class="panel-card" style="justify-content: space-between;">
            <div>
                <h3>🚨 Emergency System Lockout (Fail-Safe)</h3>
                <p style="font-size: 0.82rem; color: #94a3b8; margin-bottom: 14px;">
                    Immediately revokes manual signal override privileges across all Operator accounts and forces the junction into safe Automatic Mode during a suspected insider breach or incident.
                </p>
                <div style="margin-bottom: 12px;">
                    <span style="font-size: 0.82rem; color: #94a3b8; margin-right: 8px;">Lockout State:</span>
                    <span id="emergencyLockBadge" class="mode-badge mode-auto">🔓 Normal Operations</span>
                </div>
            </div>

            <div>
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px;">
                    <button type="button" class="btn-mode" style="background: #dc2626; color: white; padding: 9px 14px;" onclick="setEmergencyLockout(true)">
                        🔒 Engage Lockout
                    </button>
                    <button type="button" class="btn-mode" style="background: #059669; color: white; padding: 9px 14px;" onclick="setEmergencyLockout(false)">
                        🔓 Release Lockout
                    </button>
                </div>
                <div id="lockoutFeedback" style="margin-top: 10px; font-size: 0.82rem; display: none;"></div>
            </div>
        </div>

        <!-- Admin Card 4: Account Lockout & Approval Queue -->
        <div class="panel-card">
            <h3>🛡️ Account Lockout &amp; Approval Queue</h3>
            <p style="font-size: 0.82rem; color: #94a3b8; margin-bottom: 10px;">
                Accounts locked by brute-force detection require explicit Administrator approval after cooldown before dashboard access is restored.
            </p>
            <div style="max-height: 160px; overflow-y: auto;">
                <table>
                    <thead>
                        <tr>
                            <th>User</th>
                            <th>Role</th>
                            <th>Status / Cooldown</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody id="lockedUsersTableBody">
                        <tr><td colspan="4" style="color: #94a3b8; text-align: center;">No locked accounts.</td></tr>
                    </tbody>
                </table>
            </div>
        </div>

    </div>
<?php endif; ?>

    <script>
        const isAdmin = <?= $isAdmin ? 'true' : 'false' ?>;
        const isOperator = <?= $isOperator ? 'true' : 'false' ?>;
        let isMaintenanceActive = false;
        let isManualLocked = false;
        let countdownValue = 0;
        let rawLogsCache = [];
        let policiesLoaded = false;

        // If the session has expired, every api/ call returns 401: send the user back to the login page
        const nativeFetch = window.fetch.bind(window);
        window.fetch = async function (resource, options) {
            const response = await nativeFetch(resource, options);
            if (response.status === 401 && typeof resource === 'string' && resource.startsWith('api/')) {
                window.location.href = 'login.php';
                return new Promise(() => {});   // stop the caller; the browser is leaving this page
            }
            return response;
        };

        // Escape text before it is placed into innerHTML (prevents stored XSS from audit-log content)
        function escapeHtml(value) {
            const map = { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' };
            return String(value === null || value === undefined ? '' : value).replace(/[&<>"']/g, ch => map[ch]);
        }

        function isAlertEvent(eventType) {
            return eventType.includes('ALERT') || eventType.includes('CRITICAL');
        }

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

                // 2. Update Mode Badge, Emergency Lockout State & Phase Timer
                if (data.maintenance_mode !== undefined) {
                    isMaintenanceActive = (data.maintenance_mode === 1 || data.maintenance_mode === "1");
                    updateModeBadge(isMaintenanceActive);
                }

                isManualLocked = (data.manual_locked === 1 || data.manual_locked === "1");

                // Update Admin Emergency Lockout Badge
                const lockBadge = document.getElementById('emergencyLockBadge');
                if (lockBadge) {
                    if (isManualLocked) {
                        lockBadge.className = 'mode-badge mode-manual';
                        lockBadge.innerText = '🔒 EMERGENCY LOCKOUT ACTIVE';
                    } else {
                        lockBadge.className = 'mode-badge mode-auto';
                        lockBadge.innerText = '🔓 Normal Operations';
                    }
                }

                // Update Operator Lockout Notice & Disable Mode Buttons if Locked
                const opNotice = document.getElementById('operatorLockoutNotice');
                const btnManual = document.getElementById('btnManualMode');
                if (opNotice) {
                    opNotice.style.display = isManualLocked ? 'inline-block' : 'none';
                }
                if (btnManual) {
                    btnManual.disabled = isManualLocked;
                    btnManual.style.opacity = isManualLocked ? '0.4' : '1';
                    btnManual.style.cursor = isManualLocked ? 'not-allowed' : 'pointer';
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

                // Populate Admin policy inputs once on initial load
                if (isAdmin && !policiesLoaded && data.policies) {
                    document.getElementById('cfgMaxAttempts').value = data.policies.lockout_max_attempts;
                    document.getElementById('cfgLockoutMins').value = data.policies.lockout_minutes;
                    document.getElementById('cfgBaseGreen').value = data.policies.base_green_sec;
                    document.getElementById('cfgExtendedGreen').value = data.policies.extended_green_sec;
                    policiesLoaded = true;

                    if (data.policies.roi_boxes) {
                        roiState = normalizeRoiState(data.policies.roi_boxes);
                        document.getElementById('roiLowPx').value = data.policies.roi_low_threshold || 2000;
                        document.getElementById('roiHighPx').value = data.policies.roi_high_threshold || 8000;
                        renderRoiBoxes();
                    }
                }

                if (isAdmin && data.policies && data.policies.api_key_hint && Date.now() > keyVisibleUntil) {
                    document.getElementById('activeApiKeyInput').value = data.policies.api_key_hint;
                }

                // Render Admin Locked Accounts Approval Queue
                if (isAdmin && data.locked_users !== undefined) {
                    renderLockedUsers(data.locked_users);
                }

                // 3. Status Check, Visualizer & Analytics Chart Updates
                if (data.status && data.status.toUpperCase() === 'SUCCESS') {
                    if (data.traffic) {
                        renderTrafficCards(data.traffic);
                        updateChart(data.traffic);
                    }
                    serverThreatActive = !!data.threat_active;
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
                const roadName = escapeHtml(road.road_name);
                const congestion = escapeHtml(road.congestion_level);
                const isRed = road.current_phase === 'RED' ? 'active' : '';
                const isYellow = road.current_phase === 'YELLOW' ? 'active' : '';
                const isGreen = road.current_phase === 'GREEN' ? 'active' : '';

                let badgeClass = 'badge-low';
                if (road.congestion_level === 'MEDIUM') badgeClass = 'badge-medium';
                if (road.congestion_level === 'HIGH') badgeClass = 'badge-high';

                let operatorControls = '';
                if (isOperator) {
                    const disabledAttr = (!isMaintenanceActive || isManualLocked) ? 'disabled' : '';
                    const titleHelp = isManualLocked
                        ? 'title="Emergency System Lockout engaged by Administrator"'
                        : (!isMaintenanceActive ? 'title="Enable Manual Override mode to use signal controls"' : '');
                    
                    operatorControls = `
                        <div class="controls" ${titleHelp}>
                            <button class="btn-override btn-red" ${disabledAttr} onclick="triggerOverride('${roadName}', 'RED')">RED</button>
                            <button class="btn-override btn-yellow" ${disabledAttr} onclick="triggerOverride('${roadName}', 'YELLOW')">YEL</button>
                            <button class="btn-override btn-green" ${disabledAttr} onclick="triggerOverride('${roadName}', 'GREEN')">GRN</button>
                        </div>
                    `;
                }

                grid.innerHTML += `
                    <div class="card-junction">
                        <h4>${roadName}</h4>
                        <div class="traffic-light">
                            <div class="bulb red ${isRed}"></div>
                            <div class="bulb yellow ${isYellow}"></div>
                            <div class="bulb green ${isGreen}"></div>
                        </div>
                        <div>Density: <span class="badge ${badgeClass}">${congestion}</span></div>
                        ${operatorControls}
                    </div>
                `;
            });
        }

        let serverThreatActive = false;
        let keyVisibleUntil = 0;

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

            // The server decides whether a threat is active (it checks the whole log, not just 25 rows)
            const isThreatActive = serverThreatActive;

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

                const isAlertRow = isAlertEvent(eventType);

                let matchesType = true;
                if (typeFilter === 'ALERT') matchesType = isAlertRow;
                else if (typeFilter === 'LOGIN') matchesType = eventType.toLowerCase().includes('login') || eventType.toLowerCase().includes('logout');
                else if (typeFilter === 'OVERRIDE') matchesType = eventType.toLowerCase().includes('override') || eventType.toLowerCase().includes('manual') || eventType.toLowerCase().includes('mode_');

                const matchesSearch =   eventType.toLowerCase().includes(searchQuery) || 
                                        detailsStr.toLowerCase().includes(searchQuery) ||
                                        userStr.toLowerCase().includes(searchQuery) ||
                                        timeStr.toLowerCase().includes(searchQuery);

                if (matchesType && matchesSearch) {
                    const rowClass = isAlertRow ? 'class="alert-row"' : '';
                    tableBody.innerHTML += `
                        <tr ${rowClass}>
                            <td style="white-space: nowrap;">${escapeHtml(timeStr)}</td>
                            <td><strong>${escapeHtml(eventType)}</strong></td>
                            <td style="color: #cbd5e1; font-size: 0.8rem;">${escapeHtml(detailsStr)}</td>
                            <td>${escapeHtml(userStr)}</td>
                        </tr>
                    `;
                }
            });

            // 4. Update banner state dynamically
            if (alertBanner) {
                if (isThreatActive) {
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

        async function savePolicies(event) {
            event.preventDefault();
            const feedback = document.getElementById('policyFeedback');
            const payload = {
                lockout_max_attempts: parseInt(document.getElementById('cfgMaxAttempts').value, 10),
                lockout_minutes: parseInt(document.getElementById('cfgLockoutMins').value, 10),
                base_green_sec: parseInt(document.getElementById('cfgBaseGreen').value, 10),
                extended_green_sec: parseInt(document.getElementById('cfgExtendedGreen').value, 10)
            };

            try {
                const res = await fetch('api/update_settings.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify(payload)
                });
                const data = await res.json();
                feedback.style.display = 'block';
                if (data.status === 'SUCCESS') {
                    feedback.style.color = '#34d399';
                    feedback.innerText = '✅ ' + data.message;
                    fetchTrafficData();
                } else {
                    feedback.style.color = '#ef4444';
                    feedback.innerText = '❌ ' + data.message;
                }
            } catch (err) {
                console.error('Policy save error:', err);
            }
        }

        async function copyApiKey() {
            const fb = document.getElementById('apiKeyFeedback');
            fb.style.display = 'block';
            try {
                const res = await fetch('api/reveal_api_key.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({})
                });
                const data = await res.json();
                if (data.status === 'SUCCESS') {
                    await navigator.clipboard.writeText(data.api_key);
                    fb.style.color = '#38bdf8';
                    fb.innerText = '📋 API Key copied to clipboard (it is not shown on screen).';
                } else {
                    fb.style.color = '#ef4444';
                    fb.innerText = '❌ ' + data.message;
                }
            } catch (err) {
                fb.style.color = '#ef4444';
                fb.innerText = '❌ Could not copy the key.';
            }
        }

        async function rotateApiKey() {
            if (!confirm('Rotate the M2M API Key? Any ESP32 or OpenCV node still using the old key will be blocked with HTTP 403 until updated.')) {
                return;
            }
            const fb = document.getElementById('apiKeyFeedback');
            try {
                const res = await fetch('api/rotate_api_key.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({})
                });
                const data = await res.json();
                fb.style.display = 'block';
                if (data.status === 'SUCCESS') {
                    document.getElementById('activeApiKeyInput').value = data.api_key;
                    keyVisibleUntil = Date.now() + 30000;   // show the new key for 30 s, then mask it again
                    fb.style.color = '#34d399';
                    fb.innerText = '✅ ' + data.message;
                    fetchTrafficData();
                } else {
                    fb.style.color = '#ef4444';
                    fb.innerText = '❌ ' + data.message;
                }
            } catch (err) {
                console.error('Rotate API key error:', err);
            }
        }

        function renderLockedUsers(users) {
            const tbody = document.getElementById('lockedUsersTableBody');
            if (!tbody) return;

            if (!users || users.length === 0) {
                tbody.innerHTML = '<tr><td colspan="4" style="color: #94a3b8; text-align: center;">No locked accounts.</td></tr>';
                return;
            }

            tbody.innerHTML = '';
            users.forEach(u => {
                const isLocked = (parseInt(u.is_admin_locked, 10) === 1);
                const secs = parseInt(u.lock_seconds, 10) || 0;
                let statusText = `${u.failed_attempts} failed attempt(s)`;
                if (isLocked && secs > 0) {
                    statusText = `🔒 Cooldown (${secs}s left)`;
                } else if (isLocked) {
                    statusText = '⏳ Awaiting Admin Approval';
                }

                const actionBtn = isLocked
                    ? `<button type="button" class="btn-override btn-green" style="padding: 4px 8px;" onclick="unlockUserAccount(${parseInt(u.user_id, 10)})">✅ Approve</button>`
                    : `<button type="button" class="btn-override" style="background:#334155; color:#f8fafc; padding: 4px 8px;" onclick="unlockUserAccount(${parseInt(u.user_id, 10)})">Reset</button>`;

                tbody.innerHTML += `
                    <tr ${isLocked ? 'class="alert-row"' : ''}>
                        <td><strong>${escapeHtml(u.username)}</strong></td>
                        <td>${escapeHtml(u.role_name)}</td>
                        <td>${escapeHtml(statusText)}</td>
                        <td>${actionBtn}</td>
                    </tr>
                `;
            });
        }

        async function unlockUserAccount(userId) {
            try {
                const res = await fetch('api/unlock_user.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ user_id: userId })
                });
                const data = await res.json();
                if (data.status === 'SUCCESS') {
                    fetchTrafficData();
                } else {
                    alert('Unlock Error: ' + data.message);
                }
            } catch (err) {
                console.error('Unlock user error:', err);
            }
        }

        async function setEmergencyLockout(engage) {
            
            const msg = engage
                ? 'Engage Emergency System Lockout? All Operator manual controls will be revoked and the junction will be forced into Automatic Mode.'
                : 'Release Emergency System Lockout and restore Operator manual override permissions?';
            if (!confirm(msg)) return;

            const fb = document.getElementById('lockoutFeedback');
            try {
                const res = await fetch('api/emergency_lockout.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ lock: engage })
                });
                const data = await res.json();
                fb.style.display = 'block';
                if (data.status === 'SUCCESS') {
                    fb.style.color = engage ? '#fca5a5' : '#34d399';
                    fb.innerText = (engage ? '🔒 ' : '🔓 ') + data.message;
                    fetchTrafficData();
                } else {
                    fb.style.color = '#ef4444';
                    fb.innerText = '❌ ' + data.message;
                }
            } catch (err) {
                console.error('Emergency lockout error:', err);
            }
        }

       let roiState = {
            "Road A": [[40, 220], [210, 220], [210, 330], [40, 330]],
            "Road B": [[330, 100], [420, 100], [420, 210], [330, 210]],
            "Road C": [[380, 290], [610, 290], [610, 370], [380, 370]]
        };
        let roiEditActive = false;

        function normalizeRoiState(rawRois) {
            const out = {};
            for (const road of ["Road A", "Road B", "Road C"]) {
                const val = rawRois && rawRois[road];
                if (Array.isArray(val) && val.length === 4 && Array.isArray(val[0])) {
                    out[road] = val.map(p => [Number(p[0]), Number(p[1])]);
                } else if (Array.isArray(val) && val.length === 4) {
                    const [x, y, w, h] = val.map(Number);
                    out[road] = [[x, y], [x + w, y], [x + w, y + h], [x, y + h]];
                } else {
                    out[road] = roiState[road];
                }
            }
            return out;
        }

        function toggleRoiEditor() {
            roiEditActive = !roiEditActive;
            const layer = document.getElementById('roiOverlayLayer');
            const toolbar = document.getElementById('roiEditorToolbar');
            const btn = document.getElementById('btnToggleRoiEdit');
            if (!layer || !toolbar) return;

            layer.classList.toggle('active', roiEditActive);
            toolbar.style.display = roiEditActive ? 'block' : 'none';
            btn.innerText = roiEditActive ? '✖ Close Adjuster' : '🎯 Adjust ROI Boxes';
            if (roiEditActive) renderRoiBoxes();
        }

        function renderRoiBoxes() {
            const handlesGroup = document.getElementById('roiHandlesGroup');
            if (!handlesGroup) return;
            handlesGroup.innerHTML = '';

            for (const road of ["Road A", "Road B", "Road C"]) {
                const pts = roiState[road];
                const poly = document.getElementById(`poly-${road}`);
                const label = document.getElementById(`label-${road}`);
                if (!poly || !pts) continue;

                poly.setAttribute('points', pts.map(p => `${p[0]},${p[1]}`).join(' '));

                const minX = Math.min(...pts.map(p => p[0]));
                const minY = Math.min(...pts.map(p => p[1]));
                if (label) {
                    label.setAttribute('x', minX);
                    label.setAttribute('y', Math.max(16, minY - 6));
                }

                pts.forEach((pt, idx) => {
                    const circle = document.createElementNS('http://www.w3.org/2000/svg', 'circle');
                    circle.setAttribute('cx', pt[0]);
                    circle.setAttribute('cy', pt[1]);
                    circle.setAttribute('r', '7');
                    circle.setAttribute('class', 'roi-vertex');
                    circle.dataset.road = road;
                    circle.dataset.index = idx;
                    handlesGroup.appendChild(circle);
                });
            }
        }

        function initRoiDragResize() {
            const svg = document.getElementById('roiSvg');
            if (!svg) return;

            let dragMode = null; // 'vertex' or 'poly'
            let activeRoad = null;
            let vertexIdx = -1;
            let startMouse = null;
            let startPts = null;

            function getSvgCoords(e) {
                const rect = svg.getBoundingClientRect();
                return [
                    Math.round((e.clientX - rect.left) * (640 / rect.width)),
                    Math.round((e.clientY - rect.top) * (480 / rect.height))
                ];
            }

            svg.addEventListener('mousedown', e => {
                if (!roiEditActive) return;
                if (e.target.classList.contains('roi-vertex')) {
                    e.preventDefault();
                    dragMode = 'vertex';
                    activeRoad = e.target.dataset.road;
                    vertexIdx = parseInt(e.target.dataset.index, 10);
                    startMouse = getSvgCoords(e);
                    startPts = roiState[activeRoad].map(p => [...p]);
                } else if (e.target.classList.contains('roi-poly')) {
                    e.preventDefault();
                    dragMode = 'poly';
                    activeRoad = e.target.dataset.road;
                    startMouse = getSvgCoords(e);
                    startPts = roiState[activeRoad].map(p => [...p]);
                }
            });

            window.addEventListener('mousemove', e => {
                if (!dragMode || !activeRoad || !startPts) return;
                const [mx, my] = getSvgCoords(e);
                const dx = mx - startMouse[0];
                const dy = my - startMouse[1];

                if (dragMode === 'vertex') {
                    const nx = Math.max(0, Math.min(640, startPts[vertexIdx][0] + dx));
                    const ny = Math.max(0, Math.min(480, startPts[vertexIdx][1] + dy));
                    roiState[activeRoad][vertexIdx] = [nx, ny];
                } else if (dragMode === 'poly') {
                    const minX = Math.min(...startPts.map(p => p[0]));
                    const maxX = Math.max(...startPts.map(p => p[0]));
                    const minY = Math.min(...startPts.map(p => p[1]));
                    const maxY = Math.max(...startPts.map(p => p[1]));
                    const clampedDx = Math.max(-minX, Math.min(640 - maxX, dx));
                    const clampedDy = Math.max(-minY, Math.min(480 - maxY, dy));
                    roiState[activeRoad] = startPts.map(p => [p[0] + clampedDx, p[1] + clampedDy]);
                }
                renderRoiBoxes();
            });

            window.addEventListener('mouseup', () => {
                dragMode = null;
                activeRoad = null;
                vertexIdx = -1;
            });
        }

        async function saveRoiBoxes() {
            const fb = document.getElementById('roiFeedback');
            try {
                const res = await fetch('api/update_rois.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        rois: roiState,
                        low_threshold: parseInt(document.getElementById('roiLowPx').value, 10),
                        high_threshold: parseInt(document.getElementById('roiHighPx').value, 10)
                    })
                });
                const data = await res.json();
                if (data.status === 'SUCCESS') {
                    fb.style.color = '#34d399';
                    fb.innerText = '✅ ' + data.message;
                    fetchTrafficData();
                } else {
                    fb.style.color = '#ef4444';
                    fb.innerText = '❌ ' + data.message;
                }
            } catch (err) {
                console.error('Save ROI error:', err);
                if (fb) { fb.style.color = '#ef4444'; fb.innerText = '❌ Could not save (see console).'; }
            }
        }

        async function recalibrateEmptyRoad() {
            const fb = document.getElementById('roiFeedback');
            try {
                const res = await fetch('http://127.0.0.1:5000/reset_bg', { method: 'POST' });
                const data = await res.json();
                if (fb) {
                    document.getElementById('roiEditorToolbar').style.display = 'block';
                    fb.style.color = '#34d399';
                    fb.innerText = '🔄 ' + data.message;
                }
            } catch (err) {
                alert('Could not reach vision stream at port 5000.');
            }
        }

        // Initialize Chart, Polling, and Vision Stream Health Check
        window.addEventListener('DOMContentLoaded', () => {
            initChart();
            initRoiDragResize();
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