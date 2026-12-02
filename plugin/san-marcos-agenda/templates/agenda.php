<?php

namespace SanMarcos\Agenda;

defined('ABSPATH') || exit;
?>
<section class="sm-agenda" id="calendario-y-reservas" aria-labelledby="<?php echo esc_attr($id); ?>-titulo"
         data-actividades="<?php echo esc_url($rutas['actividades']); ?>"
         data-turnos="<?php echo esc_url($rutas['turnos']); ?>"
         data-reservas="<?php echo esc_url($rutas['reservas']); ?>">
    <header class="sm-agenda__heading">
        <h2 id="<?php echo esc_attr($id); ?>-titulo">Calendario y reservas</h2>
        <p>Consulta las actividades de la parroquia o elige un horario para solicitar una misa.</p>
    </header>
    <noscript><p>Activa JavaScript en tu navegador para consultar las actividades y solicitar una reserva.</p></noscript>
    <div class="sm-agenda__layout" data-panel hidden>
        <section class="sm-agenda__card" aria-labelledby="<?php echo esc_attr($id); ?>-actividades">
            <div class="sm-agenda__card-heading">
                <h3 id="<?php echo esc_attr($id); ?>-actividades">Actividades parroquiales</h3>
                <div class="sm-agenda__switch" aria-label="Vista de actividades" role="group">
                    <button type="button" data-vista="mes" aria-pressed="true">Mes</button>
                    <button type="button" data-vista="lista" aria-pressed="false">Lista</button>
                </div>
            </div>
            <div class="sm-agenda__controls">
                <div class="sm-agenda__month" role="group" aria-label="Cambiar mes">
                    <button type="button" data-mes="-1" aria-label="Mes anterior">&#8249;</button>
                    <strong data-mes-titulo aria-live="polite"></strong>
                    <button type="button" data-mes="1" aria-label="Mes siguiente">&#8250;</button>
                </div>
                <label class="sm-agenda__filter"><span>Tipo de actividad</span>
                    <select data-filtro>
                        <option value="todos">Todas las actividades</option>
                        <?php foreach (tipos_actividad() as $clave => $nombre) : ?>
                            <option value="<?php echo esc_attr($clave); ?>"><?php echo esc_html($nombre); ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
            </div>
            <div data-calendario></div>
            <div class="sm-agenda__details">
                <div class="sm-agenda__details-heading" data-detalle hidden>
                    <h4 data-dia-titulo></h4>
                    <button type="button" data-ver-todos>Ver todo el mes</button>
                </div>
                <p class="sm-agenda__feedback" data-actividades-estado role="status" aria-atomic="true"></p>
                <button class="sm-agenda__alternate" type="button" data-reintentar-actividades hidden>Reintentar</button>
                <ul class="sm-agenda__events" data-lista></ul>
            </div>
        </section>
        <section class="sm-agenda__card sm-agenda__booking" aria-labelledby="<?php echo esc_attr($id); ?>-reservar">
            <div class="sm-agenda__booking-heading">
                <h3 id="<?php echo esc_attr($id); ?>-reservar">Solicita una reserva</h3>
                <p>Elige un turno. Secretaría se pondrá en contacto contigo para confirmarlo.</p>
            </div>
            <form data-formulario>
                <fieldset>
                    <legend class="sm-agenda__sr">Datos de la reserva</legend>
                    <label>Tipo de reserva
                        <select name="tipo" required>
                            <option value="">Selecciona el tipo</option>
                            <?php foreach (tipos_reserva() as $clave => $nombre) : ?>
                                <option value="<?php echo esc_attr($clave); ?>"><?php echo esc_html($nombre); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label>Fecha <select name="fecha" required disabled><option value="">Selecciona el tipo primero</option></select></label>
                    <label>Horario <select name="turno_id" required disabled><option value="">Selecciona una fecha primero</option></select></label>
                    <p class="sm-agenda__slot-note" data-turno-lugar hidden></p>
                    <button class="sm-agenda__alternate" type="button" data-reintentar-turnos hidden>Actualizar horarios</button>
                    <label>Tu nombre <input name="nombre" autocomplete="name" maxlength="100" required></label>
                    <label>Teléfono o correo <input name="contacto" maxlength="150" required></label>
                    <div hidden><label>Sitio web <input name="sitio" tabindex="-1" autocomplete="off"></label></div>
                    <p class="sm-agenda__fineprint">Secretaría usará tu contacto para coordinar esta reserva. Tus datos son privados.</p>
                    <button class="sm-agenda__submit" type="submit" data-enviar disabled>Enviar solicitud</button>
                </fieldset>
            </form>
            <p class="sm-agenda__feedback" data-reserva-estado role="status" aria-atomic="true"></p>
            <div class="sm-agenda__receipt" data-constancia tabindex="-1" hidden></div>
        </section>
    </div>
</section>
