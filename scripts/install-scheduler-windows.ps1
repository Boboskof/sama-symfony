# Script PowerShell pour installer le scheduler Symfony comme service Windows
# Nécessite NSSM (Non-Sucking Service Manager)
# Télécharger NSSM depuis : https://nssm.cc/download

param(
    [string]$PhpPath = "C:\php\php.exe",
    [string]$AppPath = "C:\Users\borys\Desktop\SYMFONY\sama_symfony",
    [string]$ServiceName = "SamaScheduler"
)

Write-Host "=== Installation du Scheduler Symfony pour SAMA ===" -ForegroundColor Cyan
Write-Host ""

# Vérifier que NSSM est disponible
$nssmPath = "nssm"
try {
    $null = Get-Command $nssmPath -ErrorAction Stop
} catch {
    Write-Host "❌ NSSM n'est pas trouvé dans le PATH." -ForegroundColor Red
    Write-Host "   Téléchargez NSSM depuis : https://nssm.cc/download" -ForegroundColor Yellow
    Write-Host "   Ou spécifiez le chemin complet avec -NssmPath" -ForegroundColor Yellow
    exit 1
}

# Vérifier que PHP existe
if (-not (Test-Path $PhpPath)) {
    Write-Host "❌ PHP introuvable : $PhpPath" -ForegroundColor Red
    Write-Host "   Utilisez -PhpPath pour spécifier le chemin correct" -ForegroundColor Yellow
    exit 1
}

# Vérifier que l'application existe
if (-not (Test-Path $AppPath)) {
    Write-Host "❌ Chemin de l'application introuvable : $AppPath" -ForegroundColor Red
    Write-Host "   Utilisez -AppPath pour spécifier le chemin correct" -ForegroundColor Yellow
    exit 1
}

Write-Host "Configuration :" -ForegroundColor Green
Write-Host "  PHP : $PhpPath"
Write-Host "  Application : $AppPath"
Write-Host "  Service : $ServiceName"
Write-Host ""

# Vérifier si le service existe déjà
$existingService = Get-Service -Name $ServiceName -ErrorAction SilentlyContinue
if ($existingService) {
    Write-Host "⚠️  Le service $ServiceName existe déjà." -ForegroundColor Yellow
    $response = Read-Host "Voulez-vous le supprimer et le recréer ? (O/N)"
    if ($response -eq "O" -or $response -eq "o") {
        Write-Host "Suppression du service existant..." -ForegroundColor Yellow
        Stop-Service -Name $ServiceName -ErrorAction SilentlyContinue
        & $nssmPath remove $ServiceName confirm
    } else {
        Write-Host "Installation annulée." -ForegroundColor Yellow
        exit 0
    }
}

Write-Host "Installation du service..." -ForegroundColor Green

# Installer le service
& $nssmPath install $ServiceName $PhpPath "bin/console scheduler:run"
if ($LASTEXITCODE -ne 0) {
    Write-Host "❌ Erreur lors de l'installation du service" -ForegroundColor Red
    exit 1
}

# Configurer le service
Write-Host "Configuration du service..." -ForegroundColor Green

& $nssmPath set $ServiceName AppDirectory $AppPath
& $nssmPath set $ServiceName DisplayName "SAMA Symfony Scheduler"
& $nssmPath set $ServiceName Description "Scheduler pour les tâches automatiques SAMA (rappels RDV, nettoyage logs)"
& $nssmPath set $ServiceName Start SERVICE_AUTO_START
& $nssmPath set $ServiceName AppStdout "$AppPath\var\log\scheduler.log"
& $nssmPath set $ServiceName AppStderr "$AppPath\var\log\scheduler-error.log"
& $nssmPath set $ServiceName AppRotateFiles 1
& $nssmPath set $ServiceName AppRotateOnline 1
& $nssmPath set $ServiceName AppRotateSeconds 86400
& $nssmPath set $ServiceName AppRotateBytes 10485760

Write-Host "✅ Service installé avec succès !" -ForegroundColor Green
Write-Host ""

# Démarrer le service
$response = Read-Host "Voulez-vous démarrer le service maintenant ? (O/N)"
if ($response -eq "O" -or $response -eq "o") {
    Write-Host "Démarrage du service..." -ForegroundColor Green
    Start-Service -Name $ServiceName
    Start-Sleep -Seconds 2
    
    $service = Get-Service -Name $ServiceName
    if ($service.Status -eq "Running") {
        Write-Host "✅ Service démarré avec succès !" -ForegroundColor Green
    } else {
        Write-Host "⚠️  Le service n'a pas pu démarrer. Vérifiez les logs :" -ForegroundColor Yellow
        Write-Host "   $AppPath\var\log\scheduler-error.log" -ForegroundColor Yellow
    }
}

Write-Host ""
Write-Host "=== Commandes utiles ===" -ForegroundColor Cyan
Write-Host "  Démarrer : Start-Service -Name $ServiceName"
Write-Host "  Arrêter : Stop-Service -Name $ServiceName"
Write-Host "  Redémarrer : Restart-Service -Name $ServiceName"
Write-Host "  Statut : Get-Service -Name $ServiceName"
Write-Host "  Logs : Get-Content $AppPath\var\log\scheduler.log -Tail 50 -Wait"
Write-Host ""










