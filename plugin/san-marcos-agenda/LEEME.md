# Agenda Parroquial San Marcos

Plugin para publicar actividades y gestionar solicitudes de reserva en el WordPress de la parroquia. Usa la base de datos de WordPress y sus cuentas de usuario. Requiere WordPress 6.2 o posterior, PHP 7.4 o posterior y MySQL o MariaDB con InnoDB.

## Instalación

1. En WordPress, abre **Plugins → Añadir plugin → Subir plugin**. Selecciona `san-marcos-agenda.zip` y activa **Agenda Parroquial San Marcos**.
2. Edita **Agenda Digital** con Elementor. Añade un widget **Shortcode** debajo de la galería e introduce `[san_marcos_agenda]`. En el editor de bloques de WordPress también puedes usar el bloque **Shortcode**.
3. Desde **Agenda parroquial**, crea una actividad y abre un turno de prueba. Revisa el resultado con una ventana privada antes de publicar la sección.
4. En **Usuarios**, asigna el rol **Secretaría parroquial** a las personas autorizadas. Las cuentas administradoras también tienen acceso al panel.

## Uso diario

- En **Actividades** se agregan o editan las fichas públicas. Puedes marcar una actividad para bloquear reservas que coincidan con su horario. El taller de educación financiera se agrega con el tipo **Taller** y las campañas con el tipo **Campaña de acopio o donación**.
- En **Turnos** se registra un horario concreto en hora de Lima. Puedes ofrecerlo para misas individuales, grupales o ambas. El formulario muestra turnos de los próximos 120 días.
- En **Reservas** aparecen las solicitudes con código y datos de contacto. La solicitud pendiente ocupa el turno. Secretaría confirma, reprograma o cancela y avisa a quien hizo la solicitud por el medio de contacto indicado. La cancelación libera el horario. Una reprogramación deja la solicitud pendiente en el nuevo horario.
- Después del turno o de la cancelación, **Retirar datos de contacto** borra el nombre y contacto del registro y conserva el código y el horario. Mantén los respaldos de la base de datos con acceso restringido.

Esta versión administra una agenda de turnos compartida por la parroquia. Secretaría registra los horarios reservables y los bloqueos que deban aplicarse. Al desactivar el plugin se conservan sus datos. Para quitar el módulo de la página, retira el widget Shortcode.
