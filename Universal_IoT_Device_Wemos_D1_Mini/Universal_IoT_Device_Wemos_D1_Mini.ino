/*
  UNIVERSAL IOT DEVICE - WEMOS D1 MINI (ESP8266)
  Adapted from Universal_IoT_Device(3).ino

  Features retained:
  - WiFiManager Wi-Fi + captive configuration portal
  - Device name, Device ID, location, API URL, API token
  - EEPROM persistent configuration (ESP8266 has no ESP32 Preferences/NVS)
  - Reed switch with 50 ms debounce
  - Battery voltage measurement on Wemos D1 Mini A0
  - JSON POST compatible with Laravel bathroom/update
  - Immediate telemetry on door change; heartbeat every 60 seconds
  - Wi-Fi modem sleep for balanced power while keeping prompt response
  - Hold D7 button for 2 seconds to open configuration portal

  PIN MAP (Wemos D1 Mini ESP8266):
    D5 / GPIO14 : reed switch to GND (LOW = closed)
    D7 / GPIO13 : configuration button to GND (hold 2 seconds)
    A0          : battery divider midpoint

  BATTERY SENSING:
    Battery+ -- 100K -- A0 -- 100K -- GND
    Add 100nF from A0 to GND. Battery negative and Wemos GND must be common.
    This assumes a genuine/common Wemos D1 Mini A0 input range (~3.2V board input).
    Verify your clone's A0 maximum before connecting. Never connect raw cell pack
    directly to A0. Calibrate BATTERY_VOLTS_PER_ADC_COUNT with a multimeter.

  POWER:
    For 2xAA NiMH, use a regulated 3.3V supply/boost suitable for ESP8266 Wi-Fi
    current peaks. Do not feed 2xAA directly into 3V3 or VIN.
    Modem sleep is used instead of deep sleep: door changes remain detectable
    without waiting for a timer wake. Whole-board current must be measured.

  SECURITY:
    HTTPS setInsecure() is for initial testing only; production should validate CA.
*/

#include <ESP8266WiFi.h>
#include <EEPROM.h>
#include <WiFiManager.h>
#include <ESP8266HTTPClient.h>
#include <WiFiClient.h>
#include <WiFiClientSecure.h>
#include <math.h>

// ---------------- PIN CONFIGURATION ----------------
#define CONFIG_BUTTON_PIN D7   // GPIO13, button from pin to GND
#define MAGNETIC_PIN      D5   // GPIO14, reed switch from pin to GND
#define BATTERY_ADC_PIN   A0

// ---------------- TIMING ----------------
const unsigned long BATTERY_READ_INTERVAL_MS = 60000UL;
const unsigned long MAGNETIC_DEBOUNCE_MS = 50UL;
const unsigned long CONFIG_BUTTON_HOLD_MS = 2000UL;
const unsigned long TELEMETRY_INTERVAL_MS = 60000UL;
const unsigned long WIFI_RETRY_INTERVAL_MS = 15000UL;

// ---------------- BATTERY SETTINGS ----------------
const float BATTERY_VOLTS_PER_ADC_COUNT = 6.4f / 1023.0f; // initial only; calibrate
const float BATTERY_CAL_FACTOR = 1.000f;

// ---------------- WIFI PORTAL ----------------
const char* AP_NAME = "SETUP";
const char* AP_PASSWORD = "admin123"; // Change before deployment (8+ chars)

const char* DEFAULT_DEVICE_ID = "ESP8266_BATHROOM_001";
const char* DEFAULT_DEVICE_NAME = "Kamar Mandi Lantai 1";
const char* DEFAULT_LOCATION = "Gedung Utama";
const char* DEFAULT_API_URL = "http://192.168.1.37:8000/api/bathroom/update";

// ---------------- GLOBAL OBJECTS ----------------
WiFiManager wifiManager;

struct DeviceConfig {
  char deviceName[41];
  char deviceId[41];
  char location[61];
  char apiUrl[181];
  char apiToken[181];
};

struct StoredConfig {
  uint32_t magic;
  DeviceConfig config;
};

const uint32_t CONFIG_MAGIC = 0x574D4431; // WMD1
const size_t EEPROM_SIZE_BYTES = 512;
DeviceConfig config;

struct BatteryData {
  float voltage;
  int percent;
  const char* status;
};
BatteryData battery = {0.0f, 0, "UNKNOWN"};

bool lastRawMagneticState = HIGH;
bool stableMagneticState = HIGH;
unsigned long lastMagneticChangeMs = 0;
unsigned long lastBatteryReadMs = 0;
unsigned long lastTelemetryAttemptMs = 0;
unsigned long lastWifiRetryMs = 0;
unsigned long configButtonPressedAt = 0;
bool configButtonHandled = false;
bool portalFieldsRegistered = false;

char wmDeviceName[41];
char wmDeviceId[41];
char wmLocation[61];
char wmApiUrl[181];
char wmApiToken[181];

WiFiManagerParameter pDeviceName("device_name", "Device Name", "", 40);
WiFiManagerParameter pDeviceId("device_id", "Device ID", "", 40);
WiFiManagerParameter pLocation("location", "Device Location", "", 60);
WiFiManagerParameter pApiUrl("api_url", "API URL (POST endpoint)", "", 180);
WiFiManagerParameter pApiToken("api_token", "API Token (blank keeps current token)", "", 180);

// ---------------- SMALL CONFIG HELPERS ----------------
void copyText(char* destination, size_t capacity, const String& value) {
  if (capacity == 0) return;
  value.substring(0, capacity - 1).toCharArray(destination, capacity);
  destination[capacity - 1] = '\0';
}

void setDefaults() {
  memset(&config, 0, sizeof(config));
  strlcpy(config.deviceName, DEFAULT_DEVICE_NAME, sizeof(config.deviceName));
  strlcpy(config.deviceId, DEFAULT_DEVICE_ID, sizeof(config.deviceId));
  strlcpy(config.location, DEFAULT_LOCATION, sizeof(config.location));
  strlcpy(config.apiUrl, DEFAULT_API_URL, sizeof(config.apiUrl));
}

void loadConfig() {
  EEPROM.begin(EEPROM_SIZE_BYTES);
  StoredConfig stored;
  EEPROM.get(0, stored);

  if (stored.magic == CONFIG_MAGIC && stored.config.deviceId[0] != '\0') {
    memcpy(&config, &stored.config, sizeof(config));
    Serial.println(F("[CONFIG] Loaded from EEPROM."));
  } else {
    setDefaults();
    Serial.println(F("[CONFIG] No saved configuration; using defaults."));
    saveConfig();
  }

  if (config.deviceName[0] == '\0') strlcpy(config.deviceName, DEFAULT_DEVICE_NAME, sizeof(config.deviceName));
  if (config.deviceId[0] == '\0') strlcpy(config.deviceId, DEFAULT_DEVICE_ID, sizeof(config.deviceId));
  if (config.location[0] == '\0') strlcpy(config.location, DEFAULT_LOCATION, sizeof(config.location));
  if (config.apiUrl[0] == '\0') strlcpy(config.apiUrl, DEFAULT_API_URL, sizeof(config.apiUrl));

  Serial.printf("[CONFIG] Device ID: %s\n", config.deviceId);
  Serial.printf("[CONFIG] API URL: %s\n", config.apiUrl);
  Serial.printf("[CONFIG] API token: %s\n", config.apiToken[0] ? "AVAILABLE" : "MISSING");
}

void saveConfig() {
  StoredConfig stored;
  stored.magic = CONFIG_MAGIC;
  memcpy(&stored.config, &config, sizeof(config));
  EEPROM.put(0, stored);
  bool ok = EEPROM.commit();
  Serial.printf("[CONFIG] EEPROM save: %s\n", ok ? "OK" : "FAILED");
}

// ---------------- WIFI MANAGER PORTAL ----------------
void preparePortalFields() {
  strlcpy(wmDeviceName, config.deviceName, sizeof(wmDeviceName));
  strlcpy(wmDeviceId, config.deviceId, sizeof(wmDeviceId));
  strlcpy(wmLocation, config.location, sizeof(wmLocation));
  strlcpy(wmApiUrl, config.apiUrl, sizeof(wmApiUrl));
  wmApiToken[0] = '\0'; // never display stored secret

  pDeviceName.setValue(wmDeviceName, sizeof(wmDeviceName));
  pDeviceId.setValue(wmDeviceId, sizeof(wmDeviceId));
  pLocation.setValue(wmLocation, sizeof(wmLocation));
  pApiUrl.setValue(wmApiUrl, sizeof(wmApiUrl));
  pApiToken.setValue(wmApiToken, sizeof(wmApiToken));
}

void registerPortalFields() {
  if (portalFieldsRegistered) return;
  wifiManager.addParameter(&pDeviceName);
  wifiManager.addParameter(&pDeviceId);
  wifiManager.addParameter(&pLocation);
  wifiManager.addParameter(&pApiUrl);
  wifiManager.addParameter(&pApiToken);
  portalFieldsRegistered = true;
}

void savePortalFields() {
  String name = String(pDeviceName.getValue()); name.trim();
  String id = String(pDeviceId.getValue()); id.trim();
  String location = String(pLocation.getValue()); location.trim();
  String apiUrl = String(pApiUrl.getValue()); apiUrl.trim();
  String apiToken = String(pApiToken.getValue()); apiToken.trim();

  if (name.length()) copyText(config.deviceName, sizeof(config.deviceName), name);
  if (id.length()) copyText(config.deviceId, sizeof(config.deviceId), id);
  if (location.length()) copyText(config.location, sizeof(config.location), location);
  if (apiUrl.startsWith("http://") || apiUrl.startsWith("https://")) {
    copyText(config.apiUrl, sizeof(config.apiUrl), apiUrl);
  }
  if (apiToken.length()) copyText(config.apiToken, sizeof(config.apiToken), apiToken);

  saveConfig();
}

void startManualConfigurationPortal() {
  Serial.println(F("[PORTAL] Starting configuration portal..."));
  preparePortalFields();
  WiFi.disconnect();
  WiFi.mode(WIFI_AP_STA);
  bool connected = wifiManager.startConfigPortal(AP_NAME, AP_PASSWORD);
  if (connected) {
    savePortalFields();
    Serial.print(F("[PORTAL] Connected, IP: "));
    Serial.println(WiFi.localIP());
  } else {
    Serial.println(F("[PORTAL] Timed out; saved configuration retained."));
  }
  delay(500);
  ESP.restart();
}

// ---------------- BATTERY MONITOR ----------------
float readBatteryVoltage() {
  const uint8_t samples = 32;
  uint32_t total = 0;
  analogRead(BATTERY_ADC_PIN); // discard first conversion
  delay(5);
  for (uint8_t i = 0; i < samples; i++) {
    total += analogRead(BATTERY_ADC_PIN);
    delay(2);
  }
  float rawAverage = (float)total / samples;
  return rawAverage * BATTERY_VOLTS_PER_ADC_COUNT * BATTERY_CAL_FACTOR;
}

// Rough indicator only for a 2-cell NiMH series pack; not a precision fuel gauge.
int estimateNiMHBatteryPercent(float voltage) {
  const float v[] = {2.00f, 2.10f, 2.20f, 2.28f, 2.36f, 2.44f, 2.52f, 2.60f, 2.70f, 2.85f, 2.95f};
  const int pct[] = {0, 5, 10, 20, 30, 40, 50, 60, 70, 90, 100};
  if (voltage <= v[0]) return 0;
  if (voltage >= v[10]) return 100;
  for (int i = 0; i < 10; i++) {
    if (voltage <= v[i + 1]) {
      float ratio = (voltage - v[i]) / (v[i + 1] - v[i]);
      return constrain((int)roundf(pct[i] + ratio * (pct[i + 1] - pct[i])), 0, 100);
    }
  }
  return 0;
}

void updateBattery() {
  battery.voltage = readBatteryVoltage();
  battery.percent = estimateNiMHBatteryPercent(battery.voltage);
  if (battery.voltage < 2.10f) battery.status = "CRITICAL";
  else if (battery.voltage < 2.25f) battery.status = "LOW";
  else battery.status = "NORMAL";
  Serial.printf("[BATTERY] %.3f V | estimated %d%% | %s\n", battery.voltage, battery.percent, battery.status);
}

// ---------------- REED SWITCH ----------------
String getDoorState() {
  return stableMagneticState == LOW ? "closed" : "open";
}

void initializeMagneticSensor() {
  pinMode(MAGNETIC_PIN, INPUT_PULLUP);
  stableMagneticState = digitalRead(MAGNETIC_PIN);
  lastRawMagneticState = stableMagneticState;
  lastMagneticChangeMs = millis();
  Serial.println("[MAGNETIC] Initial state: " + getDoorState());
}

bool updateMagneticSensor() {
  bool rawState = digitalRead(MAGNETIC_PIN);
  unsigned long now = millis();
  if (rawState != lastRawMagneticState) {
    lastRawMagneticState = rawState;
    lastMagneticChangeMs = now;
  }
  if ((now - lastMagneticChangeMs) >= MAGNETIC_DEBOUNCE_MS && rawState != stableMagneticState) {
    stableMagneticState = rawState;
    Serial.println("[MAGNETIC] Changed: " + getDoorState());
    return true;
  }
  return false;
}

// ---------------- JSON / API ----------------
String jsonEscape(const String& input) {
  String out;
  for (size_t i = 0; i < input.length(); i++) {
    char c = input[i];
    if (c == '"' || c == '\\') { out += '\\'; out += c; }
    else if (c == '\n') out += "\\n";
    else if (c == '\r') out += "\\r";
    else if ((uint8_t)c >= 0x20) out += c;
  }
  return out;
}

String buildTelemetryJson() {
  String json = "{";
  json += "\"device_code\":\"" + jsonEscape(String(config.deviceId)) + "\",";
  json += "\"door_state\":\"" + getDoorState() + "\",";
  json += "\"battery_percent\":" + String(constrain(battery.percent, 0, 100));
  json += "}";
  return json;
}

bool postTelemetry(int& httpCode, String& responseBody) {
  httpCode = 0;
  responseBody = "";
  if (WiFi.status() != WL_CONNECTED) { responseBody = "WiFi disconnected"; return false; }
  if (!config.apiUrl[0] || !config.deviceId[0] || !config.apiToken[0]) {
    responseBody = "API URL, Device ID, or API token missing"; return false;
  }

  HTTPClient http;
  WiFiClient plainClient;
  WiFiClientSecure secureClient;
  String url(config.apiUrl);
  bool https = url.startsWith("https://");
  if (https) {
    secureClient.setInsecure(); // testing only; install CA certificate for production
    if (!http.begin(secureClient, url)) { responseBody = "HTTPS begin failed"; return false; }
  } else {
    if (!http.begin(plainClient, url)) { responseBody = "HTTP begin failed"; return false; }
  }

  http.setTimeout(8000);
  http.addHeader("Content-Type", "application/json");
  http.addHeader("Accept", "application/json");
  http.addHeader("Authorization", "Bearer " + String(config.apiToken));
  String payload = buildTelemetryJson();
  Serial.println("[API] POST: " + payload);
  httpCode = http.POST(payload);
  if (httpCode > 0) {
    responseBody = http.getString();
    if (responseBody.length() > 700) responseBody = responseBody.substring(0, 700);
  } else {
    responseBody = HTTPClient::errorToString(httpCode);
  }
  http.end();
  return httpCode >= 200 && httpCode < 300;
}

bool sendTelemetry(const char* reason) {
  Serial.printf("[API] Send reason: %s\n", reason);
  int code = 0;
  String response;
  bool ok = postTelemetry(code, response);
  Serial.printf("[HTTP] %d (%s)\n", code, ok ? "SUCCESS" : "FAILED");
  if (response.length()) Serial.println(response);
  return ok;
}

// ---------------- SETUP ----------------
void setup() {
  Serial.begin(115200);
  delay(250);
  pinMode(CONFIG_BUTTON_PIN, INPUT_PULLUP);
  initializeMagneticSensor();
  loadConfig();
  updateBattery();

  preparePortalFields();
  registerPortalFields();
  wifiManager.setTitle("UNICTIVE IoT Configuration");
  wifiManager.setConnectTimeout(20);
  wifiManager.setConfigPortalTimeout(300);
  wifiManager.setCleanConnect(true);

  Serial.println(F("\n=== UNIVERSAL IOT DEVICE | WEMOS D1 MINI ==="));
  Serial.printf("[DEVICE] %s | ID: %s\n", config.deviceName, config.deviceId);
  Serial.printf("[API] %s\n", config.apiUrl);
  Serial.println(F("[WIFI] Auto-connect / captive portal..."));

  bool connected = wifiManager.autoConnect(AP_NAME, AP_PASSWORD);
  if (connected) {
    savePortalFields();
    WiFi.setSleepMode(WIFI_MODEM_SLEEP);
    WiFi.setAutoReconnect(true);
    Serial.print(F("[WIFI] Connected, IP: "));
    Serial.println(WiFi.localIP());
    sendTelemetry("boot");
  } else {
    Serial.println(F("[WIFI] Connection failed / portal timeout. Restarting."));
    delay(1000);
    ESP.restart();
  }

  lastBatteryReadMs = millis();
  lastTelemetryAttemptMs = millis();
  lastWifiRetryMs = millis();
}

// ---------------- MAIN LOOP ----------------
void loop() {
  unsigned long now = millis();

  if (now - lastBatteryReadMs >= BATTERY_READ_INTERVAL_MS) {
    lastBatteryReadMs = now;
    updateBattery();
  }

  if (updateMagneticSensor()) {
    if (WiFi.status() == WL_CONNECTED) sendTelemetry("reed switch changed");
    else Serial.println(F("[API] Door changed while offline; will report on reconnect/heartbeat."));
    lastTelemetryAttemptMs = millis();
  }

  if (now - lastTelemetryAttemptMs >= TELEMETRY_INTERVAL_MS) {
    lastTelemetryAttemptMs = now;
    if (WiFi.status() == WL_CONNECTED) sendTelemetry("60-second heartbeat");
    else Serial.println(F("[API] Heartbeat skipped; Wi-Fi disconnected."));
  }

  if (WiFi.status() != WL_CONNECTED && now - lastWifiRetryMs >= WIFI_RETRY_INTERVAL_MS) {
    lastWifiRetryMs = now;
    Serial.println(F("[WIFI] Reconnecting..."));
    WiFi.reconnect();
  }

  if (digitalRead(CONFIG_BUTTON_PIN) == LOW) {
    if (configButtonPressedAt == 0) configButtonPressedAt = now;
    if (!configButtonHandled && now - configButtonPressedAt >= CONFIG_BUTTON_HOLD_MS) {
      configButtonHandled = true;
      startManualConfigurationPortal();
    }
  } else {
    configButtonPressedAt = 0;
    configButtonHandled = false;
  }

  delay(5);
}
