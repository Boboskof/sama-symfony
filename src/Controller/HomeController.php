<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class HomeController extends AbstractController
{
    #[Route('/home', name: 'app_home')]
    public function index(): Response
    {
        return $this->render('home/index.html.twig', [
            'controller_name' => 'HomeController',
        ]);
    }

    /**
     * Test public - endpoint accessible sans authentification
     * 
     * @return JsonResponse Message de test public
     */
    #[Route('/api/test', name: 'api_test', methods: ['GET'])]
    public function apiTest(): JsonResponse
    {
        return $this->json([
            'message' => 'API Symfony accessible publiquement',
            'timestamp' => new \DateTime(),
            'status' => 'success',
            'server' => 'Symfony',
            'version' => '7.3',
            'endpoints' => [
                'login' => '/api/login_check',
                'me' => '/api/me',
                'users' => '/api/users',
                'patients' => '/api/patients',
                'rendez-vous' => '/api/rendez-vous'
            ]
        ]);
    }
}
