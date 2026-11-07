# 🚦 Secure Smart Traffic Light System

An IoT-based Intelligent Transportation System (ITS) prototype designed for dynamic 3-way traffic junction management with integrated cybersecurity monitoring, machine-to-machine authentication, and real-time event audit logging.

Developed as a Final Year Project (FYP 2) for the **Bachelor in Computer Science (Cyber Security) (Hons.)** degree at **Universiti Tenaga Nasional (UNITEN)**.

---

## 📌 Core Features

- **Dynamic Signal Cycling:** Autonomous background state engine (`auto_cycle_runner.php`) executing automatic 3-way signal phase rotation (Road A → Road B → Road C).
- **Vision-Based Congestion Timing:** Dynamically adjusts green light durations (5s base timing, extending up to 10s upon detecting `HIGH` traffic density).
- **Real-Time Web Dashboard:** Dark-themed operational dashboard featuring live junction visualizers, countdown phase timers, and security audit log tables updated via AJAX polling.
- **Role-Based Access Control (RBAC):** Restricts manual override functionality exclusively to authenticated Administrators while granting view-only access to Operators.
- **Machine Authentication:** Enforces custom `X-API-KEY` HTTP header validation on incoming sensor endpoints (`update_traffic.php`) to block unauthenticated payload injections.
- **Automated Threat Detection:** Records brute-force login attempts and invalid API requests, automatically triggering visual threat alert banners across the web dashboard.
- **Hardware Integration:** Drives physical 3-way LED traffic signal light modules via an ESP32 microcontroller over local Wi-Fi.

---

## 🛠 System Architecture & Tech Stack

```text
┌──────────────────┐       ┌───────────────────────┐       ┌───────────────────┐
│  Python OpenCV   │ ────> │  PHP / MySQL Backend  │ <───> │   Web Dashboard   │
│ (Traffic Density)│       │ (Laragon / REST APIs) │       │(HTML/CSS/JS/AJAX) │
└──────────────────┘       └───────────────────────┘       └───────────────────┘
                                       ▲
                                       │ HTTP GET (JSON)
                                       ▼
                           ┌───────────────────────┐
                           │   ESP32 Microcontroller│
                           │  (Traffic Light LEDs) │
                           └───────────────────────┘

```
Backend Server & Database: PHP 8.x (PDO), MySQL (Laragon Environment)

Frontend Dashboard: HTML5, CSS3, JavaScript (Fetch API)

Computer Vision Pipeline: Python 3.x, OpenCV (cv2), Flask, requests

Embedded Hardware Firmware: ESP32 DevKit V1 (Arduino IDE / C++)

📂 Repository Structure

smart_traffic/
├── api/
│   ├── auto_cycle_runner.php    # Background CLI signal state engine
│   ├── get_status.php           # Status & security audit logs polling endpoint
│   ├── maintenance_control.php  # Admin mode toggle & signal override API
│   └── update_traffic.php       # Secured density update endpoint (X-API-KEY)
├── config/
│   ├── db.php.example           # Non-sensitive configuration template
│   └── db.php                   # Local DB credentials & API secret (Ignored by Git)
├── firmware/
│   └── fyp.ino                  # ESP32 sketch for Wi-Fi polling & LED control
├── python/
│   ├── camera_standalone.py     # Offline OpenCV camera diagnostic script
│   └── traffic_camera.py        # Vision pipeline sending HTTP POST to API
├── .gitignore                   # Excludes private configs, secrets, & temp caches
├── index.php                    # Real-time central web dashboard
├── login.php                    # Authenticated session entry point
├── logout.php                   # Session teardown & audit logger
└── README.md                    # Project documentation


⚡ Setup & Quick Start Guide
1. Prerequisites
Laragon (Apache + MySQL local server environment).

Python 3.x with packages: pip install opencv-python flask requests numpy.

Arduino IDE configured with ESP32 board support and ArduinoJson library.

2. Database Setup
Start Apache and MySQL in Laragon.

Open http://localhost/phpmyadmin (or HeidiSQL) and create a database named smart_traffic.

Import your project relational schema (smart_traffic.sql).

3. Local Credentials Setup
Copy the safe configuration template file:

DOS
cp config/db.php.example config/db.php
Configure config/db.php with your local database password and shared secret key:

PHP
define('API_SECRET_KEY', 'Your_Local_Secret_Key_Here');
4. Running the System
Start Background Signal Engine:

DOS
php C:\laragon\www\smart_traffic\api\auto_cycle_runner.php
Launch Web Dashboard: Open http://localhost/smart_traffic/index.php in your browser.

Run OpenCV Vision Processing:

DOS
python python/traffic_camera.py
Flash Hardware Firmware: Upload firmware/fyp.ino to your ESP32 board using Arduino IDE after updating your local server IP address and Wi-Fi network credentials.

🔒 Security Practices
Local configuration files containing active database credentials (config/db.php) are strictly excluded from Git version control using .gitignore.

User passwords are stored using salted BCrypt password hashes (password_hash()).

All machine-to-machine API updates enforce X-API-KEY validation; unauthorized calls receive 


---

### How to apply it in VS Code:
1. Open **VS Code**[cite: 5].
2. Create a new file in the root folder of your project (`C:\laragon\www\smart_traffic\README.md`)[cite: 5].
3. Paste the markdown code above and save[cite: 5].
4. Push to GitHub:
   ```cmd
   git add README.md
   git commit -m "Docs: Add project README documentation"
   git push

HTTP 403 response codes and generate security audit alerts in event_logs.
