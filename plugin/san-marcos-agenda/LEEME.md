# Agenda Parroquial San Marcos

El shortcode de **San Marcos Conectado** abre cada servicio por separado. Incluye citas de atención psicológica, orientación jurídica, acompañamiento pastoral y orientación familiar, además del panel de necesidades, el calendario, la reserva de misa y la difusión con QR.

Plugin para publicar actividades y gestionar solicitudes de reserva en el WordPress de la parroquia. Usa la base de datos de WordPress y sus cuentas de usuario. Requiere WordPress 6.2 o posterior, PHP 7.4 o posterior y MySQL o MariaDB con InnoDB.

## Instalación

1. En WordPress, abre **Plugins → Añadir plugin → Subir plugin**. Selecciona `san-marcos-agenda.zip` y activa **Agenda Parroquial San Marcos**.
2. Crea la página **San Marcos Conectado**. Añade el widget **Shortcode** de Elementor o el bloque **Shortcode** de WordPress e introduce `[san_marcos_agenda]`. Si lo usabas en **Agenda Digital**, sustitúyelo por un botón que enlace a la nueva página.
3. Desde **Agenda parroquial**, crea una actividad y abre un turno de prueba. Revisa el resultado con una ventana privada antes de publicar la sección.
4. En **Usuarios**, asigna el rol **Secretaría parroquial** a las personas autorizadas. Las cuentas administradoras también tienen acceso al panel.

## Uso diario

- En **Actividades** se agregan o editan las fichas públicas. Puedes marcar una actividad para bloquear reservas que coincidan con su horario. El taller de educación financiera se agrega con el tipo **Taller** y las campañas con el tipo **Campaña de acopio o donación**.
- En **Turnos** se registra un horario concreto en hora de Lima. Puedes ofrecerlo para misas individuales, grupales o ambas. El formulario muestra turnos de los próximos 120 días.
- Para abrir citas de atención, elige el servicio correspondiente en **Turnos**. El formulario público pide autorización y guarda la solicitud como pendiente. En **Reservas**, Secretaría confirma, reprograma, cancela o exporta el registro de citas en CSV para Google Sheets.
- En **Necesidades del mes**, Pastoral Social guarda su lista por mes y activa su publicación cuando ya está validada. Un administrador puede asignar el rol **Pastoral Social** para dar acceso a ese panel.
- En **Compartir San Marcos Conectado**, elige el destino, verifica el enlace del QR y descarga un afiche o una tarjeta en SVG editable. Para difusión pública, usa el enlace de la página publicada en lugar de la dirección de la simulación.
- En **Reservas** aparecen las solicitudes con código y datos de contacto. La solicitud pendiente ocupa el turno. Secretaría confirma, reprograma o cancela y avisa a quien hizo la solicitud por el medio de contacto indicado. La cancelación libera el horario. Una reprogramación deja la solicitud pendiente en el nuevo horario.
- Después del turno o de la cancelación, **Retirar datos de contacto** borra el nombre y contacto del registro y conserva el código y el horario. Mantén los respaldos de la base de datos con acceso restringido.

Esta versión administra una agenda de turnos compartida por la parroquia. Secretaría registra los horarios reservables y los bloqueos que deban aplicarse. Al desactivar el plugin se conservan sus datos. Para quitar el módulo de la página, retira el widget Shortcode.
