# Hasta dónde llega gratis según el tamaño

Los bots no tienen costo mensual y no usan IA de pago. Tampoco cobran por producto, pedido ni conversación. Lo que se paga, tarde o temprano, es el **hosting** y, si la tienda manda muchos correos, el **correo**.

| Tienda | Correo | Hosting | Cuándo conviene pagar más |
|---|---|---|---|
| Página sin tienda | Gratis | El compartido normal | Casi nunca |
| Tienda hasta 1.000 productos | Gratis | Compartido con 1 o 2 núcleos | Si se demora con poca gente, revisar primero fotos y otros plugins |
| 1.000 a 5.000 productos | Gratis hasta unos 75 pedidos al día | Cuenta propia, 2 núcleos o más. Mejor 4 si hay campañas | Cuando se llega seguido al 70 % del tope de correos, o hay 20 personas o más preguntando a la vez |
| 5.000 a 20.000 productos | Probablemente pagado | 4 núcleos y 8 GB o más, sin compartir | Desde el inicio |
| Más de 20.000 productos, o miles de pedidos al día | Pagado | Servidor propio con alguien que lo cuide | Desde el inicio, y con una prueba antes de prometer |

Los límites entre filas son una recomendación nuestra a partir de estas medidas, no una garantía.

**La cuenta del correo.** Cada pedido manda entre 3 y 4: el de WooCommerce al dueño, los del comprador y nuestro aviso. Con 300 al día alcanza para 75 a 100 pedidos. Si el dueño recibe los avisos por Telegram y apaga el correo repetido de WooCommerce, alcanza para más.

## Lo que se midió

Todo en el taller, con datos inventados y servidor propio. En un hosting real los tiempos cambian; sirven para comparar.

**Tienda de 3.000 productos (5.000 en la medida de los clientes) y 40.000 pedidos**

| Clientes preguntando en el mismo instante | 1 núcleo | 2 núcleos | 4 núcleos |
|---|---|---|---|
| 5 | 0,5 s | 0,3 s | 0,1 s |
| 20 | 1,8 s | 1,0 s | 0,5 s |
| 50 | 4,9 s | 2,6 s | 1,3 s |

900 respuestas revisadas en esa medida, ninguna con precio o stock equivocado.

**Tienda de 20.000 productos y 300.000 pedidos** (6,3 millones de datos guardados): 36 de 36 informes y consultas exactos. «Qué falta» tarda 0,5 s, las ventas de hoy 5 s y las del mes 12,5 s.

**Compras en el mismo instante:** 50 personas pagando a la vez las últimas 10 unidades. Se vendieron 10, quedaron 0 y a las otras 40 se les dijo que no había.

**Excel de 30 días:** 8 s con 5.000 pedidos al mes. Con 75.000 al mes toma 88 s y algunos hostings lo cortan: ahí sirve la opción **Últimos 7 días**.

Para repetirlo: `tests/masa/cargar.sh`, `preguntar.py`, `visitas.py`, `compras.py` y `potencia.sh`.
