<?php

namespace App\Controller;

use App\Entity\User;
use App\Repository\UserRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Contrôleur User - Gestion des utilisateurs et authentification
 * 
 * Ce contrôleur gère les opérations liées aux utilisateurs :
 * - Authentification et gestion des sessions
 * - CRUD des utilisateurs (pour les admins)
 * - Gestion des profils utilisateurs
 * - Filtrage et recherche des utilisateurs
 * 
 * @author Borys web5
 * @version 1.0
 */
#[Route('/api')]
#[IsGranted('ROLE_USER')]
class UserController extends AbstractController
{
    public function __construct(
        private UserRepository $userRepository,
        private UserPasswordHasherInterface $passwordHasher,
        private ValidatorInterface $validator
    ) {}

    /**
     * Récupère le profil de l'utilisateur connecté
     * 
     * @return JsonResponse Profil utilisateur avec informations sensibles masquées
     */
    #[Route('/me', name: 'api_user_me', methods: ['GET'], priority: 1)]
    public function me(): JsonResponse
    {
        $user = $this->getUser();
        
        if (!$user instanceof User) {
            return $this->json(['error' => 'Utilisateur non trouvé'], 404);
        }

        return $this->json([
            'id' => $user->getId(),
            'email' => $user->getEmail(),
            'prenom' => $user->getPrenom(),
            'nom' => $user->getNom(),
            'roles' => $user->getRoles(),
            'typeStagiaire' => $user->getTypeStagiaire(),
            'section' => $user->getSection(),
            'isStagiaire' => $user->isStagiaire(),
            'createdAt' => $user->getCreatedAt(),
            'statut' => $user->isActif()
        ]);
    }

    /**
     * Liste tous les stagiaires (réservé formateur/admin)
     *
     * @return JsonResponse Liste des stagiaires
     */
    #[Route('/users/stagiaires', name: 'api_user_stagiaires', methods: ['GET', 'OPTIONS'], priority: 1)]
    #[IsGranted('ROLE_FORMATEUR')]
    public function listStagiaires(): JsonResponse
    {
        // Handle CORS preflight
        if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
            return $this->json([]);
        }
        
        $users = $this->userRepository->getAllStagiaires();

        return $this->json(array_map(function(User $user) {
            return [
                'id' => $user->getId(),
                'email' => $user->getEmail(),
                'prenom' => $user->getPrenom(),
                'nom' => $user->getNom(),
                'roles' => $user->getRoles(),
                'typeStagiaire' => $user->getTypeStagiaire(),
                'section' => $user->getSection(),
                'isStagiaire' => $user->isStagiaire(),
                'createdAt' => $user->getCreatedAt(),
                'statut' => $user->isActif()
            ];
        }, $users));
    }

    /**
     * Liste tous les utilisateurs (admin uniquement)
     * 
     * @param Request $request Requête avec filtres optionnels
     * @return JsonResponse Liste paginée des utilisateurs
     */
    #[Route('/users', name: 'api_user_list', methods: ['GET'])]
    #[IsGranted('ROLE_ADMIN')]
    public function list(Request $request): JsonResponse
    {
        $page = (int) $request->query->get('page', 1);
        $limit = (int) $request->query->get('limit', 20);
        $search = $request->query->get('search', '');
        $role = $request->query->get('role', '');
        $typeStagiaire = $request->query->get('typeStagiaire', '');

        $users = $this->userRepository->findWithFilters($search, $role, $typeStagiaire, $page, $limit);
        $total = $this->userRepository->countWithFilters($search, $role, $typeStagiaire);

        return $this->json([
            'users' => array_map(function(User $user) {
                return [
                    'id' => $user->getId(),
                    'email' => $user->getEmail(),
                    'prenom' => $user->getPrenom(),
                    'nom' => $user->getNom(),
                    'roles' => $user->getRoles(),
                    'typeStagiaire' => $user->getTypeStagiaire(),
                    'isStagiaire' => $user->isStagiaire(),
                    'createdAt' => $user->getCreatedAt(),
                    'statut' => $user->isActif()
                ];
            }, $users),
            'pagination' => [
                'page' => $page,
                'limit' => $limit,
                'total' => $total,
                'pages' => ceil($total / $limit)
            ]
        ]);
    }

    /**
     * Récupère un utilisateur par ID (admin uniquement)
     * 
     * @param string $id UUID de l'utilisateur
     * @return JsonResponse Détails de l'utilisateur
     */
    #[Route('/users/{id}', name: 'api_user_show', methods: ['GET'])]
    #[IsGranted('ROLE_ADMIN')]
    public function show(string $id): JsonResponse
    {
        $user = $this->userRepository->find($id);
        
        if (!$user) {
            return $this->json(['error' => 'Utilisateur non trouvé'], 404);
        }

        return $this->json([
            'id' => $user->getId(),
            'email' => $user->getEmail(),
            'prenom' => $user->getPrenom(),
            'nom' => $user->getNom(),
            'roles' => $user->getRoles(),
            'typeStagiaire' => $user->getTypeStagiaire(),
            'section' => $user->getSection(),
            'isStagiaire' => $user->isStagiaire(),
            'createdAt' => $user->getCreatedAt(),
            'statut' => $user->isActif()
        ]);
    }

    /**
     * Met à jour le profil de l'utilisateur connecté
     * 
     * @param Request $request Données de mise à jour
     * @return JsonResponse Profil mis à jour
     */
    #[Route('/users/me', name: 'api_user_update_me', methods: ['PUT', 'PATCH'])]
    public function updateMe(Request $request): JsonResponse
    {
        $user = $this->getUser();
        
        if (!$user instanceof User) {
            return $this->json(['error' => 'Utilisateur non trouvé'], 404);
        }

        $data = json_decode($request->getContent(), true);
        
        // Mise à jour des champs autorisés
        if (isset($data['prenom'])) {
            $user->setPrenom($data['prenom']);
        }
        if (isset($data['nom'])) {
            $user->setNom($data['nom']);
        }
        
        // Type stagiaire et section uniquement si l'utilisateur est stagiaire
        if ($user->isStagiaire()) {
            if (isset($data['typeStagiaire'])) {
                $user->setTypeStagiaire($data['typeStagiaire']);
            }
            if (isset($data['section'])) {
                $user->setSection($data['section']);
            }
        }

        // Validation
        $errors = $this->validator->validate($user);
        if (count($errors) > 0) {
            return $this->json(['errors' => (string) $errors], 400);
        }

        $this->userRepository->save($user, true);

        return $this->json([
            'message' => 'Profil mis à jour avec succès',
            'user' => [
                'id' => $user->getId(),
                'email' => $user->getEmail(),
                'prenom' => $user->getPrenom(),
                'nom' => $user->getNom(),
                'roles' => $user->getRoles(),
                'typeStagiaire' => $user->getTypeStagiaire(),
                'isStagiaire' => $user->isStagiaire(),
                'createdAt' => $user->getCreatedAt(),
                'statut' => $user->isActif()
            ]
        ]);
    }

    /**
     * Change le mot de passe de l'utilisateur connecté
     * 
     * @param Request $request Ancien et nouveau mot de passe
     * @return JsonResponse Confirmation du changement
     */
    #[Route('/users/me/password', name: 'api_user_change_password', methods: ['PUT'])]
    public function changePassword(Request $request): JsonResponse
    {
        $user = $this->getUser();
        
        if (!$user instanceof User) {
            return $this->json(['error' => 'Utilisateur non trouvé'], 404);
        }

        $data = json_decode($request->getContent(), true);
        
        if (!isset($data['currentPassword']) || !isset($data['newPassword'])) {
            return $this->json(['error' => 'Ancien et nouveau mot de passe requis'], 400);
        }

        // Vérification de l'ancien mot de passe
        if (!$this->passwordHasher->isPasswordValid($user, $data['currentPassword'])) {
            return $this->json(['error' => 'Ancien mot de passe incorrect'], 400);
        }

        // Validation du nouveau mot de passe
        if (strlen($data['newPassword']) < 6) {
            return $this->json(['error' => 'Le nouveau mot de passe doit contenir au moins 6 caractères'], 400);
        }

        // Mise à jour du mot de passe
        $user->setPassword($this->passwordHasher->hashPassword($user, $data['newPassword']));
        $this->userRepository->save($user, true);

        return $this->json(['message' => 'Mot de passe mis à jour avec succès']);
    }

    /**
     * Désactive un utilisateur (admin uniquement)
     * 
     * @param string $id UUID de l'utilisateur
     * @return JsonResponse Confirmation de la désactivation
     */
    #[Route('/users/{id}/disable', name: 'api_user_disable', methods: ['POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function disable(string $id): JsonResponse
    {
        $user = $this->userRepository->find($id);
        
        if (!$user) {
            return $this->json(['error' => 'Utilisateur non trouvé'], 404);
        }

        if ($user === $this->getUser()) {
            return $this->json(['error' => 'Vous ne pouvez pas vous désactiver vous-même'], 400);
        }

        $user->setStatut(false);
        $this->userRepository->save($user, true);

        return $this->json(['message' => 'Utilisateur désactivé avec succès']);
    }

    /**
     * Réactive un utilisateur (admin uniquement)
     * 
     * @param string $id UUID de l'utilisateur
     * @return JsonResponse Confirmation de la réactivation
     */
    #[Route('/users/{id}/enable', name: 'api_user_enable', methods: ['POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function enable(string $id): JsonResponse
    {
        $user = $this->userRepository->find($id);
        
        if (!$user) {
            return $this->json(['error' => 'Utilisateur non trouvé'], 404);
        }

        $user->setStatut(true);
        $this->userRepository->save($user, true);

        return $this->json(['message' => 'Utilisateur réactivé avec succès']);
    }
}
