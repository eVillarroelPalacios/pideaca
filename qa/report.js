import * as fs from 'fs';
import * as path from 'path';
import { fileURLToPath } from 'url';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const LOGS = path.join(__dirname, 'logs');

function readJson(p, fallback) {
  try {
    return JSON.parse(fs.readFileSync(p, 'utf-8'));
  } catch {
    return fallback;
  }
}

// Backend: cuenta tests/fallas desde el junit de LA CORRIDA ACTUAL y lista
// las fallas reales parseadas del XML. Sin listas historicas: lo archivado
// en logs/archivo/ no contamina el veredicto.
let beTotal = 0;
let beFailed = 0;
let beFailList = [];
try {
  const junit = fs.readFileSync(path.join(LOGS, 'junit.xml'), 'utf-8');
  const m = junit.match(/<testsuite[^>]*tests="(\d+)"[^>]*errors="(\d+)"[^>]*failures="(\d+)"/)
    ?? junit.match(/tests="(\d+)"[\s\S]{0,200}?errors="(\d+)"[\s\S]{0,200}?failures="(\d+)"/);
  if (m) {
    // El primer testsuite es el total agregado de phpunit.xml.
    beTotal = parseInt(m[1], 10);
    beFailed = parseInt(m[2], 10) + parseInt(m[3], 10);
  }
  // testcases con <failure> o <error>: "Clase::metodo — mensaje".
  const re = /<testcase[^>]*class="([^"]+)"[^>]*name="([^"]+)"[^>]*>\s*<(failure|error)[^>]*message="([^"]{0,300})/g;
  let hit;
  while ((hit = re.exec(junit)) !== null && beFailList.length < 100) {
    beFailList.push(`${hit[1]}::${hit[2]} — ${hit[4]}`);
  }
} catch { /* sin junit de corrida actual: se muestra "no corrida" */ }

const smoke = readJson(path.join(LOGS, 'smoke-results.json'), null);
const smokeRows = smoke?.results ?? [];
const smokeOk = smokeRows.filter((r) => r.ok).length;
const smokeFail = smokeRows.filter((r) => !r.ok);

// Puerta PIN + disputas: veredicto dedicado de la funcionalidad nueva.
let pinTotal = 0;
let pinFailed = 0;
try {
  const junit = fs.readFileSync(path.join(LOGS, 'junit-pin.xml'), 'utf-8');
  const m = junit.match(/<testsuite[^>]*tests="(\d+)"[^>]*errors="(\d+)"[^>]*failures="(\d+)"/)
    ?? junit.match(/tests="(\d+)"[\s\S]{0,200}?errors="(\d+)"[\s\S]{0,200}?failures="(\d+)"/);
  if (m) {
    pinTotal = parseInt(m[1], 10);
    pinFailed = parseInt(m[2], 10) + parseInt(m[3], 10);
  }
} catch { /* puerta aun no corrida en esta maquina */ }

// Puerta Soporte: consultas, hilo, email a visitantes, asignacion a
// asistentes, login secundario, password, campana, propuestas, pago
// Mercado Pago y distancia/geocoding.
let soporteTotal = 0;
let soporteFailed = 0;
let soporteFailList = [];
try {
  const junit = fs.readFileSync(path.join(LOGS, 'junit-soporte.xml'), 'utf-8');
  const m = junit.match(/<testsuite[^>]*tests="(\d+)"[^>]*errors="(\d+)"[^>]*failures="(\d+)"/)
    ?? junit.match(/tests="(\d+)"[\s\S]{0,200}?errors="(\d+)"[\s\S]{0,200}?failures="(\d+)"/);
  if (m) {
    soporteTotal = parseInt(m[1], 10);
    soporteFailed = parseInt(m[2], 10) + parseInt(m[3], 10);
  }
  const re = /<testcase[^>]*class="([^"]+)"[^>]*name="([^"]+)"[^>]*>\s*<(failure|error)[^>]*message="([^"]{0,300})/g;
  let hit;
  while ((hit = re.exec(junit)) !== null && soporteFailList.length < 100) {
    soporteFailList.push(`${hit[1]}::${hit[2]} — ${hit[4]}`);
  }
} catch { /* puerta aun no corrida en esta maquina */ }

// App movil: tsc (puerta fail-fast) + eslint (informativo: hay errores
// preexistentes en archivos no tocados, se reportan sin frenar).
// Si la carpeta mobile fue eliminada del repo, la puerta queda SKIP.
let tscState = 'no corrido';
try {
  tscState = fs.readFileSync(path.join(LOGS, 'tsc.status'), 'utf-8').trim().toUpperCase();
  if (tscState !== 'OK' && tscState !== 'SKIP') tscState = 'ROJO';
} catch { /* sin corrida */ }
let lintSummary = 'no corrido';
try {
  const lint = fs.readFileSync(path.join(LOGS, 'lint.log'), 'utf-8');
  const m = lint.match(/(\d+)\s+problems?\s*\((\d+)\s+errors?,?\s*(\d+)\s+warnings?\)/i);
  if (m) {
    lintSummary = `${m[1]} issues (${m[2]} errores, ${m[3]} warnings)`;
  } else if (lint.trim() === '') {
    lintSummary = 'OK (sin issues)';
  } else {
    lintSummary = 'ver lint.log';
  }
} catch { /* sin corrida */ }

const dot = (ok) => ok
  ? '<span style="color:#16a34a">●</span>'
  : '<span style="color:#dc2626">●</span>';

const html = `<!DOCTYPE html><html lang="es"><head><meta charset="utf-8">
<title>Reporte QA PideAca</title>
<style>body{font-family:Arial,sans-serif;max-width:1000px;margin:24px auto;padding:0 16px;font-size:14px}
h1{font-size:22px}h2{font-size:17px;border-bottom:2px solid #0c2a4d;padding-bottom:4px}
table{border-collapse:collapse;width:100%}td,th{border:1px solid #e5e7eb;padding:6px 10px;text-align:left;font-size:13px}
pre{background:#f8fafc;border:1px solid #e5e7eb;padding:8px;white-space:pre-wrap;font-size:12px}</style>
</head><body>
<h1>Reporte QA — PideAca (${new Date().toLocaleString('es-AR')})</h1>

<h2>Backend (PHPUnit): ${beTotal ? `${beTotal - beFailed}/${beTotal} OK` : 'corrida no encontrada'}</h2>
<table><tr><th>Test</th><th>Estado</th></tr>
${beFailList.map((t) => `<tr><td>${t}</td><td>ROJO</td></tr>`).join('') || '<tr><td colspan="2">Sin fallas en la corrida actual</td></tr>'}
</table>

<h2>Puerta PIN + disputas: ${pinTotal ? `${pinTotal - pinFailed}/${pinTotal} OK` : 'no corrida'}</h2>

<h2>Puerta Soporte: ${soporteTotal ? `${soporteTotal - soporteFailed}/${soporteTotal} OK` : 'no corrida'}</h2>
<table><tr><th>Test</th><th>Estado</th></tr>
${soporteFailList.map((t) => `<tr><td>${t}</td><td>ROJO</td></tr>`).join('') || (soporteTotal ? '<tr><td colspan="2">Sin fallas en la corrida actual</td></tr>' : '<tr><td colspan="2">Puerta Soporte no corrida</td></tr>')}
</table>

<h2>App móvil (tsc + lint): tsc ${tscState}${tscState === 'SKIP' ? ' (puerta omitida: carpeta mobile eliminada)' : ''} · eslint: ${lintSummary}</h2>

<h2>Navegador (barrido humo): ${smokeOk}/${smokeRows.length} ventanas OK</h2>
<table><tr><th></th><th>Ventana</th><th>Detalle</th></tr>
${smokeRows.map((r) => `<tr><td>${dot(r.ok)}</td><td>dash-${r.section}</td><td>${[
  !r.visible ? 'NO VISIBLE' : '',
  ...r.consoleErrors.map((e) => 'JS: ' + e),
  ...r.pageErrors.map((e) => 'PAGE: ' + e),
  ...r.badRequests,
  ...(r.badBodies ?? []),
  ...((r.warnings ?? []).map((w) => '<span style="color:#b45309">AVISO: ' + w + '</span>')),
].join('<br>') || 'OK'}</td></tr>`).join('') || '<tr><td colspan="3">Barrido no ejecutado (faltan QA_EMAIL/QA_PASSWORD o Chromium)</td></tr>'}
</table>

<h2>Ventanas con falla (navegador)</h2>
<pre>${smokeFail.map((r) => `dash-${r.section}`).join('\n') || '(ninguna)'}</pre>
</body></html>`;

fs.writeFileSync(path.join(LOGS, 'report.html'), html);
console.log('report.html generado');
