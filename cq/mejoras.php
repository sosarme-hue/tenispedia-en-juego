<?php
if (!defined('ABSPATH')) exit;
/* Mejoras de diciembre de 2026: auditoría de Alex del 14/12/2026 y lo hecho en vilafranca.si y salou.si.
   Mientras CQS_M_LIVE sea false, todo lo nuevo solo se ve en vista previa: cualquier URL con ?cqprev=vista-dic26
   (sin caché). Para publicarlo, CQS_M_LIVE = true. Las páginas nuevas se crean como borrador y se publican entonces. */

if (!defined('CQS_M_LIVE')) define('CQS_M_LIVE', true);
define('CQS_M_TOKEN', 'vista-dic26');
require_once __DIR__.'/historia.php';

function cqs_m_prev() { return isset($_GET['cqprev']) && $_GET['cqprev'] === CQS_M_TOKEN; }
function cqs_m_on() { return CQS_M_LIVE || cqs_m_prev(); }
function cqs_m_l() { return function_exists('cqs_cur_lang') ? cqs_cur_lang() : 'es'; }
function cqs_m_t($a) { $l = cqs_m_l(); return $a[$l] ?? $a['es']; }
function cqs_m_key($id = 0) { $k = (string)get_post_meta($id ?: get_queried_object_id(), '_cqs_key', true); return $k ? explode(':', $k) : ['', '']; }
function cqs_m_url($key, $l = null) {
    static $c = []; $l = $l ?: cqs_m_l(); if (isset($c[$key.$l])) return $c[$key.$l];
    $x = get_posts(['post_type' => 'page', 'post_status' => ['publish', 'draft'], 'numberposts' => 1, 'fields' => 'ids', 'lang' => '', 'suppress_filters' => true, 'meta_query' => [['key' => '_cqs_key', 'value' => $key.':'.$l]]]);
    $u = $x ? get_permalink($x[0]) : '';
    if ($x && get_post_status($x[0]) === 'draft') { $p = get_post($x[0]); $u = home_url(($l === 'es' ? '' : $l.'/').$p->post_name.'/'); }
    return $c[$key.$l] = $u;
}
function cqs_m_e($s) { return esc_html($s); }

/* Vista previa: sin caché */
add_action('init', function () {
    if (!cqs_m_prev()) return;
    if (!defined('DONOTCACHEPAGE')) define('DONOTCACHEPAGE', true);
    do_action('litespeed_control_set_nocache', 'cadaques.si vista previa');
}, 1);

/* ---------- 0. Diagnóstico (out/m-probe.json) y coordenadas de calas y lugares (OpenStreetMap) ---------- */
add_action('wp_loaded', function () {
    $v = 'p2'; if (get_option('cqs_m_probe') === $v || get_transient('cqs_m_probe_lock') || !function_exists('cqs_out')) return;
    set_transient('cqs_m_probe_lock', 1, 300); @set_time_limit(240);
    $o = ['t' => gmdate('c')];
    $g = '';
    foreach (glob(SSI_DIR.'inc/*.php') as $f) foreach (file($f) as $i => $line)
        if (preg_match('/Próximamente|_EventEndDate|_EventStartDate|tribe_get_events|litespeed_purge|More Filters|radius_search_unit|cqs-sisters|gai-net|og:title|pre_get_document_title/u', $line))
            $g .= basename($f).':'.($i + 1).': '.mb_substr(trim($line), 0, 300)."\n";
    cqs_out('m-grep.txt', $g);
    $ao = (array)get_option('atbdp_option', []);
    $o['atbdp'] = array_filter($ao, fn($k) => preg_match('/radius|unit|miles/i', $k), ARRAY_FILTER_USE_KEY);
    $o['public_listings'] = get_option('ssi_public_listings');
    $o['tz'] = [get_option('timezone_string'), get_option('gmt_offset'), current_time('mysql')];
    $L = [];
    foreach (get_posts(['post_type' => 'at_biz_dir', 'post_status' => 'publish', 'numberposts' => -1, 'suppress_filters' => true]) as $p) {
        $c = wp_get_post_terms($p->ID, 'at_biz_dir-category', ['fields' => 'slugs']);
        $L[] = [$p->ID, $p->post_name, $p->post_title, implode(',', (array)$c), get_post_meta($p->ID, '_phone', true), get_post_meta($p->ID, '_address', true),
            get_post_meta($p->ID, '_manual_lat', true), get_post_meta($p->ID, '_manual_lng', true), (int)get_post_meta($p->ID, '_ssi_verified', true), (string)get_post_meta($p->ID, '_ssi_source', true)];
    }
    cqs_out('m-listings.json', $L);
    $src = [];
    foreach (['https://www.cofgi.org/', 'https://www.cofgi.org/farmacies-de-guardia', 'https://www.cofgi.cat/', 'https://www.cofgi.com/',
              'https://www.farmaceuticos.com/farmacias-de-guardia/girona/cadaques/', 'https://www.farmaciasdeguardia.com/girona/cadaques'] as $u) {
        $r = wp_remote_get($u, ['timeout' => 20, 'redirection' => 5, 'user-agent' => 'Mozilla/5.0 (compatible; CadaquesSi/1.0; +https://cadaques.si)']);
        $b = is_wp_error($r) ? '' : wp_remote_retrieve_body($r);
        $links = [];
        if ($b && preg_match_all('/href="([^"]*(?:guard|guàrd|gu%C3%A0rd|cadaq)[^"]*)"/i', $b, $m)) $links = array_slice(array_values(array_unique($m[1])), 0, 40);
        $src[$u] = ['code' => is_wp_error($r) ? $r->get_error_message() : wp_remote_retrieve_response_code($r), 'len' => strlen($b), 'links' => $links];
        if ($b) cqs_out('m-src-'.substr(md5($u), 0, 6).'.html', $b);
    }
    $o['pharma'] = $src;
    if (function_exists('cqs_overpass')) {
        $q = '[out:json][timeout:60];area["name"="Cadaqués"]["admin_level"="8"]->.a;(nwr(area.a)["place"];nwr(area.a)["natural"="beach"]["name"];nwr(area.a)["natural"="bay"]["name"];nwr(area.a)["amenity"="place_of_worship"]["name"];nwr(area.a)["tourism"="museum"]["name"];nwr(area.a)["amenity"="pharmacy"];nwr(area.a)["amenity"="parking"];);out center tags;';
        $e = cqs_overpass($q);
        $o['places'] = $e === null ? 'sin respuesta' : array_map(fn($x) => [$x['tags']['name'] ?? '', $x['tags']['place'] ?? ($x['tags']['natural'] ?? ($x['tags']['amenity'] ?? ($x['tags']['tourism'] ?? ''))),
            $x['lat'] ?? ($x['center']['lat'] ?? ''), $x['lon'] ?? ($x['center']['lon'] ?? ''), $x['type'], $x['tags']['fee'] ?? '', $x['tags']['access'] ?? '', $x['tags']['capacity'] ?? ''], $e);
        if (is_array($o['places'])) update_option('cqs_m_osm', $o['places'], false);
    }
    cqs_out('m-probe.json', $o);
    update_option('cqs_m_probe', $v, false);
}, 45);

/* Coordenadas de un lugar por su nombre en OpenStreetMap (guardadas por el diagnóstico) */
function cqs_m_geo($names) {
    $osm = (array)get_option('cqs_m_osm', []);
    foreach ((array)$names as $n) foreach ($osm as $x) if ($x[2] !== '' && mb_strtolower($x[0]) === mb_strtolower($n)) return [(float)$x[2], (float)$x[3]];
    // Si no, las coordenadas de la ficha del directorio con ese nombre o slug
    foreach ((array)$names as $n) {
        $p = get_posts(['post_type' => 'at_biz_dir', 'post_status' => 'publish', 'numberposts' => 1, 'fields' => 'ids', 'suppress_filters' => true, 'name' => sanitize_title($n)]);
        if (!$p) $p = get_posts(['post_type' => 'at_biz_dir', 'post_status' => 'publish', 'numberposts' => 1, 'fields' => 'ids', 'suppress_filters' => true, 'title' => $n]);
        if ($p) { $la = (float)get_post_meta($p[0], '_manual_lat', true); $ln = (float)get_post_meta($p[0], '_manual_lng', true); if ($la && $ln) return [$la, $ln]; }
    }
    return null;
}

/* ---------- 1. Agenda de la portada: la caché se renueva cada día a las 00:05 (hora de Madrid) y al cambiar un acto ---------- */
add_action('init', function () {
    if (wp_next_scheduled('cqs_m_midnight')) return;
    $t = new DateTime('tomorrow 00:05', wp_timezone());
    wp_schedule_event($t->getTimestamp(), 'daily', 'cqs_m_midnight');
});
add_action('cqs_m_midnight', function () { do_action('litespeed_purge_all'); });
add_action('save_post_tribe_events', function () { do_action('litespeed_purge_all'); }, 99);

/* La web estaba en UTC: hora de Madrid para la agenda, la caché de medianoche y la farmacia de guardia */
add_filter('pre_option_timezone_string', function ($v) { return cqs_m_on() ? 'Europe/Madrid' : $v; });

/* Farmacia de guardia: se lee cada 3 horas de la web del Col·legi de Farmacèutics de Girona (cofgi.org) */
function cqs_m_ph_rows($html) {
    $rows = [];
    if (!preg_match_all('#<tr[^>]*>(.*?)</tr>#si', $html, $m)) return $rows;
    foreach ($m[1] as $tr) {
        if (!preg_match_all('#<td[^>]*>(.*?)</td>#si', $tr, $td) || count($td[1]) < 5) continue;
        $c = array_map(function ($x) { return trim(preg_replace('/\s+/u', ' ', html_entity_decode(wp_strip_all_tags($x), ENT_QUOTES, 'UTF-8')), " \xC2\xA0"); }, $td[1]);
        $rows[] = ['name' => $c[0], 'town' => $c[1], 'hours' => $c[2], 'addr' => $c[3], 'tel' => $c[4]];
    }
    return $rows;
}
function cqs_m_ph_pick($rows) {
    foreach (['CADAQU', 'ROSES'] as $town) {
        $f = array_values(array_filter($rows, fn($r) => stripos(remove_accents($r['town']), remove_accents($town)) === 0));
        if ($f) { $r = $f[0]; return [ucwords(mb_strtolower($r['name'])), $r['addr'], $r['tel'], $r['hours'], ucwords(mb_strtolower($r['town']))]; }
    }
    return null;
}
function cqs_m_ph_fetch() {
    $base = 'https://www.cofgi.org/farmacies/farmacies-de-guardia'; $ua = 'Mozilla/5.0 (compatible; CadaquesSi/1.0; +https://cadaques.si)';
    $r = wp_remote_get($base, ['timeout' => 30, 'user-agent' => $ua]);
    if (is_wp_error($r) || wp_remote_retrieve_response_code($r) !== 200) return ['error' => is_wp_error($r) ? $r->get_error_message() : wp_remote_retrieve_response_code($r)];
    $b = wp_remote_retrieve_body($r); $cookies = wp_remote_retrieve_cookies($r);
    $g = (array)get_option('cqs_m_guardia', []); $log = [];
    $today = new DateTime('now', wp_timezone()); if ((int)$today->format('G') < 9) $today->modify('-1 day');
    $pick = cqs_m_ph_pick(cqs_m_ph_rows($b)); if ($pick && (int)current_time('G') >= 9) $g[$today->format('Y-m-d')] = $pick; $log['get'] = $pick ? $pick[4] : 'sin fila';
    // Campos ocultos del formulario de búsqueda (para pedir Cadaqués y los próximos días)
    $hidden = [];
    if (preg_match('#<form[^>]*action="/farmacies/farmacies-de-guardia"[^>]*>(.*?)</form>#si', $b, $fm) && preg_match_all('#<input[^>]*type="hidden"[^>]*>#i', $fm[1], $hm))
        foreach ($hm[0] as $in) if (preg_match('#name="([^"]+)"#', $in, $n)) { preg_match('#value="([^"]*)"#', $in, $v); $hidden[$n[1]] = $v[1] ?? ''; }
    for ($i = 0; $i < 7; $i++) {
        $d = (clone $today)->modify("+$i day");
        $body = $hidden + ['city-group' => '', 'city' => '2482', 'date' => $d->format('d/m/Y')];
        $p = wp_remote_post($base, ['timeout' => 30, 'user-agent' => $ua, 'cookies' => $cookies, 'body' => $body]);
        if (is_wp_error($p)) { $log[$d->format('Y-m-d')] = 'error'; continue; }
        $pk = cqs_m_ph_pick(cqs_m_ph_rows(wp_remote_retrieve_body($p)));
        $log[$d->format('Y-m-d')] = $pk ? $pk[4] : 'sin fila ('.wp_remote_retrieve_response_code($p).')';
        if ($pk && ($i > 0 || stripos($pk[4], 'Cadaq') === 0 || empty($g[$d->format('Y-m-d')]))) $g[$d->format('Y-m-d')] = $pk;
    }
    $min = (clone $today)->modify('-3 day')->format('Y-m-d'); foreach (array_keys($g) as $k) if ($k < $min) unset($g[$k]);
    ksort($g); update_option('cqs_m_guardia', $g, false);
    return $log;
}
add_action('init', function () { if (!wp_next_scheduled('cqs_m_ph_cron')) wp_schedule_event(time() + 60, 'hourly', 'cqs_m_ph_cron'); });
add_action('cqs_m_ph_cron', function () {
    if (get_transient('cqs_m_ph_next')) return;
    set_transient('cqs_m_ph_next', 1, 3 * HOUR_IN_SECONDS);
    $log = cqs_m_ph_fetch();
    if (function_exists('cqs_out')) cqs_out('m-guardia-log.json', ['at' => current_time('mysql'), 'log' => $log, 'days' => array_keys((array)get_option('cqs_m_guardia', []))]);
    do_action('litespeed_purge_all');
});
/* ---------- 7. Farmacia de guardia (Salud y portada). Datos: opción cqs_m_guardia [fecha => [nombre, dirección, teléfono]] ---------- */
function cqs_m_guardia_today() {
    $g = (array)get_option('cqs_m_guardia', []); if (!$g) return null;
    $now = new DateTime('now', wp_timezone()); if ((int)$now->format('G') < 9) $now->modify('-1 day'); // el turno cambia a las 9:00
    return $g[$now->format('Y-m-d')] ?? null;
}
function cqs_m_guardia_box() {
    $x = cqs_m_guardia_today(); if (!$x) return '';
    $t = cqs_m_t(['es' => ['Farmacia de guardia hoy', 'Horario del turno según el Col·legi. Fuente: Col·legi de Farmacèutics de Girona. Llama antes de ir de noche.', 'Llamar'],
                  'ca' => ['Farmàcia de guàrdia avui', 'Horari del torn segons el Col·legi. Font: Col·legi de Farmacèutics de Girona. Truca abans d’anar-hi de nit.', 'Truca'],
                  'en' => ['Duty pharmacy today', 'Shift hours as published by the College. Source: Girona College of Pharmacists. Call before going at night.', 'Call'],
                  'fr' => ['Pharmacie de garde aujourd’hui', 'Horaires de garde publiés par le Collège. Source : Collège des pharmaciens de Gérone. Appelez avant d’y aller la nuit.', 'Appeler']]);
    return cqs_m_band('<div class="cqm-box cqm-guardia" id="guardia"><span class="cqm-k">'.cqs_m_e($t[0]).'</span><h2 class="wp-block-heading ssi-h2" style="margin:.2rem 0">'.cqs_m_e($x[0]).'</h2><p>'.cqs_m_e($x[1]).'</p>'
        .(!empty($x[2]) ? '<p><a class="ssi-btn ssi-btn--ink" href="tel:'.esc_attr(preg_replace('/[^0-9+]/', '', $x[2])).'">'.cqs_m_e($t[2].' · '.$x[2]).'</a></p>' : '').'<p class="cqm-note">'.cqs_m_e($t[1]).'</p></div>');
}

/* ---------- 8. Páginas nuevas: «Cadaqués en un día» y «Barrios» ---------- */
function cqs_m_new_pages() {
    return ['dayplan' => ['es' => ['cadaques-en-un-dia', 'Cadaqués en un día'], 'ca' => ['cadaques-en-un-dia-ca', 'Cadaqués en un dia'], 'en' => ['cadaques-in-a-day', 'Cadaqués in a day'], 'fr' => ['cadaques-en-une-journee', 'Cadaqués en une journée']],
            'pers' => ['es' => ['personajes', 'Personajes de Cadaqués'], 'ca' => ['personatges', 'Personatges de Cadaqués'], 'en' => ['famous-people', 'People of Cadaqués'], 'fr' => ['personnages', 'Personnages de Cadaqués']],
            'barrios' => ['es' => ['barrios', 'Barrios de Cadaqués'], 'ca' => ['barris', 'Barris de Cadaqués'], 'en' => ['neighbourhoods', 'Neighbourhoods of Cadaqués'], 'fr' => ['quartiers', 'Quartiers de Cadaqués']]];
}
add_action('wp_loaded', function () {
    $v = 'n2'.(CQS_M_LIVE ? 'L' : ''); if (get_option('cqs_m_pages') === $v || get_transient('cqs_m_pages_lock') || !function_exists('pll_set_post_language')) return;
    set_transient('cqs_m_pages_lock', 1, 120);
    $tpl = get_posts(['post_type' => 'page', 'post_status' => 'publish', 'numberposts' => 1, 'lang' => '', 'suppress_filters' => true, 'meta_query' => [['key' => '_cqs_key', 'value' => 'parking:es']]]);
    $meta = $tpl ? get_post_meta($tpl[0]->ID) : [];
    $log = [];
    foreach (cqs_m_new_pages() as $key => $by) {
        $g = [];
        foreach ($by as $l => [$slug, $title]) {
            $ex = get_posts(['post_type' => 'page', 'post_status' => 'any', 'numberposts' => 1, 'fields' => 'ids', 'lang' => '', 'suppress_filters' => true, 'meta_query' => [['key' => '_cqs_key', 'value' => $key.':'.$l]]]);
            $p = ['post_type' => 'page', 'post_status' => CQS_M_LIVE ? 'publish' : 'draft', 'post_title' => $title, 'post_name' => $slug, 'post_content' => '<!-- wp:paragraph --><p>'.esc_html($title).'</p><!-- /wp:paragraph -->', 'comment_status' => 'closed'];
            if ($ex) { $p['ID'] = (int)$ex[0]; unset($p['post_content']); }
            $id = $ex ? wp_update_post($p, true) : wp_insert_post($p, true);
            if (is_wp_error($id)) { $log[$key.':'.$l] = $id->get_error_message(); continue; }
            if (!$ex) foreach ($meta as $mk => $mv) if (strpos($mk, '_kad') === 0 || $mk === '_wp_page_template') update_post_meta($id, $mk, maybe_unserialize($mv[0]));
            update_post_meta($id, '_cqs_key', $key.':'.$l);
            pll_set_post_language($id, $l); $g[$l] = $id; $log[$key.':'.$l] = [$id, get_post_status($id), get_post_field('post_name', $id)];
        }
        if (function_exists('pll_save_post_translations') && count($g) > 1) pll_save_post_translations($g);
    }
    if (function_exists('cqs_out')) cqs_out('m-pages.json', $log);
    update_option('cqs_m_pages', $v, false);
    if (CQS_M_LIVE) do_action('litespeed_purge_all');
}, 55);
// Mismo diseño que las demás páginas de la guía (sin el título del tema encima)
add_filter('option_ssi_page_ids', function ($v) {
    if (!cqs_m_on() || !is_array($v)) return $v;
    foreach (['dayplan', 'barrios', 'pers'] as $k) { $x = get_posts(['post_type' => 'page', 'post_status' => ['publish', 'draft'], 'numberposts' => 1, 'fields' => 'ids', 'lang' => '', 'suppress_filters' => true, 'meta_query' => [['key' => '_cqs_key', 'value' => $k.':es']]]); if ($x) $v['m_'.$k] = (int)$x[0]; }
    return $v;
});
add_filter('body_class', function ($c) { if (cqs_m_on() && is_page() && in_array(cqs_m_key()[0], ['dayplan', 'barrios', 'pers'], true)) { $c[] = 'ssi-front'; $c[] = 'content-title-style-hide'; $c = array_diff($c, ['content-title-style-above']); } return $c; }, 99);
add_action('wp_head', function () { if (cqs_m_on() && is_page() && in_array(cqs_m_key()[0], ['dayplan', 'barrios', 'pers'], true)) echo '<style>.entry-hero,.page-title,.entry-header{display:none!important}</style>'; }, 30);
// Vista previa de las páginas en borrador
add_filter('posts_results', function ($posts, $q) {
    if (!cqs_m_prev() || !$q->is_main_query() || count($posts) !== 1) return $posts;
    $k = (string)get_post_meta($posts[0]->ID, '_cqs_key', true);
    if ($posts[0]->post_status === 'draft' && preg_match('/^(dayplan|barrios|pers):/', $k)) $posts[0]->post_status = 'publish';
    return $posts;
}, 10, 2);
add_filter('wp_robots', function ($r) { if (cqs_m_prev()) $r['noindex'] = true; return $r; });

function cqs_m_head($crumb, $h1, $lead) {
    return '<section class="wp-block-group alignfull ssi-band ssi-soft ssi-hero ssi-pagehead gsi-sub"><div class="wp-block-group ssi-in"><div class="wp-block-group gsi-hgrid"><p class="gsi-crumb"><a href="'.esc_url(function_exists('pll_home_url') ? pll_home_url() : home_url('/')).'">Cadaqués Sí</a> › '.cqs_m_e($crumb).'</p><h1 class="wp-block-heading ssi-h1">'.cqs_m_e($h1).'</h1><p class="ssi-lead">'.cqs_m_e($lead).'</p></div></div></section>';
}

/* «Cadaqués en un día» */
function cqs_m_dayplan() {
    $D = [
     'es' => ['crumb' => 'En un día', 'h1' => 'Cadaqués en un día', 'lead' => 'El pueblo a pie, una cala y Portlligat. Ordenado según tu hora en la Casa-Museu Dalí, con versión sin coche.',
       'before' => 'Antes de salir', 'b' => ['Reserva la Casa-Museu Dalí: sin reserva no se entra. Elige la hora y usa el plan que corresponda.', 'Llega pronto si vienes en coche: en verano los aparcamientos se llenan a media mañana.', 'Calzado cómodo: calles de pizarra en cuesta y calas de guijarro.', 'Con tramontana fuerte, elige calas del sur y deja el Cap de Creus para otro día.'],
       'pick' => '¿A qué hora es tu visita a la Casa-Museu?', 'tabs' => ['Por la mañana', 'A mediodía', 'Por la tarde'],
       'plans' => [
         [['9:00', 'Aparca en Portlligat o en el pueblo y camina 25 min por el camino de Sant Baldiri.'], ['9:30', 'Recoge las entradas 30 min antes de tu hora.'], ['10:00', 'Visita de la Casa-Museu (alrededor de 1 h).'], ['11:15', 'Bahía de Portlligat: barcas, la isla y el olivar.'], ['12:15', 'Vuelve a pie al pueblo y baja a la Platja Gran.'], ['13:30', 'Comida en el paseo o en el casco antiguo.'], ['15:30', 'Casco antiguo y la iglesia de Santa Maria, con vistas a la bahía.'], ['17:00', 'Baño en Es Poal o Es Llané.'], ['19:00', 'Atardecer en el paseo.']],
         [['9:30', 'Aparca en la entrada del pueblo.'], ['10:00', 'Casco antiguo e iglesia de Santa Maria antes de que llegue la gente.'], ['11:00', 'Café en el paseo y Platja Gran.'], ['11:30', 'Sal a pie hacia Portlligat (25 min).'], ['12:00', 'Recoge las entradas 30 min antes.'], ['12:30', 'Visita de la Casa-Museu.'], ['13:45', 'Comida en Portlligat o de vuelta en el pueblo.'], ['16:00', 'Camino de ronda hacia Es Llané y Sa Conca y baño.'], ['19:00', 'Atardecer en el paseo.']],
         [['9:30', 'Aparca y pasea por el casco antiguo y Santa Maria.'], ['11:00', 'Camino de ronda hacia Es Llané y Sa Conca y baño.'], ['13:30', 'Comida en el pueblo.'], ['15:15', 'Sal hacia Portlligat (25 min a pie) o mueve el coche.'], ['15:30', 'Recoge las entradas 30 min antes.'], ['16:00', 'Visita de la Casa-Museu.'], ['17:15', 'Bahía de Portlligat y, si el acceso lo permite, atardecer camino del Cap de Creus.'], ['19:30', 'Cena en el paseo.']]],
       'nocar' => 'Sin coche', 'nc' => ['Autobús: hay líneas regulares desde Figueres (con tren) y desde Barcelona. La parada está a la entrada del pueblo, a unos 10 minutos del centro a pie.', 'Todo el plan se hace a pie: centro – Portlligat, 25 min; centro – Es Llané, 10 min; centro – Sa Conca, 25 min.', 'El Cap de Creus queda lejos a pie (2 h 30 – 3 h). En temporada hay excursiones en barca y lanzadera.'], 'nclink' => 'Cómo llegar y moverse',
       'rain' => 'Si llueve o sopla la tramontana', 'r' => ['Museu de Cadaqués y galerías de arte del casco antiguo.', 'Calas abrigadas del sur, como Sa Conca.', 'Teatre-Museu Dalí de Figueres, a unos 45 minutos en coche.'],
       'more' => 'Para preparar el día', 'links' => [['parking', 'Dónde aparcar'], ['dali', 'Dalí y Portlligat'], ['beaches', 'Playas y calas'], ['eat', 'Dónde comer'], ['agenda', 'Agenda']],
       'note' => 'Horarios orientativos. Confirma siempre la hora de tu reserva y los horarios del museo en la web oficial.'],
     'ca' => ['crumb' => 'En un dia', 'h1' => 'Cadaqués en un dia', 'lead' => 'El poble a peu, una cala i Portlligat. Ordenat segons la teva hora a la Casa-Museu Dalí, amb versió sense cotxe.',
       'before' => 'Abans de sortir', 'b' => ['Reserva la Casa-Museu Dalí: sense reserva no s’hi entra. Tria l’hora i fes servir el pla que toqui.', 'Arriba d’hora si vens amb cotxe: a l’estiu els aparcaments s’omplen a mig matí.', 'Calçat còmode: carrers de pissarra en pendent i cales de còdols.', 'Amb tramuntana forta, tria cales del sud i deixa el Cap de Creus per a un altre dia.'],
       'pick' => 'A quina hora és la teva visita a la Casa-Museu?', 'tabs' => ['Al matí', 'Al migdia', 'A la tarda'],
       'plans' => [
         [['9:00', 'Aparca a Portlligat o al poble i camina 25 min pel camí de Sant Baldiri.'], ['9:30', 'Recull les entrades 30 min abans de la teva hora.'], ['10:00', 'Visita de la Casa-Museu (al voltant d’1 h).'], ['11:15', 'Badia de Portlligat: barques, l’illa i l’oliverar.'], ['12:15', 'Torna a peu al poble i baixa a la Platja Gran.'], ['13:30', 'Dinar al passeig o al nucli antic.'], ['15:30', 'Nucli antic i església de Santa Maria, amb vistes a la badia.'], ['17:00', 'Bany a Es Poal o Es Llané.'], ['19:00', 'Posta de sol al passeig.']],
         [['9:30', 'Aparca a l’entrada del poble.'], ['10:00', 'Nucli antic i església de Santa Maria abans que arribi la gent.'], ['11:00', 'Cafè al passeig i Platja Gran.'], ['11:30', 'Surt a peu cap a Portlligat (25 min).'], ['12:00', 'Recull les entrades 30 min abans.'], ['12:30', 'Visita de la Casa-Museu.'], ['13:45', 'Dinar a Portlligat o de tornada al poble.'], ['16:00', 'Camí de ronda cap a Es Llané i Sa Conca i bany.'], ['19:00', 'Posta de sol al passeig.']],
         [['9:30', 'Aparca i passeja pel nucli antic i Santa Maria.'], ['11:00', 'Camí de ronda cap a Es Llané i Sa Conca i bany.'], ['13:30', 'Dinar al poble.'], ['15:15', 'Surt cap a Portlligat (25 min a peu) o mou el cotxe.'], ['15:30', 'Recull les entrades 30 min abans.'], ['16:00', 'Visita de la Casa-Museu.'], ['17:15', 'Badia de Portlligat i, si l’accés ho permet, posta de sol camí del Cap de Creus.'], ['19:30', 'Sopar al passeig.']]],
       'nocar' => 'Sense cotxe', 'nc' => ['Autobús: hi ha línies regulars des de Figueres (amb tren) i des de Barcelona. La parada és a l’entrada del poble, a uns 10 minuts del centre a peu.', 'Tot el pla es fa a peu: centre – Portlligat, 25 min; centre – Es Llané, 10 min; centre – Sa Conca, 25 min.', 'El Cap de Creus queda lluny a peu (2 h 30 – 3 h). En temporada hi ha excursions en barca i llançadora.'], 'nclink' => 'Com arribar-hi i moure’s',
       'rain' => 'Si plou o bufa la tramuntana', 'r' => ['Museu de Cadaqués i galeries d’art del nucli antic.', 'Cales arrecerades del sud, com Sa Conca.', 'Teatre-Museu Dalí de Figueres, a uns 45 minuts amb cotxe.'],
       'more' => 'Per preparar el dia', 'links' => [['parking', 'On aparcar'], ['dali', 'Dalí i Portlligat'], ['beaches', 'Platges i cales'], ['eat', 'On menjar'], ['agenda', 'Agenda']],
       'note' => 'Horaris orientatius. Confirma sempre l’hora de la reserva i els horaris del museu al web oficial.'],
     'en' => ['crumb' => 'In a day', 'h1' => 'Cadaqués in a day', 'lead' => 'The town on foot, a cove and Portlligat. Ordered around your Dalí House time slot, with a car-free version.',
       'before' => 'Before you set off', 'b' => ['Book the Dalí House: there is no entry without a booking. Pick your time and use the matching plan.', 'Arrive early if driving: in summer the car parks fill up by mid-morning.', 'Comfortable shoes: steep slate streets and pebble coves.', 'In a strong tramontana, choose the southern coves and leave Cap de Creus for another day.'],
       'pick' => 'What time is your Dalí House visit?', 'tabs' => ['Morning', 'Midday', 'Afternoon'],
       'plans' => [
         [['9:00', 'Park in Portlligat or in town and walk 25 min along the Sant Baldiri path.'], ['9:30', 'Collect your tickets 30 min before your slot.'], ['10:00', 'Visit the Dalí House (about 1 h).'], ['11:15', 'Portlligat bay: boats, the island and the olive grove.'], ['12:15', 'Walk back to town and down to the Platja Gran.'], ['13:30', 'Lunch on the seafront or in the old town.'], ['15:30', 'Old town and the church of Santa Maria, with views over the bay.'], ['17:00', 'Swim at Es Poal or Es Llané.'], ['19:00', 'Sunset on the promenade.']],
         [['9:30', 'Park at the edge of town.'], ['10:00', 'Old town and Santa Maria church before the crowds.'], ['11:00', 'Coffee on the promenade and the Platja Gran.'], ['11:30', 'Walk to Portlligat (25 min).'], ['12:00', 'Collect your tickets 30 min before.'], ['12:30', 'Visit the Dalí House.'], ['13:45', 'Lunch in Portlligat or back in town.'], ['16:00', 'Coastal path to Es Llané and Sa Conca and a swim.'], ['19:00', 'Sunset on the promenade.']],
         [['9:30', 'Park and stroll through the old town and Santa Maria.'], ['11:00', 'Coastal path to Es Llané and Sa Conca and a swim.'], ['13:30', 'Lunch in town.'], ['15:15', 'Head to Portlligat (25 min on foot) or move the car.'], ['15:30', 'Collect your tickets 30 min before.'], ['16:00', 'Visit the Dalí House.'], ['17:15', 'Portlligat bay and, if access allows, sunset on the way to Cap de Creus.'], ['19:30', 'Dinner on the seafront.']]],
       'nocar' => 'Without a car', 'nc' => ['Bus: regular services run from Figueres (with train connections) and from Barcelona. The stop is at the edge of town, about 10 minutes’ walk from the centre.', 'The whole plan works on foot: centre to Portlligat 25 min; centre to Es Llané 10 min; centre to Sa Conca 25 min.', 'Cap de Creus is far on foot (2 h 30 – 3 h). In season there are boat trips and a shuttle.'], 'nclink' => 'Getting here and around',
       'rain' => 'If it rains or the tramontana blows', 'r' => ['Museu de Cadaqués and the art galleries of the old town.', 'Sheltered southern coves such as Sa Conca.', 'The Dalí Theatre-Museum in Figueres, about 45 minutes by car.'],
       'more' => 'To plan your day', 'links' => [['parking', 'Where to park'], ['dali', 'Dalí and Portlligat'], ['beaches', 'Beaches and coves'], ['eat', 'Where to eat'], ['agenda', 'What’s on']],
       'note' => 'Times are indicative. Always check your booking time and the museum’s opening hours on the official website.'],
     'fr' => ['crumb' => 'En une journée', 'h1' => 'Cadaqués en une journée', 'lead' => 'Le village à pied, une crique et Portlligat. Organisé selon votre créneau à la Maison Dalí, avec une version sans voiture.',
       'before' => 'Avant de partir', 'b' => ['Réservez la Maison Dalí : sans réservation, pas d’entrée. Choisissez l’heure et suivez le programme correspondant.', 'Arrivez tôt en voiture : en été, les parkings sont pleins en milieu de matinée.', 'Chaussures confortables : rues en ardoise pentues et criques de galets.', 'Par forte tramontane, préférez les criques du sud et gardez le cap de Creus pour un autre jour.'],
       'pick' => 'À quelle heure est votre visite de la Maison Dalí ?', 'tabs' => ['Le matin', 'À midi', 'L’après-midi'],
       'plans' => [
         [['9:00', 'Garez-vous à Portlligat ou au village et marchez 25 min par le chemin de Sant Baldiri.'], ['9:30', 'Retirez vos billets 30 min avant votre créneau.'], ['10:00', 'Visite de la Maison Dalí (environ 1 h).'], ['11:15', 'Baie de Portlligat : barques, l’île et l’oliveraie.'], ['12:15', 'Retour à pied au village et descente à la Platja Gran.'], ['13:30', 'Déjeuner sur le front de mer ou dans le vieux village.'], ['15:30', 'Vieux village et église Santa Maria, avec vue sur la baie.'], ['17:00', 'Baignade à Es Poal ou Es Llané.'], ['19:00', 'Coucher de soleil sur la promenade.']],
         [['9:30', 'Garez-vous à l’entrée du village.'], ['10:00', 'Vieux village et église Santa Maria avant la foule.'], ['11:00', 'Café sur la promenade et Platja Gran.'], ['11:30', 'Partez à pied vers Portlligat (25 min).'], ['12:00', 'Retirez vos billets 30 min avant.'], ['12:30', 'Visite de la Maison Dalí.'], ['13:45', 'Déjeuner à Portlligat ou au village.'], ['16:00', 'Sentier côtier vers Es Llané et Sa Conca, et baignade.'], ['19:00', 'Coucher de soleil sur la promenade.']],
         [['9:30', 'Garez-vous et flânez dans le vieux village et à Santa Maria.'], ['11:00', 'Sentier côtier vers Es Llané et Sa Conca, et baignade.'], ['13:30', 'Déjeuner au village.'], ['15:15', 'Partez vers Portlligat (25 min à pied) ou déplacez la voiture.'], ['15:30', 'Retirez vos billets 30 min avant.'], ['16:00', 'Visite de la Maison Dalí.'], ['17:15', 'Baie de Portlligat et, si l’accès le permet, coucher de soleil en route vers le cap de Creus.'], ['19:30', 'Dîner sur le front de mer.']]],
       'nocar' => 'Sans voiture', 'nc' => ['Bus : des lignes régulières relient Figueres (correspondance train) et Barcelone. L’arrêt est à l’entrée du village, à 10 minutes à pied du centre.', 'Tout le programme se fait à pied : centre – Portlligat 25 min ; centre – Es Llané 10 min ; centre – Sa Conca 25 min.', 'Le cap de Creus est loin à pied (2 h 30 – 3 h). En saison, il y a des excursions en bateau et une navette.'], 'nclink' => 'Venir et se déplacer',
       'rain' => 'S’il pleut ou si la tramontane souffle', 'r' => ['Museu de Cadaqués et galeries d’art du vieux village.', 'Criques abritées du sud, comme Sa Conca.', 'Théâtre-Musée Dalí de Figueres, à environ 45 minutes en voiture.'],
       'more' => 'Pour préparer la journée', 'links' => [['parking', 'Où se garer'], ['dali', 'Dalí et Portlligat'], ['beaches', 'Plages et criques'], ['eat', 'Où manger'], ['agenda', 'Agenda']],
       'note' => 'Horaires indicatifs. Vérifiez toujours l’heure de votre réservation et les horaires du musée sur le site officiel.'],
    ];
    $d = cqs_m_t($D);
    $tabs = ''; $plans = '';
    foreach ($d['plans'] as $i => $p) {
        $tabs .= '<button type="button" class="cqm-chip" data-p="'.$i.'" aria-pressed="'.($i ? 'false' : 'true').'">'.cqs_m_e($d['tabs'][$i]).'</button>';
        $plans .= '<ol class="cqm-plan" data-p="'.$i.'"'.($i ? ' hidden' : '').'>'; foreach ($p as $s) $plans .= '<li><b>'.cqs_m_e($s[0]).'</b>'.cqs_m_e($s[1]).'</li>'; $plans .= '</ol>';
    }
    $ul = fn($a) => '<ul>'.implode('', array_map(fn($x) => '<li>'.cqs_m_e($x).'</li>', $a)).'</ul>';
    $links = ''; foreach ($d['links'] as $x) if ($u = cqs_m_url($x[0])) $links .= '<a href="'.esc_url($u).'"><strong>'.cqs_m_e($x[1]).' →</strong></a>';
    return cqs_m_head($d['crumb'], $d['h1'], $d['lead'])
        .cqs_m_band('<div class="cqm-box cqm-quick"><h2 class="wp-block-heading ssi-h2">'.cqs_m_e($d['before']).'</h2>'.$ul($d['b']).'</div>')
        .cqs_m_band('<h2 class="wp-block-heading ssi-h2">'.cqs_m_e($d['pick']).'</h2><div class="cqm-tabs" role="group">'.$tabs.'</div><div class="cqm-box">'.$plans.'</div><p class="cqm-note">'.cqs_m_e($d['note']).'</p>'
            .'<script>(function(){var b=[].slice.call(document.querySelectorAll(".cqm-tabs .cqm-chip")),p=document.querySelectorAll(".cqm-plan");b.forEach(function(x){x.addEventListener("click",function(){var i=x.getAttribute("data-p");b.forEach(function(y){y.setAttribute("aria-pressed",y===x?"true":"false");});[].forEach.call(p,function(o){o.hidden=o.getAttribute("data-p")!==i;});});});})();</script>', 'ssi-soft')
        .cqs_m_band('<div class="cqm-steps"><div class="cqm-step"><h3>'.cqs_m_e($d['nocar']).'</h3>'.$ul($d['nc']).'<p><a href="'.esc_url(cqs_m_url('transport')).'">'.cqs_m_e($d['nclink']).' →</a></p></div><div class="cqm-step"><h3>'.cqs_m_e($d['rain']).'</h3>'.$ul($d['r']).'</div></div>')
        .cqs_m_band('<h2 class="wp-block-heading ssi-h2">'.cqs_m_e($d['more']).'</h2><div class="cqm-promo">'.$links.'</div>', 'ssi-soft');
}

/* «Barrios» con mapa */
function cqs_m_barrios() {
    $B = [ // [clave, nombres en OpenStreetMap para el punto del mapa, coordenadas de respaldo o null]
        ['vila', ['Església de Santa Maria', 'Església de Santa Maria de Cadaqués', 'esglesia-de-santa-maria', 'iglesia-de-santa-maria', 'esglesia-de-santa-maria-de-cadaques'], [42.28893, 3.27968]],
        ['riba', ['Platja Gran', 'platja-gran'], [SSI_LAT0, SSI_LNG0]],
        ['poal', ['Es Poal', 'platja-des-poal'], null],
        ['llane', ['Es Llané Gran', 'es-llane-gran'], null],
        ['conca', ['Sa Conca', 'sa-conca'], null],
        ['riera', ['Parking Saba Riera Sant Vicenç Cadaqués', 'parking-saba-riera-sant-vicenc-cadaques'], null],
        ['alguer', ['Port Alguer', 'platja-de-port-alguer', 'port-alguer'], null],
        ['portlligat', ['Portlligat', 'platja-de-portlligat'], null],
    ];
    $X = [
     'es' => ['crumb' => 'Barrios', 'h1' => 'Barrios de Cadaqués', 'lead' => 'Cadaqués es pequeño, pero cada zona tiene su carácter: del casco antiguo en lo alto a la bahía de Portlligat. Así se reparte el pueblo.', 'map' => 'Mapa de los barrios', 'mapnote' => 'Puntos orientativos sobre OpenStreetMap. Pulsa un punto para leer sobre ese barrio.', 'walk' => 'A pie desde la Platja Gran', 'see' => 'Qué ver',
       'b' => ['vila' => ['El casco antiguo', 'Calles de pizarra en cuesta que suben hasta la iglesia de Santa Maria. Casas encaladas, escaleras y rincones sin coches. Es el corazón del pueblo, con vecinos todo el año.', 'Iglesia de Santa Maria y su retablo, Portal de Mont, miradores sobre la bahía.'],
               'riba' => ['Sa Riba, el paseo y la Platja Gran', 'El frente marítimo y la plaza del centro: barcas varadas, terrazas, el Casino y la vida de cada día. Aquí empiezan casi todas las visitas.', 'Platja Gran, Es Baluard, Plaça del Doctor Pont.'],
               'poal' => ['Es Poal y Es Pianc', 'Un rincón marinero pegado al casco antiguo, con casas casi tocando el agua. Desde aquí la orilla sigue hacia Ses Oliveres, el Ros y S’Aranella.', 'Calitas tranquilas y buenas para niños; paseo hasta S’Aranella.'],
               'llane' => ['Es Llané', 'Al sur del centro, la zona de veraneo de principios del siglo XX. La familia Dalí tenía aquí su casa de verano.', 'Es Llané Gran y Es Llané Petit, vistas al pueblo.'],
               'conca' => ['Es Sortell y Sa Conca', 'Más allá de Es Llané, casas dispersas junto al camino de ronda que lleva a Cala Nans. Ambiente tranquilo y calas abrigadas.', 'Sa Conca, la pequeña península de Es Sortell, camino de Cala Nans.'],
               'riera' => ['La Riera y la entrada del pueblo', 'Por donde se llega desde Roses: aparcamientos, la parada del autobús y comercios del día a día. Práctico para dejar el coche y entrar a pie.', 'Aparcamientos, supermercados y servicios.'],
               'alguer' => ['Port Alguer', 'Una pequeña cala al norte del centro, camino de Portlligat, con casas de pescadores y barcas.', 'La cala y el camino hacia Portlligat.'],
               'portlligat' => ['Portlligat', 'La bahía cerrada por una isla donde vivieron Dalí y Gala. Pescadores, olivos y la Casa-Museu. Puerta de entrada al Cap de Creus.', 'Casa-Museu Dalí, la bahía y el GR 11 hacia el cabo.']]],
     'ca' => ['crumb' => 'Barris', 'h1' => 'Barris de Cadaqués', 'lead' => 'Cadaqués és petit, però cada zona té el seu caràcter: del nucli antic, a dalt, a la badia de Portlligat. Així es reparteix el poble.', 'map' => 'Mapa dels barris', 'mapnote' => 'Punts orientatius sobre OpenStreetMap. Clica un punt per llegir sobre aquell barri.', 'walk' => 'A peu des de la Platja Gran', 'see' => 'Què veure',
       'b' => ['vila' => ['El nucli antic', 'Carrers de pissarra en pendent que pugen fins a l’església de Santa Maria. Cases emblanquinades, escales i racons sense cotxes. És el cor del poble, amb veïns tot l’any.', 'Església de Santa Maria i el seu retaule, Portal de Mont, miradors sobre la badia.'],
               'riba' => ['Sa Riba, el passeig i la Platja Gran', 'El front marítim i la plaça del centre: barques varades, terrasses, el Casino i la vida de cada dia. Aquí comencen gairebé totes les visites.', 'Platja Gran, Es Baluard, plaça del Doctor Pont.'],
               'poal' => ['Es Poal i Es Pianc', 'Un racó mariner tocant al nucli antic, amb cases gairebé dins l’aigua. D’aquí la riba continua cap a Ses Oliveres, el Ros i S’Aranella.', 'Caletes tranquil·les i bones per a nens; passeig fins a S’Aranella.'],
               'llane' => ['Es Llané', 'Al sud del centre, la zona d’estiueig de principis del segle XX. La família Dalí hi tenia la casa d’estiu.', 'Es Llané Gran i Es Llané Petit, vistes al poble.'],
               'conca' => ['Es Sortell i Sa Conca', 'Més enllà d’Es Llané, cases disperses al costat del camí de ronda que porta a Cala Nans. Ambient tranquil i cales arrecerades.', 'Sa Conca, la petita península d’Es Sortell, camí de Cala Nans.'],
               'riera' => ['La Riera i l’entrada del poble', 'Per on s’arriba des de Roses: aparcaments, la parada de l’autobús i comerços del dia a dia. Pràctic per deixar el cotxe i entrar a peu.', 'Aparcaments, supermercats i serveis.'],
               'alguer' => ['Port Alguer', 'Una petita cala al nord del centre, camí de Portlligat, amb cases de pescadors i barques.', 'La cala i el camí cap a Portlligat.'],
               'portlligat' => ['Portlligat', 'La badia tancada per una illa on van viure Dalí i Gala. Pescadors, oliveres i la Casa-Museu. Porta d’entrada al Cap de Creus.', 'Casa-Museu Dalí, la badia i el GR 11 cap al cap.']]],
     'en' => ['crumb' => 'Neighbourhoods', 'h1' => 'Neighbourhoods of Cadaqués', 'lead' => 'Cadaqués is small, but each area has its own character, from the old town on the hill to Portlligat bay. This is how the town fits together.', 'map' => 'Neighbourhood map', 'mapnote' => 'Approximate points on OpenStreetMap. Tap a point to read about that area.', 'walk' => 'Walk from the Platja Gran', 'see' => 'What to see',
       'b' => ['vila' => ['The old town', 'Steep slate streets climbing to the church of Santa Maria. Whitewashed houses, steps and car-free corners. The heart of the town, lived in all year.', 'Santa Maria church and its altarpiece, Portal de Mont, viewpoints over the bay.'],
               'riba' => ['Sa Riba, the seafront and the Platja Gran', 'The waterfront and central square: beached boats, terraces, the Casino and everyday life. Almost every visit starts here.', 'Platja Gran, Es Baluard, Plaça del Doctor Pont.'],
               'poal' => ['Es Poal and Es Pianc', 'A seafaring corner next to the old town, with houses almost touching the water. From here the shore continues to Ses Oliveres, el Ros and S’Aranella.', 'Quiet little coves, good for children; walk to S’Aranella.'],
               'llane' => ['Es Llané', 'South of the centre, the early-20th-century summer quarter. The Dalí family had its summer house here.', 'Es Llané Gran and Es Llané Petit, views of the town.'],
               'conca' => ['Es Sortell and Sa Conca', 'Beyond Es Llané, scattered houses along the coastal path to Cala Nans. Quiet, with sheltered coves.', 'Sa Conca, the small Es Sortell peninsula, the path to Cala Nans.'],
               'riera' => ['La Riera and the way into town', 'Where you arrive from Roses: car parks, the bus stop and everyday shops. Handy for leaving the car and walking in.', 'Car parks, supermarkets and services.'],
               'alguer' => ['Port Alguer', 'A small cove north of the centre, on the way to Portlligat, with fishermen’s houses and boats.', 'The cove and the path to Portlligat.'],
               'portlligat' => ['Portlligat', 'The island-sheltered bay where Dalí and Gala lived. Fishermen, olive trees and the Dalí House. The gateway to Cap de Creus.', 'Dalí House, the bay and the GR 11 towards the cape.']]],
     'fr' => ['crumb' => 'Quartiers', 'h1' => 'Quartiers de Cadaqués', 'lead' => 'Cadaqués est petit, mais chaque quartier a son caractère, du vieux village perché à la baie de Portlligat. Voici comment s’organise le village.', 'map' => 'Carte des quartiers', 'mapnote' => 'Points indicatifs sur OpenStreetMap. Touchez un point pour lire la description du quartier.', 'walk' => 'À pied depuis la Platja Gran', 'see' => 'À voir',
       'b' => ['vila' => ['Le vieux village', 'Des rues en ardoise pentues qui montent jusqu’à l’église Santa Maria. Maisons blanchies, escaliers et recoins sans voitures. Le cœur du village, habité toute l’année.', 'Église Santa Maria et son retable, Portal de Mont, belvédères sur la baie.'],
               'riba' => ['Sa Riba, la promenade et la Platja Gran', 'Le front de mer et la place centrale : barques échouées, terrasses, le Casino et la vie quotidienne. Presque toutes les visites commencent ici.', 'Platja Gran, Es Baluard, Plaça del Doctor Pont.'],
               'poal' => ['Es Poal et Es Pianc', 'Un coin marin collé au vieux village, aux maisons presque dans l’eau. De là, le rivage continue vers Ses Oliveres, el Ros et S’Aranella.', 'Petites criques calmes, idéales avec des enfants ; balade jusqu’à S’Aranella.'],
               'llane' => ['Es Llané', 'Au sud du centre, le quartier de villégiature du début du XXe siècle. La famille Dalí y avait sa maison d’été.', 'Es Llané Gran et Es Llané Petit, vue sur le village.'],
               'conca' => ['Es Sortell et Sa Conca', 'Au-delà d’Es Llané, des maisons éparses le long du sentier côtier vers Cala Nans. Calme et criques abritées.', 'Sa Conca, la petite presqu’île d’Es Sortell, le chemin de Cala Nans.'],
               'riera' => ['La Riera et l’entrée du village', 'Là où l’on arrive depuis Roses : parkings, arrêt de bus et commerces du quotidien. Pratique pour laisser la voiture et entrer à pied.', 'Parkings, supermarchés et services.'],
               'alguer' => ['Port Alguer', 'Une petite crique au nord du centre, en direction de Portlligat, avec maisons de pêcheurs et barques.', 'La crique et le chemin vers Portlligat.'],
               'portlligat' => ['Portlligat', 'La baie fermée par une île où vécurent Dalí et Gala. Pêcheurs, oliviers et la Maison Dalí. Porte d’entrée du cap de Creus.', 'Maison Dalí, la baie et le GR 11 vers le cap.']]],
    ];
    $x = cqs_m_t($X);
    $fixed = (array)get_option('cqs_m_bgeo', []); // coordenadas revisadas a mano (si las hay)
    $beach = cqs_m_geo(['Platja Gran', 'platja-gran']) ?: [SSI_LAT0, SSI_LNG0];
    $cards = ''; $pts = [];
    foreach ($B as [$k, $names, $fb]) {
        $ll = $fixed[$k] ?? (cqs_m_geo($names) ?: $fb); $b = $x['b'][$k];
        if ($ll) $pts[] = [$ll[0], $ll[1], $b[0], $k];
        $w = $ll && $k !== 'riba' ? cqs_m_walk($beach, $ll) : '';
        $cards .= '<div class="cqm-step" id="b-'.$k.'"><h3>'.cqs_m_e($b[0]).'</h3><p>'.cqs_m_e($b[1]).'</p><p class="cqm-note"><strong>'.cqs_m_e($x['see']).':</strong> '.cqs_m_e($b[2]).($w ? '<br><strong>'.cqs_m_e($x['walk']).':</strong> '.cqs_m_e($w) : '').'</p></div>';
    }
    $map = '<div class="cqm-map" id="cqm-bmap" data-p="'.esc_attr(wp_json_encode($pts)).'" role="img" aria-label="'.esc_attr($x['map']).'"></div><p class="cqm-note">'.cqs_m_e($x['mapnote']).'</p>'
        .'<script>(function(){var box=document.getElementById("cqm-bmap");if(!box)return;var B="/wp-content/plugins/cadaques-si/assets/leaflet/";function go(){var L=window.SSI_L||window.L,p=JSON.parse(box.getAttribute("data-p")||"[]");var m=L.map(box,{scrollWheelZoom:false});'
        .'L.tileLayer("https://tile.openstreetmap.org/{z}/{x}/{y}.png",{maxZoom:19,attribution:"© <a href=\"https://www.openstreetmap.org/copyright\">OpenStreetMap</a>"}).addTo(m);var g=[];p.forEach(function(q){var mk=L.circleMarker([q[0],q[1]],{radius:9,weight:3,color:"#fff",fillColor:"#0b5d7a",fillOpacity:1}).addTo(m);mk.bindTooltip(q[2],{permanent:true,direction:"right",offset:[8,0]});mk.on("click",function(){var e=document.getElementById("b-"+q[3]);if(e)e.scrollIntoView({behavior:"smooth"});});g.push([q[0],q[1]]);});if(g.length)m.fitBounds(g,{padding:[40,40]});}'
        .'function load(){if(window.SSI_L||window.L)return go();var c=document.createElement("link");c.rel="stylesheet";c.href=B+"leaflet.css?ver=1.9.4";document.head.appendChild(c);var s=document.createElement("script");s.src=B+"leaflet.js?ver=1.9.4";s.onload=go;document.head.appendChild(s);}'
        .'if("IntersectionObserver" in window){var io=new IntersectionObserver(function(e){if(e[0].isIntersecting){io.disconnect();load();}},{rootMargin:"300px"});io.observe(box);}else load();})();</script>';
    return cqs_m_head($x['crumb'], $x['h1'], $x['lead']).cqs_m_band('<h2 class="wp-block-heading ssi-h2">'.cqs_m_e($x['map']).'</h2>'.$map)
        .cqs_m_band('<div class="cqm-steps">'.$cards.'</div>', 'ssi-soft');
}

/* ---------- 9. Pie: un solo bloque de otras guías y el botón comercial a la página de servicios de Guias.ai ---------- */
add_action('template_redirect', function () {
    if (!cqs_m_on() || is_admin() || wp_doing_ajax() || is_feed()) return;
    ob_start(function ($h) {
        if (stripos($h, '<html') === false) return $h;
        $h = str_replace('class="gai-btn" href="https://guias.ai/es/?origen=cadaques.si"', 'class="gai-btn" href="https://guias.ai/es/servicios/?origen=cadaques.si"', $h);
        $h = preg_replace('#(directorist-listing-card-address">(?:(?!</li>).)*?),\s*Spain(\s*</li>)#s', '$1$2', $h);
        if (cqs_m_prev()) // vista previa: los enlaces internos conservan el parámetro para poder navegar
            $h = preg_replace_callback('#href="(https://cadaques\.si/(?!wp-content|wp-json|wp-admin|feed)[^"\#?]*)(\?[^"\#]*)?(\#[^"]*)?"#', function ($m) {
                return 'href="'.$m[1].(!empty($m[2]) ? $m[2].'&amp;' : '?').'cqprev='.CQS_M_TOKEN.($m[3] ?? '').'"';
            }, $h);
        return $h;
    });
}, 5);
