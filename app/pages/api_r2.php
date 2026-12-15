<?php
// Lien signé qui permet au navigateur de l'admin d'envoyer une vidéo directement dans le bucket R2.
if (!is_post() || !r2()) json_out(['error' => 'R2 n\'est pas configuré.'], 404);
if (!preg_match(R2_VIDEO, post('name'), $m)) json_out(['error' => 'Seules les vidéos MP4 ou WebM sont acceptées.'], 400);
if ((int) post('size') > 5 * 1000 ** 3) json_out(['error' => 'Fichier trop lourd : 5 Go maximum par envoi.'], 400);
$ext = strtolower($m[1]);
$key = bin2hex(random_bytes(12)) . '.' . ($ext === 'm4v' ? 'mp4' : $ext);
json_out(['file' => R2_PREFIX . $key, 'url' => r2_url('PUT', $key, [], 6 * 3600)]);
