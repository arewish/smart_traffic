import importlib
import threading
import time
from collections import deque

import cv2
import numpy as np
import requests
from flask import Flask, Response, jsonify, request

# ------------------------------------------------------------------
# SECRETS: the API key and server URL live ONLY in camera_config.py
# (not committed to Git). Never paste the key into this file.
# ------------------------------------------------------------------
try:
    import camera_config
except ImportError:
    raise SystemExit("camera_config.py not found. Copy camera_config.example.py to "
                     "camera_config.py (same folder) and set API_KEY.")

UPDATE_URL = camera_config.API_URL                                         # .../api/update_traffic.php
VISION_URL = camera_config.API_URL.rsplit("/", 1)[0] + "/get_vision_config.php"

# Browser origins allowed to press "Recalibrate" on the dashboard.
# If you open the dashboard from another address, add it to ALLOWED_ORIGINS in camera_config.py.
ALLOWED_ORIGINS = set(getattr(camera_config, "ALLOWED_ORIGINS",
                              ["http://localhost", "http://127.0.0.1"]))

FRAME_W, FRAME_H = 640, 480
ROAD_NAMES = ["Road A", "Road B", "Road C"]
MIN_ROI_AREA = 400          # px^2; smaller than this is treated as a broken/zero-area box
MIN_ROI_THICKNESS = 15      # px; thinner than this is a squashed line, not a real road box
SENSITIVITY = 35            # Increase to 45-55 if room lighting flickers
UPDATE_INTERVAL = 3
RESET_COOLDOWN = 5          # seconds between accepted /reset_bg calls

# Last known GOOD settings. Replaced only after the server's data passes validation.
ROIS = {
    "Road A": np.array([[40, 220], [210, 220], [210, 330], [40, 330]], dtype=np.int32),
    "Road B": np.array([[330, 100], [420, 100], [420, 210], [330, 210]], dtype=np.int32),
    "Road C": np.array([[380, 290], [610, 290], [610, 370], [380, 370]], dtype=np.int32),
}
LOW_THRESHOLD = 2000
HIGH_THRESHOLD = 8000

output_frame = None
lock = threading.Lock()
reset_event = threading.Event()
_last_reset = 0.0
_last_log = {}

app = Flask(__name__)


def log_limited(key, message, every=30):
    """Print a message at most once per `every` seconds per key (stops console spam)."""
    now = time.time()
    if now - _last_log.get(key, 0) >= every:
        _last_log[key] = now
        print(message)


def load_api_key():
    """Re-read camera_config.py so a rotated key only needs that one file edited."""
    try:
        importlib.reload(camera_config)
    except Exception as e:
        log_limited("cfg", f"[CONFIG] Could not reload camera_config.py ({e}); using the previous key.")
    return str(camera_config.API_KEY).strip()


def parse_roi(coords):
    """Return a clean 4-corner polygon (int32 array) or None if the data is unusable."""
    try:
        if (isinstance(coords, (list, tuple)) and len(coords) == 4
                and all(isinstance(p, (list, tuple)) and len(p) == 2 for p in coords)):
            pts = [[int(p[0]), int(p[1])] for p in coords]
        elif (isinstance(coords, (list, tuple)) and len(coords) == 4
                and all(isinstance(v, (int, float)) for v in coords)):
            x, y, w, h = [int(v) for v in coords]            # legacy [x, y, w, h]
            pts = [[x, y], [x + w, y], [x + w, y + h], [x, y + h]]
        else:
            return None
    except (TypeError, ValueError):
        return None
    arr = np.array(pts, dtype=np.int32)
    arr[:, 0] = np.clip(arr[:, 0], 0, FRAME_W)
    arr[:, 1] = np.clip(arr[:, 1], 0, FRAME_H)
    area = abs(cv2.contourArea(arr))
    perimeter = cv2.arcLength(arr, True)
    thickness = (2 * area / perimeter) if perimeter > 0 else 0   # ~ width of the shape
    if area < MIN_ROI_AREA or thickness < MIN_ROI_THICKNESS:
        return None                                              # collapsed or sliver-thin box
    return arr


def apply_vision_config(data):
    """Validate the server's ROI/threshold data; keep the last good values if anything is wrong."""
    global ROIS, LOW_THRESHOLD, HIGH_THRESHOLD

    raw = data.get("roi_boxes")
    if isinstance(raw, dict):
        new_rois = {}
        for road in ROAD_NAMES:
            poly = parse_roi(raw.get(road))
            if poly is None:
                log_limited("roi", f"[SYNC] Rejected ROI data: '{road}' is missing or invalid. Keeping last good ROIs.")
                new_rois = None
                break
            new_rois[road] = poly
        if new_rois is not None:
            ROIS = new_rois                      # swap the whole dict at once

    try:
        low = int(data.get("roi_low_threshold"))
        high = int(data.get("roi_high_threshold"))
        if 0 < low < high:
            LOW_THRESHOLD, HIGH_THRESHOLD = low, high
        else:
            log_limited("thr", "[SYNC] Rejected thresholds (need 0 < low < high). Keeping last good values.")
    except (TypeError, ValueError):
        log_limited("thr", "[SYNC] Thresholds missing or not numbers. Keeping last good values.")


def sync_config_from_server(api_key):
    try:
        res = requests.get(VISION_URL, headers={"X-API-KEY": api_key}, timeout=2)
    except requests.RequestException as e:
        log_limited("sync", f"[SYNC] Cannot reach server: {e}")
        return
    if res.status_code != 200:
        log_limited("sync", f"[SYNC] Server answered HTTP {res.status_code} (check API_KEY in camera_config.py).")
        return
    try:
        data = res.json()
    except ValueError:
        log_limited("sync", "[SYNC] Server reply was not valid JSON.")
        return
    if isinstance(data, dict):
        apply_vision_config(data)


def process_camera():
    global output_frame

    cap = cv2.VideoCapture(1, cv2.CAP_DSHOW)
    if not cap.isOpened() or not cap.read()[0]:
        cap = cv2.VideoCapture(0, cv2.CAP_DSHOW)
    if not cap.isOpened():
        print("[ERROR] Could not access webcam hardware.")
        return

    px_history = {road: deque(maxlen=6) for road in ROAD_NAMES}
    baseline_gray = None
    last_api_time = 0

    print("Starting 3-Way Mockup Junction Vision Pipeline...")

    try:
        while cap.isOpened():
            ret, frame = cap.read()
            if not ret:
                time.sleep(0.04)
                continue

            try:
                frame = cv2.resize(frame, (FRAME_W, FRAME_H))
                gray = cv2.cvtColor(frame, cv2.COLOR_BGR2GRAY)
                blurred = cv2.GaussianBlur(gray, (21, 21), 0)

                # Capture empty-road baseline on startup or on an Administrator reset
                if baseline_gray is None or reset_event.is_set():
                    baseline_gray = blurred.copy()
                    reset_event.clear()
                    for h in px_history.values():
                        h.clear()
                    print("[CALIBRATED] Empty mockup junction baseline captured!")

                frame_delta = cv2.absdiff(baseline_gray, blurred)
                _, thresh = cv2.threshold(frame_delta, SENSITIVITY, 255, cv2.THRESH_BINARY)
                thresh = cv2.dilate(thresh, None, iterations=2)

                rois, low_th, high_th = ROIS, LOW_THRESHOLD, HIGH_THRESHOLD   # one consistent snapshot
                current_densities = {}

                for road_name, pts in rois.items():
                    poly_mask = np.zeros(thresh.shape, dtype=np.uint8)
                    cv2.fillPoly(poly_mask, [pts], 255)
                    raw_pixels = cv2.countNonZero(cv2.bitwise_and(thresh, poly_mask))

                    px_history[road_name].append(raw_pixels)
                    avg_pixels = int(sum(px_history[road_name]) / len(px_history[road_name]))

                    if avg_pixels < low_th:
                        density, box_color = "LOW", (0, 255, 0)
                    elif avg_pixels < high_th:
                        density, box_color = "MEDIUM", (0, 255, 255)
                    else:
                        density, box_color = "HIGH", (0, 0, 255)

                    current_densities[road_name] = density

                    cv2.polylines(frame, [pts], isClosed=True, color=box_color, thickness=2)
                    anchor_x = int(np.min(pts[:, 0]))
                    anchor_y = int(np.min(pts[:, 1]))
                    cv2.putText(frame, f"{road_name}: {density}", (anchor_x, max(18, anchor_y - 8)),
                                cv2.FONT_HERSHEY_SIMPLEX, 0.55, box_color, 2)
                    cv2.putText(frame, f"Px: {avg_pixels}", (anchor_x + 5, min(470, anchor_y + 22)),
                                cv2.FONT_HERSHEY_SIMPLEX, 0.45, (255, 255, 255), 1)

                if time.time() - last_api_time >= UPDATE_INTERVAL:
                    last_api_time = time.time()
                    api_key = load_api_key()
                    sync_config_from_server(api_key)

                    for road_name, density in current_densities.items():
                        payload = {"road_name": road_name, "congestion_level": density}
                        headers = {"Content-Type": "application/json", "X-API-KEY": api_key}
                        try:
                            res = requests.post(UPDATE_URL, json=payload, headers=headers, timeout=2)
                            if res.status_code != 200:
                                log_limited("api", f"[API ERROR {res.status_code}] {res.text}", every=10)
                        except requests.RequestException as e:
                            log_limited("conn", f"[CONNECTION ERROR] {e}", every=10)

                with lock:
                    output_frame = frame.copy()

            except Exception as e:
                # One bad frame or bad setting must not kill the whole pipeline
                log_limited("frame", f"[FRAME ERROR] {type(e).__name__}: {e}", every=10)
                time.sleep(0.2)
    finally:
        cap.release()


def run_pipeline_forever():
    """Restart the vision loop if the camera disconnects or the loop ever crashes."""
    while True:
        try:
            process_camera()
        except Exception as e:
            print(f"[PIPELINE CRASH] {type(e).__name__}: {e}")
        print("[PIPELINE] Restarting in 3 seconds...")
        time.sleep(3)


@app.route('/reset_bg', methods=['POST'])
def reset_bg():
    """Recalibrate the empty-road baseline. POST only, from an allowed dashboard origin."""
    global _last_reset
    origin = request.headers.get("Origin", "")
    host = request.host.split(":")[0]

    if host not in ("127.0.0.1", "localhost") or origin not in ALLOWED_ORIGINS:
        print(f"[RESET_BG] Rejected request (Origin='{origin}', Host='{host}'). "
              f"If this is your dashboard, add the origin to ALLOWED_ORIGINS in camera_config.py.")
        return jsonify(status="ERROR", message="Forbidden."), 403

    now = time.time()
    if now - _last_reset < RESET_COOLDOWN:
        resp = jsonify(status="ERROR", message="Please wait a few seconds before recalibrating again.")
        resp.status_code = 429
    else:
        _last_reset = now
        reset_event.set()
        resp = jsonify(status="SUCCESS", message="Empty road baseline recalibrated.")

    resp.headers["Access-Control-Allow-Origin"] = origin
    resp.headers["Vary"] = "Origin"
    return resp


def generate_frames():
    while True:
        with lock:
            if output_frame is None:
                frame_bytes = None
            else:
                ok, encoded_image = cv2.imencode('.jpg', output_frame)
                frame_bytes = encoded_image.tobytes() if ok else None
        if frame_bytes is None:
            time.sleep(0.04)
            continue

        yield (b'--frame\r\n'
               b'Content-Type: image/jpeg\r\n\r\n' + frame_bytes + b'\r\n')
        time.sleep(0.04)


@app.route('/video_feed')
def video_feed():
    # No CORS header needed: the dashboard shows this with a plain <img> tag.
    return Response(generate_frames(), mimetype='multipart/x-mixed-replace; boundary=frame')


if __name__ == '__main__':
    if not str(camera_config.API_KEY).strip() or "paste" in str(camera_config.API_KEY).lower():
        raise SystemExit("Set a real API_KEY in camera_config.py first.")
    t = threading.Thread(target=run_pipeline_forever, daemon=True)
    t.start()
    # 127.0.0.1 = only this computer can open the feed or call /reset_bg
    app.run(host='127.0.0.1', port=5000, debug=False, use_reloader=False, threaded=True)