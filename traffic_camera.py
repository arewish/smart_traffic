import cv2
import numpy as np
import requests
import time
import threading
from flask import Flask, Response

# ------------------------------------------------------------------
# CONFIGURATION & SECURITY SETTINGS
# ------------------------------------------------------------------
API_URL = "http://127.0.0.1/smart_traffic/api/update_traffic.php"
API_KEY = "SmartTraffic_Secure_Key_2026!#"

# Clean, in-bounds ROI coordinates [x, y, width, height] for 640x480 frame
ROIS = {
    "Road A": [30, 120, 160, 180],   # Left Lane Zone
    "Road B": [240, 120, 160, 180],  # Center Lane Zone
    "Road C": [450, 120, 160, 180]   # Right Lane Zone
}

LOW_THRESHOLD = 3000      
HIGH_THRESHOLD = 12000    
UPDATE_INTERVAL = 3  

output_frame = None
lock = threading.Lock()

app = Flask(__name__)

# ------------------------------------------------------------------
# OPENCV CAMERA PROCESSING THREAD
# ------------------------------------------------------------------
def process_camera():
    global output_frame
    
    # Try DirectShow camera index 1, fallback to 0
    cap = cv2.VideoCapture(1, cv2.CAP_DSHOW)
    if not cap.isOpened():
        cap = cv2.VideoCapture(0, cv2.CAP_DSHOW)

    if not cap.isOpened():
        print("[ERROR] Could not access any webcam hardware.")
        return

    bg_subtractor = cv2.createBackgroundSubtractorMOG2(history=500, varThreshold=25, detectShadows=True)
    last_api_time = time.time()

    print("Starting 3-Way Smart Traffic Camera System...")

    while cap.isOpened():
        ret, frame = cap.read()
        if not ret:
            print("[WARN] Failed to read frame from camera.")
            time.sleep(0.1)
            continue

        frame = cv2.resize(frame, (640, 480))
        current_densities = {}

        gray = cv2.cvtColor(frame, cv2.COLOR_BGR2GRAY)
        blurred = cv2.GaussianBlur(gray, (5, 5), 0)

        fg_mask = bg_subtractor.apply(blurred)
        # Filter out shadow pixels (127) and keep foreground motion (255)
        _, thresh = cv2.threshold(fg_mask, 250, 255, cv2.THRESH_BINARY)

        for road_name, [x, y, w, h] in ROIS.items():
            # Safely clamp coordinates within frame dimensions
            roi_thresh = thresh[max(0, y):min(480, y+h), max(0, x):min(640, x+w)]
            occupied_pixels = cv2.countNonZero(roi_thresh)

            if occupied_pixels < LOW_THRESHOLD:
                density = "LOW"
                box_color = (0, 255, 0)
            elif occupied_pixels < HIGH_THRESHOLD:
                density = "MEDIUM"
                box_color = (0, 255, 255)
            else:
                density = "HIGH"
                box_color = (0, 0, 255)

            current_densities[road_name] = density

            # Draw visual boxes and labels
            cv2.rectangle(frame, (x, y), (x+w, y+h), box_color, 2)
            cv2.putText(frame, f"{road_name}: {density}", (x, y - 10), 
                        cv2.FONT_HERSHEY_SIMPLEX, 0.55, box_color, 2)
            cv2.putText(frame, f"Px: {occupied_pixels}", (x + 5, y + 25), 
                        cv2.FONT_HERSHEY_SIMPLEX, 0.45, (255, 255, 255), 1)

        # Send API Updates every 3 seconds
        if time.time() - last_api_time >= UPDATE_INTERVAL:
            last_api_time = time.time()
            for road_name, density in current_densities.items():
                payload = {"road_name": road_name, "congestion_level": density}
                headers = {"Content-Type": "application/json", "X-API-KEY": API_KEY}
                try:
                    res = requests.post(API_URL, json=payload, headers=headers, timeout=2)
                    if res.status_code == 200:
                        print(f"[API UPDATE SUCCESS] {road_name} Density set to {density}")
                except Exception:
                    pass  # Prevent connection drops from crashing the thread

        with lock:
            output_frame = frame.copy()

    cap.release()

# ------------------------------------------------------------------
# FLASK WEB STREAM ROUTES
# ------------------------------------------------------------------
def generate_frames():
    global output_frame
    while True:
        with lock:
            if output_frame is None:
                time.sleep(0.04)
                continue
            ret, encoded_image = cv2.imencode('.jpg', output_frame)
            if not ret:
                continue
            frame_bytes = encoded_image.tobytes()

        yield (b'--frame\r\n'
               b'Content-Type: image/jpeg\r\n\r\n' + frame_bytes + b'\r\n')
        time.sleep(0.04)

@app.route('/video_feed')
def video_feed():
    response = Response(generate_frames(), mimetype='multipart/x-mixed-replace; boundary=frame')
    response.headers.add('Access-Control-Allow-Origin', '*')
    return response

if __name__ == '__main__':
    t = threading.Thread(target=process_camera)
    t.daemon = True
    t.start()

    # Disable reloader to prevent duplicate process locking in CMD
    app.run(host='0.0.0.0', port=5000, debug=False, use_reloader=False, threaded=True)