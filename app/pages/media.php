<?php
[$kind, $name] = $params;
if ($kind === 'img') {
    if (!preg_match(MEDIA_NAME, $name, $m)) abort(404, 'Image introuvable');
    send_file(storage('images') . '/' . $name, array_search($m[1], IMAGE_TYPES + VIDEO_TYPES), null, 30 * 86400);
}
if ($kind === 'doc') {
    $docs = ['constitution' => 'Constitution_Winterfell.pdf', 'mandat' => 'Mandat.pdf'];
    if (!isset($docs[$name])) abort(404, 'Document introuvable');
    header_remove('Content-Security-Policy'); // sinon le lecteur PDF du navigateur reste vide
    send_file(storage('docs') . '/' . $docs[$name], 'application/pdf', null, 3600);
}
if (!ctype_digit($name)) abort(404, 'Fichier introuvable');
if ($kind === 'thumb') send_file(storage('thumbs') . '/' . (int) $name . '.jpg', 'image/jpeg', null, 3600);
if ($kind === 'video') {
    $fp = (string) val('SELECT file_path FROM videos WHERE id = ?', [(int) $name]);
    if (r2_key($fp) !== null) { // vidéo sur R2 : renvoi vers un lien signé
        if (!r2()) abort(404, 'Vidéo introuvable');
        header('Cache-Control: private, no-store');
        header('Location: ' . r2_url('GET', r2_key($fp)), true, 302);
        exit;
    }
    $p = video_path($fp);
    if (!$p) abort(404, 'Vidéo introuvable');
    send_file($p, 'video/mp4');
}
// Un fichier déposé n'est lisible que par son propriétaire et ceux avec qui il est partagé.
$my = me()['id'];
$f = one('SELECT f.* FROM files f WHERE f.id = ? AND f.expires_at > NOW() AND (f.user_id = ? OR EXISTS (SELECT 1 FROM shared_files s WHERE s.file_id = f.id AND s.shared_with = ?))', [(int) $name, $my, $my]);
if (!$f || !preg_match('/^[a-f0-9]{32}$/D', $f['filename'])) abort(404, 'Fichier introuvable ou expiré');
send_file(storage('files') . '/' . $f['filename'], 'application/octet-stream', $f['original_name'], 0);
