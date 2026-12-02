// Apps Script de San Marcos Conectado. Configuración en las propiedades del guion.

const TITULOS = {
  tipo: 'Servicio de atención', fecha: 'Fecha disponible', turno_id: 'Horario disponible',
  nombre: 'Nombres', apellidos: 'Apellidos', para: '¿Para quién solicitas la cita?',
  edad: 'Rango de edad', primera: '¿Es la primera cita?', canal: 'Medio de contacto',
  contacto: 'Teléfono o correo', distrito: 'Distrito', consentimiento: 'Autorización de datos',
};
const AUTORIZACION = 'Autorizo a la Parroquia San Marcos a usar los datos de este formulario únicamente para coordinar y dar seguimiento a mi cita.';
const SIN_TURNOS = 'Sin turnos disponibles';
const ZONA_LIMA = 'America/Lima';

function configurarSanMarcos() {
  const config = configuracion();
  const datos = consultar(config, 'sincronizacion?solo_turnos=1');
  const hoja = SpreadsheetApp.openById(config.SHEET_ID);
  const calendario = CalendarApp.getCalendarById(config.CALENDAR_ID);
  if (!calendario) throw new Error('No se encontró el calendario dedicado.');
  let form;
  if (config.FORM_ID) {
    form = FormApp.openById(config.FORM_ID);
  } else {
    form = FormApp.create('San Marcos Conectado · Solicita tu cita');
    form.setDescription('Atención parroquial gratuita. Elige una fecha y un horario del mismo servicio. Secretaría confirmará tu solicitud.');
    form.setConfirmationMessage('Tu solicitud fue recibida. Secretaría se comunicará contigo después de revisar la disponibilidad.');
    form.setDestination(FormApp.DestinationType.SPREADSHEET, config.SHEET_ID);
    for (const [campo, titulo] of Object.entries(TITULOS)) {
      const requerido = !['edad', 'primera', 'distrito'].includes(campo);
      if (['nombre', 'apellidos', 'contacto', 'distrito'].includes(campo)) {
        form.addTextItem().setTitle(titulo).setRequired(requerido);
      } else if (campo === 'consentimiento') {
        form.addCheckboxItem().setTitle(titulo).setChoiceValues([AUTORIZACION]).setRequired(true);
      } else {
        form.addListItem().setTitle(titulo).setRequired(requerido);
      }
    }
    PropertiesService.getScriptProperties().setProperty('FORM_ID', form.getId());
  }
  actualizarFormulario(form, datos);
  const citas = actualizarRegistro(hoja, datos, cargarHistorial(config));
  actualizarCalendario(calendario, { ...datos, citas });
  const triggers = ScriptApp.getProjectTriggers();
  if (!triggers.some((trigger) => trigger.getHandlerFunction() === 'registrarFormularioSanMarcos')) {
    ScriptApp.newTrigger('registrarFormularioSanMarcos').forForm(form).onFormSubmit().create();
  }
  if (!triggers.some((trigger) => trigger.getHandlerFunction() === 'sincronizarSanMarcos')) {
    ScriptApp.newTrigger('sincronizarSanMarcos').timeBased().everyMinutes(15).create();
  }
  if (form.supportsAdvancedResponderPermissions()) form.setPublished(true);
  console.log('Enlace del formulario: ' + form.getPublishedUrl());
}

function sincronizarSanMarcos() {
  const config = configuracion();
  if (!config.FORM_ID) throw new Error('Ejecuta configurarSanMarcos primero.');
  const lock = LockService.getScriptLock();
  lock.waitLock(25000);
  try {
    const datos = consultar(config, 'sincronizacion?solo_turnos=1');
    actualizarFormulario(FormApp.openById(config.FORM_ID), datos);
    const citas = actualizarRegistro(SpreadsheetApp.openById(config.SHEET_ID), datos, cargarHistorial(config));
    const calendario = CalendarApp.getCalendarById(config.CALENDAR_ID);
    if (!calendario) throw new Error('No se encontró el calendario dedicado.');
    actualizarCalendario(calendario, { ...datos, citas });
  } finally {
    lock.releaseLock();
  }
}

function configuracion() {
  const config = PropertiesService.getScriptProperties().getProperties();
  for (const clave of ['WP_API', 'WP_USER', 'WP_APP_PASSWORD', 'SHEET_ID', 'CALENDAR_ID']) {
    if (!config[clave]) throw new Error('Falta la propiedad ' + clave);
  }
  if (!/^https:\/\//i.test(config.WP_API)) throw new Error('WP_API debe ser una URL HTTPS de WordPress.');
  return config;
}

function consultar(config, ruta, datos) {
  const url = config.WP_API.replace(/\/$/, '') + '/' + ruta;
  const opciones = { muteHttpExceptions: true, followRedirects: false };
  if (datos) {
    Object.assign(opciones, { method: 'post', contentType: 'application/json', payload: JSON.stringify(datos) });
  } else {
    opciones.headers = { Authorization: 'Basic ' + Utilities.base64Encode(config.WP_USER + ':' + config.WP_APP_PASSWORD) };
  }
  const respuesta = UrlFetchApp.fetch(url, opciones);
  const estado = respuesta.getResponseCode();
  if (estado < 200 || estado >= 300) {
    let mensaje = 'WordPress respondió con el estado ' + estado;
    try { mensaje = JSON.parse(respuesta.getContentText()).message || mensaje; } catch (_) { /* HTML sin detalles públicos. */ }
    throw new Error(mensaje);
  }
  return JSON.parse(respuesta.getContentText());
}

function actualizarFormulario(form, datos) {
  const items = new Map(form.getItems().map((item) => [item.getTitle(), item]));
  const opciones = Object.assign({
    tipo: Object.values(datos.servicios),
    fecha: [...new Set(datos.turnos.map((turno) => turno.inicio.slice(0, 10)))].sort(),
    turno_id: datos.turnos.map((turno) => `${datos.servicios[turno.tipo]} · ${turno.inicio.replace('T', ' ')}–${turno.fin.slice(11)} · #${turno.id}`),
  }, Object.fromEntries(Object.entries(datos.opciones).map(([campo, valores]) => [campo, Object.values(valores)])));
  for (const [campo, valores] of Object.entries(opciones)) {
    const item = items.get(TITULOS[campo]);
    if (!item || item.getType() !== FormApp.ItemType.LIST) throw new Error('Falta la pregunta ' + TITULOS[campo]);
    item.asListItem().setChoiceValues(valores.length ? valores : [SIN_TURNOS]);
  }
}

function registrarFormularioSanMarcos(e) {
  const config = configuracion();
  const datos = consultar(config, 'sincronizacion?solo_turnos=1');
  const respuestas = Object.fromEntries(e.response.getItemResponses().map((respuesta) => [respuesta.getItem().getTitle(), respuesta.getResponse()]));
  const fila = Object.fromEntries(Object.entries(TITULOS).map(([clave, titulo]) => [clave, respuestas[titulo] || '']));
  const id = e.response.getId();
  const hash = Utilities.computeDigest(Utilities.DigestAlgorithm.SHA_256, id)
    .map((valor) => (valor & 255).toString(16).padStart(2, '0')).join('').slice(0, 32);
  fila.solicitud = hash;
  const clave = (opciones, valor) => Object.keys(opciones).find((item) => opciones[item] === valor) || '';
  fila.tipo = clave(datos.servicios, fila.tipo);
  for (const [campo, opciones] of Object.entries(datos.opciones)) fila[campo] = clave(opciones, fila[campo]);
  fila.turno_id = Number(String(fila.turno_id).match(/#(\d+)$/)?.[1] || 0);
  fila.consentimiento = Array.isArray(fila.consentimiento) && fila.consentimiento.includes(AUTORIZACION) ? datos.consentimiento : '';
  let codigo = '';
  let resultado = '';
  try {
    const respuesta = consultar(config, 'citas', fila);
    codigo = respuesta.reserva.codigo;
    resultado = respuesta.reserva.estado;
  } catch (error) {
    resultado = error.message;
  }
  const hoja = obtenerHoja(SpreadsheetApp.openById(config.SHEET_ID), 'Resultado de formularios');
  const lock = LockService.getScriptLock();
  lock.waitLock(25000);
  try {
    if (hoja.getLastRow() === 0) hoja.appendRow(['Envío (Lima)', 'Referencia', 'Código', 'Resultado']);
    const destino = hoja.getRange('B:B').createTextFinder(hash).matchEntireCell(true).findNext();
    const registro = [Utilities.formatDate(e.response.getTimestamp(), ZONA_LIMA, 'yyyy-MM-dd HH:mm'), hash, codigo, textoHoja(resultado)];
    if (destino) hoja.getRange(destino.getRow(), 1, 1, registro.length).setValues([registro]);
    else hoja.appendRow(registro);
  } finally {
    lock.releaseLock();
  }
}

function obtenerHoja(libro, nombre) {
  return libro.getSheetByName(nombre) || libro.insertSheet(nombre);
}

function textoHoja(valor) {
  const texto = String(valor ?? '');
  return /^\s*[=+\-@\t\r\n]/.test(texto) ? "'" + texto : texto;
}

function cargarHistorial(config) {
  const solicitudes = [];
  let cursor = null;
  do {
    const ruta = cursor ? 'historial?antes_de=' + encodeURIComponent(cursor) : 'historial';
    const pagina = consultar(config, ruta);
    if (pagina.siguiente !== null && (!/^\d+$/.test(pagina.siguiente) || pagina.siguiente === cursor)) {
      throw new Error('WordPress devolvió una referencia de historial no válida.');
    }
    solicitudes.push(...pagina.solicitudes);
    cursor = pagina.siguiente;
  } while (cursor);
  return solicitudes;
}

function actualizarRegistro(libro, datos, solicitudes) {
  const citas = solicitudes.filter((fila) => Object.prototype.hasOwnProperty.call(datos.servicios, fila.tipo));
  const misas = solicitudes.filter((fila) => Object.prototype.hasOwnProperty.call(datos.tipos_reserva, fila.tipo));
  const columnas = ['Código', 'Servicio', 'Estado', 'Nombre', 'Contacto', 'Inicio (Lima)', 'Fin (Lima)', 'Lugar', 'Envío (Lima)'];
  const base = (fila, tipos) => [fila.codigo, tipos[fila.tipo], datos.estados[fila.estado] || fila.estado, fila.nombre, fila.contacto,
    fila.inicio, fila.fin, fila.lugar, fila.creada];
  const opcion = (detalle, campo) => datos.opciones[campo][detalle[campo]] || '';

  escribirRegistro(libro, 'Citas coordinadas', [...columnas, 'Autorización', 'Nombres', 'Apellidos', 'Para quién', 'Rango de edad',
    'Primera cita', 'Medio de contacto', 'Distrito'], citas.map((cita) => {
    const detalle = JSON.parse(cita.detalle_cita || '{}');
    return [...base(cita, datos.servicios), detalle.consentimiento || '', detalle.nombres || '', detalle.apellidos || '',
      opcion(detalle, 'para'), opcion(detalle, 'edad'), opcion(detalle, 'primera'), opcion(detalle, 'canal'), detalle.distrito || ''];
  }));
  escribirRegistro(libro, 'Reservas de misa', columnas, misas.map((misa) => base(misa, datos.tipos_reserva)));
  return citas;
}

function escribirRegistro(libro, nombre, columnas, registro) {
  const hoja = obtenerHoja(libro, nombre);
  const filas = [columnas, ...registro.map((fila) => fila.map(textoHoja))];
  if (hoja.getMaxColumns() < columnas.length) hoja.insertColumnsAfter(hoja.getMaxColumns(), columnas.length - hoja.getMaxColumns());
  if (hoja.getMaxRows() < filas.length) hoja.insertRowsAfter(hoja.getMaxRows(), filas.length - hoja.getMaxRows());
  const filasPrevias = hoja.getLastRow();
  hoja.getRange(1, 1, filas.length, columnas.length).setNumberFormat('@').setValues(filas);
  if (filasPrevias > filas.length) hoja.getRange(filas.length + 1, 1, filasPrevias - filas.length, columnas.length).clearContent();
  hoja.setFrozenRows(1);
}

function actualizarCalendario(calendario, datos) {
  const hoy = new Date();
  const fin = new Date(hoy.getTime() + 121 * 86400000);
  const deseados = new Map();
  const agregar = (id, titulo, turno, libre) => {
    const inicio = new Date(turno.inicio + ':00-05:00');
    if (inicio > hoy && inicio < fin) deseados.set(id, { titulo, inicio, fin: new Date(turno.fin + ':00-05:00'), libre });
  };
  for (const turno of datos.turnos) agregar(`turno:${turno.id}`, `Disponible · ${datos.servicios[turno.tipo]}`, turno, true);
  for (const cita of datos.citas) {
    if (cita.estado !== 'cancelada') agregar(`cita:${cita.codigo}`, cita.estado === 'confirmada' ? 'Cita confirmada' : 'Cita pendiente', cita, false);
  }
  for (const evento of calendario.getEvents(hoy, fin)) {
    const id = evento.getTag('san-marcos-conectado');
    if (!id) continue;
    const actual = deseados.get(id);
    if (!actual) evento.deleteEvent();
    else {
      if (evento.getTitle() !== actual.titulo) evento.setTitle(actual.titulo);
      if (+evento.getStartTime() !== +actual.inicio || +evento.getEndTime() !== +actual.fin) evento.setTime(actual.inicio, actual.fin);
      deseados.delete(id);
    }
  }
  for (const [id, actual] of deseados) {
    const evento = calendario.createEvent(actual.titulo, actual.inicio, actual.fin);
    evento.setTag('san-marcos-conectado', id);
    evento.setTransparency(actual.libre ? CalendarApp.EventTransparency.TRANSPARENT : CalendarApp.EventTransparency.OPAQUE);
  }
}
