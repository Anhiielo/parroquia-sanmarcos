# Parroquia San Marcos

Proyecto de Gestión de Proyectos de la Universidad de Lima. Incluye la base visual de la web parroquial y el código del módulo de Agenda Digital.

## Base de referencia

La portada y Agenda Digital tienen un botón **San Marcos Conectado**. Los servicios se abren por separado en `base-httrack/www.psanmarcos.com/san-marcos-conectado/index.html`. Las imágenes ilustrativas de la copia están en `wp-content/uploads/demo-san-marcos`.

La captura contiene el HTML, los estilos, los scripts y los recursos visuales de referencia de WordPress, Astra y Elementor. Se excluyeron los archivos internos de HTTrack, las copias de la API, los datos directos de contacto y de pago, y las imágenes que podían identificar personas. Se conservaron el contenido institucional y recursos como el logo y las fotos del templo.

Para recorrer la portada y probar el calendario y las reservas con datos de muestra, consulta la [vista local integrada](demo/README.md), que conecta esta copia con un WordPress local para guardar las solicitudes.

San Marcos Conectado incorpora las citas de atención, el panel mensual de Pastoral Social y el generador de QR, afiches y tarjetas. El [kit de transferencia](kit/LEEME.md) incluye las plantillas y la integración con Google Workspace.

## Agenda Digital

El plugin está en [`plugin/san-marcos-agenda`](plugin/san-marcos-agenda/LEEME.md). En PowerShell, desde la raíz, puedes generar el instalador con `Compress-Archive -Path .\plugin\san-marcos-agenda -DestinationPath .\san-marcos-agenda.zip`. Actívalo y coloca `[san_marcos_agenda]` en una página de WordPress dedicada a San Marcos Conectado. Enlázala con un botón desde Agenda Digital.

- `assets/` contiene la interfaz pública, las vistas de mes y lista, los filtros y el formulario de turnos.
- `includes/publico.php` registra el shortcode y las rutas públicas de WordPress.
- `includes/almacenamiento.php` valida la disponibilidad y almacena actividades, turnos y reservas en WordPress.
- `includes/administracion.php` permite que Secretaría mantenga las actividades y gestione las solicitudes.

Para deshacer un cambio compartido en Git, identifica el commit con `git log --oneline` y aplica `git revert <commit>`. Si necesitas retirar temporalmente el módulo de la web, quita el shortcode de Elementor. La base de datos conserva las reservas existentes.
