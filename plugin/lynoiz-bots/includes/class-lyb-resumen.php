<?php
defined('ABSPATH') || exit;

/** Resumen de ventas diario o semanal, a la hora local del negocio. */
class LYB_Resumen {
    public static function iniciar() {
        add_action('lyb_cola', [__CLASS__, 'si_toca']);
    }

    /**
     * El resumen cubre desde la hora elegida del período anterior hasta la de hoy. Si el sitio
     * estuvo sin visitas a esa hora, sale en la siguiente oportunidad, una sola vez.
     */
    public static function periodo(DateTimeImmutable $ahora, $cada, $hora) {
        $corte = $ahora->setTime($hora, 0);
        if ($corte > $ahora) {
            $corte = $corte->modify('-1 day')->setTime($hora, 0);
        }
        if ($cada === 'semanal') {
            while ($corte->format('N') !== '1') { // lunes
                $corte = $corte->modify('-1 day')->setTime($hora, 0);
            }
        }
        return [$corte->modify($cada === 'semanal' ? '-7 days' : '-1 day')->setTime($hora, 0), $corte];
    }

    public static function si_toca($cuando = null) {
        $cada = LYB_Ajustes::ver('resumen');
        if ($cada === 'no') {
            return 0;
        }
        $ahora = $cuando instanceof DateTimeImmutable ? $cuando : new DateTimeImmutable('now', wp_timezone());
        [$desde, $hasta] = self::periodo($ahora, $cada, (int) LYB_Ajustes::ver('resumen_hora'));
        if ($hasta->getTimestamp() <= (int) get_option('lyb_stock_base')) {
            return 0; // el corte es anterior a la instalación
        }
        $evento = "resumen-$cada-" . $hasta->format('Y-m-d');
        if (get_option('lyb_ultimo_resumen') === $evento) {
            return 0;
        }
        $v = LYB_Informes::ventas($desde->getTimestamp(), $hasta->getTimestamp());
        if (!$v['cuadra'] && $ahora->getTimestamp() - $hasta->getTimestamp() < 6 * HOUR_IN_SECONDS) {
            return 0; // se intenta de nuevo en la próxima pasada, antes que mandar un número dudoso
        }
        $n = self::poner($evento, $cada, $desde, $hasta, $v);
        update_option('lyb_ultimo_resumen', $evento, false);
        return $n;
    }

    private static function poner($evento, $cada, $desde, $hasta, $v) {
        $total = LYB_Informes::plata($v['total']);
        $titulo = ($cada === 'semanal' ? 'Resumen de la semana' : 'Resumen del día') . ": $total";
        if (!$v['cuadra']) {
            $titulo = 'Resumen de ventas: no pude confirmar los números';
            return LYB_Avisos::dueno('resumen', $evento, $titulo, '<h2>' . esc_html($titulo) . '</h2><p>Lo conté de dos maneras y no dio lo mismo, así que prefiero no mostrarte un total. Revisa el informe de WooCommerce y avísale a quien mantiene tu página.</p>', $titulo . "\nRevisa el informe de WooCommerce y avísale a quien mantiene tu página.");
        }
        $lineas = ['Del ' . $desde->format('d/m H:i') . ' al ' . $hasta->format('d/m H:i')];
        $lineas[] = $v['pedidos'] ? "Pedidos: {$v['pedidos']}. Promedio por pedido: " . LYB_Informes::plata($v['total'] / $v['pedidos']) : 'No hubo ventas en este período.';
        if ($canal = LYB_Informes::por_canal($v)) {
            $lineas[] = $canal;
        }
        $lineas = array_merge($lineas, LYB_Bot_Dueno::ojos($v));
        $listas = [];
        foreach (array_slice($v['productos'], 0, 5) as $p) {
            $listas['Lo más vendido'][] = "{$p['cantidad']} × {$p['nombre']}";
        }
        foreach (['agotado' => 'Agotado', 'poco' => 'Se está acabando'] as $estado => $nombre) {
            foreach (LYB_Informes::stock($estado, 10) as $p) {
                $listas[$nombre][] = $p['nombre'] . ($estado === 'poco' ? " (quedan {$p['quedan']})" : '');
            }
        }
        foreach (LYB_Temas::mas($cada === 'semanal' ? 7 : 1, 5) as $x) {
            $listas['Lo que más preguntaron en el chat'][] = $x['nombre'] . ' (' . $x['veces'] . ')';
        }
        $html = '<h2 style="margin:0 0 12px">' . esc_html($titulo) . '</h2><p>' . implode('<br>', array_map('esc_html', $lineas)) . '</p>';
        $corto = $titulo . "\n" . implode("\n", $lineas);
        foreach ($listas as $nombre => $items) {
            $html .= '<h3>' . esc_html($nombre) . '</h3><ul><li>' . implode('</li><li>', array_map('esc_html', $items)) . '</li></ul>';
            $corto .= "\n\n$nombre\n" . implode("\n", $items);
        }
        return LYB_Avisos::dueno('resumen', $evento, $titulo, $html, $corto);
    }
}
