import cv2
import numpy as np

# ------------------------------------------------------------------
# CONFIGURATION & ROI COORDINATES (640x480 resolution)
# ------------------------------------------------------------------
ROIS = {
    "Road A": [30, 120, 160, 180],   # Left Lane Zone [x, y, w, h]
    "Road B": [240, 120, 160, 180],  # Center Lane Zone
    "Road C": [450, 120, 160, 180]   # Right Lane Zone
}

LOW_THRESHOLD = 3000
HIGH_THRESHOLD = 12000

def run_standalone_test():
    # Attempt to open USB camera (Index 1 first, fallback to Index 0)
    cap = cv2.VideoCapture(1, cv2.CAP_DSHOW)
    if not cap.isOpened() or not cap.read()[0]:
        print("[INFO] Camera index 1 not available. Trying index 0...")
        cap = cv2.VideoCapture(0, cv2.CAP_DSHOW)

    if not cap.isOpened():
        print("[ERROR] Could not access any webcam hardware.")
        return

    # Background subtractor with shadow detection
    bg_subtractor = cv2.createBackgroundSubtractorMOG2(history=500, varThreshold=25, detectShadows=True)

    print("=====================================================")
    print(" Standalone Camera Test Running")
    print(" Press 'q' or 'ESC' in the video window to exit.")
    print("=====================================================")

    while cap.isOpened():
        ret, frame = cap.read()
        if not ret:
            print("[WARN] Frame capture failed.")
            break

        frame = cv2.resize(frame, (640, 480))
        gray = cv2.cvtColor(frame, cv2.COLOR_BGR2GRAY)
        blurred = cv2.GaussianBlur(gray, (5, 5), 0)

        # Apply background subtraction
        fg_mask = bg_subtractor.apply(blurred)
        # Filter out shadow pixels (127) and isolate foreground motion (255)
        _, thresh = cv2.threshold(fg_mask, 250, 255, cv2.THRESH_BINARY)

        for road_name, [x, y, w, h] in ROIS.items():
            # Clamp array slice within 640x480 bounds
            roi_thresh = thresh[max(0, y):min(480, y+h), max(0, x):min(640, x+w)]
            occupied_pixels = cv2.countNonZero(roi_thresh)

            if occupied_pixels < LOW_THRESHOLD:
                density = "LOW"
                box_color = (0, 255, 0)       # Green
            elif occupied_pixels < HIGH_THRESHOLD:
                density = "MEDIUM"
                box_color = (0, 255, 255)     # Yellow
            else:
                density = "HIGH"
                box_color = (0, 0, 255)       # Red

            # Render ROI bounding boxes and live pixel counters
            cv2.rectangle(frame, (x, y), (x+w, y+h), box_color, 2)
            cv2.putText(frame, f"{road_name}: {density}", (x, y - 10), 
                        cv2.FONT_HERSHEY_SIMPLEX, 0.55, box_color, 2)
            cv2.putText(frame, f"Px: {occupied_pixels}", (x + 5, y + 25), 
                        cv2.FONT_HERSHEY_SIMPLEX, 0.45, (255, 255, 255), 1)

        # Display output windows
        cv2.imshow("Standalone Traffic Vision Test (Press Q to Quit)", frame)
        cv2.imshow("Foreground Threshold Mask", thresh)

        # Keypress listener to exit
        key = cv2.waitKey(30) & 0xFF
        if key == ord('q') or key == 27:
            break

    cap.release()
    cv2.destroyAllWindows()
    print("[INFO] Camera test closed successfully.")

if __name__ == '__main__':
    run_standalone_test()