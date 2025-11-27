<?php

namespace App\Service;

use App\Entity\Patient;
use App\Entity\Document;
use App\Enum\JustificatifRequis;
use App\Enum\TypeDocumentMedical;
use App\Repository\DocumentRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Service de gestion des justificatifs requis pour les dossiers patients
 */
class JustificatifService
{
    public function __construct(
        private DocumentRepository $documentRepository,
        private EntityManagerInterface $entityManager
    ) {
    }

    /**
     * Vérifie si un justificatif spécifique est présent pour un patient
     */
    public function hasJustificatif(Patient $patient, JustificatifRequis $justificatif): bool
    {
        return match($justificatif) {
            JustificatifRequis::CARTE_IDENTITE => $this->hasCarteIdentite($patient),
            JustificatifRequis::CARTE_VITALE => $this->hasCarteVitale($patient),
            JustificatifRequis::CONTACTS_URGENCE => $this->hasContactsUrgence($patient),
            JustificatifRequis::CARTE_MUTUELLE => $this->hasCarteMutuelle($patient),
        };
    }

    /**
     * Vérifie si la carte d'identité est présente
     */
    private function hasCarteIdentite(Patient $patient): bool
    {
        return $this->hasDocumentByType($patient, TypeDocumentMedical::CARTE_IDENTITE);
    }

    /**
     * Vérifie si la carte vitale est présente
     */
    private function hasCarteVitale(Patient $patient): bool
    {
        return $this->hasDocumentByType($patient, TypeDocumentMedical::CARTE_VITALE);
    }

    /**
     * Vérifie si le formulaire de contacts d'urgence est présent
     * Considère comme présent si :
     * - Un document de type CONTACTS_URGENCE existe, OU
     * - Les champs contactUrgenceNom et contactUrgenceTelephone sont remplis dans le patient
     */
    private function hasContactsUrgence(Patient $patient): bool
    {
        // Vérifier d'abord si un document existe
        if ($this->hasDocumentByType($patient, TypeDocumentMedical::CONTACTS_URGENCE)) {
            return true;
        }

        // Sinon, vérifier si les champs de contact d'urgence sont remplis dans le patient
        return !empty($patient->getContactUrgenceNom()) && !empty($patient->getContactUrgenceTelephone());
    }

    /**
     * Vérifie si la carte mutuelle est présente
     */
    private function hasCarteMutuelle(Patient $patient): bool
    {
        // Vérifier d'abord si un document de type CARTE_MUTUELLE existe
        if ($this->hasDocumentByType($patient, TypeDocumentMedical::CARTE_MUTUELLE)) {
            return true;
        }

        // Sinon, vérifier si le patient a une couverture mutuelle active
        // (la présence d'une couverture mutuelle active peut suffire)
        $couvertures = $patient->getCouvertures();
        
        foreach ($couvertures as $couverture) {
            // Vérifier si la couverture est valide et actuellement active
            if ($couverture->getMutuelle() && $couverture->isValide() && $couverture->isCurrentlyValid()) {
                return true;
            }
        }

        return false;
    }

    /**
     * Vérifie si un document d'un type spécifique existe pour un patient
     * Note: Le type est stocké comme string dans la base (peut être TypeDocument ou TypeDocumentMedical)
     */
    private function hasDocumentByType(Patient $patient, TypeDocumentMedical $type): bool
    {
        // Le type est stocké comme string dans la base, on compare directement avec la valeur string
        // Cela fonctionne même si l'entité Document utilise TypeDocument (enum simple)
        $documents = $this->documentRepository->createQueryBuilder('d')
            ->where('d.patient = :patient')
            ->setParameter('patient', $patient)
            ->andWhere('d.type = :type')
            ->setParameter('type', $type->value)
            ->setMaxResults(1)
            ->getQuery()
            ->getResult();

        return count($documents) > 0;
    }

    /**
     * Récupère le statut de tous les justificatifs pour un patient
     */
    public function getStatutJustificatifs(Patient $patient): array
    {
        $statut = [];
        foreach (JustificatifRequis::getAllRequired() as $justificatif) {
            $statut[] = [
                'type' => $justificatif->value,
                'label' => $justificatif->label(),
                'present' => $this->hasJustificatif($patient, $justificatif),
            ];
        }

        return $statut;
    }

    /**
     * Vérifie si le dossier patient est complet (tous les justificatifs présents)
     */
    public function isDossierComplet(Patient $patient): bool
    {
        foreach (JustificatifRequis::getAllRequired() as $justificatif) {
            if (!$this->hasJustificatif($patient, $justificatif)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Récupère la liste des justificatifs manquants
     */
    public function getJustificatifsManquants(Patient $patient): array
    {
        $manquants = [];

        foreach (JustificatifRequis::getAllRequired() as $justificatif) {
            if (!$this->hasJustificatif($patient, $justificatif)) {
                $manquants[] = [
                    'type' => $justificatif->value,
                    'label' => $justificatif->label(),
                ];
            }
        }

        return $manquants;
    }

    /**
     * Optimisation N+1 :
     * Calcule en une fois les statuts de justificatifs pour une liste de patients.
     *
     * @param Patient[] $patients
     *
     * @return array<string, array{statut: array<int, array{type: string, label: string, present: bool}>, manquants: array<int, array{type: string, label: string}>, isComplet: bool}>
     *              Clé = patientId (string)
     */
    public function computeJustificatifsForPatients(array $patients): array
    {
        if (empty($patients)) {
            return [];
        }

        // Indexer les patients par ID string
        $patientsById = [];
        foreach ($patients as $patient) {
            if ($patient instanceof Patient) {
                $patientsById[(string) $patient->getId()] = $patient;
            }
        }

        if (empty($patientsById)) {
            return [];
        }

        $allJustificatifs = JustificatifRequis::getAllRequired();

        // Mapper justificatifs -> types de documents médicaux concernés
        $typesRequis = [];
        foreach ($allJustificatifs as $justificatif) {
            $typeDoc = $this->getDocumentTypeForJustificatif($justificatif);
            if ($typeDoc instanceof TypeDocumentMedical) {
                $typesRequis[] = $typeDoc->value;
            }
        }
        $typesRequis = array_values(array_unique($typesRequis));

        // Précharger tous les documents nécessaires en une seule requête
        $documentsMap = [];
        if (!empty($typesRequis)) {
            $qb = $this->entityManager->createQueryBuilder();
            $qb->select('IDENTITY(d.patient) AS patientId', 'd.type AS type')
                ->from(Document::class, 'd')
                ->where('d.patient IN (:patients)')
                ->andWhere('d.type IN (:types)')
                ->setParameter('patients', array_values($patientsById))
                ->setParameter('types', $typesRequis);

            $rows = $qb->getQuery()->getArrayResult();

            foreach ($rows as $row) {
                $pid = (string) $row['patientId'];
                $type = (string) $row['type'];
                if (!isset($documentsMap[$pid])) {
                    $documentsMap[$pid] = [];
                }
                $documentsMap[$pid][$type] = true;
            }
        }

        // Construire les statuts / manquants / isComplet en mémoire
        $result = [];

        foreach ($patientsById as $patientId => $patient) {
            $statutList = [];
            $manquants = [];
            $isComplet = true;

            $docsForPatient = $documentsMap[$patientId] ?? [];

            foreach ($allJustificatifs as $justificatif) {
                $present = $this->isJustificatifPresentWithPreloaded($patient, $justificatif, $docsForPatient);

                $statutList[] = [
                    'type' => $justificatif->value,
                    'label' => $justificatif->label(),
                    'present' => $present,
                ];

                if (!$present) {
                    $manquants[] = [
                        'type' => $justificatif->value,
                        'label' => $justificatif->label(),
                    ];
                    $isComplet = false;
                }
            }

            $result[$patientId] = [
                'statut' => $statutList,
                'manquants' => $manquants,
                'isComplet' => $isComplet,
            ];
        }

        return $result;
    }

    /**
     * Construit, pour une liste de patients, la charge utile "patients incomplets"
     * utilisée par les contrôleurs (dashboard stagiaire, endpoint justificatifs).
     *
     * Cette méthode exploite computeJustificatifsForPatients() pour rester batchée.
     *
     * @param Patient[] $patients
     *
     * @return array<int, array<string, mixed>>
     */
    public function buildPatientsIncompletsPayload(array $patients): array
    {
        if (empty($patients)) {
            return [];
        }

        $justificatifsByPatient = $this->computeJustificatifsForPatients($patients);
        $patientsIncomplets = [];

        foreach ($patients as $patient) {
            if (!$patient instanceof Patient) {
                continue;
            }

            $pid = (string) $patient->getId();
            $info = $justificatifsByPatient[$pid] ?? null;

            if ($info && !$info['isComplet']) {
                $manquants = $info['manquants'];
                $statut = $info['statut'];

                $patientsIncomplets[] = [
                    'id' => $pid,
                    'nom' => $patient->getNom(),
                    'prenom' => $patient->getPrenom(),
                    'genre' => $patient->getGenre()->value,
                    'email' => $patient->getEmail(),
                    'telephone' => $patient->getTelephone(),
                    'dateNaissance' => $patient->getDateNaissance()?->format('Y-m-d'),
                    'createdAt' => $patient->getCreatedAt()->format('Y-m-d H:i:s'),
                    'dossierComplet' => false,
                    'justificatifsManquants' => $manquants,
                    'statutJustificatifs' => $statut,
                    'totalManquants' => count($manquants),
                ];
            }
        }

        return $patientsIncomplets;
    }

    /**
     * Map un justificatif requis vers le type de document médical correspondant (si applicable).
     */
    private function getDocumentTypeForJustificatif(JustificatifRequis $justificatif): ?TypeDocumentMedical
    {
        return match ($justificatif) {
            JustificatifRequis::CARTE_IDENTITE => TypeDocumentMedical::CARTE_IDENTITE,
            JustificatifRequis::CARTE_VITALE => TypeDocumentMedical::CARTE_VITALE,
            JustificatifRequis::CONTACTS_URGENCE => TypeDocumentMedical::CONTACTS_URGENCE,
            JustificatifRequis::CARTE_MUTUELLE => TypeDocumentMedical::CARTE_MUTUELLE,
        };
    }

    /**
     * Variante de hasJustificatif() qui utilise les documents préchargés en mémoire pour éviter les N+1.
     *
     * @param array<string,bool> $documentsByType Clé = type de document (string), valeur = présent ou non
     */
    private function isJustificatifPresentWithPreloaded(Patient $patient, JustificatifRequis $justificatif, array $documentsByType): bool
    {
        return match ($justificatif) {
            JustificatifRequis::CARTE_IDENTITE => isset($documentsByType[TypeDocumentMedical::CARTE_IDENTITE->value]),
            JustificatifRequis::CARTE_VITALE => isset($documentsByType[TypeDocumentMedical::CARTE_VITALE->value]),
            JustificatifRequis::CONTACTS_URGENCE => (
                isset($documentsByType[TypeDocumentMedical::CONTACTS_URGENCE->value])
                || (!empty($patient->getContactUrgenceNom()) && !empty($patient->getContactUrgenceTelephone()))
            ),
            JustificatifRequis::CARTE_MUTUELLE => (
                isset($documentsByType[TypeDocumentMedical::CARTE_MUTUELLE->value])
                || $this->hasActiveMutuelleCoverage($patient)
            ),
        };
    }

    /**
     * Vérifie en mémoire si le patient dispose d'une couverture mutuelle active.
     */
    private function hasActiveMutuelleCoverage(Patient $patient): bool
    {
        $couvertures = $patient->getCouvertures();

        foreach ($couvertures as $couverture) {
            if ($couverture->getMutuelle() && $couverture->isValide() && $couverture->isCurrentlyValid()) {
                return true;
            }
        }

        return false;
    }
}

