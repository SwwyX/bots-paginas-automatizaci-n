=== Lynoiz Bots ===
Contributors: lynoiz
Tags: woocommerce, chatbot, stock, agenda, carrito abandonado
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.3.3
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Avisos, bots y automatizaciones para el negocio, con su propio nombre y colores.

== Description ==

* Avisa al dueño de pedidos, stock bajo, agotados y productos que volvieron.
* El dueño pregunta por sus ventas y cambia precios o stock escribiendo, con confirmación y deshacer.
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

= 0.3.3 =
* «¿Qué no se vende?» avisa cuando la tienda es muy nueva para saberlo.
* Informes más rápidos con el guardado antiguo de pedidos.
