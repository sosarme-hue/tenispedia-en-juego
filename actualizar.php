<?php
/* Actualiza la ficha de Satmedia (post 1074) con la nueva dirección que pidió el negocio el 30/11/2026. Idempotente. Temporal. */
header('Content-Type: text/plain; charset=utf-8'); header('X-Robots-Tag: noindex');
if (($_GET['k'] ?? '') !== '77caf5ba5f7b50a4c9041cd4') { http_response_code(404); exit; }
require dirname(__DIR__).'/wp-load.php';
$id = 1074; $p = get_post($id);
if (!$p || $p->post_title !== 'Satmedia' || $p->post_type !== 'at_biz_dir') { echo "ERROR: no es la ficha esperada\n"; exit; }
$meta = [
  '_address'    => 'Carrer del Castanyer, 29, 08860 Castelldefels',
  '_phone'      => '936940032',
  '_website'    => 'https://satmedia.es/',
  '_manual_lat' => '41.2826200',
  '_manual_lng' => '1.9683500',
  '_ssi_content_ca' => "Empresa de producció tècnica audiovisual per a esdeveniments, amb seu i magatzem al carrer del Castanyer, al barri de Can Roca de Castelldefels (Baix Llobregat). Telèfons: 93 694 00 32 / 656 80 16 63.",
  '_ssi_content_en' => "Audiovisual technical production company for events, with its offices and warehouse on Carrer del Castanyer, in the Can Roca neighbourhood of Castelldefels, Baix Llobregat. Phone: 93 694 00 32 / 656 80 16 63.",
];
$es = '<p>Empresa de producción técnica audiovisual para eventos, con sede y almacén en el carrer del Castanyer, en el barrio de Can Roca de Castelldefels (Baix Llobregat). Teléfonos: 93 694 00 32 / 656 80 16 63.</p>';
echo "ANTES:\n"; foreach (array_keys($meta) as $k) echo "  $k = ".get_post_meta($id,$k,true)."\n";
echo "  content = {$p->post_content}\n  barrio = ".implode(',', wp_get_object_terms($id,'at_biz_dir-location',['fields'=>'names']))."\n\n";
foreach ($meta as $k => $v) update_post_meta($id, $k, $v);
if ($p->post_content !== $es) wp_update_post(['ID'=>$id, 'post_content'=>$es]);
wp_set_object_terms($id, [134], 'at_biz_dir-location', false); // Can Roca
clean_post_cache($id);
echo "DESPUÉS:\n"; foreach (array_keys($meta) as $k) echo "  $k = ".get_post_meta($id,$k,true)."\n";
echo "  content = ".get_post_field('post_content',$id)."\n  barrio = ".implode(',', wp_get_object_terms($id,'at_biz_dir-location',['fields'=>'names']))."\n";
wp_cache_flush(); do_action('litespeed_purge_all'); if (!headers_sent()) header('X-LiteSpeed-Purge: *');
echo "Caché vaciada\n";
