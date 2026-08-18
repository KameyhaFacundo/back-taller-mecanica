# Setup del bot de WhatsApp (Meta Cloud API)

Guía para conectar el número del taller al bot. Todo se hace en
https://developers.facebook.com.

## 1. Crear la app
- Iniciar sesión con la cuenta de Facebook del taller → My Apps → Create App → tipo **Business**.
- Crear (o vincular) un **Meta Business Portfolio**.

## 2. Agregar WhatsApp
- Add product → **WhatsApp**.
- **WhatsApp → API Setup → Add phone number** → `3815069332` (con código país: `+54 9 381 5069332`).
- Esto crea la WABA. Ojo: si el número tiene WhatsApp personal, se desvincula de la app.
- Llega un **SMS/llamada** para confirmar el número.

## 3. Credenciales (para el `.env` del backend)
En **API Setup**:
- **Phone number ID** → `WHATSAPP_PHONE_NUMBER_ID`
- **Generate token** (permisos `whatsapp_business_messaging` + `whatsapp_business_management`) → `WHATSAPP_TOKEN`
- **App Settings → Basic → App Secret** → `WHATSAPP_APP_SECRET`
- **Verify token**: inventar uno, ej. `taller-bot-2026` → `WHATSAPP_VERIFY_TOKEN` (mismo valor en `.env` y en el webhook de Meta)

## 4. Webhook (prueba en local)
- `ngrok http 8000` → URL tipo `https://xxxx.ngrok-free.app`.
- Meta → **App Settings → WhatsApp → Configuration → Webhook → Edit**:
  - Callback URL: `https://xxxx.ngrok-free.app/api/publico/whatsapp/webhook`
  - Verify token: `taller-bot-2026`
- **Webhook fields** → suscribir **messages**.

## 5. `.env` del backend (`back-taller-automovil/.env`)
```
WHATSAPP_TOKEN=EAAG... (token generado)
WHATSAPP_PHONE_NUMBER_ID=1234567890
WHATSAPP_VERIFY_TOKEN=taller-bot-2026
WHATSAPP_APP_SECRET=...
WHATSAPP_WEBHOOK_SECRET=<ya cargado>
```
Luego: `php artisan migrate` (aplica la migración ENUM de `origen`).

## 6. Probar
- Backend arriba (`php artisan serve`) + ngrok activo.
- Escribirle al número desde otro celular → el bot responde con el menú de servicios y agenda el turno.

## Frontend (ya resuelto)
- `front-taller-automovil/.env`: `VITE_WA_TALLER=5493815069332` → habilita el botón "Pedir turno por WhatsApp".
- Reiniciar `npm run dev` después de tocar `.env`.