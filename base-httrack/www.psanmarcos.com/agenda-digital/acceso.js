(() => {
  const secciones = ['san-marcos-conectado', 'solicitar-cita', 'necesidades-del-mes', 'calendario-y-reservas', 'reservar-misa', 'difusion-qr'];
  const destino = window.location.hash;
  if (secciones.includes(destino.slice(1))) {
    const pagina = new URL('../san-marcos-conectado/index.html', window.location.href);
    pagina.hash = destino;
    window.location.replace(pagina.href);
  }
})();
