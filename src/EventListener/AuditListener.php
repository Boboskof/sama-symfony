<?php

namespace App\EventListener;

use App\Entity\User;
use App\Service\AuditService;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Http\Event\InteractiveLoginEvent;
use Symfony\Component\Security\Http\Event\LogoutEvent;

/**
 * Listener pour l'audit des événements système et de sécurité
 *
 * Ce listener écoute les événements du kernel Symfony et de sécurité
 * pour enregistrer automatiquement les actions importantes comme les
 * connexions/déconnexions, les requêtes API, et autres événements système.
 *
 * Fonctionnalités principales :
 * - Audit des connexions utilisateur (InteractiveLoginEvent)
 * - Audit des déconnexions utilisateur (LogoutEvent)
 * - Audit des requêtes API importantes
 * - Capture des métadonnées de requête
 * - Gestion des erreurs et exceptions
 * - Filtrage des requêtes non pertinentes
 *
 * @author Borys web5
 * @version 1.0
 */
class AuditListener implements EventSubscriberInterface
{
    /** @var array Routes à exclure de l'audit */
    private const EXCLUDED_ROUTES = [
        '_profiler',
        '_wdt',
        'app_audit',
        'api_search',
    ];

    /** @var array Méthodes HTTP à exclure */
    private const EXCLUDED_METHODS = [
        'OPTIONS',
        'HEAD',
    ];

    /**
     * Constructeur du listener d'audit
     *
     * @param AuditService $auditService Service d'audit pour enregistrer les logs
     */
    public function __construct(
        private AuditService $auditService,
        private TokenStorageInterface $tokenStorage,
        private bool $capture2xxEnabled = false,
        private array $capture2xxRoutes = [],
        private int $maxBodySize = 5000
    ) {}

    /**
     * Obtenir les événements écoutés
     *
     * @return array Configuration des événements
     */
    public static function getSubscribedEvents(): array
    {
        return [
            InteractiveLoginEvent::class => 'onInteractiveLogin',
            LogoutEvent::class => 'onLogout',
            KernelEvents::REQUEST => ['onKernelRequest', 1024],
            KernelEvents::RESPONSE => ['onKernelResponse', -1024],
        ];
    }

    /**
     * Gestionnaire pour l'événement de connexion interactive
     *
     * @param InteractiveLoginEvent $event Événement de connexion
     *
     * @return void
     */
    public function onInteractiveLogin(InteractiveLoginEvent $event): void
    {
        $user = $event->getAuthenticationToken()->getUser();

        if (!$user instanceof User) {
            return;
        }

        try {
            $this->auditService->logSystemEvent(
                $user,
                'LOGIN',
                'Connexion utilisateur réussie',
                [
                    'login_method' => 'interactive',
                    'request_uri' => $event->getRequest()->getRequestUri(),
                    'user_agent' => $event->getRequest()->headers->get('User-Agent'),
                ]
            );
        } catch (\Exception $e) {
            // Logger l'erreur mais ne pas interrompre le processus de connexion
            error_log('Erreur audit login: ' . $e->getMessage());
        }
    }

    /**
     * Gestionnaire pour l'événement de déconnexion
     *
     * @param LogoutEvent $event Événement de déconnexion
     *
     * @return void
     */
    public function onLogout(LogoutEvent $event): void
    {
        $user = $event->getToken()?->getUser();

        if (!$user instanceof User) {
            return;
        }

        try {
            $this->auditService->logSystemEvent(
                $user,
                'LOGOUT',
                'Déconnexion utilisateur',
                [
                    'logout_method' => 'manual',
                    'request_uri' => $event->getRequest()->getRequestUri(),
                    'session_duration' => $this->calculateSessionDuration($event->getRequest()),
                ]
            );
        } catch (\Exception $e) {
            // Logger l'erreur mais ne pas interrompre le processus de déconnexion
            error_log('Erreur audit logout: ' . $e->getMessage());
        }
    }

    /**
     * Gestionnaire pour l'événement de requête du kernel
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

        $request = $event->getRequest();

        // Vérifier si la requête doit être auditée
        if (!$this->shouldAuditRequest($request)) {
            return;
        }

        // Stocker les informations de requête pour l'audit de réponse
        $request->attributes->set('_audit_start_time', microtime(true));
        $request->attributes->set('_audit_user', $this->getCurrentUser($request));
    }

    /**
     * Gestionnaire pour l'événement de réponse du kernel
     *
     * @param ResponseEvent $event Événement de réponse
     *
     * @return void
     */
    public function onKernelResponse(ResponseEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();
        $response = $event->getResponse();

        // Vérifier si la requête doit être auditée
        if (!$this->shouldAuditRequest($request)) {
            return;
        }

        $user = $request->attributes->get('_audit_user');
        $startTime = $request->attributes->get('_audit_start_time', 0);

        try {
            $statusCode = $response->getStatusCode();

            $requestData = $this->getRequestData($request);
            $responseData = $this->getResponseData($response);

            // Si 2xx et capture activée pour la route courante, capturer aussi la réponse (tronquée)
            if ($statusCode < 400 && $this->capture2xxEnabled && $this->isWhitelistedRoute($request->attributes->get('_route'))) {
                if ($responseData === null) {
                    $responseData = $this->getResponseData($response, true);
                }
            }

            $this->auditService->logApiRequest(
                $user,
                $request->getMethod(),
                $request->getRequestUri(),
                $statusCode,
                $requestData,
                $responseData,
                $this->maxBodySize
            );
        } catch (\Exception $e) {
            // Logger l'erreur mais ne pas interrompre la réponse
            error_log('Erreur audit API request: ' . $e->getMessage());
        }
    }

    /**
     * Vérifier si une requête doit être auditée
     *
     * @param \Symfony\Component\HttpFoundation\Request $request Requête à vérifier
     *
     * @return bool True si la requête doit être auditée
     */
    private function shouldAuditRequest($request): bool
    {
        $route = $request->attributes->get('_route');

        // Exclure certaines routes
        if ($route && $this->isExcludedRoute($route)) {
            return false;
        }

        // Exclure certaines méthodes HTTP
        if (in_array($request->getMethod(), self::EXCLUDED_METHODS)) {
            return false;
        }

        // Auditer seulement les routes API
        if (!str_starts_with($request->getPathInfo(), '/api/')) {
            return false;
        }

        return true;
    }

    /**
     * Vérifier si une route est exclue de l'audit
     *
     * @param string $route Nom de la route
     *
     * @return bool True si la route est exclue
     */
    private function isExcludedRoute(string $route): bool
    {
        foreach (self::EXCLUDED_ROUTES as $excludedRoute) {
            if (str_starts_with($route, $excludedRoute)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Obtenir l'utilisateur actuel depuis la requête
     *
     * @param \Symfony\Component\HttpFoundation\Request $request Requête
     *
     * @return User|null Utilisateur connecté
     */
    private function getCurrentUser($request): ?User
    {
        $token = $this->tokenStorage->getToken();

        if (!$token) {
            return null;
        }

        $user = $token->getUser();

        return $user instanceof User ? $user : null;
    }

    /**
     * Obtenir les données de la requête pour l'audit
     *
     * @param \Symfony\Component\HttpFoundation\Request $request Requête
     *
     * @return array|null Données de la requête
     */
    private function getRequestData($request): ?array
    {
        // Ne pas logger les mots de passe ou tokens
        $excludedFields = ['password', 'token', 'api_key', 'secret'];

        $data = [];

        // Données POST/PUT
        if (in_array($request->getMethod(), ['POST', 'PUT', 'PATCH'])) {
            $content = $request->getContent();
            if ($content) {
                $jsonData = json_decode($content, true);
                if ($jsonData) {
                    $data = $this->filterSensitiveData($jsonData, $excludedFields);
                }
            }
        }

        // Paramètres de requête
        $queryParams = $request->query->all();
        $data['query_params'] = $this->filterSensitiveData($queryParams, $excludedFields);

        return !empty($data) ? $data : null;
    }

    /**
     * Obtenir les données de la réponse pour l'audit
     *
     * @param \Symfony\Component\HttpFoundation\Response $response Réponse
     *
     * @return array|null Données de la réponse
     */
    private function getResponseData($response, bool $force = false): ?array
    {
        if ($response->getStatusCode() >= 400 || $force) {
            $content = $response->getContent();
            if ($content) {
                $jsonData = json_decode($content, true);
                if ($jsonData !== null) {
                    return $this->truncateArray($jsonData, $this->maxBodySize);
                }
                // Réponse non-JSON: tronquer le texte brut
                $max = max(0, $this->maxBodySize - 3);
                return ['content' => mb_substr($content, 0, $max) . (strlen($content) > $max ? '...' : '')];
            }
        }

        return null;
    }

    /**
     * Tronquer un tableau (après encodage JSON) à un budget d'octets.
     */
    private function truncateArray(array $data, int $maxBytes): array
    {
        $json = json_encode($data, JSON_UNESCAPED_UNICODE);
        if ($json === false) {
            return $data;
        }
        if (strlen($json) <= $maxBytes) {
            return $data;
        }
        $truncated = substr($json, 0, max(0, $maxBytes - 100)) . '...';
        return [
            'truncated' => true,
            'original_size' => strlen($json),
            'max_size' => $maxBytes,
            'data' => $truncated,
        ];
    }

    private function isWhitelistedRoute(?string $routeName): bool
    {
        if ($routeName === null) {
            return false;
        }
        foreach ($this->capture2xxRoutes as $allowed) {
            if ($routeName === $allowed || str_starts_with($routeName, $allowed)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Filtrer les données sensibles
     *
     * @param array $data Données à filtrer
     * @param array $excludedFields Champs à exclure
     *
     * @return array Données filtrées
     */
    private function filterSensitiveData(array $data, array $excludedFields): array
    {
        foreach ($data as $key => $value) {
            if (in_array(strtolower($key), $excludedFields)) {
                $data[$key] = '[FILTERED]';
            } elseif (is_array($value)) {
                $data[$key] = $this->filterSensitiveData($value, $excludedFields);
            }
        }

        return $data;
    }

    /**
     * Calculer la durée de session
     *
     * @param \Symfony\Component\HttpFoundation\Request $request Requête
     *
     * @return int|null Durée en secondes
     */
    private function calculateSessionDuration($request): ?int
    {
        $session = $request->getSession();
        
        if (!$session || !$session->isStarted()) {
            return null;
        }

        $startTime = $session->getMetadataBag()->getCreated();
        
        if (!$startTime) {
            return null;
        }

        return time() - $startTime;
    }
}
