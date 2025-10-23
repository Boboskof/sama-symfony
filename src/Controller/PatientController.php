<?php

namespace App\Controller;

use App\Entity\Patient;
use App\Repository\PatientRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Validator\Validator\ValidatorInterface;

#[Route('/api')]
#[IsGranted('ROLE_USER')]
class PatientController extends AbstractController
{
    public function __construct(
        private PatientRepository $patientRepository,
        private EntityManagerInterface $em,
        private ValidatorInterface $validator
    ) {}

    #[Route('/patients/create', name: 'api_patients_create', methods: ['POST'])]
    public function create(Request $request): JsonResponse
    {
        try {
            $data = json_decode($request->getContent(), true);
            
            if (!$data) {
                return $this->json(['error' => 'Données JSON invalides'], 400);
            }

            // Créer le patient
            $patient = new Patient();
            $patient->setPrenom($data['prenom'] ?? '');
            $patient->setNom($data['nom'] ?? '');
            $patient->setEmail($data['email'] ?? null);
            $patient->setTelephone($data['telephone'] ?? null);
            
            // Gérer la date de naissance
            if (isset($data['dateNaissance'])) {
                $patient->setDateNaissance(new \DateTime($data['dateNaissance']));
            }
            
            // Adresse
            $patient->setAdresseL1($data['adresseL1'] ?? null);
            $patient->setAdresseL2($data['adresseL2'] ?? null);
            $patient->setCodePostal($data['codePostal'] ?? null);
            $patient->setVille($data['ville'] ?? null);
            
            // Notes
            $patient->setNotes($data['notes'] ?? null);
            
            // Numéro de sécurité sociale
            $patient->setNumeroSecu($data['numeroSecu'] ?? null);
            
            // Assigner l'utilisateur connecté comme créateur
            $user = $this->getUser();
            if (!$user instanceof User) {
                return $this->json(['error' => 'Utilisateur non authentifié'], 401);
            }
            $patient->setCreatedBy($user);

            // Validation
            $errors = $this->validator->validate($patient);
            if (count($errors) > 0) {
                $errorMessages = [];
                foreach ($errors as $error) {
                    $errorMessages[] = $error->getMessage();
                }
                return $this->json(['error' => 'Données invalides', 'details' => $errorMessages], 400);
            }

            // Sauvegarder
            $this->em->persist($patient);
            $this->em->flush();

            return $this->json([
                'id' => $patient->getId(),
                'prenom' => $patient->getPrenom(),
                'nom' => $patient->getNom(),
                'email' => $patient->getEmail(),
                'telephone' => $patient->getTelephone(),
                'dateNaissance' => $patient->getDateNaissance()->format('Y-m-d'),
                'createdBy' => [
                    'id' => $patient->getCreatedBy()?->getId(),
                    'email' => $patient->getCreatedBy()?->getEmail(),
                    'nom' => $patient->getCreatedBy()?->getNom(),
                    'prenom' => $patient->getCreatedBy()?->getPrenom()
                ],
                'createdAt' => $patient->getCreatedAt()->format('Y-m-d H:i:s')
            ], 201);

        } catch (\Exception $e) {
            return $this->json(['error' => 'Erreur lors de la création du patient', 'message' => $e->getMessage()], 500);
        }
    }

    #[Route('/patients-all', name: 'api_patients_list', methods: ['GET'])]
    public function list(Request $request): JsonResponse
    {
        $page = max(1, (int) $request->query->get('page', 1));
        $limit = min(100, max(1, (int) $request->query->get('limit', 20)));
        $search = $request->query->get('search', '');

        $patients = $this->patientRepository->findWithFilters($search, $page, $limit);
        $total = $this->patientRepository->countWithFilters($search);

        return $this->json([
            'data' => array_map(function(Patient $patient) {
                return [
                    'id' => $patient->getId(),
                    'prenom' => $patient->getPrenom(),
                    'nom' => $patient->getNom(),
                    'email' => $patient->getEmail(),
                    'telephone' => $patient->getTelephone(),
                    'dateNaissance' => $patient->getDateNaissance()->format('Y-m-d'),
                    'ville' => $patient->getVille(),
                    'createdBy' => [
                        'id' => $patient->getCreatedBy()?->getId(),
                        'email' => $patient->getCreatedBy()?->getEmail(),
                        'nom' => $patient->getCreatedBy()?->getNom(),
                        'prenom' => $patient->getCreatedBy()?->getPrenom()
                    ],
                    'createdAt' => $patient->getCreatedAt()->format('Y-m-d H:i:s')
                ];
            }, $patients),
            'pagination' => [
                'page' => $page,
                'limit' => $limit,
                'total' => $total,
                'pages' => ceil($total / $limit)
            ]
        ]);
    }

    #[Route('/patients/show/{id}', name: 'api_patients_show', methods: ['GET'])]
    public function show(Patient $patient): JsonResponse
    {
        return $this->json([
            'id' => $patient->getId(),
            'prenom' => $patient->getPrenom(),
            'nom' => $patient->getNom(),
            'email' => $patient->getEmail(),
            'telephone' => $patient->getTelephone(),
            'dateNaissance' => $patient->getDateNaissance()->format('Y-m-d'),
            'adresseL1' => $patient->getAdresseL1(),
            'adresseL2' => $patient->getAdresseL2(),
            'codePostal' => $patient->getCodePostal(),
            'ville' => $patient->getVille(),
            'notes' => $patient->getNotes(),
            'numeroSecu' => $patient->getNumeroSecu(),
            'organismeSecu' => $patient->getOrganismeSecu(),
            'createdBy' => [
                'id' => $patient->getCreatedBy()?->getId(),
                'email' => $patient->getCreatedBy()?->getEmail(),
                'nom' => $patient->getCreatedBy()?->getNom(),
                'prenom' => $patient->getCreatedBy()?->getPrenom()
            ],
            'createdAt' => $patient->getCreatedAt()->format('Y-m-d H:i:s'),
            'updatedAt' => $patient->getUpdatedAt()->format('Y-m-d H:i:s')
        ]);
    }
}