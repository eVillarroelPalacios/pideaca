# Lista de tomas para los manuales por rol (captura automatizada)

Las imágenes paso a paso de `docs/manual/roles/*/` se generan con el robot QA
y se insertan bajo el paso correspondiente. Fuente única de capturas frescas:
`docs/manual/img/` (pool compartido). Cada rol copia a su `img/` solo las que usa.

## Cómo regenerar

```sh
# 1) Capturar (requiere XAMPP + QA_EMAIL/QA_PASSWORD, ~5 min):
cd qa
npx playwright test manual-shots

# 2) Distribuir en los roles e insertar bajo cada paso:
node docs/manual/integrate-shots.js

# 3) Reconstruir los PDF:
node docs/manual/build-pdf.js --pdf --edicion=cliente
node docs/manual/build-pdf.js --pdf --edicion=prestador-hogar
node docs/manual/build-pdf.js --pdf --edicion=prestador-comercio
node docs/manual/build-pdf.js --pdf --edicion=repartidor
```

> `npx playwright test manual-shots` corre SOLO ese spec. La corrida normal
> del QA (`qa.bat`) usa `smoke.spec.ts` y no toca estas capturas.

## Convenciones

- Capturas: viewport 1440x900, JPEG calidad 80 (repo liviano; las de portada
  históricas siguen en PNG).
- Nombre en pool: `sec-<seccion>.jpg` (vista base), `bell-vista.jpg`,
  `bell-panel.jpg`, `ayuda-modal.jpg`, `dashboard-filtro.jpg`, `assign-modal.jpg`.
- En cada rol: `img/<capitulo>-paso<N>.jpg`, referenciada como
  `![Paso N — qué se ve](img/...)` debajo del paso.
- Cada captura aparece UNA sola vez por capítulo (bajo el primer paso que
  ilustra). Los pasos sin UI propia quedan solo con texto.

## Mapa toma → paso

| Capítulo | Sección | Paso | Archivo pool | Roles |
|---|---|---|---|---|
| web/10-consultas-sugerencias.md | Cómo se usa (usuario) | 1 | sec-consultas-sugerencias.jpg | todos |
| web/10-consultas-sugerencias.md | Admin: asignar a Asistentes | 1 | assign-modal.jpg (*) | todos |
| web/12-pedidos.md | Cómo se usa | 1 | sec-pedidos.jpg | comercio |
| web/13-mis-pedidos.md | Cómo se usa | 2 | sec-mis-pedidos.jpg | cliente |
| web/14-repartidor.md | Cómo se usa | 1 | sec-repartidor.jpg | repartidor |
| web/16-comercios.md | Cómo se usa | 1 | sec-comercios.jpg | comercio |
| web/17-mi-catalogo.md | Cómo se usa | 2 | sec-mi-catalogo.jpg | comercio |
| web/18-inventario.md | Cómo se usa | 2 | sec-inventario.jpg | comercio |
| web/19-ordenes-servicio.md | Cómo se usa | 1 | sec-ordenes-servicio.jpg | hogar |
| web/21-perfil.md | Cómo se usa | 1 | sec-perfil.jpg | todos |
| web/22-reportes.md | Cómo se usa | 1 | sec-reportes.jpg | comercio |
| web/23-billeteras.md | Cómo se usa | 1 | sec-billeteras-pais.jpg | hogar, comercio |
| web/24-gestionar-solicitudes.md | Cómo se usa | 1 | sec-gestionar-solicitudes.jpg | hogar |
| web/25-solicitar-servicio.md | Cómo se usa | 1 | sec-solicitar-servicio.jpg | cliente, comercio |
| web/28-mis-servicios.md | Cómo se usa | 1 | sec-mis-servicios.jpg | cliente |
| web/30-centro-ayuda.md | Cómo se usa | 1 | ayuda-modal.jpg | todos |
| web/31-notificaciones.md | Cómo se usa | 1 | bell-vista.jpg | todos |
| web/31-notificaciones.md | Cómo se usa | 2 | bell-panel.jpg | todos |
| web/32-filtro-distancia.md | Cómo se usa | 1 | dashboard-filtro.jpg | cliente, hogar, comercio |
| web/32-filtro-distancia.md | Para prestadores… | 1 | sec-perfil.jpg | hogar, comercio |
| flujos/21-compra-mercado.md | Paso a paso | 1 | sec-comercios.jpg | cliente, comercio |
| flujos/21-compra-mercado.md | Paso a paso | 5 | sec-mis-pedidos.jpg | cliente, comercio |
| flujos/22-despacho-reparto.md | Paso a paso | 1 | sec-pedidos.jpg | cliente, comercio, repartidor |
| flujos/22-despacho-reparto.md | Paso a paso (ítem 3 = "toma") | 2 | sec-repartidor.jpg | cliente, comercio, repartidor |
| flujos/22-despacho-reparto.md | Paso a paso (ítem 5 = "entrega") | 4 | sec-repartidor.jpg | cliente, comercio, repartidor |
| flujos/23-retiros-dinero.md | Paso a paso | 1 | sec-billeteras-pais.jpg | hogar, comercio, repartidor |
| flujos/25-pin-entrega-disputas.md | PIN…, paso a paso | 2 | sec-mis-pedidos.jpg | cliente, comercio, repartidor |
| flujos/25-pin-entrega-disputas.md | Disputa…, paso a paso | 1 | sec-mis-pedidos.jpg | cliente, comercio, repartidor |

(*) `assign-modal.jpg` es condicional: solo se captura si el usuario QA ve el
botón "Asignar a Asistentes". Si falta el archivo, se omite esa inserción.

## Cobertura: qué queda sin captura propia (v1)

- Capítulos móvil (`movil/*.md`): conservan sus capturas históricas (la app
  móvil ya no está en el repo y no se puede capturar).
- `01-mapa-general.md`, `flujos/20-registro-activacion.md`,
  `flujos/24-suscripciones.md`, `web/29-reportes-hogar-repartidor.md`:
  conceptuales o sin UI propia; solo texto (más su imagen de portada).
- Pasos de comportamiento ("se actualiza sola", "llega push"): sin imagen,
  por diseño.
- v2 sugerida: estados por pestaña (En curso/Historial), detalle de pedido
  con PIN, hilo de un caso, modal de presupuesto.
