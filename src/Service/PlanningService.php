<?php

namespace App\Service;

use App\Entity\Medecin;
use App\Entity\Patient;
use App\Entity\RendezVous;
use App\Entity\User;
use App\Enum\StatutRendezVous;
use App\Repository\RendezVousRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;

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
        private EntityManagerInterface $entityManager,
        private Security $security
    ) {
    }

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
            if ($patient->isDecede()) {
                throw new \InvalidArgumentException('Impossible de planifier un rendez-vous pour un patient décédé');
            }
            $rendezVous->setPatient($patient);
        }

        // Définir le créateur (utilisateur connecté)
        $user = $this->security->getUser();
        if ($user instanceof \App\Entity\User) {
            $rendezVous->setCreatedBy($user);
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
        // Note: Sans médecin spécifique, on vérifie tous les conflits
        $conflicts = $this->rendezVousRepository->findConflictsForPractitioner(
            null,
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

        // Note: Cette méthode ne prend pas de médecin en paramètre, donc on vérifie tous les conflits
        // Pour un filtrage par médecin, utiliser validateTimeSlot qui utilise le médecin du rendez-vous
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
        int $perPage = 25,
        bool $futursSeulement = true
    ): array {
        // Construire les filtres
        $filters = [];

        // Filtre par défaut : futurs seulement (sauf si désactivé)
        if ($futursSeulement) {
            $aujourdhui = new \DateTime();
            // Utiliser la date/heure complète pour inclure tous les rendez-vous futurs
            $filters['startAt']['after'] = $aujourdhui->format('Y-m-d H:i:s');
        }

        if ($dateDebut) {
            $filters['startAt']['after'] = $dateDebut->format('Y-m-d');
        }

        if ($dateFin) {
            $filters['startAt']['before'] = $dateFin->format('Y-m-d');
        }

        if ($patient) {
            $filters['patient.id'] = $patient->getId();
        }

        if ($praticien) {
            $filters['medecin.nom'] = $praticien;
        }

        if ($statut) {
            $filters['statut'] = $statut->value;
        }

        // Filtrer par utilisateur connecté (uniquement pour les stagiaires)
        // Les formateurs et admins peuvent voir tous les rendez-vous
        $user = $this->security->getUser();
        if ($user instanceof User && $user->isStagiaire()) {
            $filters['createdBy.id'] = $user->getId();
        }

        $offset = ($page - 1) * $perPage;

        $rendezVous = $this->rendezVousRepository->search(
            '', // Query vide pour recherche par filtres
            $filters,
            $perPage,
            $offset
        );

        // Compter le total pour la pagination
        $total = $this->rendezVousRepository->countSearchResults('', $filters);

        return [$rendezVous, $total];
    }

    /**
     * Obtenir les rendez-vous passés (avant aujourd'hui)
     *
     * Cette méthode retourne tous les rendez-vous qui ont eu lieu avant aujourd'hui,
     * avec possibilité de filtrer par période, patient, praticien et statut.
     * Les rendez-vous sont triés par date décroissante (les plus récents en premier).
     *
     * @param \DateTimeInterface|null $dateDebut Date de début pour filtrer (optionnel)
     * @param \DateTimeInterface|null $dateFin Date de fin pour filtrer (optionnel)
     * @param Patient|null $patient Patient pour filtrer (optionnel)
     * @param string|null $praticien Nom du praticien pour filtrer (optionnel)
     * @param StatutRendezVous|null $statut Statut pour filtrer (optionnel)
     * @param int $page Numéro de page (défaut: 1)
     * @param int $perPage Nombre d'éléments par page (défaut: 25)
     *
     * @return array Tuple contenant [rendez_vous[], total_count]
     */
    public function getRendezVousPasses(
        ?\DateTimeInterface $dateDebut = null,
        ?\DateTimeInterface $dateFin = null,
        ?Patient $patient = null,
        ?string $praticien = null,
        ?StatutRendezVous $statut = null,
        int $page = 1,
        int $perPage = 25
    ): array {
        // Construire les filtres
        $filters = [];

        // Filtre par défaut : rendez-vous passés uniquement (start_at < NOW())
        $aujourdhui = new \DateTime();
        $filters['startAt']['before'] = $aujourdhui->format('Y-m-d H:i:s');

        // Si une date de fin est fournie, l'utiliser à la place de "aujourd'hui"
        if ($dateFin) {
            $filters['startAt']['before'] = $dateFin->format('Y-m-d') . ' 23:59:59';
        }

        // Si une date de début est fournie, l'ajouter comme filtre minimum
        if ($dateDebut) {
            $filters['startAt']['after'] = $dateDebut->format('Y-m-d') . ' 00:00:00';
        }

        if ($patient) {
            $filters['patient.id'] = $patient->getId();
        }

        if ($praticien) {
            $filters['medecin.nom'] = $praticien;
        }

        if ($statut) {
            $filters['statut'] = $statut->value;
        }

        // Filtrer par utilisateur connecté (uniquement pour les stagiaires)
        // Les formateurs et admins peuvent voir tous les rendez-vous passés
        $user = $this->security->getUser();
        if ($user instanceof User && $user->isStagiaire()) {
            $filters['createdBy.id'] = $user->getId();
        }

        $offset = ($page - 1) * $perPage;

        $rendezVous = $this->rendezVousRepository->search(
            '', // Query vide pour recherche par filtres
            $filters,
            $perPage,
            $offset
        );

        // Compter le total pour la pagination
        $total = $this->rendezVousRepository->countSearchResults('', $filters);

        return [$rendezVous, $total];
    }

    /**
     * Obtenir les rendez-vous futurs (après aujourd'hui)
     *
     * @param int $page Numéro de page pour la pagination (défaut: 1)
     * @param int $perPage Nombre d'éléments par page (défaut: 25)
     *
     * @return array Tuple contenant [rendez_vous[], total_count]
     */
    public function getRendezVousFuturs(int $page = 1, int $perPage = 25): array
    {
        $aujourdhui = new \DateTime();
        $aujourdhui->setTime(0, 0, 0); // Début de la journée

        return $this->searchRendezVous(
            $aujourdhui,
            null, // Pas de date de fin
            null, // Pas de patient spécifique
            null, // Pas de praticien spécifique
            null, // Pas de statut spécifique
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

        // Vérifier que les dates sont définies
        if (!$startAt || !$endAt) {
            throw new \InvalidArgumentException('Les dates de début et de fin doivent être définies');
        }

        // Vérifier que la date de fin est après la date de début
        if ($endAt <= $startAt) {
            throw new \InvalidArgumentException('La date de fin doit être après la date de début');
        }

        // Vérifier les heures d'ouverture
        if (!$this->isWorkingHours($startAt, $endAt)) {
            throw new \InvalidArgumentException('Le rendez-vous doit être dans les heures d\'ouverture (8h-18h, lun-ven)');
        }

        // Vérifier les conflits pour le patient (seulement si le patient est défini)
        $patient = $rendezVous->getPatient();
        if ($patient) {
            if ($patient->isDecede()) {
                throw new \InvalidArgumentException('Impossible de planifier un rendez-vous pour un patient décédé');
            }
            $patientConflicts = $this->rendezVousRepository->findConflictsForPatient(
                $patient,
                $startAt,
                $endAt,
                $excludeRendezVous
            );

            if (!empty($patientConflicts)) {
                throw new \InvalidArgumentException('Le patient a déjà un rendez-vous à cette heure');
            }
        }

        // Vérifier les conflits pour le praticien (médecin du rendez-vous)
        $medecin = $rendezVous->getMedecin();
        $practitionerConflicts = $this->rendezVousRepository->findConflictsForPractitioner(
            $medecin, // Filtrer par médecin spécifique pour éviter les conflits
            $startAt,
            $endAt,
            $excludeRendezVous
        );

        if (!empty($practitionerConflicts)) {
            $medecinName = $medecin ? $medecin->getPrenom() . ' ' . $medecin->getNom() : 'Le praticien';
            throw new \InvalidArgumentException(sprintf('%s a déjà un rendez-vous à cette heure', $medecinName));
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
                if ($patient->isDecede()) {
                    throw new \InvalidArgumentException('Impossible de planifier un rendez-vous pour un patient décédé');
                }
                $rendezVous->setPatient($patient);
            }
        } elseif (isset($data['patient']) && is_string($data['patient'])) {
            // Gérer l'IRI /api/patients/ID
            if (preg_match('/\/api\/patients\/(.+)/', $data['patient'], $matches)) {
                $patientId = $matches[1];
                $patient = $this->entityManager->getRepository(\App\Entity\Patient::class)->find($patientId);
                if ($patient) {
                    if ($patient->isDecede()) {
                        throw new \InvalidArgumentException('Impossible de planifier un rendez-vous pour un patient décédé');
                    }
                    $rendezVous->setPatient($patient);
                }
            }
        }

        if (isset($data['startAt']) || isset($data['start_at'])) {
            $startAt = $data['startAt'] ?? $data['start_at'];
            $rendezVous->setStartAt(new \DateTime($startAt));
        }

        if (isset($data['endAt']) || isset($data['end_at'])) {
            $endAt = $data['endAt'] ?? $data['end_at'];
            $rendezVous->setEndAt(new \DateTime($endAt));
        } else {
            // Tenter de dériver la durée depuis plusieurs clés connues
            $durationMinutes = null;
            if (isset($data['duree']) && is_numeric($data['duree'])) {
                $durationMinutes = (int) $data['duree'];
            } elseif (isset($data['duration']) && is_numeric($data['duration'])) {
                $durationMinutes = (int) $data['duration'];
            } elseif (isset($data['dureeMinutes']) && is_numeric($data['dureeMinutes'])) {
                $durationMinutes = (int) $data['dureeMinutes'];
            } elseif (isset($data['lengthMinutes']) && is_numeric($data['lengthMinutes'])) {
                $durationMinutes = (int) $data['lengthMinutes'];
            } elseif ((isset($data['startAt']) || isset($data['start_at'])) && (isset($data['endAt']) || isset($data['end_at']))) {
                // Les deux dates sont présentes en texte, calculer la durée si besoin
                try {
                    $startStr = $data['startAt'] ?? $data['start_at'];
                    $endStr = $data['endAt'] ?? $data['end_at'];
                    $start = new \DateTime($startStr);
                    $end = new \DateTime($endStr);
                    $diff = $start->diff($end);
                    $durationMinutes = ($diff->h * 60) + $diff->i;
                } catch (\Throwable $e) {
                    // Ignorer et laisser la suite gérer
                }
            }

            // Si on a un startAt mais pas d'endAt, appliquer la durée si trouvée, sinon fallback 30
            if ($rendezVous->getStartAt() && !$rendezVous->getEndAt()) {
                $minutes = $durationMinutes ?? 30; // fallback à 30
                $startAt = $rendezVous->getStartAt();
                $endAt = clone $startAt;
                $endAt->add(new \DateInterval('PT' . $minutes . 'M'));
                $rendezVous->setEndAt($endAt);
            }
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

        if (isset($data['notes'])) {
            $rendezVous->setNotes($data['notes']);
        }

        $medecinSet = false;
        if (isset($data['medecin_id'])) {
            $medecin = $this->entityManager->getRepository(Medecin::class)->find($data['medecin_id']);
            if (!$medecin && $data['medecin_id']) {
                throw new \InvalidArgumentException('Médecin introuvable');
            }
            if ($medecin) {
                $rendezVous->setMedecin($medecin);
                $medecinSet = true;
            }
        }

        if (!$medecinSet && !$rendezVous->getMedecin()) {
            [$resolvedMedecin, $medecinProvided] = $this->extractMedecinFromData($data);
            if ($medecinProvided) {
                if (!$resolvedMedecin) {
                    throw new \InvalidArgumentException('Médecin invalide ou introuvable');
                }
                $rendezVous->setMedecin($resolvedMedecin);
            }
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
        $startAt = $rendezVous->getStartAt();
        $endAt = $rendezVous->getEndAt();
        
        if (!$startAt || !$endAt) {
            return 0;
        }
        
        $diff = $startAt->diff($endAt);
        return ($diff->h * 60) + $diff->i;
    }

    private function extractMedecinFromData(array $data): array
    {
        $candidates = [
            $data['medecin_id'] ?? null,
            $data['medecinId'] ?? null,
            $data['medecin'] ?? null,
            $data['praticien_id'] ?? null,
            $data['praticienId'] ?? null,
            $data['praticien'] ?? null,
        ];

        $provided = false;
        foreach ($candidates as $candidate) {
            if ($candidate === null || $candidate === '') {
                continue;
            }

            $provided = true;
            $medecin = $this->resolveMedecinCandidate($candidate);
            if ($medecin) {
                return [$medecin, true];
            }
        }

        return [null, $provided];
    }

    private function resolveMedecinCandidate(mixed $candidate): ?Medecin
    {
        if ($candidate instanceof Medecin) {
            return $candidate;
        }

        if (is_object($candidate)) {
            $candidate = (array) $candidate;
        }

        if (is_array($candidate)) {
            foreach (['id', 'value', 'uuid', 'medecinId', 'medecin_id', '@id'] as $key) {
                if (isset($candidate[$key]) && $candidate[$key]) {
                    $medecin = $this->resolveMedecinCandidate($candidate[$key]);
                    if ($medecin) {
                        return $medecin;
                    }
                }
            }

            foreach ($candidate as $value) {
                if (is_string($value) && $value !== '') {
                    $medecin = $this->resolveMedecinCandidate($value);
                    if ($medecin) {
                        return $medecin;
                    }
                }
            }

            return null;
        }

        if (!is_string($candidate)) {
            return null;
        }

        $value = trim($candidate);
        if ($value === '') {
            return null;
        }

        if ($value[0] === '{' && ($decoded = json_decode($value, true)) && is_array($decoded)) {
            return $this->resolveMedecinCandidate($decoded);
        }

        if (preg_match('#/api/medecins/([0-9a-fA-F\-]{36})$#', $value, $matches)) {
            $value = $matches[1];
        }

        $repo = $this->entityManager->getRepository(Medecin::class);

        if (preg_match('/^[0-9a-fA-F\-]{36}$/', $value)) {
            return $repo->find($value);
        }

        $normalized = mb_strtolower($value);

        $qb = $repo->createQueryBuilder('m');
        $qb->where("LOWER(CONCAT(m.prenom, ' ', m.nom)) = :full")
            ->orWhere("LOWER(CONCAT(m.nom, ' ', m.prenom)) = :full")
            ->setParameter('full', $normalized)
            ->setMaxResults(1);
        $medecin = $qb->getQuery()->getOneOrNullResult();
        if ($medecin) {
            return $medecin;
        }

        $parts = preg_split('/\s+/', $normalized);
        if (count($parts) >= 2) {
            $first = array_shift($parts);
            $last = array_pop($parts);

            $qb = $repo->createQueryBuilder('m')
                ->where('LOWER(m.prenom) = :first AND LOWER(m.nom) = :last')
                ->setParameter('first', $first)
                ->setParameter('last', $last)
                ->setMaxResults(1);
            $medecin = $qb->getQuery()->getOneOrNullResult();
            if ($medecin) {
                return $medecin;
            }

            $qb = $repo->createQueryBuilder('m')
                ->where('LOWER(m.prenom) = :last AND LOWER(m.nom) = :first')
                ->setParameter('first', $first)
                ->setParameter('last', $last)
                ->setMaxResults(1);
            $medecin = $qb->getQuery()->getOneOrNullResult();
            if ($medecin) {
                return $medecin;
            }
        }

        $qb = $repo->createQueryBuilder('m')
            ->where('LOWER(m.nom) = :value OR LOWER(m.prenom) = :value')
            ->setParameter('value', $normalized)
            ->setMaxResults(1);

        return $qb->getQuery()->getOneOrNullResult();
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
