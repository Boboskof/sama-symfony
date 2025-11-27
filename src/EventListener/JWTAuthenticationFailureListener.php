<?php

namespace App\EventListener;

use App\Service\AuditService;
use Lexik\Bundle\JWTAuthenticationBundle\Event\AuthenticationFailureEvent;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Listener pour logger les échecs d'authentification JWT
 * 
 * Enregistre les tentatives de connexion échouées dans l'audit avec un message clair.
 */
class JWTAuthenticationFailureListener
{
    public function __construct(
        private readonly AuditService $auditService,
        private readonly RequestStack $requestStack
    ) {
    }

    /**
     * Log les échecs d'authentification
     * 
     * @param AuthenticationFailureEvent $event
     * @return void
     */
    public function onAuthenticationFailureResponse(AuthenticationFailureEvent $event): void
    {
        $request = $this->requestStack->getCurrentRequest();
        $exception = $event->getException();
        
        // Extraire l'email de la requête si disponible
        $email = null;
        if ($request) {
            $content = json_decode($request->getContent(), true);
            $email = $content['email'] ?? $content['username'] ?? null;
        }

        $errorMessage = $exception->getMessage();
        $message = $email 
            ? "Tentative de connexion échouée pour l'utilisateur {$email} : {$errorMessage}"
            : "Tentative de connexion échouée : {$errorMessage}";

        // Logger l'échec de connexion (sans utilisateur car non authentifié)
        $this->auditService->logSystemEvent(
            null, // Pas d'utilisateur car connexion échouée
            'LOGIN_FAILED',
            $message,
            [
                'email' => $email,
                'ip' => $request?->getClientIp(),
                'user_agent' => $request?->headers->get('User-Agent'),
                'error' => $errorMessage,
            ]
        );
    }
}













