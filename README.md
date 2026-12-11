# Lucuma Calendar

Plugin de WordPress para agendar reuniones, estilo Calendly/TidyCal, conectado a Google Calendar y con eventos para Google Tag Manager. Es la base para crecer hacia algo tipo Amelia (ver Hoja de ruta).

## Qué hace (v0.1.0)

- Shortcode `[lucuma_calendar]`: calendario mensual → horarios del día → formulario → confirmación. Funciona en páginas normales y en el elemento Shortcode de Bricks.
- Horarios por día de la semana, duración, intervalo, margen entre reuniones, aviso mínimo, días abiertos y fechas bloqueadas.
- Google Calendar: lee los ocupados (freeBusy) de uno o varios calendarios y crea el evento con el cliente como invitado + enlace de Google Meet. Google le manda la invitación al cliente.
- El visitante ve los horarios convertidos a su zona horaria (sirve para clientes de Perú y de EE. UU.).
- Reservas guardadas en WordPress (menú Lucuma Calendar › Reservas). Mandar una reserva a la papelera cancela el evento en Google y avisa al invitado.
- Aviso por correo al equipo. Si Google no está conectado o falla, el cliente recibe un correo de confirmación de WordPress.
- Protecciones: verificación del horario en el servidor justo antes de reservar, candado contra doble reserva, campo trampa anti-bots y límite de 5 reservas por IP por hora.

## Instalación

1. Descarga el ZIP del repo y súbelo en Plugins › Añadir nuevo › Subir plugin (o haz `git clone` en `wp-content/plugins/lucuma-calendar`).
2. Actívalo. Los enlaces permanentes deben estar en "Nombre de la entrada" (la URI de redirección usa la REST API).
3. Ve a **Lucuma Calendar › Ajustes**, configura horarios y pega `[lucuma_calendar]` en la página de agenda.

Atributos opcionales del shortcode: `title`, `description`, `accent` (ej. `[lucuma_calendar accent="#1C8E80"]`).

## Conectar Google Calendar

Una sola vez por sitio, con la cuenta de Google cuyo calendario se va a usar:

1. En https://console.cloud.google.com crea un proyecto (o usa uno existente).
2. **APIs y servicios › Biblioteca** → habilita **Google Calendar API**.
3. **Pantalla de consentimiento de OAuth** → tipo *Externo*, nombre de la app, correo de soporte. En permisos agrega `calendar.events` y `calendar.freebusy`.
4. **Publica la app** (estado *En producción*). Si queda en *Prueba*, Google vence el acceso a los 7 días y el calendario deja de funcionar. Al conectar aparecerá un aviso de "app no verificada": entra a *Configuración avanzada › Ir a …*; es normal para uso propio.
5. **Credenciales › Crear credenciales › ID de cliente de OAuth** → *Aplicación web*. En *URIs de redirección autorizados* pega la URI que muestra la página de Ajustes del plugin (`https://TU-SITIO/wp-json/lucuma-calendar/v1/oauth`).
6. Copia el Client ID y el Client Secret en Ajustes, guarda y pulsa **Conectar con Google**.

Sin conectar, el calendario igual funciona: bloquea solo con las reservas del propio sitio y no crea Meet.

## Eventos para Google Tag Manager

Todos se envían a `window.dataLayer` con `lc_meeting` (título) y `lc_duration` (minutos).

| Evento | Cuándo | Datos extra |
|---|---|---|
| `lucuma_calendar_view` | El calendario entra en pantalla (una vez) | — |
| `lucuma_calendar_date_select` | El visitante elige un día | `lc_date` |
| `lucuma_calendar_slot_select` | Elige un horario | `lc_date`, `lc_slot` |
| `lucuma_calendar_submit` | Envía el formulario | `lc_slot` |
| `lucuma_calendar_booked` | **Reserva confirmada (conversión)** | `lc_booking_id`, `lc_date`, `lc_slot`, `user_data`* |
| `lucuma_calendar_error` | Error al cargar o al reservar | `lc_error` |

\* `user_data` (`email`, `phone_number`) solo si se activa "GTM: datos del usuario" en Ajustes, para conversiones mejoradas de Google Ads. No mandarlo a GA4.

Configuración típica en GTM:

1. Variables de capa de datos: `lc_booking_id`, `lc_slot`, `lc_date`, `lc_meeting`.
2. Activador *Evento personalizado* `lucuma_calendar_booked`.
3. Etiqueta GA4 *Evento* `generate_lead` (o `agendar_reunion`) con ese activador, y marcarlo como evento clave en GA4.
4. Etiqueta de conversión de Google Ads / Meta Lead con el mismo activador.
5. Para embudo: activador de expresión regular `^lucuma_calendar_` → evento GA4 `{{Event}}`.

Si se configura "Redirigir a", la redirección espera a que GTM dispare (`eventCallback`, máx. 2 s).

## Estructura

```
lucuma-calendar.php            arranque
includes/class-settings.php    ajustes + página de admin + conectar/desconectar
includes/class-google.php      OAuth 2.0 y API de Google Calendar (sin librerías)
includes/class-availability.php cálculo de horarios libres
includes/class-bookings.php    CPT lc_booking, listado, cancelación
includes/class-rest.php        /availability, /book, /oauth
includes/class-shortcode.php   [lucuma_calendar]
assets/calendar.js|css         interfaz (JS sin dependencias)
```

Endpoints: `GET /wp-json/lucuma-calendar/v1/availability?from=AAAA-MM-DD&to=AAAA-MM-DD`, `POST /wp-json/lucuma-calendar/v1/book`.

## Hoja de ruta (hacia "tipo Amelia")

- Tipos de reunión (varios shortcodes/servicios con duración, preguntas y calendario propios).
- Varios colaboradores, cada uno con su Google conectado, y asignación por turnos.
- Enlaces para reprogramar y cancelar desde el correo del cliente.
- Recordatorios por correo/WhatsApp (24 h y 1 h antes).
- Preguntas personalizadas en el formulario y envío del lead al CRM Lucuma.
- Pagos (Mercado Pago / Stripe) para sesiones pagadas.
- Elemento nativo de Bricks y bloque de Gutenberg.

## Bitácora

- **2026-12-10** · v0.1.0: primera versión (calendario, Google Calendar + Meet, reservas, GTM).
