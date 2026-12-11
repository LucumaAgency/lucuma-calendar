# Lucuma Calendar

Plugin de WordPress para agendar reuniones, estilo Calendly/TidyCal, conectado a Google Calendar y con eventos para Google Tag Manager. Es la base para crecer hacia algo tipo Amelia (ver Hoja de ruta).

## Qué hace (v0.4.0)

- Shortcode `[lucuma_calendar]`: servicio → calendario mensual → horarios del día → formulario → confirmación. Con un solo servicio activo se salta el primer paso.
- **Servicios** (pestaña Servicios): nombre, duración, precio o nota y descripción; se activan, ordenan y eliminan desde el panel. La duración de cada servicio define sus horarios. Funciona en páginas normales y en el elemento Shortcode de Bricks.
- **Formulario editable** (pestaña Formulario): cambiar etiquetas y texto de ayuda, ocultar o volver obligatorios teléfono y notas, ordenar y agregar campos propios (texto corto, párrafo, teléfono, lista de opciones, casilla sí/no). Nombre y correo siempre van (con ellos Google manda la invitación). Las respuestas se validan en el servidor y llegan al correo de aviso, a la reserva y a la descripción del evento (`{answers}`, o se agregan al final si la plantilla no la tiene; cada campo propio también como `{id}`). No se envían a GTM.
- Disponibilidad visual (pestaña Disponibilidad): días con interruptor, varios bloques por día, "Copiar a todos", intervalo, margen, aviso mínimo, días abiertos y días bloqueados (un día o un rango, guardados como `AAAA-MM-DD` o `AAAA-MM-DD..AAAA-MM-DD`).
- Google Calendar: lee los ocupados (freeBusy) de uno o varios calendarios y crea el evento con el cliente como invitado + enlace de Google Meet. Google le manda la invitación al cliente.
- El visitante ve los horarios convertidos a su zona horaria (sirve para clientes de Perú y de EE. UU.).
- Reservas guardadas en WordPress (menú Lucuma Calendar › Reservas). Mandar una reserva a la papelera cancela el evento en Google y avisa al invitado.
- Aviso por correo al equipo. Si Google no está conectado o falla, el cliente recibe un correo de confirmación de WordPress.
- Protecciones: verificación del horario en el servidor justo antes de reservar, candado contra doble reserva, campo trampa anti-bots y límite de 5 reservas por IP por hora.

## Instalación

1. Descarga el ZIP del repo y súbelo en Plugins › Añadir nuevo › Subir plugin (o haz `git clone` en `wp-content/plugins/lucuma-calendar`).
2. Actívalo. Los enlaces permanentes deben estar en "Nombre de la entrada" y el sitio debe tener https (la conexión usa la REST API).
3. Ve a **Lucuma Calendar › Ajustes**, configura horarios y pega `[lucuma_calendar]` en la página de agenda.

Atributos opcionales del shortcode: `title`, `description`, `accent` (ej. `[lucuma_calendar accent="#1C8E80"]`) y `service` (id del servicio, abre directo en él: `[lucuma_calendar service="diagnostico-web"]`; el id se ve en cada servicio del panel).

## Conectar Google Calendar

### Para el cliente (un clic)

En **Lucuma Calendar › Ajustes** pulsa **Conectar con Google**, inicia sesión con la cuenta cuyo calendario se va a usar y acepta los permisos. Listo: no hay que crear nada en Google Cloud.

Por detrás, la conexión pasa por el *broker* de Lucuma (lucumaagency.com), que tiene la única app OAuth registrada en Google:

```
Sitio del cliente ──► lucumaagency.com/…/broker/connect ──► Google (login + permisos)
                                                               │
Sitio del cliente ◄── código de un solo uso (2 min) ◄── lucumaagency.com/…/broker/callback
        │
        └─► POST /broker/handoff (servidor a servidor) ─► recibe el refresh token y lo guarda en SU WordPress
```

- El broker **no guarda tokens**: entrega el refresh token una sola vez al sitio del cliente. Después solo lo canjea por access tokens (`/broker/refresh`), porque eso necesita el client secret.
- El broker solo devuelve a URLs `https://…/wp-json/lucuma-calendar/v1/oauth` y, si se define, solo a los dominios permitidos.
- Sin cadenas: en *Avanzado* el cliente puede pasar a **credenciales propias** de Google Cloud y dejar de depender de Lucuma.

### Una sola vez: preparar el broker (Lucuma)

1. En https://console.cloud.google.com crea el proyecto "Lucuma Calendar" y habilita **Google Calendar API**.
2. **Pantalla de consentimiento de OAuth**: tipo *Externo*, nombre "Lucuma Calendar", logo, dominio `lucumaagency.com`, enlace a la política de privacidad (https://lucumaagency.com/politica-de-privacidad/, sección 6 = Lucuma Calendar, publicada 2026-12-10). Logo: https://lucumaagency.com/wp-content/uploads/2026/07/cropped-icono-la.png. Permisos: `openid`, `email`, `calendar.events`, `calendar.freebusy`.
3. **Publicar la app** (*En producción*). En *Prueba* los accesos vencen a los 7 días.
4. **Verificación de Google**: `calendar.events` y `calendar.freebusy` son permisos *sensibles*. Hasta que Google verifique la app, los clientes ven el aviso "Google no verificó esta app" (se pasa con *Configuración avanzada › Ir a Lucuma Calendar*) y hay un tope de 100 cuentas. Para quitar el aviso hay que pedir la verificación: dominio verificado en Search Console, política de privacidad que explique el uso del calendario y un video corto mostrando el flujo. No requiere auditoría de seguridad (eso es solo para permisos *restringidos*).
5. **Credenciales › ID de cliente de OAuth › Aplicación web**, con esta URI de redirección autorizada:
   `https://lucumaagency.com/wp-json/lucuma-calendar/v1/broker/callback`
6. Instala el plugin en lucumaagency.com y agrega al `wp-config.php`:
   ```php
   define( 'LUCUMA_CAL_BROKER_CLIENT_ID', '…apps.googleusercontent.com' );
   define( 'LUCUMA_CAL_BROKER_CLIENT_SECRET', '…' );
   define( 'LUCUMA_CAL_BROKER_ALLOWED_HOSTS', 'cliente1.com,cliente2.pe' ); // opcional, recomendado
   ```
   La página de Ajustes de ese sitio mostrará "Este sitio es el broker".

### Modo credenciales propias (avanzado)

Igual que los pasos 1 a 5, pero en el Google Cloud del cliente y con la URI que muestra *Avanzado › URI de redirección (propio)*. Pega Client ID y Secret ahí y conecta.

## Eventos para Google Tag Manager

Todos se envían a `window.dataLayer` con `lc_meeting` (título) y, desde que se elige el servicio, `lc_service` (id), `lc_service_name` y `lc_duration` (minutos). Evento extra: `lucuma_calendar_service_select` (elige un servicio).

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
includes/class-broker.php      modo broker: conexión de un clic para clientes
includes/class-availability.php cálculo de horarios libres
includes/class-bookings.php    CPT lc_booking, listado, cancelación
includes/class-rest.php        /availability, /book, /oauth
includes/class-shortcode.php   [lucuma_calendar]
assets/calendar.js|css         interfaz (JS sin dependencias)
assets/admin.js|css            panel: pestañas, editor de horarios, bloqueos y servicios
```

Endpoints: `GET /wp-json/lucuma-calendar/v1/availability?from=AAAA-MM-DD&to=AAAA-MM-DD&service=id`, `POST /wp-json/lucuma-calendar/v1/book` (`service` en el cuerpo). Sin `service` se usa el primer servicio activo.

Variables del evento de Google: `{answers}` `{f-<id>}` `{service}` `{name}` `{email}` `{phone}` `{notes}` `{site}`.

## Hoja de ruta (hacia "tipo Amelia")

- Servicios con horario, preguntas y calendario propios (hoy comparten el horario semanal).
- Varios colaboradores, cada uno con su Google conectado, y asignación por turnos.
- Enlaces para reprogramar y cancelar desde el correo del cliente.
- Recordatorios por correo/WhatsApp (24 h y 1 h antes).
- Preguntas personalizadas en el formulario y envío del lead al CRM Lucuma.
- Pagos (Mercado Pago / Stripe) para sesiones pagadas.
- Elemento nativo de Bricks y bloque de Gutenberg.

## Bitácora

- **2026-12-10** · v0.4.0: pestaña Formulario con campos editables y campos propios; `fields` en `/book`; respuestas en reserva, correo y evento.
- **2026-12-10** · v0.3.0: servicios (paso previo al calendario, duración propia, `service=` en el shortcode, `{service}` en el evento, columna en Reservas); panel con pestañas, editor visual de horarios y días bloqueados por rango; calendario rediseñado (flechas SVG, reseteo de estilos del tema, salta al primer mes con horarios). Arreglo: el horario semanal guardado se ignoraba (`wp_parse_args` renumeraba los días).
- **2026-12-10** · v0.2.0: conexión de un clic con Google vía broker de Lucuma (lucumaagency.com); credenciales propias pasan a modo avanzado.
- **2026-12-10** · v0.1.0: primera versión (calendario, Google Calendar + Meet, reservas, GTM).
