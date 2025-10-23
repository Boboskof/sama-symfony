<?php

namespace App\EventListener;

use App\Entity\Patient;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsEntityListener;
use Doctrine\ORM\Event\LifecycleEventArgs;
use Doctrine\ORM\Events;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * Subscriber pour forcer l'assignation automatique du createdBy lors de la création d'un patient
 * 
 * Ce subscriber s'assure que chaque patient créé est automatiquement assigné
 * à l'utilisateur connecté, sans que le frontend ait besoin d'envoyer ce champ.
 * 
 * @author Borys web5
 * @version 1.0
 */
#[AsEntityListener(event: Events::prePersist, entity: Patient::class)]
class PatientCreatorSubscriber
{
    public function __construct(
        private Security $security
    ) {}

    public function prePersist(Patient $patient): void
    {
        // Si createdBy n'est pas déjà défini, l'assigner automatiquement
        if (null === $patient->getCreatedBy()) {
            $user = $this->security->getUser();
            
            if ($user instanceof User) {
                $patient->setCreatedBy($user);
            }
        }
    }
}
