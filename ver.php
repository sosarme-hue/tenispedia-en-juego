<?php
/* Solo lectura: plantilla de ficha y barrios. Temporal. */
header('Content-Type: text/plain; charset=utf-8'); header('X-Robots-Tag: noindex');
if (($_GET['k'] ?? '') !== '77caf5ba5f7b50a4c9041cd4') { http_response_code(404); exit; }
require dirname(__DIR__).'/wp-load.php';
foreach (get_terms(['taxonomy'=>'at_biz_dir-location','hide_empty'=>false]) as $t) echo "LOC {$t->term_id} {$t->name} ({$t->slug}) n={$t->count}\n";
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(WP_CONTENT_DIR, FilesystemIterator::SKIP_DOTS));
foreach ($it as $f) { if (!preg_match('/\.php$/', $f) || strpos($f,'/uploads/')!==false) continue; $s=@file_get_contents($f); if ($s && strpos($s,'ssi-facts')!==false) { echo "FILE $f\n"; foreach (explode("\n",$s) as $i=>$l) if (preg_match('/_phone|_address|_manual_l|tel:|ssi-facts|kicker|_ssi_content|telephone|_website|_email/',$l)) echo ($i+1).': '.trim(substr($l,0,300))."\n"; } }
