(() => {
  'use strict';

  const monthFormat = new Intl.DateTimeFormat('es-PE', { month: 'long', year: 'numeric', timeZone: 'UTC' });
  const dateFormat = new Intl.DateTimeFormat('es-PE', { weekday: 'long', day: 'numeric', month: 'long', timeZone: 'UTC' });
  const smallDateFormat = new Intl.DateTimeFormat('es-PE', { day: '2-digit', month: 'short', timeZone: 'UTC' });
  const isoDate = (date) => date.toISOString().slice(0, 10);
  const asDate = (key) => new Date(`${key.slice(0, 10)}T12:00:00Z`);
  const time = (value) => value.slice(11, 16);
  const timeRange = (entry) => `${time(entry.inicio)}–${time(entry.fin)}`;
  const monthStart = (date, offset = 0) => new Date(Date.UTC(date.getUTCFullYear(), date.getUTCMonth() + offset, 1, 12));
  const newNode = (tag, className, value) => {
    const node = document.createElement(tag);
    if (className) node.className = className;
    if (value) node.textContent = value;
    return node;
  };

  async function request(endpoint, params = {}, payload) {
    const url = new URL(endpoint, document.baseURI);
    for (const [key, value] of Object.entries(params)) url.searchParams.set(key, value);
    const options = { cache: 'no-store', headers: { Accept: 'application/json' } };
    if (payload) {
      options.method = 'POST';
      options.headers['Content-Type'] = 'application/json';
      options.body = JSON.stringify(payload);
    }
    const response = await window.sanMarcosDemo(url, options);
    const data = await response.json();
    if (!response.ok) {
      const error = new Error(response.status >= 500 ? 'El servicio no está disponible por el momento.' : data.message);
      error.status = response.status;
      throw error;
    }
    return data;
  }

  function showCalendar(root) {
    const monthLabel = root.querySelector('[data-mes-titulo]');
    const monthButtons = [...root.querySelectorAll('[data-mes]')];
    const viewButtons = [...root.querySelectorAll('[data-vista]')];
    const filter = root.querySelector('[data-filtro]');
    const calendar = root.querySelector('[data-calendario]');
    const list = root.querySelector('[data-lista]');
    const details = root.querySelector('[data-detalle]');
    const dayTitle = root.querySelector('[data-dia-titulo]');
    const status = root.querySelector('[data-actividades-estado]');
    const retry = root.querySelector('[data-reintentar-actividades]');
    const today = new Intl.DateTimeFormat('sv-SE', { timeZone: 'America/Lima' }).format(new Date());
    const labels = new Map([...filter.options].map((option) => [option.value, option.text]));
    let month = monthStart(asDate(today));
    let view = root.clientWidth <= 540 ? 'lista' : 'mes';
    let selection = '';
    let activities = [];
    let state = 'loading';
    let requestId = 0;

    function happensOn(activity, key) {
      return activity.inicio < `${key}T24:00` && activity.fin > `${key}T00:00`;
    }

    function renderGrid(filtered) {
      const grid = newNode('div', 'sm-agenda__grid');
      for (const [abbr, name] of [['Lun', 'Lunes'], ['Mar', 'Martes'], ['Mié', 'Miércoles'], ['Jue', 'Jueves'], ['Vie', 'Viernes'], ['Sáb', 'Sábado'], ['Dom', 'Domingo']]) {
        const column = newNode('span', 'sm-agenda__weekday', abbr);
        column.title = name;
        grid.append(column);
      }
      const first = (month.getUTCDay() + 6) % 7;
      const days = new Date(Date.UTC(month.getUTCFullYear(), month.getUTCMonth() + 1, 0)).getUTCDate();
      for (let index = 0; index < Math.ceil((first + days) / 7) * 7; index += 1) {
        const number = index - first + 1;
        if (number < 1 || number > days) {
          grid.append(newNode('span', 'sm-agenda__blank'));
          continue;
        }
        const key = `${isoDate(month).slice(0, 7)}-${String(number).padStart(2, '0')}`;
        const entries = filtered.filter((entry) => happensOn(entry, key));
        const day = newNode('button', 'sm-agenda__day');
        day.type = 'button';
        day.dataset.dia = key;
        const amount = entries.length === 1 ? '1 actividad' : `${entries.length} actividades`;
        day.setAttribute('aria-label', `${dateFormat.format(asDate(key))}, ${amount}`);
        day.setAttribute('aria-pressed', String(selection === key));
        if (today === key) day.setAttribute('aria-current', 'date');
        day.append(newNode('span', 'sm-agenda__day-number', String(number)));
        if (entries.length) {
          const badges = newNode('span', 'sm-agenda__day-events');
          badges.setAttribute('aria-hidden', 'true');
          for (const entry of entries.slice(0, 2)) {
            const badge = newNode('span', 'sm-agenda__day-event', entry.titulo);
            badge.dataset.tipo = entry.tipo;
            badges.append(badge);
          }
          if (entries.length > 2) badges.append(newNode('span', 'sm-agenda__more', `+${entries.length - 2}`));
          day.append(badges);
        }
        grid.append(day);
      }
      calendar.replaceChildren(grid);
    }

    function render() {
      const filtered = activities.filter((activity) => filter.value === 'todos' || filter.value === activity.tipo);
      const shown = selection ? filtered.filter((activity) => happensOn(activity, selection)) : filtered;
      monthLabel.textContent = monthFormat.format(month);
      monthButtons[0].disabled = month.getUTCFullYear() === 1900 && month.getUTCMonth() === 0;
      monthButtons[1].disabled = month.getUTCFullYear() === 2200 && month.getUTCMonth() === 11;
      for (const button of viewButtons) button.setAttribute('aria-pressed', String(button.dataset.vista === view));
      calendar.hidden = view !== 'mes';
      if (view === 'mes') renderGrid(filtered);
      details.hidden = !selection;
      dayTitle.textContent = selection ? dateFormat.format(asDate(selection)) : '';
      retry.hidden = state !== 'error';
      status.textContent = {
        loading: 'Cargando actividades…', error: 'Las actividades no se pudieron cargar.',
        ready: shown.length ? '' : selection ? 'No hay actividades para este día.' : 'No hay actividades para este mes con el filtro elegido.',
      }[state];
      list.replaceChildren(...shown.map((activity) => {
        const item = newNode('li', 'sm-agenda__event');
        const date = newNode('span', 'sm-agenda__event-date', smallDateFormat.format(asDate(activity.inicio)));
        const info = newNode('div', 'sm-agenda__event-info');
        const kind = newNode('span', 'sm-agenda__event-type', labels.get(activity.tipo));
        kind.dataset.tipo = activity.tipo;
        const hours = activity.inicio.slice(0, 10) === activity.fin.slice(0, 10)
          ? timeRange(activity)
          : `${time(activity.inicio)} – ${smallDateFormat.format(asDate(activity.fin))}, ${time(activity.fin)}`;
        info.append(kind, newNode('h4', '', activity.titulo), newNode('p', 'sm-agenda__event-meta', `${hours} · ${activity.lugar}`));
        if (activity.descripcion) info.append(newNode('p', 'sm-agenda__event-description', activity.descripcion));
        item.append(date, info);
        return item;
      }));
    }

    async function loadMonth() {
      const id = ++requestId;
      activities = [];
      state = 'loading';
      render();
      try {
        const result = await request(root.dataset.actividades, { mes: isoDate(month).slice(0, 7) });
        if (id !== requestId) return;
        if (!Array.isArray(result.actividades)) throw new Error('Respuesta de actividades inválida.');
        activities = result.actividades;
        state = 'ready';
      } catch {
        if (id !== requestId) return;
        state = 'error';
      }
      const focusedDay = document.activeElement.dataset.dia;
      render();
      if (focusedDay && calendar.contains(root.querySelector(`[data-dia="${focusedDay}"]`))) {
        calendar.querySelector(`[data-dia="${focusedDay}"]`).focus({ preventScroll: true });
      }
    }

    for (const button of monthButtons) button.addEventListener('click', () => {
      month = monthStart(month, Number(button.dataset.mes));
      selection = '';
      loadMonth();
    });
    for (const button of viewButtons) button.addEventListener('click', () => {
      view = button.dataset.vista;
      selection = '';
      render();
    });
    filter.addEventListener('change', () => { selection = ''; render(); });
    calendar.addEventListener('click', (event) => {
      const button = event.target.closest('button[data-dia]');
      if (!button) return;
      selection = button.dataset.dia;
      render();
      calendar.querySelector(`[data-dia="${selection}"]`).focus({ preventScroll: true });
      if (matchMedia('(max-width: 540px)').matches) details.scrollIntoView({ block: 'nearest' });
    });
    root.querySelector('[data-ver-todos]').addEventListener('click', () => {
      selection = '';
      render();
      monthLabel.setAttribute('tabindex', '-1');
      monthLabel.focus({ preventScroll: true });
    });
    retry.addEventListener('click', loadMonth);
    loadMonth();
  }

  function showBooking(root) {
    const form = root.querySelector('[data-formulario]');
    const fieldset = form.querySelector('fieldset');
    const type = form.elements.tipo;
    const date = form.elements.fecha;
    const slot = form.elements.turno_id;
    const location = root.querySelector('[data-turno-lugar]');
    const status = root.querySelector('[data-reserva-estado]');
    const receipt = root.querySelector('[data-constancia]');
    const retry = root.querySelector('[data-reintentar-turnos]');
    const submit = root.querySelector('[data-enviar]');
    let slots = [];
    let requestId = 0;
    let submission = '';

    function setOptions(select, placeholder, choices = []) {
      select.replaceChildren(new Option(placeholder, ''), ...choices.map(([value, label]) => new Option(label, value)));
      select.disabled = choices.length === 0;
    }

    function showSlot() {
      const selected = slots.find((entry) => String(entry.id) === slot.value);
      location.hidden = !selected;
      location.textContent = selected ? `Lugar: ${selected.lugar}` : '';
      submit.disabled = !selected;
    }

    function showTimes() {
      const times = slots.filter((entry) => entry.inicio.slice(0, 10) === date.value);
      setOptions(slot, date.value ? 'Selecciona el horario' : 'Selecciona una fecha primero', times.map((entry) => [entry.id, timeRange(entry)]));
      showSlot();
    }

    async function loadSlots(keepStatus = false) {
      const id = ++requestId;
      const bookingType = type.value;
      slots = [];
      retry.hidden = true;
      setOptions(date, bookingType ? 'Buscando fechas…' : (root.hasAttribute('data-conectado') ? 'Selecciona el servicio primero' : 'Selecciona el tipo primero'));
      showTimes();
      if (!keepStatus) status.textContent = '';
      if (!bookingType) return;
      try {
        const result = await request(root.dataset.turnos, { tipo: bookingType });
        if (id !== requestId) return;
        if (!Array.isArray(result.turnos)) throw new Error('Respuesta de horarios inválida.');
        slots = result.turnos;
        const dates = [...new Set(slots.map((entry) => entry.inicio.slice(0, 10)))];
        setOptions(date, dates.length ? 'Selecciona la fecha' : 'Sin fechas disponibles', dates.map((key) => [key, dateFormat.format(asDate(key))]));
        if (!dates.length && !keepStatus) status.textContent = 'Por ahora no hay turnos disponibles para este tipo de reserva.';
        retry.hidden = dates.length > 0;
      } catch {
        if (id !== requestId) return;
        setOptions(date, 'No se pudieron cargar las fechas');
        status.textContent = 'Los horarios no se pudieron cargar. Inténtalo de nuevo.';
        retry.hidden = false;
      }
    }

    type.addEventListener('change', () => loadSlots());
    date.addEventListener('change', showTimes);
    slot.addEventListener('change', showSlot);
    form.addEventListener('input', () => { submission = ''; });
    retry.addEventListener('click', () => loadSlots());
    form.addEventListener('submit', async (event) => {
      event.preventDefault();
      if (submit.disabled) return;
      const payload = Object.fromEntries(new FormData(form));
      submission ||= Array.from(crypto.getRandomValues(new Uint8Array(16)), (byte) => byte.toString(16).padStart(2, '0')).join('');
      payload.solicitud = submission;
      fieldset.disabled = true;
      receipt.hidden = true;
      status.textContent = 'Enviando tu solicitud…';
      try {
        const { reserva } = await request(root.dataset.reservas, {}, payload);
        const typeName = type.selectedOptions[0].text;
        const heading = { pendiente: 'Solicitud recibida', confirmada: 'Reserva confirmada', cancelada: 'Reserva cancelada' }[reserva.estado];
        const note = reserva.estado === 'pendiente' ? 'Solicitud ficticia guardada en este navegador.' : '';
        receipt.replaceChildren(
          newNode('h4', '', heading), newNode('p', '', `${typeName} · ${dateFormat.format(asDate(reserva.inicio))}, ${timeRange(reserva)}`),
          newNode('p', '', reserva.lugar), newNode('p', 'sm-agenda__receipt-code', `Código: ${reserva.codigo}`), newNode('p', '', note)
        );
        form.reset();
        submission = '';
        await loadSlots();
        receipt.hidden = false;
        receipt.focus();
      } catch (error) {
        status.textContent = error.status ? error.message || 'No se pudo enviar la solicitud.' : 'No se pudo verificar el envío. Puedes volver a intentarlo.';
        if (error.status === 409) {
          submission = '';
          await loadSlots(true);
        }
      } finally {
        fieldset.disabled = false;
      }
    });
  }

  for (const hub of document.querySelectorAll('[data-sm-secciones]')) {
    const menu = hub.querySelector('[data-sm-menu]');
    const intro = hub.querySelector('[data-sm-intro]');
    const detail = hub.querySelector('[data-sm-detalle]');
    const views = new Map([...detail.querySelectorAll('[data-sm-vista]')].map((view) => [view.id, view]));
    const ready = new WeakSet();

    function renderView(isNavigation) {
      const id = window.location.hash.slice(1);
      const current = views.get(id);
      menu.hidden = intro.hidden = Boolean(current);
      detail.hidden = !current;
      for (const view of views.values()) view.hidden = view !== current;

      if (current && !ready.has(current)) {
        if (current.hasAttribute('data-actividades')) showCalendar(current);
        if (current.hasAttribute('data-reservas')) showBooking(current);
        if (current.hasAttribute('data-necesidades')) showNeeds(current);
        if (current.hasAttribute('data-sm-qr')) showQr(current);
        ready.add(current);
      }
      if (current || (isNavigation && id === hub.id)) {
        const heading = current ? current.querySelector('h3') : hub.querySelector('h2');
        heading.focus({ preventScroll: true });
        (current ? detail : hub).scrollIntoView({ block: 'start' });
      }
    }

    window.addEventListener('hashchange', () => renderView(true));
    renderView(false);
  }

  async function showNeeds(root) {
    const status = root.querySelector('[data-necesidades-estado]');
    const list = root.querySelector('[data-lista-necesidades]');
    status.textContent = 'Cargando la lista de Pastoral Social…';
    try {
      const panel = await request(root.dataset.necesidades);
      if (!panel.publicado || !Array.isArray(panel.items) || !panel.items.length) {
        status.textContent = 'Pastoral Social todavía no ha publicado la lista de este mes.';
        return;
      }
      const month = monthFormat.format(asDate(`${panel.mes}-01`));
      status.textContent = `${month}${panel.actualizado ? ` · Actualizado el ${shortDate(panel.actualizado)}` : ''}`;
      const groups = { alimentos: 'Alimentos no perecibles', utiles: 'Útiles escolares y de escritorio' };
      for (const [category, label] of Object.entries(groups)) {
        const items = panel.items.filter((item) => item.categoria === category);
        if (!items.length) continue;
        list.append(newNode('h4', '', label));
        const group = newNode('ul', 'sm-conectado__items');
        for (const item of items) {
          const row = newNode('li');
          row.append(newNode('strong', '', item.nombre), newNode('span', 'sm-conectado__cantidad', item.cantidad));
          if (item.detalle) row.append(newNode('small', '', item.detalle));
          group.append(row);
        }
        list.append(group);
      }
      if (panel.nota) list.append(newNode('p', 'sm-conectado__nota', panel.nota));
    } catch {
      status.textContent = 'No se pudo cargar el panel. Recarga la página para intentarlo de nuevo.';
    }
  }

  function shortDate(value) {
    return value.split('-').reverse().join('/');
  }

  function svgNode(tag, attributes, content) {
    const node = document.createElementNS('http://www.w3.org/2000/svg', tag);
    for (const [name, value] of Object.entries(attributes)) node.setAttribute(name, value);
    if (content) node.textContent = content;
    return node;
  }

  function qrGraphic(code) {
    const count = code.getModuleCount();
    const size = count + 8;
    let path = '';
    for (let row = 0; row < count; row++) {
      for (let col = 0; col < count; col++) {
        if (code.isDark(row, col)) path += `M${col + 4} ${row + 4}h1v1h-1z`;
      }
    }
    const qr = svgNode('svg', { viewBox: `0 0 ${size} ${size}`, role: 'img', 'aria-label': 'Código QR del enlace seleccionado', 'shape-rendering': 'crispEdges' });
    qr.append(svgNode('rect', { width: size, height: size, fill: '#fff' }), svgNode('path', { d: path, fill: '#07182b' }));
    return qr;
  }

  function showQr(root) {
    const destination = root.querySelector('[data-qr-destino]');
    const urlField = root.querySelector('[data-qr-url]');
    const title = root.querySelector('[data-qr-titulo]');
    const display = root.querySelector('[data-qr-imagen]');
    const status = root.querySelector('[data-qr-estado]');
    const link = root.querySelector('[data-qr-enlace]');
    const buttons = [...root.querySelectorAll('[data-qr-pieza]')];
    const titles = { 'solicitar-cita': 'Solicita tu cita', 'necesidades-del-mes': 'Necesidades del mes' };
    let code;

    function resetDestination() {
      const page = new URL(window.location.href);
      page.hash = destination.value;
      urlField.value = page.href;
      title.value = titles[destination.value];
      refresh();
    }

    function refresh() {
      try {
        const url = new URL(urlField.value);
        if (!['http:', 'https:'].includes(url.protocol) || url.username || url.password || url.href.length > 350) throw new Error('Enlace inválido');
        code = window.qrcode(0, 'M');
        code.addData(url.href);
        code.make();
        display.replaceChildren(qrGraphic(code));
        link.href = url.href;
        const local = ['localhost', '127.0.0.1', '[::1]'].includes(url.hostname);
        status.textContent = local ? 'QR de simulación. Para imprimirlo para el público, ingresa el enlace web de la parroquia.' : 'El QR abre el enlace indicado. Pruébalo con un celular antes de imprimir.';
        link.hidden = false;
      } catch {
        code = null;
        display.replaceChildren();
        link.hidden = true;
        status.textContent = 'Ingresa un enlace web válido para generar el código QR.';
      }
      for (const button of buttons) button.disabled = !code;
    }

    function download(piece) {
      if (!code) return;
      const card = piece === 'tarjeta';
      const [width, height] = card ? [640, 405] : [794, 1123];
      const doc = svgNode('svg', { width, height, viewBox: `0 0 ${width} ${height}` });
      const text = (value, x, y, size, color, weight = 400, anchor = 'start') => svgNode('text', { x, y, fill: color, 'font-family': 'Arial, sans-serif', 'font-size': size, 'font-weight': weight, 'text-anchor': anchor }, value);
      const caption = title.value.trim() || titles[destination.value];
      doc.append(svgNode('rect', { width, height, fill: '#f6f9fc' }), svgNode('rect', { width, height: card ? 98 : 184, fill: '#15375e' }), svgNode('rect', { y: card ? 98 : 184, width, height: 8, fill: '#e5c24d' }));
      doc.append(text('PARROQUIA SAN MARCOS', width / 2, card ? 38 : 72, card ? 19 : 32, '#fff', 700, 'middle'));
      doc.append(text('San Marcos Conectado', width / 2, card ? 70 : 126, card ? 16 : 25, '#dbe8f2', 400, 'middle'));
      const qr = qrGraphic(code);
      const qrSize = card ? 214 : 386;
      qr.setAttribute('width', qrSize);
      qr.setAttribute('height', qrSize);
      qr.setAttribute('x', card ? 380 : (width - qrSize) / 2);
      qr.setAttribute('y', card ? 138 : 423);
      doc.append(qr);
      const lines = caption.match(card ? /.{1,24}(?:\s|$)|.{1,24}/gu : /.{1,30}(?:\s|$)|.{1,30}/gu) || [caption];
      lines.slice(0, 3).forEach((line, i) => {
        const label = text(line.trim(), card ? 36 : width / 2, (card ? 173 : 294) + i * (card ? 35 : 48), card ? 26 : 44, '#15375e', 700, card ? 'start' : 'middle');
        if (line.trim().length > (card ? 19 : 24)) {
          label.setAttribute('textLength', card ? 320 : 650);
          label.setAttribute('lengthAdjust', 'spacingAndGlyphs');
        }
        doc.append(label);
      });
      doc.append(text('Escanea el código QR', card ? 36 : width / 2, card ? 307 : 897, card ? 20 : 30, '#1b487b', 700, card ? 'start' : 'middle'));
      doc.append(text('San Juan de Lurigancho · Lima', card ? 36 : width / 2, card ? 344 : 958, card ? 15 : 22, '#405a75', 400, card ? 'start' : 'middle'));
      const blob = new Blob([new XMLSerializer().serializeToString(doc)], { type: 'image/svg+xml;charset=utf-8' });
      const asset = URL.createObjectURL(blob);
      const anchor = document.createElement('a');
      anchor.href = asset;
      anchor.download = `${piece}-san-marcos.svg`;
      document.body.append(anchor);
      anchor.click();
      anchor.remove();
      setTimeout(() => URL.revokeObjectURL(asset), 1000);
    }

    destination.addEventListener('change', resetDestination);
    urlField.addEventListener('change', refresh);
    for (const button of buttons) button.addEventListener('click', () => download(button.dataset.qrPieza));
    resetDestination();
  }
})();
