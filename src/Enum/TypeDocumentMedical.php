<?php

namespace App\Enum;

/**
 * Enum des types de documents médicaux complets
 *
 * Cette enum contient tous les types de documents médicaux
 * avec leurs formats de fichiers spécifiques et leurs contraintes.
 */
enum TypeDocumentMedical: string
{
    // === DOCUMENTS DE PRESCRIPTION ===
    case ORDONNANCE = 'ORDONNANCE';
    case PRESCRIPTION_EXAMEN = 'PRESCRIPTION_EXAMEN';

    // === DOCUMENTS D'IMAGERIE MÉDICALE ===
    case RADIOGRAPHIE = 'RADIOGRAPHIE';
    case ECHOGRAPHIE = 'ECHOGRAPHIE';
    case ENDOSCOPIE = 'ENDOSCOPIE';
    case DERMATOSCOPIE = 'DERMATOSCOPIE';

    // === RÉSULTATS D'EXAMENS ===
    case ANALYSES_BIOLOGIQUES = 'ANALYSES_BIOLOGIQUES';
    case ANALYSES_ANATOMOPATHOLOGIQUES = 'ANALYSES_ANATOMOPATHOLOGIQUES';
    case ELECTROCARDIOGRAMME = 'ELECTROCARDIOGRAMME';
    case SPIROMETRIE = 'SPIROMETRIE';

    // === COMPTES-RENDUS MÉDICAUX ===
    case COMPTE_RENDU_CONSULTATION = 'COMPTE_RENDU_CONSULTATION';
    case COMPTE_RENDU_HOSPITALISATION = 'COMPTE_RENDU_HOSPITALISATION';
    case COMPTE_RENDU_OPERATOIRE = 'COMPTE_RENDU_OPERATOIRE';
    case COMPTE_RENDU_URGENCE = 'COMPTE_RENDU_URGENCE';

    // === CERTIFICATS ET ATTESTATIONS ===
    case CERTIFICAT_MEDICAL = 'CERTIFICAT_MEDICAL';
    case CERTIFICAT_DE_DECES = 'CERTIFICAT_DE_DECES';
    case ATTESTATION_MALADIE = 'ATTESTATION_MALADIE';

    // === DOCUMENTS ADMINISTRATIFS ===
    case FSE = 'FSE';
    case FACTURE_MEDICALE = 'FACTURE_MEDICALE';
    case CONVENTION_MEDICALE = 'CONVENTION_MEDICALE';
    case CARTE_IDENTITE = 'CARTE_IDENTITE';
    case CARTE_VITALE = 'CARTE_VITALE';
    case CARTE_MUTUELLE = 'CARTE_MUTUELLE';
    case CONTACTS_URGENCE = 'CONTACTS_URGENCE';

    // === DOCUMENTS DE SUIVI ===
    case DOSSIER_MEDICAL = 'DOSSIER_MEDICAL';
    case PLAN_DE_SOINS = 'PLAN_DE_SOINS';
    case SUIVI_THERAPEUTIQUE = 'SUIVI_THERAPEUTIQUE';

    // === DOCUMENTS SPÉCIALISÉS ===
    case PSYCHOLOGIE = 'PSYCHOLOGIE';
    case KINESITHERAPIE = 'KINESITHERAPIE';
    case DIETETIQUE = 'DIETETIQUE';

    // === DOCUMENTS D'URGENCE ===
    case FICHE_DE_LIAISON = 'FICHE_DE_LIAISON';
    case PROTOCOLE_URGENCE = 'PROTOCOLE_URGENCE';

    // === DOCUMENTS DE RECHERCHE ===
    case ETUDE_CLINIQUE = 'ETUDE_CLINIQUE';
    case PUBLICATION_MEDICALE = 'PUBLICATION_MEDICALE';

    // === AUTRE ===
    case AUTRE = 'AUTRE';

    /**
     * Obtenir le label français du type de document
     */
    public function getLabel(): string
    {
        return match($this) {
            // Documents de prescription
            self::ORDONNANCE => 'Ordonnance',
            self::PRESCRIPTION_EXAMEN => 'Prescription d\'examen',

            // Documents d'imagerie médicale
            self::RADIOGRAPHIE => 'Radiographie',
            self::ECHOGRAPHIE => 'Échographie',
            self::ENDOSCOPIE => 'Endoscopie',
            self::DERMATOSCOPIE => 'Dermatoscopie',

            // Résultats d'examens
            self::ANALYSES_BIOLOGIQUES => 'Analyses biologiques',
            self::ANALYSES_ANATOMOPATHOLOGIQUES => 'Analyses anatomopathologiques',
            self::ELECTROCARDIOGRAMME => 'Électrocardiogramme',
            self::SPIROMETRIE => 'Spirométrie',

            // Comptes-rendus médicaux
            self::COMPTE_RENDU_CONSULTATION => 'Compte-rendu de consultation',
            self::COMPTE_RENDU_HOSPITALISATION => 'Compte-rendu d\'hospitalisation',
            self::COMPTE_RENDU_OPERATOIRE => 'Compte-rendu opératoire',
            self::COMPTE_RENDU_URGENCE => 'Compte-rendu d\'urgence',

            // Certificats et attestations
            self::CERTIFICAT_MEDICAL => 'Certificat médical',
            self::CERTIFICAT_DE_DECES => 'Certificat de décès',
            self::ATTESTATION_MALADIE => 'Attestation de maladie',

            // Documents administratifs
            self::FSE => 'Feuille de soins électronique',
            self::FACTURE_MEDICALE => 'Facture médicale',
            self::CONVENTION_MEDICALE => 'Convention médicale',
            self::CARTE_IDENTITE => 'Carte d\'identité',
            self::CARTE_VITALE => 'Carte vitale',
            self::CARTE_MUTUELLE => 'Carte mutuelle',
            self::CONTACTS_URGENCE => 'Formulaire de contacts d\'urgence',

            // Documents de suivi
            self::DOSSIER_MEDICAL => 'Dossier médical',
            self::PLAN_DE_SOINS => 'Plan de soins',
            self::SUIVI_THERAPEUTIQUE => 'Suivi thérapeutique',

            // Documents spécialisés
            self::PSYCHOLOGIE => 'Document psychologique',
            self::KINESITHERAPIE => 'Document de kinésithérapie',
            self::DIETETIQUE => 'Document diététique',

            // Documents d'urgence
            self::FICHE_DE_LIAISON => 'Fiche de liaison',
            self::PROTOCOLE_URGENCE => 'Protocole d\'urgence',

            // Documents de recherche
            self::ETUDE_CLINIQUE => 'Étude clinique',
            self::PUBLICATION_MEDICALE => 'Publication médicale',

            // Autre
            self::AUTRE => 'Autre document médical'
        };
    }

    /**
     * Obtenir la catégorie du document
     */
    public function getCategory(): string
    {
        return match($this) {
            // Documents de prescription
            self::ORDONNANCE, self::PRESCRIPTION_EXAMEN => 'Prescription',

            // Documents d'imagerie médicale
            self::RADIOGRAPHIE, self::ECHOGRAPHIE, self::ENDOSCOPIE, self::DERMATOSCOPIE => 'Imagerie médicale',

            // Résultats d'examens
            self::ANALYSES_BIOLOGIQUES, self::ANALYSES_ANATOMOPATHOLOGIQUES,
            self::ELECTROCARDIOGRAMME, self::SPIROMETRIE => 'Résultats d\'examens',

            // Comptes-rendus médicaux
            self::COMPTE_RENDU_CONSULTATION, self::COMPTE_RENDU_HOSPITALISATION,
            self::COMPTE_RENDU_OPERATOIRE, self::COMPTE_RENDU_URGENCE => 'Comptes-rendus médicaux',

            // Certificats et attestations
            self::CERTIFICAT_MEDICAL, self::CERTIFICAT_DE_DECES, self::ATTESTATION_MALADIE => 'Certificats et attestations',

            // Documents administratifs
            self::FSE, self::FACTURE_MEDICALE, self::CONVENTION_MEDICALE, self::CARTE_IDENTITE, self::CARTE_MUTUELLE => 'Documents administratifs',

            // Documents de suivi
            self::DOSSIER_MEDICAL, self::PLAN_DE_SOINS, self::SUIVI_THERAPEUTIQUE => 'Documents de suivi',

            // Documents spécialisés
            self::PSYCHOLOGIE, self::KINESITHERAPIE, self::DIETETIQUE => 'Documents spécialisés',

            // Documents d'urgence
            self::FICHE_DE_LIAISON, self::PROTOCOLE_URGENCE => 'Documents d\'urgence',

            // Documents de recherche
            self::ETUDE_CLINIQUE, self::PUBLICATION_MEDICALE => 'Documents de recherche',

            // Autre
            self::AUTRE => 'Autre'
        };
    }

    /**
     * Obtenir la taille maximale autorisée en octets
     */
    public function getMaxFileSize(): int
    {
        return match($this) {
            // Images médicales (volumineuses)
            self::RADIOGRAPHIE, self::ECHOGRAPHIE, self::ENDOSCOPIE, self::DERMATOSCOPIE => 20 * 1024 * 1024, // 20 MB

            // Documents volumineux
            self::DOSSIER_MEDICAL, self::ETUDE_CLINIQUE, self::PUBLICATION_MEDICALE => 50 * 1024 * 1024, // 50 MB

            // Analyses spécialisées
            self::ANALYSES_ANATOMOPATHOLOGIQUES, self::COMPTE_RENDU_HOSPITALISATION,
            self::COMPTE_RENDU_OPERATOIRE => 15 * 1024 * 1024, // 15 MB

            // Documents standard
            default => 10 * 1024 * 1024 // 10 MB
        };
    }

    /**
     * Obtenir les extensions autorisées
     */
    public function getAllowedExtensions(): array
    {
        return match($this) {
            // Images DICOM
            self::RADIOGRAPHIE, self::ECHOGRAPHIE, self::ENDOSCOPIE => ['dcm', 'dicom', 'jpg', 'jpeg', 'png', 'tiff', 'tif', 'bmp'],

            // Images standard
            self::DERMATOSCOPIE => ['jpg', 'jpeg', 'png', 'tiff', 'tif', 'bmp', 'dcm'],

            // Documents texte (avec support audio pour enregistrements)
            self::ORDONNANCE, self::PRESCRIPTION_EXAMEN, self::CERTIFICAT_MEDICAL,
            self::CERTIFICAT_DE_DECES, self::ATTESTATION_MALADIE, self::COMPTE_RENDU_CONSULTATION,
            self::COMPTE_RENDU_HOSPITALISATION, self::COMPTE_RENDU_OPERATOIRE,
            self::COMPTE_RENDU_URGENCE, self::FICHE_DE_LIAISON, self::PROTOCOLE_URGENCE,
            self::PUBLICATION_MEDICALE => ['pdf', 'doc', 'docx', 'txt', 'mp3', 'wav', 'ogg', 'm4a', 'flac', 'aac'],

            // FSE (format spécifique)
            self::FSE => ['pdf', 'txt', 'xml'],

            // Analyses biologiques
            self::ANALYSES_BIOLOGIQUES, self::SPIROMETRIE, self::SUIVI_THERAPEUTIQUE,
            self::KINESITHERAPIE, self::DIETETIQUE => ['pdf', 'doc', 'docx', 'txt', 'xls', 'xlsx'],

            // Analyses anatomopathologiques
            self::ANALYSES_ANATOMOPATHOLOGIQUES => ['pdf', 'doc', 'docx', 'tiff', 'jpg', 'jpeg', 'png'],

            // ECG
            self::ELECTROCARDIOGRAMME => ['pdf', 'jpg', 'jpeg', 'png', 'dcm', 'xml'],

            // Documents administratifs
            self::FACTURE_MEDICALE, self::CONVENTION_MEDICALE => ['pdf', 'doc', 'docx', 'xls', 'xlsx'],
            self::CARTE_IDENTITE, self::CARTE_VITALE, self::CARTE_MUTUELLE => ['pdf', 'jpg', 'jpeg', 'png'],

            // Dossiers médicaux
            self::DOSSIER_MEDICAL => ['pdf', 'doc', 'docx', 'zip', 'rar'],

            // Plans de soins
            self::PLAN_DE_SOINS => ['pdf', 'doc', 'docx', 'txt', 'mp3', 'wav', 'ogg', 'm4a'],

            // Psychologie (avec support audio pour enregistrements de séances)
            self::PSYCHOLOGIE => ['pdf', 'doc', 'docx', 'txt', 'mp3', 'wav', 'ogg', 'm4a', 'flac', 'aac'],

            // Études cliniques
            self::ETUDE_CLINIQUE => ['pdf', 'doc', 'docx', 'xls', 'xlsx'],

            // Autre (tous formats, y compris audio)
            self::AUTRE => ['pdf', 'jpg', 'jpeg', 'png', 'gif', 'doc', 'docx', 'txt', 'xls', 'xlsx', 'zip', 'rar', 'mp3', 'wav', 'ogg', 'm4a', 'flac', 'aac']
        };
    }

    /**
     * Obtenir les types MIME autorisés
     */
    public function getAllowedMimeTypes(): array
    {
        return match($this) {
            // Images DICOM
            self::RADIOGRAPHIE, self::ECHOGRAPHIE, self::ENDOSCOPIE => [
                'application/dicom', 'image/dicom', 'application/x-dicom',
                'image/jpeg', 'image/png', 'image/tiff', 'image/bmp'
            ],

            // Images standard
            self::DERMATOSCOPIE => [
                'image/jpeg', 'image/png', 'image/tiff', 'image/bmp',
                'application/dicom'
            ],

            // Documents texte (avec support audio pour enregistrements)
            self::ORDONNANCE, self::PRESCRIPTION_EXAMEN, self::CERTIFICAT_MEDICAL,
            self::CERTIFICAT_DE_DECES, self::ATTESTATION_MALADIE, self::COMPTE_RENDU_CONSULTATION,
            self::COMPTE_RENDU_HOSPITALISATION, self::COMPTE_RENDU_OPERATOIRE,
            self::COMPTE_RENDU_URGENCE, self::FICHE_DE_LIAISON, self::PROTOCOLE_URGENCE,
            self::PUBLICATION_MEDICALE => [
                'application/pdf', 'application/msword',
                'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                'text/plain',
                // Formats audio
                'audio/mpeg', 'audio/mp3', 'audio/wav', 'audio/x-wav',
                'audio/ogg', 'audio/mp4', 'audio/x-m4a', 'audio/flac', 'audio/aac'
            ],

            // FSE
            self::FSE => ['application/pdf', 'text/plain', 'application/xml'],

            // Analyses et suivis
            self::ANALYSES_BIOLOGIQUES, self::SPIROMETRIE, self::SUIVI_THERAPEUTIQUE,
            self::KINESITHERAPIE, self::DIETETIQUE => [
                'application/pdf', 'application/msword',
                'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                'text/plain', 'application/vnd.ms-excel',
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
            ],

            // Analyses anatomopathologiques
            self::ANALYSES_ANATOMOPATHOLOGIQUES => [
                'application/pdf', 'application/msword',
                'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                'text/plain', 'image/tiff', 'image/jpeg', 'image/png'
            ],

            // ECG
            self::ELECTROCARDIOGRAMME => [
                'application/pdf', 'image/jpeg', 'image/png',
                'application/dicom', 'application/xml'
            ],

            // Documents administratifs
            self::FACTURE_MEDICALE, self::CONVENTION_MEDICALE => [
                'application/pdf', 'application/msword',
                'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                'application/vnd.ms-excel',
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
            ],
            self::CARTE_IDENTITE, self::CARTE_MUTUELLE => [
                'application/pdf', 'image/jpeg', 'image/png'
            ],

            // Dossiers médicaux
            self::DOSSIER_MEDICAL => [
                'application/pdf', 'application/msword',
                'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                'application/zip', 'application/x-rar-compressed'
            ],

            // Plans de soins
            self::PLAN_DE_SOINS => [
                'application/pdf', 'application/msword',
                'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                'text/plain',
                'audio/mpeg', 'audio/mp3', 'audio/wav', 'audio/x-wav', 'audio/ogg', 'audio/mp4', 'audio/x-m4a'
            ],

            // Psychologie (avec support audio pour enregistrements de séances)
            self::PSYCHOLOGIE => [
                'application/pdf', 'application/msword',
                'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                'text/plain',
                // Formats audio
                'audio/mpeg', 'audio/mp3', 'audio/wav', 'audio/x-wav',
                'audio/ogg', 'audio/mp4', 'audio/x-m4a', 'audio/flac', 'audio/aac'
            ],

            // Études cliniques
            self::ETUDE_CLINIQUE => [
                'application/pdf', 'application/msword',
                'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                'application/vnd.ms-excel',
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
            ],

            // Autre (tous formats, y compris audio)
            self::AUTRE => [
                'application/pdf', 'image/jpeg', 'image/png', 'image/gif',
                'application/msword', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                'text/plain', 'application/vnd.ms-excel',
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'application/zip', 'application/x-rar-compressed',
                // Formats audio
                'audio/mpeg', 'audio/mp3', 'audio/wav', 'audio/x-wav',
                'audio/ogg', 'audio/mp4', 'audio/x-m4a', 'audio/flac', 'audio/aac', 'audio/webm'
            ]
        };
    }

    /**
     * Vérifier si le type de document est une image médicale
     */
    public function isMedicalImage(): bool
    {
        return in_array($this, [
            self::RADIOGRAPHIE, self::ECHOGRAPHIE, self::ENDOSCOPIE, self::DERMATOSCOPIE
        ]);
    }

    /**
     * Vérifier si le type de document est un résultat d'examen
     */
    public function isExamResult(): bool
    {
        return in_array($this, [
            self::ANALYSES_BIOLOGIQUES, self::ANALYSES_ANATOMOPATHOLOGIQUES,
            self::ELECTROCARDIOGRAMME, self::SPIROMETRIE
        ]);
    }

    /**
     * Vérifier si le type de document est un compte-rendu
     */
    public function isMedicalReport(): bool
    {
        return in_array($this, [
            self::COMPTE_RENDU_CONSULTATION, self::COMPTE_RENDU_HOSPITALISATION,
            self::COMPTE_RENDU_OPERATOIRE, self::COMPTE_RENDU_URGENCE
        ]);
    }

    /**
     * Obtenir tous les types de documents par catégorie
     */
    public static function getByCategory(string $category): array
    {
        return array_filter(
            self::cases(),
            fn ($type) => $type->getCategory() === $category
        );
    }

    /**
     * Obtenir toutes les catégories disponibles
     */
    public static function getAllCategories(): array
    {
        return array_unique(array_map(
            fn ($type) => $type->getCategory(),
            self::cases()
        ));
    }
}
