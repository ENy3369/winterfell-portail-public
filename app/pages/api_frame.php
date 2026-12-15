<?php
// Images du jeu, prises dans les vidéos par le navigateur d'un admin.
$id = (int) $params[0];
if (!is_post() || !val('SELECT 1 FROM videos WHERE id = ?', [$id])) json_out(['error' => 'Vidéo introuvable.'], 404);
if (count(frames($id)) >= EPISODE_FRAMES) json_out(['error' => 'Cette vidéo a déjà toutes ses images.'], 409);
try { $f = uploaded('frame'); } catch (UploadError $x) { json_out(['error' => $x->getMessage()], 400); }
if (!$f || $f['size'] > 2 * 1024 * 1024 || image_ext($f['tmp_name']) !== 'jpg') json_out(['error' => 'Image refusée.'], 400);
move_uploaded_file($f['tmp_name'], storage("frames/$id") . '/' . bin2hex(random_bytes(8)) . '.jpg');
json_out(['ok' => true]);
