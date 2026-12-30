# Estado de las pruebas

Este archivo lo escribe `python3 tests/estado.py`. No se edita a mano.

**Simulado**: corre en un WordPress real dentro del taller, pero sin cuentas de verdad. **Real**: probado con una cuenta o servicio verdadero.

| Función | Tipo | Pasó | Falló |
|---|---|---|---|
| Agenda: horario y horas libres | simulado | 25 de 25 | 0 |
| Agenda: reservar sin choques | simulado | 18 de 18 | 0 |
| Agenda: cancelar y recordar | simulado | 19 de 19 | 0 |
| Google Calendar (simulado) | simulado | 20 de 20 | 0 |
| Agenda: página, bot y panel | simulado | 17 de 17 | 0 |
| Aviso: pedido nuevo (guardado antiguo) | simulado | 19 de 19 | 0 |
| Aviso: pedido nuevo | simulado | 19 de 19 | 0 |
| Resumen de ventas (guardado antiguo) | simulado | 19 de 19 | 0 |
| Resumen de ventas | simulado | 19 de 19 | 0 |
| Aviso: se está acabando (guardado antiguo) | simulado | 19 de 19 | 0 |
| Aviso: agotado (guardado antiguo) | simulado | 18 de 18 | 0 |
| Aviso: volvió a tener stock (guardado antiguo) | simulado | 16 de 16 | 0 |
| Aviso: se está acabando | simulado | 19 de 19 | 0 |
| Aviso: agotado | simulado | 18 de 18 | 0 |
| Aviso: volvió a tener stock | simulado | 16 de 16 | 0 |
| Bot clientes: encuentra el producto | simulado | 24 de 24 | 0 |
| Bot clientes: precio y stock reales | simulado | 19 de 19 | 0 |
| Bot clientes: no inventa | simulado | 24 de 24 | 0 |
| Bot clientes: dudas y derivación | simulado | 27 de 27 | 0 |
| Bot clientes: aviso de interesado al dueño | simulado | 19 de 19 | 0 |
| Bot dueño: quién puede ver (guardado antiguo) | simulado | 17 de 17 | 0 |
| Bot dueño: no modifica nada (guardado antiguo) | simulado | 18 de 18 | 0 |
| Bot dueño: qué falta y qué se acaba (guardado antiguo) | simulado | 16 de 16 | 0 |
| Bot dueño: ventas y más vendido (guardado antiguo) | simulado | 19 de 19 | 0 |
| Bot dueño: quién puede ver | simulado | 17 de 17 | 0 |
| Bot dueño: no modifica nada | simulado | 18 de 18 | 0 |
| Bot dueño: qué falta y qué se acaba | simulado | 16 de 16 | 0 |
| Bot dueño: ventas y más vendido | simulado | 19 de 19 | 0 |
| Caja: el mismo stock que la web (guardado antiguo) | simulado | 37 de 37 | 0 |
| Caja: avisos e informes (guardado antiguo) | simulado | 15 de 15 | 0 |
| Caja: el mismo stock que la web | simulado | 37 de 37 | 0 |
| Caja: avisos e informes | simulado | 15 de 15 | 0 |
| Carro abandonado: a quién se guarda (guardado antiguo) | simulado | 16 de 16 | 0 |
| Carro abandonado: cuándo se escribe (guardado antiguo) | simulado | 20 de 20 | 0 |
| Carro abandonado: retomar, baja y recuperados (guardado antiguo) | simulado | 17 de 17 | 0 |
| Carro abandonado: página de pago (guardado antiguo) | simulado | 16 de 16 | 0 |
| Carro abandonado: a quién se guarda | simulado | 16 de 16 | 0 |
| Carro abandonado: cuándo se escribe | simulado | 20 de 20 | 0 |
| Carro abandonado: retomar, baja y recuperados | simulado | 17 de 17 | 0 |
| Carro abandonado: página de pago | simulado | 16 de 16 | 0 |
| Compra por la web de punta a punta (guardado antiguo) | simulado | 16 de 16 | 0 |
| Compra por la web de punta a punta | simulado | 16 de 16 | 0 |
| Tienda grande: 5.000 productos y 10.000 pedidos | simulado | 27 de 28 | 1 |
| Instalación desde cero: express | simulado | 25 de 25 | 0 |
| Instalación desde cero: pyme | simulado | 30 de 30 | 0 |
| Instalación desde cero: tienda | simulado | 32 de 32 | 0 |
| WhatsApp válido | simulado | 16 de 16 | 0 |
| Ajustes por negocio | simulado | 22 de 22 | 0 |
| Claves cifradas | simulado | 20 de 20 | 0 |
| Cola de avisos sin duplicados | simulado | 18 de 18 | 0 |
| Correo por SMTP (servidor local) | simulado | 17 de 17 | 0 |
| Telegram (respuestas simuladas) | simulado | 17 de 17 | 0 |
| Privacidad: ver y borrar datos | simulado | 17 de 17 | 0 |
| Respaldo: detecta si hay problema | simulado | 17 de 17 | 0 |
| Respaldo: avisos al dueño | simulado | 17 de 17 | 0 |
| Recuperación completa | simulado | 19 de 19 | 0 |
| Widget en navegador real | simulado | 21 de 21 | 0 |

Total: 1123 de 1124.

## Fallas abiertas

- Tienda grande: 5.000 productos y 10.000 pedidos, «tipeo en una palabra y la otra bien: «blanza verde»»: Cafetera verde modelo 2

## Lo que falta

**Con cuentas reales no se ha probado nada todavía:**

- Correo por Brevo a una bandeja verdadera.
- Google Calendar con un calendario verdadero.
- Telegram.
- Copia guardada en Google Drive. Sí se probó respaldar, dañar y restaurar en el taller, con la copia guardada en el mismo servidor.
- Compra final, poco stock y carro abandonado, con los correos del dueño y del comprador.
- Instalación en un hosting de verdad.

**No se pudo revisar en el taller:**

- La pantalla de la caja WCPOS, porque carga desde internet y el taller no tiene acceso. Se probaron las ventas por su conexión versión 1. Su aplicación nueva usa también la versión 2, que falta probar.
- PHP 7.4 a 8.2. Todo corrió en PHP 8.3.
- Una venta en la web y otra en la caja por la última unidad en el mismo instante. Entre cajas sí se probó.
- Restaurar en un hosting nuevo y vacío.
