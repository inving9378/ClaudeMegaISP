## 2026-11-20 06:50 — App 1.36 publicada en dev y pantallas del encargado compiladas

Sigue a `2026-11-19-talento-mapa-pines-app.md`.

- **APK 1.36:** `public/downloads/meganetV136.apk`, 56,646,982 bytes, versionCode 136, misma firma que la
  1.35 (SHA-256 del certificado 0fd4997e…). Se comprobó que el paquete trae la pantalla Mapa. Registrada con
  la migración `2026_11_19_150000` (main 5dc36bf71); `GET /talento/api/app/latest` en dev ya anuncia la 1.36.
- **Cómo se compiló:** en `/home/meganet/TalentoEquipo` tras adelantar master a la rama de la 1.36 (3bdb39c).
  En una copia aparte con `node_modules` enlazado, Metro no encuentra `@babel/runtime` y el empaquetado
  falla; esa copia ya se quitó.
- **Web:** `npm run prod` compilado el 20-nov 06:48 con la sesión activa. Dos intentos en segundo plano los
  cortó el sistema por falta de memoria mientras corrían a la vez compilaciones del circuito (wt-1, wt-5,
  ~3 GB cada una) y el `watch` de `megaisp-cc` (1.4 GB, abierto desde hace 6 días).
- **Revisión en navegador (puerto 80, cuenta de prueba de administrador, sin guardar nada):** en
  Recorridos, el pin de una carpeta mandada por la API de la app con la cuenta demo de técnico muestra foto,
  categoría, severidad y descripción, con «Crear orden» y «Descartar»; «Crear orden» abre Nueva orden con el
  aviso del pin, la foto, la ubicación, la nota y prioridad Alta (pin crítico). Las dos carpetas de prueba y su
  foto se borraron de dev al terminar.
- **Falta:** probar la 1.36 en un teléfono (mapa, dejar presionado, foto del pin, enviar) y dar
  `talento.recorridos.manage` al rol del encargado de planta externa en producción.
