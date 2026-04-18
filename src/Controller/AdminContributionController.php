<?php

namespace App\Controller;

use App\Entity\Content;
use App\Entity\Language;
use App\Entity\Section;
use App\Enum\ContributionStatus;
use App\Repository\ContentContributionRepository;
use App\Repository\LanguageContributionRepository;
use App\Repository\SectionContributionRepository;
use App\Service\MailService;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

#[Route('/admin/contributions')]
class AdminContributionController extends AbstractController
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private LanguageContributionRepository $languageContributionRepository,
        private SectionContributionRepository $sectionContributionRepository,
        private ContentContributionRepository $contentContributionRepository,
        private MailService $mailService,
        private UrlGeneratorInterface $urlGenerator,
        private LoggerInterface $logger
    ) {}

    #[Route('', name: 'app_admin_contributions')]
    public function index(): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        $pendingLanguages = $this->languageContributionRepository->findBy(
            ['status' => ContributionStatus::Pending],
            ['submittedAt' => 'DESC']
        );

        $pendingSections = $this->sectionContributionRepository->findBy(
            ['status' => ContributionStatus::Pending],
            ['submittedAt' => 'DESC']
        );

        $pendingContent = $this->contentContributionRepository->findBy(
            ['status' => ContributionStatus::Pending],
            ['submittedAt' => 'DESC']
        );

        return $this->render('admin/contributions/index.html.twig', [
            'pendingLanguages' => $pendingLanguages,
            'pendingSections' => $pendingSections,
            'pendingContent' => $pendingContent,
        ]);
    }

    #[Route('/language/{id}/approve', name: 'app_admin_approve_language', methods: ['POST'])]
    public function approveLanguage(int $id): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        $contribution = $this->languageContributionRepository->find($id);
        if (!$contribution) {
            $this->addFlash('error', 'Contribution not found');
            return $this->redirectToRoute('app_admin_contributions');
        }

        $language = new Language();
        $language->setName($contribution->getName());
        $language->setSlug($contribution->getSlug());
        $language->setDescription($contribution->getDescription());
        $language->setIsActive(true);

        $this->entityManager->persist($language);

        $contribution->setStatus(ContributionStatus::Approved);
        $contribution->setReviewedBy($this->getUser());
        $contribution->setReviewedAt(new \DateTimeImmutable());
        $contribution->setApprovedLanguage($language);

        $this->entityManager->flush();

        $url = $this->urlGenerator->generate(
            'app_main',
            ['language' => $language->getSlug()],
            UrlGeneratorInterface::ABSOLUTE_URL
        );

        try {
            $this->mailService->sendContributionApprovedEmail(
                $contribution->getSubmittedBy()->getEmail(),
                $contribution->getSubmittedBy()->getUsername(),
                'Language',
                $contribution->getName(),
                $contribution->getDescription(),
                $this->getUser()->getUsername(),
                $url
            );
        } catch (\Exception $e) {
            $this->logger->error('Failed to send approval email', ['exception' => $e]);
        }

        $this->addFlash('success', 'Language contribution approved!');
        return $this->redirectToRoute('app_admin_contributions');
    }

    #[Route('/language/{id}/reject', name: 'app_admin_reject_language', methods: ['POST'])]
    public function rejectLanguage(int $id, Request $request): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        $contribution = $this->languageContributionRepository->find($id);
        if (!$contribution) {
            $this->addFlash('error', 'Contribution not found');
            return $this->redirectToRoute('app_admin_contributions');
        }

        $contribution->setStatus(ContributionStatus::Rejected);
        $contribution->setReviewedBy($this->getUser());
        $contribution->setReviewedAt(new \DateTimeImmutable());
        $contribution->setReviewNotes($request->request->get('notes'));

        $this->entityManager->flush();

        try {
            $this->mailService->sendContributionRejectedEmail(
                $contribution->getSubmittedBy()->getEmail(),
                $contribution->getSubmittedBy()->getUsername(),
                'Language',
                $contribution->getName(),
                $contribution->getDescription(),
                $contribution->getReviewNotes(),
                $this->getUser()->getUsername()
            );
        } catch (\Exception $e) {
            $this->logger->error('Failed to send rejection email', ['exception' => $e]);
        }

        $this->addFlash('success', 'Language contribution rejected');
        return $this->redirectToRoute('app_admin_contributions');
    }

    #[Route('/section/{id}/approve', name: 'app_admin_approve_section', methods: ['POST'])]
    public function approveSection(int $id): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        $contribution = $this->sectionContributionRepository->find($id);
        if (!$contribution) {
            $this->addFlash('error', 'Contribution not found');
            return $this->redirectToRoute('app_admin_contributions');
        }

        $section = new Section();
        $section->setName($contribution->getName());
        $section->setSlug($contribution->getSlug());
        $section->setLanguage($contribution->getLanguage());
        $section->setSortOrder($contribution->getSortOrder());

        $this->entityManager->persist($section);

        $contribution->setStatus(ContributionStatus::Approved);
        $contribution->setReviewedBy($this->getUser());
        $contribution->setReviewedAt(new \DateTimeImmutable());
        $contribution->setApprovedSection($section);

        $this->entityManager->flush();

        $url = $this->urlGenerator->generate(
            'app_main',
            [
                'language' => $section->getLanguage()->getSlug(),
                'section'  => $section->getSlug(),
            ],
            UrlGeneratorInterface::ABSOLUTE_URL
        );

        try {
            $this->mailService->sendContributionApprovedEmail(
                $contribution->getSubmittedBy()->getEmail(),
                $contribution->getSubmittedBy()->getUsername(),
                'Section',
                $contribution->getName(),
                $contribution->getLanguage()->getName(),
                $this->getUser()->getUsername(),
                $url
            );
        } catch (\Exception $e) {
            $this->logger->error('Failed to send approval email', ['exception' => $e]);
        }

        $this->addFlash('success', 'Section contribution approved!');
        return $this->redirectToRoute('app_admin_contributions');
    }

    #[Route('/section/{id}/reject', name: 'app_admin_reject_section', methods: ['POST'])]
    public function rejectSection(int $id, Request $request): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        $contribution = $this->sectionContributionRepository->find($id);
        if (!$contribution) {
            $this->addFlash('error', 'Contribution not found');
            return $this->redirectToRoute('app_admin_contributions');
        }

        $contribution->setStatus(ContributionStatus::Rejected);
        $contribution->setReviewedBy($this->getUser());
        $contribution->setReviewedAt(new \DateTimeImmutable());
        $contribution->setReviewNotes($request->request->get('notes'));

        $this->entityManager->flush();

        try {
            $this->mailService->sendContributionRejectedEmail(
                $contribution->getSubmittedBy()->getEmail(),
                $contribution->getSubmittedBy()->getUsername(),
                'Section',
                $contribution->getName(),
                $contribution->getLanguage()->getName(),
                $contribution->getReviewNotes(),
                $this->getUser()->getUsername()
            );
        } catch (\Exception $e) {
            $this->logger->error('Failed to send rejection email', ['exception' => $e]);
        }

        $this->addFlash('success', 'Section contribution rejected');
        return $this->redirectToRoute('app_admin_contributions');
    }

    #[Route('/content/{id}/approve', name: 'app_admin_approve_content', methods: ['POST'])]
    public function approveContent(int $id): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        $contribution = $this->contentContributionRepository->find($id);
        if (!$contribution) {
            $this->addFlash('error', 'Contribution not found');
            return $this->redirectToRoute('app_admin_contributions');
        }

        $content = new Content();
        $content->setTitle($contribution->getTitle());
        $content->setType($contribution->getType());
        $content->setCodeExample($contribution->getCodeExample());
        $content->setSection($contribution->getSection());
        $content->setSortOrder($contribution->getSortOrder());

        $this->entityManager->persist($content);

        $contribution->setStatus(ContributionStatus::Approved);
        $contribution->setReviewedBy($this->getUser());
        $contribution->setReviewedAt(new \DateTimeImmutable());
        $contribution->setApprovedContent($content);

        $this->entityManager->flush();

        $url = $this->urlGenerator->generate(
            'app_main',
            [
                'language' => $content->getSection()->getLanguage()->getSlug(),
                'section'  => $content->getSection()->getSlug(),
            ],
            UrlGeneratorInterface::ABSOLUTE_URL
        ) . '#content-' . $content->getId();

        try {
            $this->mailService->sendContributionApprovedEmail(
                $contribution->getSubmittedBy()->getEmail(),
                $contribution->getSubmittedBy()->getUsername(),
                'Content',
                $contribution->getTitle(),
                $contribution->getSection()->getLanguage()->getName() . ' - ' . $contribution->getSection()->getName(),
                $this->getUser()->getUsername(),
                $url
            );
        } catch (\Exception $e) {
            $this->logger->error('Failed to send approval email', ['exception' => $e]);
        }

        $this->addFlash('success', 'Content contribution approved!');
        return $this->redirectToRoute('app_admin_contributions');
    }

    #[Route('/content/{id}/reject', name: 'app_admin_reject_content', methods: ['POST'])]
    public function rejectContent(int $id, Request $request): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        $contribution = $this->contentContributionRepository->find($id);
        if (!$contribution) {
            $this->addFlash('error', 'Contribution not found');
            return $this->redirectToRoute('app_admin_contributions');
        }

        $contribution->setStatus(ContributionStatus::Rejected);
        $contribution->setReviewedBy($this->getUser());
        $contribution->setReviewedAt(new \DateTimeImmutable());
        $contribution->setReviewNotes($request->request->get('notes'));

        $this->entityManager->flush();

        try {
            $this->mailService->sendContributionRejectedEmail(
                $contribution->getSubmittedBy()->getEmail(),
                $contribution->getSubmittedBy()->getUsername(),
                'Content',
                $contribution->getTitle(),
                $contribution->getSection()->getLanguage()->getName() . ' - ' . $contribution->getSection()->getName(),
                $contribution->getReviewNotes(),
                $this->getUser()->getUsername()
            );
        } catch (\Exception $e) {
            $this->logger->error('Failed to send rejection email', ['exception' => $e]);
        }

        $this->addFlash('success', 'Content contribution rejected');
        return $this->redirectToRoute('app_admin_contributions');
    }
}
