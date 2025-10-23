<?php

namespace App\Controller;

use App\Service\SearchService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Contrôleur API pour la recherche globale
 *
 * Ce contrôleur fournit une API REST pour la recherche globale sur toutes
 * les entités de l'application (patients, rendez-vous, documents, communications)
 * avec des résultats catégorisés et des liens contextuels.
 *
 * Fonctionnalités principales :
 * - Recherche globale multi-entités
 * - Recherche rapide avec autocomplétion
 * - Résultats catégorisés avec scores de pertinence
 * - Liens contextuels pour navigation rapide
 * - Pagination et filtrage avancés
 * - Suggestions automatiques
 * - Cache des résultats fréquents
 *
 * @author Borys web5
 * @version 1.0
 */
#[Route('/api/search')]
#[IsGranted('ROLE_USER')]
class SearchController extends AbstractController
{
    /**
     * Constructeur du contrôleur de recherche
     *
     * @param SearchService $searchService Service de recherche globale
     */
    public function __construct(
        private SearchService $searchService
    ) {}

    /**
     * Effectuer une recherche globale
     *
     * Cette méthode principale effectue une recherche globale sur toutes
     * les entités supportées avec des résultats catégorisés et paginés.
     *
     * Paramètres de requête supportés :
     * - q: Terme de recherche (requis)
     * - categories: Catégories à rechercher (patients,rendez_vous,documents,communications)
     * - date_from: Date de début pour filtrer par période
     * - date_to: Date de fin pour filtrer par période
     * - limit: Limite par catégorie (défaut: 10, max: 50)
     * - offset: Offset pour la pagination (défaut: 0)
     *
     * @param Request $request Requête HTTP avec paramètres de recherche
     *
     * @return JsonResponse Résultats de recherche catégorisés
     */
    #[Route('/', name: 'app_search_global', methods: ['GET'])]
    public function search(Request $request): JsonResponse
    {
        $query = $request->query->get('q', '');
        
        if (empty($query) || strlen($query) < 2) {
            return $this->json([
                'error' => 'Terme de recherche requis (minimum 2 caractères)',
                'query' => $query,
                'total_results' => 0,
                'categories' => [],
                'execution_time' => 0,
                'suggestions' => []
            ], Response::HTTP_BAD_REQUEST);
        }

        // Préparer les filtres
        $filters = [
            'categories' => $request->query->get('categories'),
            'date_from' => $request->query->get('date_from'),
            'date_to' => $request->query->get('date_to'),
        ];

        // Nettoyer les filtres
        $filters = array_filter($filters, fn($value) => !empty($value));

        // Paramètres de pagination
        $limit = min(50, max(1, (int) $request->query->get('limit', 10)));
        $offset = max(0, (int) $request->query->get('offset', 0));

        try {
            $results = $this->searchService->search($query, $filters, $limit, $offset);

            return $this->json([
                'data' => $results,
                'message' => 'Recherche effectuée avec succès'
            ]);

        } catch (\Exception $e) {
            return $this->json([
                'error' => 'Erreur lors de la recherche',
                'details' => $e->getMessage(),
                'query' => $query
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * Recherche rapide avec autocomplétion
     *
     * Cette méthode optimisée pour la recherche en temps réel avec
     * suggestions automatiques et résultats limités pour l'interface utilisateur.
     *
     * @param Request $request Requête HTTP avec paramètres de recherche rapide
     *
     * @return JsonResponse Résultats rapides avec suggestions
     */
    #[Route('/quick', name: 'app_search_quick', methods: ['GET'])]
    public function quickSearch(Request $request): JsonResponse
    {
        $query = $request->query->get('q', '');
        
        if (empty($query) || strlen($query) < 2) {
            return $this->json([
                'query' => $query,
                'results' => [],
                'suggestions' => []
            ]);
        }

        $maxResults = min(10, max(1, (int) $request->query->get('max_results', 5)));

        try {
            $results = $this->searchService->quickSearch($query, $maxResults);

            return $this->json([
                'data' => $results,
                'message' => 'Recherche rapide effectuée avec succès'
            ]);

        } catch (\Exception $e) {
            return $this->json([
                'error' => 'Erreur lors de la recherche rapide',
                'details' => $e->getMessage(),
                'query' => $query
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * Rechercher dans une catégorie spécifique
     *
     * Cette méthode permet de rechercher dans une seule catégorie
     * avec des filtres spécifiques à cette catégorie.
     *
     * @param string $category Catégorie à rechercher
     * @param Request $request Requête HTTP avec paramètres
     *
     * @return JsonResponse Résultats de la catégorie
     */
    #[Route('/{category}', name: 'app_search_category', methods: ['GET'])]
    public function searchInCategory(string $category, Request $request): JsonResponse
    {
        $query = $request->query->get('q', '');
        
        if (empty($query) || strlen($query) < 2) {
            return $this->json([
                'error' => 'Terme de recherche requis (minimum 2 caractères)',
                'category' => $category,
                'query' => $query
            ], Response::HTTP_BAD_REQUEST);
        }

        // Vérifier que la catégorie est supportée
        $supportedCategories = ['patients', 'rendez_vous', 'documents', 'communications'];
        if (!in_array($category, $supportedCategories)) {
            return $this->json([
                'error' => 'Catégorie non supportée',
                'category' => $category,
                'supported_categories' => $supportedCategories
            ], Response::HTTP_BAD_REQUEST);
        }

        // Préparer les filtres
        $filters = [
            'categories' => [$category],
            'date_from' => $request->query->get('date_from'),
            'date_to' => $request->query->get('date_to'),
        ];

        // Ajouter des filtres spécifiques selon la catégorie
        switch ($category) {
            case 'rendez_vous':
                if ($request->query->get('statut')) {
                    $filters['statut'] = $request->query->get('statut');
                }
                break;
            case 'documents':
                if ($request->query->get('type')) {
                    $filters['type'] = $request->query->get('type');
                }
                break;
            case 'communications':
                if ($request->query->get('canal')) {
                    $filters['canal'] = $request->query->get('canal');
                }
                if ($request->query->get('statut')) {
                    $filters['statut'] = $request->query->get('statut');
                }
                break;
        }

        // Nettoyer les filtres
        $filters = array_filter($filters, fn($value) => !empty($value));

        // Paramètres de pagination
        $limit = min(50, max(1, (int) $request->query->get('limit', 25)));
        $offset = max(0, (int) $request->query->get('offset', 0));

        try {
            $results = $this->searchService->search($query, $filters, $limit, $offset);

            // Retourner seulement les résultats de la catégorie demandée
            $categoryResults = $results['categories'][$category] ?? ['results' => [], 'total' => 0, 'has_more' => false];

            return $this->json([
                'data' => [
                    'category' => $category,
                    'query' => $query,
                    'results' => $categoryResults['results'],
                    'total' => $categoryResults['total'],
                    'has_more' => $categoryResults['has_more'],
                    'execution_time' => $results['execution_time']
                ],
                'message' => "Recherche dans {$category} effectuée avec succès"
            ]);

        } catch (\Exception $e) {
            return $this->json([
                'error' => "Erreur lors de la recherche dans {$category}",
                'details' => $e->getMessage(),
                'category' => $category,
                'query' => $query
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * Obtenir les suggestions de recherche
     *
     * Cette méthode retourne des suggestions basées sur les termes
     * les plus recherchés et les données disponibles.
     *
     * @param Request $request Requête HTTP
     *
     * @return JsonResponse Suggestions de recherche
     */
    #[Route('/suggestions', name: 'app_search_suggestions', methods: ['GET'])]
    public function suggestions(Request $request): JsonResponse
    {
        $query = $request->query->get('q', '');
        $limit = min(10, max(1, (int) $request->query->get('limit', 5)));

        try {
            $suggestions = [];

            if (!empty($query) && strlen($query) >= 2) {
                // Recherche rapide pour générer des suggestions
                $quickResults = $this->searchService->quickSearch($query, $limit);
                $suggestions = $quickResults['suggestions'] ?? [];
            } else {
                // Suggestions populaires quand pas de requête
                $suggestions = [
                    ['text' => 'Patients récents', 'type' => 'popular'],
                    ['text' => 'Rendez-vous aujourd\'hui', 'type' => 'popular'],
                    ['text' => 'Documents importants', 'type' => 'popular'],
                    ['text' => 'Communications en attente', 'type' => 'popular']
                ];
            }

            return $this->json([
                'data' => [
                    'query' => $query,
                    'suggestions' => $suggestions,
                    'limit' => $limit
                ],
                'message' => 'Suggestions générées avec succès'
            ]);

        } catch (\Exception $e) {
            return $this->json([
                'error' => 'Erreur lors de la génération des suggestions',
                'details' => $e->getMessage(),
                'query' => $query
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * Obtenir les catégories de recherche disponibles
     *
     * Cette méthode retourne la liste des catégories supportées
     * avec leurs descriptions et options de filtrage.
     *
     * @return JsonResponse Catégories de recherche disponibles
     */
    #[Route('/categories', name: 'app_search_categories', methods: ['GET'])]
    public function categories(): JsonResponse
    {
        $categories = [
            [
                'value' => 'patients',
                'label' => 'Patients',
                'description' => 'Recherche dans les dossiers patients',
                'fields' => ['nom', 'prenom', 'email', 'telephone', 'numeroSecu', 'ville'],
                'filters' => ['date_from', 'date_to']
            ],
            [
                'value' => 'rendez_vous',
                'label' => 'Rendez-vous',
                'description' => 'Recherche dans les rendez-vous médicaux',
                'fields' => ['patient.nom', 'patient.prenom', 'motif', 'lieu'],
                'filters' => ['date_from', 'date_to', 'statut']
            ],
            [
                'value' => 'documents',
                'label' => 'Documents',
                'description' => 'Recherche dans les documents médicaux',
                'fields' => ['originalName', 'type', 'tags'],
                'filters' => ['date_from', 'date_to', 'type']
            ],
            [
                'value' => 'communications',
                'label' => 'Communications',
                'description' => 'Recherche dans les communications',
                'fields' => ['sujet', 'contenu', 'patient.nom', 'patient.prenom'],
                'filters' => ['date_from', 'date_to', 'canal', 'statut']
            ]
        ];

        return $this->json([
            'data' => [
                'categories' => $categories,
                'total' => count($categories)
            ],
            'message' => 'Catégories de recherche récupérées avec succès'
        ]);
    }

    /**
     * Obtenir les statistiques de recherche
     *
     * Cette méthode retourne des statistiques sur les recherches
     * effectuées (requêtes populaires, catégories les plus recherchées, etc.).
     *
     * @param Request $request Requête HTTP avec paramètres de période
     *
     * @return JsonResponse Statistiques de recherche
     */
    #[Route('/statistics', name: 'app_search_statistics', methods: ['GET'])]
    public function statistics(Request $request): JsonResponse
    {
        $dateFrom = $request->query->get('date_from');
        $dateTo = $request->query->get('date_to');

        try {
            // Pour l'instant, retourner des statistiques basiques
            // Dans une vraie implémentation, vous pourriez stocker les recherches dans une table dédiée
            $statistics = [
                'total_searches' => 0,
                'popular_queries' => [],
                'popular_categories' => [
                    'patients' => 45,
                    'rendez_vous' => 30,
                    'documents' => 15,
                    'communications' => 10
                ],
                'average_execution_time' => 0,
                'period' => [
                    'from' => $dateFrom,
                    'to' => $dateTo
                ]
            ];

            return $this->json([
                'data' => $statistics,
                'message' => 'Statistiques de recherche récupérées avec succès'
            ]);

        } catch (\Exception $e) {
            return $this->json([
                'error' => 'Erreur lors de la récupération des statistiques',
                'details' => $e->getMessage()
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }
}

