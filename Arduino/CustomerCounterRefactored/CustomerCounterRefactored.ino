// Set to 1 for the PHP dashboard, then edit the four settings in Dashboard.h.
#define ENABLE_DASHBOARD 1
#include <Arduino.h>
#include "Dashboard.h"

#include <Wire.h>
#include <Adafruit_GFX.h>
#include <Adafruit_SSD1306.h>

const byte TRIG_A = 32, ECHO_A = 34, TRIG_B = 33, ECHO_B = 35;
const byte PIR = 27, GREEN = 25, RED = 23, BUZZER = 26;
const int HIT_A = 50, CLEAR_A = 60, HIT_B = 50, CLEAR_B = 60;
const unsigned long CROSS_MS = 3000;
const unsigned long EXIT_MS = 30000, WARM_MS = 60000;
Adafruit_SSD1306 oled(128, 64, &Wire, -1);

enum Mode { OPEN, ARMING, ARMED, ALARM };
Mode mode = OPEN;
unsigned long entries = 0, exits = 0, inside = 0;
const char* lastMove = "Waiting";
unsigned long bootAt, armAt, alarmAt, firstAt;
bool warmed = false, oledOK = false, locked = true;
bool pirHigh = false, sounding = false;
int cmA = -1, cmB = -1;
int a = -1, b = -1;  // -1 unknown, 0 clear, 1 blocked
enum Beam { NONE, A_ONLY, B_ONLY };
Beam firstBeam = NONE, lastBeam = NONE;
bool webControl = ENABLE_DASHBOARD;
const unsigned long PING_INTERVAL_MS = 65;
const int BEEP_HZ = 2000;

int distanceCm(byte trig, byte echo) {
  digitalWrite(trig, LOW);
  delayMicroseconds(2);
  digitalWrite(trig, HIGH);
  delayMicroseconds(10);
  digitalWrite(trig, LOW);
  unsigned long us = pulseIn(echo, HIGH, 25000);
  return us ? int(us / 58) : -1;
}

int beamState(int cm, int hit, int clear, int old) {
  if (cm < 0) return -1;
  if (cm <= hit) return 1;
  if (cm >= clear) return 0;
  return old;
}

void resetCrossing() {
  firstBeam = lastBeam = NONE;
  locked = true;
}

void recordCrossing(bool entering) {
  if (entering) {
    ++entries;
    ++inside;
    lastMove = "IN";
  } else {
    ++exits;
    if (inside > 0) --inside;
    lastMove = "OUT";
  }
  tone(BUZZER, BEEP_HZ, 180);
  queueReport(entering ? 'I' : 'O');
  Serial.printf("%s | Entries %lu | Exits %lu | Inside %lu\n",
                lastMove, entries, exits, inside);
}

void countDoorway(unsigned long now) {
  if (a < 0 || b < 0) {
    resetCrossing();
    return;
  }
  if (firstBeam != NONE && now - firstAt > CROSS_MS) resetCrossing();

  bool clear = a == 0 && b == 0;
  if (locked) {
    if (clear) locked = false;
    return;
  }
  if (clear) {
    if (firstBeam != NONE && lastBeam != firstBeam) {
      recordCrossing(firstBeam == A_ONLY);
      firstBeam = lastBeam = NONE;
    }
    return; // A short gap between sensors is allowed until the timeout.
  }
  if (a == 1 && b == 1) {
    if (firstBeam == NONE) resetCrossing();
    return;
  }
  lastBeam = a == 1 ? A_ONLY : B_ONLY;
  if (firstBeam == NONE) {
    firstBeam = lastBeam;
    firstAt = now;
  }
}

void armStore() {
  if (mode != OPEN) return;
  mode = ARMING;
  armAt = millis();
  noTone(BUZZER);
  resetCrossing();
  Serial.println("STORE CLOSED - exit delay started");
}

void disarmStore() {
  mode = OPEN;
  noTone(BUZZER);
  sounding = false;
  resetCrossing();
  Serial.println("STORE OPEN - totals preserved");
}

void readCommands() {
  static String line;
  while (Serial.available()) {
    char c = Serial.read();
    if (c == '\n' || c == '\r') {
      line.trim();
      line.toUpperCase();
      if (line == "ARM" || line == "DISARM") {
        webControl = false;
        if (line == "ARM") armStore(); else disarmStore();
        if (ENABLE_DASHBOARD) Serial.println("Local control. Send WEB to resume dashboard control.");
      }
      else if (ENABLE_DASHBOARD && line == "WEB") {
        webControl = true;
        Serial.println("Dashboard control resumes on the next heartbeat.");
      }
      else if (line.length()) Serial.println(ENABLE_DASHBOARD ? "Commands: ARM, DISARM, WEB" : "Commands: ARM, DISARM");
      line = "";
    } else if (line.length() < 32) line += c;
  }
}

uint32_t motionNumber = 0, motionAt = 0;

void pollPIR(unsigned long now) {
  bool high = digitalRead(PIR) == HIGH;
  if ((mode == ARMED || mode == ALARM) && high && !pirHigh) {
    motionAt = now;
    ++motionNumber;
    if (mode == ARMED) {
      mode = ALARM;
      alarmAt = now;
      queueReport('!');
      Serial.println("AFTER-HOURS MOTION - send DISARM");
    }
  }
  pirHigh = high;
}

void sampleDoorway() {
  static bool nextA = true;
  static unsigned long lastPing = 0;
  unsigned long now = millis();
  if (now - lastPing < PING_INTERVAL_MS) return;
  lastPing = now;
  if (nextA) {
    cmA = distanceCm(TRIG_A, ECHO_A);
    a = beamState(cmA, HIT_A, CLEAR_A, a);
  } else {
    cmB = distanceCm(TRIG_B, ECHO_B);
    b = beamState(cmB, HIT_B, CLEAR_B, b);
  }
  now = millis();
  if (!nextA && mode == OPEN) countDoorway(now); // Evaluate complete A/B pairs.
  nextA = !nextA;
}

void updateMode(unsigned long now) {
  if (!warmed && now - bootAt >= WARM_MS) warmed = true;
  if (mode == ARMING && now - armAt >= EXIT_MS && warmed &&
      !pirHigh && a == 0 && b == 0) {
    mode = ARMED;
    Serial.println("ARMED");
  }

}

void updateIndicators(unsigned long now) {
  bool pulse = mode == ALARM && ((now - alarmAt) / 350) % 2 == 0;
  if (pulse != sounding) {
    sounding = pulse;
    if (pulse) tone(BUZZER, BEEP_HZ);
    else noTone(BUZZER);
  }
  digitalWrite(RED, pulse || (mode == OPEN && a == 0 && b == 0));
  digitalWrite(GREEN, mode == OPEN && (a == 1 || b == 1));
}

const char* missingBeam() {
  if (cmA < 0 && cmB < 0) return "No echo: A and B";
  if (cmA < 0) return "No echo: A";
  if (cmB < 0) return "No echo: B";
  return "Clear both beams";
}

void showScreen(unsigned long now) {
  if (!oledOK) return;
  oled.clearDisplay();
  oled.setCursor(0, 0);
  if (mode == OPEN) {
    oled.println("STORE OPEN");
    oled.print("Entries: "); oled.println(entries);
    oled.print("Exits:   "); oled.println(exits);
    oled.print("Inside:  "); oled.println(inside);
    oled.print("Last movement: "); oled.println(lastMove);
    if (a < 0 || b < 0) oled.println(missingBeam());
  } else if (mode == ARMING) {
    oled.println("STORE CLOSED");
    unsigned long elapsed = now - armAt;
    if (elapsed < EXIT_MS) {
      oled.print("Exit in ");
      oled.print((EXIT_MS - elapsed + 999) / 1000);
      oled.println(" s");
    } else if (!warmed) oled.println("PIR warming up");
    else if (a < 0 || b < 0) oled.println(missingBeam());
    else {
      if (pirHigh) oled.println("PIR: motion active");
      if (a != 0) oled.printf("A: %d cm, need 60+\n", cmA);
      if (b != 0) oled.printf("B: %d cm, need 60+\n", cmB);
    }
  } else {
    oled.println(mode == ARMED ? "ARMED" : "AFTER-HOURS MOTION");
    if (mode == ALARM) oled.println("Send DISARM to stop");
  }
  oled.display();
}

void startupTest() {
  digitalWrite(RED, HIGH);
  tone(BUZZER, BEEP_HZ, 500);
  delay(1000);
  digitalWrite(RED, LOW);
}

void startDisplay() {
  Wire.begin(21, 22);
  for (byte addr = 0x3C; addr <= 0x3D && !oledOK; addr++) {
    Wire.beginTransmission(addr);
    if (Wire.endTransmission() == 0)
      oledOK = oled.begin(SSD1306_SWITCHCAPVCC, addr, false, false);
  }
  if (oledOK) { oled.setTextSize(1); oled.setTextColor(SSD1306_WHITE); }
  else Serial.println("OLED missing - check power, SDA and SCL");
}

void setup() {
  Serial.begin(115200);
  bootAt = millis();
  pinMode(TRIG_A, OUTPUT); pinMode(ECHO_A, INPUT);
  pinMode(TRIG_B, OUTPUT); pinMode(ECHO_B, INPUT);
  pinMode(PIR, INPUT_PULLDOWN);
  pinMode(RED, OUTPUT); pinMode(GREEN, OUTPUT); pinMode(BUZZER, OUTPUT);
  digitalWrite(TRIG_A, LOW); digitalWrite(TRIG_B, LOW);
  digitalWrite(RED, LOW); digitalWrite(GREEN, LOW); digitalWrite(BUZZER, LOW);
  startupTest();
  startDisplay();
  startDashboard();
  Serial.println(ENABLE_DASHBOARD ? "STORE OPEN | Commands: ARM, DISARM, WEB"
                                  : "STORE OPEN | Commands: ARM, DISARM");
}

void loop() {
  readCommands();
  bool requestedArm;
  if (dashboardRequest(requestedArm) && webControl) {
    if (requestedArm && mode == OPEN) armStore();
    if (!requestedArm && mode != OPEN) disarmStore();
  }
  pollPIR(millis());
  sampleDoorway();
  unsigned long now = millis();
  updateMode(now);
  unsigned long elapsed = now - armAt;
  uint8_t remaining = mode == ARMING && elapsed < EXIT_MS ? (EXIT_MS - elapsed + 999) / 1000 : 0;
  publishStatus(mode, remaining, motionNumber, motionAt);
  updateIndicators(now);
  static unsigned long screenAt = 0, logAt = 0;
  if (now - screenAt >= 250) { screenAt = now; showScreen(now); }
  if (now - logAt >= 500) {
    logAt = now;
    Serial.printf("A=%d cm  B=%d cm  PIR=%d\n", cmA, cmB, int(pirHigh));
  }
  delay(1);
}

