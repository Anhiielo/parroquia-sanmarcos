# Parroquia San Marcos

Proyecto de Gestión de Proyectos de la Universidad de Lima. Incluye la base visual de la web parroquial y el código del módulo de Agenda Digital.

## Base de referencia

`base-httrack/www.psanmarcos.com/index.html` es la portada de la copia parroquial con el acceso **Abrir Agenda Digital**. En `base-httrack/www.psanmarcos.com/agenda-digital/index.html`, debajo de la galería, están **San Marcos Conectado** y **Calendario y reservas**.

La captura contiene el HTML, los estilos, los scripts y los recursos visuales de referencia de WordPress, Astra y Elementor. Se excluyeron los archivos internos de HTTrack, las copias de la API, los datos directos de contacto y de pago, y las imágenes que podían identificar personas. Se conservaron el contenido institucional y recursos como el logo y las fotos del templo.

Para recorrer la portada y probar el calendario y las reservas con datos de muestra, consulta la [vista local integrada](demo/README.md), que conecta esta copia con un WordPress local para guardar las solicitudes.

San Marcos Conectado incorpora las citas de atención, el panel mensual de Pastoral Social y el generador de QR, afiches y tarjetas. El [kit de transferencia](kit/LEEME.md) incluye las plantillas y la integración con Google Workspace.

## Agenda Digital

El plugin está en [`plugin/san-marcos-agenda`](plugin/san-marcos-agenda/LEEME.md). En PowerShell, desde la raíz, puedes generar el instalador con `Compress-Archive -Path .\plugin\san-marcos-agenda -DestinationPath .\san-marcos-agenda.zip`. Actívalo en WordPress y añade el shortcode `[san_marcos_agenda]` al widget Shortcode de Elementor en Agenda Digital.

- `assets/` contiene la interfaz pública, las vistas de mes y lista, los filtros y el formulario de turnos.
- `includes/publico.php` registra el shortcode y las rutas públicas de WordPress.
- `includes/almacenamiento.php` valida la disponibilidad y almacena actividades, turnos y reservas en WordPress.
- `includes/administracion.php` permite que Secretaría mantenga las actividades y gestione las solicitudes.

Para deshacer un cambio compartido en Git, identifica el commit con `git log --oneline` y aplica `git revert <commit>`. Si necesitas retirar temporalmente el módulo de la web, quita el shortcode de Elementor. La base de datos conserva las reservas existentes.
