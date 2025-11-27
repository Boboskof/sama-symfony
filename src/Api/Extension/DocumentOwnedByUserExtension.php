<?php

namespace App\Api\Extension;

/**
 * Extension API Platform: restriction de visibilité des Documents pour les stagiaires
 *
 * Utilité:
 * - Appliquée aux collections et items Document.
 * - Si l'utilisateur connecté possède le rôle `ROLE_STAGIAIRE`, limite les
 *   résultats aux Documents téléversés par cet utilisateur (`uploadedBy`).
 * - Pour les autres rôles, ne filtre pas.
 *
 * Mécanique:
 * - Implémente QueryCollectionExtensionInterface et QueryItemExtensionInterface
 *   pour injecter une clause `AND o.uploadedBy = :currentUser` dans la requête.
 */

use ApiPlatform\Doctrine\Orm\Extension\QueryCollectionExtensionInterface;
use ApiPlatform\Doctrine\Orm\Extension\QueryItemExtensionInterface;
use ApiPlatform\Doctrine\Orm\Util\QueryNameGeneratorInterface;
use ApiPlatform\Metadata\Operation;
use App\Entity\Document;
use Doctrine\ORM\QueryBuilder;
use Symfony\Bundle\SecurityBundle\Security;

class DocumentOwnedByUserExtension implements QueryCollectionExtensionInterface, QueryItemExtensionInterface
{
    public function __construct(private Security $security)
    {
    }

    public function applyToCollection(QueryBuilder $queryBuilder, QueryNameGeneratorInterface $queryNameGenerator, string $resourceClass, ?Operation $operation = null, array $context = []): void
    {
        $this->addWhere($queryBuilder, $resourceClass);
    }

    public function applyToItem(QueryBuilder $queryBuilder, QueryNameGeneratorInterface $queryNameGenerator, string $resourceClass, array $identifiers, ?Operation $operation = null, array $context = []): void
    {
        $this->addWhere($queryBuilder, $resourceClass);
    }

    private function addWhere(QueryBuilder $queryBuilder, string $resourceClass): void
    {
        if ($resourceClass !== Document::class) {
            return;
        }

        $user = $this->security->getUser();
        if (!$user) {
            return;
        }

        // Ne filtrer QUE les comptes strictement "stagiaire".
        // Si l'utilisateur est formateur ou admin (ou possède ces rôles), ne pas restreindre.
        $isStagiaire = $this->security->isGranted('ROLE_STAGIAIRE');
        $isFormateur = $this->security->isGranted('ROLE_FORMATEUR');
        $isAdmin = $this->security->isGranted('ROLE_ADMIN');
        if (!$isStagiaire || $isFormateur || $isAdmin) {
            return;
        }

        $rootAliases = $queryBuilder->getRootAliases();
        $alias = $rootAliases[0] ?? 'o';

        $queryBuilder
            ->andWhere(sprintf('%s.uploadedBy = :currentUser', $alias))
            ->setParameter('currentUser', $user);
    }
}
