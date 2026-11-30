<?php
/* Solo lectura: muestra los datos de la ficha de Satmedia (post 1074). Temporal. */
header('Content-Type: text/plain; charset=utf-8'); header('X-Robots-Tag: noindex');
if (($_GET['k'] ?? '') !== '77caf5ba5f7b50a4c9041cd4') { http_response_code(404); exit; }
require dirname(__DIR__).'/wp-load.php';
$id = 1074; $p = get_post($id);
echo "TITLE: {$p->post_title}\nSTATUS: {$p->post_status}\nCONTENT:\n{$p->post_content}\nEXCERPT: {$p->post_excerpt}\n\nMETA:\n";
foreach (get_post_meta($id) as $k => $v) foreach ($v as $x) echo "$k = ".str_replace("\n",'\n',$x)."\n";
echo "\nTERMS:\n"; foreach (get_object_taxonomies($p) as $t) foreach ((array)wp_get_object_terms($id,$t) as $term) if (is_object($term)) echo "$t: {$term->term_id} {$term->name} ({$term->slug})\n";
echo "\nTHEME: ".get_stylesheet()."\n";
$d = get_stylesheet_directory(); $hits = [];
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($d, FilesystemIterator::SKIP_DOTS));
foreach ($it as $f) if (preg_match('/\.php$/', $f)) { $n=0; foreach (file($f) as $i=>$l) if (preg_match('/get_post_meta|_address|_phone|_manual_lat|ssi_tr|_en\b|_ca\b|lang/i',$l) && $n++<40) echo substr($f,strlen($d)).':'.($i+1).': '.trim(substr($l,0,220))."\n"; }
foreach (glob(WP_CONTENT_DIR.'/mu-plugins/*.php') as $f) echo "MU: ".basename($f)."\n";
foreach (get_option('active_plugins') as $pl) echo "PLUGIN: $pl\n";
