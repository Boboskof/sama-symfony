<?php

namespace App\Service;

use App\Entity\Couverture;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;

/**
 * Service métier pour le calcul et la mise à jour du statut des couvertures.
 *
 * Règles de calcul (résumé):
 * - Pas de date de début  => couverture considérée valide
 * - Date de début future  => non valide jusqu'à la date de début
 * - Pas de date de fin    => valide tant qu'elle a commencé
 * - Date de fin passée    => non valide
 *
 * Ce service fournit:
 * - Mise à jour globale (toutes les couvertures)
 * - Mise à jour unitaire
 * - Agrégats/états pour un patient
 */
class CouvertureStatusService
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private LoggerInterface $logger
    ) {
    }

    /**
     * Met à jour le statut de toutes les couvertures.
     *
     * @return array{total:int,updated:int,valid:int,expired:int,future:int,missing:int} Statistiques d'exécution
     */
    public function updateAllCouverturesStatus(): array
    {
        $today = new \DateTime();
        $couvertures = $this->entityManager->getRepository(Couverture::class)->findAll();

        $stats = [
            'total' => count($couvertures),
            'updated' => 0,
            'valid' => 0,
            'expired' => 0,
            'future' => 0,
            'missing' => 0
        ];

        foreach ($couvertures as $couverture) {
            $wasValid = $couverture->isValide();
            $newStatus = $this->calculateStatus($couverture, $today);

            if ($newStatus !== $wasValid) {
                $couverture->setValide($newStatus);
                $this->entityManager->persist($couverture);
                $stats['updated']++;

                $this->logger->info('Couverture mise à jour', [
                    'patient' => $couverture->getPatient()->getPrenom() . ' ' . $couverture->getPatient()->getNom(),
                    'mutuelle' => $couverture->getMutuelle()->getNom(),
                    'ancien_statut' => $wasValid ? 'VALIDE' : 'INVALIDE',
                    'nouveau_statut' => $newStatus ? 'VALIDE' : 'INVALIDE'
                ]);
            }

            // Compter les statuts
            if ($couverture->getDateFin() && $couverture->getDateFin() < $today) {
                $stats['expired']++;
            } elseif ($couverture->getDateDebut() && $couverture->getDateDebut() > $today) {
                $stats['future']++;
            } else {
                $stats['valid']++;
            }
        }

        $this->entityManager->flush();

        return $stats;
    }

    /**
     * Met à jour le statut d'une couverture spécifique.
     *
     * @param Couverture $couverture Couverture à recalculer
     * @return bool true si une mise à jour a eu lieu, false sinon
     */
    public function updateCouvertureStatus(Couverture $couverture): bool
    {
        $today = new \DateTime();
        $wasValid = $couverture->isValide();
        $newStatus = $this->calculateStatus($couverture, $today);

        if ($newStatus !== $wasValid) {
            $couverture->setValide($newStatus);
            $this->entityManager->persist($couverture);
            
            // IMPORTANT: Ne JAMAIS appeler flush() ici car:
            // 1. Ce service peut être appelé depuis CouvertureStatusListener (postPersist/postUpdate)
            //    qui est déjà dans une transaction Doctrine
            // 2. Appeler flush() dans un listener Doctrine peut créer des connexions supplémentaires
            //    ou laisser des transactions ouvertes ("idle in transaction")
            // 3. Doctrine gère automatiquement le flush à la fin de la transaction
            // 
            // Si on a besoin d'un flush immédiat (appel direct depuis un contrôleur),
            // il faut le faire dans le contrôleur, pas ici

            $this->logger->info('Couverture mise à jour', [
                'patient' => $couverture->getPatient()->getPrenom() . ' ' . $couverture->getPatient()->getNom(),
                'mutuelle' => $couverture->getMutuelle()->getNom(),
                'ancien_statut' => $wasValid ? 'VALIDE' : 'INVALIDE',
                'nouveau_statut' => $newStatus ? 'VALIDE' : 'INVALIDE'
            ]);

            return true;
        }

        return false;
    }

    /**
     * Indique si au moins une couverture du patient est actuellement valide.
     *
     * @param string $patientId Identifiant du patient (UUID)
     * @return bool true si au moins une couverture est valide
     */
    public function hasValidCouvertures(string $patientId): bool
    {
        $couvertures = $this->entityManager->getRepository(Couverture::class)
            ->findBy(['patient' => $patientId]);

        foreach ($couvertures as $couverture) {
            if ($couverture->isCurrentlyValid()) {
                return true;
            }
        }

        return false;
    }

    /**
     * Retourne un statut agrégé pour les couvertures d'un patient.
     *
     * Valeurs possibles: VALIDE | FUTURE | EXPIRÉE | MANQUANTE | INCONNUE
     *
     * @param string $patientId Identifiant du patient (UUID)
     * @return string Statut agrégé
     */
    public function getPatientCouvertureStatus(string $patientId): string
    {
        $couvertures = $this->entityManager->getRepository(Couverture::class)
            ->findBy(['patient' => $patientId]);

        if (empty($couvertures)) {
            return 'MANQUANTE';
        }

        $hasValid = false;
        $hasExpired = false;
        $hasFuture = false;

        foreach ($couvertures as $couverture) {
            // Mettre à jour le statut automatiquement
            $this->updateCouvertureStatus($couverture);

            if ($couverture->isCurrentlyValid()) {
                $hasValid = true;
            } elseif ($couverture->getDateFin() && $couverture->getDateFin() < new \DateTime()) {
                $hasExpired = true;
            } elseif ($couverture->getDateDebut() && $couverture->getDateDebut() > new \DateTime()) {
                $hasFuture = true;
            }
        }

        if ($hasValid) {
            return 'VALIDE';
        } elseif ($hasFuture) {
            return 'FUTURE';
        } elseif ($hasExpired) {
            return 'EXPIRÉE';
        }

        return 'INCONNUE';
    }

    /**
     * Règle de décision binaire de validité d'une couverture à une date donnée.
     *
     * @param Couverture $couverture
     * @param \DateTime $today Date de référence (souvent "maintenant")
     * @return bool true si valide, sinon false
     */
    private function calculateStatus(Couverture $couverture, \DateTime $today): bool
    {
        // Si pas de date de début, considérer comme valide
        if (!$couverture->getDateDebut()) {
            return true;
        }

        // Si pas encore commencée, invalide
        if ($couverture->getDateDebut() > $today) {
            return false;
        }

        // Si pas de date de fin, considérer comme valide
        if (!$couverture->getDateFin()) {
            return true;
        }

        // Si expirée, invalide
        if ($couverture->getDateFin() < $today) {
            return false;
        }

        // Sinon, valide
        return true;
    }
}
