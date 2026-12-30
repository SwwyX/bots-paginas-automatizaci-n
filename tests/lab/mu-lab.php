<?php
// Solo laboratorio: el correo SMTP va al buzón falso local, sin cifrado.
add_filter('lyb_smtp', function ($m) { if ($p = (int) getenv('PUERTO_SMTP')) { $m->Port = $p; $m->SMTPSecure = ''; } return $m; }, 1);
