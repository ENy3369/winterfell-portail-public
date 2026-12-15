# À lancer sur ton PC (pas sur le Pi), avec ffmpeg installé : winget install Gyan.FFmpeg
# Réencode les vidéos d'un dossier en MP4 720p léger, prêt à être envoyé sur R2 depuis Admin > Vidéos.
# Environ 1 Go par heure de vidéo en 720p, 2 Go en 1080p : les 10 Go gratuits de R2 tiennent 5 à 9 heures.
# Une vidéo déjà en H.264/AAC et assez légère est seulement copiée (sans perte), pour démarrer vite.
#
#   .\encoder-videos.ps1 -Source "C:\Videos\Saison 1"
#   .\encoder-videos.ps1 -Source "C:\Videos\Saison 1" -Hauteur 1080   # garder le 1080p (environ 2 Go par heure)
#
# Les fichiers réencodés vont dans un sous-dossier « web » ; les originaux ne sont pas touchés.
param(
    [Parameter(Mandatory = $true)][string]$Source,
    [int]$Hauteur = 720
)
# Pas de « Stop » global : ffmpeg écrit sa progression sur la sortie d'erreur, ce qui arrêterait le script.
if (-not (Get-Command ffmpeg -ErrorAction SilentlyContinue)) { throw "ffmpeg est introuvable. Installe-le avec : winget install Gyan.FFmpeg, puis rouvre PowerShell." }
$debit = if ($Hauteur -ge 1080) { 4500 } else { 2200 }
$sortie = Join-Path $Source 'web'
New-Item -ItemType Directory -Force $sortie -ErrorAction Stop | Out-Null
$videos = Get-ChildItem -LiteralPath $Source -File | Where-Object { $_.Extension -match '^\.(mp4|mkv|mov|avi|m4v|webm|wmv)$' }
if (-not $videos) { throw "Aucune vidéo dans $Source" }
$n = 0
foreach ($v in $videos) {
    $n++
    $cible = Join-Path $sortie ($v.BaseName + '.mp4')
    if (Test-Path -LiteralPath $cible) { Write-Host "[$n/$($videos.Count)] Déjà fait : $($v.Name)"; continue }
    # Déjà en H.264/AAC, pas plus haute que demandé et assez légère : simple copie, réorganisée pour démarrer vite.
    $info = & ffprobe -v error -show_entries format=bit_rate:stream=codec_type,codec_name,height -of json $v.FullName | ConvertFrom-Json
    $vid = $info.streams | Where-Object codec_type -eq 'video' | Select-Object -First 1
    $aud = $info.streams | Where-Object codec_type -eq 'audio' | Select-Object -First 1
    if ($vid.codec_name -eq 'h264' -and (-not $aud -or $aud.codec_name -eq 'aac') -and [int]$vid.height -le $Hauteur + 8 -and [double]$info.format.bit_rate -le $debit * 1000 * 1.1) {
        Write-Host "[$n/$($videos.Count)] $($v.Name) (déjà léger : copie sans réencoder)"
        & ffmpeg -hide_banner -loglevel warning -i $v.FullName -map 0:v:0 -map 0:a:0? -c copy -movflags +faststart $cible
        if ($LASTEXITCODE -ne 0) { Remove-Item -LiteralPath $cible -ErrorAction SilentlyContinue; Write-Warning "Échec pour $($v.Name)" }
        continue
    }
    Write-Host "[$n/$($videos.Count)] $($v.Name)"
    # H.264 + AAC : lisible partout. faststart : la lecture démarre sans attendre la fin du fichier.
    & ffmpeg -hide_banner -loglevel warning -stats -i $v.FullName `
        -map 0:v:0 -map 0:a:0? -c:v libx264 -preset slow -crf 23 -maxrate "$($debit)k" -bufsize "$($debit * 2)k" `
        -vf "scale=-2:'min($Hauteur,ih)'" -pix_fmt yuv420p -c:a aac -b:a 128k -ac 2 -movflags +faststart $cible
    if ($LASTEXITCODE -ne 0) { Remove-Item -LiteralPath $cible -ErrorAction SilentlyContinue; Write-Warning "Échec pour $($v.Name)" }
}
$total = (Get-ChildItem -LiteralPath $sortie -Filter *.mp4 | Measure-Object Length -Sum).Sum
Write-Host ("Terminé : {0:N1} Go dans {1}" -f ($total / 1GB), $sortie)
