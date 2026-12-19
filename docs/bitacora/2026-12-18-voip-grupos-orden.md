## 2026-12-18 — Grupos de timbrado: los miembros en la lista, de menor a mayor

**Pedido.** En VoIP → Grupos de timbrado, la columna «Miembros» de la lista debe mostrar las extensiones de
cada grupo de menor a mayor por número, aunque el grupo tenga definido otro orden de timbrado.

**Cambio.** `GrupoTimbradoController::data()` entrega los miembros ordenados por número
(`sortBy('numero', SORT_NATURAL)`: 990 va antes que 8802, no después como en un orden de texto). Cada
miembro sigue trayendo su `orden` de timbrado. No cambia:
- el orden en que timbra el grupo (la relación `extensiones()` sigue por `orden`, que es lo que usan el plan
  de marcado y la cola);
- el diálogo de editar, que toma el orden de cada miembro de su campo `orden`, no de su lugar en la lista;
- Troncales, que de esta lista solo cuenta cuántos teléfonos tiene cada grupo.

Solo PHP: no hubo que compilar.

**Pruebas.** `tests/Feature/VoIP/GruposMiembrosPorNumeroTest.php` (2): la lista sale 990, 8802, 8810 con su
orden de timbrado (2, 1, 0) y el grupo sigue timbrando 8810, 8802, 990. Mutaciones atrapadas: sin ordenar,
orden de texto y lista con huecos (sin `values()`).
