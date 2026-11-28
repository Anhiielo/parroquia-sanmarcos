# Vista local integrada

La vista abre en la portada de la captura y añade un acceso visible a **Agenda Digital**. Dentro de esa página carga el mismo calendario y formulario del plugin. Las reservas y actividades se guardan en un WordPress local.

## Cómo ejecutarla

1. Prepara un WordPress de prueba con una base de datos local y una dirección en `localhost` o `127.0.0.1`. Activa el plugin de `plugin/san-marcos-agenda` y crea alguna actividad y turnos de ejemplo desde **Agenda parroquial**.
2. Abre PowerShell en la raíz de este repositorio. Indica la carpeta que contiene `wp-load.php` y arranca la vista con el mismo PHP que usa tu WordPress local.

   ```powershell
   $env:SAN_MARCOS_WORDPRESS = 'C:\ruta\a\wordpress-local'
   php -S 127.0.0.1:8773 demo/router.php
   ```

3. Abre `http://127.0.0.1:8773/`, pulsa **Abrir Agenda Digital** y prueba una reserva con datos ficticios. Puedes gestionarla desde **Agenda parroquial** en el WordPress de prueba.

La vista toma las páginas de `base-httrack`. Si tienes la captura completa en tu equipo, puedes indicar la carpeta que contiene `www.psanmarcos.com` mediante `SAN_MARCOS_BASE` antes de arrancar. Los formularios archivados del sitio oficial se desactivan en esta vista. El formulario nuevo responde desde la instalación local.
