<?php

namespace App\EventListener;

use App\Service\AuditBuffer;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

/**
 * Listener pour l'audit des requêtes HTTP
 *
 * Ce listener écoute l'événement REQUEST du kernel Symfony
 * pour capturer les métadonnées de requête nécessaires à l'audit.
 * Il s'exécute après le firewall/sécurité pour garantir que le token
 * de sécurité est disponible.
 *
 * Fonctionnalités principales :
 * - Capture des métadonnées de requête
 * - Filtrage du bruit (HEAD, OPTIONS, assets, profiler)
 * - Pousse les données dans le buffer d'audit
 *
 * @author Borys web5
 * @version 2.0
 */
final class AuditListener implements EventSubscriberInterface
{
    public function __construct(
        private readonly TokenStorageInterface $tokens,
        private readonly AuditBuffer $buffer
    ) {
    }

    /**
     * Obtenir les événements écoutés
     *
     * @return array Configuration des événements
     */
    public static function getSubscribedEvents(): array
    {
        // IMPORTANT: exécuter après le firewall (token présent)
        return [
            KernelEvents::REQUEST => ['onKernelRequest', -255],
        ];
    }

    /**
     * Gestionnaire pour l'événement de requête du kernel
     *
     * Ce handler s'exécute après le firewall/sécurité pour garantir que
     * le token de sécurité est disponible. Il capture les métadonnées
     * de requête et les pousse dans le buffer d'audit.
     *
     * @param RequestEvent $event Événement de requête
     *
     * @return void
     */
    public function onKernelRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $req = $event->getRequest();
        $path = $req->getPathInfo();
        $method = $req->getMethod();

        // Filtrage du bruit
        if (in_array($method, ['HEAD', 'OPTIONS'], true)) {
            return;
        }
        if (str_starts_with($path, '/_wdt') || str_starts_with($path, '/_profiler') || str_starts_with($path, '/assets')) {
            return;
        }

        // Filtrer les requêtes API automatiques inutiles (polling, vérification de session, etc.)
        $excludedPaths = [
            '/api/me',                    // Vérification de session
            '/api/me/notes',              // Notes de l'utilisateur
            '/api/token/validate',        // Validation de token
            '/api/token/refresh',         // Rafraîchissement de token
            '/api/token/logout',          // Déconnexion (logué séparément)
        ];

        // Exclure les chemins qui commencent par ces patterns
        foreach ($excludedPaths as $excludedPath) {
            if ($path === $excludedPath || str_starts_with($path, $excludedPath . '/')) {
                return;
            }
        }

        // Ne pas enregistrer les requêtes GET (sauf si c'est une action importante)
        // Les GET sont généralement des lectures et ne nécessitent pas d'audit
        // Seules les actions de modification (POST, PUT, PATCH, DELETE) sont importantes
        if ($method === 'GET') {
            return;
        }

        $token = $this->tokens->getToken();
        $user = $token?->getUser();

        // Ne pas auditer les requêtes anonymes
        if (!\is_object($user)) {
            return;
        }

        // Pousse un événement minimal conforme à la table audit_logs
        $this->buffer->push([
            'user_id' => method_exists($user, 'getId') ? $user->getId() : null, // uuid
            'action' => 'HTTP_REQUEST',
            'entity_type' => 'kernel.request',
            'entity_id' => '', // pas d'entité => chaîne vide
            'payload' => ['method' => $method, 'path' => $path],
            'ip' => $req->getClientIp(),
            'message' => null,
            // 'created_at' sera rempli automatiquement par AuditBuffer
        ]);
    }
}
