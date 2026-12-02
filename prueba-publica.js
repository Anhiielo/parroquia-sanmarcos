document.querySelectorAll('[data-formulario]').forEach((form) => {
  const values = { nombre: 'Persona', apellidos: 'de Prueba', contacto: 'demo@example.org' };
  for (const [key, value] of Object.entries(values)) {
    const field = form.elements[key];
    if (!field) continue;
    field.value = value;
    field.defaultValue = value;
    field.readOnly = true;
  }
  if (form.elements.distrito) form.elements.distrito.readOnly = true;
  if (form.elements.canal) form.elements.canal.addEventListener('change', (event) => {
    form.elements.contacto.value = event.target.value === 'correo' ? 'demo@example.org' : '000000000';
  });
});

document.querySelectorAll('form.elementor-form').forEach((form) => {
  form.addEventListener('submit', (event) => event.preventDefault());
  form.querySelectorAll('input, select, textarea, button').forEach((field) => { field.disabled = true; });
});
