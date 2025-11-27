<?php

namespace App\Controller;

use App\Entity\Hospitalisation;
use App\Entity\Patient;
use App\Enum\StatutHospitalisation;
use App\Repository\HospitalisationRepository;
use App\Repository\PatientRepository;
use App\Service\AuditService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/hospitalisations')]
#[IsGranted('ROLE_USER')]
class HospitalisationActionController extends AbstractController
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private AuditService $auditService,
        private HospitalisationRepository $hospitalisationRepository,
        private PatientRepository $patientRepository
    ) {
    }

    #[Route('', name: 'hospitalisation_create', methods: ['POST'], priority: 10)]
    public function create(Request $request): JsonResponse
    {
        try {
            // Vérifier le Content-Type
            $contentType = $request->headers->get('Content-Type', '');
            if (!str_contains($contentType, 'application/json') && !str_contains($contentType, 'application/x-www-form-urlencoded')) {
                return $this->json(['error' => 'Content-Type doit être application/json'], Response::HTTP_UNSUPPORTED_MEDIA_TYPE);
            }

            $rawContent = $request->getContent();
            $data = json_decode($rawContent, true);
            
            if (json_last_error() !== JSON_ERROR_NONE && $rawContent) {
                return $this->json([
                    'error' => 'JSON invalide',
                    'message' => json_last_error_msg(),
                    'content' => substr($rawContent, 0, 200)
                ], Response::HTTP_BAD_REQUEST);
            }

            if (!is_array($data)) {
                return $this->json(['error' => 'Données invalides: JSON attendu'], Response::HTTP_BAD_REQUEST);
            }

            $patientId = $data['patient'] ?? $data['patientId'] ?? $data['patient_id'] ?? null;
            if (!$patientId) {
                return $this->json(['error' => 'patient requis'], Response::HTTP_BAD_REQUEST);
            }
            
            // Si c'est un IRI API Platform (ex: /api/patients/019a4a9b-...), extraire l'UUID
            if (is_string($patientId) && str_starts_with($patientId, '/api/patients/')) {
                $patientId = basename($patientId);
            }
            // Si c'est un objet avec @id (format JSON-LD)
            if (is_array($patientId) && isset($patientId['@id'])) {
                $patientId = basename($patientId['@id']);
            }
            // Si c'est un objet avec id
            if (is_array($patientId) && isset($patientId['id'])) {
                $patientId = $patientId['id'];
            }
            
            /** @var Patient|null $patient */
            $patient = $this->patientRepository->find($patientId);
            if (!$patient) {
                return $this->json(['error' => 'patient introuvable'], Response::HTTP_NOT_FOUND);
            }

            // Unicité de séjour actif: empêcher création si un autre actif existe
            if ($this->hospitalisationRepository->hasActiveForPatient((string) $patient->getId())) {
                return $this->json(['error' => 'Un séjour actif existe déjà pour ce patient'], Response::HTTP_CONFLICT);
            }

            $user = $this->getUser();
            if (!$user) {
                return $this->json(['error' => 'Utilisateur non authentifié'], Response::HTTP_UNAUTHORIZED);
            }

            $h = new Hospitalisation();
            $h->setPatient($patient);
            $h->setStatut(StatutHospitalisation::PROPOSEE);
            $h->setMotifAdministratif($data['motifAdministratif'] ?? null);
            $h->setUniteService($data['uniteService'] ?? null);
            $h->setContactUrgenceNom($data['contactUrgenceNom'] ?? null);
            $h->setContactUrgenceTelephone($data['contactUrgenceTelephone'] ?? null);
            $h->setMutuelleSnapshot($data['mutuelleSnapshot'] ?? null);
            $h->setChecklist($data['checklist'] ?? null);
            $h->setDecisionPar($data['decisionPar'] ?? null);
            $h->setDecisionAt(isset($data['decisionAt']) ? new \DateTime($data['decisionAt']) : null);
            $h->setCreatedBy($user);
            $h->setUpdatedBy($user);

            $this->entityManager->persist($h);
            $this->entityManager->flush();

        $this->auditService->logAction(
            $this->getUser(),
            'CREATE',
            Hospitalisation::class,
            (string) $h->getId(),
            null,
            [
                'statut' => $h->getStatut()->value
            ],
            'Création hospitalisation (PROPOSEE)',
            [
                'patient_id' => (string) $patient->getId(),
                'patient_name' => trim(($patient->getPrenom() ?? '') . ' ' . ($patient->getNom() ?? ''))
            ]
        );

            // Recharger l'entité pour avoir toutes les relations
            $this->entityManager->refresh($h);
            
            // Retourner l'hospitalisation complète
            return $this->json([
                'data' => [
                    'id' => (string) $h->getId(),
                    'statut' => $h->getStatut()->value,
                    'patient' => [
                        'id' => (string) $h->getPatient()->getId(),
                        'nom' => $h->getPatient()->getNom(),
                        'prenom' => $h->getPatient()->getPrenom(),
                        'genre' => $h->getPatient()->getGenre()->value,
                    ],
                    'motifAdministratif' => $h->getMotifAdministratif(),
                    'uniteService' => $h->getUniteService(),
                    'preAdmissionDate' => $h->getPreAdmissionDate()?->format('Y-m-d H:i:s'),
                    'plannedAdmissionDate' => $h->getPlannedAdmissionDate()?->format('Y-m-d H:i:s'),
                    'plannedDischargeDate' => $h->getPlannedDischargeDate()?->format('Y-m-d H:i:s'),
                    'createdAt' => $h->getCreatedAt()->format('Y-m-d H:i:s'),
                ]
            ], Response::HTTP_CREATED);
        } catch (\Exception $e) {
            return $this->json([
                'error' => 'Erreur lors de la création de l\'hospitalisation',
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine()
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    #[Route('/{id}/pre-admission', name: 'hospitalisation_pre_admission', methods: ['POST'])]
    public function preAdmission(string $id, Request $request): JsonResponse
    {
        $h = $this->hospitalisationRepository->find($id);
        if (!$h) {
            return $this->json(['error' => 'hospitalisation introuvable'], Response::HTTP_NOT_FOUND);
        }

        $data = json_decode($request->getContent(), true) ?? [];
        $before = ['statut' => $h->getStatut()->value, 'checklist' => $h->getChecklist()];

        // Validations: checklist et preAdmissionDate requis
        if (empty($data['checklist']) || !is_array($data['checklist'])) {
            return $this->json(['error' => 'La checklist de pré-admission est requise'], Response::HTTP_BAD_REQUEST);
        }
        if (empty($data['preAdmissionDate'])) {
            return $this->json(['error' => 'La date de pré-admission est requise'], Response::HTTP_BAD_REQUEST);
        }

        // Unicité de séjour actif (exclure le courant)
        if ($this->hospitalisationRepository->hasActiveForPatient((string) $h->getPatient()->getId(), (string) $h->getId())) {
            return $this->json(['error' => 'Un autre séjour actif existe pour ce patient'], Response::HTTP_CONFLICT);
        }

        // Mettre à jour la checklist et pièces
        if (isset($data['checklist'])) {
            $h->setChecklist($data['checklist']);
        }
        if (isset($data['preAdmissionDate'])) {
            $h->setPreAdmissionDate(new \DateTime($data['preAdmissionDate']));
        }
        $h->setUpdatedBy($this->getUser());
        $h->setStatut(StatutHospitalisation::PRE_ADMISSION);

        $this->entityManager->flush();

        $this->auditService->logAction(
            $this->getUser(),
            'UPDATE',
            Hospitalisation::class,
            (string) $h->getId(),
            $before,
            ['statut' => $h->getStatut()->value, 'checklist' => $h->getChecklist()],
            'Pré-admission',
            [
                'patient_id' => (string) $h->getPatient()->getId(),
                'patient_name' => trim(($h->getPatient()->getPrenom() ?? '') . ' ' . ($h->getPatient()->getNom() ?? ''))
            ]
        );

        return $this->json(['data' => ['statut' => $h->getStatut()->value]]);
    }

    #[Route('/{id}/schedule', name: 'hospitalisation_schedule', methods: ['POST'])]
    public function schedule(string $id, Request $request): JsonResponse
    {
        $h = $this->hospitalisationRepository->find($id);
        if (!$h) {
            return $this->json(['error' => 'hospitalisation introuvable'], Response::HTTP_NOT_FOUND);
        }

        $data = json_decode($request->getContent(), true) ?? [];
        $force = (bool)($data['force'] ?? false);
        if ($force && !$this->isGranted('ROLE_FORMATEUR')) {
            return $this->json(['error' => 'forçage non autorisé'], Response::HTTP_FORBIDDEN);
        }

        // Unicité de séjour actif (exclure le courant)
        if ($this->hospitalisationRepository->hasActiveForPatient((string) $h->getPatient()->getId(), (string) $h->getId())) {
            return $this->json(['error' => 'Un autre séjour actif existe pour ce patient'], Response::HTTP_CONFLICT);
        }
        $before = [
            'statut' => $h->getStatut()->value,
            'plannedAdmissionDate' => $h->getPlannedAdmissionDate()?->format(DATE_ATOM),
            'plannedDischargeDate' => $h->getPlannedDischargeDate()?->format(DATE_ATOM)
        ];

        if (isset($data['plannedAdmissionDate'])) {
            $h->setPlannedAdmissionDate(new \DateTime($data['plannedAdmissionDate']));
        }
        if (isset($data['plannedDischargeDate'])) {
            $h->setPlannedDischargeDate(new \DateTime($data['plannedDischargeDate']));
        }
        if (isset($data['uniteService'])) {
            $h->setUniteService($data['uniteService']);
        }
        $h->setUpdatedBy($this->getUser());
        $h->setStatut(StatutHospitalisation::PLANIFIEE);

        // Option: créer un RDV de pré-admission et le lier
        if (!empty($data['createRdvPreAdmission'])) {
            $rdv = new \App\Entity\RendezVous();
            $rdv->setPatient($h->getPatient());
            // Par défaut: start = plannedAdmissionDate - 2 jours, end = start + 30min si non fournis
            $startAt = isset($data['rdv'] ['startAt']) ? new \DateTime($data['rdv']['startAt']) : (clone $h->getPlannedAdmissionDate())->modify('-2 days');
            $endAt = isset($data['rdv']['endAt']) ? new \DateTime($data['rdv']['endAt']) : (clone $startAt)->modify('+30 minutes');
            $rdv->setStartAt($startAt);
            $rdv->setEndAt($endAt);
            $rdv->setMotif($data['rdv']['motif'] ?? 'Pré-admission');
            $rdv->setLieu($data['rdv']['lieu'] ?? $h->getUniteService());
            $rdv->setCreatedBy($this->getUser());
            $this->entityManager->persist($rdv);
            $h->setRendezVousPreAdmission($rdv);
        }

        $this->entityManager->flush();

        $this->auditService->logAction(
            $this->getUser(),
            'UPDATE',
            Hospitalisation::class,
            (string) $h->getId(),
            $before,
            [
                'statut' => $h->getStatut()->value,
                'plannedAdmissionDate' => $h->getPlannedAdmissionDate()?->format(DATE_ATOM),
                'plannedDischargeDate' => $h->getPlannedDischargeDate()?->format(DATE_ATOM)
            ],
            'Planification hospitalisation',
            [
                'patient_id' => (string) $h->getPatient()->getId(),
                'patient_name' => trim(($h->getPatient()->getPrenom() ?? '') . ' ' . ($h->getPatient()->getNom() ?? ''))
            ]
        );

        return $this->json(['data' => ['statut' => $h->getStatut()->value]]);
    }

    #[Route('/{id}/admit', name: 'hospitalisation_admit', methods: ['POST'])]
    public function admit(string $id, Request $request): JsonResponse
    {
        $h = $this->hospitalisationRepository->find($id);
        if (!$h) {
            return $this->json(['error' => 'hospitalisation introuvable'], Response::HTTP_NOT_FOUND);
        }
        $data = json_decode($request->getContent(), true) ?? [];
        $force = (bool)($data['force'] ?? false);
        if ($force && !$this->isGranted('ROLE_FORMATEUR')) {
            return $this->json(['error' => 'forçage non autorisé'], Response::HTTP_FORBIDDEN);
        }

        // Unicité de séjour actif (exclure le courant)
        if ($this->hospitalisationRepository->hasActiveForPatient((string) $h->getPatient()->getId(), (string) $h->getId())) {
            return $this->json(['error' => 'Un autre séjour actif existe pour ce patient'], Response::HTTP_CONFLICT);
        }
        $before = ['statut' => $h->getStatut()->value, 'admittedAt' => $h->getAdmittedAt()?->format(DATE_ATOM)];

        if (empty($data['admittedAt'])) {
            return $this->json(['error' => 'La date d\'admission est requise'], Response::HTTP_BAD_REQUEST);
        }
        $h->setAdmittedAt(new \DateTime($data['admittedAt']));
        if (isset($data['chambre'])) {
            $h->setChambre($data['chambre']);
        }
        if (isset($data['lit'])) {
            $h->setLit($data['lit']);
        }
        $h->setUpdatedBy($this->getUser());
        $h->setStatut(StatutHospitalisation::ADMIS);
        $this->entityManager->flush();

        $this->auditService->logAction(
            $this->getUser(),
            'UPDATE',
            Hospitalisation::class,
            (string) $h->getId(),
            $before,
            ['statut' => $h->getStatut()->value, 'admittedAt' => $h->getAdmittedAt()?->format(DATE_ATOM)],
            'Admission réelle',
            [
                'patient_id' => (string) $h->getPatient()->getId(),
                'patient_name' => trim(($h->getPatient()->getPrenom() ?? '') . ' ' . ($h->getPatient()->getNom() ?? ''))
            ]
        );

        return $this->json(['data' => ['statut' => $h->getStatut()->value]]);
    }

    #[Route('/{id}/discharge', name: 'hospitalisation_discharge', methods: ['POST'])]
    public function discharge(string $id, Request $request): JsonResponse
    {
        $h = $this->hospitalisationRepository->find($id);
        if (!$h) {
            return $this->json(['error' => 'hospitalisation introuvable'], Response::HTTP_NOT_FOUND);
        }
        $data = json_decode($request->getContent(), true) ?? [];
        $force = (bool)($data['force'] ?? false);
        if ($force && !$this->isGranted('ROLE_FORMATEUR')) {
            return $this->json(['error' => 'forçage non autorisé'], Response::HTTP_FORBIDDEN);
        }
        $before = ['statut' => $h->getStatut()->value, 'dischargedAt' => $h->getDischargedAt()?->format(DATE_ATOM)];

        if (empty($data['dischargedAt'])) {
            return $this->json(['error' => 'La date de sortie est requise'], Response::HTTP_BAD_REQUEST);
        }
        $dischargedAt = new \DateTime($data['dischargedAt']);
        $admittedAt = $h->getAdmittedAt();
        if ($admittedAt && $dischargedAt < $admittedAt) {
            return $this->json(['error' => 'La date de sortie doit être postérieure ou égale à la date d\'admission'], Response::HTTP_BAD_REQUEST);
        }
        $h->setDischargedAt($dischargedAt);
        $h->setUpdatedBy($this->getUser());
        $h->setStatut(StatutHospitalisation::SORTIE);
        $this->entityManager->flush();

        $this->auditService->logAction(
            $this->getUser(),
            'UPDATE',
            Hospitalisation::class,
            (string) $h->getId(),
            $before,
            ['statut' => $h->getStatut()->value, 'dischargedAt' => $h->getDischargedAt()?->format(DATE_ATOM)],
            'Sortie hospitalisation',
            [
                'patient_id' => (string) $h->getPatient()->getId(),
                'patient_name' => trim(($h->getPatient()->getPrenom() ?? '') . ' ' . ($h->getPatient()->getNom() ?? ''))
            ]
        );

        return $this->json(['data' => ['statut' => $h->getStatut()->value]]);
    }

    #[Route('/{id}/cancel', name: 'hospitalisation_cancel', methods: ['POST'])]
    public function cancel(string $id, Request $request): JsonResponse
    {
        $h = $this->hospitalisationRepository->find($id);
        if (!$h) {
            return $this->json(['error' => 'hospitalisation introuvable'], Response::HTTP_NOT_FOUND);
        }
        $data = json_decode($request->getContent(), true) ?? [];
        $force = (bool)($data['force'] ?? false);
        if ($force && !$this->isGranted('ROLE_FORMATEUR')) {
            return $this->json(['error' => 'forçage non autorisé'], Response::HTTP_FORBIDDEN);
        }
        if (empty($data['motifAdministratif'])) {
            return $this->json(['error' => 'motif administratif requis pour annulation'], Response::HTTP_BAD_REQUEST);
        }
        $before = ['statut' => $h->getStatut()->value, 'motifAdministratif' => $h->getMotifAdministratif()];

        $h->setMotifAdministratif($data['motifAdministratif']);
        $h->setUpdatedBy($this->getUser());
        $h->setStatut(StatutHospitalisation::ANNULEE);
        $this->entityManager->flush();

        $this->auditService->logAction(
            $this->getUser(),
            'UPDATE',
            Hospitalisation::class,
            (string) $h->getId(),
            $before,
            ['statut' => $h->getStatut()->value, 'motifAdministratif' => $h->getMotifAdministratif()],
            'Annulation hospitalisation',
            [
                'patient_id' => (string) $h->getPatient()->getId(),
                'patient_name' => trim(($h->getPatient()->getPrenom() ?? '') . ' ' . ($h->getPatient()->getNom() ?? ''))
            ]
        );

        return $this->json(['data' => ['statut' => $h->getStatut()->value]]);
    }
}
