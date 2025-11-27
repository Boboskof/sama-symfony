<?php

namespace App\Service;

use App\Entity\User;
use App\Repository\PatientRepository;
use App\Repository\StagiaireNoteRepository;

/**
 * Service responsable de la construction du tableau de bord d'un stagiaire.
 *
 * Le contrôleur ne fait qu'appeler ce service et retourner la réponse JSON,
 * afin de garder la logique métier (notes, dossiers incomplets, etc.)
 * hors du contrôleur HTTP.
 */
class StagiaireDashboardService
{
    public function __construct(
        private StagiaireNoteRepository $stagiaireNoteRepository,
        private PatientRepository $patientRepository,
        private JustificatifService $justificatifService,
    ) {
    }

    /**
     * Construit les données du tableau de bord pour un stagiaire donné.
     *
     * @return array{
     *     notes: array<int, array<string, mixed>>,
     *     totalNotes: int,
     *     patientsIncomplets: array<int, array<string, mixed>>,
     *     totalPatientsIncomplets: int
     * }
     */
    public function buildDashboardForStagiaire(User $user): array
    {
        // Récupérer les notes du formateur pour ce stagiaire
        $notes = $this->stagiaireNoteRepository->findByStagiaire($user, 'DESC');

        $notesData = array_map(function ($note) {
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

        // Récupérer les patients créés par ce stagiaire (limités pour éviter les gros jeux de résultats)
        // On affiche par exemple les 100 dossiers les plus récents dans le dashboard.
        $patients = $this->patientRepository->createQueryBuilder('p')
            ->where('p.createdBy = :user')
            ->setParameter('user', $user)
            ->orderBy('p.createdAt', 'DESC')
            ->setMaxResults(100)
            ->getQuery()
            ->getResult();

        // Utilise la version batch du JustificatifService pour construire les dossiers incomplets
        $patientsIncomplets = $this->justificatifService->buildPatientsIncompletsPayload($patients);

        return [
            'notes' => $notesData,
            'totalNotes' => count($notesData),
            'patientsIncomplets' => $patientsIncomplets,
            'totalPatientsIncomplets' => count($patientsIncomplets),
        ];
    }
}






