<?php

namespace App\Controller;

use App\Entity\User;
use App\Repository\UserRepository;
use App\Service\StagiaireDashboardService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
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
/**
 * API Utilisateur
 *
 * Expose des endpoints authentifiés pour récupérer et modifier
 * le profil de l'utilisateur courant, ainsi que des opérations
 * d'administration (selon les rôles).
 */
#[Route('/api')]
#[IsGranted('ROLE_USER')]
class UserController extends AbstractController
{
    public function __construct(
        private UserRepository $userRepository,
        private UserPasswordHasherInterface $passwordHasher,
        private ValidatorInterface $validator,
        private StagiaireDashboardService $stagiaireDashboardService,
    ) {
    }

    /**
     * Récupère le tableau de bord du stagiaire avec ses notes
     *
     * @return JsonResponse Données du tableau de bord incluant les notes du formateur
     */
    #[Route('/me/dashboard', name: 'api_stagiaire_dashboard', methods: ['GET'], priority: 5)]
    #[IsGranted('ROLE_STAGIAIRE')]
    public function dashboard(): JsonResponse
    {
        try {
            $user = $this->getUser();

            if (!$user instanceof User) {
                return $this->json(['error' => 'Utilisateur non trouvé'], 404);
            }

            if (!$user->isStagiaire() && $user->getPrimaryRole() !== 'ROLE_STAGIAIRE') {
                return $this->json(['error' => 'Accès réservé aux stagiaires'], 403);
            }

            $dashboard = $this->stagiaireDashboardService->buildDashboardForStagiaire($user);

            return $this->json($dashboard);
        } catch (\Exception $e) {
            return $this->json([
                'error' => 'Erreur lors de la récupération du tableau de bord',
                'message' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Récupère le profil de l'utilisateur connecté.
     *
     * @return JsonResponse Profil utilisateur (données sensibles masquées)
     */
    #[Route('/me', name: 'api_user_me', methods: ['GET'], priority: 1)]
    public function me(): JsonResponse
    {
        $user = $this->getUser();

        if (!$user instanceof User) {
            return $this->json(['error' => 'Utilisateur non authentifié'], Response::HTTP_UNAUTHORIZED);
        }

        return $this->json([
            'id' => (string) $user->getId(),
            'email' => $user->getEmail(),
            'prenom' => $user->getPrenom(),
            'nom' => $user->getNom(),
            'roles' => $user->getRoles(),
            'primaryRole' => $user->getPrimaryRole(),
            'typeStagiaire' => $user->getTypeStagiaire()?->value,
            'section' => $user->getSection(),
            'isStagiaire' => $user->isStagiaire(),
            'isFormateur' => $user->isFormateur(),
            'isAdmin' => $user->isAdmin(),
            'createdAt' => $user->getCreatedAt()?->format('Y-m-d H:i:s'),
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

        return $this->json(array_map(function (User $user) {
            return [
                'id' => (string) $user->getId(),
                'email' => $user->getEmail(),
                'prenom' => $user->getPrenom(),
                'nom' => $user->getNom(),
                'roles' => $user->getRoles(),
                'primaryRole' => $user->getPrimaryRole(),
                'typeStagiaire' => $user->getTypeStagiaire()?->value,
                'section' => $user->getSection(),
                'isStagiaire' => $user->isStagiaire(),
                'isFormateur' => $user->isFormateur(),
                'isAdmin' => $user->isAdmin(),
                'createdAt' => $user->getCreatedAt()?->format('Y-m-d H:i:s'),
                'statut' => $user->isActif() ?? true // Par défaut actif si non défini
            ];
        }, $users));
    }

    /**
     * Liste tous les utilisateurs (admin uniquement)
     *
     * @param Request $request Requête avec filtres optionnels
     * @return JsonResponse Liste paginée des utilisateurs
     */
    #[Route('/users', name: 'api_user_list', methods: ['GET'], priority: 10)]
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
            'users' => array_map(function (User $user) {
                return [
                    'id' => (string) $user->getId(),
                    'email' => $user->getEmail(),
                    'prenom' => $user->getPrenom(),
                    'nom' => $user->getNom(),
                    'roles' => $user->getRoles(),
                    'primaryRole' => $user->getPrimaryRole(),
                    'typeStagiaire' => $user->getTypeStagiaire()?->value,
                    'section' => $user->getSection(),
                    'isStagiaire' => $user->isStagiaire(),
                    'isFormateur' => $user->isFormateur(),
                    'isAdmin' => $user->isAdmin(),
                    'createdAt' => $user->getCreatedAt()?->format('Y-m-d H:i:s'),
                    'statut' => $user->isActif() ?? true // Par défaut actif si non défini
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
    #[Route(
        '/users/{id}',
        name: 'api_user_show',
        methods: ['GET'],
        priority: 100,
        requirements: ['id' => '[0-9a-fA-F\-]{36}']
    )]
    public function show(string $id): JsonResponse
    {
        if (!$this->isGranted('ROLE_ADMIN') && !$this->isGranted('ROLE_FORMATEUR')) {
            return $this->json(['error' => 'Accès refusé'], 403);
        }
        $user = $this->userRepository->find($id);

        if (!$user) {
            return $this->json(['error' => 'Utilisateur non trouvé'], 404);
        }

        return $this->json([
            'id' => (string) $user->getId(),
            'email' => $user->getEmail(),
            'prenom' => $user->getPrenom(),
            'nom' => $user->getNom(),
            'roles' => $user->getRoles(),
            'primaryRole' => $user->getPrimaryRole(),
            'typeStagiaire' => $user->getTypeStagiaire()?->value,
            'section' => $user->getSection(),
            'isStagiaire' => $user->isStagiaire(),
            'isFormateur' => $user->isFormateur(),
            'isAdmin' => $user->isAdmin(),
            'createdAt' => $user->getCreatedAt()?->format('Y-m-d H:i:s'),
            'statut' => $user->isActif() ?? true // Par défaut actif si non défini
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
                'id' => (string) $user->getId(),
                'email' => $user->getEmail(),
                'prenom' => $user->getPrenom(),
                'nom' => $user->getNom(),
                'roles' => $user->getRoles(),
                'primaryRole' => $user->getPrimaryRole(),
                'typeStagiaire' => $user->getTypeStagiaire()?->value,
                'section' => $user->getSection(),
                'isStagiaire' => $user->isStagiaire(),
                'isFormateur' => $user->isFormateur(),
                'isAdmin' => $user->isAdmin(),
                'createdAt' => $user->getCreatedAt()?->format('Y-m-d H:i:s'),
                'statut' => $user->isActif() ?? true // Par défaut actif si non défini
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
        try {
            $user = $this->userRepository->find($id);

            if (!$user) {
                return $this->json(['error' => 'Utilisateur non trouvé'], 404);
            }

            $currentUser = $this->getUser();
            if ($currentUser instanceof User && $user->getId() === $currentUser->getId()) {
                return $this->json(['error' => 'Vous ne pouvez pas vous désactiver vous-même'], 400);
            }

            // Vérifier l'état actuel
            $oldStatut = $user->isActif();
            
            $user->setStatut(false);
            
            // Utiliser l'EntityManager pour flush (l'entité est déjà trackée)
            $em = $this->userRepository->getEntityManager();
            $em->flush();
            
            // Recharger l'entité depuis la base pour vérifier
            $em->refresh($user);
            
            // Vérifier que le changement a bien été appliqué
            $newStatut = $user->isActif();

            return $this->json([
                'message' => 'Utilisateur désactivé avec succès',
                'user' => [
                    'id' => (string) $user->getId(),
                    'email' => $user->getEmail(),
                    'statut' => $user->isActif()
                ]
            ]);
        } catch (\Exception $e) {
            return $this->json([
                'error' => 'Erreur lors de la désactivation de l\'utilisateur',
                'message' => $e->getMessage()
            ], 500);
        }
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
        try {
            $user = $this->userRepository->find($id);

            if (!$user) {
                return $this->json(['error' => 'Utilisateur non trouvé'], 404);
            }

            $user->setStatut(true);
            
            // Utiliser l'EntityManager pour flush (l'entité est déjà trackée)
            $em = $this->userRepository->getEntityManager();
            $em->flush();
            
            // Recharger l'entité depuis la base pour vérifier
            $em->refresh($user);

            return $this->json([
                'message' => 'Utilisateur réactivé avec succès',
                'user' => [
                    'id' => (string) $user->getId(),
                    'email' => $user->getEmail(),
                    'statut' => $user->isActif()
                ]
            ]);
        } catch (\Exception $e) {
            return $this->json([
                'error' => 'Erreur lors de la réactivation de l\'utilisateur',
                'message' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Crée un nouveau stagiaire (formateur uniquement)
     *
     * @param Request $request Données du stagiaire à créer
     * @return JsonResponse Stagiaire créé
     */
    #[Route('/users/stagiaires', name: 'api_user_create_stagiaire', methods: ['POST'])]
    #[IsGranted('ROLE_FORMATEUR')]
    public function createStagiaire(Request $request): JsonResponse
    {
        try {
            $data = json_decode($request->getContent(), true);

            // Validation des champs obligatoires
            if (empty($data['email'])) {
                return $this->json(['error' => 'L\'email est requis'], 400);
            }
            if (empty($data['password'])) {
                return $this->json(['error' => 'Le mot de passe est requis'], 400);
            }
            if (strlen($data['password']) < 6) {
                return $this->json(['error' => 'Le mot de passe doit contenir au moins 6 caractères'], 400);
            }
            if (empty($data['prenom'])) {
                return $this->json(['error' => 'Le prénom est requis'], 400);
            }
            if (empty($data['nom'])) {
                return $this->json(['error' => 'Le nom est requis'], 400);
            }

            // Vérifier si l'email existe déjà
            $existingUser = $this->userRepository->findOneBy(['email' => $data['email']]);
            if ($existingUser) {
                return $this->json(['error' => 'Cet email est déjà utilisé'], 400);
            }

            // Créer le nouveau stagiaire
            $stagiaire = new User();
            $stagiaire->setEmail($data['email']);
            $stagiaire->setPassword($this->passwordHasher->hashPassword($stagiaire, $data['password']));
            $stagiaire->setPrenom($data['prenom']);
            $stagiaire->setNom($data['nom']);
            $stagiaire->setRoles(['ROLE_STAGIAIRE', 'ROLE_USER']);
            $stagiaire->setPrimaryRole('ROLE_STAGIAIRE'); // Définir le rôle principal
            $stagiaire->setStatut(true);
            $stagiaire->setCreatedAt(new \DateTimeImmutable());

            // Champs optionnels spécifiques aux stagiaires
            if (!empty($data['typeStagiaire'])) {
                try {
                    $typeStagiaire = \App\Enum\TypeStagiaire::from($data['typeStagiaire']);
                    $stagiaire->setTypeStagiaire($typeStagiaire);
                } catch (\ValueError $e) {
                    // Type invalide, on continue sans
                }
            }
            if (!empty($data['section'])) {
                $stagiaire->setSection($data['section']);
            }

            // Validation
            $errors = $this->validator->validate($stagiaire);
            if (count($errors) > 0) {
                $errorMessages = [];
                foreach ($errors as $error) {
                    $errorMessages[] = $error->getPropertyPath() . ': ' . $error->getMessage();
                }
                return $this->json(['error' => 'Erreurs de validation', 'details' => $errorMessages], 400);
            }

            $this->userRepository->save($stagiaire, true);

            return $this->json([
                'message' => 'Stagiaire créé avec succès',
                'user' => [
                    'id' => (string) $stagiaire->getId(),
                    'email' => $stagiaire->getEmail(),
                    'prenom' => $stagiaire->getPrenom(),
                    'nom' => $stagiaire->getNom(),
                    'roles' => $stagiaire->getRoles(),
                    'primaryRole' => $stagiaire->getPrimaryRole(),
                    'typeStagiaire' => $stagiaire->getTypeStagiaire()?->value,
                    'section' => $stagiaire->getSection(),
                    'createdAt' => $stagiaire->getCreatedAt()->format('Y-m-d H:i:s'),
                    'statut' => $stagiaire->isActif()
                ]
            ], 201);
        } catch (\Exception $e) {
            return $this->json([
                'error' => 'Erreur lors de la création du stagiaire',
                'message' => $e->getMessage()
            ], 500);
        }
    }
}
