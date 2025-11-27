# Script de nettoyage pour la mise en production
# Supprime les fichiers temporaires, cache, logs, et fichiers de developpement

Write-Host "=== Nettoyage du projet pour la production ===" -ForegroundColor Cyan
Write-Host ""

$itemsDeleted = 0
$itemsSkipped = 0

function Remove-ItemSafe {
    param([string]$Path, [string]$Description)
    
    if (Test-Path $Path) {
        try {
            if (Test-Path $Path -PathType Container) {
                Remove-Item -Path $Path -Recurse -Force
                Write-Host "[OK] Supprime : $Description" -ForegroundColor Green
                $script:itemsDeleted++
            } else {
                Remove-Item -Path $Path -Force
                Write-Host "[OK] Supprime : $Description" -ForegroundColor Green
                $script:itemsDeleted++
            }
        } catch {
            Write-Host "[ERREUR] Erreur lors de la suppression de $Description : $_" -ForegroundColor Red
            $script:itemsSkipped++
        }
    } else {
        Write-Host "[IGNORE] N'existe pas : $Description" -ForegroundColor Gray
    }
}

# 1. Archives ZIP de developpement
Write-Host "1. Suppression des archives ZIP..." -ForegroundColor Yellow
Get-ChildItem -Path "." -Filter "sama_symfony_archive_*.zip" -ErrorAction SilentlyContinue | ForEach-Object {
    Remove-ItemSafe $_.FullName "Archive ZIP : $($_.Name)"
}

# 2. Fichiers de backup SQL
Write-Host "`n2. Suppression des fichiers de backup SQL..." -ForegroundColor Yellow
if (Test-Path "backups") {
    Get-ChildItem -Path "backups" -Filter "*.sql" | ForEach-Object {
        Remove-ItemSafe $_.FullName "Backup SQL : $($_.Name)"
    }
}

# 3. Cache Symfony
Write-Host "`n3. Nettoyage du cache Symfony..." -ForegroundColor Yellow
if (Test-Path "var/cache") {
    Get-ChildItem -Path "var/cache" -Directory | ForEach-Object {
        Remove-ItemSafe $_.FullName "Cache : $($_.Name)"
    }
}

# 4. Logs
Write-Host "`n4. Nettoyage des logs..." -ForegroundColor Yellow
if (Test-Path "var/log") {
    Get-ChildItem -Path "var/log" -Filter "*.log" | ForEach-Object {
        Remove-ItemSafe $_.FullName "Log : $($_.Name)"
    }
}

# 5. Fichiers de test temporaires
Write-Host "`n5. Suppression des fichiers de test temporaires..." -ForegroundColor Yellow
Remove-ItemSafe "scripts/test-audit-buffer.php" "Fichier de test temporaire"

# 6. Dossier out/ (documentation generee)
Write-Host "`n6. Suppression du dossier out/..." -ForegroundColor Yellow
Remove-ItemSafe "out" "Dossier de documentation generee"

# 7. Fichiers .env.local (ne pas supprimer, juste avertir)
Write-Host "`n7. Verification des fichiers sensibles..." -ForegroundColor Yellow
if (Test-Path ".env.local") {
    Write-Host "[ATTENTION] .env.local existe. Assurez-vous qu'il n'est pas commite en production !" -ForegroundColor Red
} else {
    Write-Host "[OK] Pas de .env.local trouve" -ForegroundColor Green
}

# 8. Verifier les fichiers de cles JWT
Write-Host "`n8. Verification des cles JWT..." -ForegroundColor Yellow
if (Test-Path "config/jwt") {
    $jwtFiles = Get-ChildItem -Path "config/jwt" -Filter "*.pem" -ErrorAction SilentlyContinue
    if ($jwtFiles -and $jwtFiles.Count -gt 0) {
        Write-Host "[ATTENTION] Des cles JWT sont presentes. Assurez-vous qu'elles ne sont pas commitees !" -ForegroundColor Red
        Write-Host "   Les cles JWT doivent etre generees sur le serveur de production." -ForegroundColor Yellow
    }
}

# 9. Nettoyage des fichiers de storage temporaires
Write-Host "`n9. Nettoyage du storage temporaire..." -ForegroundColor Yellow
if (Test-Path "var/storage") {
    Get-ChildItem -Path "var/storage" -Recurse -File -ErrorAction SilentlyContinue | Where-Object {
        $_.Extension -in @('.tmp', '.temp', '.cache')
    } | ForEach-Object {
        Remove-ItemSafe $_.FullName "Fichier temporaire : $($_.Name)"
    }
}

# 10. Verifier les uploads (ne pas supprimer, juste informer)
Write-Host "`n10. Verification des uploads..." -ForegroundColor Yellow
if (Test-Path "public/uploads") {
    $uploadCount = (Get-ChildItem -Path "public/uploads" -Recurse -File -ErrorAction SilentlyContinue).Count
    Write-Host "[INFO] $uploadCount fichier(s) dans public/uploads (conserves)" -ForegroundColor Cyan
}

Write-Host "`n=== Resume du nettoyage ===" -ForegroundColor Cyan
Write-Host "Elements supprimes : $itemsDeleted" -ForegroundColor Green
Write-Host "Elements ignores/erreurs : $itemsSkipped" -ForegroundColor $(if ($itemsSkipped -eq 0) { "Green" } else { "Yellow" })
Write-Host ""

Write-Host "=== Actions recommandees avant la production ===" -ForegroundColor Cyan
Write-Host "1. Verifier que .env.local n'est pas commite" -ForegroundColor Yellow
Write-Host "2. Verifier que les cles JWT ne sont pas commitees" -ForegroundColor Yellow
Write-Host "3. Generer les cles JWT sur le serveur de production" -ForegroundColor Yellow
Write-Host "4. Configurer les variables d'environnement sur le serveur" -ForegroundColor Yellow
Write-Host "5. Executer : composer install --no-dev --optimize-autoloader" -ForegroundColor Yellow
Write-Host "6. Executer : php bin/console cache:clear --env=prod" -ForegroundColor Yellow
Write-Host "7. Executer : php bin/console doctrine:migrations:migrate --no-interaction" -ForegroundColor Yellow
Write-Host ""
