# Script pour creer une archive ZIP du projet sans donnees sensibles
# Usage: .\create-archive.ps1

$ErrorActionPreference = "Stop"

Write-Host "Creation de l'archive du projet SAMA..." -ForegroundColor Cyan

# Nom de l'archive
$archiveName = "sama_symfony_archive_$(Get-Date -Format 'yyyyMMdd_HHmmss').zip"
$tempDir = "temp_archive_$(Get-Date -Format 'yyyyMMddHHmmss')"

# Creer le repertoire temporaire
New-Item -ItemType Directory -Path $tempDir -Force | Out-Null
Write-Host "Repertoire temporaire cree: $tempDir" -ForegroundColor Green

# Creer .env.example si il n'existe pas
if (-not (Test-Path ".env.example")) {
    Write-Host "Creation de .env.example avec valeurs factices..." -ForegroundColor Yellow
    
    $envExample = @"
###> symfony/framework-bundle ###
APP_ENV=dev
APP_SECRET=your-secret-key-here-change-in-production
###< symfony/framework-bundle ###

###> doctrine/doctrine-bundle ###
DATABASE_URL="postgresql://app:!ChangeMe!@127.0.0.1:5432/sama?serverVersion=17&charset=utf8"
###< doctrine/doctrine-bundle ###

###> lexik/jwt-authentication-bundle ###
JWT_SECRET_KEY=%kernel.project_dir%/config/jwt/private.pem
JWT_PUBLIC_KEY=%kernel.project_dir%/config/jwt/public.pem
JWT_PASSPHRASE=your-jwt-passphrase-here-change-in-production
###< lexik/jwt-authentication-bundle ###

###> nelmio/cors-bundle ###
CORS_ALLOW_ORIGIN=^https?://(localhost|127\.0\.0\.1)(:[0-9]+)?$
###< nelmio/cors-bundle ###

###> symfony/mailer ###
MAILER_DSN=null://null
###< symfony/mailer ###
"@
    
    $envExample | Out-File -FilePath ".env.example" -Encoding UTF8
    Write-Host ".env.example cree" -ForegroundColor Green
}

# Copier .env.example
Copy-Item ".env.example" "$tempDir\.env.example" -Force

# Fichiers racine a inclure
Write-Host "Copie des fichiers racine..." -ForegroundColor Yellow
$rootFiles = @(
    "README.md",
    "composer.json",
    "composer.lock",
    "symfony.lock",
    ".gitignore",
    "compose.yaml",
    "phpunit.dist.xml",
    "phpstan.dist.neon",
    "phpstan.neon",
    "rector.php",
    "importmap.php"
)

foreach ($file in $rootFiles) {
    if (Test-Path $file) {
        Copy-Item $file "$tempDir\$file" -Force
        Write-Host "  Copie: $file" -ForegroundColor Gray
    }
}

# Copier les dossiers cles
Write-Host "Copie des dossiers cles..." -ForegroundColor Yellow

# Backend Symfony
$directories = @(
    "config",
    "src",
    "migrations",
    "public",
    "templates",
    "translations"
)

foreach ($dir in $directories) {
    if (Test-Path $dir) {
        Write-Host "  Copie: $dir/" -ForegroundColor Gray
        Copy-Item -Path $dir -Destination "$tempDir\$dir" -Recurse -Force
    }
}

# Copier les fichiers de documentation
Write-Host "Copie des fichiers de documentation..." -ForegroundColor Yellow
$docFiles = Get-ChildItem -Path . -Filter "*.md" -File | Where-Object { $_.Name -ne "README.md" }
foreach ($doc in $docFiles) {
    Copy-Item $doc.FullName "$tempDir\$($doc.Name)" -Force
    Write-Host "  Copie: $($doc.Name)" -ForegroundColor Gray
}

# Copier les fixtures
if (Test-Path "src/DataFixtures") {
    Write-Host "  Copie: src/DataFixtures/" -ForegroundColor Gray
    Copy-Item -Path "src/DataFixtures" -Destination "$tempDir\src\DataFixtures" -Recurse -Force
}

# Copier les stories
if (Test-Path "src/Story") {
    Write-Host "  Copie: src/Story/" -ForegroundColor Gray
    Copy-Item -Path "src/Story" -Destination "$tempDir\src\Story" -Recurse -Force
}

# Copier les tests
if (Test-Path "tests") {
    Write-Host "  Copie: tests/" -ForegroundColor Gray
    Copy-Item -Path "tests" -Destination "$tempDir\tests" -Recurse -Force
}

# Copier assets (si present)
if (Test-Path "assets") {
    Write-Host "  Copie: assets/" -ForegroundColor Gray
    Copy-Item -Path "assets" -Destination "$tempDir\assets" -Recurse -Force -Exclude "vendor"
}

# Nettoyer les fichiers sensibles et temporaires
Write-Host "Nettoyage des fichiers sensibles..." -ForegroundColor Yellow

# Supprimer les fichiers sensibles
$sensitiveFiles = @(
    "\.env$",
    "\.env\.local$",
    "\.env\..*\.local$",
    "config/jwt/.*\.pem$",
    "config/secrets/.*",
    "var/.*",
    "public/uploads/.*",
    "\.DS_Store$",
    "Thumbs\.db$"
)

# Supprimer les dossiers a exclure
Get-ChildItem -Path $tempDir -Recurse -File | Where-Object {
    $file = $_
    $shouldDelete = $false
    foreach ($pattern in $sensitiveFiles) {
        if ($file.FullName -match $pattern) {
            $shouldDelete = $true
            break
        }
    }
    # Exclure les fichiers dans var/ et public/uploads/
    if ($file.FullName -match "\\var\\" -or $file.FullName -match "\\public\\uploads\\") {
        $shouldDelete = $true
    }
    if ($shouldDelete) {
        Remove-Item $file.FullName -Force -ErrorAction SilentlyContinue
    }
}

# Supprimer les dossiers vides
Get-ChildItem -Path $tempDir -Recurse -Directory | Where-Object {
    $_.GetFiles().Count -eq 0 -and $_.GetDirectories().Count -eq 0
} | Remove-Item -Force -ErrorAction SilentlyContinue

# Creer l'archive ZIP
Write-Host "Creation de l'archive ZIP..." -ForegroundColor Yellow

# Verifier si .NET Compression est disponible (PowerShell 5.1+)
if (Get-Command Compress-Archive -ErrorAction SilentlyContinue) {
    Compress-Archive -Path "$tempDir\*" -DestinationPath $archiveName -Force
    Write-Host "Archive creee: $archiveName" -ForegroundColor Green
} else {
    # Fallback: utiliser System.IO.Compression
    Add-Type -AssemblyName System.IO.Compression.FileSystem
    [System.IO.Compression.ZipFile]::CreateFromDirectory($tempDir, $archiveName)
    Write-Host "Archive creee: $archiveName" -ForegroundColor Green
}

# Nettoyer le repertoire temporaire
Write-Host "Nettoyage..." -ForegroundColor Yellow
Remove-Item -Path $tempDir -Recurse -Force
Write-Host "Repertoire temporaire supprime" -ForegroundColor Green

# Afficher les informations de l'archive
$archiveSize = (Get-Item $archiveName).Length / 1MB
Write-Host ""
Write-Host "Archive creee avec succes!" -ForegroundColor Green
Write-Host "   Fichier: $archiveName" -ForegroundColor Cyan
Write-Host "   Taille: $([math]::Round($archiveSize, 2)) MB" -ForegroundColor Cyan
Write-Host ""
Write-Host "IMPORTANT:" -ForegroundColor Yellow
Write-Host "   - Verifiez que .env.example contient des valeurs factices" -ForegroundColor Yellow
Write-Host "   - Aucun fichier .env reel n'a ete inclus" -ForegroundColor Yellow
Write-Host "   - Les cles JWT n'ont pas ete incluses" -ForegroundColor Yellow
Write-Host "   - Les uploads et fichiers temporaires ont ete exclus" -ForegroundColor Yellow
Write-Host ""
