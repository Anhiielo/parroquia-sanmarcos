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
    const response = await fetch(url, options);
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
      setOptions(date, bookingType ? 'Buscando fechas…' : 'Selecciona el tipo primero');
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
        const note = reserva.estado === 'pendiente' ? 'Pendiente de confirmación por Secretaría.' : '';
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

  for (const root of document.querySelectorAll('.sm-agenda[data-actividades]')) {
    showCalendar(root);
    showBooking(root);
    root.querySelector('[data-panel]').hidden = false;
  }
})();
