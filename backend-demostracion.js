(() => {
  'use strict';

  const tipos = ['ambos', 'psicologica', 'juridica', 'pastoral', 'familiar'];
  const esMisa = (tipo) => ['individual', 'grupal'].includes(tipo);
  const hoyLima = () => new Intl.DateTimeFormat('sv-SE', { timeZone: 'America/Lima' }).format(new Date());
  const registro = 'san-marcos-conectado-reservas-demo-v1';
  const respuesta = (datos, status = 200) => new Response(JSON.stringify(datos), { status, headers: { 'Content-Type': 'application/json' } });
  const error = (message, status = 400) => respuesta({ message }, status);

  function turnos(tipo) {
    const indice = tipos.indexOf(esMisa(tipo) ? 'ambos' : tipo);
    if (indice < 0) return [];
    const hora = 10 + indice * 2;
    const reloj = String(hora).padStart(2, '0');
    const inicio = Date.parse(`${hoyLima()}T12:00:00Z`);
    const lugar = esMisa(tipo) ? 'Templo parroquial · Muestra' : 'Secretaría parroquial · Muestra';
    return Array.from({ length: 24 }, (_, dia) => {
      const fecha = new Date(inicio + (dia + 1) * 86400000).toISOString().slice(0, 10);
      return { id: Number(fecha.replaceAll('-', '')) * 10 + indice, inicio: `${fecha}T${reloj}:00`, fin: `${fecha}T${reloj}:45`, lugar };
    });
  }

  function cargarReservas() {
    return JSON.parse(localStorage.getItem(registro) || '[]');
  }

  function actividades(mes) {
    if (!/^\d{4}-(?:0[1-9]|1[0-2])$/.test(mes)) return error('Elige un mes válido.');
    const ejemplos = [
      ['05', 'misa', 'Misa comunitaria', 'Templo parroquial', 'Celebración abierta a la comunidad.'],
      ['08', 'reunion', 'Reunión de voluntariado', 'Salón parroquial', 'Coordinación de actividades comunitarias.'],
      ['12', 'taller', 'Taller de educación financiera', 'Salón parroquial', 'Presupuesto familiar y hábitos de ahorro.'],
    ];
    return respuesta({ actividades: ejemplos.map(([dia, tipo, titulo, lugar, descripcion], i) => ({
      id: i + 1, tipo, titulo, lugar, descripcion, inicio: `${mes}-${dia}T16:00`, fin: `${mes}-${dia}T17:00`,
    })) });
  }

  function necesidades() {
    const fecha = hoyLima();
    return respuesta({ mes: fecha.slice(0, 7), publicado: true, actualizado: fecha, nota: 'Lista ficticia para esta demostración.', items: [
      { categoria: 'alimentos', nombre: 'Arroz', cantidad: '10 kg', detalle: 'En bolsas cerradas.' },
      { categoria: 'alimentos', nombre: 'Menestras', cantidad: '6 kg', detalle: 'Lentejas o frejoles.' },
      { categoria: 'utiles', nombre: 'Cuadernos', cantidad: '15 unidades', detalle: 'De tamaño A4 o A5.' },
    ] });
  }

  function reservar(ruta, datos) {
    const { tipo, turno_id, solicitud, fecha } = datos;
    const esCita = ruta === 'citas';
    const tipoValido = esCita ? tipos.slice(1).includes(tipo) : esMisa(tipo);
    if (!tipoValido || !/^[a-f0-9]{32}$/.test(solicitud) || datos.sitio) return error('Revisa el tipo de solicitud y el horario.');
    if (esCita && datos.consentimiento !== 'smc-1') return error('Autoriza el uso de los datos de prueba para coordinar la cita.');
    const existentes = cargarReservas();
    const anterior = existentes.find((r) => r.solicitud === solicitud);
    if (anterior) return respuesta({ reserva: anterior.reserva }, 201);
    const horario = turnos(tipo).find((t) => t.id === Number(turno_id));
    if (!horario || fecha !== horario.inicio.slice(0, 10) || existentes.some((r) => r.turno === horario.id)) {
      return error('Ese horario ya no está disponible. Elige otro horario.', 409);
    }
    const bytes = crypto.getRandomValues(new Uint8Array(6));
    const codigo = 'SM-' + Array.from(bytes, (n) => n.toString(16).padStart(2, '0')).join('').toUpperCase();
    const reserva = { ...horario, codigo, tipo, estado: 'pendiente' };
    const vigentes = existentes.filter((r) => r.reserva.inicio.slice(0, 10) >= hoyLima());
    localStorage.setItem(registro, JSON.stringify([...vigentes, { turno: horario.id, solicitud, reserva }]));
    return respuesta({ reserva }, 201);
  }

  window.sanMarcosDemo = async (url, options) => {
    const ruta = url.pathname.split('/').pop();
    try {
      if (ruta === 'actividades') return actividades(url.searchParams.get('mes'));
      if (ruta === 'necesidades') return necesidades();
      if (ruta === 'turnos') {
        const ocupados = new Set(cargarReservas().map(({ turno }) => turno));
        return respuesta({ turnos: turnos(url.searchParams.get('tipo')).filter(({ id }) => !ocupados.has(id)) });
      }
      if (['citas', 'reservas'].includes(ruta) && options.method === 'POST') {
        const registrar = () => reservar(ruta, JSON.parse(options.body));
        return navigator.locks ? await navigator.locks.request(registro, registrar) : registrar();
      }
      return error('La sección no está disponible.', 404);
    } catch {
      return error('No se pudo guardar la prueba en este navegador. Revisa sus controles de almacenamiento.', 503);
    }
  };
})();
