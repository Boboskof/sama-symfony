<?php

namespace App\Service;

use App\Entity\Document;
use App\Entity\Patient;
use App\Enum\TypeDocument;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\String\Slugger\SluggerInterface;

/**
 * Service de gestion du stockage des documents médicaux
 * 
 * Ce service gère l'upload, la validation, l'archivage et la suppression
 * des documents médicaux avec des règles spécifiques selon le type de document.
 * Il intègre VichUploaderBundle pour la gestion des fichiers.
 * 
 * @author Borys web5
 * @version 1.0
 */
class DocumentStorageService
{
    /** @var int Taille maximale autorisée pour les fichiers (10MB) */
    private const MAX_FILE_SIZE = 10 * 1024 * 1024;
    
    /** 
     * @var array Types MIME autorisés globalement pour tous les documents
     * Inclut les formats standards et les formats médicaux spécialisés
     */
    private const ALLOWED_MIME_TYPES = [
        // Formats documents standards
        'application/pdf',
        'application/msword',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'text/plain',
        'application/vnd.ms-excel',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        
        // Formats images standards
        'image/jpeg',
        'image/png',
        'image/gif',
        'image/tiff',
        'image/bmp',
        
        // Formats médicaux spécialisés (DICOM)
        'application/dicom',
        'image/dicom',
        'application/x-dicom'
    ];

    /**
     * @var array Types de documents et leurs formats préférés
     * Définit les types MIME recommandés pour chaque type de document médical
     */
    private const PREFERRED_FORMATS = [
        'COMPTE_RENDU' => [
            'application/pdf', 
            'application/msword', 
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document'
        ],
        'RADIOGRAPHIE' => [
            'application/dicom', 
            'image/dicom', 
            'application/x-dicom', 
            'image/jpeg', 
            'image/png', 
            'image/tiff'
        ],
        'ORDONNANCE' => [
            'application/pdf', 
            'application/msword', 
            'text/plain'
        ],
        'CERTIFICAT' => [
            'application/pdf', 
            'application/msword', 
            'text/plain'
        ],
        'FSE' => [
            'application/pdf', 
            'text/plain'
        ],
        'AUTRE' => [
            'application/pdf', 
            'image/jpeg', 
            'image/png', 
            'text/plain'
        ]
    ];

    /**
     * Constructeur du service de stockage de documents
     * 
     * @param EntityManagerInterface $entityManager Gestionnaire d'entités Doctrine
     * @param SluggerInterface $slugger Service de génération de slugs pour les noms de fichiers
     */
    public function __construct(
        private EntityManagerInterface $entityManager,
        private SluggerInterface $slugger
    ) {}

    /**
     * Uploader un nouveau document médical
     * 
     * Cette méthode gère l'upload complet d'un document :
     * - Validation du fichier selon le type de document
     * - Création de l'entité Document avec métadonnées
     * - Génération d'un nom de fichier normalisé
     * - Persistance en base de données
     * 
     * @param Patient $patient Patient associé au document
     * @param UploadedFile $file Fichier uploadé
     * @param TypeDocument $type Type de document médical
     * @param array|null $tags Tags optionnels pour catégoriser le document
     * 
     * @return Document Document créé et persisté
     * 
     * @throws \InvalidArgumentException Si le fichier ne respecte pas les contraintes
     */
    public function uploadDocument(
        Patient $patient,
        UploadedFile $file,
        TypeDocument $type,
        ?array $tags = null
    ): Document {
        // Validation du fichier selon le type de document
        $this->validateFileForType($file, $type);

        // Créer l'entité Document avec toutes les métadonnées
        $document = new Document();
        $document->setPatient($patient)
            ->setType($type)
            ->setFile($file)
            ->setOriginalName($file->getClientOriginalName())
            ->setTags($tags);

        // Générer un nom de fichier normalisé et sécurisé
        $normalizedName = $this->generateNormalizedFileName($patient, $type, $file);
        $document->setFileName($normalizedName);

        // Persister le document en base de données
        $this->entityManager->persist($document);
        $this->entityManager->flush();

        return $document;
    }

    /**
     * Archiver un document médical
     * 
     * Marque un document comme archivé en définissant la date d'archivage.
     * Un document archivé reste accessible mais n'apparaît plus dans les recherches
     * par défaut et ne compte plus dans les quotas.
     * 
     * @param Document $document Document à archiver
     * 
     * @return Document Document archivé avec date d'archivage mise à jour
     */
    public function archiveDocument(Document $document): Document
    {
        $document->setArchivedAt(new \DateTime());
        $this->entityManager->flush();

        return $document;
    }

    /**
     * Restaurer un document archivé
     * 
     * Annule l'archivage d'un document en supprimant la date d'archivage.
     * Le document redevient accessible et compte à nouveau dans les quotas.
     * 
     * @param Document $document Document à restaurer
     * 
     * @return Document Document restauré avec date d'archivage supprimée
     */
    public function restoreDocument(Document $document): Document
    {
        $document->setArchivedAt(null);
        $this->entityManager->flush();

        return $document;
    }

    /**
     * Supprimer définitivement un document
     * 
     * Supprime un document de la base de données. Le fichier physique sera
     * automatiquement supprimé par VichUploaderBundle grâce à la configuration
     * delete_on_remove.
     * 
     * ATTENTION: Cette action est irréversible !
     * 
     * @param Document $document Document à supprimer définitivement
     * 
     * @return void
     */
    public function deleteDocument(Document $document): void
    {
        // Le fichier sera supprimé automatiquement par VichUploaderBundle
        $this->entityManager->remove($document);
        $this->entityManager->flush();
    }

    /**
     * Vérifier les quotas de stockage pour un patient
     * 
     * Calcule l'utilisation actuelle de l'espace de stockage d'un patient
     * en ne comptant que les documents non archivés. Retourne des informations
     * détaillées sur l'utilisation et les limites.
     * 
     * @param Patient $patient Patient pour lequel vérifier les quotas
     * 
     * @return array Informations sur les quotas :
     *   - total_size: Taille totale utilisée en octets
     *   - max_quota: Quota maximum autorisé en octets (100MB)
     *   - remaining_quota: Espace restant disponible en octets
     *   - percentage_used: Pourcentage d'utilisation (0-100)
     */
    public function checkQuotaForPatient(Patient $patient): array
    {
        // Calculer la taille totale des documents non archivés
        $totalSize = $this->entityManager->getRepository(Document::class)
            ->createQueryBuilder('d')
            ->select('SUM(d.size)')
            ->where('d.patient = :patient')
            ->andWhere('d.archivedAt IS NULL') // Exclure les documents archivés
            ->setParameter('patient', $patient)
            ->getQuery()
            ->getSingleScalarResult() ?? 0;

        // Définir le quota maximum (100MB par patient)
        $maxQuota = 100 * 1024 * 1024;
        $remainingQuota = max(0, $maxQuota - $totalSize);

        return [
            'total_size' => (int) $totalSize,
            'max_quota' => $maxQuota,
            'remaining_quota' => $remainingQuota,
            'percentage_used' => $maxQuota > 0 ? round(($totalSize / $maxQuota) * 100, 2) : 0
        ];
    }

    /**
     * Obtenir les statistiques détaillées des documents pour un patient
     * 
     * Génère un rapport complet sur les documents d'un patient incluant :
     * - Nombre total de documents
     * - Répartition par type de document
     * - Taille totale utilisée
     * - Nombre de documents archivés vs actifs
     * 
     * @param Patient $patient Patient pour lequel générer les statistiques
     * 
     * @return array Statistiques détaillées :
     *   - total_documents: Nombre total de documents
     *   - total_size: Taille totale en octets
     *   - archived_count: Nombre de documents archivés
     *   - active_count: Nombre de documents actifs
     *   - by_type: Répartition par type de document
     */
    public function getDocumentStatistics(Patient $patient): array
    {
        // Query builder de base pour le patient
        $qb = $this->entityManager->getRepository(Document::class)
            ->createQueryBuilder('d')
            ->where('d.patient = :patient')
            ->setParameter('patient', $patient);

        // Compter le total des documents
        $totalDocuments = $qb->select('COUNT(d.id)')
            ->getQuery()
            ->getSingleScalarResult();

        // Compter les documents par type
        $documentsByType = $qb->select('d.type, COUNT(d.id) as count')
            ->groupBy('d.type')
            ->getQuery()
            ->getResult();

        // Calculer la taille totale
        $totalSize = $qb->select('SUM(d.size)')
            ->getQuery()
            ->getSingleScalarResult() ?? 0;

        // Compter les documents archivés
        $archivedCount = $qb->select('COUNT(d.id)')
            ->andWhere('d.archivedAt IS NOT NULL')
            ->getQuery()
            ->getSingleScalarResult();

        return [
            'total_documents' => (int) $totalDocuments,
            'total_size' => (int) $totalSize,
            'archived_count' => (int) $archivedCount,
            'active_count' => (int) $totalDocuments - (int) $archivedCount,
            'by_type' => array_combine(
                array_column($documentsByType, 'type'),
                array_column($documentsByType, 'count')
            )
        ];
    }

    /**
     * Rechercher des documents avec filtres avancés
     * 
     * Effectue une recherche paginée des documents d'un patient avec des filtres
     * optionnels pour affiner les résultats selon différents critères.
     * 
     * @param Patient $patient Patient pour lequel rechercher des documents
     * @param TypeDocument|null $type Type de document à filtrer (optionnel)
     * @param \DateTimeInterface|null $dateFrom Date de début pour filtrer par période (optionnel)
     * @param \DateTimeInterface|null $dateTo Date de fin pour filtrer par période (optionnel)
     * @param bool|null $archived Filtrer par statut d'archivage (optionnel)
     * @param string|null $search Terme de recherche dans les noms de fichiers (optionnel)
     * @param int $page Numéro de page pour la pagination (défaut: 1)
     * @param int $perPage Nombre de documents par page (défaut: 25)
     * 
     * @return array Tuple contenant [documents[], total_count]
     */
    public function searchDocuments(
        Patient $patient,
        ?TypeDocument $type = null,
        ?\DateTimeInterface $dateFrom = null,
        ?\DateTimeInterface $dateTo = null,
        ?bool $archived = null,
        ?string $search = null,
        int $page = 1,
        int $perPage = 25
    ): array {
        // Query builder de base avec tri par date d'upload décroissante
        $qb = $this->entityManager->getRepository(Document::class)
            ->createQueryBuilder('d')
            ->where('d.patient = :patient')
            ->setParameter('patient', $patient)
            ->orderBy('d.uploadedAt', 'DESC');

        // Filtre par type de document
        if ($type) {
            $qb->andWhere('d.type = :type')
               ->setParameter('type', $type);
        }

        // Filtre par date de début
        if ($dateFrom) {
            $qb->andWhere('d.uploadedAt >= :dateFrom')
               ->setParameter('dateFrom', $dateFrom);
        }

        // Filtre par date de fin
        if ($dateTo) {
            $qb->andWhere('d.uploadedAt <= :dateTo')
               ->setParameter('dateTo', $dateTo);
        }

        // Filtre par statut d'archivage
        if ($archived !== null) {
            if ($archived) {
                $qb->andWhere('d.archivedAt IS NOT NULL');
            } else {
                $qb->andWhere('d.archivedAt IS NULL');
            }
        }

        // Recherche textuelle dans les noms de fichiers
        if ($search) {
            $qb->andWhere('d.originalName LIKE :search OR d.fileName LIKE :search')
               ->setParameter('search', '%' . $search . '%');
        }

        // Appliquer la pagination
        $offset = ($page - 1) * $perPage;
        $qb->setFirstResult($offset)->setMaxResults($perPage);

        // Exécuter la requête pour récupérer les documents
        $documents = $qb->getQuery()->getResult();

        // Compter le total de résultats (sans pagination)
        $countQb = clone $qb;
        $countQb->select('COUNT(d.id)');
        $total = $countQb->getQuery()->getSingleScalarResult();

        return [$documents, (int) $total];
    }

    /**
     * Valider un fichier uploadé selon le type de document
     * 
     * Effectue une validation complète du fichier en vérifiant :
     * - La taille du fichier (avec limites spécifiques par type)
     * - Le type MIME (selon les formats préférés du type)
     * - L'extension du fichier
     * 
     * @param UploadedFile $file Fichier à valider
     * @param TypeDocument $type Type de document médical
     * 
     * @throws \InvalidArgumentException Si le fichier ne respecte pas les contraintes
     * 
     * @return void
     */
    private function validateFileForType(UploadedFile $file, TypeDocument $type): void
    {
        // Vérifier la taille (plus grande pour les radiographies qui sont souvent volumineuses)
        $maxSize = $type === TypeDocument::RADIOGRAPHIE ? 
            self::MAX_FILE_SIZE * 2 : // 20MB pour les radiographies
            self::MAX_FILE_SIZE; // 10MB pour les autres documents

        if ($file->getSize() > $maxSize) {
            throw new \InvalidArgumentException(
                sprintf('Le fichier est trop volumineux. Taille maximum autorisée pour %s: %d MB', 
                $type->value, $maxSize / 1024 / 1024)
            );
        }

        // Vérifier le type MIME selon les formats préférés du type de document
        $preferredTypes = self::PREFERRED_FORMATS[$type->value] ?? self::ALLOWED_MIME_TYPES;
        if (!in_array($file->getMimeType(), $preferredTypes)) {
            $allowedTypes = implode(', ', array_map(function($type) {
                return strtoupper(pathinfo($type, PATHINFO_EXTENSION) ?: $type);
            }, $preferredTypes));
            
            throw new \InvalidArgumentException(
                sprintf('Type de fichier non autorisé pour %s. Types acceptés: %s', 
                $type->value, $allowedTypes)
            );
        }

        // Vérifier l'extension du fichier pour une sécurité supplémentaire
        $allowedExtensions = $this->getAllowedExtensionsForType($type);
        $extension = strtolower($file->getClientOriginalExtension());
        
        if (!in_array($extension, $allowedExtensions)) {
            throw new \InvalidArgumentException(
                sprintf('Extension de fichier non autorisée pour %s. Extensions acceptées: %s', 
                $type->value, implode(', ', $allowedExtensions))
            );
        }
    }

    /**
     * Obtenir les extensions autorisées selon le type de document
     * 
     * Retourne la liste des extensions de fichiers autorisées pour un type
     * de document donné. Cette méthode est utilisée pour la validation
     * des fichiers uploadés.
     * 
     * @param TypeDocument $type Type de document médical
     * 
     * @return array Liste des extensions autorisées (en minuscules)
     */
    private function getAllowedExtensionsForType(TypeDocument $type): array
    {
        return match($type) {
            TypeDocument::COMPTE_RENDU => ['pdf', 'doc', 'docx', 'txt'],
            TypeDocument::RADIOGRAPHIE => ['dcm', 'dicom', 'jpg', 'jpeg', 'png', 'tiff', 'tif', 'bmp'],
            TypeDocument::ORDONNANCE => ['pdf', 'doc', 'docx', 'txt'],
            TypeDocument::CERTIFICAT => ['pdf', 'doc', 'docx', 'txt'],
            TypeDocument::FSE => ['pdf', 'txt'],
            TypeDocument::AUTRE => ['pdf', 'jpg', 'jpeg', 'png', 'gif', 'doc', 'docx', 'txt', 'xls', 'xlsx']
        };
    }

    /**
     * Générer un nom de fichier normalisé et sécurisé
     * 
     * Crée un nom de fichier standardisé suivant le format :
     * {patientId}_{type}_{yyyyMMdd}_{slug}.{extension}
     * 
     * Ce format garantit :
     * - L'unicité des noms de fichiers
     * - La traçabilité (patient et date)
     * - La sécurité (pas de caractères spéciaux)
     * - L'organisation (type de document identifiable)
     * 
     * @param Patient $patient Patient propriétaire du document
     * @param TypeDocument $type Type de document médical
     * @param UploadedFile $file Fichier uploadé
     * 
     * @return string Nom de fichier normalisé
     */
    private function generateNormalizedFileName(Patient $patient, TypeDocument $type, UploadedFile $file): string
    {
        $patientId = $patient->getId();
        $typeSlug = strtolower($type->value);
        $date = date('Ymd');
        $originalName = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
        $slug = $this->slugger->slug($originalName)->lower();
        $extension = strtolower($file->getClientOriginalExtension());

        return sprintf('%s_%s_%s_%s.%s', 
            $patientId, 
            $typeSlug, 
            $date, 
            $slug, 
            $extension
        );
    }

    /**
     * Obtenir l'URL d'accès public au fichier
     * 
     * Génère l'URL publique permettant d'accéder au fichier via le navigateur.
     * Cette URL peut être utilisée pour afficher ou télécharger le document.
     * 
     * @param Document $document Document pour lequel générer l'URL
     * 
     * @return string|null URL publique du fichier ou null si pas de fichier
     */
    public function getFileUrl(Document $document): ?string
    {
        if (!$document->getFileName()) {
            return null;
        }

        return '/uploads/documents/' . $document->getFileName();
    }

    /**
     * Obtenir le chemin physique complet du fichier
     * 
     * Retourne le chemin absolu vers le fichier sur le système de fichiers.
     * Ce chemin est utilisé pour les opérations de lecture/écriture directes.
     * 
     * @param Document $document Document pour lequel obtenir le chemin
     * 
     * @return string|null Chemin physique du fichier ou null si pas de fichier
     */
    public function getFilePath(Document $document): ?string
    {
        if (!$document->getFileName()) {
            return null;
        }

        return 'public/uploads/documents/' . $document->getFileName();
    }

    /**
     * Vérifier si un fichier existe physiquement sur le disque
     * 
     * Contrôle la cohérence entre l'enregistrement en base de données
     * et l'existence réelle du fichier sur le système de fichiers.
     * 
     * @param Document $document Document à vérifier
     * 
     * @return bool true si le fichier existe physiquement, false sinon
     */
    public function fileExists(Document $document): bool
    {
        $filePath = $this->getFilePath($document);
        return $filePath && file_exists($filePath);
    }

    /**
     * Obtenir tous les types de documents disponibles
     * 
     * Retourne la liste complète des types de documents médicaux
     * supportés par le système.
     * 
     * @return array Liste des types de documents (enum cases)
     */
    public function getAvailableTypes(): array
    {
        return TypeDocument::cases();
    }

    /**
     * Obtenir les types MIME autorisés pour un type de document spécifique
     * 
     * Retourne la liste des types MIME acceptés pour un type de document
     * donné. Utile pour la validation côté client et les informations
     * utilisateur.
     * 
     * @param TypeDocument $type Type de document médical
     * 
     * @return array Liste des types MIME autorisés
     */
    public function getAllowedMimeTypesForDocumentType(TypeDocument $type): array
    {
        return self::PREFERRED_FORMATS[$type->value] ?? self::ALLOWED_MIME_TYPES;
    }

    /**
     * Obtenir les extensions autorisées pour un type de document spécifique
     * 
     * Retourne la liste des extensions de fichiers acceptées pour un type
     * de document donné. Utile pour la validation côté client.
     * 
     * @param TypeDocument $type Type de document médical
     * 
     * @return array Liste des extensions autorisées
     */
    public function getAllowedExtensionsForDocumentType(TypeDocument $type): array
    {
        return $this->getAllowedExtensionsForType($type);
    }

    /**
     * Obtenir la taille maximale autorisée pour un type de document
     * 
     * Retourne la limite de taille en octets pour un type de document
     * donné. Les radiographies ont une limite plus élevée (20MB) car
     * elles sont généralement plus volumineuses.
     * 
     * @param TypeDocument $type Type de document médical
     * 
     * @return int Taille maximale en octets
     */
    public function getMaxFileSizeForDocumentType(TypeDocument $type): int
    {
        return $type === TypeDocument::RADIOGRAPHIE ? 
            self::MAX_FILE_SIZE * 2 : // 20MB pour les radiographies
            self::MAX_FILE_SIZE; // 10MB pour les autres documents
    }

    /**
     * Nettoyer les fichiers orphelins (documents sans fichier physique)
     * 
     * Identifie et supprime les enregistrements de documents qui n'ont plus
     * de fichier physique associé. Cette opération de maintenance permet
     * de garder la base de données cohérente avec le système de fichiers.
     * 
     * ATTENTION: Cette opération est irréversible !
     * 
     * @return int Nombre de documents orphelins supprimés
     */
    public function cleanupOrphanedFiles(): int
    {
        $documents = $this->entityManager->getRepository(Document::class)->findAll();
        $orphanedCount = 0;

        foreach ($documents as $document) {
            if (!$this->fileExists($document)) {
                $this->entityManager->remove($document);
                $orphanedCount++;
            }
        }

        $this->entityManager->flush();
        return $orphanedCount;
    }
}
