// Rendimiento de Mostrador › Sus llamadas (28-dic): cómo se lee la calificación de una llamada. La manda
// CalificacionLlamadasService::deSusLlamadas. Pruebas: node --test tests/js/mostradorCalificacion.test.mjs

export function vistaCalificacion(c, llamada = {}) {
  if (c?.estado === 'calificada') return { valor: c.valor, texto: `${c.valor} de 5`, nota: null, ayuda: null };
  if (!c || c.estado === 'no_aplica') {
    const porque = llamada.direccion === 'saliente' ? 'Solo se califican las llamadas que recibe.'
      : llamada.estado !== 'contestada' ? 'Nadie la contestó: no hay atención que calificar.'
        : !llamada.cliente_id ? 'El número no es de un cliente registrado.'
          : 'Solo se califican las que contesta Mostrador en un grupo de timbrado.';
    return { valor: null, texto: 'No se califica', nota: null, ayuda: porque };
  }
  const nota = c.estado === 'por_llamar' ? 'se le va a preguntar'
    : c.estado === 'sin_respuesta' && c.intentos ? 'se le llamó y no calificó' : null;
  return { valor: null, texto: 'Aún no calificada', nota, ayuda: null };
}
