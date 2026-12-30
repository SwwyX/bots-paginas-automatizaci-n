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
| Aviso: pedido nuevo | simulado | 19 de 19 | 0 |
| Resumen de ventas | simulado | 19 de 19 | 0 |
| Aviso: se está acabando | simulado | 19 de 19 | 0 |
| Aviso: agotado | simulado | 18 de 18 | 0 |
| Aviso: volvió a tener stock | simulado | 16 de 16 | 0 |
| Bot clientes: encuentra el producto | simulado | 19 de 19 | 0 |
| Bot clientes: precio y stock reales | simulado | 19 de 19 | 0 |
| Bot clientes: no inventa | simulado | 24 de 24 | 0 |
| Bot clientes: dudas y derivación | simulado | 23 de 23 | 0 |
| Bot clientes: aviso de interesado al dueño | simulado | 19 de 19 | 0 |
| Bot dueño: quién puede ver | simulado | 17 de 17 | 0 |
| Bot dueño: no modifica nada | simulado | 17 de 17 | 0 |
| Bot dueño: qué falta y qué se acaba | simulado | 16 de 16 | 0 |
| Bot dueño: ventas y más vendido | simulado | 19 de 19 | 0 |
| Compra por la web de punta a punta | simulado | 16 de 16 | 0 |
| WhatsApp válido | simulado | 16 de 16 | 0 |
| Ajustes por negocio | simulado | 22 de 22 | 0 |
| Claves cifradas | simulado | 20 de 20 | 0 |
| Cola de avisos sin duplicados | simulado | 18 de 18 | 0 |
| Correo por SMTP (servidor local) | simulado | 17 de 17 | 0 |
| Telegram (respuestas simuladas) | simulado | 17 de 17 | 0 |
| Widget en navegador real | simulado | 21 de 21 | 0 |

Total: 510 de 510.

## Fallas abiertas

Ninguna.

## Lo que falta

- Con cuentas reales: correo al dueño, Telegram, Google Calendar, compra final, carro abandonado y respaldo. **Nada de esto se ha probado aún con una cuenta real.**
- Por construir: bot del dueño, bot de clientes, agenda, carro abandonado, respaldo, caja y prueba de tres sitios a la vez.
