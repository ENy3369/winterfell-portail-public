<?php
// À lancer chaque jour par cron : supprime vraiment les fichiers déposés qui ont expiré.
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../app/bootstrap.php';
echo purge_expired_files(), " fichier(s) expiré(s) supprimé(s)\n";
