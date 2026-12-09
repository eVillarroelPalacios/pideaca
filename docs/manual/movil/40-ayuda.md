# 38. Pantalla móvil: Ayuda en línea

![Ayuda en la app](img/movil-ayuda.png)

## Qué es

La ayuda en línea de la app, espejo del Centro de Ayuda web: guías por
pantalla, primeros pasos por rol y preguntas frecuentes.

## Cómo se usa

1. Entrá desde **Mi cuenta → Ayuda en línea**, o tocá el **"?"** del
   encabezado de cada pantalla (abre la guía ya posicionada).
2. Los chips cambian de guía sin salir; cada una trae pasos + tip.
3. Abajo están **Primeros pasos** por rol y **Preguntas frecuentes**.
4. La **campana 🔔** de los encabezados no es ayuda: abre las
   notificaciones (ver capítulo 40).

## Referencia técnica

- Pantalla: `mobile/src/app/ayuda.tsx` (acepta `?screen=` para apertura
  directa); botón: `mobile/src/components/HelpButton.tsx`.
- Contenido en `mobile/src/lib/help.ts` (sin base de datos ni
  librerías nuevas).
