# Manual funcional de PideAca

Guía ilustrada del funcionamiento del sistema, de punta a punta.
Idioma: español. Fuentes versionadas junto al código.

## Índice

1. `01-mapa-general.md` — Mapa del sistema: módulos, roles y flujos principales.
2. `web/10-consultas-sugerencias.md` — Ventana web: Consultas y Soporte (ventana única por rol + hilo + email a visitantes + estadísticas por país).
3. `web/11-usuarios.md` — Ventana web: Gestión de Usuarios.
4. `web/12-pedidos.md` — Ventana web: Pedidos (Centro de Despacho).
5. `web/13-mis-pedidos.md` — Ventana web: Mis Pedidos.
6. `web/14-repartidor.md` — Ventana web: Repartidor (Terminal Central).
7. `web/15-dinero.md` — Ventana web: Dinero (backoffice).
8. `web/16-comercios.md` — Ventana web: Comercios.
9. `web/17-mi-catalogo.md` — Ventana web: Mi catálogo.
10. `web/18-inventario.md` — Ventana web: Inventario.
11. `web/19-ordenes-servicio.md` — Ventana web: Órdenes de Servicio.
12. `web/20-ordenes-gestion.md` — Ventana web: Órdenes y Gestión.
13. `flujos/20-registro-activacion.md` — Flujo transversal: registro y activación de cuenta.
14. `flujos/21-compra-mercado.md` — Flujo transversal: compra en Mercado.
15. `flujos/22-despacho-reparto.md` — Flujo transversal: despacho y reparto.
16. `movil/30-consultas.md` — Pantalla móvil: Consultas y Soporte.
17. `web/21-perfil.md` — Ventana web: Mi Perfil (detalle).
18. `web/22-reportes.md` — Ventana web: Reportes.
19. `web/23-billeteras.md` — Ventana web: Billeteras por país.
20. `web/24-gestionar-solicitudes.md` — Ventana web: Gestionar Solicitudes.
21. `web/25-solicitar-servicio.md` — Ventana web: Solicitudes (buscar prestador).
22. `web/26-catalogos-base.md` — Catálogos base: Grupos, Módulos y Páginas.
23. `web/27-tipos-estados.md` — Catálogos: Tipos, Monedas, Unidades y Estados.
24. `web/28-mis-servicios.md` — Ventana web: Mis Servicios.
25. `web/29-reportes-hogar-repartidor.md` — Reportes Hogar y Repartidor.
26. `flujos/23-retiros-dinero.md` — Flujo transversal: retiros y dinero.
27. `flujos/24-suscripciones.md` — Flujo transversal: suscripciones.
28. `movil/31-my-orders.md` — Pantalla móvil: Mis Pedidos.
29. `movil/32-provider-orders.md` — Pantalla móvil: Trabajos del proveedor.
30. `movil/33-comercios.md` — Pantalla móvil: Comercios.
31. `movil/34-billetera.md` — Pantalla móvil: Billetera.
32. `movil/35-menu.md` — Pantalla móvil: Menú principal y Mi Perfil.
33. `movil/36-providers.md` — Pantalla móvil: Prestadores (Solicitudes).
34. `movil/37-repartidor.md` — Pantalla móvil: Repartidor (Terminal Central).
35. `movil/38-dinero.md` — Pantalla móvil: Dinero (backoffice, solo Admin).
36. `movil/39-mi-dinero.md` — Pantalla móvil: Mi Dinero.
37. `web/30-centro-ayuda.md` — Ventana web: Centro de Ayuda.
38. `movil/40-ayuda.md` — Pantalla móvil: Ayuda en línea.
39. `flujos/25-pin-entrega-disputas.md` — Flujo transversal: PIN de entrega y disputas con reembolso.
40. `web/31-notificaciones.md` — Campana de notificaciones (web y app): badge, panel, destinos y tipos de aviso.
41. `web/32-filtro-distancia.md` — Filtro de distancia (buscador público y Solicitudes): radio, ubicación de referencia y geocodificación de direcciones.

> Cada capítulo incluye captura real generada por el robot QA (`qa/`).
> Para regenerar el PDF: `node docs/manual/build-pdf.js` (requiere Chrome).

## Ediciones por rol

El manual completo de arriba es la edición general (Admin). Además hay
4 ediciones por rol, cada una con su copia independiente de capítulos
(web + móvil), su intro y su PDF propio en `docs/manual/roles/<rol>/`:

| Edición | Carpeta | PDF | Capítulos |
|---|---|---|---|
| Cliente | `roles/cliente/` | `Manual-PideAca-Cliente.pdf` | 20 (intro + registro, solicitar, mis servicios/pedidos, compra, despacho, PIN/disputas, distancia, notificaciones, perfil, soporte, ayuda + 6 móvil) |
| Prestador Hogar | `roles/prestador-hogar/` | `Manual-PideAca-Prestador-Hogar.pdf` | 19 (intro + registro, gestionar solicitudes, órdenes, reportes hogar, suscripciones, retiros, billeteras, distancia, notificaciones, perfil, soporte, ayuda + 5 móvil) |
| Prestador Comercio | `roles/prestador-comercio/` | `Manual-PideAca-Prestador-Comercio.pdf` | 25 (intro + registro, comercios, catálogo, inventario, pedidos, compra, despacho, PIN/disputas, reportes, billeteras, suscripciones, retiros, notificaciones, perfil, soporte, ayuda + 8 móvil) |
| Repartidor | `roles/repartidor/` | `Manual-PideAca-Repartidor.pdf` | 17 (intro + registro, terminal, despacho, PIN/disputas, reportes, retiros, notificaciones, perfil, soporte, ayuda + 5 móvil) |

Para regenerar el PDF de un rol (requiere Chrome):

```sh
node docs/manual/build-pdf.js --pdf --edicion=cliente
node docs/manual/build-pdf.js --pdf --edicion=prestador-hogar
node docs/manual/build-pdf.js --pdf --edicion=prestador-comercio
node docs/manual/build-pdf.js --pdf --edicion=repartidor
```

> Las ediciones por rol son copias independientes: si cambia un capítulo
> original, hay que volver a copiarlo a los roles que lo usan.
