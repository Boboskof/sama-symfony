<?php

namespace App\Controller;

use App\Entity\Patient;
use App\Entity\User;
use App\Repository\PatientRepository;
use App\Service\JustificatifService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Contrôleur pour la gestion des justificatifs requis des dossiers patients
 */
#[Route('/api/justificatifs', name: 'api_justificatifs_')]
#[IsGranted('ROLE_USER')]
class JustificatifController extends AbstractController
{
    public function __construct(
        private JustificatifService $justificatifService,
        private PatientRepository $patientRepository,
        private EntityManagerInterface $entityManager
    ) {
    }

    /**
     * Récupère le statut des justificatifs pour un patient
     */
    #[Route('/patient/{patientId}', name: 'patient_status', methods: ['GET'])]
    public function getPatientStatus(string $patientId): JsonResponse
    {
        $patient = $this->patientRepository->find($patientId);

        if (!$patient) {
            return $this->json(['error' => 'Patient non trouvé'], 404);
        }

        // Vérifier les permissions (stagiaire peut voir ses propres patients)
        $user = $this->getUser();
        if (!$user instanceof User) {
            return $this->json(['error' => 'Utilisateur non authentifié'], 401);
        }

        if ($user->isStagiaire() && $patient->getCreatedBy() !== $user) {
            if (!$this->isGranted('ROLE_FORMATEUR') && !$this->isGranted('ROLE_ADMIN')) {
                return $this->json(['error' => 'Accès non autorisé'], 403);
            }
        }

        $statut = $this->justificatifService->getStatutJustificatifs($patient);
        $isComplet = $this->justificatifService->isDossierComplet($patient);
        $manquants = $this->justificatifService->getJustificatifsManquants($patient);

        return $this->json([
            'patientId' => (string) $patient->getId(),
            'patientNom' => $patient->getNom(),
            'patientPrenom' => $patient->getPrenom(),
            'patientGenre' => $patient->getGenre()->value,
            'dossierComplet' => $isComplet,
            'justificatifs' => $statut,
            'justificatifsManquants' => $manquants,
            'totalRequis' => count($statut),
            'totalPresents' => count(array_filter($statut, fn($j) => $j['present'])),
            'totalManquants' => count($manquants),
        ]);
    }

    /**
     * Récupère la liste des patients avec dossiers incomplets (pour le stagiaire connecté ou le formateur)
     */
    #[Route('/patients-incomplets', name: 'patients_incomplets', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function getPatientsIncomplets(Request $request): JsonResponse
    {
        $user = $this->getUser();

        if (!$user instanceof User) {
            return $this->json(['error' => 'Utilisateur non authentifié'], 401);
        }

        // Si c'est un formateur ou admin, récupérer tous les patients
        // Sinon (stagiaire), récupérer uniquement les patients créés par le stagiaire
        $primaryRole = $user->getPrimaryRole();
        if ($primaryRole === 'ROLE_FORMATEUR' || $primaryRole === 'ROLE_ADMIN' || in_array('ROLE_FORMATEUR', $user->getRoles(), true) || in_array('ROLE_ADMIN', $user->getRoles(), true)) {
            $patients = $this->patientRepository->findAll();
        } else {
            // Récupérer tous les patients créés par le stagiaire
            $patients = $this->patientRepository->findBy(['createdBy' => $user]);
        }

        // Utilise la version batch du JustificatifService pour éviter les N+1
        $patientsIncomplets = $this->justificatifService->buildPatientsIncompletsPayload($patients);

        return $this->json([
            'data' => $patientsIncomplets,
            'total' => count($patientsIncomplets),
        ]);
    }
}



