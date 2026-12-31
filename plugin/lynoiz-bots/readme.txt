=== Lynoiz Bots ===
Contributors: lynoiz
Tags: woocommerce, chatbot, stock, agenda, carrito abandonado
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.3.8
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Avisos, bots y automatizaciones para el negocio, con su propio nombre y colores.

== Description ==

* Avisa al dueño de pedidos, stock bajo, agotados y productos que volvieron.
* El dueño pregunta por sus ventas y cambia precios o stock escribiendo, con confirmación y deshacer.
* Con el costo de cada producto anotado, calcula la ganancia.
* El cliente pregunta por productos, precio y stock con datos reales. Lo que no se sabe, se deriva a WhatsApp.
* Agenda de horas, carro abandonado, ventas del local y estado del respaldo.

Funciona con o sin WooCommerce.

== Installation ==

1. En Plugins, sube el archivo zip y actívalo.
2. Entra a Asistente > Ajustes y avisos y completa los datos del negocio.
3. Usa «Enviar aviso de prueba» y confirma que llegó.

== External services ==

El plugin solo se conecta a un servicio si el dueño escribe su clave o lo activa:

* El servidor de correo elegido (por ejemplo Brevo): recibe el destinatario y el texto de cada correo.
* Telegram (api.telegram.org): recibe el texto de los avisos al dueño.
* Google Calendar y Google Sheets: reciben las horas reservadas y los pedidos.

El botón de WhatsApp abre wa.me con el texto que el cliente decide enviar.

== Changelog ==

= 0.3.8 =
* Perfil nuevo «Vendedor del local»: toca los productos, cobra y ve sus ventas del día. No ve costos, ganancia, pedidos ni ajustes, y no puede cambiar precios.
* La pantalla de costos aclara que va el costo de compra, con títulos y un ejemplo.
* El botón del chat se pone encima de la barra fija del tema en vez de taparla.
* En el panel, la frase anterior se borra cuando el bot la entendió, para que la siguiente no se le pegue.
* Los botones responden al tocarlos y las respuestas entran con una animación corta. Se apagan si la persona pidió menos movimiento.

= 0.3.7 =
* Panel rediseñado: menú propio a pantalla completa, medidor de ganancia, lo más vendido y comparación con los 14 días anteriores.
* Seis colores para elegir (morado, azul, celeste, rosado, naranjo y verde), en claro, oscuro o neón. Cada persona elige el suyo.
* Animaciones cortas, que se apagan si la persona pidió menos movimiento. El diseño del panel no carga en la página: a los visitantes no les agrega nada.
* El panel abre con los números puestos y los corrige apenas responde la tienda. Muchas menos consultas a la base, y una menos en cada visita a la página.

= 0.3.4 =
* El bot de clientes entiende muchas más formas de preguntar «qué tienes», también con errores de escritura, y el lenguaje muy formal.
* El bot del dueño entiende más maneras de anotar ventas y cambiar precios o stock. Si hay dudas, pregunta.
* Costos y ganancia: se anota lo que cuesta cada producto y el bot dice cuánto se gana y con qué margen.
* Panel nuevo con ventas de 14 días, ganancia del mes y venta del local tocando los productos.
* Aspecto claro, oscuro o neón. Cada persona elige el suyo.
* La agenda muestra los próximos días con horas libres.
* Servicios y preguntas frecuentes se llenan en casillas.
* «Hace 3 días» muestra las ventas de ese día.

= 0.3.3 =
* «¿Qué no se vende?» avisa cuando la tienda es muy nueva para saberlo.
* Informes más rápidos con el guardado antiguo de pedidos.
