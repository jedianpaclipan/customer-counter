#pragma once
#if ENABLE_DASHBOARD
#include <WiFi.h>
#include <esp_system.h>
#include <HTTPClient.h>
#include <ArduinoJson.h>
#include <freertos/FreeRTOS.h>
#include <freertos/queue.h>

// Edit these four settings. API_BASE ends in /api/ with a trailing slash.
const char* WIFI_NAME = "YOUR_WIFI_NAME";
const char* WIFI_PASSWORD = "YOUR_WIFI_PASSWORD";
const char* API_BASE = "http://YOUR_LAPTOP_IP/customer-counter/api/";
const char* DEVICE_KEY = "YOUR_NEW_DEVICE_KEY";
// Network I/O runs in a separate task. Only loop() operates the physical alarm.
struct DeviceStatus {
  uint8_t mode;
  uint8_t remaining;
  uint32_t motionNumber;
  uint32_t motionAt;
};
QueueHandle_t statuses = nullptr;
void publishStatus(uint8_t mode, uint8_t remaining, uint32_t motionNumber, uint32_t motionAt) {
  DeviceStatus value{mode, remaining, motionNumber, motionAt};
  if (statuses) xQueueOverwrite(statuses, &value);
}
QueueHandle_t reports = nullptr;
QueueHandle_t requests = nullptr;


// Encode the key as form data, including keys containing '+' or '&'.
String formKey() {
  String body = "api_key=";
  for (const unsigned char *p = (const unsigned char *)DEVICE_KEY; *p; ++p) {
    char encoded[4];
    snprintf(encoded, sizeof(encoded), "%%%02X", (unsigned)*p);
    body += encoded;
  }
  return body;
}

bool postDevice(const char *path, String form, JsonDocument &reply) {
  WiFiClient client;
  HTTPClient http;
  if (!http.begin(client, String(API_BASE) + path)) return false;
  http.setConnectTimeout(1500);
  http.setTimeout(2000);
  http.addHeader("Content-Type", "application/x-www-form-urlencoded");
  int status = http.POST(form);
  String body;
  if (status == 200) body = http.getString();
  http.end();
  if (status != 200) {
    Serial.printf("Web: %s HTTP %d (check LAN address, Apache and device key)\n", path, status);
    return false;
  }
  if (deserializeJson(reply, body) || reply["status"] != "ok") {
    Serial.printf("Web: unexpected reply from %s\n", path);
    return false;
  }
  return true;
}

void queueReport(char kind) {
  if (!reports || WiFi.status() != WL_CONNECTED || xQueueSend(reports, &kind, 0) != pdTRUE)
    Serial.println("Local event only: Wi-Fi unavailable or upload queue full.");
}

void networkTask(void *) {
  WiFi.mode(WIFI_STA);
  WiFi.setAutoReconnect(true);
  WiFi.begin(WIFI_NAME, WIFI_PASSWORD);
  const String key = formKey();
  unsigned long lastBeat = 0, lastWiFiTry = millis();
  bool connected = false;
  const uint32_t bootId = esp_random();
  const char *names[] = {"OPEN", "ARMING", "ARMED", "ALARM"};
  DeviceStatus previous{};
  for (;;) {
    if (WiFi.status() != WL_CONNECTED) {
      if (connected) Serial.println("Wi-Fi disconnected. Local controls still work.");
      connected = false;
      if (millis() - lastWiFiTry >= 15000) {
        lastWiFiTry = millis();
        WiFi.reconnect();
      }
      vTaskDelay(pdMS_TO_TICKS(200));
      continue;
    }
    DeviceStatus current{};
    xQueuePeek(statuses, &current, 0);
    bool changed = current.mode != previous.mode || current.motionNumber != previous.motionNumber;
    if (!connected || millis() - lastBeat >= 1000 || (changed && millis() - lastBeat >= 100)) {
      if (!connected) {
        Serial.print("ESP32 Wi-Fi address: ");
        Serial.println(WiFi.localIP());
      }
      connected = true;
      lastBeat = millis();
      JsonDocument reply;
      String body = key + "&mode=" + names[current.mode] + "&remaining=" + String(current.remaining);
      if (current.motionNumber && millis() - current.motionAt < 5000) {
        char token[17];
        snprintf(token, sizeof(token), "%08lx%08lx", (unsigned long)bootId, (unsigned long)current.motionNumber);
        body += "&motion=";
        body += token;
      }
      previous = current;
      if (postDevice("heartbeat.php", body, reply)) {
        const char *state = reply["alarm"] | "";
        if (!strcmp(state, "armed") || !strcmp(state, "disarmed")) {
          bool arm = !strcmp(state, "armed");
          xQueueOverwrite(requests, &arm);
        }
      }
    }
    char kind;
    if (xQueueReceive(reports, &kind, pdMS_TO_TICKS(50)) == pdTRUE) {
      JsonDocument reply;
      bool sent = kind == '!' ? postDevice("alarm_trigger.php", key, reply)
          : postDevice("event.php", key + (kind == 'I' ? "&event_type=ENTRY" : "&event_type=EXIT"), reply);
      if (sent) Serial.println(reply["message"].as<String>());
      else Serial.println("Upload unconfirmed. Check dashboard records before resending.");
    }
  }
}


void startDashboard() {
  statuses = xQueueCreate(1, sizeof(DeviceStatus));
  reports = xQueueCreate(16, sizeof(char));
  requests = xQueueCreate(1, sizeof(bool));
  if (!statuses || !reports || !requests ||
      xTaskCreate(networkTask, "dashboard", 8192, nullptr, 1, nullptr) != pdPASS) {
    Serial.println("Network task unavailable. Running locally.");
  }
}

bool dashboardRequest(bool &arm) {
  return requests && xQueueReceive(requests, &arm, 0) == pdTRUE;
}

#else
void publishStatus(uint8_t, uint8_t, uint32_t, uint32_t) {}
void queueReport(char) {}
void startDashboard() {}
bool dashboardRequest(bool &) { return false; }
#endif
