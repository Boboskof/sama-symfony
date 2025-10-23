<?php

namespace App\Controller;

use App\Entity\User;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Contrôleur d'authentification - Endpoints séparés d'API Platform
 * 
 * Ce contrôleur gère les endpoints d'authentification qui ne doivent pas
 * être interceptés par API Platform pour éviter les conflits de routage.
 * 
 * @author Borys web5
 * @version 1.0
 */
#[Route('/api')]
class AuthController extends AbstractController
{

    /**
     * Test de connexion - endpoint pour vérifier que l'API fonctionne
     * 
     * @return JsonResponse Message de test
     */
    #[Route('/auth/test', name: 'api_auth_test', methods: ['GET'])]
    public function test(): JsonResponse
    {
        return $this->json([
            'message' => 'API Symfony fonctionne correctement',
            'timestamp' => new \DateTime(),
            'status' => 'success'
        ]);
    }

    /**
     * Test public - endpoint accessible sans authentification
     * 
     * @return JsonResponse Message de test public
     */
    #[Route('/auth/public-test', name: 'api_auth_public_test', methods: ['GET'])]
    public function publicTest(): JsonResponse
    {
        return $this->json([
            'message' => 'API Symfony accessible publiquement',
            'timestamp' => new \DateTime(),
            'status' => 'success',
            'server' => 'Symfony',
            'version' => '7.3'
        ]);
    }
}
