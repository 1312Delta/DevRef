<?php

namespace App\Service;

use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;

class MailService
{
    public function __construct(
        private MailerInterface $mailer,
        private string $fromAddress,
        private string $fromName
    ) {}

    /**
     * Send email verification
     */
    public function sendVerificationEmail(string $email, string $username, string $verificationToken): void
    {
        $email = (new TemplatedEmail())
            ->from(new Address($this->fromAddress, $this->fromName))
            ->to($email)
            ->subject('Verify your DevRef account')
            ->htmlTemplate('emails/verification.html.twig')
            ->context([
                'username' => $username,
                'verificationToken' => $verificationToken,
            ]);

        try {
            $this->mailer->send($email);
        } catch (TransportExceptionInterface $e) {
            // Log the error or handle it appropriately
            throw new \RuntimeException('Failed to send verification email: ' . $e->getMessage());
        }
    }

    /**
     * Send password reset email
     */
    public function sendPasswordResetEmail(string $email, string $username, string $resetToken): void
    {
        $email = (new TemplatedEmail())
            ->from(new Address($this->fromAddress, $this->fromName))
            ->to($email)
            ->subject('Reset your DevRef password')
            ->htmlTemplate('emails/password_reset.html.twig')
            ->context([
                'username' => $username,
                'resetToken' => $resetToken,
            ]);

        try {
            $this->mailer->send($email);
        } catch (TransportExceptionInterface $e) {
            throw new \RuntimeException('Failed to send password reset email: ' . $e->getMessage());
        }
    }

    /**
     * Send contribution approved email
     */
    public function sendContributionApprovedEmail(
        string $email,
        string $username,
        string $contributionType,
        string $contributionName,
        ?string $contributionDescription = null,
        ?string $reviewerName = null,
        ?string $contributionUrl = null
    ): void {
        $emailMessage = (new TemplatedEmail())
            ->from(new Address($this->fromAddress, $this->fromName))
            ->to($email)
            ->subject('Your DevRef contribution has been approved!')
            ->htmlTemplate('emails/contribution_approved.html.twig')
            ->context([
                'username' => $username,
                'contributionType' => $contributionType,
                'contributionName' => $contributionName,
                'contributionDescription' => $contributionDescription,
                'reviewerName' => $reviewerName,
                'contributionUrl' => $contributionUrl,
            ]);

        try {
            $this->mailer->send($emailMessage);
        } catch (TransportExceptionInterface $e) {
            throw new \RuntimeException('Failed to send contribution approved email: ' . $e->getMessage());
        }
    }

    /**
     * Send contribution rejected email
     */
    public function sendContributionRejectedEmail(
        string $email,
        string $username,
        string $contributionType,
        string $contributionName,
        ?string $contributionDescription = null,
        ?string $reviewNotes = null,
        ?string $reviewerName = null
    ): void {
        $emailMessage = (new TemplatedEmail())
            ->from(new Address($this->fromAddress, $this->fromName))
            ->to($email)
            ->subject('Update on your DevRef contribution')
            ->htmlTemplate('emails/contribution_rejected.html.twig')
            ->context([
                'username' => $username,
                'contributionType' => $contributionType,
                'contributionName' => $contributionName,
                'contributionDescription' => $contributionDescription,
                'reviewNotes' => $reviewNotes,
                'reviewerName' => $reviewerName,
            ]);

        try {
            $this->mailer->send($emailMessage);
        } catch (TransportExceptionInterface $e) {
            throw new \RuntimeException('Failed to send contribution rejected email: ' . $e->getMessage());
        }
    }

    /**
     * Send email change confirmation
     */
    public function sendEmailChangeConfirmation(string $newEmail, string $username, string $emailChangeToken): void
    {
        $email = (new TemplatedEmail())
            ->from(new Address($this->fromAddress, $this->fromName))
            ->to($newEmail)
            ->subject('Confirm your email change on DevRef')
            ->htmlTemplate('emails/email_change.html.twig')
            ->context([
                'username' => $username,
                'emailChangeToken' => $emailChangeToken,
            ]);

        try {
            $this->mailer->send($email);
        } catch (TransportExceptionInterface $e) {
            throw new \RuntimeException('Failed to send email change confirmation: ' . $e->getMessage());
        }
    }

    /**
     * Send generic email
     */
    public function sendEmail(
        string $to,
        string $subject,
        string $template,
        array $context = []
    ): void {
        $email = (new TemplatedEmail())
            ->from(new Address($this->fromAddress, $this->fromName))
            ->to($to)
            ->subject($subject)
            ->htmlTemplate($template)
            ->context($context);

        try {
            $this->mailer->send($email);
        } catch (TransportExceptionInterface $e) {
            throw new \RuntimeException('Failed to send email: ' . $e->getMessage());
        }
    }
}
