<?php
defined('ABSPATH') || exit;

/** Reservas de horas. La base propia manda y evita choques; Google Calendar se mantiene igualado. */
class LYB_Agenda {
    const POR_HORA = 20; // reservas nuevas en todo el sitio
    const POR_DIA = 60;
    const CELDA = 300; // cada reserva ocupa bloques de 5 minutos, únicos en la base
    const DIAS = ['lunes', 'martes', 'miercoles', 'jueves', 'viernes', 'sabado', 'domingo'];

    public static function iniciar() {
        add_action('lyb_cola', [__CLASS__, 'igualar_google']);
        add_action('lyb_cola', [__CLASS__, 'recordar']);
        add_filter('lyb_preguntas_dueno', function ($p) {
            return LYB_Ajustes::ver('agenda') ? ['agenda-hoy' => 'Horas de hoy', 'agenda-semana' => 'Próximos 7 días'] + $p : $p;
        }, 20);
        add_filter('lyb_respuesta_dueno', [__CLASS__, 'para_dueno'], 10, 3);
    }

    /** "lunes a viernes: 09:00-13:00, 15:00-19:00" por línea. @return array día (0 lunes) => [[min, min]] */
    public static function horario($texto) {
        $sale = [];
        foreach (preg_split('/\R/', (string) $texto) as $l) {
            if (!preg_match('/^\s*(\w+)(?:\s+a\s+(\w+))?\s*:\s*(.+)$/', strtolower(remove_accents($l)), $m)) {
                continue;
            }
            $a = array_search($m[1], self::DIAS, true);
            $b = $m[2] === '' ? $a : array_search($m[2], self::DIAS, true);
            if ($a === false || $b === false) {
                continue;
            }
            preg_match_all('/([01]?\d|2[0-3]):([0-5]\d)\s*-\s*([01]?\d|2[0-4]):([0-5]\d)/', $m[3], $t, PREG_SET_ORDER);
            $tramos = [];
            foreach ($t as $x) {
                $i = $x[1] * 60 + $x[2];
                $f = min(1440, $x[3] * 60 + $x[4]);
                if ($f > $i) {
                    $tramos[] = [$i, $f];
                }
            }
            for ($d = $a; ; $d = ($d + 1) % 7) {
                $sale[$d] = $tramos;
                if ($d === $b) {
                    break;
                }
            }
        }
        return $sale;
    }

    /** Fechas sin atención, una por línea. Las que ya están guardadas vienen como "2026-09-18 a 2026-09-21". */
    public static function cerrado($fecha) {
        foreach (preg_split('/\R/', (string) LYB_Ajustes::ver('agenda_cerrado')) as $l) {
            if (($c = self::cierre($l)) && $fecha >= $c[0] && $fecha <= $c[1]) {
                return true;
            }
        }
        return false;
    }

    /**
     * Entiende «2026-09-18», «18/09/2026», «18 de septiembre», «18 al 21 de septiembre» y rangos entre ellas, con una nota al final.
     * Sin año, es la próxima vez que llegue esa fecha. @return array|null [desde, hasta, nota]
     */
    public static function cierre($linea, $hoy = null) {
        $hoy = $hoy ?: wp_date('Y-m-d');
        $mes = 'ene(?:ro)?|feb(?:rero)?|mar(?:zo)?|abr(?:il)?|mayo?|jun(?:io)?|jul(?:io)?|ago(?:sto)?|sept?(?:iembre)?|set(?:iembre)?|oct(?:ubre)?|nov(?:iembre)?|dic(?:iembre)?';
        $f = "(?:\\d{4}[-\\/.]\\d{1,2}[-\\/.]\\d{1,2}|\\d{1,2}[-\\/.]\\d{1,2}(?:[-\\/.](?:\\d{4}|\\d\\d))?|\\d{1,2} (?:de )?(?:$mes)\\b(?:,? (?:del? )?\\d{4})?)(?!\\d)";
        $l = trim(preg_replace(['/\s+/u', '/(\d)(?:º|°|ro)(?= )/u'], [' ', '$1'], (string) $linea));
        if (!preg_match("/^(?:(?:del?|el|desde|desde el) )?($f|\\d{1,2}(?= ))(?: ?(?:al?|hasta|hasta el|-|–) ?($f))?(.*)$/iu", $l, $m)
            || preg_match('/\d|^ ?(?:al?|hasta|y|e|-|–)(?: |$)|^[^\s,;:(.-]/iu', $m[3])) {
            return null;
        }
        $leer = function ($t) use ($mes) {
            $meses = ['ene' => 1, 'feb' => 2, 'mar' => 3, 'abr' => 4, 'may' => 5, 'jun' => 6, 'jul' => 7, 'ago' => 8, 'sep' => 9, 'set' => 9, 'oct' => 10, 'nov' => 11, 'dic' => 12];
            if (preg_match('/^(\d{4})\D(\d+)\D(\d+)$/', $t, $x)) {
                return [(int) $x[1], (int) $x[2], (int) $x[3]];
            }
            if (preg_match('/^(\d+)[-\/.](\d+)(?:[-\/.](\d+))?$/', $t, $x)) {
                $a = (int) ($x[3] ?? 0);
                return [$a && $a < 100 ? 2000 + $a : $a, (int) $x[2], (int) $x[1]];
            }
            return preg_match("/^(\\d+) (?:de )?($mes)(?:\\D*(\\d{4}))?$/i", $t, $x) ? [(int) ($x[3] ?? 0), $meses[strtolower(substr($x[2], 0, 3))], (int) $x[1]] : [0, 0, (int) $t];
        };
        $una = function ($a, $x) {
            return checkdate($x[1], $x[2], $a) ? sprintf('%04d-%02d-%02d', $a, $x[1], $x[2]) : null;
        };
        $a = $leer($m[1]);
        $b = $m[2] !== '' ? $leer($m[2]) : $a;
        $a[1] = $a[1] ?: ($m[2] !== '' ? $b[1] : 0);
        if (!$a[1] || !$b[1]) {
            return null;
        }
        $este = (int) substr($hoy, 0, 4);
        if ($b[0]) {
            $hasta = $una($b[0], $b);
        } elseif ($a[0]) {
            $hasta = $una($a[0] + ([$b[1], $b[2]] < [$a[1], $a[2]] ? 1 : 0), $b);
        } else {
            $hasta = $una($este, $b);
            $hasta = $hasta !== null && $hasta >= $hoy ? $hasta : $una($este + 1, $b);
        }
        if ($hasta === null) {
            return null;
        }
        $desde = $una($a[0] ?: (int) substr($hasta, 0, 4) - ([$a[1], $a[2]] > [$b[1], $b[2]] ? 1 : 0), $a);
        return $desde !== null && $desde <= $hasta ? [$desde, $hasta, trim($m[3], ' ,;:.-')] : null;
    }

    public static function servicio($nombre) {
        foreach (self::servicios() as $s) {
            if ($s['nombre'] === $nombre) {
                return $s;
            }
        }
        return null;
    }

    /** Solo los servicios con duración se pueden agendar. */
    public static function servicios() {
        return array_values(array_filter(LYB_Ajustes::servicios(), function ($s) { return $s['minutos'] >= 5; }));
    }

    /** @return int[] horas de inicio libres ese día */
    public static function libres($servicio, $fecha, $google = true) {
        if (!preg_match('/^\d{4}-\d\d-\d\d$/', $fecha) || !($s = self::servicio($servicio)) || self::cerrado($fecha)) {
            return [];
        }
        $dia = DateTimeImmutable::createFromFormat('!Y-m-d', $fecha, wp_timezone());
        if (!$dia || $dia->format('Y-m-d') !== $fecha) {
            return [];
        }
        $primera = time() + 3600 * (int) LYB_Ajustes::ver('agenda_anticipo');
        $ultima = (new DateTimeImmutable('today', wp_timezone()))->modify('+' . (int) LYB_Ajustes::ver('agenda_dias') . ' days')->getTimestamp();
        if ($dia->getTimestamp() > $ultima) {
            return [];
        }
        $largo = $s['minutos'] * 60;
        $pausa = 60 * (int) LYB_Ajustes::ver('agenda_pausa');
        $paso = 60 * max(5, (int) LYB_Ajustes::ver('agenda_paso'));
        $c = [];
        foreach (self::horario(LYB_Ajustes::ver('agenda_horas'))[$dia->format('N') - 1] ?? [] as [$a, $b]) {
            $fin = $dia->setTime(intdiv($b, 60), $b % 60)->getTimestamp();
            for ($t = $dia->setTime(intdiv($a, 60), $a % 60)->getTimestamp(); $t + $largo <= $fin; $t += $paso) {
                if ($t >= $primera) {
                    $c[$t] = true;
                }
            }
        }
        if (!$c) {
            return [];
        }
        $tomadas = self::tomadas(min(array_keys($c)), max(array_keys($c)) + $largo + $pausa);
        $ajenas = is_array($google) ? $google : ($google && LYB_Google::conectado() ? self::google_ocupado($fecha, min(array_keys($c)), max(array_keys($c)) + $largo) : []);
        return array_values(array_filter(array_keys($c), function ($t) use ($largo, $pausa, $tomadas, $ajenas) {
            foreach (self::celdas($t, $t + $largo + $pausa) as $x) {
                if (isset($tomadas[$x])) {
                    return false;
                }
            }
            foreach ($ajenas as [$i, $f]) {
                if ($t < $f && $t + $largo > $i) {
                    return false;
                }
            }
            return true;
        }));
    }

    /** Los próximos días con horas libres, para elegir sin adivinar. A Google se le pregunta una sola vez por todo el período. */
    public static function dias($servicio, $cuantos = 10) {
        if (!self::servicio($servicio)) {
            return [];
        }
        $hoy = new DateTimeImmutable('today', wp_timezone());
        $tope = min(90, (int) LYB_Ajustes::ver('agenda_dias'));
        $google = [];
        if (LYB_Google::conectado()) {
            $google = get_transient('lyb_gocup_todo');
            if (!is_array($google)) {
                $google = LYB_Google::ocupado($hoy->getTimestamp(), $hoy->modify('+' . ($tope + 1) . ' days')->getTimestamp());
                $google = is_wp_error($google) ? [] : $google;
                set_transient('lyb_gocup_todo', $google, 60);
            }
        }
        $sale = [];
        for ($i = 0; $i <= $tope && count($sale) < $cuantos; $i++) {
            $f = $hoy->modify("+$i days")->format('Y-m-d');
            if ($h = self::libres($servicio, $f, $google)) {
                $sale[] = ['fecha' => $f, 'texto' => preg_replace('/ a las .*$/', '', self::fecha($h[0]))];
            }
        }
        return $sale;
    }

    private static function google_ocupado($fecha, $a, $b) {
        $k = 'lyb_gocup_' . $fecha;
        $v = get_transient($k);
        if (!is_array($v)) {
            $v = LYB_Google::ocupado($a - DAY_IN_SECONDS, $b + DAY_IN_SECONDS);
            $v = is_wp_error($v) ? [] : $v; // sin Google se muestran las horas propias; la reserva lo advierte al dueño
            set_transient($k, $v, 60);
        }
        return $v;
    }

    private static function celdas($a, $b) {
        return range(intdiv($a, self::CELDA), intdiv($b - 1, self::CELDA));
    }

    private static function tomadas($a, $b) {
        global $wpdb;
        return array_flip($wpdb->get_col($wpdb->prepare('SELECT celda FROM ' . LYB_BD::tabla('celdas') . ' WHERE celda BETWEEN %d AND %d', intdiv($a, self::CELDA), intdiv($b, self::CELDA))));
    }

    /** Toma los bloques de una sola vez. Si dos personas eligen la misma hora, la base deja pasar a una. */
    private static function ocupar($reserva, $a, $b) {
        global $wpdb;
        $v = [];
        foreach (self::celdas($a, $b) as $c) {
            $v[] = "($c," . (int) $reserva . ')';
        }
        $antes = $wpdb->suppress_errors(true);
        $ok = $wpdb->query('INSERT INTO ' . LYB_BD::tabla('celdas') . ' (celda,reserva) VALUES ' . implode(',', $v));
        $wpdb->suppress_errors($antes);
        return $ok === count($v);
    }

    /** @return object|WP_Error */
    public static function reservar($d) {
        global $wpdb;
        $t = function ($k, $n) use ($d) { return isset($d[$k]) && is_scalar($d[$k]) ? mb_substr(trim(sanitize_text_field((string) $d[$k])), 0, $n) : ''; };
        $s = self::servicio($t('servicio', 200));
        $inicio = (int) $t('inicio', 12);
        $nombre = $t('nombre', 80);
        $correo = $t('correo', 120);
        $fono = $t('telefono', 30) === '' ? '' : LYB_Ajustes::whatsapp($t('telefono', 30));
        $no = function ($m, $c = 400) { return new WP_Error('lyb_reserva', $m, ['status' => $c]); };
        if (!LYB_Ajustes::ver('agenda') || !$s) {
            return $no('Ese servicio no se puede agendar.');
        }
        if (mb_strlen($nombre) < 2) {
            return $no('Escribe tu nombre.');
        }
        if (!is_email($correo)) {
            return $no('Escribe un correo válido para enviarte la confirmación.');
        }
        if (!$fono && $t('telefono', 30) !== '') {
            return $no('El teléfono no parece válido.');
        }
        $tabla = LYB_BD::tabla('reservas');
        if ((int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $tabla WHERE correo=%s AND estado='confirmada' AND inicio > %d", $correo, time())) >= 5) {
            return $no('Ya tienes 5 horas agendadas con ese correo. Cancela una para tomar otra.', 409);
        }
        $fecha = $inicio > 0 ? wp_date('Y-m-d', $inicio) : '';
        if (!in_array($inicio, self::libres($s['nombre'], $fecha, false), true)) {
            return $no('Esa hora ya no está disponible. Elige otra.', 409);
        }
        $fin = $inicio + $s['minutos'] * 60;
        $duda = false;
        if (LYB_Google::conectado()) {
            delete_transient("lyb_gocup_$fecha");
            $g = LYB_Google::ocupado($inicio, $fin);
            if (is_wp_error($g)) {
                $duda = true;
            } elseif ($g) {
                return $no('Esa hora ya no está disponible. Elige otra.', 409);
            }
        }
        // Tope del sitio completo: ningún negocio con una sola agenda llega aquí con clientes de verdad.
        $van = function ($s) use ($wpdb, $tabla) { return (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $tabla WHERE estado IN ('confirmada','cancelada') AND creado > %d", time() - $s)); };
        if ($van(HOUR_IN_SECONDS) >= self::POR_HORA || $van(DAY_IN_SECONDS) >= self::POR_DIA) {
            LYB_Avisos::dueno('agenda', 'agenda-tope-' . wp_date('Y-m-d'), 'La agenda se pausó por muchas reservas seguidas', '<p>Entraron más reservas de lo normal en poco tiempo y la agenda dejó de tomar nuevas por un rato. Puede ser alguien molestando.</p><p>Revisa las reservas y cancela las que no reconozcas.</p>', "La agenda se pausó: entraron demasiadas reservas seguidas. Revísalas en tu panel.");
            return $no('En este momento no podemos tomar más reservas por aquí. Escríbenos y te ayudamos.', 429);
        }
        $codigo = bin2hex(random_bytes(16));
        $wpdb->insert($tabla, ['servicio' => $s['nombre'], 'inicio' => $inicio, 'fin' => $fin, 'nombre' => $nombre, 'correo' => $correo, 'telefono' => $fono ? "+$fono" : '', 'nota' => $t('nota', 500),
            'estado' => 'tomando', 'codigo' => $codigo, 'google_id' => 'lb' . substr(hash('sha256', $codigo . home_url()), 0, 40), 'google' => LYB_Google::conectado() ? 'crear' : 'no', 'creado' => time()]);
        $id = (int) $wpdb->insert_id;
        if (!$id || !self::ocupar($id, $inicio, $fin + 60 * (int) LYB_Ajustes::ver('agenda_pausa'))) {
            $wpdb->delete($tabla, ['id' => $id]);
            return $no($id ? 'Alguien tomó esa hora recién. Elige otra.' : 'No pudimos guardar la hora. Intenta de nuevo.', $id ? 409 : 500);
        }
        $wpdb->update($tabla, ['estado' => 'confirmada'], ['id' => $id]);
        $r = self::ver($id);
        self::avisar($r, 'nueva', $duda ? 'Google Calendar no respondió al reservar. Revisa que no choque con otra cosa.' : '');
        return $r;
    }

    public static function ver($id) {
        global $wpdb;
        return $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . LYB_BD::tabla('reservas') . ' WHERE id=%d', $id));
    }

    public static function por_codigo($c) {
        global $wpdb;
        return is_string($c) && preg_match('/^[a-f0-9]{32}$/', $c) ? $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . LYB_BD::tabla('reservas') . " WHERE codigo=%s AND estado IN ('confirmada','cancelada')", $c)) : null;
    }

    /** @param string $quien cliente, dueno o google */
    public static function cancelar($id, $quien) {
        global $wpdb;
        $t = LYB_BD::tabla('reservas');
        if (!$wpdb->query($wpdb->prepare("UPDATE $t SET estado='cancelada', google=IF(google='no','no',%s), intentos=0, proximo=0 WHERE id=%d AND estado='confirmada'", $quien === 'google' ? 'listo' : 'borrar', $id))) {
            return false;
        }
        $wpdb->delete(LYB_BD::tabla('celdas'), ['reserva' => $id]);
        $r = self::ver($id);
        delete_transient('lyb_gocup_' . wp_date('Y-m-d', $r->inicio));
        if ($r->fin > time()) {
            self::avisar($r, $quien === 'cliente' ? 'cancelo-cliente' : 'cancelo-negocio');
        }
        return true;
    }

    public static function fecha($t) {
        $d = ['lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado', 'domingo'];
        $m = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
        return $d[wp_date('N', $t) - 1] . ' ' . wp_date('j', $t) . ' de ' . $m[wp_date('n', $t) - 1] . ' a las ' . wp_date('H:i', $t);
    }

    public static function url($extra = []) {
        return add_query_arg($extra + ['lyb_agenda' => '1'], home_url('/'));
    }

    private static function avisar($r, $que, $nota = '') {
        $cuando = self::fecha($r->inicio);
        $neg = LYB_Ajustes::ver('nombre');
        $datos = '<p>' . esc_html($r->servicio) . '<br><strong>' . esc_html(ucfirst($cuando)) . '</strong></p>';
        $persona = '<p>Cliente: ' . esc_html($r->nombre) . '<br>Correo: ' . esc_html($r->correo) . ($r->telefono ? '<br>Teléfono: ' . esc_html($r->telefono) : '') . ($r->nota ? '<br>Nota: ' . esc_html($r->nota) : '') . '</p>';
        $nota = $nota ? '<p><strong>' . esc_html($nota) . '</strong></p>' : '';
        $ev = "reserva-$r->id-$que-$r->inicio";
        $cal = 'https://calendar.google.com/calendar/render?' . http_build_query(['action' => 'TEMPLATE', 'text' => "$r->servicio, $neg", 'dates' => gmdate('Ymd\THis\Z', $r->inicio) . '/' . gmdate('Ymd\THis\Z', $r->fin), 'location' => LYB_Ajustes::ver('direccion')]);
        $lugar = LYB_Ajustes::ver('direccion') ? '<p>Dirección: ' . esc_html(LYB_Ajustes::ver('direccion')) . '</p>' : '';
        $cambiar = '<p>Si no puedes venir, <a href="' . esc_url(self::url(['codigo' => $r->codigo])) . '">cancela tu hora aquí</a>.</p>';
        $h = function ($t) { return '<h2 style="margin:0 0 12px">' . esc_html($t) . '</h2>'; };
        $al_cliente = function ($asunto, $html) use ($r, $ev) { LYB_Avisos::poner('reserva', "$ev-cliente", 'correo', $r->correo, $asunto, $html); };
        $al_dueno = function ($asunto, $extra = '') use ($r, $ev, $h, $datos, $persona, $cuando) {
            LYB_Avisos::dueno('reserva', "$ev-dueno", $asunto, $h($asunto) . $datos . $persona . $extra, "$asunto\n$r->servicio\n" . ucfirst($cuando));
        };
        switch ($que) {
            case 'nueva':
                $al_dueno("Hora nueva: $cuando", $nota);
                $al_cliente("Tu hora en $neg: $cuando", $h('Tu hora está confirmada') . $datos . $lugar . LYB_Correo::boton($cal, 'Agregar a mi calendario') . $cambiar);
                break;
            case 'cancelo-cliente':
                $al_dueno("Cancelaron la hora del $cuando");
                $al_cliente("Cancelaste tu hora del $cuando", $h('Tu hora quedó cancelada') . $datos . LYB_Correo::boton(self::url(), 'Agendar otra hora'));
                break;
            case 'cancelo-negocio':
                $al_cliente("$neg canceló tu hora del $cuando", $h("$neg tuvo que cancelar tu hora") . $datos . LYB_Correo::boton(self::url(), 'Agendar otra hora'));
                break;
            case 'movida':
                $al_cliente("Tu hora en $neg cambió: $cuando", $h('Tu hora cambió') . '<p>Este es el nuevo horario:</p>' . $datos . $lugar . LYB_Correo::boton($cal, 'Agregar a mi calendario') . $cambiar);
                break;
            case 'recuerdo':
                $al_cliente("Recuerda tu hora en $neg: $cuando", $h('Te esperamos') . $datos . $lugar . $cambiar);
                break;
        }
    }

    /** Un día antes, si la persona reservó con más de un día de anticipación. */
    public static function recordar() {
        global $wpdb;
        $t = LYB_BD::tabla('reservas');
        foreach ($wpdb->get_results($wpdb->prepare("SELECT * FROM $t WHERE estado='confirmada' AND recordada=0 AND inicio BETWEEN %d AND %d LIMIT 100", time(), time() + DAY_IN_SECONDS)) as $r) {
            if ($wpdb->query($wpdb->prepare("UPDATE $t SET recordada=1 WHERE id=%d AND recordada=0", $r->id)) && $r->creado < $r->inicio - DAY_IN_SECONDS) {
                self::avisar($r, 'recuerdo');
            }
        }
        // Reservas que quedaron a medio guardar por una caída del servidor.
        $wpdb->query($wpdb->prepare("DELETE r, c FROM $t r LEFT JOIN " . LYB_BD::tabla('celdas') . " c ON c.reserva=r.id WHERE r.estado='tomando' AND r.creado < %d", time() - 600));
    }

    /** Sube lo pendiente a Google y trae lo que el dueño movió o borró allá. */
    public static function igualar_google() {
        global $wpdb;
        if (!LYB_Google::conectado()) {
            return;
        }
        $t = LYB_BD::tabla('reservas');
        foreach ($wpdb->get_results($wpdb->prepare("SELECT * FROM $t WHERE google IN ('crear','borrar') AND estado<>'tomando' AND proximo <= %d ORDER BY id LIMIT 30", time())) as $r) {
            $x = $r->google === 'crear'
                ? LYB_Google::crear($r->google_id, "$r->servicio: $r->nombre", "$r->correo\n$r->telefono\n$r->nota", (int) $r->inicio, (int) $r->fin)
                : LYB_Google::borrar($r->google_id);
            if (!is_wp_error($x)) {
                // La condición cuida que una cancelación hecha en este mismo momento no se pierda.
                $wpdb->query($wpdb->prepare("UPDATE $t SET google='listo', intentos=0 WHERE id=%d AND google=%s", $r->id, $r->google));
                continue;
            }
            $n = $r->intentos + 1;
            $wpdb->update($t, ['intentos' => min(250, $n), 'proximo' => time() + min(3600, 60 * 2 ** min(6, $n))], ['id' => $r->id]);
            update_option('lyb_google_error', $x->get_error_message(), false);
            if ($n === 5) {
                LYB_Avisos::dueno('google', 'google-falla-' . wp_date('Y-m-d'), 'Google Calendar no está recibiendo tus horas',
                    '<p>Las horas siguen guardadas en tu sitio, pero no aparecen en Google.</p><p>Motivo: ' . esc_html($x->get_error_message()) . '</p>' . LYB_Correo::boton(admin_url('admin.php?page=lynoiz-bots'), 'Revisar'),
                    "Google Calendar no está recibiendo tus horas. Revisa los ajustes.");
            }
        }
        $desde = (int) get_option('lyb_google_visto', 0) ?: time() - 600;
        $ahora = time();
        $cambios = LYB_Google::cambios(max($desde - 120, $ahora - 20 * DAY_IN_SECONDS));
        if (is_wp_error($cambios)) {
            update_option('lyb_google_error', $cambios->get_error_message(), false);
            return;
        }
        delete_option('lyb_google_error');
        foreach ($cambios as $e) {
            $r = $wpdb->get_row($wpdb->prepare("SELECT * FROM $t WHERE google_id=%s AND estado='confirmada' AND google='listo'", $e['id'] ?? ''));
            if (!$r) {
                continue;
            }
            if (($e['status'] ?? '') === 'cancelled') {
                self::cancelar($r->id, 'google');
            } elseif (!empty($e['start']['dateTime']) && !empty($e['end']['dateTime'])) {
                self::mover($r, strtotime($e['start']['dateTime']), strtotime($e['end']['dateTime']));
            }
        }
        update_option('lyb_google_visto', $ahora, false);
    }

    private static function mover($r, $inicio, $fin) {
        global $wpdb;
        if ($inicio == $r->inicio && $fin == $r->fin || $fin <= $inicio || $fin - $inicio > DAY_IN_SECONDS) {
            return;
        }
        // El dueño decidió en su calendario: vale aunque quede encima de otra hora suya, así que solo se toman los bloques libres.
        $c = LYB_BD::tabla('celdas');
        $wpdb->delete($c, ['reserva' => $r->id]);
        foreach (self::celdas($inicio, $fin + 60 * (int) LYB_Ajustes::ver('agenda_pausa')) as $x) {
            $wpdb->query($wpdb->prepare("INSERT IGNORE INTO $c (celda,reserva) VALUES (%d,%d)", $x, $r->id));
        }
        $wpdb->update(LYB_BD::tabla('reservas'), ['inicio' => $inicio, 'fin' => $fin, 'recordada' => 0], ['id' => $r->id]);
        if ($inicio > time() && $inicio != $r->inicio) {
            self::avisar(self::ver($r->id), 'movida');
        }
    }

    public static function para_dueno($r, $q, $base) {
        global $wpdb;
        if ($q !== 'agenda-hoy' && $q !== 'agenda-semana') {
            return $r;
        }
        $hoy = new DateTimeImmutable('today', wp_timezone());
        $filas = $wpdb->get_results($wpdb->prepare('SELECT * FROM ' . LYB_BD::tabla('reservas') . " WHERE estado='confirmada' AND inicio >= %d AND inicio < %d ORDER BY inicio LIMIT 200",
            $hoy->getTimestamp(), $hoy->modify($q === 'agenda-hoy' ? '+1 day' : '+7 days')->getTimestamp()));
        foreach ($filas as $f) {
            $base['filas'][] = LYB_Bot_Dueno::fila("$f->nombre · $f->servicio" . ($f->telefono ? " · $f->telefono" : ''), $q === 'agenda-hoy' ? wp_date('H:i', $f->inicio) : wp_date('d/m H:i', $f->inicio), $f->telefono ? 'https://wa.me/' . ltrim($f->telefono, '+') : "mailto:$f->correo");
        }
        $base['lineas'][] = $filas ? count($filas) . (count($filas) === 1 ? ' hora agendada.' : ' horas agendadas.') : 'No hay horas agendadas.';
        $base['lineas'][] = $q === 'agenda-hoy' ? '' : 'Desde hoy hasta el ' . $hoy->modify('+6 days')->format('d/m') . '. Las que vienen después están en el menú Agenda.';
        $base['lineas'] = array_values(array_filter($base['lineas']));
        return $base;
    }
}
