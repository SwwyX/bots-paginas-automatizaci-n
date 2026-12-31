<?php
defined('ABSPATH') || exit;

/** Descarga de pedidos para Excel, con el estado de este momento. */
class LYB_Exportar {
    const TITULOS = ['Pedido', 'Fecha', 'Estado', 'Cliente', 'Correo', 'Teléfono', 'Productos', 'Total', 'Devuelto', 'Pago', 'Envío', 'Dirección', 'Nota del cliente', 'Dónde', 'Fecha de pago', 'Total menos devuelto'];
    const PERIODOS = ['7' => 'Últimos 7 días', '30' => 'Últimos 30 días', '365' => 'Últimos 12 meses', '0' => 'Todos'];

    public static function iniciar() {
        add_action('admin_post_lyb_pedidos', [__CLASS__, 'descargar']);
    }

    public static function formulario() {
        echo '<form class="lyb-excel" method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="lyb_pedidos">';
        wp_nonce_field('lyb_pedidos');
        echo '<label for="lyb-periodo"><span class="dashicons dashicons-media-spreadsheet" aria-hidden="true"></span>Descargar mis pedidos en Excel</label><select id="lyb-periodo" name="dias">';
        foreach (self::PERIODOS as $k => $t) {
            echo '<option value="' . esc_attr($k) . '"' . selected((string) $k, '30', false) . '>' . esc_html($t) . '</option>';
        }
        echo '</select><button>Descargar</button><p>El archivo lleva datos de tus clientes. Guárdalo solo tú.</p></form>';
    }

    public static function descargar() {
        if (!LYB_Bot_Dueno::puede()) {
            wp_die('No tienes permiso para esto.', '', ['response' => 403]);
        }
        check_admin_referer('lyb_pedidos');
        $dias = sanitize_key(wp_unslash($_POST['dias'] ?? '30'));
        $archivo = self::armar(isset(self::PERIODOS[$dias]) ? (int) $dias : 30);
        if (!$archivo) {
            wp_die('No pude armar el archivo. Puede faltar espacio en el hosting.', '', ['response' => 500]);
        }
        // El archivo lleva datos de clientes: se borra aunque la descarga se corte a la mitad.
        ignore_user_abort(true);
        register_shutdown_function(function () use ($archivo) {
            if (is_file($archivo)) {
                wp_delete_file($archivo);
            }
        });
        while (ob_get_level()) {
            ob_end_clean();
        }
        nocache_headers();
        $xlsx = substr($archivo, -5) === '.xlsx';
        header('Content-Type: ' . ($xlsx ? 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' : 'text/csv; charset=utf-8'));
        header('Content-Disposition: attachment; filename="pedidos-' . wp_date('Y-m-d') . ($xlsx ? '.xlsx' : '.csv') . '"');
        header('X-Content-Type-Options: nosniff');
        header('Content-Length: ' . filesize($archivo));
        readfile($archivo);
        exit;
    }

    /** Escribe de a poco en disco, así una tienda con miles de pedidos no llena la memoria. @return string|null ruta */
    public static function armar($dias, $con_zip = null) {
        require_once ABSPATH . 'wp-admin/includes/file.php';
        wc_set_time_limit(0);
        $con_zip = $con_zip ?? class_exists('ZipArchive');
        $hoja = wp_tempnam('lyb-pedidos');
        $f = $hoja ? fopen($hoja, 'w') : false;
        if (!$f) {
            return null;
        }
        fwrite($f, $con_zip ? '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews><cols><col min="1" max="1" width="10" customWidth="1"/><col min="2" max="6" width="20" customWidth="1"/><col min="7" max="7" width="45" customWidth="1"/><col min="8" max="9" width="12" customWidth="1"/><col min="10" max="15" width="22" customWidth="1"/></cols><sheetData>' : "\xEF\xBB\xBF");
        $poner = function ($fila, $titulo = false) use ($f, $con_zip) {
            fwrite($f, $con_zip ? self::fila_xml($fila, $titulo) : self::fila_csv($fila));
        };
        $poner(self::TITULOS, true);
        // Se avanza por ID: si entra un pedido durante la descarga, ninguno se repite ni se salta.
        $ids = wc_get_orders(['type' => 'shop_order', 'status' => array_diff(array_keys(wc_get_order_statuses()), ['wc-checkout-draft']), 'limit' => -1, 'return' => 'ids', 'orderby' => 'date', 'order' => 'DESC']
            + ($dias ? ['date_created' => '>=' . (new DateTimeImmutable('today', wp_timezone()))->modify('-' . ($dias - 1) . ' days')->setTime(0, 0)->getTimestamp()] : []));
        foreach (array_chunk($ids, 200) as $tanda) {
            // De a 200 juntos: con miles de pedidos, abrirlos uno por uno se demora varias veces más.
            $ps = [];
            foreach (wc_get_orders(['type' => 'shop_order', 'status' => 'any', 'post__in' => $tanda, 'limit' => 200]) as $p) {
                $ps[$p->get_id()] = $p;
            }
            foreach ($tanda as $id) {
                if ($p = $ps[$id] ?? wc_get_order($id)) {
                    $poner(self::datos($p));
                }
            }
            wp_cache_flush_runtime();
        }
        $bien = (!$con_zip || fwrite($f, '</sheetData></worksheet>')) && fclose($f);
        $sale = $hoja . ($con_zip ? '.xlsx' : '.csv');
        $bien = $bien && ($con_zip ? self::comprimir($hoja, $sale) : copy($hoja, $sale));
        unlink($hoja);
        return $bien ? $sale : null;
    }

    private static function datos($p) {
        $t = function ($v) { return trim(html_entity_decode(wp_strip_all_tags(str_replace('<br/>', ', ', (string) $v)), ENT_QUOTES, 'UTF-8')); };
        $items = [];
        foreach ($p->get_items() as $i) {
            $items[] = $i->get_quantity() . ' × ' . $t($i->get_name());
        }
        return [(string) $p->get_order_number(), $p->get_date_created(), wc_get_order_status_name($p->get_status()), $t($p->get_formatted_billing_full_name()), $t($p->get_billing_email()), $t($p->get_billing_phone()),
            implode(', ', $items), (float) $p->get_total(), (float) $p->get_total_refunded(), $t($p->get_payment_method_title()), $t($p->get_shipping_method()),
            $t($p->get_formatted_shipping_address() ?: $p->get_formatted_billing_address()), $t($p->get_customer_note()), LYB_Pedidos::de_caja($p) ? 'Local' : 'Web', $p->get_date_paid() ?: '', (float) $p->get_total() - (float) $p->get_total_refunded()];
    }

    /** Todo texto va marcado como texto (inlineStr): Excel nunca lo ejecuta como fórmula. */
    private static function fila_xml($fila, $titulo) {
        $x = '<row>';
        foreach ($fila as $v) {
            if ($v instanceof DateTimeInterface) {
                $x .= '<c s="2"><v>' . round(25569 + ($v->getTimestamp() + $v->getOffset()) / DAY_IN_SECONDS, 6) . '</v></c>';
            } elseif (is_float($v)) {
                $x .= '<c><v>' . rtrim(rtrim(number_format($v, 4, '.', ''), '0'), '.') . '</v></c>';
            } else {
                $v = preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', mb_substr(wp_check_invalid_utf8((string) $v, true), 0, 32000));
                $x .= '<c t="inlineStr"' . ($titulo ? ' s="1"' : '') . '><is><t xml:space="preserve">' . htmlspecialchars((string) $v, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</t></is></c>';
            }
        }
        return "$x</row>";
    }

    /** Para hostings sin la extensión zip. Un apóstrofo delante evita que Excel lo tome como fórmula. */
    private static function fila_csv($fila) {
        return implode(';', array_map(function ($v) {
            $v = $v instanceof DateTimeInterface ? $v->format('Y-m-d H:i') : (is_float($v) ? (string) $v : preg_replace('/^(?=\s*[=+\-@\t\r|])/u', "'", (string) $v));
            return '"' . str_replace('"', '""', $v) . '"';
        }, $fila)) . "\r\n";
    }

    private static function comprimir($hoja, $sale) {
        $z = new ZipArchive();
        if ($z->open($sale, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            return false;
        }
        $c = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
        $doc = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
        $main = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
        $rel = 'http://schemas.openxmlformats.org/package/2006/relationships';
        $tipo = 'application/vnd.openxmlformats-officedocument.spreadsheetml';
        $z->addFromString('[Content_Types].xml', "$c<Types xmlns=\"http://schemas.openxmlformats.org/package/2006/content-types\"><Default Extension=\"rels\" ContentType=\"application/vnd.openxmlformats-package.relationships+xml\"/><Default Extension=\"xml\" ContentType=\"application/xml\"/><Override PartName=\"/xl/workbook.xml\" ContentType=\"$tipo.sheet.main+xml\"/><Override PartName=\"/xl/worksheets/sheet1.xml\" ContentType=\"$tipo.worksheet+xml\"/><Override PartName=\"/xl/styles.xml\" ContentType=\"$tipo.styles+xml\"/></Types>");
        $z->addFromString('_rels/.rels', "$c<Relationships xmlns=\"$rel\"><Relationship Id=\"rId1\" Type=\"$doc/officeDocument\" Target=\"xl/workbook.xml\"/></Relationships>");
        $z->addFromString('xl/workbook.xml', "$c<workbook xmlns=\"$main\" xmlns:r=\"$doc\"><sheets><sheet name=\"Pedidos\" sheetId=\"1\" r:id=\"rId1\"/></sheets></workbook>");
        $z->addFromString('xl/_rels/workbook.xml.rels', "$c<Relationships xmlns=\"$rel\"><Relationship Id=\"rId1\" Type=\"$doc/worksheet\" Target=\"worksheets/sheet1.xml\"/><Relationship Id=\"rId2\" Type=\"$doc/styles\" Target=\"styles.xml\"/></Relationships>");
        $z->addFromString('xl/styles.xml', "$c<styleSheet xmlns=\"$main\"><numFmts count=\"1\"><numFmt numFmtId=\"164\" formatCode=\"dd/mm/yyyy hh:mm\"/></numFmts><fonts count=\"2\"><font><sz val=\"11\"/><name val=\"Calibri\"/></font><font><b/><sz val=\"11\"/><name val=\"Calibri\"/></font></fonts><fills count=\"2\"><fill><patternFill patternType=\"none\"/></fill><fill><patternFill patternType=\"gray125\"/></fill></fills><borders count=\"1\"><border/></borders><cellStyleXfs count=\"1\"><xf numFmtId=\"0\" fontId=\"0\" fillId=\"0\" borderId=\"0\"/></cellStyleXfs><cellXfs count=\"3\"><xf numFmtId=\"0\" fontId=\"0\" fillId=\"0\" borderId=\"0\" xfId=\"0\"/><xf numFmtId=\"0\" fontId=\"1\" fillId=\"0\" borderId=\"0\" xfId=\"0\" applyFont=\"1\"/><xf numFmtId=\"164\" fontId=\"0\" fillId=\"0\" borderId=\"0\" xfId=\"0\" applyNumberFormat=\"1\"/></cellXfs></styleSheet>");
        return $z->addFile($hoja, 'xl/worksheets/sheet1.xml') && $z->close();
    }
}
