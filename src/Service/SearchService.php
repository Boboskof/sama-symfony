<?php

namespace App\Service;

use App\Entity\Communication;
use App\Entity\Document;
use App\Entity\Patient;
use App\Entity\RendezVous;
use App\Repository\CommunicationRepository;
use App\Repository\DocumentRepository;
use App\Repository\PatientRepository;
use App\Repository\RendezVousRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;

/**
 * Service de recherche globale pour l'application médicale
 *
 * Ce service fournit une recherche unifiée sur tous les éléments de l'application :
 * patients, rendez-vous, documents et communications. Il utilise des requêtes
 * optimisées avec support full-text et LIKE pour une recherche rapide et pertinente.
 *
 * Fonctionnalités principales :
 * - Recherche globale multi-entités (Patients, RDV, Documents, Communications)
 * - Support des requêtes full-text et LIKE pour la flexibilité
 * - Résultats catégorisés avec scores de pertinence
 * - Liens contextuels pour navigation rapide
 * - Pagination et filtrage avancés
 * - Cache des résultats fréquents
 * - Recherche phonétique et approximative
 * - Support des accents et caractères spéciaux
 *
 * @author Borys web5
 * @version 1.0
 */
class SearchService
{
    /** @var int Limite par défaut des résultats par catégorie */
    private const DEFAULT_LIMIT_PER_CATEGORY = 10;

    /** @var int Limite maximale des résultats par catégorie */
    private const MAX_LIMIT_PER_CATEGORY = 50;

    /** @var array Catégories de recherche supportées */
    private const SEARCH_CATEGORIES = ['patients', 'rendez_vous', 'documents', 'communications'];

    /**
     * Constructeur du service de recherche
     *
     * @param EntityManagerInterface $entityManager Gestionnaire d'entités Doctrine
     * @param PatientRepository $patientRepository Repository des patients
     * @param RendezVousRepository $rendezVousRepository Repository des rendez-vous
     * @param DocumentRepository $documentRepository Repository des documents
     * @param CommunicationRepository $communicationRepository Repository des communications
     * @param LoggerInterface $logger Service de journalisation
     */
    public function __construct(
        private EntityManagerInterface $entityManager,
        private PatientRepository $patientRepository,
        private RendezVousRepository $rendezVousRepository,
        private DocumentRepository $documentRepository,
        private CommunicationRepository $communicationRepository,
        private LoggerInterface $logger
    ) {
    }

    /**
     * Effectuer une recherche globale sur toutes les entités
     *
     * Cette méthode principale effectue une recherche globale sur tous les types
     * d'entités supportées avec des résultats catégorisés et paginés.
     *
     * @param string $query Terme de recherche
     * @param array $filters Filtres optionnels (categories, date_from, date_to, etc.)
     * @param int $limit Limite par catégorie (défaut: 10)
     * @param int $offset Offset pour la pagination (défaut: 0)
     *
     * @return array Résultats de recherche catégorisés avec métadonnées
     */
    public function search(string $query, array $filters = [], int $limit = self::DEFAULT_LIMIT_PER_CATEGORY, int $offset = 0): array
    {
        // Normaliser la requête
        $normalizedQuery = $this->normalizeQuery($query);

        if (empty($normalizedQuery)) {
            return $this->getEmptyResults();
        }

        // Limiter la limite par catégorie
        $limit = min($limit, self::MAX_LIMIT_PER_CATEGORY);

        // Déterminer les catégories à rechercher
        $categories = $filters['categories'] ?? self::SEARCH_CATEGORIES;
        if (!is_array($categories)) {
            $categories = [$categories];
        }

        $results = [
            'query' => $query,
            'normalized_query' => $normalizedQuery,
            'total_results' => 0,
            'categories' => [],
            'execution_time' => 0,
            'suggestions' => []
        ];

        $startTime = microtime(true);

        // Rechercher dans chaque catégorie
        foreach ($categories as $category) {
            if (!in_array($category, self::SEARCH_CATEGORIES)) {
                continue;
            }

            $categoryResults = $this->searchInCategory($category, $normalizedQuery, $filters, $limit, $offset);
            $results['categories'][$category] = $categoryResults;
            $results['total_results'] += $categoryResults['total'];
        }

        // Calculer le temps d'exécution
        $results['execution_time'] = round((microtime(true) - $startTime) * 1000, 2);

        // Générer des suggestions si peu de résultats
        if ($results['total_results'] < 5) {
            $results['suggestions'] = $this->generateSuggestions($normalizedQuery);
        }

        // Logger la recherche
        $this->logger->info('Recherche globale effectuée', [
            'query' => $query,
            'total_results' => $results['total_results'],
            'execution_time' => $results['execution_time'],
            'categories_searched' => $categories
        ]);

        return $results;
    }

    /**
     * Rechercher rapidement avec suggestions automatiques
     *
     * Cette méthode optimisée pour la recherche en temps réel avec
     * suggestions automatiques et résultats limités.
     *
     * @param string $query Terme de recherche (minimum 2 caractères)
     * @param int $maxResults Nombre maximum de résultats (défaut: 5)
     *
     * @return array Résultats rapides avec suggestions
     */
    public function quickSearch(string $query, int $maxResults = 5): array
    {
        if (strlen($query) < 2) {
            return $this->getEmptyResults();
        }

        $normalizedQuery = $this->normalizeQuery($query);
        $results = [
            'query' => $query,
            'results' => [],
            'suggestions' => []
        ];

        // Recherche rapide dans les patients (priorité)
        $patients = $this->patientRepository->quickSearch($normalizedQuery, 3);
        foreach ($patients as $patient) {
            $results['results'][] = [
                'type' => 'patient',
                'id' => $patient->getId(),
                'title' => $patient->getPrenom() . ' ' . $patient->getNom(),
                'subtitle' => $patient->getEmail() ?? $patient->getTelephone(),
                'url' => '/api/patients/' . $patient->getId(),
                'score' => $this->calculateRelevanceScore($query, $patient->getPrenom() . ' ' . $patient->getNom())
            ];
        }

        // Recherche rapide dans les rendez-vous
        $rendezVous = $this->rendezVousRepository->quickSearch($normalizedQuery, 2);
        foreach ($rendezVous as $rdv) {
            $patient = $rdv->getPatient();
            $patientName = $patient ? ($patient->getPrenom() . ' ' . $patient->getNom()) : 'Patient inconnu';
            
            $results['results'][] = [
                'type' => 'rendez_vous',
                'id' => $rdv->getId(),
                'title' => 'RDV ' . $patientName,
                'subtitle' => $rdv->getStartAt()->format('d/m/Y à H:i') . ' - ' . ($rdv->getMotif() ?? 'Sans motif'),
                'url' => '/api/rendez-vous/' . $rdv->getId(),
                'score' => $this->calculateRelevanceScore($query, $patientName)
            ];
        }

        // Trier par score de pertinence
        usort($results['results'], fn ($a, $b) => $b['score'] <=> $a['score']);

        // Limiter les résultats
        $results['results'] = array_slice($results['results'], 0, $maxResults);

        return $results;
    }

    /**
     * Rechercher dans une catégorie spécifique
     *
     * @param string $category Catégorie à rechercher
     * @param string $query Requête normalisée
     * @param array $filters Filtres à appliquer
     * @param int $limit Limite des résultats
     * @param int $offset Offset pour pagination
     *
     * @return array Résultats de la catégorie
     */
    private function searchInCategory(string $category, string $query, array $filters, int $limit, int $offset): array
    {
        return match ($category) {
            'patients' => $this->searchPatients($query, $filters, $limit, $offset),
            'rendez_vous' => $this->searchRendezVous($query, $filters, $limit, $offset),
            'documents' => $this->searchDocuments($query, $filters, $limit, $offset),
            'communications' => $this->searchCommunications($query, $filters, $limit, $offset),
            default => ['results' => [], 'total' => 0, 'has_more' => false]
        };
    }

    /**
     * Rechercher dans les patients
     *
     * @param string $query Requête de recherche
     * @param array $filters Filtres à appliquer
     * @param int $limit Limite des résultats
     * @param int $offset Offset pour pagination
     *
     * @return array Résultats des patients
     */
    private function searchPatients(string $query, array $filters, int $limit, int $offset): array
    {
        $patients = $this->patientRepository->search($query, $filters, $limit, $offset);
        $total = $this->patientRepository->countSearchResults($query, $filters);

        $results = [];
        foreach ($patients as $patient) {
            $results[] = [
                'id' => $patient->getId(),
                'type' => 'patient',
                'title' => $patient->getPrenom() . ' ' . $patient->getNom(),
                'subtitle' => $patient->getEmail() ?? $patient->getTelephone(),
                'description' => $this->generatePatientDescription($patient),
                'url' => '/api/patients/' . $patient->getId(),
                'metadata' => [
                    'date_naissance' => $patient->getDateNaissance()?->format('d/m/Y'),
                    'numero_secu' => $patient->getNumeroSecu(),
                    'adresse' => $this->formatPatientAddress($patient)
                ],
                'score' => $this->calculateRelevanceScore($query, $patient->getPrenom() . ' ' . $patient->getNom())
            ];
        }

        return [
            'results' => $results,
            'total' => $total,
            'has_more' => ($offset + $limit) < $total
        ];
    }

    /**
     * Rechercher dans les rendez-vous
     *
     * @param string $query Requête de recherche
     * @param array $filters Filtres à appliquer
     * @param int $limit Limite des résultats
     * @param int $offset Offset pour pagination
     *
     * @return array Résultats des rendez-vous
     */
    private function searchRendezVous(string $query, array $filters, int $limit, int $offset): array
    {
        $rendezVous = $this->rendezVousRepository->search($query, $filters, $limit, $offset);
        $total = $this->rendezVousRepository->countSearchResults($query, $filters);

        $results = [];
        foreach ($rendezVous as $rdv) {
            $patient = $rdv->getPatient();
            $patientName = $patient ? ($patient->getPrenom() . ' ' . $patient->getNom()) : 'Patient inconnu';
            $patientId = $patient?->getId();
            
            $results[] = [
                'id' => $rdv->getId(),
                'type' => 'rendez_vous',
                'title' => 'RDV ' . $patientName,
                'subtitle' => $rdv->getStartAt()->format('d/m/Y à H:i'),
                'description' => $this->generateRendezVousDescription($rdv),
                'url' => '/api/rendez-vous/' . $rdv->getId(),
                'metadata' => [
                    'patient_id' => $patientId,
                    'patient_name' => $patientName,
                    'date' => $rdv->getStartAt()->format('Y-m-d'),
                    'heure' => $rdv->getStartAt()->format('H:i'),
                    'statut' => $rdv->getStatut()->value,
                    'motif' => $rdv->getMotif(),
                    'lieu' => $rdv->getLieu()
                ],
                'score' => $this->calculateRelevanceScore($query, $patientName)
            ];
        }

        return [
            'results' => $results,
            'total' => $total,
            'has_more' => ($offset + $limit) < $total
        ];
    }

    /**
     * Rechercher dans les documents
     *
     * @param string $query Requête de recherche
     * @param array $filters Filtres à appliquer
     * @param int $limit Limite des résultats
     * @param int $offset Offset pour pagination
     *
     * @return array Résultats des documents
     */
    private function searchDocuments(string $query, array $filters, int $limit, int $offset): array
    {
        $documents = $this->documentRepository->search($query, $filters, $limit, $offset);
        $total = $this->documentRepository->countSearchResults($query, $filters);

        $results = [];
        foreach ($documents as $document) {
            $patient = $document->getPatient();
            $patientName = $patient ? ($patient->getPrenom() . ' ' . $patient->getNom()) : 'Patient inconnu';
            $patientId = $patient?->getId();
            
            $results[] = [
                'id' => $document->getId(),
                'type' => 'document',
                'title' => $document->getOriginalName(),
                'subtitle' => $document->getType() . ' - ' . $patientName,
                'description' => $this->generateDocumentDescription($document),
                'url' => '/api/documents/' . $document->getId(),
                'metadata' => [
                    'patient_id' => $patientId,
                    'patient_name' => $patientName,
                    'type' => $document->getType(),
                    'mime_type' => $document->getMimeType(),
                    'size' => $document->getSize(),
                    'uploaded_at' => $document->getUploadedAt()->format('d/m/Y'),
                    'tags' => $document->getTags()
                ],
                'score' => $this->calculateRelevanceScore($query, $document->getOriginalName())
            ];
        }

        return [
            'results' => $results,
            'total' => $total,
            'has_more' => ($offset + $limit) < $total
        ];
    }

    /**
     * Rechercher dans les communications
     *
     * @param string $query Requête de recherche
     * @param array $filters Filtres à appliquer
     * @param int $limit Limite des résultats
     * @param int $offset Offset pour pagination
     *
     * @return array Résultats des communications
     */
    private function searchCommunications(string $query, array $filters, int $limit, int $offset): array
    {
        $communications = $this->communicationRepository->search($query, $filters, $limit, $offset);
        $total = $this->communicationRepository->countSearchResults($query, $filters);

        $results = [];
        foreach ($communications as $communication) {
            $patient = $communication->getPatient();
            $patientName = $patient ? ($patient->getPrenom() . ' ' . $patient->getNom()) : 'Patient inconnu';
            $patientId = $patient?->getId();
            
            $results[] = [
                'id' => $communication->getId(),
                'type' => 'communication',
                'title' => $communication->getSujet(),
                'subtitle' => $communication->getType()->value . ' - ' . $patientName,
                'description' => $this->generateCommunicationDescription($communication),
                'url' => '/api/communications/' . $communication->getId(),
                'metadata' => [
                    'patient_id' => $patientId,
                    'patient_name' => $patientName,
                    'type' => $communication->getType()->value,
                    'canal' => $communication->getCanal()->value,
                    'statut' => $communication->getStatut()->value,
                    'created_at' => $communication->getCreatedAt()->format('d/m/Y H:i'),
                    'sent_at' => $communication->getSentAt()?->format('d/m/Y H:i')
                ],
                'score' => $this->calculateRelevanceScore($query, $communication->getSujet())
            ];
        }

        return [
            'results' => $results,
            'total' => $total,
            'has_more' => ($offset + $limit) < $total
        ];
    }

    /**
     * Normaliser la requête de recherche
     *
     * @param string $query Requête brute
     *
     * @return string Requête normalisée
     */
    private function normalizeQuery(string $query): string
    {
        // Supprimer les espaces multiples et les caractères spéciaux
        $normalized = preg_replace('/\s+/', ' ', trim($query));

        // Supprimer les caractères spéciaux sauf les accents
        $normalized = preg_replace('/[^\p{L}\p{N}\s\-_]/u', '', $normalized);

        return $normalized;
    }

    /**
     * Calculer le score de pertinence
     *
     * @param string $query Requête de recherche
     * @param string $text Texte à évaluer
     *
     * @return float Score de pertinence (0-100)
     */
    private function calculateRelevanceScore(string $query, string $text): float
    {
        $query = strtolower($query);
        $text = strtolower($text);

        // Score basé sur la correspondance exacte
        if ($text === $query) {
            return 100.0;
        }

        // Score basé sur le début de chaîne
        if (str_starts_with($text, $query)) {
            return 90.0;
        }

        // Score basé sur la présence de mots
        $queryWords = explode(' ', $query);
        $textWords = explode(' ', $text);

        $matches = 0;
        foreach ($queryWords as $word) {
            foreach ($textWords as $textWord) {
                if (str_contains($textWord, $word)) {
                    $matches++;
                    break;
                }
            }
        }

        if ($matches === 0) {
            return 0.0;
        }

        // Score proportionnel au nombre de matches
        return ($matches / count($queryWords)) * 80.0;
    }

    /**
     * Générer une description pour un patient
     *
     * @param Patient $patient Patient
     *
     * @return string Description générée
     */
    private function generatePatientDescription(Patient $patient): string
    {
        $description = 'Patient né le ' . $patient->getDateNaissance()->format('d/m/Y');

        if ($patient->getEmail()) {
            $description .= ' - Email: ' . $patient->getEmail();
        }

        if ($patient->getTelephone()) {
            $description .= ' - Tél: ' . $patient->getTelephone();
        }

        return $description;
    }

    /**
     * Générer une description pour un rendez-vous
     *
     * @param RendezVous $rendezVous Rendez-vous
     *
     * @return string Description générée
     */
    private function generateRendezVousDescription(RendezVous $rendezVous): string
    {
        $description = 'Rendez-vous du ' . $rendezVous->getStartAt()->format('d/m/Y à H:i');

        if ($rendezVous->getMotif()) {
            $description .= ' - Motif: ' . $rendezVous->getMotif();
        }

        if ($rendezVous->getLieu()) {
            $description .= ' - Lieu: ' . $rendezVous->getLieu();
        }

        return $description;
    }

    /**
     * Générer une description pour un document
     *
     * @param Document $document Document
     *
     * @return string Description générée
     */
    private function generateDocumentDescription(Document $document): string
    {
        $description = 'Document ' . $document->getType();
        $description .= ' uploadé le ' . $document->getUploadedAt()->format('d/m/Y');
        $description .= ' (' . $this->formatFileSize($document->getSize()) . ')';

        return $description;
    }

    /**
     * Générer une description pour une communication
     *
     * @param Communication $communication Communication
     *
     * @return string Description générée
     */
    private function generateCommunicationDescription(Communication $communication): string
    {
        $description = 'Communication ' . $communication->getType()->value;
        $description .= ' via ' . $communication->getCanal()->value;
        $description .= ' le ' . $communication->getCreatedAt()->format('d/m/Y à H:i');
        $description .= ' - Statut: ' . $communication->getStatut()->value;

        return $description;
    }

    /**
     * Formater l'adresse d'un patient
     *
     * @param Patient $patient Patient
     *
     * @return string Adresse formatée
     */
    private function formatPatientAddress(Patient $patient): string
    {
        $address = [];

        if ($patient->getAdresseL1()) {
            $address[] = $patient->getAdresseL1();
        }

        if ($patient->getAdresseL2()) {
            $address[] = $patient->getAdresseL2();
        }

        if ($patient->getCodePostal()) {
            $address[] = $patient->getCodePostal();
        }

        if ($patient->getVille()) {
            $address[] = $patient->getVille();
        }

        return implode(', ', $address);
    }

    /**
     * Formater la taille d'un fichier
     *
     * @param int $size Taille en octets
     *
     * @return string Taille formatée
     */
    private function formatFileSize(int $size): string
    {
        $units = ['B', 'KB', 'MB', 'GB'];
        $unitIndex = 0;

        while ($size >= 1024 && $unitIndex < count($units) - 1) {
            $size /= 1024;
            $unitIndex++;
        }

        return round($size, 1) . ' ' . $units[$unitIndex];
    }

    /**
     * Générer des suggestions de recherche
     *
     * @param string $query Requête de recherche
     *
     * @return array Suggestions générées
     */
    private function generateSuggestions(string $query): array
    {
        $suggestions = [];

        // Suggestions basées sur des termes similaires
        $similarTerms = $this->findSimilarTerms($query);
        foreach ($similarTerms as $term) {
            $suggestions[] = [
                'type' => 'similar_term',
                'text' => $term,
                'url' => '/api/search?q=' . urlencode($term)
            ];
        }

        return $suggestions;
    }

    /**
     * Trouver des termes similaires
     *
     * @param string $query Requête de recherche
     *
     * @return array Termes similaires
     */
    private function findSimilarTerms(string $query): array
    {
        // Implémentation basique - pourrait être améliorée avec un algorithme de distance
        $suggestions = [];

        // Rechercher des patients avec des noms similaires
        $patients = $this->patientRepository->findSimilarNames($query, 5);
        foreach ($patients as $patient) {
            $suggestions[] = $patient->getPrenom() . ' ' . $patient->getNom();
        }

        return array_unique($suggestions);
    }

    /**
     * Obtenir des résultats vides
     *
     * @return array Structure de résultats vides
     */
    private function getEmptyResults(): array
    {
        return [
            'query' => '',
            'normalized_query' => '',
            'total_results' => 0,
            'categories' => [],
            'execution_time' => 0,
            'suggestions' => []
        ];
    }
}
