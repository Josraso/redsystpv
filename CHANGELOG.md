# Changelog

## 1.6.2 — 2026-11-16
- Nuevo interruptor en Configurar > Mantenimiento > «Registros de PrestaShop»: elige si en Parámetros avanzados > Registros se apuntan solo los fallos y avisos (por defecto) o toda la información (cada petición a Redsys, cada pago confirmado y cada devolución).
- Los pagos denegados se apuntan ahora como aviso, para que salgan también con «solo fallos».
- Añadido config.xml.

## 1.6.1 — 2026-11-15
- Cobro duplicado: si un mismo carrito se paga dos veces (dos pestañas o un reintento con el primer pago ya cobrado), ahora llega un aviso claro de «COBRO DUPLICADO» con el pedido y el cobro que hay que devolver. Antes no avisaba o avisaba como «no se pudo crear el pedido».
- Si los dos cobros llegan a la vez, solo uno crea el pedido (en PrestaShop 9.2.0 y anteriores podían salir dos pedidos del mismo carrito).
- Doble clic en «Pagar» cuando el pedido se crea antes del pago: se reutiliza el pedido en vez de dar error o crear dos.

## 1.6.0 — 2026-11-15
- Nuevo: actualizaciones automáticas. En Configurar sale el panel «Actualizaciones» para comprobar y actualizar desde la propia tienda, y en PrestaShop 8.1 o superior la versión nueva aparece en Gestor de módulos > Actualizaciones.
- Autor del módulo corregido.

## 1.5.4 — 2026-11-15
- Arreglado: Redsys rechazaba pagos con «Número de pedido repetido» (SIS0051) cuando dos tiendas usan el mismo terminal (sevimotor y mtr) o después de reinstalar el módulo o vaciar sus datos. El número de operación ahora sale de la fecha y la hora más el intento, y no se repite.
- Al actualizar, el contador interno de intentos de pago salta a un número alto, como seguro extra.
- Los pedidos y cobros ya hechos, las devoluciones y los enlaces de pago siguen igual.

## 1.5.3
- Interruptores directos «Pago con tarjeta» / «Pago con Bizum» en el checkout.

## 1.5.2
- Estado configurable para pedidos pagados.

## 1.5.1
- Producto único para cobros por enlace y titular en los enlaces.

## 1.5.0
- Configuración con componentes nativos, logos configurables, Bizum separado, textos en varios idiomas, edición y envío de enlaces y reseteo del módulo.

## 1.4.0
- Compatibilidad con PrestaShop 9.1, devoluciones desde la ficha del pedido.

## 1.3.0
- Tabla de solicitudes de pago y opción «crear el pedido solo si se paga».
