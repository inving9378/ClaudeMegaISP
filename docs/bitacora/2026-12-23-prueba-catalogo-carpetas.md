# 2026-12-23 — Pruebas que daban por hecho el catálogo de carpetas

## 2026-12-23 08:48 — Las pruebas siembran el catálogo dentro de su transacción

**Qué fallaba:** en `megaisp_test`, `MapaCarpetasAppTest` («las actividades del pin salen en sus cuatro carpetas»)
y tres casos de `RecorridosImportarTest` (importar GPX, enviar con hallazgos completos, permisos y catálogo). Ya
fallaban antes de la V1.147 y no tienen relación con ella: el código está bien.

**Causa:** el catálogo de «¿Qué encontraste?» lo siembran tres migraciones de Talento:
- las nueve categorías iniciales (`2026_11_10_210000`);
- su severidad sugerida (`2026_11_10_220100`);
- las cuatro carpetas con sus 30 actividades (`2026_11_25_150000`).

En `megaisp_test` las tres constan como corridas (lote 5) y la tabla `talento_hallazgo_categorias` está vacía. Las
pruebas buscaban «Corte de FO», «Patrullaje», «Otro» y la carpeta «Obra civil» del catálogo real. En la base de dev
(39 filas) pasaban, y en la de pruebas no.

**Arreglo (solo pruebas):**
- `tests/Feature/Talento/CatalogoDeCarpetasDePrueba.php`: corre esas tres migraciones dentro de la transacción de
  la prueba, sin copiar sus listas. Solo escriben datos porque la tabla y su columna `grupo` ya existen. Si la
  columna faltara, la prueba se detiene antes: un ALTER confirmaría la transacción y dejaría datos en la base de
  pruebas.
- `MapaCarpetasAppTest`: lo usa el caso de las cuatro carpetas.
- `RecorridosImportarTest`: lo usa en `setUp`.

**Verificación:**
- `MapaCarpetasAppTest`: 11 de 12 pasaban antes; ahora 12 de 12 (131 aserciones).
- `RecorridosImportarTest`: 3 de 6 pasaban antes; ahora 6 de 6 (99 aserciones).
- Después de correrlas, `talento_hallazgo_categorias` en `megaisp_test` sigue en 0 filas: la transacción deshizo la
  siembra.
