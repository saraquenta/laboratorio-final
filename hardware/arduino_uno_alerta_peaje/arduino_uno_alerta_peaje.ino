/*
 * =============================================================================
 *  Dispositivo de alertas del Sistema Inteligente de Control de Peaje (Bono +5)
 *  Placa: Arduino Uno (ATmega328P) · Conexión: USB al navegador (Web Serial API)
 *
 *  El panel web HTTPS en Render (Chrome/Edge) envía 1 byte por comando a 9600 baudios:
 *    'B' -> Inferencia en curso : LED Azul (D8) parpadeando
 *    'G' -> Paso autorizado     : LED Verde (D9) fijo 3 s + 1 beep corto (D11)
 *    'R' -> Alerta              : LED Rojo (D10) parpadeo rápido + 3 beeps de alarma
 *                                 (evasión, sin saldo o placa ilegible)
 *    'I' -> Reposo              : todo apagado
 *  Responde "ACK:<cmd>" para que la web confirme la recepción.
 *  Sin delay() bloqueante: una máquina de estados con millis() atiende el puerto
 *  serie en todo momento (un comando nuevo interrumpe al anterior).
 * =============================================================================
 */

const uint8_t PIN_LED_AZUL  = 8;
const uint8_t PIN_LED_VERDE = 9;
const uint8_t PIN_LED_ROJO  = 10;
const uint8_t PIN_BUZZER    = 11;

const unsigned long BAUDIOS            = 9600;
const unsigned long PARPADEO_AZUL_MS   = 250;
const unsigned long TIEMPO_AZUL_MAX_MS = 15000;   // si no llega resultado, vuelve a reposo
const unsigned long TIEMPO_VERDE_MS    = 3000;
const unsigned long PARPADEO_ROJO_MS   = 100;
const unsigned long TIEMPO_ROJO_MS     = 3000;
const unsigned int  TONO_OK_HZ         = 2000;
const unsigned int  TONO_ALARMA_HZ     = 2800;

enum Estado { REPOSO, INFERENCIA, AUTORIZADO, ALERTA };
Estado estado = REPOSO;
unsigned long inicioEstado = 0;
unsigned long ultimoCambio = 0;
bool ledEncendido = false;
uint8_t beepsPendientes = 0;
unsigned long proximoBeep = 0;

void apagarTodo() {
  digitalWrite(PIN_LED_AZUL, LOW);
  digitalWrite(PIN_LED_VERDE, LOW);
  digitalWrite(PIN_LED_ROJO, LOW);
  noTone(PIN_BUZZER);
  ledEncendido = false;
  beepsPendientes = 0;
}

void cambiarEstado(Estado nuevo) {
  apagarTodo();
  estado = nuevo;
  inicioEstado = millis();
  ultimoCambio = inicioEstado;
  switch (nuevo) {
    case INFERENCIA:
      digitalWrite(PIN_LED_AZUL, HIGH);
      ledEncendido = true;
      break;
    case AUTORIZADO:
      digitalWrite(PIN_LED_VERDE, HIGH);
      tone(PIN_BUZZER, TONO_OK_HZ, 120);            // 1 beep corto
      break;
    case ALERTA:
      digitalWrite(PIN_LED_ROJO, HIGH);
      ledEncendido = true;
      beepsPendientes = 3;                           // 3 beeps de alarma
      proximoBeep = inicioEstado;
      break;
    case REPOSO:
    default:
      break;
  }
}

void atenderSerial() {
  while (Serial.available() > 0) {
    char c = (char) Serial.read();
    if (c >= 'a' && c <= 'z') c = c - 'a' + 'A';     // acepta minúsculas
    switch (c) {
      case 'B': cambiarEstado(INFERENCIA); break;
      case 'G': cambiarEstado(AUTORIZADO); break;
      case 'R': cambiarEstado(ALERTA); break;
      case 'I': cambiarEstado(REPOSO); break;
      default: continue;                             // ignora saltos de línea u otros bytes
    }
    Serial.print(F("ACK:"));
    Serial.println(c);
  }
}

void actualizar() {
  unsigned long ahora = millis();
  switch (estado) {
    case INFERENCIA:
      if (ahora - ultimoCambio >= PARPADEO_AZUL_MS) {
        ledEncendido = !ledEncendido;
        digitalWrite(PIN_LED_AZUL, ledEncendido ? HIGH : LOW);
        ultimoCambio = ahora;
      }
      if (ahora - inicioEstado >= TIEMPO_AZUL_MAX_MS) cambiarEstado(REPOSO);
      break;
    case AUTORIZADO:
      if (ahora - inicioEstado >= TIEMPO_VERDE_MS) cambiarEstado(REPOSO);
      break;
    case ALERTA:
      if (ahora - ultimoCambio >= PARPADEO_ROJO_MS) {
        ledEncendido = !ledEncendido;
        digitalWrite(PIN_LED_ROJO, ledEncendido ? HIGH : LOW);
        ultimoCambio = ahora;
      }
      if (beepsPendientes > 0 && ahora >= proximoBeep) {
        tone(PIN_BUZZER, TONO_ALARMA_HZ, 180);
        beepsPendientes--;
        proximoBeep = ahora + 350;
      }
      if (ahora - inicioEstado >= TIEMPO_ROJO_MS) cambiarEstado(REPOSO);
      break;
    case REPOSO:
    default:
      break;
  }
}

void autoPrueba() {
  // Secuencia corta al encender: azul, verde, rojo (verifica el cableado)
  const uint8_t leds[] = {PIN_LED_AZUL, PIN_LED_VERDE, PIN_LED_ROJO};
  for (uint8_t i = 0; i < 3; i++) {
    digitalWrite(leds[i], HIGH);
    delay(200);
    digitalWrite(leds[i], LOW);
  }
  tone(PIN_BUZZER, TONO_OK_HZ, 60);
}

void setup() {
  pinMode(PIN_LED_AZUL, OUTPUT);
  pinMode(PIN_LED_VERDE, OUTPUT);
  pinMode(PIN_LED_ROJO, OUTPUT);
  pinMode(PIN_BUZZER, OUTPUT);
  Serial.begin(BAUDIOS);
  autoPrueba();
  cambiarEstado(REPOSO);
  Serial.println(F("PEAJE_ARDUINO_UNO_LISTO"));
}

void loop() {
  atenderSerial();
  actualizar();
}
