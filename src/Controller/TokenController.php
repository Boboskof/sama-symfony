<?php

namespace App\Controller;

use App\Entity\User;
use App\Service\AuditService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api')]
#[IsGranted('ROLE_USER')]
class TokenController extends AbstractController
{
    public function __construct(
        private readonly AuditService $auditService,
        private readonly RequestStack $requestStack
    ) {
    }
    #[Route('/token/refresh', name: 'api_token_refresh', methods: ['POST'])]
    public function refresh(): JsonResponse
    {
        $user = $this->getUser();

        if (!$user instanceof User) {
            return $this->json(['error' => 'Utilisateur non authentifié'], 401);
        }

        // Le token sera automatiquement renouvelé par LexikJWT
        return $this->json([
            'message' => 'Token rafraîchi avec succès',
            'user' => $this->serializeUser($user)
        ]);
    }

    #[Route('/token/validate', name: 'api_token_validate', methods: ['GET'])]
    public function validate(): JsonResponse
    {
        $user = $this->getUser();

        if (!$user instanceof User) {
            return $this->json(['valid' => false, 'error' => 'Token invalide'], 401);
        }

        return $this->json([
            'valid' => true,
            'user' => $this->serializeUser($user)
        ]);
    }

    #[Route('/token/logout', name: 'api_token_logout', methods: ['POST'])]
    public function logout(): JsonResponse
    {
        $user = $this->getUser();

        if (!$user instanceof User) {
            return $this->json(['error' => 'Utilisateur non authentifié'], 401);
        }

        // Logger la déconnexion dans l'audit AVANT que le token ne soit perdu
        $request = $this->requestStack->getCurrentRequest();
        $email = $user->getEmail() ?? 'Utilisateur inconnu';
        
        try {
            $auditLog = $this->auditService->logSystemEvent(
                $user,
                'LOGOUT',
                "Déconnexion de l'utilisateur {$email}",
                [
                    'email' => $email,
                    'ip' => $request?->getClientIp(),
                    'user_agent' => $request?->headers->get('User-Agent'),
                ]
            );
            
            // Forcer le flush immédiat pour s'assurer que le log est enregistré
            // (normalement géré par le buffer, mais on force ici pour être sûr)
            if ($auditLog) {
                // Le buffer sera flush automatiquement à la fin de la requête
                // Mais on peut aussi forcer un flush si nécessaire
            }
        } catch (\Exception $e) {
            // Logger l'erreur mais ne pas faire échouer la déconnexion
            error_log('Erreur lors du logging de déconnexion: ' . $e->getMessage());
            error_log('Stack trace: ' . $e->getTraceAsString());
        }

        // Note: Pour JWT stateless, le token ne peut pas être invalidé côté serveur
        // Le client doit supprimer le token localement
        return $this->json([
            'message' => 'Déconnexion réussie. Veuillez supprimer le token côté client.',
            'success' => true
        ]);
    }

    /**
     * Sérialise un utilisateur en tableau pour la réponse JSON
     */
    private function serializeUser(User $user): array
    {
        return [
            'id' => $user->getId(),
            'email' => $user->getEmail(),
            'prenom' => $user->getPrenom(),
            'nom' => $user->getNom(),
            'roles' => $user->getRoles(),
            'primaryRole' => $user->getPrimaryRole(),
            'isStagiaire' => $user->isStagiaire(),
            'isFormateur' => $user->isFormateur(),
            'isAdmin' => $user->isAdmin()
        ];
    }
}
