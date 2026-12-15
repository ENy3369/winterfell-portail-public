# Avant de pousser sur main : les mêmes vérifications que le Pi (php -l, puis tests/casino.php).
# Usage : powershell -File deploy\verifier.ps1          vérifie le code
#         powershell -File deploy\verifier.ps1 -Statut  affiche le résultat du dernier déploiement
# Attention : le PHP du PC est en 64 bits, celui du Pi en 32 bits (voir CLAUDE.md, « Pièges »).
param([switch]$Statut)

$racine = Split-Path -Parent $PSScriptRoot

if ($Statut) {
    # Adresse Internet d'abord, sinon le réseau de la maison.
    foreach ($url in 'https://winterfell.exemple.ts.net/deploiement.txt', 'http://192.168.1.10:8000/deploiement.txt') {
        try {
            $r = Invoke-WebRequest -UseBasicParsing -TimeoutSec 8 $url
            [Text.Encoding]::UTF8.GetString($r.RawContentStream.ToArray())
            exit 0
        } catch {}
    }
    Write-Host 'Impossible de lire deploiement.txt. Si Tailscale est lancé mais déconnecté, son DNS bloque l''adresse .ts.net : le reconnecter ou le quitter.'
    exit 1
}

if (-not (Get-Command php -ErrorAction SilentlyContinue)) {
    Write-Host 'PHP introuvable : winget install PHP.PHP.8.3, puis rouvrir le terminal.'
    exit 1
}

$erreurs = 0
$fichiers = Get-ChildItem -Path (Join-Path $racine 'app'), (Join-Path $racine 'public'), (Join-Path $racine 'bin'), (Join-Path $racine 'tests') -Recurse -Filter *.php
foreach ($f in $fichiers) {
    $sortie = & php -l $f.FullName 2>&1
    if ($LASTEXITCODE -ne 0) { $erreurs++; Write-Host $sortie }
}
Write-Host "php -l : $($fichiers.Count) fichiers, $erreurs en erreur"
if ($erreurs) { exit 1 }

Push-Location $racine
try {
    & php tests/casino.php | Select-Object -Last 3
    if ($LASTEXITCODE -ne 0) { Write-Host 'tests/casino.php a échoué : ne pas pousser sur main.'; exit 1 }
} finally { Pop-Location }
Write-Host 'Prêt à pousser sur main.'
