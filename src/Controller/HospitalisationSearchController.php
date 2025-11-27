<?php

namespace App\Controller;

use App\Entity\Hospitalisation;
use App\Entity\User;
use App\Enum\StatutHospitalisation;
use App\Repository\HospitalisationRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;

/**
 * Contrôleur de recherche pour les hospitalisations (collection)
 * Accepte: patient_id, status, date_from, date_to
 * Retourne une collection d'entités Hospitalisation (normalisées par API Platform)
 */
class HospitalisationSearchController extends AbstractController
{
    public function __construct(
        private HospitalisationRepository $repository,
        private Security $security
    ) {
    }

    public function __invoke(Request $request): iterable
    {
        $patientId = $request->query->get('patient_id');
        $status = $request->query->get('status');
        $dateFrom = $request->query->get('date_from');
        $dateTo = $request->query->get('date_to');

        $statutEnum = null;
        if (is_string($status) && $status !== '') {
            try {
                $statutEnum = StatutHospitalisation::from($status);
            } catch (\ValueError) {
                $statutEnum = null;
            }
        }

        $from = $dateFrom ? new \DateTime($dateFrom) : null;
        $to = $dateTo ? new \DateTime($dateTo) : null;

        // Récupérer l'utilisateur connecté pour filtrer si c'est un stagiaire
        $currentUser = $this->security->getUser();
        $userId = null;
        if ($currentUser instanceof User && $currentUser->isStagiaire()) {
            $userId = (string) $currentUser->getId();
        }

        return $this->repository->search($patientId, $statutEnum, $from, $to, $userId);
    }
}


















