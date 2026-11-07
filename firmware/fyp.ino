#include <WiFi.h>
#include <HTTPClient.h>
#include <ArduinoJson.h>

// 1. WiFi Configuration
const char* ssid = "Dasimin74@2.4";        // Change to your Wi-Fi SSID
const char* password = "19April#1974"; // Change to your Wi-Fi Password

// 2. Server API Endpoint (Replace IP with your computer's local IP address)
// Type 'ipconfig' in CMD to get your local IPv4 address (e.g., http://192.168.1.50/...)
const char* serverUrl = "http://192.168.0.8/smart_traffic/api/get_status.php";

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
  Serial.println(ssid);
  WiFi.begin(ssid, password);

  while (WiFi.status() != WL_CONNECTED) {
    delay(500);
    Serial.print(".");
  }

  Serial.println("\n✅ Wi-Fi Connected!");
  Serial.print("ESP32 IP Address: ");
  Serial.println(WiFi.localIP());
}

void loop() {
  if (WiFi.status() == WL_CONNECTED) {
    HTTPClient http;
    http.begin(serverUrl);
    int httpCode = http.GET();

    if (httpCode == 200) {
      String payload = http.getString();
      
      // Parse JSON Payload
      StaticJsonDocument<1024> doc;
      DeserializationError error = deserializeJson(doc, payload);

      if (!error) {
        JsonArray traffic = doc["traffic"];

        for (JsonObject road : traffic) {
          const char* road_name = road["road_name"];
          const char* phase = road["current_phase"];

          updateHardwareLeds(road_name, phase);
        }
      }
    } else {
      Serial.print("HTTP Error Code: ");
      Serial.println(httpCode);
    }
    http.end();
  } else {
    Serial.println("Wi-Fi Connection Lost!");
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