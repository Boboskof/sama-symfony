<?php

namespace App\Controller;

use App\Entity\Patient;
use App\Entity\User;
use App\Repository\PatientRepository;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use App\Enum\StatutPatient;

/**
 * Contrôleur Patient - endpoints JSON pour gestion des patients
 *
 * Rôle:
 * - Création d'un patient
 * - Listing paginé/filtré (restreint selon rôle)
 * - Consultation d'un patient par ID
 *
 * Sécurité:
 * - Accès réservé aux utilisateurs authentifiés (`ROLE_USER`).
 * - Les stagiaires ne voient que leurs propres patients.
 * - Les formateurs/admin peuvent voir tous les patients ou filtrer par userId (paramètre ?userId=xxx).
 */
#[Route('/api')]
#[IsGranted('ROLE_USER')]
class PatientController extends AbstractController
{
    public function __construct(
        private PatientRepository $patientRepository,
        private EntityManagerInterface $em,
        private ValidatorInterface $validator,
        private Security $security,
        private UserRepository $userRepository
    ) {
    }

    /** Créer un patient (JSON) — assigne l'utilisateur courant comme créateur */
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

            // Contact d'urgence
            $patient->setContactUrgenceNom($data['contactUrgenceNom'] ?? null);
            $patient->setContactUrgenceTelephone($data['contactUrgenceTelephone'] ?? null);

            // Notes
            $patient->setNotes($data['notes'] ?? null);

            // Statut
            if (isset($data['statut'])) {
                $statut = $this->normalizePatientStatut((string) $data['statut']);
                if (!$statut) {
                    return $this->json(['error' => 'Statut patient invalide'], 400);
                }
                $patient->setStatut($statut);
            }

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
                'genre' => $patient->getGenre()->value,
                'email' => $patient->getEmail(),
                'telephone' => $patient->getTelephone(),
                'dateNaissance' => $patient->getDateNaissance()->format('Y-m-d'),
                'createdBy' => [
                    'id' => $patient->getCreatedBy()?->getId(),
                    'email' => $patient->getCreatedBy()?->getEmail(),
                    'nom' => $patient->getCreatedBy()?->getNom(),
                    'prenom' => $patient->getCreatedBy()?->getPrenom()
                ],
                'createdAt' => $patient->getCreatedAt()->format('Y-m-d H:i:s'),
                'statut' => $patient->getStatut()->value,
                'statutLabel' => $patient->getStatut()->label()
            ], 201);

        } catch (\Exception $e) {
            return $this->json(['error' => 'Erreur lors de la création du patient', 'message' => $e->getMessage()], 500);
        }
    }

    /** Lister les patients (pagination + recherche + genre) */
    #[Route('/patients-all', name: 'api_patients_list', methods: ['GET'])]
    public function list(Request $request): JsonResponse
    {
        $page = max(1, (int) $request->query->get('page', 1));
        $limit = min(100, max(1, (int) $request->query->get('limit', 20)));
        $search = $request->query->get('search', '');
        $genre = $request->query->get('genre', '');
        $couverture = $request->query->get('couverture');
        $dateFrom = $request->query->get('date_from');
        $dateTo = $request->query->get('date_to');
        $statutParam = $request->query->get('statut', '');
        $statutFilter = null;
        if ($statutParam !== '') {
            $statutFilter = $this->normalizePatientStatut((string) $statutParam);
            if (!$statutFilter) {
                return $this->json(['error' => 'Statut patient invalide'], 400);
            }
        }

        // Récupérer l'utilisateur connecté
        $currentUser = $this->security->getUser();
        if (!$currentUser instanceof User) {
            return $this->json(['error' => 'Utilisateur non authentifié'], 401);
        }

        // Déterminer l'utilisateur pour le filtrage
        $filterUser = null;
        
        // Si un userId est fourni dans la requête (pour les formateurs/admin)
        $userIdParam = $request->query->get('userId') ?? $request->query->get('createdBy');
        if ($userIdParam) {
            // Seuls les formateurs et admins peuvent filtrer par un autre utilisateur
            if ($currentUser->isFormateur() || $currentUser->isAdmin()) {
                $targetUser = $this->userRepository->find($userIdParam);
                if ($targetUser) {
                    $filterUser = $targetUser;
                } else {
                    return $this->json(['error' => 'Utilisateur non trouvé'], 404);
                }
            } else {
                // Les stagiaires ne peuvent pas filtrer par un autre utilisateur
                return $this->json(['error' => 'Vous n\'avez pas les permissions pour filtrer par un autre utilisateur'], 403);
            }
        } else {
            // Si pas de userId fourni:
            // - Les stagiaires voient uniquement leurs propres patients
            // - Les formateurs/admin voient tous les patients (pas de filtre)
            if ($currentUser->isStagiaire()) {
                $filterUser = $currentUser;
            }
            // Si formateur/admin sans userId, $filterUser reste null (voit tous les patients)
        }

        $patients = $this->patientRepository->findWithFilters(
            $search,
            $page,
            $limit,
            $filterUser,
            $genre,
            $couverture,
            $statutFilter,
            $dateFrom,
            $dateTo
        );
        $total = $this->patientRepository->countWithFilters(
            $search,
            $filterUser,
            $genre,
            $couverture,
            $statutFilter,
            $dateFrom,
            $dateTo
        );

        return $this->json([
            'data' => array_map(function (Patient $patient) {
                return [
                    'id' => $patient->getId(),
                    'prenom' => $patient->getPrenom(),
                    'nom' => $patient->getNom(),
                    'genre' => $patient->getGenre()->value,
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
                    'createdAt' => $patient->getCreatedAt()->format('Y-m-d H:i:s'),
                    'statut' => $patient->getStatut()->value,
                    'statutLabel' => $patient->getStatut()->label()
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

    /** Afficher un patient par ID */
    #[Route('/patients/show/{id}', name: 'api_patients_show', methods: ['GET'])]
    public function show(Patient $patient): JsonResponse
    {
        return $this->json([
            'id' => $patient->getId(),
            'prenom' => $patient->getPrenom(),
            'nom' => $patient->getNom(),
            'genre' => $patient->getGenre()->value,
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
            'updatedAt' => $patient->getUpdatedAt()->format('Y-m-d H:i:s'),
            'statut' => $patient->getStatut()->value,
            'statutLabel' => $patient->getStatut()->label()
        ]);
    }

    private function normalizePatientStatut(string $raw): ?StatutPatient
    {
        $value = strtoupper(trim($raw));
        $map = [
            'ACTIF' => StatutPatient::ACTIF,
            'ACTIVE' => StatutPatient::ACTIF,
            'INACTIF' => StatutPatient::INACTIF,
            'INACTIVE' => StatutPatient::INACTIF,
            'DECEDE' => StatutPatient::DECEDE,
            'DECEDEE' => StatutPatient::DECEDE,
            'DECES' => StatutPatient::DECEDE,
        ];

        return $map[$value] ?? StatutPatient::tryFrom($value);
    }
}
