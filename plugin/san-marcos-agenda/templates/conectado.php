<?php

namespace SanMarcos\Agenda;

defined('ABSPATH') || exit;

$opciones = opciones_citas();
?>
<section class="sm-agenda sm-conectado" id="san-marcos-conectado" aria-labelledby="<?php echo esc_attr($id); ?>-conectado"
         data-conectado data-turnos="<?php echo esc_url($rutas['turnos']); ?>"
         data-reservas="<?php echo esc_url($rutas['citas']); ?>" data-necesidades="<?php echo esc_url($rutas['necesidades']); ?>">
    <header class="sm-agenda__heading sm-conectado__heading">
        <h2 id="<?php echo esc_attr($id); ?>-conectado">San Marcos Conectado</h2>
        <p>Solicita atención gratuita, consulta qué necesita Pastoral Social o revisa las actividades de la parroquia.</p>
        <nav class="sm-conectado__nav" aria-label="Servicios de San Marcos Conectado">
            <a href="#solicitar-cita">Solicitar cita</a><a href="#necesidades-del-mes">Necesidades del mes</a><a href="#difusion-qr">Compartir con QR</a><a href="#calendario-y-reservas">Calendario y misas</a>
        </nav>
    </header>
    <div class="sm-conectado__grid">
        <section class="sm-agenda__card sm-agenda__booking" id="solicitar-cita" aria-labelledby="<?php echo esc_attr($id); ?>-cita">
            <div class="sm-agenda__booking-heading">
                <h3 id="<?php echo esc_attr($id); ?>-cita">Solicita tu cita</h3>
                <p>Elige el servicio y un turno disponible. Secretaría te contactará para confirmar la atención.</p>
            </div>
            <form data-formulario>
                <fieldset class="sm-conectado__form">
                    <legend class="sm-agenda__sr">Solicitud de atención parroquial</legend>
                    <label class="sm-conectado__ancho">Servicio de atención<select name="tipo" required>
                        <option value="">Selecciona el servicio</option>
                        <?php foreach (servicios_cita() as $clave => $etiqueta) : ?>
                            <option value="<?php echo esc_attr($clave); ?>"><?php echo esc_html($etiqueta); ?></option>
                        <?php endforeach; ?>
                    </select></label>
                    <label>Fecha disponible<select name="fecha" required disabled><option value="">Selecciona el servicio primero</option></select></label>
                    <label>Horario disponible<select name="turno_id" required disabled><option value="">Selecciona la fecha primero</option></select></label>
                    <p class="sm-agenda__slot-note sm-conectado__ancho" data-turno-lugar hidden></p>
                    <button class="sm-agenda__alternate sm-conectado__ancho" type="button" data-reintentar-turnos hidden>Actualizar horarios</button>
                    <label>Nombres<input name="nombre" autocomplete="given-name" maxlength="49" required></label>
                    <label>Apellidos<input name="apellidos" autocomplete="family-name" maxlength="50" required></label>
                    <?php foreach (['para' => '¿Para quién solicitas la cita?', 'edad' => 'Rango de edad (opcional)', 'primera' => '¿Es la primera cita? (opcional)', 'canal' => 'Medio de contacto'] as $campo => $etiqueta) :
                        $requerido = in_array($campo, ['para', 'canal'], true);
                        ?>
                        <label><?php echo esc_html($etiqueta); ?><select name="<?php echo esc_attr($campo); ?>" <?php echo $requerido ? 'required' : ''; ?>>
                            <option value=""><?php echo $requerido ? 'Selecciona una opción' : 'Prefiero no indicarlo'; ?></option>
                            <?php foreach ($opciones[$campo] as $clave => $nombre) : ?>
                                <option value="<?php echo esc_attr($clave); ?>"><?php echo esc_html($nombre); ?></option>
                            <?php endforeach; ?>
                        </select></label>
                    <?php endforeach; ?>
                    <label>Teléfono o correo<input name="contacto" maxlength="150" required></label>
                    <label>Distrito (opcional)<input name="distrito" autocomplete="address-level2" maxlength="80"></label>
                    <div hidden><label>Sitio web<input name="sitio" tabindex="-1" autocomplete="off"></label></div>
                    <label class="sm-conectado__consent sm-conectado__ancho"><input type="checkbox" name="consentimiento" value="<?php echo esc_attr(VERSION_CONSENTIMIENTO); ?>" required>
                        <span>Autorizo a la Parroquia San Marcos a usar los datos de este formulario únicamente para coordinar y dar seguimiento a mi cita.</span>
                    </label>
                    <button class="sm-agenda__submit sm-conectado__ancho" type="submit" data-enviar disabled>Enviar solicitud</button>
                </fieldset>
            </form>
            <p class="sm-agenda__feedback" data-reserva-estado role="status" aria-atomic="true"></p>
            <div class="sm-agenda__receipt" data-constancia tabindex="-1" hidden></div>
        </section>
        <div class="sm-conectado__lateral">
            <section class="sm-agenda__card" id="necesidades-del-mes" aria-labelledby="<?php echo esc_attr($id); ?>-necesidades">
                <h3 id="<?php echo esc_attr($id); ?>-necesidades">Necesidades del mes</h3>
                <p class="sm-conectado__intro">Consulta los insumos solicitados por Pastoral Social. Para coordinar una entrega, comunícate con la parroquia.</p>
                <p class="sm-agenda__feedback" data-necesidades-estado role="status"></p>
                <div data-lista-necesidades></div>
            </section>
            <section class="sm-agenda__card" id="difusion-qr" aria-labelledby="<?php echo esc_attr($id); ?>-difusion">
                <h3 id="<?php echo esc_attr($id); ?>-difusion">Comparte San Marcos Conectado</h3>
                <p class="sm-conectado__intro">Genera el QR del formulario de citas o del panel y descarga un afiche o una tarjeta.</p>
                <label>El QR abre<select data-qr-destino><option value="solicitar-cita">Formulario de citas</option><option value="necesidades-del-mes">Necesidades del mes</option></select></label>
                <div class="sm-conectado__qr" data-qr-imagen></div>
                <p class="sm-agenda__fineprint" data-qr-estado role="status"></p>
                <a class="sm-conectado__link" data-qr-enlace href="#solicitar-cita">Abrir enlace del QR</a>
                <details class="sm-conectado__ajustes">
                    <summary>Editar material para imprimir</summary>
                    <label>Título<input type="text" maxlength="58" data-qr-titulo value="Solicita tu cita"></label>
                    <label>Enlace para compartir<input type="url" maxlength="350" data-qr-url></label>
                </details>
                <div class="sm-conectado__descargas">
                    <button type="button" data-qr-pieza="afiche">Descargar afiche</button>
                    <button type="button" data-qr-pieza="tarjeta">Descargar tarjeta</button>
                </div>
            </section>
        </div>
    </div>
</section>
