# 41. Filtro de distancia (buscador público y Solicitudes)

## Qué es

El filtro de distancia muestra solo los prestadores y comercios que están
dentro de un radio en kilómetros desde una ubicación de referencia que
elegís vos. Funciona en el buscador público (sin entrar) y en Solicitar
Servicio. Cada comercio se ubica por su dirección real guardada, no por
aproximación: si un prestador está fuera del radio, no aparece.

## Dónde está

- **Buscador público:** botón de filtro junto al buscador, abre el modal
  **"Filtro de distancia"**.
- **Panel (Solicitar Servicio):** el mismo modal desde la búsqueda de
  prestadores.
- **Contador:** arriba del listado ves "Mostrando X de Y" ya filtrado.

## Cómo se usa

1. Abrí el filtro y elegí **Por distancia** (o **Buscar en todas
   partes** para desactivarlo).

![Paso 1 — Filtro de distancia abierto](img/web-distancia-paso1.jpg)

2. Mové el deslizador para fijar el **Radio** (1 a 50 km; arranca en
   10 km).
3. Escribí la **Ubicación de referencia** (ej. `Salvador Soreda 6174,
   Wilde`) y tocá **Aplicar**.
4. El listado se filtra solo: con radio 1 km desde Wilde, un prestador
   de CABA (a ~11 km) ya no aparece.
5. Si la referencia no se pudo ubicar en el mapa, se avisa y se filtra
   por zona declarada como alternativa.

## Para prestadores: cómo aparecer en las búsquedas cercanas

1. Completá **Mi Dirección** con país, provincia, calle y número
   exactos.

![Paso 1 — Mi Dirección para geocodificar](img/web-distancia-perfil-paso1.jpg)

2. Al guardar, el sistema ubica la dirección en el mapa solo y guarda
   sus coordenadas.
3. Si cargaste tu dirección hace tiempo (o te mudaste), volvé a
   guardarla para actualizar tu punto en el mapa.
4. La etiqueta visible de tu tarjeta (ej. "Sur de CABA y GBA") es tu
   zona comercial declarada y no cambia: lo que se mide es tu
   dirección real.

## Reglas importantes

- **Radio estricto:** con el filtro activo, todo lo que esté fuera del
  radio se excluye. Si un comercio no tiene ubicación conocida, tampoco
  se muestra (antes pasaba igual y el radio no se respetaba).
- **Sin dirección no hay cercanía:** la app móvil puede mandar las
  coordenadas del GPS y esas ganan; si no hay ni GPS ni dirección
  ubicable, el comercio no sale en búsquedas por distancia.
- La ubicación de referencia se busca en Argentina; si no se
  encuentra, el filtro avisa y usa coincidencia de zona por texto.

## Detrás de escena (referencia técnica)

- Modal en `resources/views/welcome.blade.php` (`#modal-filtro`,
  `aplicarFiltroDistancia()`): geocodifica la referencia con
  Nominatim/OSM y filtra las tarjetas por Haversine contra el radio.
- Cada tarjeta lleva `data-lat`/`data-lng` con las coordenadas de la
  dirección principal del titular (`AdvertisingController`, con
  fallback a la del principal de la cuenta); de respaldo se usa
  `data-zone`.
- Geocodificación server-side en `app/Services/GeocodingService.php`
  (Nominatim con User-Agent propio, caché de 30 días, reintento sin
  número): se dispara en `ProfileController@saveAddress` (móvil) y en
  `AdminUsersController@storeAddress|updateAddress` (web). Solo
  re-geocodifica si cambió el texto o no había coordenadas; nunca las
  pisa con null a ciegas.
- Cobertura: `tests/Feature/ProviderDistanceGeocodingTest.php`
  (puerta [3/7] de `qa.bat`).
