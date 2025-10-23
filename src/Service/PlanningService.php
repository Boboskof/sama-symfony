<?php

namespace App\Service;

use App\Entity\RendezVous;
use App\Entity\Patient;
use App\Enum\StatutRendezVous;
use App\Repository\RendezVousRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Service de gestion de la planification des rendez-vous médicaux
 * 
 * Ce service gère toute la logique métier liée à la planification des rendez-vous,
 * incluant la création, la modification, la validation des créneaux, la gestion
 * des conflits et les calculs de disponibilités.
 * 
 * Fonctionnalités principales :
 * - Création et modification de rendez-vous avec validation
 * - Gestion des conflits d'horaire
 * - Calcul des disponibilités et suggestions de créneaux
 * - Gestion des statuts (planifié, annulé, terminé)
 * - Statistiques et rappels
 * - Recherche et filtrage avancés
 * 
 * @author Borys web5
 * @version 1.0
 */
class PlanningService
{
    /**
     * Constructeur du service de planification
     * 
     * @param RendezVousRepository $rendezVousRepository Repository pour la gestion des rendez-vous
     * @param EntityManagerInterface $entityManager Gestionnaire d'entités Doctrine
     */
    public function __construct(
        private RendezVousRepository $rendezVousRepository,
        private EntityManagerInterface $entityManager
    ) {}

    /**
     * Créer un nouveau rendez-vous avec validation complète
     * 
     * Cette méthode crée un nouveau rendez-vous en validant les créneaux,
     * vérifiant les conflits et s'assurant de la cohérence des données.
     * 
     * @param array $data Données du rendez-vous (start_at, end_at, patient_id, etc.)
     * @param Patient|null $patient Patient associé (optionnel, peut être dans $data)
     * 
     * @return RendezVous Rendez-vous créé et persisté
     * 
     * @throws \InvalidArgumentException Si les données sont invalides ou si un conflit existe
     */
    public function createRendezVous(array $data, ?Patient $patient = null): RendezVous
    {
        $rendezVous = new RendezVous();
        $this->hydrateRendezVous($rendezVous, $data);

        if ($patient) {
            $rendezVous->setPatient($patient);
        }

        // Validation des créneaux
        $this->validateTimeSlot($rendezVous);

        $this->rendezVousRepository->save($rendezVous, true);
        return $rendezVous;
    }

    /**
     * Modifier un rendez-vous existant
     * 
     * Cette méthode met à jour un rendez-vous existant en validant les nouveaux créneaux
     * et en vérifiant qu'il n'y a pas de conflits avec d'autres rendez-vous.
     * 
     * @param RendezVous $rendezVous Rendez-vous à modifier
     * @param array $data Nouvelles données du rendez-vous
     * 
     * @return RendezVous Rendez-vous modifié et persisté
     * 
     * @throws \InvalidArgumentException Si les données sont invalides ou si un conflit existe
     */
    public function updateRendezVous(RendezVous $rendezVous, array $data): RendezVous
    {
        $this->hydrateRendezVous($rendezVous, $data);

        // Validation des créneaux (en excluant le rendez-vous actuel)
        $this->validateTimeSlot($rendezVous, $rendezVous);

        $rendezVous->setUpdatedAt(new \DateTime());
        $this->rendezVousRepository->save($rendezVous, true);
        return $rendezVous;
    }

    /**
     * Annuler un rendez-vous
     * 
     * Cette méthode annule un rendez-vous en le marquant comme annulé
     * avec un motif optionnel. Seuls les rendez-vous planifiés peuvent être annulés.
     * 
     * @param RendezVous $rendezVous Rendez-vous à annuler
     * @param string|null $motif Motif d'annulation (optionnel)
     * 
     * @return RendezVous Rendez-vous annulé et persisté
     * 
     * @throws \InvalidArgumentException Si le rendez-vous n'est pas dans un état annulable
     */
    public function cancelRendezVous(RendezVous $rendezVous, ?string $motif = null): RendezVous
    {
        if ($rendezVous->getStatut() !== StatutRendezVous::PLANIFIE) {
            throw new \InvalidArgumentException('Seuls les rendez-vous planifiés peuvent être annulés');
        }

        $rendezVous->setStatut(StatutRendezVous::ANNULE);
        if ($motif) {
            $rendezVous->setMotif($motif);
        }
        $rendezVous->setUpdatedAt(new \DateTime());

        $this->rendezVousRepository->save($rendezVous, true);
        return $rendezVous;
    }

    /**
     * Marquer un rendez-vous comme terminé
     * 
     * Cette méthode marque un rendez-vous comme terminé, indiquant
     * que la consultation a eu lieu avec succès.
     * 
     * @param RendezVous $rendezVous Rendez-vous à terminer
     * 
     * @return RendezVous Rendez-vous terminé et persisté
     * 
     * @throws \InvalidArgumentException Si le rendez-vous n'est pas dans un état terminable
     */
    public function completeRendezVous(RendezVous $rendezVous): RendezVous
    {
        if ($rendezVous->getStatut() !== StatutRendezVous::PLANIFIE) {
            throw new \InvalidArgumentException('Seuls les rendez-vous planifiés peuvent être terminés');
        }

        $rendezVous->setStatut(StatutRendezVous::TERMINE);
        $rendezVous->setUpdatedAt(new \DateTime());

        $this->rendezVousRepository->save($rendezVous, true);
        return $rendezVous;
    }

    /**
     * Obtenir les disponibilités pour une période donnée
     * 
     * Cette méthode calcule tous les créneaux disponibles dans une période
     * en respectant les heures d'ouverture et en évitant les conflits.
     * 
     * @param \DateTimeInterface $dateDebut Date et heure de début de la période
     * @param \DateTimeInterface $dateFin Date et heure de fin de la période
     * @param int $dureeMinutes Durée des créneaux en minutes (défaut: 30)
     * @param int $intervalleMinutes Intervalle entre les créneaux en minutes (défaut: 30)
     * 
     * @return array Liste des créneaux disponibles avec leurs métadonnées
     */
    public function getAvailability(
        \DateTimeInterface $dateDebut,
        \DateTimeInterface $dateFin,
        int $dureeMinutes = 30,
        int $intervalleMinutes = 30
    ): array {
        $disponibilites = [];
        $current = clone $dateDebut;

        while ($current < $dateFin) {
            $debut = clone $current;
            $fin = clone $current;
            $fin->modify("+{$dureeMinutes} minutes");

            if ($this->isTimeSlotAvailable($debut, $fin)) {
                $disponibilites[] = [
                    'start' => $debut->format('Y-m-d H:i:s'),
                    'end' => $fin->format('Y-m-d H:i:s'),
                    'duration' => $dureeMinutes
                ];
            }

            $current->modify("+{$intervalleMinutes} minutes");
        }

        return $disponibilites;
    }

    /**
     * Vérifier si un créneau horaire est disponible
     * 
     * Cette méthode vérifie si un créneau horaire spécifique est disponible
     * en respectant les heures d'ouverture et en évitant les conflits avec
     * d'autres rendez-vous.
     * 
     * @param \DateTimeInterface $startAt Date et heure de début du créneau
     * @param \DateTimeInterface $endAt Date et heure de fin du créneau
     * @param RendezVous|null $excludeRendezVous Rendez-vous à exclure de la vérification (pour les modifications)
     * 
     * @return bool true si le créneau est disponible, false sinon
     */
    public function isTimeSlotAvailable(
        \DateTimeInterface $startAt,
        \DateTimeInterface $endAt,
        ?RendezVous $excludeRendezVous = null
    ): bool {
        // Vérifier les heures d'ouverture (8h-18h, lun-ven)
        if (!$this->isWorkingHours($startAt, $endAt)) {
            return false;
        }

        // Vérifier les conflits avec d'autres rendez-vous
        $conflicts = $this->rendezVousRepository->findConflictsForPractitioner(
            null, // Pour l'instant, on ne gère qu'un seul praticien
            $startAt,
            $endAt,
            $excludeRendezVous
        );

        return empty($conflicts);
    }

    /**
     * Vérifier si un créneau est disponible pour un patient spécifique
     */
    public function isTimeSlotAvailableForPatient(
        Patient $patient,
        \DateTimeInterface $startAt,
        \DateTimeInterface $endAt,
        ?RendezVous $excludeRendezVous = null
    ): bool {
        // Vérifier les heures d'ouverture
        if (!$this->isWorkingHours($startAt, $endAt)) {
            return false;
        }

        // Vérifier les conflits pour le patient
        $patientConflicts = $this->rendezVousRepository->findConflictsForPatient(
            $patient,
            $startAt,
            $endAt,
            $excludeRendezVous
        );

        if (!empty($patientConflicts)) {
            return false;
        }

        // Vérifier les conflits pour le praticien
        $practitionerConflicts = $this->rendezVousRepository->findConflictsForPractitioner(
            null,
            $startAt,
            $endAt,
            $excludeRendezVous
        );

        return empty($practitionerConflicts);
    }

    /**
     * Rechercher les rendez-vous avec filtres et pagination
     * 
     * Cette méthode effectue une recherche de rendez-vous avec des critères
     * de filtrage avancés et une pagination des résultats.
     * 
     * @param \DateTimeInterface|null $dateDebut Date de début pour filtrer par période
     * @param \DateTimeInterface|null $dateFin Date de fin pour filtrer par période
     * @param Patient|null $patient Patient pour filtrer par patient spécifique
     * @param string|null $praticien Praticien pour filtrer par praticien
     * @param StatutRendezVous|null $statut Statut pour filtrer par statut
     * @param int $page Numéro de page pour la pagination (défaut: 1)
     * @param int $perPage Nombre d'éléments par page (défaut: 25)
     * 
     * @return array Tuple contenant [rendez_vous[], total_count]
     */
    public function searchRendezVous(
        ?\DateTimeInterface $dateDebut = null,
        ?\DateTimeInterface $dateFin = null,
        ?Patient $patient = null,
        ?string $praticien = null,
        ?StatutRendezVous $statut = null,
        int $page = 1,
        int $perPage = 25
    ): array {
        return $this->rendezVousRepository->search(
            $dateDebut,
            $dateFin,
            $patient,
            $praticien,
            $statut,
            $page,
            $perPage
        );
    }

    /**
     * Obtenir les rendez-vous à venir pour un patient
     * 
     * Cette méthode retourne les prochains rendez-vous prévus pour un patient
     * spécifique, triés par date croissante.
     * 
     * @param Patient $patient Patient pour lequel récupérer les rendez-vous
     * @param int $limit Nombre maximum de rendez-vous à retourner (défaut: 10)
     * 
     * @return array Liste des rendez-vous à venir
     */
    public function getUpcomingForPatient(Patient $patient, int $limit = 10): array
    {
        return $this->rendezVousRepository->findUpcomingForPatient($patient, $limit);
    }

    /**
     * Obtenir les rendez-vous d'aujourd'hui
     * 
     * Cette méthode retourne tous les rendez-vous prévus pour la journée actuelle.
     * 
     * @return array Liste des rendez-vous d'aujourd'hui
     */
    public function getTodayRendezVous(): array
    {
        return $this->rendezVousRepository->findToday();
    }

    /**
     * Rendez-vous par semaine
     */
    public function getWeekRendezVous(\DateTimeInterface $date): array
    {
        return $this->rendezVousRepository->findWeek($date);
    }

    /**
     * Statistiques des rendez-vous
     */
    public function getStatistics(\DateTimeInterface $dateDebut, \DateTimeInterface $dateFin): array
    {
        return $this->rendezVousRepository->getStatistics($dateDebut, $dateFin);
    }

    /**
     * Rendez-vous nécessitant des rappels
     */
    public function getPendingReminders(): array
    {
        return $this->rendezVousRepository->findPendingReminders();
    }

    /**
     * Marquer un rappel comme envoyé
     * 
     * Cette méthode marque un rendez-vous comme ayant reçu son rappel,
     * évitant ainsi l'envoi de rappels multiples.
     * 
     * @param RendezVous $rendezVous Rendez-vous pour lequel marquer le rappel comme envoyé
     * 
     * @return void
     */
    public function markReminderSent(RendezVous $rendezVous): void
    {
        $rendezVous->setReminderSent(true);
        $this->entityManager->flush();
    }

    /**
     * Valider les créneaux horaires d'un rendez-vous
     * 
     * Cette méthode privée effectue une validation complète des créneaux horaires
     * d'un rendez-vous, vérifiant la cohérence des dates, les heures d'ouverture
     * et les conflits potentiels.
     * 
     * @param RendezVous $rendezVous Rendez-vous à valider
     * @param RendezVous|null $excludeRendezVous Rendez-vous à exclure de la vérification (pour les modifications)
     * 
     * @return void
     * 
     * @throws \InvalidArgumentException Si la validation échoue
     */
    private function validateTimeSlot(RendezVous $rendezVous, ?RendezVous $excludeRendezVous = null): void
    {
        $startAt = $rendezVous->getStartAt();
        $endAt = $rendezVous->getEndAt();

        // Vérifier que la date de fin est après la date de début
        if ($endAt <= $startAt) {
            throw new \InvalidArgumentException('La date de fin doit être après la date de début');
        }

        // Vérifier les heures d'ouverture
        if (!$this->isWorkingHours($startAt, $endAt)) {
            throw new \InvalidArgumentException('Le rendez-vous doit être dans les heures d\'ouverture (8h-18h, lun-ven)');
        }

        // Vérifier les conflits pour le patient
        $patientConflicts = $this->rendezVousRepository->findConflictsForPatient(
            $rendezVous->getPatient(),
            $startAt,
            $endAt,
            $excludeRendezVous
        );

        if (!empty($patientConflicts)) {
            throw new \InvalidArgumentException('Le patient a déjà un rendez-vous à cette heure');
        }

        // Vérifier les conflits pour le praticien
        $practitionerConflicts = $this->rendezVousRepository->findConflictsForPractitioner(
            null,
            $startAt,
            $endAt,
            $excludeRendezVous
        );

        if (!empty($practitionerConflicts)) {
            throw new \InvalidArgumentException('Le praticien a déjà un rendez-vous à cette heure');
        }
    }

    /**
     * Vérifier si c'est dans les heures d'ouverture
     */
    private function isWorkingHours(\DateTimeInterface $startAt, \DateTimeInterface $endAt): bool
    {
        $dayOfWeek = (int) $startAt->format('w'); // 0 = dimanche, 1 = lundi, etc.
        
        // Vérifier que c'est un jour de semaine (lundi-vendredi)
        if ($dayOfWeek < 1 || $dayOfWeek > 5) {
            return false;
        }

        $startHour = (int) $startAt->format('H');
        $endHour = (int) $endAt->format('H');

        // Vérifier que c'est dans les heures d'ouverture (8h-18h)
        return $startHour >= 8 && $endHour <= 18;
    }

    /**
     * Hydrater un rendez-vous avec des données
     * 
     * Cette méthode privée assigne les données d'un tableau associatif
     * aux propriétés d'une entité RendezVous. Gère la conversion des types
     * et les relations avec d'autres entités.
     * 
     * @param RendezVous $rendezVous Rendez-vous à hydrater
     * @param array $data Données à assigner au rendez-vous
     * 
     * @return void
     */
    private function hydrateRendezVous(RendezVous $rendezVous, array $data): void
    {
        if (isset($data['patient_id'])) {
            $patient = $this->entityManager->getRepository(\App\Entity\Patient::class)->find($data['patient_id']);
            if ($patient) {
                $rendezVous->setPatient($patient);
            }
        }

        if (isset($data['start_at'])) {
            $rendezVous->setStartAt(new \DateTime($data['start_at']));
        }

        if (isset($data['end_at'])) {
            $rendezVous->setEndAt(new \DateTime($data['end_at']));
        }

        if (isset($data['statut'])) {
            $rendezVous->setStatut(StatutRendezVous::from($data['statut']));
        }

        if (isset($data['motif'])) {
            $rendezVous->setMotif($data['motif']);
        }

        if (isset($data['lieu'])) {
            $rendezVous->setLieu($data['lieu']);
        }

        if (isset($data['medecin_id'])) {
            $medecin = $this->entityManager->getRepository(\App\Entity\Medecin::class)->find($data['medecin_id']);
            $rendezVous->setMedecin($medecin);
        }
    }

    /**
     * Calculer la durée d'un rendez-vous en minutes
     * 
     * Cette méthode privée calcule la durée d'un rendez-vous en minutes
     * en fonction de ses dates de début et de fin.
     * 
     * @param RendezVous $rendezVous Rendez-vous pour lequel calculer la durée
     * 
     * @return int Durée en minutes
     */
    public function calculateDuration(RendezVous $rendezVous): int
    {
        $diff = $rendezVous->getStartAt()->diff($rendezVous->getEndAt());
        return ($diff->h * 60) + $diff->i;
    }

    /**
     * Générer des créneaux suggérés pour un patient
     */
    public function suggestTimeSlots(
        Patient $patient,
        \DateTimeInterface $date,
        int $dureeMinutes = 30
    ): array {
        $suggestions = [];
        
        // Générer des créneaux pour la semaine suivante
        $current = clone $date;
        $current->modify('next monday'); // Commencer le lundi
        
        for ($i = 0; $i < 5; $i++) { // 5 jours de la semaine
            $daySlots = $this->getAvailability(
                $current->setTime(8, 0, 0),
                $current->setTime(18, 0, 0),
                $dureeMinutes,
                30
            );
            
            foreach ($daySlots as $slot) {
                if ($this->isTimeSlotAvailableForPatient($patient, new \DateTime($slot['start']), new \DateTime($slot['end']))) {
                    $suggestions[] = [
                        'date' => $current->format('Y-m-d'),
                        'start' => $slot['start'],
                        'end' => $slot['end'],
                        'duration' => $slot['duration']
                    ];
                }
            }
            
            $current->modify('+1 day');
        }

        return array_slice($suggestions, 0, 10); // Limiter à 10 suggestions
    }
}
