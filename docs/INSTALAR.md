# Instalar en la página de un cliente

Las claves se escriben solo en la página del cliente. Nunca en un chat ni en GitHub.

## 1. Instalar

1. Entra a `tupagina.cl/wp-admin`.
2. **Plugins → Añadir nuevo → Subir plugin**, elige `lynoiz-bots.zip`, **Instalar** y **Activar**.
3. Abre **Asistente → Ajustes y avisos**. Al final, en **Reutilizar en otra página**, elige la base que más se parece y aprieta **Usar esta base**. Después llena nombre, color, WhatsApp, correo del dueño, horario y dirección. Responde o borra las preguntas frecuentes que vienen en blanco: el bot no las usa hasta que tengan respuesta. **Guardar cambios**.
4. En **Ajustes → Generales → Zona horaria** elige **Santiago** (la ciudad, no «UTC-4»). De eso dependen la agenda y las ventas del día.
5. Si es tienda, WooCommerce tiene que estar instalado y activo.
6. Si la tienda recibe transferencias: **WooCommerce → Ajustes → Pagos → Transferencia bancaria** y agrega los datos de la cuenta. Sin eso, el correo del pedido llega al comprador sin decirle dónde pagar.
7. Pon los productos en categorías con nombres que usaría un cliente («Café», «Tazas»). Cuando alguien escribe «café», el bot muestra lo que está en esa categoría.

## 2. Correo (Brevo, plan gratis)

Sin esto los correos salen por el hosting y suelen caer en spam. Algunos hosting gratis no envían ninguno: en **Últimos avisos** se ven «En espera» y salen solos cuando el correo queda bien configurado.

1. Crea una cuenta en brevo.com. El plan gratis tiene un tope de correos al día (300 la última vez que lo vimos; confírmalo al registrarte).
2. En **Remitentes y dominios**, agrega el correo del negocio y confírmalo. Lo ideal es validar también el dominio.
3. En **SMTP y API → SMTP**, crea una clave SMTP.
4. En la página: Envío = **Cuenta propia**, Servidor = `smtp-relay.brevo.com`, Puerto = `587`, y copia el usuario y la clave que muestra Brevo. En remitente va el correo que confirmaste.
5. Guarda y aprieta **Enviar aviso de prueba**. Tiene que decir «Enviado» y llegar a tu bandeja.

## 3. Google Calendar (gratis)

1. Entra a console.cloud.google.com con el Gmail del negocio y crea un proyecto. No hace falta poner tarjeta.
2. Busca **Google Calendar API** y aprieta **Habilitar**.
3. **IAM y administración → Cuentas de servicio → Crear**. Ponle un nombre y termina, sin dar permisos.
4. Abre la cuenta creada, **Claves → Agregar clave → Crear clave nueva → JSON**. Se descarga un archivo.
5. Abre el archivo con el Bloc de notas, copia todo y pégalo en **Clave de Google**. Guarda. Después borra el archivo.
6. La página te mostrará un correo que termina en `iam.gserviceaccount.com`. En calendar.google.com, abre **Configuración** de tu calendario, **Compartir con determinadas personas**, agrega ese correo con permiso para **hacer cambios en eventos**.
7. En **ID del calendario** va normalmente el mismo Gmail. Guarda y aprieta **Probar Google Calendar**.

### Planilla de pedidos (opcional, solo tiendas)

No hace falta: los pedidos están en WooCommerce y se descargan en Excel desde **Asistente**. Úsala solo si quieres una copia en Google Sheets, con la misma cuenta de Google.

1. En el mismo proyecto de Google Cloud, busca **Google Sheets API** y aprieta **Habilitar**.
2. En sheets.google.com crea una planilla vacía. Aprieta **Compartir** y agrega el correo que termina en `iam.gserviceaccount.com`, como **Editor**.
3. Copia la dirección de la planilla y pégala en **Planilla de pedidos**. Guarda y aprieta **Probar planilla**.

Cada pedido nuevo se anota en una fila. Si después cambia de estado, la fila no se actualiza: el estado al día está en WooCommerce. La planilla lleva datos de tus clientes, así que compártela solo con quien corresponda.

## 4. Telegram (opcional, gratis)

1. En Telegram, busca **@BotFather**, escribe `/newbot` y sigue los pasos. Te da una clave: pégala en **Clave del bot**.
2. Abre tu bot nuevo y escríbele «hola».
3. Para saber tu número de chat, abre en el navegador `https://api.telegram.org/bot` seguido de tu clave y `/getUpdates`. Es el número que sale después de `"chat":{"id":`.

## Lo que el dueño puede hacer desde Asistente (solo tiendas)

- **Anotar una venta del local:** «vendí 5 cafés» o «vendí 2 filtros y 1 prensa en efectivo». Muestra el total y, al apretar **Sí, anotar venta**, baja el stock de la página. Más detalles en la sección 6.
- **Preguntar:** «stock del Colombia», «cuánto vendí el lunes», «cuántos Colombia vendí ayer», «ventas de marzo», «qué se está acabando». Si no entiende toda la pregunta, lo dice y no da un número.
- **Revisar un número:** cada respuesta dice desde cuándo y hasta cuándo contó, y qué incluye. Cada total se cuenta de dos maneras; si no coinciden, no se muestra.
- **Cambiar precio o stock escribiendo:** «sube el café Colombia a 6.490», «baja los filtros un 10%», «llegaron 10 filtros», «se quebró 1 prensa», «stock de la prensa en 5». Muestra el antes y el después, y no cambia nada hasta apretar **Sí, cambiar**. Se puede deshacer en **Cambios hechos aquí**. Las ofertas se cambian dentro del producto.
- **Descargar los pedidos en Excel**, con el estado de ese momento.
- **Ver lo que más preguntan** en el chat. Solo cuenta temas: no guarda lo que escriben ni quién fue.

**Costos y ganancia.** En Asistente → Costos y ganancia se anota cuánto cuesta cada producto. Cada venta guarda el costo de ese momento, así que si sube después, las ventas viejas no cambian. Si WooCommerce ya lleva sus propios costos, se usan esos.

**Vender en el local.** Se tocan los productos, se elige cómo pagó y se confirma. Aparecen los 9 más vendidos con stock. El resto se escribe: «vendí 2 filtros».

**Aspecto.** Arriba a la derecha se elige el color (morado, azul, celeste, rosado, naranjo o verde) y si va claro, oscuro o neón. Cada persona del equipo tiene el suyo. El color del chat que ven los clientes es aparte: está en Ajustes → Tu negocio.

### Qué no hace, y hay que decírselo al cliente

- La ganancia es lo vendido menos el costo de los productos. No resta arriendo, sueldos, envíos ni comisiones de pago. Un producto sin costo anotado queda fuera de la cuenta, y lo dice.
- Solo sabe lo que está en la página. Lo que se vendió y nadie anotó no aparece.
- «¿Para cuántos días me queda?» es una cuenta con lo vendido en 30 días, no una predicción.
- No reemplaza la contabilidad, la boleta ni el informe para impuestos.

**Antes de entregar una tienda:** compara «ventas del mes pasado» con el informe de WooCommerce. Los dos cuentan la venta el día en que se pagó. En pagos contra entrega y pedidos hechos a mano, el bot usa la fecha del pedido. Las devoluciones pueden calzar en días distintos: WooCommerce puede restarlas el día en que se hicieron, y el bot las resta el día de la venta.

## Comentarios en Google (opcional, solo tiendas)

1. Entra al perfil de empresa del negocio en Google y busca **Pedir opiniones**. Copia ese enlace.
2. Pégalo en **Asistente → Ajustes y avisos → Enlace para comentar en Google** y guarda.

Cada comprador recibe un solo correo, 3 días después de que marques su pedido como completado, y no se le vuelve a pedir en 6 meses. Se le pide a todos por igual y sin ofrecer nada a cambio, porque Google no permite premiar comentarios.

## 5. Respaldo (UpdraftPlus, gratis)

1. **Plugins → Añadir nuevo**, busca **UpdraftPlus**, instala y activa.
2. En nuestros ajustes elige **Todos los días**, o **Datos cada 4 horas** si es tienda. Guarda y aprieta **Programar copias**.
3. En UpdraftPlus, **Ajustes**, elige **Google Drive** y autoriza la cuenta. Sin esto las copias quedan en el mismo hosting y se pierden con él.
4. Aprieta **Respaldar ahora** y revisa en **Asistente → ¿Mi sitio está respaldado?**

**Para recuperar:** UpdraftPlus → **Copias existentes → Restaurar**, marca todo y sigue. Se pierde lo que entró después de esa copia.

## 6. Caja

**Con el bot (ya viene, no se instala nada).** Cada vez que se vende algo en el local, se escribe en **Asistente**: «vendí 5 cafés». Baja el stock de la página y, si llega a 0, queda agotado. La venta aparece en los informes, separada de las de la web.

- Si hay varios productos parecidos, pregunta cuál. No deja vender más de lo que hay.
- Usa el precio de la tienda. Una rebaja hecha a mano no se puede anotar.
- Si se equivocan, se anula en **Cambios hechos aquí** y las unidades vuelven.
- Una venta que nadie escribe no se descuenta: la página no puede enterarse sola.
- Cada persona que venda necesita su propia cuenta: **Usuarios → Añadir nuevo**, perfil **Vendedor del local**. Al entrar ve solo la pantalla para vender y sus ventas del día. No ve costos, ganancia, pedidos ni ajustes, no cambia precios, y puede anular una venta suya durante 10 minutos.
- El perfil **Gestor de la tienda** es para un encargado de confianza: ve casi todo lo del dueño, incluidos los costos y la ganancia. Si un vendedor ya tenía ese perfil, cámbiaselo.
- No reemplaza la boleta: esa se emite como siempre.

**Con WCPOS (opcional, gratis).** Sirve si prefieren una pantalla de caja con los productos para tocar.

1. Instala **WCPOS** desde **Plugins → Añadir nuevo** y ábrelo en `tupagina.cl/pos`. La página necesita `https`.
2. En nuestros ajustes aprieta **Impedir ventas sin stock**. WCPOS trae esa opción apagada.

Se paga aparte (WCPOS Pro) solo si se necesitan lectores de tarjeta conectados, devoluciones desde la caja o más de una caja.

## 7. Que los avisos salgan a la hora

WordPress trabaja cuando alguien visita la página. Si tiene pocas visitas, un aviso puede atrasarse. En el panel del hosting (**cPanel → Tareas cron**), agrega una cada 5 minutos:

`curl -s https://tupagina.cl/wp-cron.php?doing_wp_cron >/dev/null`

## Tiendas grandes

Al instalar, el bot aprende el catálogo solo, por partes. Con 3.000 productos tarda unos segundos en el taller; en un hosting compartido puede tomar varios minutos. Los productos que agregues después, uno a uno o por archivo, los aprende igual.

En **Descargar tus pedidos**, si la tienda vende cientos de pedidos al día elige **Últimos 7 días**: el archivo de un mes completo puede superar el tiempo que da el hosting.

## Si se llena un plan gratis

Lo que se llena primero casi siempre es el correo.

| Qué se llena | Qué hace la página | Qué hacer |
| --- | --- | --- |
| Correos del día | Sigue vendiendo y guarda los pedidos. Desde el 70 % deja para mañana los recordatorios de carro, comentarios y «ya volvió». Desde el 80 % avisa al dueño, una vez al día. Si un correo es rechazado, lo reintenta por más de un día | Una vez al mes: nada. Tres días o más en un mes: primero lo gratis (avisos del dueño por Telegram, menos correos no urgentes). Si no alcanza, contratar un plan sin tope diario y poner 0 en **Correos que permite tu plan al día**. Ojo: los planes pagados cuentan por mes, y el más chico puede traer menos correos al mes que el gratis |
| Espacio en Google Drive | Las copias nuevas dejan de subir y el panel lo avisa | Guardar menos copias o usar otra cuenta. Si no alcanza, contratar más espacio |
| Hosting | La página se pone lenta o el hosting avisa | Revisar fotos y plugins. Si las visitas crecieron de verdad, subir de plan |

Lo que no se frena: la venta, el stock, la caja y el bot funcionan dentro de la página y no gastan de esos planes. El contador suma lo que envía esta página; si la misma cuenta de correo se usa en otro lado, Brevo contará más.

Las cuentas van a nombre del cliente. No pongas a varios clientes en una misma cuenta gratis: se repartirían el mismo tope.

## Páginas que no son WordPress

Pega esto antes de `</body>`, cambiando la dirección por la del WordPress que tiene el plugin:

`<script src="https://SITIO/wp-content/plugins/lynoiz-bots/assets/bot.js" data-api="https://SITIO/wp-json/lyb/v1/" defer></script>`
