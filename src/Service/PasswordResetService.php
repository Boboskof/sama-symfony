<?php

namespace App\Service;

use App\Entity\PasswordResetToken;
use App\Entity\User;
use App\Repository\PasswordResetTokenRepository;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Service de réinitialisation de mot de passe
 *
 * Gère la création de tokens, l'envoi d'emails et la réinitialisation des mots de passe.
 *
 * @author Borys web5
 * @version 1.0
 */
class PasswordResetService
{
    public function __construct(
        private UserRepository $userRepository,
        private PasswordResetTokenRepository $tokenRepository,
        private EntityManagerInterface $entityManager,
        private MailerInterface $mailer,
        private UserPasswordHasherInterface $passwordHasher,
        private UrlGeneratorInterface $urlGenerator,
        private string $frontendUrl,
        private string $fromEmail = 'noreply@sama.local'
    ) {
    }

    /**
     * Demande une réinitialisation de mot de passe
     *
     * @param string $email Email de l'utilisateur
     * @return bool True si l'email existe et qu'un token a été créé
     */
    public function requestPasswordReset(string $email): bool
    {
        $user = $this->userRepository->findOneByEmail($email);

        // Pour des raisons de sécurité, on ne révèle pas si l'email existe ou non
        if (!$user || !$user->isActif()) {
            return true; // On retourne true même si l'utilisateur n'existe pas
        }

        // Invalider les tokens précédents de cet utilisateur
        $this->tokenRepository->invalidateUserTokens($user);

        // Créer un nouveau token
        $token = $this->createToken($user);
        $this->entityManager->persist($token);
        $this->entityManager->flush();

        // Envoyer l'email
        $this->sendResetEmail($user, $token);

        return true;
    }

    /**
     * Réinitialise le mot de passe avec un token
     *
     * @param string $token Token de réinitialisation
     * @param string $newPassword Nouveau mot de passe
     * @return bool True si la réinitialisation a réussi
     * @throws \Exception Si le token est invalide ou expiré
     */
    public function resetPassword(string $token, string $newPassword): bool
    {
        $resetToken = $this->tokenRepository->findValidToken($token);

        if (!$resetToken) {
            throw new \Exception('Token invalide ou expiré');
        }

        $user = $resetToken->getUser();

        // Valider le nouveau mot de passe
        if (strlen($newPassword) < 6) {
            throw new \Exception('Le mot de passe doit contenir au moins 6 caractères');
        }

        // Mettre à jour le mot de passe
        $hashedPassword = $this->passwordHasher->hashPassword($user, $newPassword);
        $user->setPassword($hashedPassword);

        // Marquer le token comme utilisé
        $resetToken->setUsed(true);

        // Invalider tous les autres tokens de cet utilisateur
        $this->tokenRepository->invalidateUserTokens($user);

        $this->entityManager->flush();

        return true;
    }

    /**
     * Crée un token de réinitialisation pour un utilisateur
     */
    private function createToken(User $user): PasswordResetToken
    {
        $token = new PasswordResetToken();
        $token->setUser($user);
        $token->setToken(bin2hex(random_bytes(32))); // Token de 64 caractères
        $token->setExpiresAt(new \DateTimeImmutable('+24 hours'));

        return $token;
    }

    /**
     * Envoie l'email de réinitialisation
     */
    private function sendResetEmail(User $user, PasswordResetToken $token): void
    {
        $resetUrl = $this->frontendUrl . '/reset-password?token=' . $token->getToken();

        $email = (new TemplatedEmail())
            ->from($this->fromEmail)
            ->to($user->getEmail())
            ->subject('Réinitialisation de votre mot de passe - SAMA')
            ->htmlTemplate('emails/password_reset.html.twig')
            ->context([
                'user' => $user,
                'resetUrl' => $resetUrl,
                'token' => $token->getToken(),
                'expiresAt' => $token->getExpiresAt(),
            ]);

        $this->mailer->send($email);
    }

    /**
     * Vérifie si un token est valide sans le consommer
     *
     * @param string $token Token à vérifier
     * @return \App\Entity\PasswordResetToken|null Token si valide, null sinon
     */
    public function verifyToken(string $token): ?\App\Entity\PasswordResetToken
    {
        return $this->tokenRepository->findValidToken($token);
    }

    /**
     * Nettoie les tokens expirés (à appeler via une commande cron)
     */
    public function cleanupExpiredTokens(): int
    {
        return $this->tokenRepository->deleteExpiredTokens();
    }
}

