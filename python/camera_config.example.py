# camera_config.example.py
# Copy this file to "camera_config.py" in the same folder (python/) and fill it in.
# camera_config.py is NOT committed to Git (it is listed in .gitignore).
# traffic_camera.py re-reads this file every few seconds, so after rotating the key
# on the dashboard you only need to edit API_KEY here (no restart).

API_URL = "http://127.0.0.1/smart_traffic/api/update_traffic.php"

# Must be identical to the active key shown/copied on the Administrator dashboard.
API_KEY = "paste-the-active-key-here"

# Optional: browser addresses allowed to press "Recalibrate" on the dashboard.
# Add the address you type in the browser if it is not localhost, e.g. "http://192.168.0.10".
# ALLOWED_ORIGINS = ["http://localhost", "http://127.0.0.1"]
