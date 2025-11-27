<?php

namespace App\EventListener;

use App\Entity\Couverture;
use App\Service\CouvertureStatusService;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsEntityListener;
use Doctrine\ORM\Events;

#[AsEntityListener(event: Events::postPersist, method: 'postPersist', entity: Couverture::class)]
#[AsEntityListener(event: Events::postUpdate, method: 'postUpdate', entity: Couverture::class)]
class CouvertureStatusListener
{
    public function __construct(
        private CouvertureStatusService $couvertureStatusService
    ) {
    }

    public function postPersist(Couverture $couverture): void
    {
        $this->updateCouvertureStatus($couverture);
    }

    public function postUpdate(Couverture $couverture): void
    {
        $this->updateCouvertureStatus($couverture);
    }

    private function updateCouvertureStatus(Couverture $couverture): void
    {
        try {
            $this->couvertureStatusService->updateCouvertureStatus($couverture);
        } catch (\Exception $e) {
            // Log l'erreur mais ne pas faire échouer la transaction
            error_log('Erreur lors de la mise à jour du statut de la couverture: ' . $e->getMessage());
        }
    }
}
