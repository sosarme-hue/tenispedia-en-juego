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
        if ($f) { $r = $f[0]; $tw = ucwords(mb_strtolower($r['town'])); if (stripos($tw, 'Cadaq') === 0) $tw = 'Cadaqués'; return [ucwords(mb_strtolower($r['name'])), $r['addr'], $r['tel'], $r['hours'], $tw]; }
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

/* ---------- 2. Título de la portada ---------- */
add_filter('pre_get_document_title', function ($t) {
    if (!cqs_m_on() || (!is_front_page() && cqs_m_key()[0] !== 'home')) return $t;
    return cqs_m_t(['es' => 'Guía de Cadaqués | Qué ver, calas y cómo llegar', 'ca' => 'Guia de Cadaqués | Què veure, cales i com arribar-hi',
                    'en' => 'Cadaqués guide | What to see, coves and getting there', 'fr' => 'Guide de Cadaqués | Que voir, criques et comment venir']);
}, 999);

/* ---------- 3. Directorio: filtros traducidos, kilómetros, sin ceros ni fechas confusas en las tarjetas ---------- */
add_filter('gettext', function ($tr, $text, $domain) {
    if ($domain !== 'directorist' || !cqs_m_on()) return $tr;
    static $T = [
        'More Filters' => ['es' => 'Más filtros', 'ca' => 'Més filtres', 'en' => 'More filters', 'fr' => 'Plus de filtres'],
        'Review' => ['es' => 'Valoración', 'ca' => 'Valoració', 'en' => 'Rating', 'fr' => 'Note'],
        'Miles' => ['es' => 'km', 'ca' => 'km', 'en' => 'km', 'fr' => 'km'],
        'Kilometers' => ['es' => 'km', 'ca' => 'km', 'en' => 'km', 'fr' => 'km'],
        'Apply Filters' => ['es' => 'Aplicar filtros', 'ca' => 'Aplica els filtres', 'en' => 'Apply filters', 'fr' => 'Appliquer les filtres'],
        'Clear Filters' => ['es' => 'Borrar filtros', 'ca' => 'Esborra els filtres', 'en' => 'Clear filters', 'fr' => 'Effacer les filtres'],
        'Reset Filters' => ['es' => 'Borrar filtros', 'ca' => 'Esborra els filtres', 'en' => 'Clear filters', 'fr' => 'Effacer les filtres'],
        'Distance' => ['es' => 'Distancia', 'ca' => 'Distància', 'en' => 'Distance', 'fr' => 'Distance'],
    ];
    return isset($T[$text]) ? cqs_m_t($T[$text]) : $tr;
}, 30, 3);
add_filter('option_atbdp_option', function ($o) {
    if (is_array($o) && cqs_m_on()) $o['radius_search_unit'] = 'kilometers';
    return $o;
});

/* ---------- 4. Sin «¿Es tu negocio?» en lugares públicos (aparcamientos, playas, naturaleza, salud pública…) ---------- */
function cqs_m_public_cats() {
    return ['aparcamientos', 'naturaleza-y-rutas', 'playas-y-calas', 'centros-de-salud', 'hospitales', 'urgencias', 'patrimonio-y-monumentos', 'museos',
            'miradores', 'faros', 'iglesias', 'ayuntamiento', 'administracion', 'servicios-publicos', 'bibliotecas', 'policia', 'correos', 'puertos', 'parques'];
}
function cqs_m_is_public($id) {
    $c = wp_get_post_terms($id, 'at_biz_dir-category', ['fields' => 'slugs']);
    return !is_wp_error($c) && array_intersect((array)$c, cqs_m_public_cats());
}
function cqs_m_public_opt($v) {
    if (!cqs_m_on() || !is_singular('at_biz_dir')) return $v;
    $id = get_queried_object_id();
    if ($id && cqs_m_is_public($id)) { $v = (array)$v; $v[] = get_post_field('post_name', $id); }
    return $v;
}
add_filter('option_ssi_public_listings', 'cqs_m_public_opt');
add_filter('default_option_ssi_public_listings', 'cqs_m_public_opt');
add_action('wp_footer', function () {
    if (!cqs_m_on() || !is_singular('at_biz_dir') || !cqs_m_is_public(get_queried_object_id())) return;
    echo "<script>(function(){var b=document.querySelector('.ssi-baja');if(b)b.remove();})();</script>\n";
}, 80);
// El aparcamiento de Portlligat se llamaba en inglés en todas las versiones
add_filter('the_title', function ($t, $id = 0) {
    if (!cqs_m_on() || trim($t) !== 'Portlligat car parking') return $t;
    return cqs_m_t(['es' => 'Aparcamiento de Portlligat', 'ca' => 'Aparcament de Portlligat', 'en' => 'Portlligat car park', 'fr' => 'Parking de Portlligat']);
}, 20, 2);

/* ---------- 5. Estilos ---------- */
add_action('wp_head', function () {
    if (!cqs_m_on()) return; ?>
<style id="cqs-m-css">
.directorist-rating-meta:has(.cq-norev),.directorist-listing-single__info .cq-norev,.directorist-view-count,.directorist-listing-card-posted-on,.directorist-mark-as-favorite__btn{display:none!important}
.cqs-sisters{display:none!important}
.cqm-box{background:#fff;border:1px solid #CFE3F2;border-radius:18px;padding:22px 24px;box-shadow:0 8px 24px -18px rgba(11,37,69,.35);margin:0 0 8px}
.cqm-box h2{margin-top:0}.cqm-k{display:block;font-size:.78rem;letter-spacing:.06em;text-transform:uppercase;color:#0b5d7a;font-weight:700;margin-bottom:4px}
.cqm-steps{display:grid;gap:14px;grid-template-columns:repeat(auto-fit,minmax(230px,1fr));margin:14px 0 0}
.cqm-step{background:#f4f9fc;border-radius:14px;padding:16px 18px;border-top:4px solid var(--eiv-ocre,#c8963e)}
.cqm-step h3{margin:.1rem 0 .4rem;font-size:1.08rem}.cqm-step p,.cqm-step li{font-size:.95rem;margin:.3rem 0}
.cqm-table-wrap{overflow-x:auto;-webkit-overflow-scrolling:touch;margin:12px 0}
.cqm-table{width:100%;border-collapse:collapse;font-size:.95rem;min-width:640px;background:#fff}
.cqm-table th,.cqm-table td{padding:10px 12px;border-bottom:1px solid #DCEAF4;text-align:left;vertical-align:top}
.cqm-table th{background:#eef5f9;color:#0b2545;font-weight:700;white-space:nowrap}
.cqm-table td strong a{color:inherit}
.cqm-note{font-size:.86rem;color:#4a5d6b;margin:.4rem 0 0}
.cqm-chips,.cqm-tabs{display:flex;flex-wrap:wrap;gap:8px;margin:10px 0 12px}
.cqm-chip{border:1px solid #9cc3dd;background:#fff;color:#0b2545;border-radius:999px;padding:6px 14px;font-size:.92rem;cursor:pointer}
.cqm-chip[aria-pressed="true"]{background:#0b5d7a;border-color:#0b5d7a;color:#fff}
.cqm-table tr[hidden]{display:none}
.cqm-tag{display:inline-block;background:#eef5f7;color:#0b5d7a;border-radius:999px;padding:1px 9px;font-size:.8rem;margin:2px 4px 2px 0;white-space:nowrap}
.cqm-plan{list-style:none;padding:0;margin:.6rem 0}
.cqm-plan li{position:relative;padding:0 0 12px 64px;min-height:30px}
.cqm-plan li b{position:absolute;left:0;top:0;font-variant-numeric:tabular-nums;color:#0b5d7a}
.cqm-map{height:420px;border-radius:16px;overflow:hidden;border:1px solid #CFE3F2;margin:10px 0 8px;background:#e8f1f6}
.cqm-promo{display:grid;gap:14px;grid-template-columns:repeat(auto-fit,minmax(220px,1fr))}
.cqm-promo a{display:block;background:#fff;border:1px solid #CFE3F2;border-radius:16px;padding:16px 18px;text-decoration:none;color:#0b2545;border-top:4px solid var(--eiv-mar,#0b5d7a)}
.cqm-promo a strong{display:block;font-size:1.05rem;margin-bottom:4px}.cqm-promo a span{font-size:.92rem;color:#4a5d6b}
.cqm-guardia{border-left:5px solid #1e8449}
.cqm-tl{list-style:none;margin:10px 0;padding:0;border-left:3px solid #CFE3F2}
.cqm-tl li{padding:0 0 12px 18px;position:relative}.cqm-tl li::before{content:"";position:absolute;left:-8px;top:6px;width:13px;height:13px;border-radius:50%;background:#0b5d7a;border:2px solid #fff}
.cqm-tl b{display:inline-block;min-width:78px;color:#0b5d7a}
.cqh-ch{display:grid;gap:18px;margin-top:16px}
.cqh-chap{position:relative;background:#fff;border:1px solid #E3EEF6;border-radius:14px;padding:18px 20px 14px 64px}
.cqh-chap h3{margin:.1rem 0 .5rem;font-size:1.15rem}.cqh-chap p{margin:.4rem 0;line-height:1.6}
.cqh-n{position:absolute;left:18px;top:18px;width:32px;height:32px;border-radius:50%;background:#0b5d7a;color:#fff;font-weight:700;display:flex;align-items:center;justify-content:center}
.cqh-pp{display:grid;gap:16px;grid-template-columns:repeat(auto-fit,minmax(300px,1fr));margin:16px 0}
.cqh-pp--mini{grid-template-columns:repeat(auto-fit,minmax(240px,1fr))}
.cqh-p{display:flex;gap:14px;background:#fff;border:1px solid #E3EEF6;border-radius:14px;padding:16px}
.cqh-p h3{margin:0 0 .2rem;font-size:1.05rem}.cqh-p p{margin:.3rem 0;font-size:.95rem;line-height:1.55}
.cqh-meta{color:#4a5a66;font-size:.88rem!important}
.cqh-ini{flex:0 0 46px;height:46px;border-radius:50%;background:#E8F2F9;color:#0b5d7a;font-weight:700;display:flex;align-items:center;justify-content:center}
.cqh-tag{display:inline-block;background:#F3EBDD;color:#7a5a1e;border-radius:10px;padding:0 8px;font-size:.8rem}.cqh-tag--b{background:#DDF0E6;color:#1d6b43}
@media(max-width:600px){.cqh-chap{padding-left:20px}.cqh-n{position:static;margin-bottom:6px}}
.cqm-quick{border-left:5px solid var(--eiv-ocre,#c8963e)}
.cqm-box .hidden-fields-container{display:none!important}
</style>
<?php }, 20);

/* ---------- 6. Contenido nuevo en las páginas (se añade al mostrarlas; la base de datos no cambia) ---------- */
function cqs_m_after_head($html, $add) {
    $i = strpos($html, 'ssi-pagehead'); if ($i === false) $i = strpos($html, 'ssi-hero'); if ($i === false) return $add.$html;
    $j = strpos($html, '</section>', $i); if ($j === false) return $add.$html;
    $j += 10; return substr($html, 0, $j).$add.substr($html, $j);
}
function cqs_m_before_voice($html, $add) {
    $i = strpos($html, 'cq-joinband'); if ($i === false) return $html.$add;
    $s = strrpos(substr($html, 0, $i), '<section'); return $s === false ? $html.$add : substr($html, 0, $s).$add.substr($html, $s);
}
function cqs_m_band($inner, $cls = '') { return '<section class="wp-block-group alignfull ssi-band ssi-explore '.$cls.'"><div class="wp-block-group ssi-in">'.$inner.'</div></section>'; }

add_filter('the_content', function ($c) {
    if (!cqs_m_on() || !is_singular('page') || !in_the_loop() || !is_main_query()) return $c;
    [$k] = cqs_m_key(); if (!$k) return $c;
    switch ($k) {
        case 'home': return cqs_m_after_head($c, cqs_m_home_promo());
        case 'parking': return cqs_m_after_head($c, cqs_m_parking());
        case 'dali': return cqs_m_after_head($c, cqs_m_dali());
        case 'capcreus': return cqs_m_after_head($c, cqs_m_capcreus());
        case 'beaches': return cqs_m_beaches($c);
        case 'visit': return cqs_m_after_head($c, cqs_m_visit_promo());
        case 'history': return cqs_m_before_voice(cqs_h_replace_intro($c), cqs_m_history().cqs_h_people_teaser());
        case 'pers': return cqs_h_people_page();
        case 'health': return cqs_m_after_head($c, cqs_m_guardia_box());
        case 'add': return cqs_m_after_head($c, cqs_m_quick_add());
        case 'dayplan': return cqs_m_dayplan();
        case 'barrios': return cqs_m_barrios();
    }
    return $c;
}, 50);

/* Portada: planificar la visita */
function cqs_m_home_promo() {
    $t = cqs_m_t(['es' => ['Planifica tu visita', 'Cadaqués en un día', 'Plan según tu hora en la Casa-Museu Dalí, con o sin coche.', 'Dónde aparcar', 'Qué aparcamiento te conviene y cuánto se tarda a pie.', 'Barrios de Cadaqués', 'El pueblo por zonas, con mapa.', 'Farmacia de guardia', 'Qué farmacia está abierta hoy.'],
          'ca' => ['Planifica la visita', 'Cadaqués en un dia', 'Pla segons la teva hora a la Casa-Museu Dalí, amb cotxe o sense.', 'On aparcar', 'Quin aparcament et convé i quant es triga a peu.', 'Barris de Cadaqués', 'El poble per zones, amb mapa.', 'Farmàcia de guàrdia', 'Quina farmàcia és oberta avui.'],
          'en' => ['Plan your visit', 'Cadaqués in a day', 'A plan built around your Dalí House slot, with or without a car.', 'Where to park', 'Which car park suits you and how long the walk is.', 'Neighbourhoods', 'The town area by area, with a map.', 'Duty pharmacy', 'Which pharmacy is open today.'],
          'fr' => ['Préparez votre visite', 'Cadaqués en une journée', 'Un programme selon votre créneau à la Maison Dalí, avec ou sans voiture.', 'Où se garer', 'Quel parking choisir et combien de minutes à pied.', 'Quartiers de Cadaqués', 'Le village par quartiers, avec carte.', 'Pharmacie de garde', 'Quelle pharmacie est ouverte aujourd’hui.']]);
    $cards = [[cqs_m_url('dayplan'), $t[1], $t[2]], [cqs_m_url('parking'), $t[3], $t[4]], [cqs_m_url('barrios'), $t[5], $t[6]]];
    if (cqs_m_guardia_today()) $cards[] = [cqs_m_url('health').'#guardia', $t[7], $t[8]];
    $h = '<h2 class="wp-block-heading ssi-h2">'.cqs_m_e($t[0]).'</h2><div class="cqm-promo">';
    foreach ($cards as $c) if ($c[0]) $h .= '<a href="'.esc_url($c[0]).'"><strong>'.cqs_m_e($c[1]).' →</strong><span>'.cqs_m_e($c[2]).'</span></a>';
    return cqs_m_band($h.'</div>');
}
function cqs_m_visit_promo() {
    $t = cqs_m_t(['es' => ['¿Solo tienes un día?', 'Te proponemos un recorrido ordenado según tu hora en la Casa-Museu Dalí, con versión sin coche.', 'Ver «Cadaqués en un día»', 'Barrios con mapa'],
                  'ca' => ['Només tens un dia?', 'Et proposem un recorregut ordenat segons la teva hora a la Casa-Museu Dalí, amb versió sense cotxe.', 'Mira «Cadaqués en un dia»', 'Barris amb mapa'],
                  'en' => ['Only have one day?', 'Here is a route ordered around your Dalí House time slot, with a car-free version.', 'See “Cadaqués in a day”', 'Neighbourhoods map'],
                  'fr' => ['Vous n’avez qu’une journée ?', 'Voici un itinéraire organisé selon votre créneau à la Maison Dalí, avec une version sans voiture.', 'Voir « Cadaqués en une journée »', 'Quartiers et carte']]);
    return cqs_m_band('<div class="cqm-box cqm-quick"><span class="cqm-k">'.cqs_m_e($t[0]).'</span><p>'.cqs_m_e($t[1]).'</p><p><a class="ssi-btn ssi-btn--ink" href="'.esc_url(cqs_m_url('dayplan')).'">'.cqs_m_e($t[2]).' →</a> <a class="ssi-btn ssi-btn--line" href="'.esc_url(cqs_m_url('barrios')).'">'.cqs_m_e($t[3]).'</a></p></div>');
}

/* Distancia a pie aproximada (línea recta × 1,35 por las calles; 75 m por minuto) */
function cqs_m_walk($a, $b) {
    if (!$a || !$b) return '';
    $r = 6371000; $x = deg2rad($b[1] - $a[1]) * cos(deg2rad(($a[0] + $b[0]) / 2)); $y = deg2rad($b[0] - $a[0]);
    $m = sqrt($x * $x + $y * $y) * $r * 1.35; $min = max(2, (int)round($m / 75));
    if ($min > 40) return cqs_m_t(['es' => 'Lejos: mejor en coche (', 'ca' => 'Lluny: millor amb cotxe (', 'en' => 'Far: better by car (', 'fr' => 'Loin : plutôt en voiture (']).number_format($m / 1000, 1, cqs_m_l() === 'en' ? '.' : ',', '').' km)';
    return $min.' min · '.number_format($m / 1000, 1, cqs_m_l() === 'en' ? '.' : ',', '').' km';
}
function cqs_m_gmaps($ll) { return 'https://www.google.com/maps/dir/?api=1&destination='.$ll[0].','.$ll[1]; }

/* Dónde aparcar: tabla comparativa */
function cqs_m_parking() {
    $t = cqs_m_t(['es' => ['Compara los aparcamientos', 'Elige según adónde vas. Tiempos a pie aproximados, calculados sobre el mapa.', 'Aparcamiento', 'Mejor para', 'A pie al casco antiguo', 'A pie a la Casa-Museu Dalí', 'Tarifa', 'Navegar', 'Google Maps ↗',
                   'Tarifas y plazas cambian por temporada. Confírmalas en el lugar o con el Ayuntamiento (972 25 80 00): ', 'Consulta la tarifa en el lugar'],
          'ca' => ['Compara els aparcaments', 'Tria segons on vas. Temps a peu aproximats, calculats sobre el mapa.', 'Aparcament', 'Millor per a', 'A peu al nucli antic', 'A peu a la Casa-Museu Dalí', 'Tarifa', 'Navegar', 'Google Maps ↗',
                   'Les tarifes i places canvien per temporada. Confirma-les al lloc o amb l’Ajuntament (972 25 80 00): ', 'Consulta la tarifa al lloc'],
          'en' => ['Compare the car parks', 'Choose by where you are heading. Approximate walking times, measured on the map.', 'Car park', 'Best for', 'Walk to the old town', 'Walk to the Dalí House', 'Price', 'Navigate', 'Google Maps ↗',
                   'Prices and spaces change with the season. Check on site or with the Town Council (+34 972 25 80 00): ', 'Check the price on site'],
          'fr' => ['Comparez les parkings', 'Choisissez selon votre destination. Temps à pied approximatifs, mesurés sur la carte.', 'Parking', 'Idéal pour', 'À pied jusqu’au vieux village', 'À pied jusqu’à la Maison Dalí', 'Tarif', 'Itinéraire', 'Google Maps ↗',
                   'Les tarifs et les places changent selon la saison. Vérifiez sur place ou auprès de la mairie (+34 972 25 80 00) : ', 'Tarif affiché sur place']]);
    $best = [
        'portes' => ['es' => 'Visitar el Paratge de Tudela y las calas del Cap de Creus. Está en el cabo, no en el pueblo; acceso en coche regulado en verano', 'ca' => 'Visitar el Paratge de Tudela i les cales del Cap de Creus. És al cap, no al poble; accés amb cotxe regulat a l’estiu', 'en' => 'Visiting the Tudela area and the coves of Cap de Creus. It is out on the cape, not in town; car access is restricted in summer', 'fr' => 'Visiter le site de Tudela et les criques du cap de Creus. Il est sur le cap, pas au village ; accès en voiture réglementé en été'],
        'saba' => ['es' => 'Estar cerca del centro y la Platja Gran. Abierto 24 h; altura máxima unos 2,3 m', 'ca' => 'Ser a prop del centre i la Platja Gran. Obert 24 h; alçada màxima uns 2,3 m', 'en' => 'Being close to the centre and the main beach. Open 24 h; height limit about 2.3 m', 'fr' => 'Être près du centre et de la Platja Gran. Ouvert 24 h ; hauteur maximale env. 2,3 m'],
        'portlligat' => ['es' => 'La visita a la Casa-Museu Dalí y la bahía de Portlligat. Pocas plazas en verano', 'ca' => 'La visita a la Casa-Museu Dalí i la badia de Portlligat. Poques places a l’estiu', 'en' => 'Visiting the Dalí House and Portlligat bay. Few spaces in summer', 'fr' => 'La visite de la Maison Dalí et la baie de Portlligat. Peu de places en été'],
    ];
    $fee = ['saba' => ['es' => 'Por horas (SABA). Cajero o telepeaje', 'ca' => 'Per hores (SABA). Caixer o telepeatge', 'en' => 'Hourly (SABA). Pay machine or toll tag', 'fr' => 'À l’heure (SABA). Caisse ou badge de télépéage']];
    $center = [SSI_LAT0, SSI_LNG0]; $dali = cqs_m_geo(['Casa-Museu Salvador Dalí', 'Casa Salvador Dalí', 'Casa-Museu Dalí', 'Casa Museu Salvador Dalí']) ?: [42.2932, 3.2857];
    $rows = '';
    foreach (get_posts(['post_type' => 'at_biz_dir', 'post_status' => 'publish', 'numberposts' => 20, 'suppress_filters' => true, 'tax_query' => [['taxonomy' => 'at_biz_dir-category', 'field' => 'slug', 'terms' => ['aparcamientos']]]]) as $p) {
        $n = $p->post_title; $k = stripos($n, 'portes') !== false ? 'portes' : (preg_match('/saba|vicen/i', $n) ? 'saba' : (stripos($n, 'portlligat') !== false ? 'portlligat' : ''));
        $lat = (float)get_post_meta($p->ID, '_manual_lat', true); $lng = (float)get_post_meta($p->ID, '_manual_lng', true); $ll = $lat && $lng ? [$lat, $lng] : null;
        $link = function_exists('ssi_xl_permalink') ? ssi_xl_permalink($p->ID, cqs_m_l()) : get_permalink($p);
        $rows .= '<tr><td><strong><a href="'.esc_url($link).'">'.cqs_m_e(get_the_title($p)).'</a></strong></td><td>'.cqs_m_e($k ? cqs_m_t($best[$k]) : '—').'</td><td>'.cqs_m_e(cqs_m_walk($ll, $center) ?: '—').'</td><td>'.cqs_m_e(cqs_m_walk($ll, $dali) ?: '—').'</td><td>'.cqs_m_e(isset($fee[$k]) ? cqs_m_t($fee[$k]) : $t[10]).'</td><td>'.($ll ? '<a href="'.esc_url(cqs_m_gmaps($ll)).'" target="_blank" rel="noopener nofollow">'.cqs_m_e($t[8]).'</a>' : '—').'</td></tr>';
    }
    if (!$rows) return '';
    return cqs_m_band('<h2 class="wp-block-heading ssi-h2">'.cqs_m_e($t[0]).'</h2><p class="ssi-lead-mute">'.cqs_m_e($t[1]).'</p><div class="cqm-table-wrap"><table class="cqm-table"><thead><tr><th>'.cqs_m_e($t[2]).'</th><th>'.cqs_m_e($t[3]).'</th><th>'.cqs_m_e($t[4]).'</th><th>'.cqs_m_e($t[5]).'</th><th>'.cqs_m_e($t[6]).'</th><th>'.cqs_m_e($t[7]).'</th></tr></thead><tbody>'.$rows.'</tbody></table></div><p class="cqm-note">'.cqs_m_e($t[9]).'<a href="https://www.cadaques.cat/" target="_blank" rel="noopener">cadaques.cat ↗</a></p>');
}

/* Dalí y Portlligat: plan en tres pasos */
function cqs_m_dali() {
    $book = cqs_m_t(['es' => 'https://www.salvador-dali.org/es/museos/casa-salvador-dali-portlligat/', 'ca' => 'https://www.salvador-dali.org/ca/museus/casa-salvador-dali-portlligat/', 'en' => 'https://www.salvador-dali.org/en/museums/house-salvador-dali-in-portlligat/', 'fr' => 'https://www.salvador-dali.org/fr/musees/maison-salvador-dali-portlligat/']);
    $t = cqs_m_t([
        'es' => ['Tu visita en tres pasos', '1. Reserva', 'Solo se entra con reserva, en grupos pequeños. En verano, reserva con días o semanas de margen.', 'Reservar en la web oficial ↗', 'Teléfono: 972 25 10 15',
                 '2. Llega con tiempo', 'Recoge las entradas en la taquilla 30 minutos antes de tu hora. A pie desde la Platja Gran son unos 25 minutos por el camino de Sant Baldiri.', 'En coche: el aparcamiento de Portlligat es pequeño. Mejor aparcar en el pueblo y caminar.', 'Comparar aparcamientos',
                 '3. Si no quedan plazas', 'Pasea por la bahía y la isla de Portlligat, que se ven igual desde fuera.', 'Sigue el GR 11 hacia las calas del Cap de Creus.', 'Visita el Teatre-Museu Dalí de Figueres (unos 45 minutos en coche).', 'Plan del día completo'],
        'ca' => ['La visita en tres passos', '1. Reserva', 'Només s’hi entra amb reserva, en grups petits. A l’estiu, reserva amb dies o setmanes de marge.', 'Reserva al web oficial ↗', 'Telèfon: 972 25 10 15',
                 '2. Arriba amb temps', 'Recull les entrades a la taquilla 30 minuts abans de la teva hora. A peu des de la Platja Gran són uns 25 minuts pel camí de Sant Baldiri.', 'Amb cotxe: l’aparcament de Portlligat és petit. Millor aparcar al poble i caminar.', 'Compara els aparcaments',
                 '3. Si no queden places', 'Passeja per la badia i l’illa de Portlligat, que es veuen igual des de fora.', 'Segueix el GR 11 cap a les cales del Cap de Creus.', 'Visita el Teatre-Museu Dalí de Figueres (uns 45 minuts amb cotxe).', 'Pla del dia sencer'],
        'en' => ['Your visit in three steps', '1. Book', 'Entry is by booking only, in small groups. In summer, book days or weeks ahead.', 'Book on the official website ↗', 'Phone: +34 972 25 10 15',
                 '2. Arrive early', 'Collect your tickets at the desk 30 minutes before your slot. On foot from the main beach it is about 25 minutes along the Sant Baldiri path.', 'By car: the Portlligat car park is small. It is easier to park in town and walk.', 'Compare car parks',
                 '3. If it is fully booked', 'Walk around Portlligat bay and its island, which look just the same from outside.', 'Follow the GR 11 to the coves of Cap de Creus.', 'Visit the Dalí Theatre-Museum in Figueres (about 45 minutes by car).', 'Full-day plan'],
        'fr' => ['Votre visite en trois étapes', '1. Réservez', 'L’entrée se fait uniquement sur réservation, en petits groupes. En été, réservez plusieurs jours ou semaines à l’avance.', 'Réserver sur le site officiel ↗', 'Téléphone : +34 972 25 10 15',
                 '2. Arrivez tôt', 'Retirez vos billets au guichet 30 minutes avant votre créneau. À pied depuis la Platja Gran, comptez environ 25 minutes par le chemin de Sant Baldiri.', 'En voiture : le parking de Portlligat est petit. Mieux vaut se garer au village et marcher.', 'Comparer les parkings',
                 '3. S’il n’y a plus de places', 'Promenez-vous autour de la baie et de l’île de Portlligat, aussi belles vues de l’extérieur.', 'Suivez le GR 11 vers les criques du cap de Creus.', 'Visitez le Théâtre-Musée Dalí de Figueres (environ 45 minutes en voiture).', 'Programme de la journée']]);
    return cqs_m_band('<div class="cqm-box"><h2 class="wp-block-heading ssi-h2">'.cqs_m_e($t[0]).'</h2><div class="cqm-steps">'
        .'<div class="cqm-step"><h3>'.cqs_m_e($t[1]).'</h3><p>'.cqs_m_e($t[2]).'</p><p><a class="ssi-btn ssi-btn--ink" href="'.esc_url($book).'" target="_blank" rel="noopener">'.cqs_m_e($t[3]).'</a></p><p class="cqm-note"><a href="tel:+34972251015">'.cqs_m_e($t[4]).'</a></p></div>'
        .'<div class="cqm-step"><h3>'.cqs_m_e($t[5]).'</h3><p>'.cqs_m_e($t[6]).'</p><p>'.cqs_m_e($t[7]).'</p><p><a href="'.esc_url(cqs_m_url('parking')).'">'.cqs_m_e($t[8]).' →</a></p></div>'
        .'<div class="cqm-step"><h3>'.cqs_m_e($t[9]).'</h3><ul><li>'.cqs_m_e($t[10]).'</li><li>'.cqs_m_e($t[11]).'</li><li>'.cqs_m_e($t[12]).'</li></ul><p><a href="'.esc_url(cqs_m_url('dayplan')).'">'.cqs_m_e($t[13]).' →</a></p></div>'
        .'</div></div>');
}

/* Cap de Creus: antes de ir */
function cqs_m_capcreus() {
    $pn = cqs_m_t(['es' => 'https://parcsnaturals.gencat.cat/es/xarxa-de-parcs/cap-creus/', 'ca' => 'https://parcsnaturals.gencat.cat/ca/xarxa-de-parcs/cap-creus/', 'en' => 'https://parcsnaturals.gencat.cat/en/xarxa-de-parcs/cap-creus/', 'fr' => 'https://parcsnaturals.gencat.cat/en/xarxa-de-parcs/cap-creus/']);
    $t = cqs_m_t([
        'es' => ['Antes de ir', 'Acceso en coche', 'En verano y en días de mucha afluencia, el acceso en coche al faro y a las calas puede estar restringido, con lanzadera desde Cadaqués. Consulta el estado del día antes de salir.', 'Estado del acceso (Parc Natural) ↗', 'Lanzadera y avisos (Turisme de Cadaqués) ↗',
                 'Desde Cadaqués, a pie', 'Por Portlligat y el GR 11: Cala Guillola en algo más de una hora; el faro, en unas 2 h 30 – 3 h (ida). Camino de roca y sin sombra: agua, gorra y calzado cerrado.', 'Ver rutas con mapa',
                 'Otras formas de llegar', 'En barca: en temporada salen excursiones desde el puerto de Cadaqués. En bici: carretera estrecha y con desnivel. Con tramontana fuerte, mejor otro día.', 'Teléfono del Parc Natural: 972 19 31 91'],
        'ca' => ['Abans d’anar-hi', 'Accés amb cotxe', 'A l’estiu i els dies de molta afluència, l’accés amb cotxe al far i a les cales pot estar restringit, amb llançadora des de Cadaqués. Consulta l’estat del dia abans de sortir.', 'Estat de l’accés (Parc Natural) ↗', 'Llançadora i avisos (Turisme de Cadaqués) ↗',
                 'Des de Cadaqués, a peu', 'Per Portlligat i el GR 11: Cala Guillola en poc més d’una hora; el far, en unes 2 h 30 – 3 h (anada). Camí de roca i sense ombra: aigua, gorra i calçat tancat.', 'Mira les rutes amb mapa',
                 'Altres maneres d’arribar-hi', 'En barca: en temporada surten excursions des del port de Cadaqués. En bici: carretera estreta i amb desnivell. Amb tramuntana forta, millor un altre dia.', 'Telèfon del Parc Natural: 972 19 31 91'],
        'en' => ['Before you go', 'Access by car', 'In summer and on busy days, car access to the lighthouse and coves may be restricted, with a shuttle from Cadaqués. Check the day’s status before setting off.', 'Access status (Natural Park) ↗', 'Shuttle and notices (Cadaqués Tourist Office) ↗',
                 'From Cadaqués on foot', 'Via Portlligat and the GR 11: Cala Guillola in just over an hour; the lighthouse in about 2 h 30 – 3 h (one way). Rocky path with no shade: take water, a hat and closed shoes.', 'See walks with maps',
                 'Other ways to get there', 'By boat: in season, trips leave from Cadaqués harbour. By bike: narrow road with climbs. In a strong tramontana wind, choose another day.', 'Natural Park phone: +34 972 19 31 91'],
        'fr' => ['Avant de partir', 'Accès en voiture', 'En été et les jours d’affluence, l’accès en voiture au phare et aux criques peut être limité, avec une navette depuis Cadaqués. Vérifiez la situation du jour avant de partir.', 'État de l’accès (Parc naturel) ↗', 'Navette et avis (Office de tourisme) ↗',
                 'Depuis Cadaqués à pied', 'Par Portlligat et le GR 11 : Cala Guillola en un peu plus d’une heure ; le phare en 2 h 30 – 3 h environ (aller). Sentier rocheux sans ombre : eau, casquette et chaussures fermées.', 'Voir les randonnées avec carte',
                 'Autres façons d’y aller', 'En bateau : en saison, des excursions partent du port de Cadaqués. À vélo : route étroite avec dénivelé. Par forte tramontane, choisissez un autre jour.', 'Téléphone du Parc naturel : +34 972 19 31 91']]);
    return cqs_m_band('<div class="cqm-box"><h2 class="wp-block-heading ssi-h2">'.cqs_m_e($t[0]).'</h2><div class="cqm-steps">'
        .'<div class="cqm-step"><h3>'.cqs_m_e($t[1]).'</h3><p>'.cqs_m_e($t[2]).'</p><p><a class="ssi-btn ssi-btn--ink" href="'.esc_url($pn).'" target="_blank" rel="noopener">'.cqs_m_e($t[3]).'</a></p><p><a href="https://www.visitcadaques.org/" target="_blank" rel="noopener">'.cqs_m_e($t[4]).'</a></p></div>'
        .'<div class="cqm-step"><h3>'.cqs_m_e($t[5]).'</h3><p>'.cqs_m_e($t[6]).'</p><p><a href="'.esc_url(cqs_m_url('routes')).'">'.cqs_m_e($t[7]).' →</a></p></div>'
        .'<div class="cqm-step"><h3>'.cqs_m_e($t[8]).'</h3><p>'.cqs_m_e($t[9]).'</p><p class="cqm-note"><a href="tel:+34972193191">'.cqs_m_e($t[10]).'</a></p></div>'
        .'</div></div>');
}

/* Playas y calas: selector en lugar de la lista repetida */
function cqs_m_beaches($c) {
    $t = cqs_m_t(['es' => ['Elige tu cala', 'Filtra por lo que buscas. Cada nombre lleva a su descripción más abajo.', 'Todas', 'Cerca a pie (≤ 15 min)', 'Con niños', 'Días de tramontana', 'Esnórquel', 'Con servicios cerca', 'Playa o cala', 'Zona', 'A pie desde el centro', 'Fondo', 'Servicios', 'Ideal para',
                   'Servicios cerca = bares, restaurantes o paseo a pocos pasos. En ninguna hay socorrismo garantizado todo el año.'],
          'ca' => ['Tria la teva cala', 'Filtra pel que busques. Cada nom porta a la seva descripció més avall.', 'Totes', 'A prop a peu (≤ 15 min)', 'Amb nens', 'Dies de tramuntana', 'Busseig', 'Amb serveis a prop', 'Platja o cala', 'Zona', 'A peu des del centre', 'Fons', 'Serveis', 'Ideal per a',
                   'Serveis a prop = bars, restaurants o passeig a pocs passos. En cap no hi ha socorrisme garantit tot l’any.'],
          'en' => ['Choose your cove', 'Filter by what you are after. Each name links to its description further down.', 'All', 'Short walk (≤ 15 min)', 'With children', 'Tramontana days', 'Snorkelling', 'Services nearby', 'Beach or cove', 'Area', 'Walk from the centre', 'Bottom', 'Services', 'Best for',
                   'Services nearby = bars, restaurants or the promenade a few steps away. None has lifeguards guaranteed all year.'],
          'fr' => ['Choisissez votre crique', 'Filtrez selon vos envies. Chaque nom renvoie à sa description plus bas.', 'Toutes', 'Proche à pied (≤ 15 min)', 'Avec enfants', 'Jours de tramontane', 'Snorkeling', 'Services à proximité', 'Plage ou crique', 'Secteur', 'À pied depuis le centre', 'Fond', 'Services', 'Idéal pour',
                   'Services à proximité = bars, restaurants ou promenade à deux pas. Aucune n’a de surveillance garantie toute l’année.']]);
    $Z = ['c' => ['es' => 'Centro', 'ca' => 'Centre', 'en' => 'Centre', 'fr' => 'Centre'], 'e' => ['es' => 'Este', 'ca' => 'Est', 'en' => 'East', 'fr' => 'Est'], 's' => ['es' => 'Sur', 'ca' => 'Sud', 'en' => 'South', 'fr' => 'Sud'],
          'n' => ['es' => 'Norte', 'ca' => 'Nord', 'en' => 'North', 'fr' => 'Nord'], 'p' => ['es' => 'Cap de Creus', 'ca' => 'Cap de Creus', 'en' => 'Cap de Creus', 'fr' => 'Cap de Creus']];
    $F = ['g' => ['es' => 'Guijarro', 'ca' => 'Còdols', 'en' => 'Pebbles', 'fr' => 'Galets'], 'r' => ['es' => 'Roca', 'ca' => 'Roca', 'en' => 'Rock', 'fr' => 'Rochers'], 'a' => ['es' => 'Arena y grava', 'ca' => 'Sorra i grava', 'en' => 'Sand and gravel', 'fr' => 'Sable et gravier'],
          'gr' => ['es' => 'Guijarro y roca', 'ca' => 'Còdols i roca', 'en' => 'Pebbles and rock', 'fr' => 'Galets et rochers']];
    $S = ['y' => ['es' => 'Sí', 'ca' => 'Sí', 'en' => 'Yes', 'fr' => 'Oui'], 'n' => ['es' => 'No: lleva agua', 'ca' => 'No: porta aigua', 'en' => 'No: bring water', 'fr' => 'Non : prévoyez de l’eau'], 'p' => ['es' => 'Pocos', 'ca' => 'Pocs', 'en' => 'Few', 'fr' => 'Peu']];
    $I = ['kids' => $t[4], 'tram' => $t[5], 'snork' => $t[6], 'quiet' => cqs_m_t(['es' => 'Tranquilidad', 'ca' => 'Tranquil·litat', 'en' => 'Peace and quiet', 'fr' => 'Tranquillité']), 'quick' => cqs_m_t(['es' => 'Baño rápido', 'ca' => 'Bany ràpid', 'en' => 'A quick swim', 'fr' => 'Baignade rapide']), 'views' => cqs_m_t(['es' => 'Vistas al pueblo', 'ca' => 'Vistes al poble', 'en' => 'Views of the town', 'fr' => 'Vue sur le village'])];
    // [nombre, texto del título (h3) al que lleva, zona, minutos, fondo, servicios, ideal]
    $B = [['Platja Gran', 'Platja Gran', 'c', '0–5', 'g', 'y', ['quick', 'kids']], ['Es Poal · Es Pianc', 'Es Poal', 'c', '5', 'g', 'y', ['kids', 'quick']],
          ['Ses Oliveres · Platja del Ros · S’Aranella', 'Ses Oliveres', 'e', '15–30', 'g', 'p', ['quiet', 'kids']], ['Es Llané Gran · Es Llané Petit', 'Es Llané', 's', '10', 'g', 'p', ['views', 'quick']],
          ['Es Sortell · Sa Conca', 'Sa Conca', 's', '20–30', 'gr', 'n', ['tram', 'quiet']], ['Sa Sabolla · Cala Nans', 'Cala Nans', 's', '60–75', 'r', 'n', ['quiet', 'snork']],
          ['Portlligat', 'Portlligat', 'n', '20–30', 'g', 'y', ['kids', 'quiet']], ['S’Alqueria · Sant Lluís', 'Alqueria', 'n', '40–50', 'r', 'n', ['snork', 'quiet']],
          ['Cala Guillola · Cala Bona', 'Guillola', 'p', '70–90', 'a', 'n', ['snork', 'kids']], ['Cala Culip · Jugadora · Fredosa', 'Culip', 'p', '150+', 'r', 'n', ['snork', 'tram']]];
    $rows = '';
    foreach ($B as $b) {
        $min = (int)preg_replace('/\D.*/', '', $b[3]); $tags = $b[6]; if ($min <= 15) $tags[] = 'near'; if ($b[5] === 'y') $tags[] = 'svc';
        $rows .= '<tr data-t="'.esc_attr(implode(' ', array_unique($tags))).'"><td><strong><a href="#" data-goto="'.esc_attr($b[1]).'">'.cqs_m_e($b[0]).'</a></strong></td><td>'.cqs_m_e(cqs_m_t($Z[$b[2]])).'</td><td>'.cqs_m_e($b[3] === '150+' ? '2 h 30+' : $b[3].' min').'</td><td>'.cqs_m_e(cqs_m_t($F[$b[4]])).'</td><td>'.cqs_m_e(cqs_m_t($S[$b[5]])).'</td><td>'
            .implode('', array_map(fn($x) => '<span class="cqm-tag">'.cqs_m_e($I[$x]).'</span>', $b[6])).'</td></tr>';
    }
    $chips = ''; foreach (['all' => $t[2], 'near' => $t[3], 'kids' => $t[4], 'tram' => $t[5], 'snork' => $t[6], 'svc' => $t[7]] as $k => $lab) $chips .= '<button type="button" class="cqm-chip" data-f="'.$k.'" aria-pressed="'.($k === 'all' ? 'true' : 'false').'">'.cqs_m_e($lab).'</button>';
    $sel = cqs_m_band('<h2 class="wp-block-heading ssi-h2" id="elige">'.cqs_m_e($t[0]).'</h2><p class="ssi-lead-mute">'.cqs_m_e($t[1]).'</p><div class="cqm-chips" role="group">'.$chips.'</div>'
        .'<div class="cqm-table-wrap"><table class="cqm-table" id="cqm-beach"><thead><tr><th>'.cqs_m_e($t[8]).'</th><th>'.cqs_m_e($t[9]).'</th><th>'.cqs_m_e($t[10]).'</th><th>'.cqs_m_e($t[11]).'</th><th>'.cqs_m_e($t[12]).'</th><th>'.cqs_m_e($t[13]).'</th></tr></thead><tbody>'.$rows.'</tbody></table></div><p class="cqm-note">'.cqs_m_e($t[14]).'</p>'
        .'<script>(function(){var tb=document.getElementById("cqm-beach");if(!tb)return;var ch=[].slice.call(document.querySelectorAll(".cqm-chips .cqm-chip"));ch.forEach(function(b){b.addEventListener("click",function(){var f=b.getAttribute("data-f");ch.forEach(function(x){x.setAttribute("aria-pressed",x===b?"true":"false");});[].forEach.call(tb.tBodies[0].rows,function(r){r.hidden=f!=="all"&&(" "+r.getAttribute("data-t")+" ").indexOf(" "+f+" ")<0;});});});'
        .'tb.addEventListener("click",function(e){var a=e.target.closest("a[data-goto]");if(!a)return;e.preventDefault();var q=a.getAttribute("data-goto").toLowerCase(),hs=document.querySelectorAll("main h3");for(var i=0;i<hs.length;i++){if(hs[i].closest("#cqm-beach"))continue;if(hs[i].textContent.toLowerCase().indexOf(q)>-1){hs[i].scrollIntoView({behavior:"smooth",block:"start"});return;}}});})();</script>');
    // Quita «Las más conocidas» (repetía las mismas playas que las secciones de abajo) y pone el selector en su lugar
    $n = 0;
    $c2 = preg_replace_callback('#<section[^>]*ssi-explore[^>]*>(?:(?!</section>).)*?gsi-facts(?:(?!</section>).)*</section>#s', function () use ($sel) { return $sel; }, $c, 1, $n);
    return $n ? $c2 : cqs_m_after_head($c, $sel);
}

/* Historia: cronología y artistas */
function cqs_m_history() {
    $T = [
     'es' => ['Cronología de Cadaqués', [['Prehistoria', 'Pastores y agricultores levantan dólmenes y menhires en la sierra de Rodes y el Cap de Creus.'], ['s. VI a. C.', 'Los griegos fundan Empúries, al sur del golfo de Roses; sus barcos frecuentan la costa del cabo.'], ['s. X–XIII', 'El monasterio de Sant Pere de Rodes y los condes de Empúries dominan la península. Cadaqués crece junto a la iglesia.'],
               ['1543', 'Saqueo del pueblo atribuido a la flota de Barbarroja. La iglesia queda muy dañada.'], ['s. XVI–XVII', 'Se rehace la iglesia de Santa Maria y se refuerzan las defensas frente a los corsarios.'], ['1723–1727', 'Pau Costa talla el gran retablo barroco del altar mayor de Santa Maria.'],
               ['Finales del s. XIX', 'La filoxera arruina las viñas. Muchos vecinos emigran a Cuba y América; algunos vuelven y construyen casas de indianos.'], ['1910', 'Picasso pasa el verano en Cadaqués, invitado por el pintor Ramon Pichot.'], ['1930', 'Dalí y Gala compran la primera barraca de Portlligat.'],
               ['1958–1968', 'Marcel Duchamp veranea cada año en el pueblo.'], ['1997', 'Abre al público la Casa-Museu Salvador Dalí de Portlligat.'], ['1998', 'Se declara el Parque Natural del Cap de Creus, el primero marítimo-terrestre de Cataluña.']],
              'Los artistas, de cerca', [['Ramon Pichot y el verano de 1910', 'La familia Pichot, amiga de los Dalí, tenía casa en Es Sortell. Ramon Pichot invitó a Picasso, que pasó aquí el verano de 1910 con Fernande Olivier y pintó en el pueblo algunas obras de su etapa cubista. André Derain se les unió unas semanas.'],
               ['Lorca en casa de los Dalí', 'Federico García Lorca visitó a Salvador Dalí en Cadaqués en los años veinte y se alojó en la casa familiar de Es Llané. De aquellas estancias quedan cartas, dibujos y la «Oda a Salvador Dalí».'],
               ['Duchamp y el ajedrez', 'Marcel Duchamp veraneó en Cadaqués desde finales de los años cincuenta hasta 1968. Era habitual verlo jugar al ajedrez en el bar Meliton, en el paseo.'],
               ['Un pueblo de galerías', 'Tras ellos llegaron artistas, galeristas y coleccionistas de toda Europa. Por eso Cadaqués tiene hoy más galerías de arte de las que le corresponderían por tamaño.']], 'Cronología orientativa a partir de fuentes de divulgación. Si ves un error, propón una corrección'],
     'ca' => ['Cronologia de Cadaqués', [['Prehistòria', 'Pastors i pagesos aixequen dòlmens i menhirs a la serra de Rodes i al Cap de Creus.'], ['s. VI aC', 'Els grecs funden Empúries, al sud del golf de Roses; els seus vaixells freqüenten la costa del cap.'], ['s. X–XIII', 'El monestir de Sant Pere de Rodes i els comtes d’Empúries dominen la península. Cadaqués creix al voltant de l’església.'],
               ['1543', 'Saqueig del poble atribuït a la flota de Barbarossa. L’església en surt molt malmesa.'], ['s. XVI–XVII', 'Es refà l’església de Santa Maria i es reforcen les defenses contra els corsaris.'], ['1723–1727', 'Pau Costa talla el gran retaule barroc de l’altar major de Santa Maria.'],
               ['Finals del s. XIX', 'La fil·loxera arruïna les vinyes. Molts veïns emigren a Cuba i Amèrica; alguns tornen i construeixen cases d’indians.'], ['1910', 'Picasso passa l’estiu a Cadaqués, convidat pel pintor Ramon Pichot.'], ['1930', 'Dalí i Gala compren la primera barraca de Portlligat.'],
               ['1958–1968', 'Marcel Duchamp estiueja cada any al poble.'], ['1997', 'Obre al públic la Casa-Museu Salvador Dalí de Portlligat.'], ['1998', 'Es declara el Parc Natural del Cap de Creus, el primer maritimoterrestre de Catalunya.']],
              'Els artistes, de prop', [['Ramon Pichot i l’estiu de 1910', 'La família Pichot, amiga dels Dalí, tenia casa a Es Sortell. Ramon Pichot hi va convidar Picasso, que hi va passar l’estiu de 1910 amb Fernande Olivier i hi va pintar algunes obres de l’etapa cubista. André Derain s’hi va afegir unes setmanes.'],
               ['Lorca a casa dels Dalí', 'Federico García Lorca va visitar Salvador Dalí a Cadaqués als anys vint i es va allotjar a la casa familiar d’Es Llané. D’aquelles estades en queden cartes, dibuixos i l’«Oda a Salvador Dalí».'],
               ['Duchamp i els escacs', 'Marcel Duchamp va estiuejar a Cadaqués des de finals dels anys cinquanta fins al 1968. Era habitual veure’l jugar a escacs al bar Meliton, al passeig.'],
               ['Un poble de galeries', 'Després d’ells van arribar artistes, galeristes i col·leccionistes de tot Europa. Per això Cadaqués té avui més galeries d’art de les que li correspondrien per mida.']], 'Cronologia orientativa a partir de fonts de divulgació. Si hi veus un error, proposa una correcció'],
     'en' => ['Cadaqués timeline', [['Prehistory', 'Shepherds and farmers raise dolmens and menhirs in the Rodes hills and on Cap de Creus.'], ['6th c. BC', 'Greeks found Empúries, south of the Gulf of Roses; their ships sail along the cape.'], ['10th–13th c.', 'The monastery of Sant Pere de Rodes and the Counts of Empúries rule the peninsula. Cadaqués grows around its church.'],
               ['1543', 'The town is sacked, an attack attributed to Barbarossa’s fleet. The church is badly damaged.'], ['16th–17th c.', 'The church of Santa Maria is rebuilt and defences against corsairs are strengthened.'], ['1723–1727', 'Pau Costa carves the great Baroque altarpiece of Santa Maria.'],
               ['Late 19th c.', 'Phylloxera destroys the vineyards. Many people emigrate to Cuba and the Americas; some return and build “indiano” houses.'], ['1910', 'Picasso spends the summer in Cadaqués, invited by the painter Ramon Pichot.'], ['1930', 'Dalí and Gala buy their first fisherman’s hut in Portlligat.'],
               ['1958–1968', 'Marcel Duchamp spends every summer in the town.'], ['1997', 'The Salvador Dalí House in Portlligat opens to the public.'], ['1998', 'Cap de Creus Natural Park is created, Catalonia’s first land-and-sea park.']],
              'The artists, up close', [['Ramon Pichot and the summer of 1910', 'The Pichot family, friends of the Dalís, had a house at Es Sortell. Ramon Pichot invited Picasso, who spent the summer of 1910 here with Fernande Olivier and painted some of his Cubist works in the town. André Derain joined them for a few weeks.'],
               ['Lorca at the Dalís’', 'Federico García Lorca visited Salvador Dalí in Cadaqués in the 1920s and stayed at the family house at Es Llané. Letters, drawings and the “Ode to Salvador Dalí” remain from those stays.'],
               ['Duchamp and chess', 'Marcel Duchamp spent his summers in Cadaqués from the late 1950s until 1968. He could often be seen playing chess at the Meliton bar on the seafront.'],
               ['A town of galleries', 'Artists, gallery owners and collectors from all over Europe followed. That is why Cadaqués has more art galleries than its size would suggest.']], 'An indicative timeline based on general sources. If you spot an error, suggest a correction'],
     'fr' => ['Chronologie de Cadaqués', [['Préhistoire', 'Bergers et agriculteurs dressent dolmens et menhirs dans la serra de Rodes et au cap de Creus.'], ['VIe s. av. J.-C.', 'Les Grecs fondent Empúries, au sud du golfe de Roses ; leurs navires longent le cap.'], ['Xe–XIIIe s.', 'Le monastère de Sant Pere de Rodes et les comtes d’Empúries dominent la péninsule. Cadaqués grandit autour de son église.'],
               ['1543', 'Sac du village attribué à la flotte de Barberousse. L’église est très endommagée.'], ['XVIe–XVIIe s.', 'L’église Santa Maria est reconstruite et les défenses contre les corsaires renforcées.'], ['1723–1727', 'Pau Costa sculpte le grand retable baroque de Santa Maria.'],
               ['Fin du XIXe s.', 'Le phylloxéra ruine les vignes. Beaucoup d’habitants émigrent à Cuba et en Amérique ; certains reviennent et bâtissent des maisons d’« indianos ».'], ['1910', 'Picasso passe l’été à Cadaqués, invité par le peintre Ramon Pichot.'], ['1930', 'Dalí et Gala achètent leur première cabane de pêcheur à Portlligat.'],
               ['1958–1968', 'Marcel Duchamp passe chaque été au village.'], ['1997', 'La Maison Salvador Dalí de Portlligat ouvre au public.'], ['1998', 'Création du Parc naturel du cap de Creus, le premier parc terrestre et marin de Catalogne.']],
              'Les artistes, de près', [['Ramon Pichot et l’été 1910', 'La famille Pichot, amie des Dalí, avait une maison à Es Sortell. Ramon Pichot y invita Picasso, qui passa l’été 1910 ici avec Fernande Olivier et y peignit plusieurs œuvres cubistes. André Derain les rejoignit quelques semaines.'],
               ['Lorca chez les Dalí', 'Federico García Lorca rendit visite à Salvador Dalí à Cadaqués dans les années 1920 et logea dans la maison familiale d’Es Llané. Il en reste des lettres, des dessins et l’« Ode à Salvador Dalí ».'],
               ['Duchamp et les échecs', 'Marcel Duchamp passa ses étés à Cadaqués de la fin des années 1950 jusqu’en 1968. On le voyait souvent jouer aux échecs au bar Meliton, sur le front de mer.'],
               ['Un village de galeries', 'Artistes, galeristes et collectionneurs de toute l’Europe suivirent. C’est pourquoi Cadaqués compte plus de galeries d’art que sa taille ne le laisserait penser.']], 'Chronologie indicative établie à partir de sources générales. Si vous voyez une erreur, proposez une correction'],
    ];
    $t = cqs_m_t($T);
    $tl = '<ul class="cqm-tl">'; foreach ($t[1] as $r) $tl .= '<li><b>'.cqs_m_e($r[0]).'</b> '.cqs_m_e($r[1]).'</li>'; $tl .= '</ul>';
    $ar = '<div class="cqm-steps">'; foreach ($t[3] as $r) $ar .= '<div class="cqm-step"><h3>'.cqs_m_e($r[0]).'</h3><p>'.cqs_m_e($r[1]).'</p></div>'; $ar .= '</div>';
    return cqs_m_band('<h2 class="wp-block-heading ssi-h2">'.cqs_m_e($t[0]).'</h2>'.$tl.'<p class="cqm-note">'.cqs_m_e($t[4]).' <a href="'.esc_url(cqs_m_url('voice')).'#ficha">→</a></p>', 'ssi-soft')
         .cqs_m_band('<h2 class="wp-block-heading ssi-h2">'.cqs_m_e($t[2]).'</h2>'.$ar);
}

/* «Añade tu negocio»: alta rápida (nombre, categoría y contacto); el resto se completa después */
function cqs_m_quick_add() {
    $ids = (array)get_option('cqs_m_cf7', []); $id = (int)($ids[cqs_m_l()] ?? 0);
    if (!$id || !get_post($id)) return '';
    $t = cqs_m_t(['es' => ['Alta rápida en un minuto', 'Déjanos el nombre del negocio, la categoría y un teléfono o correo. Revisamos los datos, creamos la ficha gratis y te avisamos para completar horario, fotos y servicios. Si prefieres hacerlo todo ahora, usa el formulario completo de abajo.'],
                  'ca' => ['Alta ràpida en un minut', 'Deixa’ns el nom del negoci, la categoria i un telèfon o correu. Revisem les dades, creem la fitxa gratis i t’avisem per completar horari, fotos i serveis. Si prefereixes fer-ho tot ara, fes servir el formulari complet de sota.'],
                  'en' => ['Quick sign-up in one minute', 'Give us the business name, category and a phone number or email. We check the details, create the free listing and get in touch to add opening hours, photos and services. If you would rather do it all now, use the full form below.'],
                  'fr' => ['Inscription rapide en une minute', 'Indiquez le nom du commerce, la catégorie et un téléphone ou un e-mail. Nous vérifions, créons la fiche gratuite et vous recontactons pour compléter horaires, photos et services. Pour tout remplir maintenant, utilisez le formulaire complet ci-dessous.']]);
    return cqs_m_band('<div class="cqm-box cqm-quick" id="alta-rapida"><h2 class="wp-block-heading ssi-h2">'.cqs_m_e($t[0]).'</h2><p>'.cqs_m_e($t[1]).'</p>'.str_replace('&#8212;Please choose an option&#8212;', cqs_m_t(['es' => 'Elige una categoría', 'ca' => 'Tria una categoria', 'en' => 'Choose a category', 'fr' => 'Choisissez une catégorie']), do_shortcode('[contact-form-7 id="'.$id.'"]')).'</div>');
}
// Formularios de alta rápida (uno por idioma), creados una vez
add_action('wp_loaded', function () {
    if (get_option('cqs_m_cf7_v') === '1' || !class_exists('WPCF7_ContactForm') || get_transient('cqs_m_cf7_lock')) return;
    set_transient('cqs_m_cf7_lock', 1, 120);
    $to = get_option('cqs_forms_to') ?: 'info@cadaques.si';
    $L = ['es' => ['Nombre del negocio *', 'Categoría *', '"Restaurante o bar" "Alojamiento" "Tienda" "Servicios" "Salud y bienestar" "Ocio, cultura o excursiones" "Otro"', 'Teléfono o correo *', 'Algo más (opcional)', 'Acepto la <a href="/politica-de-privacidad/" target="_blank">política de privacidad</a>.', 'Enviar el alta'],
          'ca' => ['Nom del negoci *', 'Categoria *', '"Restaurant o bar" "Allotjament" "Botiga" "Serveis" "Salut i benestar" "Lleure, cultura o excursions" "Altres"', 'Telèfon o correu *', 'Alguna cosa més (opcional)', 'Accepto la <a href="/ca/politica-de-privacitat/" target="_blank">política de privacitat</a>.', 'Envia l’alta'],
          'en' => ['Business name *', 'Category *', '"Restaurant or bar" "Accommodation" "Shop" "Services" "Health and wellbeing" "Leisure, culture or tours" "Other"', 'Phone or email *', 'Anything else (optional)', 'I accept the <a href="/en/privacy-policy/" target="_blank">privacy policy</a>.', 'Send'],
          'fr' => ['Nom du commerce *', 'Catégorie *', '"Restaurant ou bar" "Hébergement" "Boutique" "Services" "Santé et bien-être" "Loisirs, culture ou excursions" "Autre"', 'Téléphone ou e-mail *', 'Autre chose (facultatif)', 'J’accepte la <a href="/fr/politique-de-confidentialite/" target="_blank">politique de confidentialité</a>.', 'Envoyer']];
    $ids = [];
    foreach ($L as $l => $x) {
        $form = "<div class=\"ssi-f-row\">\n<div class=\"ssi-f\"><label>{$x[0]} [text* qa-negocio maxlength:120]</label></div>\n<div class=\"ssi-f\"><label>{$x[1]} [select* qa-cat include_blank {$x[2]}]</label></div>\n</div>\n"
              ."<div class=\"ssi-f\"><label>{$x[3]} [text* qa-contacto maxlength:120]</label></div>\n<div class=\"ssi-f\"><label>{$x[4]} [textarea qa-nota maxlength:600 x3]</label></div>\n"
              ."<div class=\"ssi-f ssi-f-acc\">[acceptance qa-ok]{$x[5]}[/acceptance]</div>\n<div class=\"ssi-f-submit\">[submit \"{$x[6]}\"]</div>";
        $f = WPCF7_ContactForm::get_template(['title' => 'Alta rápida ('.$l.')']);
        $f->set_properties(['form' => $form, 'mail' => ['active' => true, 'subject' => '[Cadaqués Sí] Alta rápida: [qa-negocio]', 'sender' => 'Cadaqués Sí <web@cadaques.si>', 'recipient' => $to,
            'body' => "Alta rápida desde cadaques.si ($l)\n\nNegocio: [qa-negocio]\nCategoría: [qa-cat]\nContacto: [qa-contacto]\nNota: [qa-nota]\n", 'additional_headers' => '', 'attachments' => '', 'use_html' => false, 'exclude_blank' => false]]);
        $ids[$l] = (int)$f->save();
    }
    update_option('cqs_m_cf7', $ids, false); update_option('cqs_m_cf7_v', '1', false);
}, 50);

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
    return cqs_m_band('<div class="cqm-box cqm-guardia" id="guardia"><span class="cqm-k">'.cqs_m_e($t[0]).'</span><h2 class="wp-block-heading ssi-h2" style="margin:.2rem 0">'.cqs_m_e($x[0]).'</h2><p>'.cqs_m_e($x[1].(!empty($x[4]) ? ' · '.$x[4] : '')).'</p>'.(!empty($x[3]) ? '<p><b>'.cqs_m_e($x[3]).'</b></p>' : '')
        .(!empty($x[2]) ? '<p><a class="ssi-btn ssi-btn--ink" href="tel:'.esc_attr(preg_replace('/[^0-9+]/', '', $x[2])).'">'.cqs_m_e($t[2].' · '.$x[2]).'</a></p>' : '').'<p class="cqm-note">'.cqs_m_e($t[1]).'</p></div>');
}

/* ---------- 8. Páginas nuevas: «Cadaqués en un día» y «Barrios» ---------- */
function cqs_m_new_pages() {
    return ['dayplan' => ['es' => ['cadaques-en-un-dia', 'Cadaqués en un día'], 'ca' => ['cadaques-en-un-dia-ca', 'Cadaqués en un dia'], 'en' => ['cadaques-in-a-day', 'Cadaqués in a day'], 'fr' => ['cadaques-en-une-journee', 'Cadaqués en une journée']],
            'pers' => ['es' => ['personajes', 'Personajes de Cadaqués'], 'ca' => ['personatges', 'Personatges de Cadaqués'], 'en' => ['famous-people', 'People of Cadaqués'], 'fr' => ['personnages', 'Personnages de Cadaqués']],
            'barrios' => ['es' => ['barrios', 'Barrios de Cadaqués'], 'ca' => ['barris', 'Barris de Cadaqués'], 'en' => ['neighbourhoods', 'Neighbourhoods of Cadaqués'], 'fr' => ['quartiers', 'Quartiers de Cadaqués']]];
}
add_action('wp_loaded', function () {
    $v = 'n6'.(CQS_M_LIVE ? 'L' : ''); if (get_option('cqs_m_pages') === $v || get_transient('cqs_m_pages_lock') || !function_exists('pll_set_post_language')) return;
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
        // Menú principal: «Historia» antes de «Info práctica»
        $hu = cqs_m_url('history');
        if ($hu && ($a = strpos($h, '<header')) !== false && ($b = strpos($h, '</header>', $a)) !== false) {
            $hd = substr($h, $a, $b - $a);
            if (preg_match_all('#<li id="menu-item-\d+" class="menu-item[^"]*"><a href="[^"]*"[^>]*>[^<]*</a></li>#', $hd, $mm, PREG_OFFSET_CAPTURE) && count($mm[0]) >= 3 && strpos(implode('', array_column($mm[0], 0)), 'href="'.$hu.'"') === false) {
                $last = end($mm[0]); $li = '<li class="menu-item menu-item-cqhist"><a href="'.esc_url($hu).'">'.esc_html(cqs_m_t(['es' => 'Historia', 'ca' => 'Història', 'en' => 'History', 'fr' => 'Histoire'])).'</a></li>';
                $hd = substr($hd, 0, $last[1]).$li.substr($hd, $last[1]);
                $h = substr($h, 0, $a).$hd.substr($h, $b);
            }
        }
        if (cqs_m_l() === 'fr') { // el bloque común de Guias.ai sale en inglés en la versión francesa
            $h = strtr($h, [
                '>For businesses</a>' => '>Pour les entreprises</a>',
                '>This guide is part of Guias.ai</h2>' => '>Ce guide fait partie de Guias.ai</h2>',
                '>Independent local guides and digital services for businesses.</p>' => '>Des guides locaux indépendants et des services numériques pour les entreprises.</p>',
                '>Services for businesses</a>' => '>Services aux entreprises</a>',
                '>Other guides in the network</span>' => '>Autres guides du réseau</span>',
            ]);
        }
        $mf = cqs_m_t(['es' => 'Más filtros', 'ca' => 'Més filtres', 'en' => 'More filters', 'fr' => 'Plus de filtres']);
        $h = preg_replace('#(directorist-search-modal__contents__title">\s*)More Filters#', '${1}'.$mf, $h);
        $h = preg_replace('#(directorist-listing-card-address">(?:(?!</li>).)*?),\s*Spain(\s*</li>)#s', '$1$2', $h);
        if (cqs_m_prev()) // vista previa: los enlaces internos conservan el parámetro para poder navegar
            $h = preg_replace_callback('#href="(https://cadaques\.si/(?!wp-content|wp-json|wp-admin|feed)[^"\#?]*)(\?[^"\#]*)?(\#[^"]*)?"#', function ($m) {
                return 'href="'.$m[1].(!empty($m[2]) ? $m[2].'&amp;' : '?').'cqprev='.CQS_M_TOKEN.($m[3] ?? '').'"';
            }, $h);
        return $h;
    });
}, 5);

/* Francés: el bloque común de Guias.ai lo añade otro plugin en inglés después de este filtro; se traduce en el navegador */
add_action('wp_footer', function () {
    if (!cqs_m_on() || cqs_m_l() !== 'fr') return;
    $t = ['For businesses' => 'Pour les entreprises', 'This guide is part of Guias.ai' => 'Ce guide fait partie de Guias.ai',
          'Independent local guides and digital services for businesses.' => 'Des guides locaux indépendants et des services numériques pour les entreprises.',
          'Services for businesses' => 'Services aux entreprises', 'Other guides in the network' => 'Autres guides du réseau'];
    echo '<script>(function(){var t='.wp_json_encode($t).';function f(){document.querySelectorAll(".gai-biz-btn,.gai-net h2,.gai-net p,.gai-net .gai-btn,.gai-net .gai-k").forEach(function(e){var k=e.textContent.trim();if(t[k])e.textContent=t[k];});}if(document.readyState!="loading")f();else document.addEventListener("DOMContentLoaded",f);})();</script>';
}, 99);

/* ---------- 10. Ampliación del directorio (dic. 2026): nuevas fichas de Google en data/google.json ---------- */
add_action('init', function () {
    if (get_option('cqs_m_fichas') === 'g3' || wp_next_scheduled('cqs_m_fichas_run')) return;
    wp_schedule_single_event(time() + 5, 'cqs_m_fichas_run');
});
add_action('cqs_m_fichas_run', function () {
    if (get_option('cqs_m_fichas') === 'g3' || get_transient('cqs_m_fichas_lock') || !function_exists('cqs_step_fichas')) return;
    set_transient('cqs_m_fichas_lock', 1, 600);
    @set_time_limit(0); @ini_set('memory_limit', '512M');
    if (!get_current_user_id()) wp_set_current_user(1);
    try { $r = cqs_step_fichas(); $ok = true; } catch (Throwable $e) { $r = ['error' => $e->getMessage()]; $ok = false; }
    if (function_exists('cqs_out')) cqs_out('m-fichas.json', ['at' => current_time('mysql'), 'r' => $r]);
    // Fichas en borrador (revisión antigua: «sin web» o «dudosa») que Google confirma con reseñas: el negocio está abierto, se publican
    $pub = [];
    if ($ok) foreach (get_posts(['post_type' => 'at_biz_dir', 'post_status' => 'draft', 'numberposts' => -1, 'fields' => 'ids', 'suppress_filters' => true, 'meta_query' => [['key' => '_cqs_google_votes', 'value' => 5, 'compare' => '>=', 'type' => 'NUMERIC']]]) as $id) {
        wp_update_post(['ID' => $id, 'post_status' => 'publish']); update_post_meta($id, '_cqs_verif_estado', 'google'); $pub[] = get_the_title($id);
    }
    if (function_exists('cqs_out')) cqs_out('m-fichas-pub.json', $pub);
    if ($ok) update_option('cqs_m_fichas', 'g3', false);
    delete_transient('cqs_m_fichas_lock');
    do_action('litespeed_purge_all');
});
