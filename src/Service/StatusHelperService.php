<?php

namespace App\Service;

/**
 * Service utilitaire pour les métadonnées des statuts de rendez-vous.
 *
 * Fournit labels, couleurs, badges et icônes pour l'affichage UI,
 * ainsi que des ensembles (actifs/terminaux) et validateurs.
 */
class StatusHelperService
{
    /**
     * Configuration centralisée des statuts
     */
    private const STATUS_CONFIG = [
        'PLANIFIE' => [
            'label' => 'Planifié',
            'badge' => 'orange',
            'icon' => '📅',
            'color' => '#ff9800',
            'bgColor' => '#fff3e0'
        ],
        'CONFIRME' => [
            'label' => 'Confirmé',
            'badge' => 'green',
            'icon' => '✅',
            'color' => '#4caf50',
            'bgColor' => '#e8f5e8'
        ],
        'ANNULE' => [
            'label' => 'Annulé',
            'badge' => 'red',
            'icon' => '🚫',
            'color' => '#f44336',
            'bgColor' => '#ffebee'
        ],
        'TERMINE' => [
            'label' => 'Terminé',
            'badge' => 'gray',
            'icon' => '✅',
            'color' => '#9e9e9e',
            'bgColor' => '#f5f5f5'
        ],
        'ABSENT' => [
            'label' => 'Absent',
            'badge' => 'purple',
            'icon' => '❌',
            'color' => '#9c27b0',
            'bgColor' => '#f3e5f5'
        ]
    ];

    /**
     * Obtient le label d'un statut
     */
    public function getStatusLabel(string $status): string
    {
        return self::STATUS_CONFIG[$status]['label'] ?? $status;
    }

    /**
     * Obtient la couleur d'un statut
     */
    public function getStatusColor(string $status): string
    {
        return self::STATUS_CONFIG[$status]['color'] ?? '#666666';
    }

    /**
     * Obtient la couleur de fond d'un statut
     */
    public function getStatusBackgroundColor(string $status): string
    {
        return self::STATUS_CONFIG[$status]['bgColor'] ?? '#f5f5f5';
    }

    /**
     * Obtient la classe CSS du badge d'un statut
     */
    public function getStatusBadgeClass(string $status): string
    {
        $badge = self::STATUS_CONFIG[$status]['badge'] ?? 'default';
        return "badge-{$badge}";
    }

    /**
     * Obtient l'icône d'un statut
     */
    public function getStatusIcon(string $status): string
    {
        return self::STATUS_CONFIG[$status]['icon'] ?? '❓';
    }

    /**
     * Obtient toutes les informations d'un statut
     */
    public function getStatusInfo(string $status): array
    {
        return self::STATUS_CONFIG[$status] ?? [
            'label' => $status,
            'badge' => 'default',
            'icon' => '❓',
            'color' => '#666666',
            'bgColor' => '#f5f5f5'
        ];
    }

    /**
     * Obtient tous les statuts disponibles
     */
    public function getAllStatuses(): array
    {
        return array_keys(self::STATUS_CONFIG);
    }

    /**
     * Obtient la configuration complète des statuts
     */
    public function getStatusConfig(): array
    {
        return self::STATUS_CONFIG;
    }

    /**
     * Vérifie si un statut est valide
     */
    public function isValidStatus(string $status): bool
    {
        return array_key_exists($status, self::STATUS_CONFIG);
    }

    /**
     * Obtient les statuts actifs (non terminés)
     */
    public function getActiveStatuses(): array
    {
        return ['PLANIFIE', 'CONFIRME'];
    }

    /**
     * Obtient les statuts terminaux
     */
    public function getTerminalStatuses(): array
    {
        return ['ANNULE', 'TERMINE', 'ABSENT'];
    }

    /**
     * Vérifie si un statut est actif
     */
    public function isActiveStatus(string $status): bool
    {
        return in_array($status, $this->getActiveStatuses());
    }

    /**
     * Vérifie si un statut est terminal
     */
    public function isTerminalStatus(string $status): bool
    {
        return in_array($status, $this->getTerminalStatuses());
    }
}
