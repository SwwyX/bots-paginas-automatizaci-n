# Lynoiz Bots

Un solo plugin de WordPress para las páginas y tiendas de los clientes de Lynoiz. Lleva el nombre y los colores de cada negocio.

- **Instalar:** sigue [docs/INSTALAR.md](docs/INSTALAR.md).
- **Usarlo en otra página parecida:** [docs/REUTILIZAR.md](docs/REUTILIZAR.md).
- **Hasta dónde llega gratis según el tamaño:** [docs/TAMANOS.md](docs/TAMANOS.md).
- **Qué está probado y qué falta:** [docs/ESTADO.md](docs/ESTADO.md).
- **Armar el archivo para instalar:** `./empaquetar.sh` crea `dist/lynoiz-bots.zip`.

## Qué trae cada página

| Función | Landing, Express y Pyme | Tienda WooCommerce | Página sin WordPress |
|---|---|---|---|
| Bot para clientes | Sí: servicios, horario, preguntas | Sí, además productos, precio y stock reales | Sí, si hay un WordPress detrás que le dé los datos |
| Avisar al dueño que alguien quiere contratar | Sí | Sí | Sí, con ese WordPress |
| Agenda de horas y Google Calendar | Sí | Sí | Con un enlace a la agenda de ese WordPress |
| Avisos de pedido, stock y resumen de ventas | No, no hay tienda | Sí | **No se puede** |
| Pedir varios productos por WhatsApp desde el chat | No | Sí | **No se puede** |
| «Avísame cuando vuelva» en productos agotados | No | Sí | **No se puede** |
| Pedir un comentario en Google después de la compra | No | Sí, si el dueño pone su enlace | **No se puede** |
| El dueño cambia precio y stock, o pregunta, escribiendo | No | Sí, siempre con confirmación | **No se puede** |
| Descargar los pedidos en Excel | No | Sí | **No se puede** |
| Ver lo que más preguntan en el chat | Sí | Sí | Sí, en el panel de ese WordPress |
| Anotar pedidos en Google Sheets (opcional, viene apagado) | No | Sí | **No se puede** |
| Estado del pedido en el chat | No | Sí | **No se puede** |
| Informes de venta para el dueño | No | Sí | **No se puede** |
| Carro abandonado | No | Sí | **No se puede** |
| Caja con el mismo stock | No | Sí: el dueño escribe «vendí 5 cafés». WCPOS es opcional | **No se puede** |
| Vigilar el respaldo | Sí, con UpdraftPlus | Sí, con UpdraftPlus | **No se puede** |

Shopify, Wix y otras tiendas tienen su propio stock y pedidos. Ahí solo sirven el chat y la agenda.

## Pruebas

`LAB=carpeta tests/todo.sh` corre todo en WordPress nuevos. `tests/instalacion.sh` instala el zip en tres sitios a la vez. `tests/sabotaje.sh` mete errores a propósito y revisa que las pruebas los noten. La carpeta `LAB/zips` necesita los zip oficiales de WordPress, WooCommerce, UpdraftPlus y WCPOS.
