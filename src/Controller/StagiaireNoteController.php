<?php

namespace App\Controller;

use App\Entity\StagiaireNote;
use App\Entity\User;
use App\Repository\StagiaireNoteRepository;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Contrôleur pour gérer les notes des formateurs pour les stagiaires
 */
#[Route('/api')]
#[IsGranted('ROLE_USER')]
class StagiaireNoteController extends AbstractController
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private StagiaireNoteRepository $stagiaireNoteRepository,
        private UserRepository $userRepository
    ) {
    }

    /**
     * GET /api/me/notes
     * Récupère les notes de l'utilisateur connecté (stagiaire uniquement)
     * 
     * - Stagiaires : peuvent voir leurs propres notes
     */
    #[Route('/me/notes', name: 'api_me_notes_list', methods: ['GET'], priority: 10)]
    public function myNotes(Request $request): JsonResponse
    {
        $user = $this->getUser();
        
        if (!$user instanceof User) {
            return $this->json(['error' => 'Utilisateur non authentifié'], Response::HTTP_UNAUTHORIZED);
        }

        // Si c'est un formateur ou admin, retourner une liste vide (ils n'ont pas de notes reçues)
        if ($user->isFormateur() || $user->isAdmin()) {
            return $this->json([
                'data' => [],
                'total' => 0,
            ]);
        }

        // Vérifier que l'utilisateur est un stagiaire
        if (!$user->isStagiaire()) {
            return $this->json(['error' => 'Accès réservé aux stagiaires'], Response::HTTP_FORBIDDEN);
        }

        $order = $request->query->get('order', 'DESC');
        $notes = $this->stagiaireNoteRepository->findByStagiaire($user, $order);

        $data = array_map(function (StagiaireNote $note) {
            return [
                'id' => (string) $note->getId(),
                'contenu' => $note->getContenu(),
                'categorie' => $note->getCategorie(),
                'importance' => $note->getImportance(),
                'createdAt' => $note->getCreatedAt()->format('Y-m-d\TH:i:sP'),
                'formateur' => [
                    'id' => (string) $note->getFormateur()->getId(),
                    'nom' => $note->getFormateur()->getNom(),
                    'prenom' => $note->getFormateur()->getPrenom(),
                    'email' => $note->getFormateur()->getEmail(),
                ],
            ];
        }, $notes);

        return $this->json([
            'data' => $data,
            'total' => count($data),
        ]);
    }

    /**
     * GET /api/users/{userId}/notes
     * Récupère toutes les notes pour un utilisateur donné
     * Alias de /api/stagiaires/{stagiaireId}/notes pour compatibilité
     * 
     * - Formateurs : peuvent voir toutes les notes de tous les stagiaires
     * - Stagiaires : peuvent voir uniquement leurs propres notes
     */
    #[Route('/users/{userId}/notes', name: 'api_user_notes_list', methods: ['GET'], priority: 10)]
    public function listByUser(string $userId, Request $request): JsonResponse
    {
        return $this->list($userId, $request);
    }

    /**
     * POST /api/users/{userId}/notes
     * Crée une nouvelle note pour un utilisateur
     * Alias de /api/stagiaires/{stagiaireId}/notes pour compatibilité
     * 
     * - Seuls les formateurs peuvent créer des notes
     */
    #[Route('/users/{userId}/notes', name: 'api_user_notes_create', methods: ['POST'], priority: 10)]
    #[IsGranted('ROLE_FORMATEUR')]
    public function createForUser(string $userId, Request $request): JsonResponse
    {
        return $this->create($userId, $request);
    }

    /**
     * GET /api/users/{userId}/notes/{noteId}
     * Récupère une note spécifique pour un utilisateur
     * Alias de /api/stagiaires/{stagiaireId}/notes/{noteId} pour compatibilité
     */
    #[Route('/users/{userId}/notes/{noteId}', name: 'api_user_notes_show', methods: ['GET'], priority: 10)]
    public function showByUser(string $userId, string $noteId): JsonResponse
    {
        return $this->show($userId, $noteId);
    }

    /**
     * DELETE /api/users/{userId}/notes/{noteId}
     * Supprime une note pour un utilisateur
     * Alias de /api/stagiaires/{stagiaireId}/notes/{noteId} pour compatibilité
     */
    #[Route('/users/{userId}/notes/{noteId}', name: 'api_user_notes_delete', methods: ['DELETE'], priority: 10)]
    #[IsGranted('ROLE_FORMATEUR')]
    public function deleteByUser(string $userId, string $noteId): JsonResponse
    {
        return $this->delete($userId, $noteId);
    }

    /**
     * GET /api/stagiaires/{stagiaireId}/notes
     * Récupère toutes les notes pour un stagiaire donné
     * 
     * - Formateurs : peuvent voir toutes les notes de tous les stagiaires
     * - Stagiaires : peuvent voir uniquement leurs propres notes
     */
    #[Route('/stagiaires/{stagiaireId}/notes', name: 'api_stagiaire_notes_list', methods: ['GET'])]
    public function list(string $stagiaireId, Request $request): JsonResponse
    {
        $user = $this->getUser();
        
        if (!$user instanceof User) {
            return $this->json(['error' => 'Utilisateur non authentifié'], Response::HTTP_UNAUTHORIZED);
        }

        // Vérifier que le stagiaire existe
        $stagiaire = $this->userRepository->find($stagiaireId);
        if (!$stagiaire) {
            return $this->json(['error' => 'Stagiaire introuvable'], Response::HTTP_NOT_FOUND);
        }

        // Vérifier que l'utilisateur est soit formateur, soit le stagiaire lui-même
        $isFormateur = $this->isGranted('ROLE_FORMATEUR') || $this->isGranted('ROLE_ADMIN');
        $isStagiaireOwner = $user->getId() === $stagiaire->getId() && 
                           ($this->isGranted('ROLE_STAGIAIRE') || $stagiaire->getPrimaryRole() === 'ROLE_STAGIAIRE');

        if (!$isFormateur && !$isStagiaireOwner) {
            return $this->json(['error' => 'Accès non autorisé'], Response::HTTP_FORBIDDEN);
        }

        // Récupérer les notes
        $order = $request->query->get('order', 'DESC');
        $notes = $this->stagiaireNoteRepository->findByStagiaire($stagiaireId, $order);

        // Formater la réponse
        $data = array_map(function (StagiaireNote $note) {
            return [
                'id' => (string) $note->getId(),
                'contenu' => $note->getContenu(),
                'categorie' => $note->getCategorie(),
                'importance' => $note->getImportance(),
                'createdAt' => $note->getCreatedAt()->format('Y-m-d\TH:i:sP'),
                'formateur' => [
                    'id' => (string) $note->getFormateur()->getId(),
                    'nom' => $note->getFormateur()->getNom(),
                    'prenom' => $note->getFormateur()->getPrenom(),
                    'email' => $note->getFormateur()->getEmail(),
                ],
                'stagiaire' => [
                    'id' => (string) $note->getStagiaire()->getId(),
                    'nom' => $note->getStagiaire()->getNom(),
                    'prenom' => $note->getStagiaire()->getPrenom(),
                ],
            ];
        }, $notes);

        return $this->json([
            'data' => $data,
            'total' => count($data),
        ], Response::HTTP_OK);
    }

    /**
     * POST /api/stagiaires/{stagiaireId}/notes
     * Crée une nouvelle note pour un stagiaire
     * 
     * - Seuls les formateurs peuvent créer des notes
     */
    #[Route('/stagiaires/{stagiaireId}/notes', name: 'api_stagiaire_notes_create', methods: ['POST'])]
    #[IsGranted('ROLE_FORMATEUR')]
    public function create(string $stagiaireId, Request $request): JsonResponse
    {
        $user = $this->getUser();
        
        if (!$user instanceof User) {
            return $this->json(['error' => 'Utilisateur non authentifié'], Response::HTTP_UNAUTHORIZED);
        }

        // Vérifier que le stagiaire existe
        $stagiaire = $this->userRepository->find($stagiaireId);
        if (!$stagiaire) {
            return $this->json(['error' => 'Stagiaire introuvable'], Response::HTTP_NOT_FOUND);
        }

        // Vérifier que c'est bien un stagiaire
        if ($stagiaire->getPrimaryRole() !== 'ROLE_STAGIAIRE' && !in_array('ROLE_STAGIAIRE', $stagiaire->getRoles(), true)) {
            return $this->json(['error' => 'L\'utilisateur spécifié n\'est pas un stagiaire'], Response::HTTP_BAD_REQUEST);
        }

        // Récupérer les données de la requête
        $data = json_decode($request->getContent(), true) ?? [];
        
        if (empty($data['contenu'])) {
            return $this->json(['error' => 'Le contenu de la note est requis'], Response::HTTP_BAD_REQUEST);
        }

        // Créer la note
        $note = new StagiaireNote();
        $note->setStagiaire($stagiaire);
        $note->setFormateur($user);
        $note->setContenu($data['contenu']);
        $note->setCategorie($data['categorie'] ?? 'GENERAL');
        $note->setImportance($data['importance'] ?? 'INFO');

        $this->entityManager->persist($note);
        $this->entityManager->flush();

        // Formater la réponse
        return $this->json([
            'data' => [
                'id' => (string) $note->getId(),
                'contenu' => $note->getContenu(),
                'categorie' => $note->getCategorie(),
                'importance' => $note->getImportance(),
                'createdAt' => $note->getCreatedAt()->format('Y-m-d\TH:i:sP'),
                'formateur' => [
                    'id' => (string) $note->getFormateur()->getId(),
                    'nom' => $note->getFormateur()->getNom(),
                    'prenom' => $note->getFormateur()->getPrenom(),
                ],
                'stagiaire' => [
                    'id' => (string) $note->getStagiaire()->getId(),
                    'nom' => $note->getStagiaire()->getNom(),
                    'prenom' => $note->getStagiaire()->getPrenom(),
                ],
            ],
        ], Response::HTTP_CREATED);
    }

    /**
     * DELETE /api/stagiaires/{stagiaireId}/notes/{noteId}
     * Supprime une note pour un stagiaire
     * 
     * - Seuls les formateurs peuvent supprimer des notes
     */
    #[Route('/stagiaires/{stagiaireId}/notes/{noteId}', name: 'api_stagiaire_notes_delete', methods: ['DELETE'])]
    #[IsGranted('ROLE_FORMATEUR')]
    public function delete(string $stagiaireId, string $noteId): JsonResponse
    {
        // Vérifier que le stagiaire existe
        $stagiaire = $this->userRepository->find($stagiaireId);
        if (!$stagiaire) {
            return $this->json(['error' => 'Stagiaire introuvable'], Response::HTTP_NOT_FOUND);
        }

        // Récupérer la note
        $note = $this->stagiaireNoteRepository->findOneByStagiaire($noteId, $stagiaireId);
        if (!$note) {
            return $this->json(['error' => 'Note introuvable'], Response::HTTP_NOT_FOUND);
        }

        // Supprimer la note
        $this->entityManager->remove($note);
        $this->entityManager->flush();

        return $this->json(['message' => 'Note supprimée avec succès'], Response::HTTP_OK);
    }

    /**
     * GET /api/stagiaires/{stagiaireId}/notes/{noteId}
     * Récupère une note spécifique pour un stagiaire
     * 
     * - Formateurs : peuvent voir toutes les notes
     * - Stagiaires : peuvent voir uniquement leurs propres notes
     */
    #[Route('/stagiaires/{stagiaireId}/notes/{noteId}', name: 'api_stagiaire_notes_show', methods: ['GET'])]
    public function show(string $stagiaireId, string $noteId): JsonResponse
    {
        $user = $this->getUser();
        
        if (!$user instanceof User) {
            return $this->json(['error' => 'Utilisateur non authentifié'], Response::HTTP_UNAUTHORIZED);
        }

        // Vérifier que le stagiaire existe
        $stagiaire = $this->userRepository->find($stagiaireId);
        if (!$stagiaire) {
            return $this->json(['error' => 'Stagiaire introuvable'], Response::HTTP_NOT_FOUND);
        }

        // Récupérer la note
        $note = $this->stagiaireNoteRepository->findOneByStagiaire($noteId, $stagiaireId);
        if (!$note) {
            return $this->json(['error' => 'Note introuvable'], Response::HTTP_NOT_FOUND);
        }

        // Vérifier les permissions
        $isFormateur = $this->isGranted('ROLE_FORMATEUR') || $this->isGranted('ROLE_ADMIN');
        $isStagiaireOwner = $user->getId() === $stagiaire->getId();

        if (!$isFormateur && !$isStagiaireOwner) {
            return $this->json(['error' => 'Accès non autorisé'], Response::HTTP_FORBIDDEN);
        }

        // Formater la réponse
        return $this->json([
            'data' => [
                'id' => (string) $note->getId(),
                'contenu' => $note->getContenu(),
                'categorie' => $note->getCategorie(),
                'importance' => $note->getImportance(),
                'createdAt' => $note->getCreatedAt()->format('Y-m-d\TH:i:sP'),
                'formateur' => [
                    'id' => (string) $note->getFormateur()->getId(),
                    'nom' => $note->getFormateur()->getNom(),
                    'prenom' => $note->getFormateur()->getPrenom(),
                    'email' => $note->getFormateur()->getEmail(),
                ],
                'stagiaire' => [
                    'id' => (string) $note->getStagiaire()->getId(),
                    'nom' => $note->getStagiaire()->getNom(),
                    'prenom' => $note->getStagiaire()->getPrenom(),
                ],
            ],
        ], Response::HTTP_OK);
    }
}

