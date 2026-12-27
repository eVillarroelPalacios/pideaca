# 9. Ventana web: Dinero (backoffice)

![Dinero](img/web-dinero.png)

## Qué es

El backoffice de dinero del Admin: reglas de comisión por módulo/país/
moneda, matriz de la compañía, liquidaciones, cobros, efectivo,
conciliación, planes y facturas.

## Cómo se usa

1. **Comisiones**: se define % y mínimo por módulo, país y moneda
   (vacío = todos). Rige para cobros futuros; lo ya cobrado conserva su
   foto. **Guardar regla** la deja activa (o no).
2. **Planes Hogar**: se crean con nombre, moneda (ARS/EUR), precio,
   período y gracia. Para suscribir: pestaña de país (Argentina/España),
   buscar al prestador del Hogar por nombre/email/teléfono, elegir plan
   y **Suscribir**. La lista **Prestadores suscriptos** filtra por país,
   plan y estado; **Dar de baja** cancela (no borra) y deja de facturar
   períodos nuevos. Un prestador con plan activo no aparece en el
   buscador: para cambiarlo de plan, dalo de baja y suscribilo al nuevo.
3. **Liquidaciones**: agrupa los cobros aprobados por Mercado Pago
   recaudados por PideAca (Hogar: trabajos finalizados; Comercio:
   pedidos con éxito), recalcula la comisión vigente (2% / mínimo $150;
   en Hogar sobre el presupuesto y topada a lo recaudado) y transfiere
   el neto al CBU/CVU del prestador vía Mercado Pago. Si MP devuelve 403,
   la liquidación queda **En Proceso** para pago manual con comprobante.
4. El resto de las solapas (Matriz, Cobros, Efectivo, Conciliación,
   Facturas) liquidan y concilian el dinero de comercios, repartidores
   y suscripciones.
5. Los prestadores ven su parte en **Billeteras por país** y piden
   **Retiros** con comprobante; los del Hogar ven su plan, deuda y
   facturas en **Mi Perfil → Mis Pagos**.

## Detrás de escena (referencia técnica)

- Vista: `dashboard.sections.dinero` (+ `billeteras-pais` para usuarios).
- API: `admin/billing/*` (fee-rules, company, payouts, settlements,
  ledger, status, plans) con verificación de Admin en el controlador.
- Monedas y billeteras por país: `tipo-monedas`, `billeteras-pais`.
