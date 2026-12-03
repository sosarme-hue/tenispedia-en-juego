<?php
/* Ficha verificada de Suite Barre en santcugat.si (3/12/2026).
   Se abre una vez: actualiza la ficha 3380 y guarda una copia de los datos antiguos en la opción ssi_backup_suitebarre_20261203. */
header('Content-Type: text/plain; charset=utf-8');
require dirname(__DIR__) . '/wp-load.php';
$d = json_decode(file_get_contents(__DIR__ . '/datos.json'), true);
$id = (int)$d['id'];
$p = get_post($id);
if (!$p || $p->post_type !== 'at_biz_dir' || $p->post_title !== 'Suite Barre') { echo "Ficha no encontrada\n"; exit; }
if (get_option('ssi_suitebarre_20261203_hecho')) { echo "Ya aplicado\n"; exit; }
$keys = ['_website', '_phone', '_custom-horario', '_ssi_verified', '_listing_prv_img', '_listing_img', '_thumbnail_id', '_ssi_content_ca', '_ssi_content_en'];
$bk = ['post_content' => $p->post_content];
foreach ($keys as $k) $bk[$k] = get_post_meta($id, $k, true);
update_option('ssi_backup_suitebarre_20261203', $bk, false);

require_once ABSPATH . 'wp-admin/includes/image.php';
require_once ABSPATH . 'wp-admin/includes/file.php';
require_once ABSPATH . 'wp-admin/includes/media.php';
$ids = [];
foreach ($d['fotos'] as $f) {
    $tmp = wp_tempnam($f); copy(__DIR__ . '/img/' . $f, $tmp);
    $aid = media_handle_sideload(['name' => $f, 'tmp_name' => $tmp], $id, 'Suite Barre');
    if (is_wp_error($aid)) { @unlink($tmp); echo 'Error foto ' . $f . ': ' . $aid->get_error_message() . "\n"; continue; }
    update_post_meta($aid, '_wp_attachment_image_alt', 'Suite Barre, Sant Cugat del Vallès');
    $ids[] = $aid;
}

wp_update_post(['ID' => $id, 'post_content' => $d['content_es']]);
update_post_meta($id, '_ssi_content_ca', $d['content_ca']);
update_post_meta($id, '_ssi_content_en', $d['content_en']);
update_post_meta($id, '_website', $d['website']);
update_post_meta($id, '_phone', $d['phone']);
update_post_meta($id, '_custom-horario', $d['horario']);
update_post_meta($id, '_ssi_verified', '1');
if ($ids) {
    update_post_meta($id, '_listing_prv_img', $ids[0]);
    update_post_meta($id, '_listing_img', $ids);
    set_post_thumbnail($id, $ids[0]);
}
update_option('ssi_suitebarre_20261203_hecho', time(), false);
clean_post_cache($id);
do_action('litespeed_purge_post', $id);
do_action('litespeed_purge_all');
echo "Hecho. Fotos: " . implode(',', $ids) . "\n";
