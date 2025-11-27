<?php

namespace App\Controller;

use App\Service\PasswordResetService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Annotation\Route;

/**
 * Contrôleur de réinitialisation de mot de passe
 *
 * Gère les endpoints pour demander et effectuer une réinitialisation de mot de passe.
 *
 * @author Borys web5
 * @version 1.0
 */
#[Route('/api')]
class PasswordResetController extends AbstractController
{
    public function __construct(
        private PasswordResetService $passwordResetService
    ) {
    }

    /**
     * Demande une réinitialisation de mot de passe
     *
     * Envoie un email avec un lien de réinitialisation à l'utilisateur.
     * Pour des raisons de sécurité, cette endpoint retourne toujours un succès,
     * même si l'email n'existe pas.
     *
     * @param Request $request Requête contenant l'email
     * @return JsonResponse Message de confirmation
     */
    #[Route('/password/forgot', name: 'api_password_forgot', methods: ['POST'], priority: 10)]
    public function forgotPassword(Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true);

        if (!isset($data['email']) || empty(trim($data['email']))) {
            return $this->json([
                'error' => 'L\'adresse email est requise'
            ], 400);
        }

        $email = trim($data['email']);

        // Valider le format de l'email
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return $this->json([
                'error' => 'Format d\'email invalide'
            ], 400);
        }

        try {
            $this->passwordResetService->requestPasswordReset($email);

            // Toujours retourner un succès pour des raisons de sécurité
            // (ne pas révéler si l'email existe ou non)
            return $this->json([
                'message' => 'Si cette adresse email existe dans notre système, vous recevrez un email avec les instructions pour réinitialiser votre mot de passe.'
            ]);
        } catch (\Exception $e) {
            // En cas d'erreur, on retourne quand même un succès pour ne pas révéler d'informations
            error_log('Erreur lors de la demande de réinitialisation: ' . $e->getMessage());
            return $this->json([
                'message' => 'Si cette adresse email existe dans notre système, vous recevrez un email avec les instructions pour réinitialiser votre mot de passe.'
            ]);
        }
    }

    /**
     * Réinitialise le mot de passe avec un token
     *
     * @param Request $request Requête contenant le token et le nouveau mot de passe
     * @return JsonResponse Message de confirmation
     */
    #[Route('/password/reset', name: 'api_password_reset', methods: ['POST'], priority: 10)]
    public function resetPassword(Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true);

        if (!isset($data['token']) || empty(trim($data['token']))) {
            return $this->json([
                'error' => 'Le token est requis'
            ], 400);
        }

        if (!isset($data['password']) || empty(trim($data['password']))) {
            return $this->json([
                'error' => 'Le nouveau mot de passe est requis'
            ], 400);
        }

        $token = trim($data['token']);
        $password = trim($data['password']);

        // Valider la longueur du mot de passe
        if (strlen($password) < 6) {
            return $this->json([
                'error' => 'Le mot de passe doit contenir au moins 6 caractères'
            ], 400);
        }

        try {
            $this->passwordResetService->resetPassword($token, $password);

            return $this->json([
                'message' => 'Votre mot de passe a été réinitialisé avec succès. Vous pouvez maintenant vous connecter.'
            ]);
        } catch (\Exception $e) {
            return $this->json([
                'error' => $e->getMessage()
            ], 400);
        }
    }

    /**
     * Vérifie si un token est valide (sans réinitialiser le mot de passe)
     *
     * Utile pour vérifier côté frontend si le token est encore valide avant d'afficher le formulaire.
     *
     * @param string $token Token à vérifier
     * @return JsonResponse Statut de validité du token
     */
    #[Route('/password/verify/{token}', name: 'api_password_verify', methods: ['GET'], priority: 10)]
    public function verifyToken(string $token): JsonResponse
    {
        try {
            // On utilise une méthode interne pour vérifier sans réinitialiser
            // Pour simplifier, on essaie de trouver le token valide
            // Si on le trouve, il est valide
            $resetToken = $this->passwordResetService->verifyToken($token);

            if ($resetToken) {
                return $this->json([
                    'valid' => true,
                    'message' => 'Token valide'
                ]);
            }

            return $this->json([
                'valid' => false,
                'error' => 'Token invalide ou expiré'
            ], 400);
        } catch (\Exception $e) {
            return $this->json([
                'valid' => false,
                'error' => 'Token invalide ou expiré'
            ], 400);
        }
    }
}








