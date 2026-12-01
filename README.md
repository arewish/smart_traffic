# 🚦 Secure Smart Traffic Light System

An IoT-based Intelligent Transportation System (ITS) prototype for dynamic 3-way traffic junction management with integrated cybersecurity monitoring, machine-to-machine authentication, and real-time event audit logging.

Developed as a Final Year Project (FYP 2) for the **Bachelor in Computer Science (Cyber Security) (Hons.)** degree at **Universiti Tenaga Nasional (UNITEN)**.

---

## 📌 Core Features

- **Dynamic Signal Cycling:** background engine (`api/auto_cycle_runner.php`) rotates Road A → Road B → Road C, with a 2 s yellow phase after each green.
- **Vision-Based Congestion Timing:** OpenCV compares each camera frame with a photo of the empty junction (baseline difference) inside three 4-corner ROI polygons, and classifies each road as LOW / MEDIUM / HIGH using pixel thresholds (default 2000 / 8000). The base green time is 5 s and is extended on `HIGH` density (both configurable by an Administrator).
- **Adjustable ROI and policy:** Administrators draw the ROI polygons on the live feed, set thresholds, lockout policy and green times, and recalibrate the empty-road baseline from the dashboard. Every change is audited.
- **Real-Time Web Dashboard:** dark-theme dashboard with live junction visualiser, phase countdown, ESP32 and vision-stream status badges, density chart, and a searchable audit log (polled every 2 s).
- **Role-Based Access Control:** Operators run the junction (monitor, Automatic/Manual mode, manual signal override). Administrators govern the system (create users, approve locked accounts, security policy, ROI calibration, API key rotation, emergency lockout, alert acknowledgement).
- **Emergency System Lockout:** an Administrator can revoke every Operator's manual control and force Automatic Mode.
- **Machine Authentication:** the OpenCV pipeline and the ESP32 authenticate with an `X-API-KEY` header.
- **Automated Threat Detection:** brute-force logins, API spoofing and privilege-escalation attempts are blocked, written to the audit log and shown as a red alert banner until an Administrator acknowledges it.
- **Hardware Integration:** an ESP32 drives three physical LED signal heads and flashes all yellow lights if the server becomes unreachable (fail-safe).

---

## 🛠 Architecture & Tech Stack

```text
┌──────────────────┐  POST (X-API-KEY)  ┌───────────────────────┐  session (login)  ┌───────────────────┐
│  Python OpenCV   │ ─────────────────> │  PHP / MySQL Backend  │ <───────────────> │   Web Dashboard   │
│ (Traffic Density)│                    │ (Laragon / REST APIs) │                   │ (HTML/CSS/JS)     │
└──────────────────┘                    └───────────────────────┘                   └───────────────────┘
                                                    ▲
                                                    │ GET (X-API-KEY), JSON signals only
                                                    │ (the camera also GETs ROI settings, separately)
                                                    ▼
                                        ┌───────────────────────┐
                                        │  ESP32 Microcontroller │
                                        │   (Traffic Light LEDs) │
                                        └───────────────────────┘
```

- **Backend & database:** PHP 8.x (PDO, prepared statements), MySQL 8 (Laragon)
- **Frontend:** HTML5, CSS3, JavaScript (Fetch API), Chart.js
- **Computer vision:** Python 3.x, OpenCV, Flask (MJPEG stream on `127.0.0.1:5000` only), `requests`
- **Firmware:** ESP32 DevKit V1 (Arduino IDE / C++, ArduinoJson)

---

## 📂 Repository Structure

```text
smart_traffic/
├── api/
│   ├── auto_cycle_runner.php    # Background CLI signal state engine (CLI only)
│   ├── get_status.php           # Dashboard data (login required; API key masked)
│   ├── get_signals.php          # ESP32 signal data (X-API-KEY, records heartbeat)
│   ├── get_vision_config.php    # Camera ROI + thresholds (X-API-KEY, no heartbeat)
│   ├── update_traffic.php       # Density updates from OpenCV (X-API-KEY required)
│   ├── maintenance_control.php  # Operator: mode switch & manual override
│   ├── update_settings.php      # Admin: lockout policy and green times
│   ├── update_rois.php          # Admin: ROI polygons and thresholds
│   ├── rotate_api_key.php       # Admin: generate a new API key
│   ├── reveal_api_key.php       # Admin: copy the active key on request
│   ├── unlock_user.php          # Admin: approve a locked Operator
│   ├── emergency_lockout.php    # Admin: revoke manual control system-wide
│   └── acknowledge_alert.php    # Admin: acknowledge a security alert
├── config/
│   ├── db.php.example           # Template: DB settings + API_SECRET_KEY
│   ├── db.php                   # Your real settings (NOT committed)
│   └── security.php             # Shared helpers: sessions, audit logging, RBAC, CSRF
├── database/
│   └── schema.sql               # Empty schema + default settings (no users, no logs)
├── firmware/fyp/
│   ├── fyp.ino                  # ESP32 sketch
│   ├── secrets.h.example        # Template: Wi-Fi, server address, API key
│   └── secrets.h                # Your real values (NOT committed)
├── python/
│   ├── traffic_camera.py        # Vision pipeline (POSTs density, serves MJPEG stream)
│   ├── camera_standalone.py     # Legacy offline diagnostic (older MOG2 method)
│   ├── camera_config.example.py # Template: API URL + key (+ optional allowed origins)
│   └── camera_config.py         # Your real values (NOT committed)
├── tools/
│   └── create_admin.php         # CLI: create the first Administrator on a fresh database
├── add_user.php                 # Admin-only user creation
├── index.php                    # Dashboard
├── login.php / logout.php       # Authentication
├── .htaccess                    # Blocks web access to config, firmware, python, database, tools
└── .gitignore
```

---

## ⚡ Setup & Quick Start

### 1. Prerequisites
- **Laragon** (Apache + MySQL), project folder at `C:\laragon\www\smart_traffic`
- **Python 3.x:** `pip install opencv-python flask requests numpy`
- **Arduino IDE** with ESP32 board support and the `ArduinoJson` library

### 2. Database
1. Start Apache and MySQL in Laragon.
2. In HeidiSQL (or phpMyAdmin) run `database/schema.sql`. It creates the `smart_traffic` database and tables.
3. Create the first Administrator from the Laragon terminal (the password is typed at a prompt):
   ```cmd
   php tools\create_admin.php <username>
   ```
   Further accounts are added by an Administrator through `add_user.php`.

### 3. Server config and API key
1. Copy `config/db.php.example` to `config/db.php`.
2. Generate a random key and put it in `API_SECRET_KEY` (this is the starting key):
   ```cmd
   php -r "echo bin2hex(random_bytes(24));"
   ```
3. Use the same key in the next two steps. After the first **Rotate API Key** on the dashboard, the database copy becomes the active key: use **Copy Active Key** and update `camera_config.py` and `secrets.h` (re-upload the sketch).

### 4. Vision pipeline
Copy `python/camera_config.example.py` to `python/camera_config.py` and set `API_KEY`. If you open the dashboard from an address other than `http://localhost`, add it to `ALLOWED_ORIGINS` so the Recalibrate button works.

### 5. ESP32
In `firmware/fyp/`, copy `secrets.h.example` to `secrets.h` and fill in your Wi-Fi name and password, the PC's IPv4 address (`SERVER_BASE_URL`) and the API key. Upload `fyp.ino`.

### 6. Run (quick commands)
Open a **separate Command Prompt window for each** of the two Python/PHP processes. Start Apache and MySQL in Laragon first.

**Window 1: automatic signal cycle (CLI only)**
```cmd
php C:\laragon\www\smart_traffic\api\auto_cycle_runner.php
```

**Window 2: camera vision pipeline**
```cmd
python C:\laragon\www\smart_traffic\python\traffic_camera.py
```

**Browser: dashboard**
```text
http://localhost/smart_traffic/login.php
```

Stop either process with `Ctrl + C`. If the camera window prints `[SYNC] ... HTTP 403`, the key in `python/camera_config.py` is out of date (dashboard → **Copy Active Key**). The camera re-reads that file every few seconds, so no restart is needed.

---

## 🔒 Security Controls

| Control | Where | Behaviour |
|---|---|---|
| Salted BCrypt passwords | `login.php`, `add_user.php`, `tools/create_admin.php` | `password_hash` / `password_verify`; passwords 10–72 characters |
| Per-account lockout | `login.php` | Consecutive failures (default 3) lock the account for a cooldown (default 5 minutes). Operators additionally need Administrator approval; Administrators unlock by timer only so they can never be locked out for good. One `[BRUTE_FORCE]` alert per lockout |
| Session hardening | `config/security.php` | `HttpOnly`, `SameSite=Lax`, strict mode, new session ID after login |
| Machine authentication | `update_traffic.php`, `get_signals.php`, `get_vision_config.php` | `X-API-KEY` compared in constant time; wrong or missing key gets HTTP 403 and an alert |
| Role-based access control | every user-facing endpoint | Server-side role check (Operator for signal control, Administrator for governance); refusal is HTTP 401/403 and a `[RBAC_VIOLATION]` alert |
| API key handling | `get_status.php`, `reveal_api_key.php`, `rotate_api_key.php` | The dashboard receives only a masked hint; the full key is returned on request and audited (`API_KEY_REVEALED`) |
| Emergency lockout | `emergency_lockout.php`, `maintenance_control.php` | Revokes Operator manual control and forces Automatic Mode; blocked Operator attempts are logged as `OVERRIDE_BLOCKED` |
| Vision input validation | `update_rois.php`, `traffic_camera.py` | ROI polygons are checked on the server and again on the camera (4 corners, minimum area and thickness); bad data keeps the last good settings |
| Local-only vision server | `traffic_camera.py` | Listens on `127.0.0.1`; `/reset_bg` is POST-only, origin-checked and rate-limited |
| Input validation | all API endpoints | Roads, phases and congestion levels are checked against fixed lists |
| Safety interlock | `maintenance_control.php` | A road cannot be set GREEN/YELLOW while another road is GREEN/YELLOW |
| XSS protection | `index.php` | Every log and road value is escaped before it is inserted into the page |
| CSRF | `add_user.php`, JSON endpoints | Form token; JSON endpoints require `Content-Type: application/json` plus `SameSite` cookies |
| Alert throttling | `config/security.php` | The same alert from the same source is written at most once per minute |
| Non-repudiable audit log | `event_logs` | Logins, overrides, mode changes, user creation and security alerts |
| Secrets kept out of Git | `.gitignore`, `*.example` templates | DB config, API key, Wi-Fi password and SQL dumps are not committed |
| Web access rules | `.htaccess` | Config, firmware, Python, database and tools folders are not served |

### Audit event types

`LOGIN_SUCCESS` · `LOGIN_FAILED` · `LOGIN_PENDING_APPROVAL` · `LOGOUT` · `SIGNAL_OVERRIDE` · `OVERRIDE_BLOCKED` · `MODE_MANUAL` · `MODE_AUTOMATIC` · `USER_MANAGEMENT` · `ACCOUNT_UNLOCKED` · `POLICY_UPDATED` · `API_KEY_ROTATED` · `API_KEY_REVEALED` · `EMERGENCY_LOCKOUT` · `LOCKOUT_RELEASED` · `ROI_CALIBRATED` · `SYSTEM_STARTUP` · `ALERT_ACKNOWLEDGED` · `CRITICAL_SECURITY_ALERT` (details start with `[BRUTE_FORCE]`, `[API_SPOOFING]`, `[API_UNAUTHORIZED]` or `[RBAC_VIOLATION]`)

---

## ⚠️ Known Limitations (prototype)

- Traffic between browser, ESP32 and server uses plain HTTP, so the API key and session cookie can be sniffed on a shared network. Use HTTPS/TLS in any real deployment.
- Lockout is **per account**, not per IP address. Password spraying (one password tried across many usernames) and guessing against non-existent usernames are logged but not rate-limited. A per-IP limit is future work.
- Deliberate wrong passwords can lock a real Operator out until an Administrator approves, and the lock message confirms the username exists. An Administrator account recovers by itself after the cooldown, but can be slowed to about one guess per cooldown period.
- The shared API key lives on the server and on the devices. Rotating it requires updating the ESP32 (`secrets.h`) and the camera (`camera_config.py`) by hand; per-device certificates would be stronger.
- Sensitive Administrator actions (policy change, key rotation) do not ask for the password again.
- Vision uses a fixed empty-road baseline, so it needs an empty junction at start-up or recalibration and can drift with lighting changes.
- The local database account is `root` unless you create the least-privilege account at the end of `database/schema.sql`.

---

## 🧪 API & Security Testing Commands

You can simulate machine-to-machine (M2M) requests with `curl` in Command Prompt. Replace `YOUR_ACTIVE_API_KEY` with the active key (dashboard → **Copy Active Key**). Never commit a real key to Git.

### 1. Valid request (authentic OpenCV pipeline)
Simulates the vision script sending a density update with the correct key. Expected: HTTP 200 and the density changes on the dashboard.

```cmd
curl -i -X POST http://localhost/smart_traffic/api/update_traffic.php ^
     -H "X-API-KEY: YOUR_ACTIVE_API_KEY" ^
     -H "Content-Type: application/json" ^
     -d "{\"road_name\":\"Road A\",\"congestion_level\":\"HIGH\"}"
```

### 2. Spoofed request (wrong key)
Simulates an attacker who does not know the key. Expected: HTTP 403 and a `[API_SPOOFING]` entry in the audit log and the alert banner.

```cmd
curl -i -X POST http://localhost/smart_traffic/api/update_traffic.php ^
     -H "X-API-KEY: WRONG_KEY" ^
     -H "Content-Type: application/json" ^
     -d "{\"road_name\":\"Road A\",\"congestion_level\":\"LOW\"}"
```

### 3. Missing key
Same request with no `X-API-KEY` header. Expected: HTTP 403 and a `[API_SPOOFING]` entry.

### 4. Keys from older versions
Any key used in an earlier version of the project, or in an old commit, no longer works after rotation and must return HTTP 403.
