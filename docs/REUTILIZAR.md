# Reutilizar en otra página

El plugin es uno solo para todos los negocios. Lo que cambia es la configuración, así que para una página nueva no se programa nada.

## Página nueva

1. Descarga [`dist/lynoiz-bots.zip`](../dist/lynoiz-bots.zip) con el botón **Download raw file**. No lo descomprimas.
2. Instálalo siguiendo [INSTALAR.md](INSTALAR.md) hasta activarlo.
3. En **Asistente → Ajustes y avisos**, baja hasta **Reutilizar en otra página**, elige la base más parecida y aprieta **Usar esta base**.
4. Arriba, llena nombre, colores, WhatsApp, correo, horario, dirección y servicios.
5. La base trae preguntas frecuentes sin respuesta. Responde las que correspondan y borra las demás. Mientras estén en blanco, el bot no las usa: así nunca promete algo que el negocio no dijo.
6. Sigue con el resto de INSTALAR.md: correo, avisos y prueba final.

| Base | Para quién | Qué deja listo |
|---|---|---|
| Landing o Express | Servicios que se cotizan por WhatsApp | Bot y respaldo diario |
| Pyme con agenda de horas | Peluquería, clínica, taller, clases | Lo anterior y reserva de horas |
| Tienda WooCommerce | Vende solo por la web | Avisos de pedido y stock, carro abandonado, lista por WhatsApp, resumen diario |
| Tienda WooCommerce con local | Vende en la web y en el local | Lo anterior, y avisa también las ventas del local |
| Tienda de 1.000 productos o más | Catálogo grande | Igual que la tienda, pero sin correos de «se está acabando» ni de «volvió», para no llenar el correo gratis. Esos productos se ven en **Asistente** |

## Página muy parecida a otra que ya hiciste

1. En la página que ya está lista: **Descargar la configuración de esta página**.
2. En la nueva: **Cargar la de otra página** y elige ese archivo.
3. Llena los datos del negocio y revisa saludo, servicios, precios, horario, días cerrados y preguntas, porque vienen de la otra.
4. Configura el correo de esta página. La salida del correo nunca se copia ni se cambia al cargar un archivo.

El archivo no lleva los campos de nombre, WhatsApp, correos, dirección, servidor de correo, cuentas ni claves. Sí lleva saludo, servicios, horario, días cerrados y preguntas, tal como están escritos: si ahí pusiste un nombre o un teléfono, también sale. Léelo antes de compartirlo, y carga solo archivos que hiciste tú, porque el bot dirá lo que traigan. Conviene guardarlo fuera de GitHub si nombra a un cliente.

## Crear una base nueva

Copia un archivo de [`plugin/lynoiz-bots/bases`](../plugin/lynoiz-bots/bases), cámbiale nombre, detalle y ajustes, y corre `./empaquetar.sh`. Aparece sola en la lista. Los nombres de los ajustes están en `base()`, dentro de `includes/class-lyb-ajustes.php`.

## Qué hay en este repositorio

| Carpeta | Qué es |
|---|---|
| `plugin/lynoiz-bots` | El plugin completo |
| `plugin/lynoiz-bots/bases` | Las configuraciones listas |
| `dist/lynoiz-bots.zip` | El archivo para instalar |
| `docs` | Guías de instalación, estado de las pruebas y tamaños |
| `tests/lab` | Crea un WordPress de prueba y la tienda de café de ejemplo |
| `tests/masa` | Crea tiendas enormes con datos inventados. Los datos no se guardan aquí: con el mismo número de partida salen siempre iguales |
| `tests/casos` | Las pruebas de cada función |
