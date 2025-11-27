# Script PowerShell pour la suppression automatique des logs d'audit
# Usage: .\scripts\cleanup-audit-logs.ps1 -Days 90

param(
    [int]$Days = 90,
    [switch]$DryRun = $false
)

# Chemin vers le projet Symfony
$ProjectPath = Split-Path -Parent $PSScriptRoot
$ConsolePath = Join-Path $ProjectPath "bin\console"

# Vérifier que le fichier console existe
if (-not (Test-Path $ConsolePath)) {
    Write-Error "Le fichier bin/console n'existe pas dans : $ProjectPath"
    exit 1
}

# Construire la commande
$Command = "php `"$ConsolePath`" app:audit:cleanup --days=$Days --force"

if ($DryRun) {
    $Command = "php `"$ConsolePath`" app:audit:cleanup --days=$Days --dry-run"
}

Write-Host "Exécution de la commande de nettoyage..." -ForegroundColor Cyan
Write-Host "Commande: $Command" -ForegroundColor Gray

# Exécuter la commande
try {
    Push-Location $ProjectPath
    Invoke-Expression $Command
    
    if ($LASTEXITCODE -eq 0) {
        Write-Host "`nNettoyage terminé avec succès !" -ForegroundColor Green
    } else {
        Write-Host "`nErreur lors du nettoyage (code: $LASTEXITCODE)" -ForegroundColor Red
        exit $LASTEXITCODE
    }
} catch {
    Write-Error "Erreur lors de l'exécution : $_"
    exit 1
} finally {
    Pop-Location
}














