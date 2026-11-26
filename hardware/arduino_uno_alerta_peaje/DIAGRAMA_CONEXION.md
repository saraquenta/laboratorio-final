# Arduino Uno · Dispositivo de alertas del peaje (Bono +5)

El Arduino Uno se conecta por **USB a la computadora del operador** y el **panel web HTTPS en Render** (Chrome o Edge de escritorio) le habla directamente con la **Web Serial API**. No hay servidores, scripts ni puentes locales: la página `https://<app>.onrender.com/panel` abre el puerto serie del navegador y envía 1 byte por evento.

## Materiales

| Cantidad | Componente | Nota |
|---|---|---|
| 1 | Arduino Uno R3 (original o clon CH340) + cable USB A-B | |
| 1 | LED azul 5 mm | Inferencia en curso |
| 1 | LED verde 5 mm | Paso autorizado |
| 1 | LED rojo 5 mm | Alerta (evasión / sin saldo / placa ilegible) |
| 3 | Resistencias de 220 Ω | Una en serie con cada LED |
| 1 | Buzzer **pasivo** 5 V (o activo, ver nota) | Beeps de confirmación/alarma |
| 1 | Protoboard + 6 cables macho-macho | |

## Tabla de pines

| Arduino Uno | Componente | Conexión |
|---|---|---|
| **D8** | LED azul | D8 → resistencia 220 Ω → ánodo (pata larga) del LED; cátodo → GND |
| **D9** | LED verde | D9 → resistencia 220 Ω → ánodo; cátodo → GND |
| **D10** | LED rojo | D10 → resistencia 220 Ω → ánodo; cátodo → GND |
| **D11** | Buzzer (+) | D11 → pata **+** del buzzer; pata **−** → GND |
| **GND** | Riel negativo de la protoboard | Todos los cátodos y el buzzer (−) |

> Buzzer activo: también funciona (suena con `tone()` a su frecuencia propia). Si suena débil, use uno pasivo.

## Diagrama en protoboard

```
                      ARDUINO UNO
                 ┌──────────────────────┐
                 │                 D11 ●├──────────────────────────────┐
                 │                 D10 ●├──────────────┐               │
                 │                  D9 ●├───────┐      │               │
                 │                  D8 ●├──┐    │      │               │
                 │                      │  │    │      │               │
                 │                 GND ●├──┼────┼──────┼───────────┐   │
                 └──────────┬───────────┘  │    │      │           │   │
                          [USB] ── al PC   │    │      │           │   │
                          (Chrome/Edge)    │    │      │           │   │
                                         [220Ω][220Ω][220Ω]        │   │
                                           │    │      │           │   │
                                          (A)  (A)    (A)          │ (+)
                                          LED  LED    LED          │ BUZZER
                                          AZUL VERDE  ROJO         │ (−)
                                          (K)  (K)    (K)          │   │
                                           │    │      │           │   │
   Riel GND (−) ═══════════════════════════╧════╧══════╧═══════════╧═══╧══
   (A) = ánodo, pata larga · (K) = cátodo, pata corta / lado plano
```

## Protocolo serie (9600 baudios, 8N1)

| Byte enviado por la web | Cuándo | Comportamiento | Respuesta |
|---|---|---|---|
| `B` | Inicia una inferencia (web o app móvil vía Pusher) | LED azul parpadea (máx. 15 s) | `ACK:B` |
| `G` | Paso autorizado (saldo descontado) | LED verde fijo 3 s + 1 beep corto | `ACK:G` |
| `R` | Evasión, sin saldo o placa ilegible | LED rojo parpadeo rápido 3 s + 3 beeps | `ACK:R` |
| `I` | Reposo / sin vehículo | Todo apagado | `ACK:I` |

Al encender: autoprueba (azul → verde → rojo + beep) y el mensaje `PEAJE_ARDUINO_UNO_LISTO`.

## Carga del firmware (Arduino IDE 2.x)

1. Abra `arduino_uno_alerta_peaje.ino`.
2. **Herramientas → Placa → Arduino AVR Boards → Arduino Uno**.
3. **Herramientas → Puerto →** el COM del Arduino (clones: driver CH340).
4. **Subir** (Ctrl+U). Pruebe en el **Monitor serie** (9600, "Sin ajuste de línea") enviando `B`, `G`, `R`, `I`.
5. **Cierre el Monitor serie** (solo un programa puede usar el puerto) y conéctelo desde la web con **Conectar Arduino Uno (USB)**.
