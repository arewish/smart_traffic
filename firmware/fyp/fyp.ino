#include <WiFi.h>
#include <HTTPClient.h>
#include <ArduinoJson.h>

// Wi-Fi credentials, server address and API key live in secrets.h (NOT committed to Git).
// Copy secrets.h.example to secrets.h, in the same folder as this sketch, and fill it in.
#include "secrets.h"

// 1. Server API endpoint: the ESP32 uses the minimal, API-key protected endpoint.
//    It returns only road name + phase (no audit logs, no usernames).
const String serverUrl = String(SERVER_BASE_URL) + "/api/get_signals.php";

// 2. Fail-safe: if no valid signal data arrives for this long (Wi-Fi down, server down,
//    key rejected), the controller stops showing a stale phase and flashes all yellow lights.
const unsigned long FAILSAFE_TIMEOUT_MS = 10000;
unsigned long lastGoodResponse = 0;
bool flashOn = false;

// 3. Pin Definitions (Matching FYP Report Schematic)
// Road A
#define ROAD_A_RED    33
#define ROAD_A_YEL    32
#define ROAD_A_GRN    4

// Road B
#define ROAD_B_RED    25
#define ROAD_B_YEL    26
#define ROAD_B_GRN    27

// Road C
#define ROAD_C_RED    13
#define ROAD_C_YEL    18
#define ROAD_C_GRN    19

void setup() {
  Serial.begin(115200);

  // Set GPIO Pins as Output
  pinMode(ROAD_A_RED, OUTPUT); pinMode(ROAD_A_YEL, OUTPUT); pinMode(ROAD_A_GRN, OUTPUT);
  pinMode(ROAD_B_RED, OUTPUT); pinMode(ROAD_B_YEL, OUTPUT); pinMode(ROAD_B_GRN, OUTPUT);
  pinMode(ROAD_C_RED, OUTPUT); pinMode(ROAD_C_YEL, OUTPUT); pinMode(ROAD_C_GRN, OUTPUT);

  // Turn off all lights initially
  turnOffAllLights();

  // Connect to Wi-Fi
  Serial.print("Connecting to Wi-Fi: ");
  Serial.println(WIFI_SSID);
  WiFi.begin(WIFI_SSID, WIFI_PASSWORD);

  while (WiFi.status() != WL_CONNECTED) {
    delay(500);
    Serial.print(".");
  }

  Serial.println("\n✅ Wi-Fi Connected!");
  Serial.print("ESP32 IP Address: ");
  Serial.println(WiFi.localIP());

  lastGoodResponse = millis();
}

void loop() {
  bool gotValidData = false;

  if (WiFi.status() == WL_CONNECTED) {
    HTTPClient http;
    http.setTimeout(3000);                 // do not hang forever if the server is unreachable
    http.begin(serverUrl);
    http.addHeader("X-API-KEY", API_KEY);  // machine-to-machine authentication
    int httpCode = http.GET();

    if (httpCode == 200) {
      String payload = http.getString();

      // Parse JSON Payload
      StaticJsonDocument<1024> doc;
      DeserializationError error = deserializeJson(doc, payload);

      if (!error) {
        JsonArray traffic = doc["traffic"];

        if (!traffic.isNull()) {
          for (JsonObject road : traffic) {
            const char* road_name = road["road_name"];
            const char* phase = road["current_phase"];

            if (road_name != nullptr && phase != nullptr) {
              updateHardwareLeds(road_name, phase);
            }
          }
          gotValidData = true;
        }
      } else {
        Serial.print("JSON parse error: ");
        Serial.println(error.c_str());
      }
    } else if (httpCode == 403) {
      Serial.println("Server rejected the API key (HTTP 403). Check API_KEY in secrets.h.");
    } else {
      Serial.print("HTTP Error Code: ");
      Serial.println(httpCode);
    }
    http.end();
  } else {
    Serial.println("Wi-Fi Connection Lost! Reconnecting...");
    WiFi.reconnect();
  }

  if (gotValidData) {
    lastGoodResponse = millis();
  } else if (millis() - lastGoodResponse > FAILSAFE_TIMEOUT_MS) {
    flashAllYellow();   // fail-safe mode
  }

  delay(1000); // Poll server every 1 second
}

void updateHardwareLeds(const char* roadName, const char* phase) {
  if (strcmp(roadName, "Road A") == 0) {
    digitalWrite(ROAD_A_RED, strcmp(phase, "RED") == 0 ? HIGH : LOW);
    digitalWrite(ROAD_A_YEL, strcmp(phase, "YELLOW") == 0 ? HIGH : LOW);
    digitalWrite(ROAD_A_GRN, strcmp(phase, "GREEN") == 0 ? HIGH : LOW);
  }
  else if (strcmp(roadName, "Road B") == 0) {
    digitalWrite(ROAD_B_RED, strcmp(phase, "RED") == 0 ? HIGH : LOW);
    digitalWrite(ROAD_B_YEL, strcmp(phase, "YELLOW") == 0 ? HIGH : LOW);
    digitalWrite(ROAD_B_GRN, strcmp(phase, "GREEN") == 0 ? HIGH : LOW);
  }
  else if (strcmp(roadName, "Road C") == 0) {
    digitalWrite(ROAD_C_RED, strcmp(phase, "RED") == 0 ? HIGH : LOW);
    digitalWrite(ROAD_C_YEL, strcmp(phase, "YELLOW") == 0 ? HIGH : LOW);
    digitalWrite(ROAD_C_GRN, strcmp(phase, "GREEN") == 0 ? HIGH : LOW);
  }
}

void turnOffAllLights() {
  digitalWrite(ROAD_A_RED, LOW); digitalWrite(ROAD_A_YEL, LOW); digitalWrite(ROAD_A_GRN, LOW);
  digitalWrite(ROAD_B_RED, LOW); digitalWrite(ROAD_B_YEL, LOW); digitalWrite(ROAD_B_GRN, LOW);
  digitalWrite(ROAD_C_RED, LOW); digitalWrite(ROAD_C_YEL, LOW); digitalWrite(ROAD_C_GRN, LOW);
}

// Fail-safe: all three yellow lights blink (one change per loop, about 1 s on / 1 s off)
void flashAllYellow() {
  turnOffAllLights();
  flashOn = !flashOn;
  if (flashOn) {
    digitalWrite(ROAD_A_YEL, HIGH);
    digitalWrite(ROAD_B_YEL, HIGH);
    digitalWrite(ROAD_C_YEL, HIGH);
  }
}