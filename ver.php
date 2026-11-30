<?php
/* Solo lectura: geocodifica la nueva dirección de Satmedia desde el servidor. Temporal. */
header('Content-Type: text/plain; charset=utf-8'); header('X-Robots-Tag: noindex');
if (($_GET['k'] ?? '') !== '77caf5ba5f7b50a4c9041cd4') { http_response_code(404); exit; }
require dirname(__DIR__).'/wp-load.php';
$ua = ['user-agent' => 'castelldefels.si directory maintenance', 'timeout' => 25];
foreach ([
 'https://nominatim.openstreetmap.org/search?street=29+Carrer+del+Castanyer&city=Castelldefels&country=es&format=json&addressdetails=1',
 'https://nominatim.openstreetmap.org/search?q=Carrer+del+Castanyer,+Castelldefels&format=json&addressdetails=1&limit=5',
 'https://overpass-api.de/api/interpreter?data='.rawurlencode('[out:json];area[name="Castelldefels"][admin_level=8]->.a;(way(area.a)[name~"Castanyer"];nwr(area.a)["addr:street"~"Castanyer"];);out center tags;'),
] as $u) { $r = wp_remote_get($u, $ua); echo "== $u\n".(is_wp_error($r) ? $r->get_error_message() : substr(wp_remote_retrieve_body($r),0,4000))."\n\n"; }
