<?php
/* Solo lectura: geocodifica la nueva dirección de Satmedia desde el servidor. Temporal. */
header('Content-Type: text/plain; charset=utf-8'); header('X-Robots-Tag: noindex');
if (($_GET['k'] ?? '') !== '77caf5ba5f7b50a4c9041cd4') { http_response_code(404); exit; }
require dirname(__DIR__).'/wp-load.php';
$ua = ['user-agent' => 'castelldefels.si directory maintenance', 'timeout' => 25];
foreach ([
 'https://eines.icgc.cat/geocodificador/cerca?text='.rawurlencode('Carrer del Castanyer 29, Castelldefels').'&size=3',
 'https://www.cartociudad.es/geocoder/api/geocoder/findJsonp?q='.rawurlencode('Carrer del Castanyer 29, Castelldefels'),
] as $u) { $r = wp_remote_get($u, $ua); echo "== $u\n".(is_wp_error($r) ? $r->get_error_message() : substr(wp_remote_retrieve_body($r),0,4000))."\n\n"; }
