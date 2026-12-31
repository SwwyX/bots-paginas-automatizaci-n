# Instalar en la página de un cliente

Las claves se escriben solo en la página del cliente. Nunca en un chat ni en GitHub.

## 1. Instalar

1. Entra a `tupagina.cl/wp-admin`.
2. **Plugins → Añadir nuevo → Subir plugin**, elige `lynoiz-bots.zip`, **Instalar** y **Activar**.
3. Abre **Asistente → Ajustes y avisos**. Llena nombre, color, WhatsApp, correo del dueño, horario y dirección. **Guardar cambios**.
4. Si es tienda, WooCommerce tiene que estar instalado y activo.

## 2. Correo (Brevo, plan gratis)

Sin esto los correos salen por el hosting y suelen caer en spam.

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

- **Cambiar precio o stock escribiendo:** «sube el café Colombia a 6.490», «baja los filtros un 10%», «llegaron 10 filtros», «stock de la prensa en 5». Muestra el antes y el después, y no cambia nada hasta apretar **Sí, cambiar**. Se puede deshacer en **Cambios hechos aquí**. Las ofertas se cambian dentro del producto.
- **Descargar los pedidos en Excel**, con el estado de ese momento.
- **Ver lo que más preguntan** en el chat. Solo cuenta temas: no guarda lo que escriben ni quién fue.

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

## 6. Caja (WCPOS, gratis)

1. Instala **WCPOS** desde **Plugins → Añadir nuevo** y ábrelo en `tupagina.cl/pos`. La página necesita `https`.
2. En nuestros ajustes aprieta **Impedir ventas sin stock**. WCPOS trae esa opción apagada.

Se paga aparte (WCPOS Pro) solo si se necesitan lectores de tarjeta conectados, devoluciones desde la caja o más de una caja.

## 7. Que los avisos salgan a la hora

WordPress trabaja cuando alguien visita la página. Si tiene pocas visitas, un aviso puede atrasarse. En el panel del hosting (**cPanel → Tareas cron**), agrega una cada 5 minutos:

`curl -s https://tupagina.cl/wp-cron.php?doing_wp_cron >/dev/null`

## Páginas que no son WordPress

Pega esto antes de `</body>`, cambiando la dirección por la del WordPress que tiene el plugin:

`<script src="https://SITIO/wp-content/plugins/lynoiz-bots/assets/bot.js" data-api="https://SITIO/wp-json/lyb/v1/" defer></script>`
