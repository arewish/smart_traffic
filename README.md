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
