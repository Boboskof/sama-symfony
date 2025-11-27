<?php

namespace App\Service;

/**
 * Service ultra-léger pour accumuler les événements pendant la requête.
 *
 * Ce service stocke les logs d'audit en mémoire et les vide à la fin de la requête
 * pour éviter les connexions PostgreSQL fréquentes.
 *
 * @author Borys web5
 * @version 1.0
 */
final class AuditBuffer
{
    /** @var array<int,array<string,mixed>> */
    private array $rows = [];

    /**
     * Ajouter un log au buffer
     *
     * @param array<string,mixed> $row Données du log d'audit
     *
     * @return void
     */
    public function push(array $row): void
    {
        // Normalise minimalement
        $row['created_at'] ??= new \DateTimeImmutable();
        $row['payload']    ??= [];
        $this->rows[] = $row;
    }

    /**
     * Vider le buffer et retourner tous les logs
     *
     * @return array<int,array<string,mixed>> Tous les logs d'audit
     */
    public function drain(): array
    {
        $out = $this->rows;
        $this->rows = [];
        return $out;
    }

    /**
     * Vérifier si le buffer est vide
     *
     * @return bool True si le buffer est vide
     */
    public function isEmpty(): bool
    {
        return $this->rows === [];
    }
}

