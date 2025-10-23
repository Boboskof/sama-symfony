<?php

namespace App\Controller;

use App\Entity\Mutuelle;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Validator\Validator\ValidatorInterface;

#[Route('/api')]
#[IsGranted('ROLE_USER')]
class MutuelleController extends AbstractController
{
    public function __construct(
        private EntityManagerInterface $em,
        private ValidatorInterface $validator
    ) {}

    /**
     * Créer une nouvelle mutuelle personnalisée
     */
    #[Route('/mutuelles/create-custom', name: 'api_mutuelle_create_custom', methods: ['POST'])]
    public function createCustomMutuelle(Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true);
        
        if (!isset($data['nom']) || empty(trim($data['nom']))) {
            return $this->json(['error' => 'Le nom de la mutuelle est obligatoire'], 400);
        }

        $nom = trim($data['nom']);
        
        // Vérifier si une mutuelle avec ce nom existe déjà
        $existingMutuelle = $this->em->getRepository(Mutuelle::class)
            ->findOneBy(['nom' => $nom]);
            
        if ($existingMutuelle) {
            return $this->json([
                'error' => 'Une mutuelle avec ce nom existe déjà',
                'mutuelle' => [
                    'id' => $existingMutuelle->getId(),
                    'nom' => $existingMutuelle->getNom()
                ]
            ], 409);
        }

        // Créer la nouvelle mutuelle
        $user = $this->getUser();
        if (!$user instanceof User) {
            return $this->json(['error' => 'Utilisateur non authentifié'], 401);
        }
        
        $mutuelle = new Mutuelle();
        $mutuelle->setNom($nom)
            ->setUserCreated(true)
            ->setCreatedBy($user)
            ->setActive(true);

        // Validation
        $errors = $this->validator->validate($mutuelle);
        if (count($errors) > 0) {
            $errorMessages = [];
            foreach ($errors as $error) {
                $errorMessages[] = $error->getMessage();
            }
            return $this->json(['error' => 'Données invalides', 'details' => $errorMessages], 400);
        }

        $this->em->persist($mutuelle);
        $this->em->flush();

        return $this->json([
            'message' => 'Mutuelle créée avec succès',
            'mutuelle' => [
                'id' => $mutuelle->getId(),
                'nom' => $mutuelle->getNom(),
                'userCreated' => $mutuelle->isUserCreated(),
                'createdBy' => $mutuelle->getCreatedBy()?->getEmail()
            ]
        ], 201);
    }

    /**
     * Rechercher des mutuelles existantes
     */
    #[Route('/mutuelles/search', name: 'api_mutuelle_search', methods: ['GET'])]
    public function searchMutuelles(Request $request): JsonResponse
    {
        $query = $request->query->get('q', '');
        $limit = min((int) $request->query->get('limit', 10), 50);

        if (strlen($query) < 2) {
            return $this->json(['mutuelles' => []]);
        }

        $mutuelles = $this->em->getRepository(Mutuelle::class)
            ->createQueryBuilder('m')
            ->where('m.nom LIKE :query')
            ->andWhere('m.active = :active')
            ->setParameter('query', '%' . $query . '%')
            ->setParameter('active', true)
            ->orderBy('m.nom', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();

        $result = [];
        foreach ($mutuelles as $mutuelle) {
            $result[] = [
                'id' => $mutuelle->getId(),
                'nom' => $mutuelle->getNom(),
                'userCreated' => $mutuelle->isUserCreated()
            ];
        }

        return $this->json(['mutuelles' => $result]);
    }

    /**
     * Obtenir les mutuelles créées par l'utilisateur connecté
     */
    #[Route('/mutuelles/my-custom', name: 'api_mutuelle_my_custom', methods: ['GET'])]
    public function getMyCustomMutuelles(): JsonResponse
    {
        $user = $this->getUser();
        
        $mutuelles = $this->em->getRepository(Mutuelle::class)
            ->createQueryBuilder('m')
            ->where('m.userCreated = :userCreated')
            ->andWhere('m.createdBy = :user')
            ->setParameter('userCreated', true)
            ->setParameter('user', $user)
            ->orderBy('m.nom', 'ASC')
            ->getQuery()
            ->getResult();

        $result = [];
        foreach ($mutuelles as $mutuelle) {
            $result[] = [
                'id' => $mutuelle->getId(),
                'nom' => $mutuelle->getNom(),
                'active' => $mutuelle->isActive(),
                'createdAt' => $mutuelle->getCreatedAt() ?? null
            ];
        }

        return $this->json(['mutuelles' => $result]);
    }
}
