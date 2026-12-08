<?php
/**
 * Plugin Name: Sant Cugat Sí · Calidad para AdSense
 * Description: Fichas y eventos con poco texto fuera de Google (noindex, fuera del mapa del sitio) y sin anuncios; un solo aviso de cookies compatible con el mensaje de consentimiento de Google; artículos-guía sobre Sant Cugat. No borra nada: desactivar el plugin deja la web como estaba (los artículos creados se quedan).
 * Version: 1.0.0
 * Author: Sant Cugat Sí
 */
if (!defined('ABSPATH')) exit;

define('SSICAL_VER', '1.0.0');
define('SSICAL_DIR', plugin_dir_path(__FILE__));

/* Palabras de texto propio que necesita una ficha o un evento para seguir en Google y con anuncios.
   Una ficha concreta se puede forzar con el campo personalizado _ssical_force = index | noindex. */
if (!defined('SSICAL_MIN_WORDS')) define('SSICAL_MIN_WORDS', 150);

/* Mensaje de consentimiento de Google (AdSense › Privacidad y mensajes › RGPD).
   false: sigue el aviso propio de la web (#ssicc).
   true:  manda el mensaje de Google; el aviso propio se oculta y obedece a la decisión tomada en el de Google.
   Ponerlo en true SOLO cuando el mensaje esté publicado en AdSense para santcugat.si. */
if (!defined('SSICAL_CMP')) define('SSICAL_CMP', false);

/* Crear los artículos-guía de la carpeta articulos/ (una sola vez; no toca los que ya existan). */
if (!defined('SSICAL_ARTICLES')) define('SSICAL_ARTICLES', true);
define('SSICAL_ART_VER', '1');

define('SSICAL_PUB', 'pub-6250668607782976');
const SSICAL_TYPES = ['at_biz_dir', 'tribe_events'];

/* ---------------------------------------------------------------------------
 * 1. ¿Ficha o evento con poco texto?
 * ------------------------------------------------------------------------- */
function ssical_words($id) {
    $mod = (string)get_post_field('post_modified_gmt', $id);
    $c = get_post_meta($id, '_ssical_w', true);
    if (is_array($c) && ($c['m'] ?? '') === $mod) return (int)$c['w'];
    $raw = (get_post_type($id) === 'at_biz_dir' && function_exists('ssi_listing_content'))
        ? ssi_listing_content($id) : (string)get_post_field('post_content', $id);
    $t = function_exists('ssi_desc_clean') ? ssi_desc_clean($raw) : wp_strip_all_tags(strip_shortcodes((string)$raw));
    $w = (int)preg_match_all('/[\p{L}\p{N}]+/u', html_entity_decode((string)$t, ENT_QUOTES, 'UTF-8'));
    update_post_meta($id, '_ssical_w', ['w' => $w, 'm' => $mod]);
    return $w;
}
function ssical_is_thin($id) {
    $id = (int)$id;
    if (!$id || !in_array(get_post_type($id), SSICAL_TYPES, true)) return false;
    $f = get_post_meta($id, '_ssical_force', true);
    if ($f === 'index') return false;
    if ($f === 'noindex') return true;
    return ssical_words($id) < SSICAL_MIN_WORDS;
}
function ssical_current_thin() {
    static $r = null;
    if ($r === null) $r = is_singular(SSICAL_TYPES) && ssical_is_thin(get_queried_object_id());
    return $r;
}
/* Fichas y eventos que sí tienen texto suficiente (para el mapa del sitio) */
function ssical_rich_ids($pt) {
    $k = 'ssical_rich_' . $pt;
    $v = get_transient($k);
    if (is_array($v)) return $v;
    $ids = get_posts(['post_type' => $pt, 'post_status' => 'publish', 'fields' => 'ids', 'posts_per_page' => -1,
                      'no_found_rows' => true, 'lang' => '', 'suppress_filters' => true, 'orderby' => 'ID', 'order' => 'ASC']);
    $out = [];
    foreach ($ids as $id) if (!ssical_is_thin($id)) $out[] = (int)$id;
    set_transient($k, $out, 12 * HOUR_IN_SECONDS);
    return $out;
}

/* ---------------------------------------------------------------------------
 * 2. noindex (en los tres idiomas: es el mismo contenido con /ca/ y /en/)
 * ------------------------------------------------------------------------- */
add_filter('wp_robots', function ($robots) {
    if (ssical_current_thin()) {
        $robots['noindex'] = true;
        $robots['follow'] = true;
        unset($robots['index'], $robots['max-image-preview']);
    }
    return $robots;
}, 99);

/* ---------------------------------------------------------------------------
 * 3. Mapa del sitio: solo fichas y eventos con texto suficiente
 * ------------------------------------------------------------------------- */
add_filter('wp_sitemaps_post_types', function ($types) {
    foreach (SSICAL_TYPES as $pt) if (isset($types[$pt]) && !ssical_rich_ids($pt)) unset($types[$pt]);
    return $types;
}, 20);
add_filter('wp_sitemaps_posts_query_args', function ($args, $pt) {
    if (in_array($pt, SSICAL_TYPES, true)) $args['post__in'] = ssical_rich_ids($pt) ?: [0];
    return $args;
}, 20, 2);
/* Los mapas propios en catalán e inglés (ssilistings / ssievents) listaban todas: se sustituyen por uno filtrado */
add_filter('wp_sitemaps_add_provider', function ($p, $name = '') {
    return in_array($name, ['ssilistings', 'ssievents'], true) ? false : $p;
}, 99, 2);
add_action('init', function () {
    if (!class_exists('WP_Sitemaps_Provider') || !function_exists('wp_register_sitemap_provider') || !function_exists('ssi_xl_permalink')) return;
    if (!class_exists('SSICAL_Sitemap_XL')) {
        class SSICAL_Sitemap_XL extends WP_Sitemaps_Provider {
            public function __construct() { $this->name = 'ssicalxl'; $this->object_type = 'post'; }
            public function get_object_subtypes() { return ['ca' => (object)['name' => 'ca'], 'en' => (object)['name' => 'en']]; }
            private function ids() {
                $ids = [];
                foreach (SSICAL_TYPES as $pt) if (post_type_exists($pt)) $ids = array_merge($ids, ssical_rich_ids($pt));
                return $ids;
            }
            public function get_url_list($page_num, $subtype = '') {
                if (!in_array($subtype, ['ca', 'en'], true)) return [];
                $max = wp_sitemaps_get_max_urls($this->object_type);
                $out = [];
                foreach (array_slice($this->ids(), (max(1, (int)$page_num) - 1) * $max, $max) as $id) {
                    $p = get_post($id);
                    $u = $p ? ssi_xl_permalink($p, $subtype) : '';
                    if ($u) $out[] = ['loc' => $u, 'lastmod' => wp_date(DATE_W3C, strtotime($p->post_modified_gmt . ' UTC'))];
                }
                return $out;
            }
            public function get_max_num_pages($subtype = '') {
                return (int)ceil(count($this->ids()) / wp_sitemaps_get_max_urls($this->object_type));
            }
        }
    }
    wp_register_sitemap_provider('ssicalxl', new SSICAL_Sitemap_XL());
}, 21);
/* Polylang envuelve los proveedores por idioma y ocultaría este: se mantiene el original (como en inc/seo.php) */
add_filter('wp_sitemaps_add_provider', function ($p, $name = '') { if ($p instanceof SSICAL_Sitemap_XL) $GLOBALS['ssical_sm_xl'] = $p; return $p; }, 5, 2);
add_filter('wp_sitemaps_add_provider', function ($p, $name = '') { return ($name === 'ssicalxl' && !empty($GLOBALS['ssical_sm_xl'])) ? $GLOBALS['ssical_sm_xl'] : $p; }, 50, 2);
/* Si cambia una ficha o un evento, se recalcula la lista */
add_action('save_post', function ($id, $post) {
    if (in_array($post->post_type, SSICAL_TYPES, true)) delete_transient('ssical_rich_' . $post->post_type);
}, 10, 2);

/* ---------------------------------------------------------------------------
 * 4. Sin anuncios en las páginas con poco texto
 *    Se retira el código de AdSense que pone mu-plugins/ssi-adsense.php.
 * ------------------------------------------------------------------------- */
function ssical_drop_adsense() {
    global $wp_filter;
    if (empty($wp_filter['wp_head'])) return;
    foreach ($wp_filter['wp_head']->callbacks as $prio => $cbs) {
        foreach ($cbs as $cb) {
            if (!($cb['function'] instanceof Closure)) continue;
            try {
                $r = new ReflectionFunction($cb['function']);
                if (basename((string)$r->getFileName()) === 'ssi-adsense.php') remove_action('wp_head', $cb['function'], $prio);
            } catch (Exception $e) {}
        }
    }
}
add_action('wp', function () {
    if (is_admin() || !ssical_current_thin()) return;
    ssical_drop_adsense();
    if (SSICAL_CMP) {
        /* sin el código de AdSense, el mensaje de consentimiento de Google se carga aparte */
        add_action('wp_head', function () {
            echo '<script async src="https://fundingchoicesmessages.google.com/i/' . SSICAL_PUB . '?ers=1"></script>'
               . '<script>(function(){function s(){if(!window.frames["googlefcPresent"]){if(document.body){var i=document.createElement("iframe");i.style="width:0;height:0;border:none;z-index:-1000;left:-1000px;top:-1000px;";i.style.display="none";i.name="googlefcPresent";document.body.appendChild(i);}else{setTimeout(s,0);}}}s();})();</script>' . "\n";
        }, 1);
    }
});

/* ---------------------------------------------------------------------------
 * 5. Un solo aviso de cookies (cuando el mensaje de Google está activo)
 *    - el aviso propio #ssicc no se muestra;
 *    - la decisión del mensaje de Google (TCF) se pasa a #ssicc, que carga o no Analytics y Meta;
 *    - «Preferencias de cookies» del pie abre el mensaje de Google.
 * ------------------------------------------------------------------------- */
add_action('wp_head', function () {
    if (!SSICAL_CMP || is_admin()) return;
    ?>
<style>#ssicc{display:none!important}</style>
<script>
(function(){
  var K='ssi_consent';
  function get(){try{var v=localStorage.getItem(K);if(v)return v;}catch(e){}var m=document.cookie.match(/(?:^|; )ssi_consent=([^;]+)/);return m?m[1]:'';}
  function press(a){var go=function(){var b=document.querySelector('#ssicc [data-a="'+a+'"]');if(b)b.click();};if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',go);else go();}
  function decide(ok){var c=get();if(ok&&c!=='granted')press('yes');else if(!ok&&c!=='denied')press('no');}
  function listen(){
    window.__tcfapi('addEventListener',2,function(tc,ok){
      if(!ok||!tc)return;
      if(tc.eventStatus!=='tcloaded'&&tc.eventStatus!=='useractioncomplete')return;
      if(tc.gdprApplies===false){decide(true);return;}
      var p=(tc.purpose&&tc.purpose.consents)||{};
      decide(!!(p[1]&&p[8]));   /* guardar información + medir el rendimiento del contenido */
    });
  }
  var n=0;(function wait(){if(typeof window.__tcfapi==='function')listen();else if(n++<100)setTimeout(wait,150);})();
  /* «Preferencias de cookies» abre el mensaje de Google */
  document.addEventListener('click',function(e){
    var b=e.target.closest&&e.target.closest('.ssicc-link');if(!b)return;
    if(window.googlefc&&typeof googlefc.showRevocationMessage==='function'){e.preventDefault();e.stopImmediatePropagation();googlefc.showRevocationMessage();}
  },true);
  window.googlefc=window.googlefc||{};googlefc.callbackQueue=googlefc.callbackQueue||[];
})();
</script>
<?php
}, 0);

/* Política de cookies coherente con el mensaje de Google (es / ca / en) */
add_filter('the_content', function ($html) {
    if (!SSICAL_CMP || !is_page() || !in_the_loop() || !is_main_query()) return $html;
    $slug = get_post_field('post_name', get_the_ID());
    $L = ['politica-de-cookies' => 'es', 'cookies' => 'es', 'politica-de-galetes' => 'ca', 'galetes' => 'ca', 'cookie-policy' => 'en'][$slug] ?? '';
    if (!$L) return $html;
    $t = [
        'es' => [
            'n'   => ['tres tipos de cookies', 'cuatro tipos de cookies'],
            'li'  => '<li><strong>De publicidad, de Google AdSense.</strong> Sirven para mostrar anuncios, limitar cuántas veces ves uno y medir su rendimiento. Los anuncios personalizados solo se muestran si los aceptas en el mensaje de Google; si no, los anuncios no son personalizados.</li>',
            'tr'  => '<tr><td>__gads, __gpi, __eoi</td><td>Google AdSense</td><td>Mostrar anuncios y medir su rendimiento</td><td>Hasta 13 meses</td></tr><tr><td>FCCDCF, FCNEC</td><td>Google (mensaje de consentimiento)</td><td>Guardar tu decisión sobre las cookies</td><td>Hasta 13 meses</td></tr>',
            'how' => '<p class="wp-block-paragraph"><strong>Cómo cambiar tu decisión.</strong> Al entrar por primera vez verás el mensaje de privacidad de Google. Desde él aceptas o rechazas, por separado, la publicidad personalizada, la analítica (Google Analytics) y la medición de anuncios (Meta). Puedes cambiar de opinión cuando quieras con el enlace «Preferencias de cookies» del pie de página. Si lo rechazas todo, la web funciona igual.</p>',
            're'  => '#<p[^>]*>\s*<strong>Cómo cambiar tu decisión\.</strong>.*?</p>#su',
        ],
        'ca' => [
            'n'   => ['tres tipus de galetes', 'quatre tipus de galetes'],
            'li'  => '<li><strong>De publicitat, de Google AdSense.</strong> Serveixen per mostrar anuncis, limitar quantes vegades en veus un i mesurar-ne el rendiment. Els anuncis personalitzats només es mostren si els acceptes al missatge de Google; si no, els anuncis no són personalitzats.</li>',
            'tr'  => '<tr><td>__gads, __gpi, __eoi</td><td>Google AdSense</td><td>Mostrar anuncis i mesurar-ne el rendiment</td><td>Fins a 13 mesos</td></tr><tr><td>FCCDCF, FCNEC</td><td>Google (missatge de consentiment)</td><td>Guardar la teva decisió sobre les galetes</td><td>Fins a 13 mesos</td></tr>',
            'how' => '<p class="wp-block-paragraph"><strong>Com canviar la teva decisió.</strong> La primera vegada que entris veuràs el missatge de privacitat de Google. Des d\'allà acceptes o rebutges, per separat, la publicitat personalitzada, l\'analítica (Google Analytics) i la mesura d\'anuncis (Meta). Pots canviar d\'opinió quan vulguis amb l\'enllaç «Preferències de galetes» del peu de pàgina. Si ho rebutges tot, el web funciona igual.</p>',
            're'  => '#<p[^>]*>\s*<strong>Com canviar la teva decisió\.</strong>.*?</p>#su',
        ],
        'en' => [
            'n'   => ['three kinds of cookies', 'four kinds of cookies'],
            'li'  => '<li><strong>Advertising, from Google AdSense.</strong> Used to show ads, cap how often you see each one and measure their performance. Personalised ads are only shown if you accept them in the Google message; otherwise ads are non-personalised.</li>',
            'tr'  => '<tr><td>__gads, __gpi, __eoi</td><td>Google AdSense</td><td>Show ads and measure their performance</td><td>Up to 13 months</td></tr><tr><td>FCCDCF, FCNEC</td><td>Google (consent message)</td><td>Store your cookie choice</td><td>Up to 13 months</td></tr>',
            'how' => '<p class="wp-block-paragraph"><strong>Changing your choice.</strong> On your first visit you will see Google\'s privacy message. There you accept or reject, separately, personalised advertising, analytics (Google Analytics) and ad measurement (Meta). You can change your mind at any time with the "Cookie preferences" link in the footer. If you reject everything, the site works just the same.</p>',
            're'  => '#<p[^>]*>\s*<strong>Changing your choice\.</strong>.*?</p>#su',
        ],
    ][$L];
    $html = str_replace($t['n'][0], $t['n'][1], $html);
    $html = preg_replace('#</ul>#', $t['li'] . '</ul>', $html, 1);
    $html = preg_replace('#</tbody>#', $t['tr'] . '</tbody>', $html, 1);
    $html = preg_replace($t['re'], $t['how'], $html, 1);
    return $html;
}, 15);

/* Estilo de los avisos y créditos dentro de los artículos */
add_action('wp_head', function () {
    if (!is_singular('post')) return;
    echo '<style>.ssi-aviso{background:#fff7e0;border-left:4px solid #e0a800;border-radius:8px;padding:12px 16px;margin:0 0 1.5em}.ssi-aviso p{margin:0}.ssi-credito{color:#666;margin-top:2em}.ssi-fuentes{font-size:.92em}</style>' . "\n";
}, 20);

/* ---------------------------------------------------------------------------
 * 6. Artículos-guía (carpeta articulos/): se crean una vez, de 3 en 3, por WP-Cron
 * ------------------------------------------------------------------------- */
function ssical_articles() {
    $out = [];
    foreach (glob(SSICAL_DIR . 'articulos/*.html') ?: [] as $f) {
        $raw = (string)file_get_contents($f);
        if (!preg_match('/^<!--(\{.*?\})-->\s*/s', $raw, $m)) continue;
        $meta = json_decode($m[1], true);
        if (!is_array($meta) || empty($meta['slug'])) continue;
        $meta['body'] = trim(substr($raw, strlen($m[0])));
        $out[] = $meta;
    }
    return $out;
}
add_action('init', function () {
    if (!SSICAL_ARTICLES || get_option('ssical_art_done') === SSICAL_ART_VER) return;
    if (!wp_next_scheduled('ssical_import')) wp_schedule_single_event(time() + 5, 'ssical_import');
}, 30);
add_action('ssical_import', function () {
    if (get_transient('ssical_import_lock')) return;
    set_transient('ssical_import_lock', 1, 5 * MINUTE_IN_SECONDS);
    require_once ABSPATH . 'wp-admin/includes/media.php';
    require_once ABSPATH . 'wp-admin/includes/file.php';
    require_once ABSPATH . 'wp-admin/includes/image.php';

    $cat = term_exists('guias-de-sant-cugat', 'category');
    if (!$cat) $cat = wp_insert_term('Guías de Sant Cugat', 'category', ['slug' => 'guias-de-sant-cugat', 'description' => 'Artículos sobre la historia, el patrimonio, los barrios y la naturaleza de Sant Cugat.']);
    $cat_id = is_array($cat) ? (int)$cat['term_id'] : 0;
    if ($cat_id && function_exists('pll_set_term_language')) pll_set_term_language($cat_id, 'es');

    $author = 0;
    $last = get_posts(['post_type' => 'post', 'numberposts' => 1, 'post_status' => 'publish']);
    if ($last) $author = (int)$last[0]->post_author;
    if (!$author) { $a = get_users(['role' => 'administrator', 'number' => 1, 'fields' => 'ID']); $author = $a ? (int)$a[0] : 1; }

    $done = 0; $left = 0;
    foreach (ssical_articles() as $a) {
        if (get_page_by_path($a['slug'], OBJECT, 'post')) continue;
        if ($done >= 3) { $left++; continue; }
        $id = wp_insert_post([
            'post_type' => 'post', 'post_status' => 'publish', 'post_author' => $author,
            'post_title' => $a['title'], 'post_name' => $a['slug'], 'post_excerpt' => $a['excerpt'] ?? '',
            'post_content' => $a['body'], 'post_category' => $cat_id ? [$cat_id] : [],
        ], true);
        if (is_wp_error($id)) continue;
        if (function_exists('pll_set_post_language')) pll_set_post_language($id, 'es');
        if (!empty($a['img']['file']) || !empty($a['img']['url'])) {
            /* foto incluida en el plugin (img/); si faltara, se descarga de Wikimedia Commons */
            $local = !empty($a['img']['file']) ? SSICAL_DIR . $a['img']['file'] : '';
            if ($local && file_exists($local)) {
                $tmp = wp_tempnam(basename($local));
                copy($local, $tmp);
                $att = media_handle_sideload(['name' => basename($local), 'tmp_name' => $tmp], $id, $a['img']['alt'] ?? $a['title']);
                if (is_wp_error($att)) @unlink($tmp);
            } else {
                $att = media_sideload_image($a['img']['url'], $id, $a['img']['alt'] ?? $a['title'], 'id');
            }
            if (!is_wp_error($att)) {
                set_post_thumbnail($id, $att);
                update_post_meta($att, '_wp_attachment_image_alt', $a['img']['alt'] ?? $a['title']);
                wp_update_post(['ID' => $att, 'post_excerpt' => 'Foto: ' . ($a['img']['author'] ?? '') . ' · ' . ($a['img']['license'] ?? '') . ' · Wikimedia Commons']);
            }
        }
        $done++;
    }
    delete_transient('ssical_import_lock');
    if ($left) wp_schedule_single_event(time() + 30, 'ssical_import');
    else update_option('ssical_art_done', SSICAL_ART_VER, false);
});
