<?php

namespace App\EventListener;

use App\Service\AuditService;
use Lexik\Bundle\JWTAuthenticationBundle\Event\AuthenticationSuccessEvent;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Listener pour personnaliser la réponse de succès d'authentification JWT
 * 
 * Garantit que le format de réponse est : { "token": "..." }
 * Compatible avec les formats attendus : { "token": "..." } ou { "access_token": "..." }
 * 
 * Enregistre également les connexions dans l'audit avec un message clair.
 */
class JWTAuthenticationSuccessListener
{
    public function __construct(
        private readonly AuditService $auditService,
        private readonly RequestStack $requestStack
    ) {
    }

    /**
     * Personnalise la réponse de succès d'authentification et log la connexion
     * 
     * @param AuthenticationSuccessEvent $event
     * @return void
     */
    public function onAuthenticationSuccessResponse(AuthenticationSuccessEvent $event): void
    {
        $data = $event->getData();
        $user = $event->getUser();

        // Le handler par défaut de LexikJWT retourne déjà { "token": "..." }
        // On s'assure que le format est correct
        if (!isset($data['token']) && isset($data['access_token'])) {
            // Si le format est access_token, on le convertit en token
            $data['token'] = $data['access_token'];
            unset($data['access_token']);
        }

        // Ajouter des informations utilisateur si nécessaire
        // (optionnel, pour compatibilité avec certains frontends)
        if ($user && method_exists($user, 'getId')) {
            $data['user'] = [
                'id' => $user->getId(),
                'email' => method_exists($user, 'getEmail') ? $user->getEmail() : null,
            ];
        }

        $event->setData($data);

        // Logger la connexion dans l'audit avec un message clair
        if ($user && method_exists($user, 'getId')) {
            $request = $this->requestStack->getCurrentRequest();
            $email = method_exists($user, 'getEmail') ? $user->getEmail() : 'Utilisateur inconnu';
            
            $this->auditService->logSystemEvent(
                $user,
                'LOGIN',
                "Connexion réussie de l'utilisateur {$email}",
                [
                    'email' => $email,
                    'ip' => $request?->getClientIp(),
                    'user_agent' => $request?->headers->get('User-Agent'),
                ]
            );
        }
    }
}


