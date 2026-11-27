# Parroquia San Marcos

Proyecto de Gestión de Proyectos de la Universidad de Lima. Incluye la base visual de la web parroquial y el código del módulo de Agenda Digital.

## Base de referencia

`base-httrack/www.psanmarcos.com/index.html` abre la captura de la web original. Para recorrerla mediante HTTP, ejecuta `python -m http.server 8765 --directory base-httrack` desde la raíz del repositorio y abre `http://127.0.0.1:8765/www.psanmarcos.com/`.

La captura contiene el HTML, los estilos, los scripts y los recursos visuales de referencia de WordPress, Astra y Elementor. Se excluyeron los archivos internos de HTTrack, las copias de la API, los datos directos de contacto y de pago, y las imágenes que podían identificar personas. Se conservaron el contenido institucional y recursos como el logo y las fotos del templo.

Esta captura sirve para comparar diseño y estructura. El WordPress en funcionamiento tiene su propio servidor de aplicaciones y base de datos.
