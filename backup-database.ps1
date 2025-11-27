# Script de sauvegarde de la base de donnees PostgreSQL
# Avant de changer le mot de passe

Write-Host "========================================" -ForegroundColor Cyan
Write-Host "Sauvegarde de la base de donnees" -ForegroundColor Cyan
Write-Host "========================================" -ForegroundColor Cyan
Write-Host ""

# Parametres
$backupDir = ".\backups"
$timestamp = Get-Date -Format "yyyyMMdd_HHmmss"
$backupFile = "$backupDir\sama_backup_$timestamp.sql"

# Creer le dossier de sauvegarde
if (-not (Test-Path $backupDir)) {
    New-Item -ItemType Directory -Path $backupDir | Out-Null
    Write-Host "[OK] Dossier de sauvegarde cree: $backupDir" -ForegroundColor Green
}

Write-Host "Sauvegarde en cours..." -ForegroundColor Yellow
Write-Host "Fichier: $backupFile" -ForegroundColor Gray
Write-Host ""

# Essayer de se connecter avec differentes methodes
$backupSuccess = $false

# Methode 1: Avec le mot de passe du .env
$envFile = ".env.local"
if (-not (Test-Path $envFile)) {
    $envFile = ".env"
}

if (Test-Path $envFile) {
    $dbUrl = Get-Content $envFile | Select-String "DATABASE_URL" | Where-Object { $_ -notmatch "^#" -and $_ -match "postgresql://" } | Select-Object -First 1
    
    if ($dbUrl) {
        $urlString = $dbUrl.ToString()
        if ($urlString -match "postgresql://") {
            $urlString = $urlString -replace ".*DATABASE_URL=", "" -replace '"', ""
            $parts = $urlString -split "@"
            if ($parts.Length -eq 2) {
                $userPass = $parts[0] -replace "postgresql://", "" -split ":"
                $dbUser = $userPass[0]
                $dbPass = $userPass[1]
                $hostDb = $parts[1] -split "/"
                $hostPort = $hostDb[0] -split ":"
                $dbHost = $hostPort[0]
                $dbPort = $hostPort[1]
                $dbName = ($hostDb[1] -split "\?")[0]
                
                Write-Host "Tentative de sauvegarde avec l'utilisateur: $dbUser" -ForegroundColor Gray
                $env:PGPASSWORD = $dbPass
                $result = pg_dump -h $dbHost -p $dbPort -U $dbUser -d $dbName -F p > $backupFile 2>&1
                Remove-Item Env:\PGPASSWORD -ErrorAction SilentlyContinue
                
                if ($LASTEXITCODE -eq 0 -and (Test-Path $backupFile) -and (Get-Item $backupFile).Length -gt 0) {
                    $backupSuccess = $true
                }
            }
        }
    }
}

# Methode 2: Essayer avec l'utilisateur Windows (si la methode 1 a echoue)
if (-not $backupSuccess) {
    Write-Host "Tentative avec l'utilisateur Windows..." -ForegroundColor Gray
    $result = pg_dump -h 127.0.0.1 -p 5432 -U $env:USERNAME -d sama -F p > $backupFile 2>&1
    
    if ($LASTEXITCODE -eq 0 -and (Test-Path $backupFile) -and (Get-Item $backupFile).Length -gt 0) {
        $backupSuccess = $true
    }
}

# Methode 3: Essayer avec postgres sans mot de passe (si authentification trust)
if (-not $backupSuccess) {
    Write-Host "Tentative avec authentification trust..." -ForegroundColor Gray
    $result = pg_dump -h 127.0.0.1 -p 5432 -U postgres -d sama -F p > $backupFile 2>&1
    
    if ($LASTEXITCODE -eq 0 -and (Test-Path $backupFile) -and (Get-Item $backupFile).Length -gt 0) {
        $backupSuccess = $true
    }
}

if ($backupSuccess) {
    $fileSize = (Get-Item $backupFile).Length / 1MB
    Write-Host ""
    Write-Host "[OK] Sauvegarde reussie!" -ForegroundColor Green
    Write-Host "Fichier: $backupFile" -ForegroundColor White
    Write-Host "Taille: $([math]::Round($fileSize, 2)) MB" -ForegroundColor White
    Write-Host ""
    Write-Host "Vous pouvez maintenant changer le mot de passe en toute securite." -ForegroundColor Yellow
} else {
    Write-Host ""
    Write-Host "[ATTENTION] Impossible de creer une sauvegarde automatique" -ForegroundColor Yellow
    Write-Host "Causes possibles:" -ForegroundColor Yellow
    Write-Host "  - Mot de passe incorrect" -ForegroundColor Gray
    Write-Host "  - Probleme de connexion" -ForegroundColor Gray
    Write-Host ""
    Write-Host "Mais ne vous inquietez pas:" -ForegroundColor Cyan
    Write-Host "  - Le changement de mot de passe ne supprime PAS les donnees" -ForegroundColor White
    Write-Host "  - Il change uniquement le mot de passe de l'utilisateur" -ForegroundColor White
    Write-Host "  - Toutes vos donnees restent intactes" -ForegroundColor White
    Write-Host ""
    Write-Host "Voulez-vous continuer quand meme? (O/N)" -ForegroundColor Yellow
}

Write-Host ""
Write-Host "========================================" -ForegroundColor Cyan
















