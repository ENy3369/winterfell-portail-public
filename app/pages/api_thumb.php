<?php
$id = (int) $params[0];
if (!is_post() || !val('SELECT 1 FROM videos WHERE id = ?', [$id])) json_out(['error' => 'Vidéo introuvable.'], 404);
try { $f = uploaded('thumb'); } catch (UploadError $x) { json_out(['error' => $x->getMessage()], 400); }
if (!$f || $f['size'] > 2 * 1024 * 1024 || image_ext($f['tmp_name']) !== 'jpg') json_out(['error' => 'Miniature refusée.'], 400);
move_uploaded_file($f['tmp_name'], storage('thumbs') . "/$id.jpg");
json_out(['ok' => true]);
