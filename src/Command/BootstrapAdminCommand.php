<?php

namespace App\Command;

use App\Entity\User;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Commande BootstrapAdminCommand - Création du premier administrateur
 * 
 * Cette commande permet de créer le premier compte administrateur
 * si aucun admin n'existe dans le système. Elle vérifie l'existence
 * d'un admin avant de procéder à la création pour éviter les doublons.
 * 
 * @author Borys web5
 * @version 1.0
 */
#[AsCommand(name: 'app:bootstrap-admin', description: 'Crée le premier admin si aucun admin n\'existe')]
class BootstrapAdminCommand extends Command
{
    public function __construct(
        private EntityManagerInterface $em,
        private UserRepository $users,
        private UserPasswordHasherInterface $hasher
    ) { 
        parent::__construct(); 
    }

    protected function configure(): void
    {
        $this->addArgument('email', InputArgument::REQUIRED, 'Email de l\'admin')
             ->addArgument('password', InputArgument::REQUIRED, 'Mot de passe de l\'admin')
             ->addArgument('prenom', InputArgument::OPTIONAL, 'Prénom de l\'admin', 'Admin')
             ->addArgument('nom', InputArgument::OPTIONAL, 'Nom de l\'admin', 'SAMA');
    }

    protected function execute(InputInterface $input, \Symfony\Component\Console\Output\OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        // Vérifier s'il existe déjà un admin
        $existingAdmin = $this->users->createQueryBuilder('u')
            ->where('u.primaryRole = :role')
            ->setParameter('role', 'ROLE_ADMIN')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();

        if ($existingAdmin) {
            $io->success('Un compte admin existe déjà — rien à faire.');
            $io->note(sprintf('Admin existant: %s (%s)', $existingAdmin->getEmail(), $existingAdmin->getPrenom() . ' ' . $existingAdmin->getNom()));
            return Command::SUCCESS;
        }

        $email = (string) $input->getArgument('email');
        $password = (string) $input->getArgument('password');
        $prenom = (string) $input->getArgument('prenom');
        $nom = (string) $input->getArgument('nom');

        // Vérifier que l'email n'existe pas déjà
        $existingUser = $this->users->findOneByEmail($email);
        if ($existingUser) {
            $io->error(sprintf('Un utilisateur avec l\'email %s existe déjà.', $email));
            return Command::FAILURE;
        }

        // Créer l'utilisateur admin
        $user = new User();
        $user->setEmail($email)
             ->setPrenom($prenom)
             ->setNom($nom)
             ->setPassword($this->hasher->hashPassword($user, $password))
             ->setRoles(['ROLE_ADMIN', 'ROLE_USER'])
             ->setPrimaryRole('ROLE_ADMIN');

        $this->em->persist($user);
        $this->em->flush();

        $io->success(sprintf('Admin créé avec succès: %s (%s %s)', $email, $prenom, $nom));
        $io->note('Vous pouvez maintenant vous connecter avec ces identifiants.');
        
        return Command::SUCCESS;
    }
}
