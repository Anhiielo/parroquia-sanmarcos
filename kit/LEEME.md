# Kit de transferencia de San Marcos Conectado

- **Necesidades del mes.** Edita `necesidades-del-mes.csv` en tu hoja de cálculo y copia cada producto al panel de WordPress con el formato `Producto | Cantidad solicitada | Detalle`. Pastoral Social valida la lista antes de publicarla.
- **Difusión.** En el sitio, abre **Compartir San Marcos Conectado**, elige el formulario de citas o el panel, edita el título y verifica la dirección. Descarga un afiche o una tarjeta en SVG. Conserva los márgenes blancos del QR y verifica el enlace con un teléfono antes de imprimir.
- **Capacitación.** Usa `practica-del-taller.md` con datos ficticios. Registra únicamente las prácticas que realmente se completaron.
- **Seguimiento.** Secretaría puede usar **Descargar citas para Google Sheets (CSV)** en **Agenda parroquial → Reservas**. Mantén privado el archivo de citas y el acceso a la hoja.

## Integración con Google Forms, Sheets y Calendar

`GoogleWorkspace.gs` se configura cuando el administrador dispone de un WordPress de la parroquia accesible por HTTPS y de una cuenta autorizada de Google. WordPress mantiene la disponibilidad y los estados. Apps Script registra las respuestas de un formulario adicional en Sheets, somete la solicitud a la misma validación del sitio y sincroniza cada 15 minutos las pestañas **Citas coordinadas** y **Reservas de misa** con todas las solicitudes guardadas en WordPress. Las citas nuevas incluyen las respuestas completas. El calendario dedicado usa títulos genéricos para las citas ocupadas.

1. En WordPress, activa el plugin actualizado. Con una cuenta administradora, carga el panel una vez para aplicar la actualización de datos. Crea una cuenta técnica con el rol **Integración de citas San Marcos** y genera una contraseña de aplicación para esa cuenta.
2. Crea una hoja de cálculo privada y un calendario privado dedicado. Usa **America/Lima** como zona horaria. Comparte esas herramientas únicamente con el personal autorizado. La hoja de respuestas del formulario puede contener datos de contacto.
3. En la hoja, abre **Extensiones → Apps Script**, pega `GoogleWorkspace.gs` y configura las propiedades del guion `WP_API`, `WP_USER`, `WP_APP_PASSWORD`, `SHEET_ID` y `CALENDAR_ID`. `WP_API` es la base REST, por ejemplo `https://ejemplo.org/wp-json/san-marcos-agenda/v1`. Se recomienda vincular el proyecto a la cuenta institucional y dejar `FORM_ID` vacío al inicio, para que se cree el formulario del kit.
4. Ejecuta `configurarSanMarcos`, autoriza los servicios y revisa en Google Forms quién puede responder. Toma el enlace del registro de ejecución. El formulario ofrece listas de fecha y horario y pide que se elijan las opciones que corresponden al mismo servicio. WordPress vuelve a validar los tres datos al procesar la respuesta.
5. Prueba con datos ficticios. Envía una cita desde el sitio y otra desde Forms. Comprueba la pestaña **Resultado de formularios**, el registro **Citas coordinadas** y el calendario después de ejecutar `sincronizarSanMarcos`. El registro sincronizado es una copia que se vuelve a generar. Las confirmaciones y cambios se gestionan en WordPress.

Si retiras datos personales en WordPress, se retiran de la siguiente sincronización del registro. Revisa y borra los datos correspondientes también en Google Forms, en su hoja de respuestas original o en exportaciones previas si los habías conservado.

Referencias técnicas [Google Apps Script Forms](https://developers.google.com/apps-script/reference/forms/form), [Google Calendar](https://developers.google.com/apps-script/reference/calendar/calendar-event) y [autenticación de WordPress](https://developer.wordpress.org/rest-api/using-the-rest-api/authentication/).
