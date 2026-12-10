// Distribuye las capturas del pool (docs/manual/img) a los roles y las
// inserta bajo el paso correspondiente de cada copia. Idempotente: si la
// referencia ya existe, no duplica. Uso: node docs/manual/integrate-shots.js
import * as fs from 'fs';
import * as path from 'path';
import { fileURLToPath } from 'url';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const MANUAL = path.resolve(__dirname);
const POOL = path.join(MANUAL, 'img');
const ROLES = ['cliente', 'prestador-hogar', 'prestador-comercio', 'repartidor'];

// { ch, sec (clave), ord (ítem N dentro de la sección), num (número visible),
//   pool, base, cap }
const MAP = [
  { ch: 'web/10-consultas-sugerencias.md', sec: 'como se usa (usuario)', ord: 1, num: '1', pool: 'sec-consultas-sugerencias.jpg', base: 'web-consultas-paso1', cap: 'Bandeja, filtros y botón Nuevo caso' },
  { ch: 'web/10-consultas-sugerencias.md', sec: 'asignar a asistentes', ord: 1, num: '1', pool: 'assign-modal.jpg', base: 'web-consultas-asignar-paso1', cap: 'Modal Asignar a Asistentes' },
  { ch: 'web/12-pedidos.md', sec: 'como se usa', ord: 1, num: '1', pool: 'sec-pedidos.jpg', base: 'web-pedidos-paso1', cap: 'Centro de Despacho' },
  { ch: 'web/13-mis-pedidos.md', sec: 'como se usa', ord: 2, num: '2', pool: 'sec-mis-pedidos.jpg', base: 'web-mis-pedidos-paso2', cap: 'Pestañas En curso e Historial' },
  { ch: 'web/14-repartidor.md', sec: 'como se usa', ord: 1, num: '1', pool: 'sec-repartidor.jpg', base: 'web-repartidor-paso1', cap: 'Terminal e interruptor En línea' },
  { ch: 'web/16-comercios.md', sec: 'como se usa', ord: 1, num: '1', pool: 'sec-comercios.jpg', base: 'web-comercios-paso1', cap: 'Buscador y filtros de vidrieras' },
  { ch: 'web/17-mi-catalogo.md', sec: 'como se usa', ord: 2, num: '2', pool: 'sec-mi-catalogo.jpg', base: 'web-mi-catalogo-paso2', cap: 'Alta de productos' },
  { ch: 'web/18-inventario.md', sec: 'como se usa', ord: 2, num: '2', pool: 'sec-inventario.jpg', base: 'web-inventario-paso2', cap: 'Tabla de stock' },
  { ch: 'web/19-ordenes-servicio.md', sec: 'como se usa', ord: 1, num: '1', pool: 'sec-ordenes-servicio.jpg', base: 'web-ordenes-servicio-paso1', cap: 'Lista de órdenes' },
  { ch: 'web/21-perfil.md', sec: 'como se usa', ord: 1, num: '1', pool: 'sec-perfil.jpg', base: 'web-perfil-paso1', cap: 'Panel Mi Dirección' },
  { ch: 'web/22-reportes.md', sec: 'como se usa', ord: 1, num: '1', pool: 'sec-reportes.jpg', base: 'web-reportes-paso1', cap: 'Solapas de informes' },
  { ch: 'web/23-billeteras.md', sec: 'como se usa', ord: 1, num: '1', pool: 'sec-billeteras-pais.jpg', base: 'web-billeteras-paso1', cap: 'Tabla de billeteras por país' },
  { ch: 'web/24-gestionar-solicitudes.md', sec: 'como se usa', ord: 1, num: '1', pool: 'sec-gestionar-solicitudes.jpg', base: 'web-gestionar-paso1', cap: 'Pestañas por estado' },
  { ch: 'web/25-solicitar-servicio.md', sec: 'como se usa', ord: 1, num: '1', pool: 'sec-solicitar-servicio.jpg', base: 'web-solicitar-paso1', cap: 'Buscador y tarjetas de prestadores' },
  { ch: 'web/28-mis-servicios.md', sec: 'como se usa', ord: 1, num: '1', pool: 'sec-mis-servicios.jpg', base: 'web-mis-servicios-paso1', cap: 'Filtros y lista de servicios' },
  { ch: 'web/30-centro-ayuda.md', sec: 'como se usa', ord: 1, num: '1', pool: 'ayuda-modal.jpg', base: 'web-ayuda-paso1', cap: 'Modal de ayuda' },
  { ch: 'web/31-notificaciones.md', sec: 'como se usa', ord: 1, num: '1', pool: 'bell-vista.jpg', base: 'web-notif-paso1', cap: 'Campana con contador' },
  { ch: 'web/31-notificaciones.md', sec: 'como se usa', ord: 2, num: '2', pool: 'bell-panel.jpg', base: 'web-notif-paso2', cap: 'Panel de notificaciones' },
  { ch: 'web/32-filtro-distancia.md', sec: 'como se usa', ord: 1, num: '1', pool: 'dashboard-filtro.jpg', base: 'web-distancia-paso1', cap: 'Filtro de distancia abierto' },
  { ch: 'web/32-filtro-distancia.md', sec: 'para prestadores', ord: 1, num: '1', pool: 'sec-perfil.jpg', base: 'web-distancia-perfil-paso1', cap: 'Mi Dirección para geocodificar' },
  { ch: 'flujos/21-compra-mercado.md', sec: 'paso a paso', ord: 1, num: '1', pool: 'sec-comercios.jpg', base: 'flujo-compra-paso1', cap: 'Tienda del comercio' },
  { ch: 'flujos/21-compra-mercado.md', sec: 'paso a paso', ord: 5, num: '5', pool: 'sec-mis-pedidos.jpg', base: 'flujo-compra-paso5', cap: 'Seguimiento en Mis Pedidos' },
  { ch: 'flujos/22-despacho-reparto.md', sec: 'paso a paso', ord: 1, num: '1', pool: 'sec-pedidos.jpg', base: 'flujo-despacho-paso1', cap: 'Pedido listo en el Centro de Despacho' },
  { ch: 'flujos/22-despacho-reparto.md', sec: 'paso a paso', ord: 3, num: '2', pool: 'sec-repartidor.jpg', base: 'flujo-despacho-paso2', cap: 'El repartidor toma la oferta' },
  { ch: 'flujos/22-despacho-reparto.md', sec: 'paso a paso', ord: 5, num: '4', pool: 'sec-repartidor.jpg', base: 'flujo-despacho-paso4', cap: 'Entrega con PIN' },
  { ch: 'flujos/23-retiros-dinero.md', sec: 'paso a paso', ord: 1, num: '1', pool: 'sec-billeteras-pais.jpg', base: 'flujo-retiros-paso1', cap: 'Billetera y cuentas de cobro' },
  { ch: 'flujos/25-pin-entrega-disputas.md', sec: 'pin de entrega', ord: 2, num: '2', pool: 'sec-mis-pedidos.jpg', base: 'flujo-pin-paso2', cap: 'PIN visible en Mis Pedidos' },
  { ch: 'flujos/25-pin-entrega-disputas.md', sec: 'disputa y reembolso', ord: 1, num: '1', pool: 'sec-mis-pedidos.jpg', base: 'flujo-disputa-paso1', cap: 'Botón Reportar problema' },
];

const norm = (s) =>
  s.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();
const isHeader = (l) => /^#{1,3}\s/.test(l);
const isItem = (l) => /^\s*\d+\.\s/.test(l);
const isShotImg = (l) => /^!\[Paso .*]\(img\/.+\.jpe?g\)$/.test(l);

// Limpieza previa: colapsa líneas de imagen idénticas adyacentes (residuo
// de una versión anterior del script que duplicaba al re-correr).
for (const rol of ROLES) {
  const files = [];
  const walk = (d) => {
    for (const e of fs.readdirSync(d, { withFileTypes: true })) {
      const p = path.join(d, e.name);
      if (e.isDirectory()) walk(p);
      else if (p.endsWith('.md')) files.push(p);
    }
  };
  walk(path.join(MANUAL, 'roles', rol));
  for (const f of files) {
    const lines = fs.readFileSync(f, 'utf-8').split('\n');
    const out = [];
    let changed = false;
    for (const l of lines) {
      if (isShotImg(l)) {
        let j = out.length - 1;
        while (j >= 0 && out[j].trim() === '') j--;
        if (j >= 0 && out[j] === l) {
          changed = true;
          continue;
        }
      }
      out.push(l);
    }
    if (changed) fs.writeFileSync(f, out.join('\n'));
  }
}

let inserted = 0;
const warnings = [];

for (const rol of ROLES) {
  const dir = path.join(MANUAL, 'roles', rol);
  for (const e of MAP) {
    const f = path.join(dir, ...e.ch.split('/'));
    if (!fs.existsSync(f)) continue; // el rol no incluye ese capítulo
    const pool = path.join(POOL, e.pool);
    if (!fs.existsSync(pool)) {
      warnings.push(`${rol}/${e.ch} paso ${e.num}: sin captura (${e.pool})`);
      continue;
    }
    const lines = fs.readFileSync(f, 'utf-8').split('\n');
    // Última coincidencia: el H1 del capítulo puede contener el mismo texto
    // que la sección (ej. "PIN de entrega y disputas" vs "PIN de entrega,
    // paso a paso"); la sección real es la última.
    let hi = -1;
    lines.forEach((l, i) => {
      if (isHeader(l) && norm(l).includes(e.sec)) hi = i;
    });
    if (hi < 0) {
      warnings.push(`${rol}/${e.ch}: sección no encontrada (${e.sec})`);
      continue;
    }
    const items = [];
    for (let i = hi + 1; i < lines.length && !isHeader(lines[i]); i++) {
      if (isItem(lines[i])) items.push(i);
    }
    if (e.ord > items.length) {
      warnings.push(`${rol}/${e.ch}: la sección tiene ${items.length} pasos, se pidió el ${e.ord}`);
      continue;
    }
    const start = items[e.ord - 1];
    const nextStart = e.ord < items.length ? items[e.ord] : lines.length;
    let end = start;
    for (let i = start; i < nextStart; i++) {
      if (lines[i].trim() !== '') end = i;
    }
    const dest = `img/${e.base}.jpg`;
    const already = lines.slice(start, nextStart).some((l) => l.includes(dest));
    if (!already) {
      lines.splice(end + 1, 0, '', `![Paso ${e.num} — ${e.cap}](${dest})`);
      fs.writeFileSync(f, lines.join('\n'));
      inserted++;
    }
    const imgDest = path.join(dir, 'img', `${e.base}.jpg`);
    if (!fs.existsSync(imgDest)) fs.copyFileSync(pool, imgDest);
  }
}

console.log(`Inserciones: ${inserted}`);
for (const w of warnings) console.log(`  AVISO: ${w}`);
