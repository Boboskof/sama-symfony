<?php

namespace App\EventListener;

use App\Service\AuditService;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Http\Event\LogoutEvent;
use Symfony\Component\Security\Http\Event\TokenDeauthenticatedEvent;

/**
 * Listener pour logger les déconnexions
 * 
 * Enregistre les déconnexions dans l'audit avec un message clair.
 */
class LogoutListener implements EventSubscriberInterface
{
    public function __construct(
        private readonly AuditService $auditService,
        private readonly RequestStack $requestStack
    ) {
    }

    /**
     * Obtenir les événements écoutés
     *
     * @return array Configuration des événements
     */
    public static function getSubscribedEvents(): array
    {
        return [
            LogoutEvent::class => 'onLogout',
        ];
    }

    /**
     * Log la déconnexion
     * 
     * @param LogoutEvent $event
     * @return void
     */
    public function onLogout(LogoutEvent $event): void
    {
        $token = $event->getToken();
        $user = $token?->getUser();

        if ($user && method_exists($user, 'getId')) {
            $request = $this->requestStack->getCurrentRequest();
            $email = method_exists($user, 'getEmail') ? $user->getEmail() : 'Utilisateur inconnu';
            
            $this->auditService->logSystemEvent(
                $user,
                'LOGOUT',
                "Déconnexion de l'utilisateur {$email}",
                [
                    'email' => $email,
                    'ip' => $request?->getClientIp(),
                    'user_agent' => $request?->headers->get('User-Agent'),
                ]
            );
        }
    }
}













