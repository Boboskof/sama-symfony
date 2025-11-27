<?php

namespace App\Controller;

use App\Entity\Document;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;

class MyDocumentsController
{
    public function __construct(private EntityManagerInterface $entityManager, private Security $security)
    {
    }

    public function __invoke(): array
    {
        $user = $this->security->getUser();
        if (!$user) {
            return [];
        }

        return $this->entityManager->getRepository(Document::class)->findBy(
            ['uploadedBy' => $user],
            ['uploadedAt' => 'DESC']
        );
    }
}
