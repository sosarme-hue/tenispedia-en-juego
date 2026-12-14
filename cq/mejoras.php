<?php
if (!defined('ABSPATH')) exit;
/* Mejoras de diciembre de 2026 (auditoría de Alex del 14/12/2026 y lo hecho en vilafranca.si y salou.si).
   Todo lo nuevo se ve solo en vista previa (?cqprev=…) hasta que Alex dé el visto bueno (opción cqs_m_live = 1). */

/* ---------- 0. Diagnóstico previo (out/m-probe.json, una vez por versión) ---------- */
add_action('wp_loaded', function () {
    $v = 'p1'; if (get_option('cqs_m_probe') === $v || get_transient('cqs_m_probe_lock') || !function_exists('cqs_out')) return;
    set_transient('cqs_m_probe_lock', 1, 300); @set_time_limit(240);
    $o = ['t' => gmdate('c')];
    // Dónde se monta la agenda de la portada
    $g = '';
    foreach (glob(SSI_DIR.'inc/*.php') as $f) foreach (file($f) as $i => $line)
        if (preg_match('/Próximamente|_EventEndDate|_EventStartDate|ssi_upcoming|tribe_get_events|events_home|litespeed_purge|cdf_listado\'|More Filters|radius_search_unit|cqs-sisters|gai-net/u', $line))
            $g .= basename($f).':'.($i + 1).': '.mb_substr(trim($line), 0, 300)."\n";
    cqs_out('m-grep.txt', $g);
    $ao = (array)get_option('atbdp_option', []);
    $o['atbdp'] = array_filter($ao, fn($k) => preg_match('/radius|unit|miles|review|rating|view_count|posted|date/i', $k), ARRAY_FILTER_USE_KEY);
    $o['public_listings'] = get_option('ssi_public_listings');
    $o['tz'] = [get_option('timezone_string'), get_option('gmt_offset'), current_time('mysql')];
    // Fichas: slug, título, categorías, teléfono, dirección, coordenadas, verificada
    $L = [];
    foreach (get_posts(['post_type' => 'at_biz_dir', 'post_status' => 'publish', 'numberposts' => -1, 'suppress_filters' => true]) as $p) {
        $c = wp_get_post_terms($p->ID, 'at_biz_dir-category', ['fields' => 'slugs']);
        $L[] = [$p->ID, $p->post_name, $p->post_title, implode(',', (array)$c), get_post_meta($p->ID, '_phone', true), get_post_meta($p->ID, '_address', true),
            get_post_meta($p->ID, '_manual_lat', true), get_post_meta($p->ID, '_manual_lng', true), (int)get_post_meta($p->ID, '_ssi_verified', true), (string)get_post_meta($p->ID, '_ssi_source', true)];
    }
    cqs_out('m-listings.json', $L);
    // Fuentes posibles de la farmacia de guardia
    $src = [];
    foreach (['https://www.cofgi.org/', 'https://www.cofgi.org/farmacies-de-guardia', 'https://www.cofgi.cat/', 'https://www.cofgi.com/',
              'https://www.farmaceuticos.com/farmacias-de-guardia/girona/cadaques/', 'https://www.farmaciasdeguardia.com/girona/cadaques'] as $u) {
        $r = wp_remote_get($u, ['timeout' => 20, 'redirection' => 5, 'user-agent' => 'Mozilla/5.0 (compatible; CadaquesSi/1.0; +https://cadaques.si)']);
        $b = is_wp_error($r) ? '' : wp_remote_retrieve_body($r);
        $links = [];
        if ($b && preg_match_all('/href="([^"]*(?:guard|guàrd|gu%C3%A0rd|cadaq)[^"]*)"/i', $b, $m)) $links = array_slice(array_values(array_unique($m[1])), 0, 40);
        $src[$u] = ['code' => is_wp_error($r) ? $r->get_error_message() : wp_remote_retrieve_response_code($r), 'len' => strlen($b), 'links' => $links,
            'final' => is_wp_error($r) ? '' : (string)wp_remote_retrieve_header($r, 'location')];
        if ($b) cqs_out('m-src-'.substr(md5($u), 0, 6).'.html', $b);
    }
    $o['pharma'] = $src;
    // Barrios de Cadaqués en OpenStreetMap
    if (function_exists('cqs_overpass')) {
        $q = '[out:json][timeout:60];area["name"="Cadaqués"]["admin_level"="8"]->.a;(node(area.a)["place"];way(area.a)["place"];relation(area.a)["place"];);out center tags;';
        $e = cqs_overpass($q);
        $o['places'] = $e === null ? 'sin respuesta' : array_map(fn($x) => [$x['tags']['name'] ?? '', $x['tags']['place'] ?? '', $x['lat'] ?? ($x['center']['lat'] ?? ''), $x['lon'] ?? ($x['center']['lon'] ?? ''), $x['type']], $e);
    }
    cqs_out('m-probe.json', $o);
    update_option('cqs_m_probe', $v, false);
}, 45);
