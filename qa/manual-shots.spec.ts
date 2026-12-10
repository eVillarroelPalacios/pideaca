import { test, type Browser, type Page } from '@playwright/test';
import * as fs from 'fs';
import * as path from 'path';
import { fileURLToPath } from 'url';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const SECTIONS: string[] = JSON.parse(
  fs.readFileSync(path.join(__dirname, 'sections.json'), 'utf-8'),
).sections as string[];
const IMGDIR = path.join(__dirname, '..', 'docs', 'manual', 'img');

const EMAIL = process.env.QA_EMAIL ?? '';
const PASSWORD = process.env.QA_PASSWORD ?? '';

type Shot = { file: string; ok: boolean; note?: string };

async function login(page: Page) {
  await page.goto('');
  const csrf = await page
    .locator('meta[name="csrf-token"]')
    .getAttribute('content');
  const res = await page.request.post('login', {
    headers: csrf ? { 'X-CSRF-TOKEN': csrf } : {},
    data: { email: EMAIL, password: PASSWORD },
  });
  if (!res.ok()) {
    throw new Error(`Login API falló: ${res.status()} ${(await res.text()).slice(0, 200)}`);
  }
  await page.goto('');
  await page.waitForFunction(() => !!document.querySelector('nav'), null, {
    timeout: 20000,
  });
}

async function showSection(page: Page, key: string): Promise<boolean> {
  const shown = await page.evaluate((k) => {
    const fn = (window as unknown as { showDashSection?: (x: string) => void })
      .showDashSection;
    if (typeof fn !== 'function') return 'no-fn';
    fn(k);
    const el = document.getElementById(`dash-${k}`);
    if (!el) return 'no-el';
    return el.style.display !== 'none' ? 'visible' : 'hidden';
  }, key);
  await page.waitForTimeout(2000);
  return shown === 'visible';
}

test('capturas para manuales por rol', async ({ page }) => {
  if (!EMAIL || !PASSWORD) test.skip(true, 'Faltan QA_EMAIL/QA_PASSWORD');
  fs.mkdirSync(IMGDIR, { recursive: true });
  const shots: Shot[] = [];
  const snap = async (file: string, opts?: { element?: string }) => {
    try {
      if (opts?.element) {
        const el = page.locator(opts.element);
        if ((await el.count()) > 0 && (await el.first().isVisible())) {
          await el.first().screenshot({
            path: path.join(IMGDIR, file),
            type: 'jpeg',
            quality: 80,
          });
          shots.push({ file, ok: true });
          return;
        }
        shots.push({ file, ok: false, note: 'elemento no visible' });
        return;
      }
      await page.screenshot({
        path: path.join(IMGDIR, file),
        type: 'jpeg',
        quality: 80,
      });
      shots.push({ file, ok: true });
    } catch (e) {
      shots.push({ file, ok: false, note: String(e).slice(0, 160) });
    }
  };

  // 0) Filtro de distancia del dashboard (botón embudo junto al buscador
  // de Solicitar Servicio). La portada pública no se captura: fuera de
  // sesión el servidor responde con la página default de XAMPP.

  await login(page);
  await page.setViewportSize({ width: 1440, height: 900 });

  // 1) Una vista por sección del dashboard.
  for (const key of SECTIONS) {
    const ok = await showSection(page, key);
    if (!ok) {
      shots.push({ file: `sec-${key}.jpg`, ok: false, note: 'sección no visible' });
      continue;
    }
    await snap(`sec-${key}.jpg`);
  }

  // 2) Filtro de distancia del dashboard (embudo junto al buscador).
  try {
    await showSection(page, 'solicitar-servicio');
    const search = page
      .locator('#dash-solicitar-servicio')
      .getByPlaceholder(/buscar prestador/i);
    const funnel = search.locator('xpath=following-sibling::button[1]');
    if ((await funnel.count()) > 0) {
      await funnel.first().click({ timeout: 8000 });
      await page.waitForTimeout(1500);
      await snap('dashboard-filtro.jpg');
      await page.keyboard.press('Escape');
      await page.waitForTimeout(500);
    } else {
      shots.push({ file: 'dashboard-filtro.jpg', ok: false, note: 'sin botón embudo' });
    }
  } catch (e) {
    shots.push({ file: 'dashboard-filtro.jpg', ok: false, note: String(e).slice(0, 160) });
  }

  // 3) Campana: vista del nav + panel abierto.
  try {
    const bell = page.locator('#nb-bell');
    if ((await bell.count()) > 0) {
      await bell.first().click({ timeout: 8000 });
      await page.waitForTimeout(1200);
      await snap('bell-vista.jpg');
      await snap('bell-panel.jpg', { element: '#nb-panel' });
      await page.keyboard.press('Escape');
    } else {
      shots.push({ file: 'bell-vista.jpg', ok: false, note: 'sin #nb-bell' });
      shots.push({ file: 'bell-panel.jpg', ok: false, note: 'sin #nb-bell' });
    }
  } catch (e) {
    shots.push({ file: 'bell-vista.jpg', ok: false, note: String(e).slice(0, 160) });
  }

  // 4) Modal de ayuda en línea.
  try {
    const hasFn = await page.evaluate(
      () => typeof (window as unknown as { openDashHelp?: unknown }).openDashHelp === 'function',
    );
    if (hasFn) {
      await page.evaluate(() => {
        (window as unknown as { openDashHelp: () => void }).openDashHelp();
      });
      await page.waitForTimeout(1200);
      await snap('ayuda-modal.jpg');
      await page.keyboard.press('Escape');
    } else {
      shots.push({ file: 'ayuda-modal.jpg', ok: false, note: 'sin openDashHelp' });
    }
  } catch (e) {
    shots.push({ file: 'ayuda-modal.jpg', ok: false, note: String(e).slice(0, 160) });
  }

  // 5) Modal "Asignar a Asistentes" (vía openAssignModal(); si no existe o
  // falla, se omite).
  try {
    await showSection(page, 'consultas-sugerencias');
    const hasFn = await page.evaluate(
      () => typeof (window as unknown as { openAssignModal?: unknown }).openAssignModal === 'function',
    );
    if (!hasFn) {
      shots.push({ file: 'assign-modal.jpg', ok: false, note: 'sin openAssignModal' });
    } else {
      await page.evaluate(() => {
        (window as unknown as { openAssignModal: () => void }).openAssignModal();
      });
      await page.waitForTimeout(2000);
      await snap('assign-modal.jpg');
      await page.keyboard.press('Escape');
    }
  } catch (e) {
    shots.push({ file: 'assign-modal.jpg', ok: false, note: String(e).slice(0, 160) });
  }

  fs.writeFileSync(
    path.join(__dirname, 'logs', 'manual-shots.json'),
    JSON.stringify(
      { at: new Date().toISOString(), ok: shots.filter((s) => s.ok).length, total: shots.length, shots },
      null,
      2,
    ),
  );

  const missing = shots.filter((s) => !s.ok);
  console.log(`Capturas OK: ${shots.length - missing.length}/${shots.length}`);
  for (const m of missing) console.log(`  falta ${m.file}: ${m.note ?? ''}`);
});
